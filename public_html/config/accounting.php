<?php
// ============================================================
// BuildingOps — Accounting Engine (double-entry GL + strata billing)
// Tables: coa, journal_entries/journal_lines, invoices/invoice_lines,
//         receipts/receipt_allocations, fee_types, unit_billing, doc_counters
// Funds: 'operating' and 'sinking' are tracked separately.
// ============================================================

/** Default chart of accounts seeded per property (code, name, type, fund). */
const COA_DEFAULTS = [
    ['1000','Operating Bank Account','asset','operating'],
    ['1010','Sinking Fund Bank Account','asset','sinking'],
    ['1100','Accounts Receivable - Maintenance','asset','operating'],
    ['1110','Accounts Receivable - Sinking Fund','asset','sinking'],
    ['2000','Accounts Payable','liability','operating'],
    ['2100','Advance Payments (Unearned)','liability','operating'],
    ['3000','Accumulated Fund','equity','operating'],
    ['3010','Sinking Fund Reserve','equity','sinking'],
    ['4000','Maintenance Fee Income','income','operating'],
    ['4010','Sinking Fund Contribution','income','sinking'],
    ['4020','Late Payment Penalty','income','operating'],
    ['4030','Facility Booking Income','income','operating'],
    ['4040','Other Income','income','operating'],
    ['5000','Cleaning & Sanitation','expense','operating'],
    ['5010','Security Services','expense','operating'],
    ['5020','Electricity (Common Area)','expense','operating'],
    ['5030','Water (Common Area)','expense','operating'],
    ['5040','Lift Maintenance','expense','operating'],
    ['5050','Repairs & Maintenance','expense','operating'],
    ['5060','Insurance','expense','operating'],
    ['5070','Management Fee','expense','operating'],
    ['5080','Landscaping','expense','operating'],
    ['5090','Administrative Expenses','expense','operating'],
];

/** Fund → key account codes. */
const AR_CODE      = ['operating'=>'1100', 'sinking'=>'1110'];
const BANK_CODE    = ['operating'=>'1000', 'sinking'=>'1010'];
const INCOME_CODE  = ['operating'=>'4000', 'sinking'=>'4010'];
const RESERVE_CODE = ['operating'=>'3000', 'sinking'=>'3010'];
const ADVANCE_CODE = '2100';

function acctIsDebitNormal(string $type): bool {
    return in_array($type, ['asset','expense'], true);
}

/** Seed COA, fee types and doc counters for a property if not present. */
function acctEnsureSetup(PDO $db, int $propertyId): void {
    $stmt = $db->prepare("SELECT COUNT(*) FROM coa WHERE property_id = ?");
    $stmt->execute([$propertyId]);
    if ((int)$stmt->fetchColumn() === 0) {
        $ins = $db->prepare("INSERT IGNORE INTO coa (property_id, code, name, type, fund, is_system) VALUES (?,?,?,?,?,1)");
        foreach (COA_DEFAULTS as [$code, $name, $type, $fund]) {
            $ins->execute([$propertyId, $code, $name, $type, $fund]);
        }
    }
    // Fee types linked to income accounts.
    $stmt = $db->prepare("SELECT COUNT(*) FROM fee_types WHERE property_id = ?");
    $stmt->execute([$propertyId]);
    if ((int)$stmt->fetchColumn() === 0) {
        // Resolve income account ids directly (avoid recursing through coaId()).
        $codes = [];
        $q = $db->prepare("SELECT id, code FROM coa WHERE property_id = ? AND code IN ('4000','4010','4020')");
        $q->execute([$propertyId]);
        foreach ($q->fetchAll() as $r) $codes[$r['code']] = (int)$r['id'];
        $ins = $db->prepare("INSERT INTO fee_types (property_id, name, fund, income_coa_id, default_amount, taxable) VALUES (?,?,?,?,0,0)");
        $ins->execute([$propertyId, 'Monthly Maintenance Fee', 'operating', $codes['4000'] ?? null]);
        $ins->execute([$propertyId, 'Sinking Fund Contribution', 'sinking', $codes['4010'] ?? null]);
        $ins->execute([$propertyId, 'Late Payment Penalty', 'operating', $codes['4020'] ?? null]);
    }
    // Document counters.
    foreach (['invoice'=>'INV-','receipt'=>'RCP-','journal'=>'JE-'] as $docType => $prefix) {
        $db->prepare("INSERT IGNORE INTO doc_counters (property_id, doc_type, prefix, next_number, padding) VALUES (?,?,?,1,5)")
           ->execute([$propertyId, $docType, $prefix]);
    }
}

