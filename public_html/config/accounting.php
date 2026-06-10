<?php
// ============================================================
// BuildingOps — Accounting Engine (double-entry GL)
// Every financial event posts a balanced journal entry.
// ============================================================

/** Default chart of accounts seeded per property on first use. */
const GL_DEFAULT_ACCOUNTS = [
    ['1000','Cash in Hand','asset'],
    ['1010','Bank — Maintenance Account','asset'],
    ['1020','Bank — Sinking Fund Account','asset'],
    ['1100','Accounts Receivable','asset'],
    ['2000','Accounts Payable','liability'],
    ['3000','Accumulated Funds','equity'],
    ['4000','Maintenance Fee Income','income'],
    ['4010','Sinking Fund Contribution','income'],
    ['4020','Other Income','income'],
    ['5000','Repairs & Maintenance','expense'],
    ['5010','Utilities','expense'],
    ['5020','Salaries & Wages','expense'],
    ['5030','Security','expense'],
    ['5040','Cleaning','expense'],
    ['5900','Other Expenses','expense'],
];

/** Account types whose balance increases on the debit side. */
function glIsDebitNormal(string $type): bool {
    return in_array($type, ['asset','expense'], true);
}

/** Ensure the property has a chart of accounts; seed defaults if empty. */
function glEnsureAccounts(PDO $db, int $propertyId): void {
    $stmt = $db->prepare("SELECT COUNT(*) FROM gl_accounts WHERE property_id = ?");
    $stmt->execute([$propertyId]);
    if ((int)$stmt->fetchColumn() > 0) return;

    $ins = $db->prepare("INSERT IGNORE INTO gl_accounts (property_id, code, name, type) VALUES (?,?,?,?)");
    foreach (GL_DEFAULT_ACCOUNTS as [$code, $name, $type]) {
        $ins->execute([$propertyId, $code, $name, $type]);
    }
}

/** Resolve a GL account id by code (seeds the chart first if needed). */
function glAccountId(PDO $db, int $propertyId, string $code): ?int {
    glEnsureAccounts($db, $propertyId);
    $stmt = $db->prepare("SELECT id FROM gl_accounts WHERE property_id = ? AND code = ?");
    $stmt->execute([$propertyId, $code]);
    $id = $stmt->fetchColumn();
    return $id !== false ? (int)$id : null;
}

/**
 * Post a balanced journal entry.
 *
 * @param array $lines  [['account_id'=>int,'debit'=>float,'credit'=>float,'memo'=>?string], ...]
 * @throws RuntimeException if the entry is empty or debits != credits.
 * @return int  journal id
 *
 * Caller is responsible for the surrounding transaction when posting
 * alongside other writes (e.g. an invoice). postJournal does not commit.
 */
function postJournal(PDO $db, int $propertyId, string $entryDate, string $memo,
                     array $lines, ?int $postedBy = null,
                     string $sourceType = 'manual', ?int $sourceId = null): int {
    $totalDr = 0.0; $totalCr = 0.0; $clean = [];
    foreach ($lines as $l) {
        $dr = round((float)($l['debit'] ?? 0), 2);
        $cr = round((float)($l['credit'] ?? 0), 2);
        if ($dr < 0 || $cr < 0) throw new RuntimeException('Journal amounts cannot be negative.');
        if ($dr == 0.0 && $cr == 0.0) continue;            // skip empty lines
        if ($dr > 0 && $cr > 0) throw new RuntimeException('A line cannot be both debit and credit.');
        $totalDr += $dr; $totalCr += $cr;
        $clean[] = ['account_id' => (int)$l['account_id'], 'debit' => $dr, 'credit' => $cr, 'memo' => $l['memo'] ?? null];
    }
    if (count($clean) < 2) throw new RuntimeException('A journal entry needs at least two lines.');
    if (round($totalDr, 2) !== round($totalCr, 2)) {
        throw new RuntimeException(sprintf('Journal not balanced: debits %.2f vs credits %.2f.', $totalDr, $totalCr));
    }

    $stmt = $db->prepare("INSERT INTO gl_journal (property_id, entry_date, memo, source_type, source_id, posted_by) VALUES (?,?,?,?,?,?)");
    $stmt->execute([$propertyId, $entryDate, $memo, $sourceType, $sourceId, $postedBy]);
    $journalId = (int)$db->lastInsertId();

    $line = $db->prepare("INSERT INTO gl_journal_lines (journal_id, account_id, debit, credit, memo) VALUES (?,?,?,?,?)");
    foreach ($clean as $c) {
        $line->execute([$journalId, $c['account_id'], $c['debit'], $c['credit'], $c['memo']]);
    }
    return $journalId;
}

