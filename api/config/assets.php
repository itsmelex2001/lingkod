<?php
/**
 * api/config/assets.php
 * Automatic cache-busting for CSS/JS assets:
 * - Local XAMPP / Apache / Docker: filemtime() updates on every file save.
 * - Vercel Serverless (static files excluded from PHP bundle): falls back to deployment/commit SHA.
 */

if (!function_exists('assetUrl')) {
    function assetUrl(string $webPath): string
    {
        $clean = strtok($webPath, '?') ?: $webPath;
        $rel = preg_replace('#^/sdn/#', '/', $clean);
        $abs = dirname(__DIR__, 2) . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        if (is_file($abs)) {
            $ver = (string) filemtime($abs);
        } else {
            $sha = getenv('VERCEL_GIT_COMMIT_SHA') ?: getenv('VERCEL_DEPLOYMENT_ID') ?: '';
            $ver = $sha !== '' ? substr($sha, 0, 10) : date('Ymd');
        }
        return $clean . '?v=' . $ver;
    }
}
