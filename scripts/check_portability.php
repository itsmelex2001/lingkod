<?php
/**
 * scripts/check_portability.php
 * Pre-push verification gate for Local XAMPP + Vercel + Any Free PHP Host parity.
 * Usage: php scripts/check_portability.php
 */

declare(strict_types=1);

$root = realpath(__DIR__ . '/..');
if ($root === false) {
    fwrite(STDERR, "ERROR: Could not resolve project root.\n");
    exit(1);
}

$errors = [];
$phpBin = PHP_BINARY ?: 'php';

// 1. PHP syntax check across index.php, pages/, and api/
$phpTargets = [$root . DIRECTORY_SEPARATOR . 'index.php', $root . DIRECTORY_SEPARATOR . 'cron_reminders.php'];
foreach (['pages', 'api'] as $dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . DIRECTORY_SEPARATOR . $dir));
    foreach ($it as $file) {
        if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
            $phpTargets[] = $file->getPathname();
        }
    }
}

$phpChecked = 0;
foreach ($phpTargets as $phpFile) {
    if (!is_file($phpFile)) continue;
    $phpChecked++;
    $out = [];
    $code = 0;
    exec(escapeshellarg($phpBin) . ' -l ' . escapeshellarg($phpFile) . ' 2>&1', $out, $code);
    if ($code !== 0) {
        $errors[] = 'PHP syntax error in ' . str_replace($root . DIRECTORY_SEPARATOR, '', $phpFile) . ': ' . implode(' ', $out);
    }
}

// 2. JS syntax check across public/js/*.js
$jsChecked = 0;
$jsFiles = glob($root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . '*.js') ?: [];
foreach ($jsFiles as $jsFile) {
    $jsChecked++;
    $out = [];
    $code = 0;
    exec('node --check ' . escapeshellarg($jsFile) . ' 2>&1', $out, $code);
    if ($code !== 0) {
        $errors[] = 'JS syntax error in ' . str_replace($root . DIRECTORY_SEPARATOR, '', $jsFile) . ': ' . implode(' ', $out);
    }
}

// 3. Dual-driver SQL & PgBouncer guard check in api/ (skip db.php & session_handler.php which implement dual-driver wrappers)
$mysqlOnlyPattern = '/(\b(?:SHOW\s+COLUMNS|SHOW\s+TABLES|ON\s+DUPLICATE\s+KEY|INSERT\s+IGNORE|DATE_SUB\s*\(|CURDATE\s*\(|TIME_FORMAT\s*\()|(?<![A-Za-z0-9_])HOUR\s*\(|\bCAST\s*\([^)]+\bAS\s+CHAR\b|\bUPDATE\s+[`"\w]+\s+SET\b[\s\S]{0,400}?\bLIMIT\s+\d+)/i';
$apiIt = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . DIRECTORY_SEPARATOR . 'api'));
foreach ($apiIt as $file) {
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') continue;
    $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    if (in_array($rel, ['api/config/db.php', 'api/config/session_handler.php'], true)) continue;
    $contents = file_get_contents($file->getPathname()) ?: '';
    if (preg_match($mysqlOnlyPattern, $contents) && !str_contains($contents, 'dbIsPgsql')) {
        $errors[] = "Unguarded MySQL-only SQL in {$rel} (wrap with dbIsPgsql() or use db.php helpers)";
    }
    if (str_contains($contents, '->lastInsertId(')) {
        $errors[] = "Direct ->lastInsertId() in {$rel} breaks on PgBouncer transaction pooling (use dbInsertGetId())";
    }
}

// 4. Secret leak check on .env.example
$envExamplePath = $root . DIRECTORY_SEPARATOR . '.env.example';
if (is_file($envExamplePath)) {
    $envExample = file_get_contents($envExamplePath) ?: '';
    if (preg_match('/eyJ[A-Za-z0-9_-]{20,}\.[A-Za-z0-9_-]{20,}/', $envExample)) {
        $errors[] = '.env.example contains a JWT/API key! Replace with a <placeholder>.';
    }
    foreach (['DB_PASS', 'SMTP_PASS', 'SUPABASE_SERVICE_ROLE_KEY', 'CRON_SECRET'] as $secretKey) {
        if (preg_match('/^' . $secretKey . '=(.+)$/m', $envExample, $m)) {
            $val = trim($m[1], " \t\r\n\"'");
            if ($val !== '' && !str_contains($val, '<') && !str_contains(strtolower($val), 'replace') && !str_contains(strtolower($val), 'your-')) {
                $errors[] = ".env.example appears to contain a real value for {$secretKey}.";
            }
        }
    }
}

// 5. Frontend Vite bundle check
$distMain = $root . DIRECTORY_SEPARATOR . 'dist' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'main.js';
if (!is_file($distMain)) {
    $errors[] = 'Missing dist/assets/main.js — run `npm run build` first.';
}

// 6. Self-check assetUrl() helper
require_once $root . DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'assets.php';
$sampleAsset = assetUrl('/sdn/public/css/navigation.css');
if (!preg_match('#^/sdn/public/css/navigation\.css\?v=\d+$#', $sampleAsset)) {
    $errors[] = "assetUrl() self-check failed: got '{$sampleAsset}'";
}

if (!empty($errors)) {
    fwrite(STDERR, "PORTABILITY CHECK FAILED (" . count($errors) . " issue(s)):\n");
    foreach ($errors as $err) {
        fwrite(STDERR, "  - {$err}\n");
    }
    exit(1);
}

echo "PORTABILITY CHECK PASSED ({$phpChecked} PHP files, {$jsChecked} JS files, dual-driver SQL, .env.example, dist/assets/main.js, assetUrl()).\n";
exit(0);