/** Resolve a COA id by code (seeds the chart first if missing). */
function coaId(PDO $db, int $propertyId, string $code): ?int {
    $stmt = $db->prepare("SELECT id FROM coa WHERE property_id = ? AND code = ?");
    $stmt->execute([$propertyId, $code]);
    $id = $stmt->fetchColumn();
    if ($id !== false) return (int)$id;
    acctEnsureSetup($db, $propertyId);
    $stmt->execute([$propertyId, $code]);
    $id = $stmt->fetchColumn();
    return $id !== false ? (int)$id : null;
}

/** Next document number (e.g. INV-00001). Increments the per-property counter. */
function nextDocNo(PDO $db, int $propertyId, string $docType): string {
    acctEnsureSetup($db, $propertyId);
    $stmt = $db->prepare("SELECT prefix, next_number, padding FROM doc_counters WHERE property_id = ? AND doc_type = ? FOR UPDATE");
    $stmt->execute([$propertyId, $docType]);
    $c = $stmt->fetch();
    if (!$c) {
        $prefix = strtoupper(substr($docType, 0, 3)) . '-';
        $db->prepare("INSERT INTO doc_counters (property_id, doc_type, prefix, next_number, padding) VALUES (?,?,?,1,5)")
           ->execute([$propertyId, $docType, $prefix]);
        $c = ['prefix'=>$prefix, 'next_number'=>1, 'padding'=>5];
    }
    $no = $c['prefix'] . str_pad((string)$c['next_number'], (int)$c['padding'], '0', STR_PAD_LEFT);
    $db->prepare("UPDATE doc_counters SET next_number = next_number + 1 WHERE property_id = ? AND doc_type = ?")
       ->execute([$propertyId, $docType]);
    return $no;
}

/**
 * Post a balanced journal entry.
 * @param array $lines [['coa_id'=>int,'debit'=>float,'credit'=>float,'unit_id'=>?int,'memo'=>?string], ...]
 * Does not commit — caller manages the transaction when posting with other writes.
 * @return int journal id
 */
function postJournal(PDO $db, int $propertyId, string $entryDate, string $description,
                     array $lines, ?int $createdBy = null, string $sourceType = 'manual',
                     ?int $sourceId = null, string $fund = 'operating', ?string $reference = null): int {
    $totalDr = 0.0; $totalCr = 0.0; $clean = [];
    foreach ($lines as $l) {
        $dr = round((float)($l['debit'] ?? 0), 2);
        $cr = round((float)($l['credit'] ?? 0), 2);
        if ($dr < 0 || $cr < 0) throw new RuntimeException('Journal amounts cannot be negative.');
        if ($dr == 0.0 && $cr == 0.0) continue;
        if ($dr > 0 && $cr > 0) throw new RuntimeException('A line cannot be both debit and credit.');
        $totalDr += $dr; $totalCr += $cr;
        $clean[] = ['coa_id'=>(int)$l['coa_id'], 'debit'=>$dr, 'credit'=>$cr, 'unit_id'=>$l['unit_id'] ?? null, 'memo'=>$l['memo'] ?? null];
    }
    if (count($clean) < 2) throw new RuntimeException('A journal entry needs at least two lines.');
    if (round($totalDr, 2) !== round($totalCr, 2)) {
        throw new RuntimeException(sprintf('Journal not balanced: debits %.2f vs credits %.2f.', $totalDr, $totalCr));
    }

    $stmt = $db->prepare("INSERT INTO journal_entries (property_id, entry_date, reference, description, source_type, source_id, fund, total_debit, total_credit, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)");
    $stmt->execute([$propertyId, $entryDate, $reference, $description, $sourceType, $sourceId, $fund, round($totalDr, 2), round($totalCr, 2), $createdBy]);
    $journalId = (int)$db->lastInsertId();

    $line = $db->prepare("INSERT INTO journal_lines (journal_id, coa_id, debit, credit, unit_id, memo) VALUES (?,?,?,?,?,?)");
    foreach ($clean as $c) {
        $line->execute([$journalId, $c['coa_id'], $c['debit'], $c['credit'], $c['unit_id'], $c['memo']]);
    }
    return $journalId;
}