/** Signed balance of one account (positive = on its normal side) up to $asOf (inclusive). */
function glAccountBalance(PDO $db, int $propertyId, int $accountId, ?string $asOf = null): float {
    $sql = "SELECT a.type, COALESCE(SUM(l.debit),0) dr, COALESCE(SUM(l.credit),0) cr
            FROM gl_accounts a
            LEFT JOIN gl_journal_lines l ON l.account_id = a.id
            LEFT JOIN gl_journal j ON j.id = l.journal_id" . ($asOf ? " AND j.entry_date <= ?" : "") . "
            WHERE a.id = ? AND a.property_id = ? GROUP BY a.id, a.type";
    $params = $asOf ? [$asOf, $accountId, $propertyId] : [$accountId, $propertyId];
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    if (!$row) return 0.0;
    $net = (float)$row['dr'] - (float)$row['cr'];
    return glIsDebitNormal($row['type']) ? $net : -$net;
}

/** Trial balance rows: each account with its debit/credit balance as of a date. */
function glTrialBalance(PDO $db, int $propertyId, ?string $asOf = null): array {
    $sql = "SELECT a.id, a.code, a.name, a.type,
                   COALESCE(SUM(l.debit),0) dr, COALESCE(SUM(l.credit),0) cr
            FROM gl_accounts a
            LEFT JOIN gl_journal_lines l ON l.account_id = a.id
            LEFT JOIN gl_journal j ON j.id = l.journal_id" . ($asOf ? " AND j.entry_date <= ?" : "") . "
            WHERE a.property_id = ?
            GROUP BY a.id, a.code, a.name, a.type
            ORDER BY a.code";
    $params = $asOf ? [$asOf, $propertyId] : [$propertyId];
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $rows = [];
    foreach ($stmt->fetchAll() as $r) {
        $net = (float)$r['dr'] - (float)$r['cr'];          // debit-positive
        $rows[] = [
            'code' => $r['code'], 'name' => $r['name'], 'type' => $r['type'],
            'debit'  => $net > 0 ? $net : 0.0,
            'credit' => $net < 0 ? -$net : 0.0,
        ];
    }
    return $rows;
}

/**
 * Income & expenditure totals between two dates (inclusive).
 * @return array ['income'=>float, 'expense'=>float, 'surplus'=>float, 'income_rows'=>[], 'expense_rows'=>[]]
 */
