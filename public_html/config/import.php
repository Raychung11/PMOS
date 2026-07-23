<?php
// ============================================================
// BuildingOps — CSV Import Engine
// Parse → evaluate (validate) → preview → commit.
// Supports: units, residents, invoices (opening balances), accounts (COA).
// ============================================================
require_once __DIR__ . '/accounting.php';

/** Import type configuration: expected columns, required subset, sample row. */
function importTypes(): array {
    return [
        'units' => [
            'label'    => 'Units',
            'columns'  => ['unit_no','block','floor','unit_type','status','monthly_maintenance','monthly_sinking','built_up_sqft','share_units'],
            'required' => ['unit_no'],
            'sample'   => ['A-01-01','A','1','3 Bedroom','occupied','250.00','50.00','1100','10'],
            'preview'  => ['unit_no','block','status','monthly_maintenance','monthly_sinking'],
        ],
        'residents' => [
            'label'    => 'Residents',
            'columns'  => ['full_name','email','phone','unit_no','ic_no','vehicle_no','status'],
            'required' => ['full_name','email','unit_no'],
            'sample'   => ['Ali Hassan','ali@example.my','0123456789','A-01-01','900101-01-1234','WKL1234','active'],
            'preview'  => ['full_name','email','unit_no','status'],
        ],
        'invoices' => [
            'label'    => 'Invoices / Opening Balances',
            'columns'  => ['unit_no','amount','description','fund','issue_date','due_date'],
            'required' => ['unit_no','amount'],
            'sample'   => ['A-01-01','300.00','Arrears brought forward','operating','2026-01-01','2026-01-15'],
            'preview'  => ['unit_no','amount','fund','description'],
        ],
        'accounts' => [
            'label'    => 'Chart of Accounts',
            'columns'  => ['code','name','type','fund'],
            'required' => ['code','name','type'],
            'sample'   => ['6000','Insurance','expense','operating'],
            'preview'  => ['code','name','type','fund'],
        ],
    ];
}

/** Stream a downloadable CSV template (header + one sample row) for a type. */
function importTemplate(string $type): void {
    $cfg = importTypes()[$type] ?? null;
    if (!$cfg) { http_response_code(404); exit('Unknown import type.'); }
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $type . '_template.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, $cfg['columns']);
    fputcsv($out, $cfg['sample']);
    fclose($out);
    exit;
}

/** Parse a CSV file into ['header'=>[], 'rows'=>[assoc...]]. */
function importParse(string $path): array {
    $header = []; $rows = [];
    if (($h = fopen($path, 'r')) === false) return ['header'=>$header, 'rows'=>$rows];
    $first = true;
    while (($d = fgetcsv($h, 0, ',')) !== false) {
        if ($first) {
            $header = array_map(fn($c) => strtolower(trim(str_replace(' ', '_', preg_replace('/^\xEF\xBB\xBF/', '', $c)))), $d);
            $first = false;
            continue;
        }
        if (count(array_filter($d, fn($v) => trim((string)$v) !== '')) === 0) continue;
        $row = [];
        foreach ($header as $i => $key) { $row[$key] = isset($d[$i]) ? trim((string)$d[$i]) : ''; }
        $rows[] = $row;
        if (count($rows) >= 5000) break;
    }
    fclose($h);
    return ['header'=>$header, 'rows'=>$rows];
}

/** Which required headers are missing from the uploaded file. */
function importMissingHeaders(string $type, array $header): array {
    $cfg = importTypes()[$type] ?? null;
    if (!$cfg) return [];
    return array_values(array_diff($cfg['required'], $header));
}

/**
 * Validate every parsed row.
 * Status: ok = will import, skip = exists / duplicate-in-file, error = invalid.
 */
function importEvaluate(PDO $db, int $propertyId, string $type, array $parsed): array {
    $rows = $parsed['rows'];
    $out = []; $ok = 0; $skip = 0; $err = 0;

    $unitMap = [];
    $stmt = $db->prepare("SELECT id, unit_no FROM units WHERE property_id = ?");
    $stmt->execute([$propertyId]);
    foreach ($stmt->fetchAll() as $u) $unitMap[strtoupper($u['unit_no'])] = (int)$u['id'];

    $emailSet = [];
    if ($type === 'residents') {
        foreach ($db->query("SELECT email FROM users WHERE email IS NOT NULL")->fetchAll() as $r) {
            if ($r['email']) $emailSet[strtolower($r['email'])] = true;
        }
    }
    $codeSet = [];
    if ($type === 'accounts') {
        acctEnsureSetup($db, $propertyId);
        $stmt = $db->prepare("SELECT code FROM coa WHERE property_id = ?");
        $stmt->execute([$propertyId]);
        foreach ($stmt->fetchAll() as $r) $codeSet[strtoupper($r['code'])] = true;
    }

    $seen = [];
    foreach ($rows as $row) {
        $eval = importEvaluateRow($type, $row, $unitMap, $emailSet, $codeSet, $seen);
        if     ($eval['status'] === 'ok')   $ok++;
        elseif ($eval['status'] === 'skip') $skip++;
        else                                $err++;
        $out[] = $eval;
    }
    return ['rows'=>$out, 'counts'=>['ok'=>$ok, 'skip'=>$skip, 'error'=>$err]];
}

