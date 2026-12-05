<?php
/**
 * api/logs.php
 *
 * GET                      → fetch all system logs (newest first)
 * GET  ?action=export      → return logs as CSV attachment
 * DELETE / POST {action:'clear'} → delete all logs (admin only)
 */

require_once __DIR__ . '/config/cors.php';
require_once __DIR__ . '/config/db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

requireRole('admin');

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? (getBody()['action'] ?? '');

$uCol = dbQuoteIdent('user');
$tsFmt = dbDateFormat('l.created_at', '%Y-%m-%d %H:%i');
$idCast = dbIsPgsql() ? 'CAST(u.id AS TEXT)' : 'CAST(u.id AS CHAR)';

// ── GET: list logs ───────────────────────────────────────────────────────────
if ($method === 'GET' && $action !== 'export') {
    session_write_close();
    $limit = isset($_GET['limit']) && is_numeric($_GET['limit']) ? (int)$_GET['limit'] : 500;
    $limit = max(1, min(1000, $limit));
    $stmt = $pdo->query("
        SELECT 
            l.id, 
            l.level, 
            {$tsFmt} AS timestamp,
            l.action, 
            COALESCE(
                CASE WHEN u.role = 'admin' THEN 'admin' ELSE CONCAT('staff: ', u.username) END,
                l.{$uCol}
            ) AS {$uCol}, 
            l.details
        FROM system_logs l
        LEFT JOIN users u ON l.{$uCol} = {$idCast}
        ORDER BY l.created_at DESC
        LIMIT {$limit}
    ");
    respondOk(['data' => $stmt->fetchAll()]);
}

// ── GET ?action=export: download as CSV ─────────────────────────────────────
if ($method === 'GET' && $action === 'export') {
    session_write_close();
    $stmt = $pdo->query("
        SELECT 
            l.level, 
            {$tsFmt} AS timestamp,
            l.action, 
            COALESCE(
                CASE WHEN u.role = 'admin' THEN 'admin' ELSE CONCAT('staff: ', u.username) END,
                l.{$uCol}
            ) AS {$uCol}, 
            l.details
        FROM system_logs l
        LEFT JOIN users u ON l.{$uCol} = {$idCast}
        ORDER BY l.created_at DESC
        LIMIT 2000
    ");
    $rows = $stmt->fetchAll();

    require_once __DIR__ . '/config/spreadsheet_export.php';
    $tableRows = [];
    foreach ($rows as $row) {
        $tableRows[] = [
            strtoupper((string)($row['level'] ?? 'INFO')),
            (string)($row['timestamp'] ?? ''),
            (string)($row['action'] ?? ''),
            (string)($row[$uCol] ?? ''),
            (string)($row['details'] ?? ''),
        ];
    }

    sendSpreadsheetDownload('system_logs_' . date('Ymd_His') . '.xls', [
        'sheet_name' => 'System Logs',
        'title'      => 'SYSTEM AUDIT & ACTIVITY LOGS',
        'meta_lines' => ['Total Entries: ' . count($tableRows) . '   |   Generated: ' . date('M d, Y h:i A')],
        'columns'    => [
            ['label' => 'Level',     'align' => 'Center', 'min_width' => 78,  'max_width' => 105],
            ['label' => 'Timestamp', 'align' => 'Center', 'min_width' => 138, 'max_width' => 170],
            ['label' => 'Action',    'align' => 'Left',   'min_width' => 145, 'max_width' => 220],
            ['label' => 'User',      'align' => 'Left',   'min_width' => 125, 'max_width' => 190],
            ['label' => 'Details',   'align' => 'Left',   'min_width' => 220, 'max_width' => 340],
        ],
        'rows' => $tableRows,
    ]);
}

// ── DELETE or POST {action:'clear'}: clear all logs (admin only) ─────────────
if ($method === 'DELETE' || ($method === 'POST' && $action === 'clear')) {
    if (($_SESSION['role'] ?? '') !== 'admin') {
        respondErr('Access denied. Administrator privileges required.', 403);
    }

    $pdo->exec("DELETE FROM system_logs");

    // Re-insert one record so the log isn't empty
    addLog($pdo, 'info', 'Logs Cleared', sessionUser(),
           sessionUser() . ' cleared all system logs.');

    respondOk(['message' => 'All logs cleared.']);
}

respondErr('Method not allowed.', 405);