function glIncomeExpenditure(PDO $db, int $propertyId, string $from, string $to): array {
    $stmt = $db->prepare(
        "SELECT a.code, a.name, a.type,
                COALESCE(SUM(l.debit),0) dr, COALESCE(SUM(l.credit),0) cr
         FROM gl_accounts a
         LEFT JOIN gl_journal_lines l ON l.account_id = a.id
         LEFT JOIN gl_journal j ON j.id = l.journal_id AND j.entry_date BETWEEN ? AND ?
         WHERE a.property_id = ? AND a.type IN ('income','expense')
         GROUP BY a.code, a.name, a.type
         ORDER BY a.code");
    $stmt->execute([$from, $to, $propertyId]);
    $income = 0.0; $expense = 0.0; $incomeRows = []; $expenseRows = [];
    foreach ($stmt->fetchAll() as $r) {
        if ($r['type'] === 'income') {
            $amt = (float)$r['cr'] - (float)$r['dr'];
            $income += $amt;
            $incomeRows[] = ['code'=>$r['code'],'name'=>$r['name'],'amount'=>$amt];
        } else {
            $amt = (float)$r['dr'] - (float)$r['cr'];
            $expense += $amt;
            $expenseRows[] = ['code'=>$r['code'],'name'=>$r['name'],'amount'=>$amt];
        }
    }
    return ['income'=>$income, 'expense'=>$expense, 'surplus'=>$income - $expense,
            'income_rows'=>$incomeRows, 'expense_rows'=>$expenseRows];
}

/** Outstanding accounts-receivable total (unpaid + partial invoices). */
function arOutstanding(PDO $db, int $propertyId): float {
    $stmt = $db->prepare("SELECT COALESCE(SUM(total - amount_paid),0) FROM billing_invoices WHERE property_id = ? AND status IN ('unpaid','partial')");
    $stmt->execute([$propertyId]);
    return (float)$stmt->fetchColumn();
}

/**
 * Issue an invoice and post its GL entry (DR Accounts Receivable, CR income accounts).
 *
 * @param array $lines  [['charge_type'=>string,'description'=>string,'amount'=>float], ...]
 * @return int invoice id
 */
function issueInvoice(PDO $db, int $propertyId, int $unitId, ?int $residentUserId,
                      string $invoiceNo, ?string $period, string $issueDate, ?string $dueDate,
                      array $lines, ?string $notes, ?int $createdBy): int {
    $lines = array_values(array_filter($lines, fn($l) => round((float)$l['amount'], 2) > 0));
    if (!$lines) throw new RuntimeException('An invoice needs at least one charge.');
    $total = round(array_sum(array_map(fn($l) => (float)$l['amount'], $lines)), 2);

    // Map each charge type to its income account.
    $incomeCode = ['maintenance'=>'4000','sinking_fund'=>'4010','late_fee'=>'4020','other'=>'4020'];
    $arId = glAccountId($db, $propertyId, '1100');

    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        $stmt = $db->prepare("INSERT INTO billing_invoices (property_id, unit_id, resident_user_id, invoice_no, period, issue_date, due_date, total, status, notes, created_by) VALUES (?,?,?,?,?,?,?,?,'unpaid',?,?)");
        $stmt->execute([$propertyId, $unitId, $residentUserId, $invoiceNo, $period, $issueDate, $dueDate, $total, $notes, $createdBy]);
        $invoiceId = (int)$db->lastInsertId();

        $lineStmt = $db->prepare("INSERT INTO billing_invoice_lines (invoice_id, charge_type, description, amount) VALUES (?,?,?,?)");
        $journalLines = [['account_id'=>$arId, 'debit'=>$total, 'credit'=>0, 'memo'=>"Invoice $invoiceNo"]];
        foreach ($lines as $l) {
            $amt = round((float)$l['amount'], 2);
            $type = $l['charge_type'] ?? 'other';
            $lineStmt->execute([$invoiceId, $type, $l['description'], $amt]);
            $journalLines[] = ['account_id'=>glAccountId($db, $propertyId, $incomeCode[$type] ?? '4020'),
                               'credit'=>$amt, 'debit'=>0, 'memo'=>$l['description']];
        }

        $journalId = postJournal($db, $propertyId, $issueDate, "Invoice $invoiceNo", $journalLines, $createdBy, 'invoice', $invoiceId);
        $db->prepare("UPDATE billing_invoices SET journal_id = ? WHERE id = ?")->execute([$journalId, $invoiceId]);

        if ($own) $db->commit();
        return $invoiceId;
    } catch (Throwable $e) {
        if ($own) $db->rollBack();
        throw $e;
    }
}

/**
 * Record a payment against an invoice and post the GL entry
 * (DR Cash/Bank, CR Accounts Receivable). Updates invoice paid total & status.
 *
 * @return int payment id
 */