/** Signed balance of one account (positive on its normal side) up to $asOf. */
function coaBalance(PDO $db, int $propertyId, int $coaId, ?string $asOf = null): float {
    $sql = "SELECT a.type, COALESCE(SUM(l.debit),0) dr, COALESCE(SUM(l.credit),0) cr
            FROM coa a
            LEFT JOIN journal_lines l ON l.coa_id = a.id
            LEFT JOIN journal_entries j ON j.id = l.journal_id" . ($asOf ? " AND j.entry_date <= ?" : "") . "
            WHERE a.id = ? AND a.property_id = ? GROUP BY a.id, a.type";
    $params = $asOf ? [$asOf, $coaId, $propertyId] : [$coaId, $propertyId];
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    if (!$row) return 0.0;
    $net = (float)$row['dr'] - (float)$row['cr'];
    return acctIsDebitNormal($row['type']) ? $net : -$net;
}

/** Convenience: balance of an account by code. */
function coaBalanceByCode(PDO $db, int $propertyId, string $code, ?string $asOf = null): float {
    $id = coaId($db, $propertyId, $code);
    return $id ? coaBalance($db, $propertyId, $id, $asOf) : 0.0;
}

/** Trial balance rows as of a date (debit-positive split into debit/credit columns). */
function trialBalance(PDO $db, int $propertyId, ?string $asOf = null): array {
    $sql = "SELECT a.code, a.name, a.type, a.fund,
                   COALESCE(SUM(l.debit),0) dr, COALESCE(SUM(l.credit),0) cr
            FROM coa a
            LEFT JOIN journal_lines l ON l.coa_id = a.id
            LEFT JOIN journal_entries j ON j.id = l.journal_id" . ($asOf ? " AND j.entry_date <= ?" : "") . "
            WHERE a.property_id = ?
            GROUP BY a.id, a.code, a.name, a.type, a.fund
            ORDER BY a.code";
    $params = $asOf ? [$asOf, $propertyId] : [$propertyId];
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $rows = [];
    foreach ($stmt->fetchAll() as $r) {
        $net = (float)$r['dr'] - (float)$r['cr'];
        $rows[] = ['code'=>$r['code'], 'name'=>$r['name'], 'type'=>$r['type'], 'fund'=>$r['fund'],
                   'debit'=>$net > 0 ? $net : 0.0, 'credit'=>$net < 0 ? -$net : 0.0];
    }
    return $rows;
}

/** Income & expenditure between two dates, optionally for one fund. */
function incomeExpenditure(PDO $db, int $propertyId, string $from, string $to, ?string $fund = null): array {
    $sql = "SELECT a.code, a.name, a.type, a.fund,
                   COALESCE(SUM(l.debit),0) dr, COALESCE(SUM(l.credit),0) cr
            FROM coa a
            LEFT JOIN journal_lines l ON l.coa_id = a.id
            LEFT JOIN journal_entries j ON j.id = l.journal_id AND j.entry_date BETWEEN ? AND ?
            WHERE a.property_id = ? AND a.type IN ('income','expense')" . ($fund ? " AND a.fund = ?" : "") . "
            GROUP BY a.code, a.name, a.type, a.fund ORDER BY a.code";
    $params = [$from, $to, $propertyId];
    if ($fund) $params[] = $fund;
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $income = 0.0; $expense = 0.0; $incomeRows = []; $expenseRows = [];
    foreach ($stmt->fetchAll() as $r) {
        if ($r['type'] === 'income') {
            $amt = (float)$r['cr'] - (float)$r['dr']; $income += $amt;
            $incomeRows[] = ['code'=>$r['code'],'name'=>$r['name'],'amount'=>$amt];
        } else {
            $amt = (float)$r['dr'] - (float)$r['cr']; $expense += $amt;
            $expenseRows[] = ['code'=>$r['code'],'name'=>$r['name'],'amount'=>$amt];
        }
    }
    return ['income'=>$income, 'expense'=>$expense, 'surplus'=>$income - $expense,
            'income_rows'=>$incomeRows, 'expense_rows'=>$expenseRows];
}