/** Validate a single row by type. */
function importEvaluateRow(string $type, array $row, array $unitMap, array $emailSet, array $codeSet, array &$seen): array {
    $mk = fn($fields, $status, $msg = '') => ['fields'=>$fields, 'status'=>$status, 'message'=>$msg];

    switch ($type) {
        case 'units':
            $unitNo = trim($row['unit_no'] ?? '');
            $status = strtolower(trim($row['status'] ?? 'vacant')) ?: 'vacant';
            $fields = [
                'unit_no' => $unitNo,
                'block'   => strtoupper(trim($row['block'] ?? '')),
                'floor'   => (int)($row['floor'] ?? 0),
                'unit_type' => trim($row['unit_type'] ?? ''),
                'status'  => $status,
                'monthly_maintenance' => round((float)($row['monthly_maintenance'] ?? 0), 2),
                'monthly_sinking'     => round((float)($row['monthly_sinking'] ?? 0), 2),
                'built_up_sqft' => round((float)($row['built_up_sqft'] ?? 0), 2),
                'share_units'   => round((float)($row['share_units'] ?? 0), 2),
            ];
            if ($unitNo === '') return $mk($fields, 'error', 'Unit no is required.');
            if (!in_array($status, ['occupied','vacant'], true)) return $mk($fields, 'error', 'Status must be occupied or vacant.');
            $key = 'u:' . strtoupper($unitNo);
            if (isset($seen[$key])) return $mk($fields, 'skip', 'Duplicate in file.');
            $seen[$key] = true;
            if (isset($unitMap[strtoupper($unitNo)])) return $mk($fields, 'skip', 'Unit already exists.');
            return $mk($fields, 'ok');

        case 'residents':
            $name  = trim($row['full_name'] ?? '');
            $email = strtolower(trim($row['email'] ?? ''));
            $unitNo = trim($row['unit_no'] ?? '');
            $status = strtolower(trim($row['status'] ?? 'pending')) ?: 'pending';
            $fields = [
                'full_name' => $name, 'email' => $email,
                'phone' => trim($row['phone'] ?? ''),
                'unit_no' => $unitNo,
                'ic_no' => trim($row['ic_no'] ?? ''),
                'vehicle_no' => strtoupper(trim($row['vehicle_no'] ?? '')),
                'status' => in_array($status, ['active','pending','inactive'], true) ? $status : 'pending',
                'unit_id' => $unitMap[strtoupper($unitNo)] ?? null,
            ];
            if ($name === '' || $email === '' || $unitNo === '') return $mk($fields, 'error', 'Name, email and unit no are required.');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return $mk($fields, 'error', 'Invalid email.');
            if (!$fields['unit_id']) return $mk($fields, 'error', "Unit '$unitNo' not found.");
            $key = 'e:' . $email;
            if (isset($seen[$key])) return $mk($fields, 'skip', 'Duplicate email in file.');
            $seen[$key] = true;
            if (isset($emailSet[$email])) return $mk($fields, 'skip', 'Email already registered.');
            return $mk($fields, 'ok');

        case 'invoices':
            $unitNo = trim($row['unit_no'] ?? '');
            $amount = round((float)($row['amount'] ?? 0), 2);
            $fund   = strtolower(trim($row['fund'] ?? 'operating'));
            $fields = [
                'unit_no' => $unitNo,
                'unit_id' => $unitMap[strtoupper($unitNo)] ?? null,
                'amount' => $amount,
                'fund'   => in_array($fund, ['operating','sinking'], true) ? $fund : 'operating',
                'description' => trim($row['description'] ?? '') ?: 'Opening balance',
                'issue_date' => trim($row['issue_date'] ?? '') ?: date('Y-m-d'),
                'due_date' => trim($row['due_date'] ?? '') ?: null,
            ];
            if ($unitNo === '') return $mk($fields, 'error', 'Unit no is required.');
            if (!$fields['unit_id']) return $mk($fields, 'error', "Unit '$unitNo' not found.");
            if ($amount <= 0) return $mk($fields, 'error', 'Amount must be greater than zero.');
            return $mk($fields, 'ok');

        case 'accounts':
            $code = strtoupper(trim($row['code'] ?? ''));
            $name = trim($row['name'] ?? '');
            $atype = strtolower(trim($row['type'] ?? ''));
            $fund  = strtolower(trim($row['fund'] ?? 'operating'));
            $fields = ['code'=>$code, 'name'=>$name, 'type'=>$atype, 'fund'=>in_array($fund, ['operating','sinking','both'], true) ? $fund : 'operating'];
            if ($code === '' || $name === '') return $mk($fields, 'error', 'Code and name are required.');
            if (!in_array($atype, ['asset','liability','equity','income','expense'], true)) return $mk($fields, 'error', 'Invalid account type.');
            $key = 'c:' . $code;
            if (isset($seen[$key])) return $mk($fields, 'skip', 'Duplicate code in file.');
            $seen[$key] = true;
            if (isset($codeSet[$code])) return $mk($fields, 'skip', 'Account code already exists.');
            return $mk($fields, 'ok');
    }
    return $mk([], 'error', 'Unknown type.');
}