function recordPayment(PDO $db, int $propertyId, int $invoiceId, float $amount,
                       string $method, ?string $reference, string $paidAt, ?int $recordedBy): int {
    $amount = round($amount, 2);
    if ($amount <= 0) throw new RuntimeException('Payment amount must be positive.');

    // Cash account depends on tender method.
    $cashCode = $method === 'cash' ? '1000' : '1010';
    $cashId = glAccountId($db, $propertyId, $cashCode);
    $arId   = glAccountId($db, $propertyId, '1100');

    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        $stmt = $db->prepare("SELECT * FROM billing_invoices WHERE id = ? AND property_id = ? FOR UPDATE");
        $stmt->execute([$invoiceId, $propertyId]);
        $inv = $stmt->fetch();
        if (!$inv) throw new RuntimeException('Invoice not found.');
        if ($inv['status'] === 'void') throw new RuntimeException('Cannot pay a voided invoice.');

        $outstanding = round((float)$inv['total'] - (float)$inv['amount_paid'], 2);
        if ($amount > $outstanding + 0.001) {
            throw new RuntimeException(sprintf('Payment %.2f exceeds the outstanding balance %.2f.', $amount, $outstanding));
        }

        $stmt = $db->prepare("INSERT INTO billing_payments (property_id, invoice_id, unit_id, amount, method, reference, paid_at, recorded_by) VALUES (?,?,?,?,?,?,?,?)");
        $stmt->execute([$propertyId, $invoiceId, $inv['unit_id'], $amount, $method, $reference, $paidAt, $recordedBy]);
        $paymentId = (int)$db->lastInsertId();

        $journalId = postJournal($db, $propertyId, $paidAt, "Payment for {$inv['invoice_no']}", [
            ['account_id'=>$cashId, 'debit'=>$amount, 'credit'=>0, 'memo'=>"Receipt {$reference}"],
            ['account_id'=>$arId,   'credit'=>$amount, 'debit'=>0, 'memo'=>"Invoice {$inv['invoice_no']}"],
        ], $recordedBy, 'payment', $paymentId);
        $db->prepare("UPDATE billing_payments SET journal_id = ? WHERE id = ?")->execute([$journalId, $paymentId]);

        $newPaid = round((float)$inv['amount_paid'] + $amount, 2);
        $newStatus = $newPaid >= (float)$inv['total'] - 0.001 ? 'paid' : 'partial';
        $db->prepare("UPDATE billing_invoices SET amount_paid = ?, status = ? WHERE id = ?")->execute([$newPaid, $newStatus, $invoiceId]);

        if ($own) $db->commit();
        return $paymentId;
    } catch (Throwable $e) {
        if ($own) $db->rollBack();
        throw $e;
    }
}

/**
 * Record an expense paid from cash/bank (DR expense account, CR Cash/Bank).
 * @return int journal id
 */
function recordExpense(PDO $db, int $propertyId, int $expenseAccountId, float $amount,
                       string $payFromCode, string $entryDate, string $memo, ?int $postedBy): int {
    $amount = round($amount, 2);
    if ($amount <= 0) throw new RuntimeException('Expense amount must be positive.');
    $cashId = glAccountId($db, $propertyId, $payFromCode);

    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        $journalId = postJournal($db, $propertyId, $entryDate, $memo, [
            ['account_id'=>$expenseAccountId, 'debit'=>$amount, 'credit'=>0, 'memo'=>$memo],
            ['account_id'=>$cashId,           'credit'=>$amount, 'debit'=>0, 'memo'=>$memo],
        ], $postedBy, 'expense', null);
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

/**
 * Create an opening-balance invoice during data migration.
 * Unlike issueInvoice() this credits Accumulated Funds (equity), not
 * income, so importing historic arrears does not inflate current income.
 * @return int invoice id
 */
function issueOpeningInvoice(PDO $db, int $propertyId, int $unitId, ?int $residentUserId,
                             string $invoiceNo, string $issueDate, ?string $dueDate,
                             float $amount, string $description, ?int $createdBy): int {
    $amount = round($amount, 2);
    if ($amount <= 0) throw new RuntimeException('Opening balance must be positive.');
    $arId     = glAccountId($db, $propertyId, '1100');
    $equityId = glAccountId($db, $propertyId, '3000');

    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        $stmt = $db->prepare("INSERT INTO billing_invoices (property_id, unit_id, resident_user_id, invoice_no, period, issue_date, due_date, total, status, notes, created_by) VALUES (?,?,?,?,NULL,?,?,?,'unpaid',?,?)");
        $stmt->execute([$propertyId, $unitId, $residentUserId, $invoiceNo, $issueDate, $dueDate, $amount, 'Opening balance (imported)', $createdBy]);
        $invoiceId = (int)$db->lastInsertId();
        $db->prepare("INSERT INTO billing_invoice_lines (invoice_id, charge_type, description, amount) VALUES (?,?,?,?)")
           ->execute([$invoiceId, 'other', $description, $amount]);
        $journalId = postJournal($db, $propertyId, $issueDate, "Opening balance $invoiceNo", [
            ['account_id'=>$arId,     'debit'=>$amount, 'credit'=>0, 'memo'=>$description],
            ['account_id'=>$equityId, 'credit'=>$amount, 'debit'=>0, 'memo'=>'Opening A/R'],
        ], $createdBy, 'invoice', $invoiceId);
        $db->prepare("UPDATE billing_invoices SET journal_id = ? WHERE id = ?")->execute([$journalId, $invoiceId]);
        if ($own) $db->commit();
        return $invoiceId;
    } catch (Throwable $e) {
        if ($own) $db->rollBack();
        throw $e;
    }
}