/** Total outstanding receivables (issued/partial/overdue invoices). */
function arOutstanding(PDO $db, int $propertyId): float {
    $stmt = $db->prepare("SELECT COALESCE(SUM(balance),0) FROM invoices WHERE property_id = ? AND status IN ('issued','partial','overdue')");
    $stmt->execute([$propertyId]);
    return (float)$stmt->fetchColumn();
}

/**
 * Issue an invoice and post its GL entry.
 * Per line: DR Accounts Receivable (by fund), CR income account.
 * @param array $lines [['fee_type_id'=>?int,'description'=>string,'quantity'=>float,'unit_price'=>float,'amount'=>float,'fund'=>'operating|sinking','income_coa_id'=>?int], ...]
 * @return int invoice id
 */
function issueInvoice(PDO $db, int $propertyId, int $unitId, array $lines,
                      string $invoiceDate, string $dueDate, ?string $billingPeriod,
                      ?string $notes, ?int $createdBy, string $sourceType = 'invoice'): int {
    $lines = array_values(array_filter($lines, fn($l) => round((float)$l['amount'], 2) > 0));
    if (!$lines) throw new RuntimeException('An invoice needs at least one charge.');
    $subtotal = round(array_sum(array_map(fn($l) => (float)$l['amount'], $lines)), 2);

    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        $invoiceNo = nextDocNo($db, $propertyId, 'invoice');
        $stmt = $db->prepare("INSERT INTO invoices (property_id, unit_id, invoice_no, invoice_date, due_date, billing_period, subtotal, tax_amount, total, amount_paid, balance, status, notes, created_by) VALUES (?,?,?,?,?,?,?,0,?,0,?,'issued',?,?)");
        $stmt->execute([$propertyId, $unitId, $invoiceNo, $invoiceDate, $dueDate, $billingPeriod, $subtotal, $subtotal, $subtotal, $notes, $createdBy]);
        $invoiceId = (int)$db->lastInsertId();

        $lineStmt = $db->prepare("INSERT INTO invoice_lines (invoice_id, fee_type_id, description, quantity, unit_price, amount, fund) VALUES (?,?,?,?,?,?,?)");
        $journalLines = [];
        foreach ($lines as $l) {
            $amt  = round((float)$l['amount'], 2);
            $fund = ($l['fund'] ?? 'operating') === 'sinking' ? 'sinking' : 'operating';
            $qty  = (float)($l['quantity'] ?? 1);
            $price = (float)($l['unit_price'] ?? $amt);
            $lineStmt->execute([$invoiceId, $l['fee_type_id'] ?? null, $l['description'], $qty, $price, $amt, $fund]);
            $incomeId = $l['income_coa_id'] ?? coaId($db, $propertyId, INCOME_CODE[$fund]);
            $journalLines[] = ['coa_id'=>coaId($db, $propertyId, AR_CODE[$fund]), 'debit'=>$amt, 'credit'=>0, 'unit_id'=>$unitId, 'memo'=>$l['description']];
            $journalLines[] = ['coa_id'=>$incomeId, 'credit'=>$amt, 'debit'=>0, 'unit_id'=>$unitId, 'memo'=>$l['description']];
        }
        $journalId = postJournal($db, $propertyId, $invoiceDate, "Invoice $invoiceNo", $journalLines, $createdBy, $sourceType, $invoiceId, 'operating', $invoiceNo);
        $db->prepare("UPDATE invoices SET journal_id = ? WHERE id = ?")->execute([$journalId, $invoiceId]);

        if ($own) $db->commit();
        return $invoiceId;
    } catch (Throwable $e) {
        if ($own) $db->rollBack();
        throw $e;
    }
}

/**
 * Opening-balance invoice (migration). DR A/R (by fund), CR Reserve/Accumulated Fund.
 * @return int invoice id
 */
