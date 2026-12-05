<?php
declare(strict_types=1);

/**
 * api/formulary.php
 * Centralized Hospital Formulary / Medicine Masterlist CRUD API.
 *
 * GET  (admin|staff)  -> list formulary medicines (?department=&availability=&search=&available_only=1)
 * POST (admin only)   -> create | update | toggle_availability | delete
 */

date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/config/cors.php';
require_once __DIR__ . '/config/db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

requireAuth();
$authRole = strtolower(trim((string)($_SESSION['role'] ?? '')));
if (!in_array($authRole, ['admin', 'superadmin', 'staff'], true)) {
    respondErr('Forbidden. Clinical staff or administrator access required.', 403);
}

ensureHospitalFormularySchema($pdo);

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

// ── GET ──────────────────────────────────────────────────────────────────────
if ($method === 'GET') {
    session_write_close();

    $where  = [];
    $params = [];

    $deptRaw = trim((string)($_GET['department'] ?? ''));
    if ($deptRaw !== '' && strtolower($deptRaw) !== 'all') {
        $normDept = formularyNormalizeDept($deptRaw);
        if ($normDept !== '') {
            $where[]  = 'department = ?';
            $params[] = $normDept;
        }
    }

    $availRaw = strtolower(trim((string)($_GET['availability'] ?? '')));
    if (!empty($_GET['available_only'])) {
        $where[]  = 'availability = ?';
        $params[] = 'available';
    } elseif (in_array($availRaw, ['available', 'out_of_stock'], true)) {
        $where[]  = 'availability = ?';
        $params[] = $availRaw;
    }

    $search = trim((string)($_GET['search'] ?? ''));
    if ($search !== '') {
        $like     = '%' . strtolower($search) . '%';
        $where[]  = '(LOWER(generic_name) LIKE ? OR LOWER(COALESCE(brand_name, \'\')) LIKE ? OR LOWER(dosage_form) LIKE ?)';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $sql = 'SELECT id, generic_name, brand_name, dosage_form, department, default_sig, default_qty, availability, updated_at
            FROM hospital_formulary'
         . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
         . ' ORDER BY department ASC, generic_name ASC, id ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = array_map('formatFormularyRow', $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);

    respondOk(['data' => $rows]);
}

// ── POST (Admin CRUD) ────────────────────────────────────────────────────────
if ($method === 'POST') {
    if (!in_array($authRole, ['admin', 'superadmin'], true)) {
        respondErr('Forbidden. Administrator access required.', 403);
    }

    $body = getBody();
    requireCsrfToken($body);
    $actor = sessionUser();
    session_write_close();

    $action = strtolower(trim((string)($body['action'] ?? '')));

    if ($action === 'create') {
        [$clean, $err] = validateFormularyPayload($body);
        if ($err !== null) {
            respondErr($err, 422);
        }

        $id = dbInsertGetId(
            $pdo,
            "INSERT INTO hospital_formulary (generic_name, brand_name, dosage_form, department, default_sig, default_qty, availability)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [
                $clean['generic_name'],
                $clean['brand_name'],
                $clean['dosage_form'],
                $clean['department'],
                $clean['default_sig'],
                $clean['default_qty'],
                $clean['availability'],
            ]
        );

        formularySafeLog($pdo, 'Formulary Medicine Added', $actor, "Added '{$clean['generic_name']} {$clean['dosage_form']}' ({$clean['department']}).");

        $rowStmt = $pdo->prepare('SELECT * FROM hospital_formulary WHERE id = ? LIMIT 1');
        $rowStmt->execute([$id]);
        http_response_code(201);
        respondOk([
            'message' => 'Medicine added to hospital formulary.',
            'data'    => formatFormularyRow($rowStmt->fetch(PDO::FETCH_ASSOC) ?: ['id' => $id] + $clean),
        ]);
    }

    if ($action === 'update') {
        $id = (int)($body['id'] ?? 0);
        if ($id <= 0) {
            respondErr('Valid medicine ID is required.', 422);
        }
        $existsStmt = $pdo->prepare('SELECT * FROM hospital_formulary WHERE id = ? LIMIT 1');
        $existsStmt->execute([$id]);
        if (!$existsStmt->fetch(PDO::FETCH_ASSOC)) {
            respondErr('Formulary medicine not found.', 404);
        }

        [$clean, $err] = validateFormularyPayload($body);
        if ($err !== null) {
            respondErr($err, 422);
        }

        $pdo->prepare(
            "UPDATE hospital_formulary
             SET generic_name = ?, brand_name = ?, dosage_form = ?, department = ?,
                 default_sig = ?, default_qty = ?, availability = ?, updated_at = CURRENT_TIMESTAMP
             WHERE id = ?"
        )->execute([
            $clean['generic_name'],
            $clean['brand_name'],
            $clean['dosage_form'],
            $clean['department'],
            $clean['default_sig'],
            $clean['default_qty'],
            $clean['availability'],
            $id,
        ]);

        formularySafeLog($pdo, 'Formulary Medicine Updated', $actor, "Updated '{$clean['generic_name']} {$clean['dosage_form']}' ({$clean['department']}, {$clean['availability']}).");

        $rowStmt = $pdo->prepare('SELECT * FROM hospital_formulary WHERE id = ? LIMIT 1');
        $rowStmt->execute([$id]);
        respondOk([
            'message' => 'Formulary medicine updated.',
            'data'    => formatFormularyRow($rowStmt->fetch(PDO::FETCH_ASSOC) ?: ['id' => $id] + $clean),
        ]);
    }

    if ($action === 'toggle_availability') {
        $id = (int)($body['id'] ?? 0);
        if ($id <= 0) {
            respondErr('Valid medicine ID is required.', 422);
        }
        $stmt = $pdo->prepare('SELECT * FROM hospital_formulary WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            respondErr('Formulary medicine not found.', 404);
        }

        $next = strtolower((string)($row['availability'] ?? 'available')) === 'available'
            ? 'out_of_stock'
            : 'available';

        $pdo->prepare('UPDATE hospital_formulary SET availability = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
            ->execute([$next, $id]);

        $label = $next === 'available' ? 'Available' : 'Out of Stock';
        formularySafeLog($pdo, 'Formulary Availability Updated', $actor, "Marked '{$row['generic_name']} {$row['dosage_form']}' as {$label}.");

        $row['availability'] = $next;
        respondOk([
            'message'      => "Marked {$row['generic_name']} as {$label}.",
            'availability' => $next,
            'data'         => formatFormularyRow($row),
        ]);
    }

    if ($action === 'delete') {
        $id = (int)($body['id'] ?? 0);
        if ($id <= 0) {
            respondErr('Valid medicine ID is required.', 422);
        }
        $stmt = $pdo->prepare('SELECT * FROM hospital_formulary WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            respondErr('Formulary medicine not found.', 404);
        }

        $pdo->prepare('DELETE FROM hospital_formulary WHERE id = ?')->execute([$id]);
        formularySafeLog($pdo, 'Formulary Medicine Deleted', $actor, "Removed '{$row['generic_name']} {$row['dosage_form']}' ({$row['department']}) from formulary.");

        respondOk(['message' => "Deleted {$row['generic_name']} from formulary."]);
    }

    respondErr("Unsupported formulary action '{$action}'.", 400);
}

respondErr('Method not allowed.', 405);

// ── Helpers ──────────────────────────────────────────────────────────────────

function formularyNormalizeDept(string $raw): string
{
    $d = strtolower(trim($raw));
    if (str_contains($d, 'neuro')) return 'Neurology';
    if (str_contains($d, 'psych') || str_contains($d, 'opu')) return 'Psychiatry';
    if (str_contains($d, 'general') || str_contains($d, 'medical')) return 'General Medical';
    return '';
}

function validateFormularyPayload(array $b): array
{
    $generic = trim((string)($b['generic_name'] ?? ''));
    $brand   = trim((string)($b['brand_name'] ?? ''));
    $dosage  = trim((string)($b['dosage_form'] ?? ''));
    $dept    = formularyNormalizeDept((string)($b['department'] ?? ''));
    $sig     = trim((string)($b['default_sig'] ?? ''));
    $qty     = trim((string)($b['default_qty'] ?? ''));
    $avail   = strtolower(trim((string)($b['availability'] ?? 'available')));

    if ($generic === '' || mb_strlen($generic) > 180) {
        return [[], 'Generic name is required (up to 180 characters).'];
    }
    if ($dosage === '' || mb_strlen($dosage) > 120) {
        return [[], 'Dosage & Form is required (e.g., 50 mg Tablet).'];
    }
    if ($dept === '') {
        return [[], 'Select a valid department (General Medical, Neurology, or Psychiatry).'];
    }
    if (!in_array($avail, ['available', 'out_of_stock'], true)) {
        $avail = 'available';
    }

    return [[
        'generic_name' => $generic,
        'brand_name'   => $brand !== '' ? mb_substr($brand, 0, 150) : null,
        'dosage_form'  => $dosage,
        'department'   => $dept,
        'default_sig'  => $sig !== '' ? mb_substr($sig, 0, 255) : null,
        'default_qty'  => $qty !== '' ? mb_substr($qty, 0, 60) : null,
        'availability' => $avail,
    ], null];
}

function formatFormularyRow(array $row): array
{
    $generic = (string)($row['generic_name'] ?? '');
    $brand   = trim((string)($row['brand_name'] ?? ''));
    $dosage  = (string)($row['dosage_form'] ?? '');
    $displayName = trim($generic . ' ' . $dosage) . ($brand !== '' ? " ({$brand})" : '');

    return [
        'id'           => (int)($row['id'] ?? 0),
        'generic_name' => $generic,
        'brand_name'   => $brand,
        'dosage_form'  => $dosage,
        'display_name' => $displayName,
        'department'   => (string)($row['department'] ?? 'General Medical'),
        'dept_key'     => match (formularyNormalizeDept((string)($row['department'] ?? ''))) {
            'Neurology'  => 'neurology',
            'Psychiatry' => 'psychiatry',
            default      => 'general',
        },
        'default_sig'  => (string)($row['default_sig'] ?? ''),
        'default_qty'  => (string)($row['default_qty'] ?? ''),
        'availability' => strtolower((string)($row['availability'] ?? 'available')) === 'out_of_stock' ? 'out_of_stock' : 'available',
        'updated_at'   => $row['updated_at'] ?? null,
    ];
}

function formularySafeLog(PDO $pdo, string $action, string $actor, string $details): void
{
    try {
        addLog($pdo, 'info', $action, $actor, $details);
    } catch (Throwable $ignore) {}
}

function ensureHospitalFormularySchema(PDO $pdo): void
{
    if (dbIsPgsql()) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS hospital_formulary (
                id BIGSERIAL PRIMARY KEY,
                generic_name VARCHAR(180) NOT NULL,
                brand_name VARCHAR(150) NULL,
                dosage_form VARCHAR(120) NOT NULL,
                department VARCHAR(40) NOT NULL DEFAULT 'General Medical',
                default_sig VARCHAR(255) NULL,
                default_qty VARCHAR(60) NULL,
                availability VARCHAR(20) NOT NULL DEFAULT 'available',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `hospital_formulary` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `generic_name` VARCHAR(180) NOT NULL,
                `brand_name` VARCHAR(150) NULL,
                `dosage_form` VARCHAR(120) NOT NULL,
                `department` VARCHAR(40) NOT NULL DEFAULT 'General Medical',
                `default_sig` VARCHAR(255) NULL,
                `default_qty` VARCHAR(60) NULL,
                `availability` VARCHAR(20) NOT NULL DEFAULT 'available',
                `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `hospital_formulary_dept_idx` (`department`),
                KEY `hospital_formulary_avail_idx` (`availability`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    $count = (int)$pdo->query('SELECT COUNT(*) FROM hospital_formulary')->fetchColumn();
    if ($count > 0) {
        return;
    }

    // Seed with the hospital's existing DOH DPRI outpatient formulary list
    $seeds = [
        // General Medical
        ['AMOXICILLIN', null, '500 mg capsule (as trihydrate)', 'General Medical', '1 cap TID x 7 days', '21 caps'],
        ['CO-AMOXICLAV', null, '500 mg + 125 mg tablet', 'General Medical', '1 tab BID after meals x 7 days', '14 tabs'],
        ['CEFALEXIN (CEPHALEXIN)', null, '500 mg capsule (as monohydrate)', 'General Medical', '1 cap QID x 7 days', '28 caps'],
        ['CEFUROXIME', null, '500 mg tablet (as axetil)', 'General Medical', '1 tab BID x 7 days', '14 tabs'],
        ['AZITHROMYCIN', null, '500 mg tablet', 'General Medical', '1 tab OD 1 hr before meals x 3-5 days', '3-5 tabs'],
        ['CIPROFLOXACIN', null, '500 mg tablet (as hydrochloride)', 'General Medical', '1 tab BID x 7 days', '14 tabs'],
        ['PARACETAMOL', null, '500 mg tablet', 'General Medical', '1-2 tabs q4-6h PRN for fever/pain', '20 tabs'],
        ['IBUPROFEN', null, '400 mg tablet', 'General Medical', '1 tab TID after meals PRN pain', '15 tabs'],
        ['MEFENAMIC ACID', null, '500 mg capsule', 'General Medical', '1 cap TID after meals PRN pain', '15 caps'],
        ['AMLODIPINE', null, '5 mg tablet (as besilate)', 'General Medical', '1 tab OD in the morning', '30 tabs'],
        ['AMLODIPINE', null, '10 mg tablet (as besilate)', 'General Medical', '1 tab OD in the morning', '30 tabs'],
        ['LOSARTAN', null, '50 mg tablet (as potassium salt)', 'General Medical', '1 tab OD in the morning', '30 tabs'],
        ['LOSARTAN', null, '100 mg tablet (as potassium salt)', 'General Medical', '1 tab OD in the morning', '30 tabs'],
        ['METFORMIN', null, '500 mg tablet (as hydrochloride)', 'General Medical', '1 tab BID with or after meals', '60 tabs'],
        ['ATORVASTATIN', null, '20 mg tablet (as calcium)', 'General Medical', '1 tab OD at bedtime', '30 tabs'],
        ['OMEPRAZOLE', null, '20 mg capsule', 'General Medical', '1 cap OD 30 mins before breakfast', '14-30 caps'],
        ['SALBUTAMOL', null, 'MDI 100 mcg/dose x 200 doses', 'General Medical', '1-2 puffs q4-6h PRN bronchospasm', '1 canister'],
        ['CETIRIZINE', null, '10 mg tablet (as dihydrochloride)', 'General Medical', '1 tab OD at bedtime', '10-20 tabs'],
        ['ORAL REHYDRATION SALT (ORS 75)', null, 'Sachet', 'General Medical', 'Dissolve 1 sachet in 1L clean water, drink as needed', '5 sachets'],
        ['ASCORBIC ACID (VITAMIN C)', null, '500 mg tablet', 'General Medical', '1 tab OD daily', '30 tabs'],
        // Neurology
        ['GABAPENTIN', null, '300 mg capsule', 'Neurology', '1 cap TID for neuropathic pain', '30-90 caps'],
        ['PREGABALIN', null, '75 mg capsule', 'Neurology', '1 cap BID at bedtime', '30 caps'],
        ['CARBAMAZEPINE', null, '200 mg tablet', 'Neurology', '1 tab BID, titrate as directed', '60 tabs'],
        ['VALPROATE DISODIUM', null, '500 mg tablet', 'Neurology', '1 tab BID with meals', '60 tabs'],
        ['LEVETIRACETAM', null, '500 mg Film-coated tablet', 'Neurology', '1 tab BID for seizure prophylaxis', '60 tabs'],
        ['LAMOTRIGINE', null, '50 mg tablet', 'Neurology', '1 tab OD-BID as titrated', '30-60 tabs'],
        ['TOPIRAMATE', null, '25 mg Tablet', 'Neurology', '1 tab OD at bedtime x 1 week then BID', '30 tabs'],
        ['LEVODOPA + CARBIDOPA', null, '100 mg / 25 mg tablet', 'Neurology', '1 tab TID 30 mins before meals', '90 tabs'],
        ['DONEPEZIL', null, '5 mg Tablet', 'Neurology', '1 tab OD at bedtime', '30 tabs'],
        ['BETAHISTINE', null, '16 mg Tablet', 'Neurology', '1 tab TID with food', '30 tabs'],
        ['CLOPIDOGREL', null, '75 mg tablet', 'Neurology', '1 tab OD daily after meals', '30 tabs'],
        ['MECOBALAMIN', null, '500 mcg tablet', 'Neurology', '1 tab TID for peripheral neuropathy', '90 tabs'],
        // Psychiatry
        ['RISPERIDONE', null, '2 mg tablet', 'Psychiatry', '1 tab OD at bedtime or BID', '30-60 tabs'],
        ['OLANZAPINE', null, '10 mg tablet', 'Psychiatry', '1 tab OD at bedtime', '30 tabs'],
        ['QUETIAPINE', null, '25 mg tablet (as fumarate)', 'Psychiatry', '1 tab at bedtime for sleep/anxiety', '30 tabs'],
        ['ARIPIPRAZOLE', null, '10 mg tablet', 'Psychiatry', '1 tab OD in the morning with food', '30 tabs'],
        ['CLOZAPINE', null, '100 mg tablet', 'Psychiatry', 'As directed, strict CBC monitoring', '60 tabs'],
        ['HALOPERIDOL', null, '5 mg tablet', 'Psychiatry', '1 tab OD-BID as directed', '30-60 tabs'],
        ['FLUOXETINE', null, '20 mg dispersible capsule', 'Psychiatry', '1 cap OD in the morning after breakfast', '30 caps'],
        ['SERTRALINE', null, '50 mg tablet (as Hydrochloride)', 'Psychiatry', '1 tab OD in the morning or bedtime', '30 tabs'],
        ['ESCITALOPRAM', null, '10 mg tablet (as Oxalate)', 'Psychiatry', '1 tab OD morning or bedtime', '30 tabs'],
        ['LITHIUM CARBONATE', null, '450 mg MR tablet', 'Psychiatry', '1 tab BID with meals, monitor serum level', '60 tabs'],
        ['VALPROATE DISODIUM', null, '500 mg tablet', 'Psychiatry', '1 tab BID with meals (mood stabilization)', '60 tabs'],
        ['CLONAZEPAM', null, '2 mg tablet', 'Psychiatry', '0.5mg-1mg at bedtime PRN panic/anxiety', '30 tabs'],
        ['BIPERIDEN', null, '2 mg tablet (as hydrochloride)', 'Psychiatry', '1 tab BID for drug-induced parkinsonism', '30-60 tabs'],
        ['DIPHENHYDRAMINE', null, '50 mg capsule', 'Psychiatry', '1 cap at bedtime PRN insomnia/EPS', '14 caps'],
    ];

    $ins = $pdo->prepare(
        "INSERT INTO hospital_formulary (generic_name, brand_name, dosage_form, department, default_sig, default_qty, availability)
         VALUES (?, ?, ?, ?, ?, ?, 'available')"
    );
    foreach ($seeds as $s) {
        $ins->execute($s);
    }
}