/**
 * Import the valid rows. Re-evaluates first so the commit reflects current DB state.
 * For residents, returns the generated temporary passwords.
 */
function importCommit(PDO $db, int $propertyId, string $type, array $parsed, ?int $userId): array {
    $eval = importEvaluate($db, $propertyId, $type, $parsed);
    $created = 0; $skipped = $eval['counts']['skip']; $failed = 0; $errors = []; $credentials = [];

    foreach ($eval['rows'] as $r) {
        if ($r['status'] !== 'ok') continue;
        $f = $r['fields'];
        try {
            switch ($type) {
                case 'units':
                    $db->prepare("INSERT INTO units (property_id, unit_no, block, floor, unit_type, status) VALUES (?,?,?,?,?,?)")
                       ->execute([$propertyId, $f['unit_no'], $f['block'], $f['floor'], $f['unit_type'], $f['status']]);
                    $newUnitId = (int)$db->lastInsertId();
                    if ($f['monthly_maintenance'] > 0 || $f['monthly_sinking'] > 0 || $f['built_up_sqft'] > 0 || $f['share_units'] > 0) {
                        $db->prepare("INSERT INTO unit_billing (unit_id, property_id, built_up_sqft, share_units, monthly_maintenance, monthly_sinking) VALUES (?,?,?,?,?,?)")
                           ->execute([$newUnitId, $propertyId, $f['built_up_sqft'], $f['share_units'], $f['monthly_maintenance'], $f['monthly_sinking']]);
                    }
                    $created++;
                    break;

                case 'residents':
                    $tempPw = bin2hex(random_bytes(4));
                    $hash = password_hash($tempPw, PASSWORD_DEFAULT);
                    $db->prepare("INSERT INTO users (property_id, unit_id, role, full_name, email, phone, whatsapp_no, password_hash, ic_no, vehicle_no, status) VALUES (?,?,'resident',?,?,?,?,?,?,?,?)")
                       ->execute([$propertyId, $f['unit_id'], $f['full_name'], $f['email'], $f['phone'], $f['phone'], $hash, $f['ic_no'], $f['vehicle_no'], $f['status']]);
                    $credentials[] = ['name'=>$f['full_name'], 'email'=>$f['email'], 'password'=>$tempPw];
                    $created++;
                    break;

                case 'invoices':
                    issueOpeningInvoice($db, $propertyId, (int)$f['unit_id'], (float)$f['amount'],
                        $f['issue_date'], $f['due_date'], $f['description'], $f['fund'], $userId);
                    $created++;
                    break;

                case 'accounts':
                    $db->prepare("INSERT INTO coa (property_id, code, name, type, fund) VALUES (?,?,?,?,?)")
                       ->execute([$propertyId, $f['code'], $f['name'], $f['type'], $f['fund']]);
                    $created++;
                    break;
            }
        } catch (Throwable $e) {
            $failed++;
            $errors[] = ($f['unit_no'] ?? $f['email'] ?? $f['code'] ?? '?') . ': ' . $e->getMessage();
            error_log("Import $type failed: " . $e->getMessage());
        }
    }
    return ['created'=>$created, 'skipped'=>$skipped, 'failed'=>$failed, 'errors'=>$errors, 'credentials'=>$credentials];
}