function issueOpeningInvoice(PDO $db, int $propertyId, int $unitId, float $amount,
                             string $invoiceDate, ?string $dueDate, string $description,
                             string $fund, ?int $createdBy): int {
    $amount = round($amount, 2);
    if ($amount <= 0) throw new RuntimeException('Opening balance must be positive.');
    $fund = $fund === 'sinking' ? 'sinking' : 'operating';

    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        $invoiceNo = nextDocNo($db, $propertyId, 'invoice');
        $due = $dueDate ?: $invoiceDate;
        $stmt = $db->prepare("INSERT INTO invoices (property_id, unit_id, invoice_no, invoice_date, due_date, billing_period, subtotal, tax_amount, total, amount_paid, balance, status, notes, created_by) VALUES (?,?,?,?,?,NULL,?,0,?,0,?,'issued',?,?)");
        $stmt->execute([$propertyId, $unitId, $invoiceNo, $invoiceDate, $due, $amount, $amount, $amount, 'Opening balance (imported)', $createdBy]);
        $invoiceId = (int)$db->lastInsertId();
        $db->prepare("INSERT INTO invoice_lines (invoice_id, description, quantity, unit_price, amount, fund) VALUES (?,?,1,?,?,?)")
           ->execute([$invoiceId, $description, $amount, $amount, $fund]);
        $journalLines = [
            ['coa_id'=>coaId($db, $propertyId, AR_CODE[$fund]), 'debit'=>$amount, 'credit'=>0, 'unit_id'=>$unitId, 'memo'=>$description],
            ['coa_id'=>coaId($db, $propertyId, RESERVE_CODE[$fund]), 'credit'=>$amount, 'debit'=>0, 'unit_id'=>$unitId, 'memo'=>'Opening A/R'],
        ];
        $journalId = postJournal($db, $propertyId, $invoiceDate, "Opening balance $invoiceNo", $journalLines, $createdBy, 'opening', $invoiceId, $fund, $invoiceNo);
        $db->prepare("UPDATE invoices SET journal_id = ? WHERE id = ?")->execute([$journalId, $invoiceId]);
        if ($own) $db->commit();
        return $invoiceId;
    } catch (Throwable $e) {
        if ($own) $db->rollBack();
        throw $e;
    }
}

/** Refresh an invoice's paid/balance/status from its allocations. */
function recomputeInvoice(PDO $db, int $invoiceId): void {
    $stmt = $db->prepare("SELECT total FROM invoices WHERE id = ?");
    $stmt->execute([$invoiceId]);
    $total = (float)$stmt->fetchColumn();
    $stmt = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM receipt_allocations WHERE invoice_id = ?");
    $stmt->execute([$invoiceId]);
    $paid = round((float)$stmt->fetchColumn(), 2);
    $balance = round($total - $paid, 2);
    $status = $balance <= 0.001 ? 'paid' : ($paid > 0 ? 'partial' : 'issued');
    $db->prepare("UPDATE invoices SET amount_paid = ?, balance = ?, status = ? WHERE id = ?")
       ->execute([$paid, max(0, $balance), $status, $invoiceId]);
}

/**
 * Record a receipt and allocate it to invoices.
 * DR Bank; CR Accounts Receivable per allocated invoice's fund; CR Advance Payments for any unallocated remainder.
 * @param array $allocations [invoice_id => amount, ...]
 * @return int receipt id
 */
function recordReceipt(PDO $db, int $propertyId, int $unitId, float $amount, string $method,
                       ?string $reference, ?int $bankCoaId, string $receiptDate,
                       array $allocations, ?int $createdBy): int {
    $amount = round($amount, 2);
    if ($amount <= 0) throw new RuntimeException('Receipt amount must be positive.');

    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        if (!$bankCoaId) $bankCoaId = coaId($db, $propertyId, BANK_CODE['operating']);
        $allocTotal = 0.0; $journalLines = [];
        $journalLines[] = ['coa_id'=>$bankCoaId, 'debit'=>$amount, 'credit'=>0, 'unit_id'=>$unitId, 'memo'=>"Receipt"];

        // Validate + lock invoices, build CR lines per fund.
        $apply = [];
        foreach ($allocations as $invId => $alloc) {
            $alloc = round((float)$alloc, 2);
            if ($alloc <= 0) continue;
            $stmt = $db->prepare("SELECT * FROM invoices WHERE id = ? AND property_id = ? FOR UPDATE");
            $stmt->execute([(int)$invId, $propertyId]);
            $inv = $stmt->fetch();
            if (!$inv) throw new RuntimeException("Invoice #$invId not found.");
            if ($alloc > (float)$inv['balance'] + 0.001) {
                throw new RuntimeException("Allocation {$alloc} exceeds balance on {$inv['invoice_no']}.");
            }
            // Determine the invoice's predominant fund from its lines.
            $f = $db->prepare("SELECT fund, SUM(amount) a FROM invoice_lines WHERE invoice_id = ? GROUP BY fund ORDER BY a DESC LIMIT 1");
            $f->execute([(int)$invId]);
            $fund = $f->fetchColumn() ?: 'operating';
            $journalLines[] = ['coa_id'=>coaId($db, $propertyId, AR_CODE[$fund]), 'credit'=>$alloc, 'debit'=>0, 'unit_id'=>$unitId, 'memo'=>"Invoice {$inv['invoice_no']}"];
            $apply[(int)$invId] = $alloc;
            $allocTotal += $alloc;
        }
        $allocTotal = round($allocTotal, 2);
        $unallocated = round($amount - $allocTotal, 2);
        if ($unallocated < 0) throw new RuntimeException('Allocations exceed the receipt amount.');
        if ($unallocated > 0) {
            $journalLines[] = ['coa_id'=>coaId($db, $propertyId, ADVANCE_CODE), 'credit'=>$unallocated, 'debit'=>0, 'unit_id'=>$unitId, 'memo'=>'Advance payment'];
        }

        $receiptNo = nextDocNo($db, $propertyId, 'receipt');
        $stmt = $db->prepare("INSERT INTO receipts (property_id, unit_id, receipt_no, receipt_date, amount, unallocated, method, reference, bank_coa_id, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)");
        $stmt->execute([$propertyId, $unitId, $receiptNo, $receiptDate, $amount, $unallocated, $method, $reference, $bankCoaId, $createdBy]);
        $receiptId = (int)$db->lastInsertId();

        $allocStmt = $db->prepare("INSERT INTO receipt_allocations (receipt_id, invoice_id, amount) VALUES (?,?,?)");
        foreach ($apply as $invId => $alloc) {
            $allocStmt->execute([$receiptId, $invId, $alloc]);
            recomputeInvoice($db, $invId);
        }

        $journalId = postJournal($db, $propertyId, $receiptDate, "Receipt $receiptNo", $journalLines, $createdBy, 'receipt', $receiptId, 'operating', $receiptNo);
        $db->prepare("UPDATE receipts SET journal_id = ? WHERE id = ?")->execute([$journalId, $receiptId]);

        if ($own) $db->commit();
        return $receiptId;
    } catch (Throwable $e) {
        if ($own) $db->rollBack();
        throw $e;
    }
}

/** Record an expense paid from a bank account (DR expense, CR bank). @return int journal id */
function recordExpense(PDO $db, int $propertyId, int $expenseCoaId, float $amount,
                       int $bankCoaId, string $entryDate, string $description, ?int $createdBy): int {
    $amount = round($amount, 2);
    if ($amount <= 0) throw new RuntimeException('Expense amount must be positive.');
    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        $journalId = postJournal($db, $propertyId, $entryDate, $description, [
            ['coa_id'=>$expenseCoaId, 'debit'=>$amount, 'credit'=>0, 'memo'=>$description],
            ['coa_id'=>$bankCoaId,    'credit'=>$amount, 'debit'=>0, 'memo'=>$description],
        ], $createdBy, 'manual', null, 'operating');
        if ($own) $db->commit();
        return $journalId;
    } catch (Throwable $e) {
        if ($own) $db->rollBack();
        throw $e;
    }
}

/** Format a number as Malaysian Ringgit. */
function money(float $amount): string {
    return 'RM ' . number_format($amount, 2);
}
