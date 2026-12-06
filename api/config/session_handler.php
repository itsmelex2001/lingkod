<?php
/**
 * api/config/session_handler.php
 * PostgreSQL / MySQL database-backed PHP session handler for stateless
 * serverless hosting (Vercel + Supabase).
 */

if (!class_exists('DbSessionHandler')) {
    class DbSessionHandler implements SessionHandlerInterface
    {
        private PDO $pdo;
        private bool $isPgsql;
        private int $ttl;
        private array $lastReadData = [];
        private array $lastExpires = [];

        public function __construct(PDO $pdo, int $ttl = 86400)
        {
            $this->pdo = $pdo;
            $this->isPgsql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
            $this->ttl = max(300, $ttl);
        }

        public function open(string $path, string $name): bool
        {
            return true;
        }

        public function close(): bool
        {
            return true;
        }

        public function read(string $id): string|false
        {
            try {
                $stmt = $this->pdo->prepare('SELECT data, expires_at FROM php_sessions WHERE id = ? AND expires_at >= ? LIMIT 1');
                $stmt->execute([$id, time()]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row !== false) {
                    $data = (string) ($row['data'] ?? '');
                    $this->lastReadData[$id] = $data;
                    $this->lastExpires[$id]  = (int) ($row['expires_at'] ?? 0);
                    return $data;
                }
                $this->lastReadData[$id] = '';
                $this->lastExpires[$id]  = 0;
                return '';
            } catch (Throwable $e) {
                error_log('DbSessionHandler::read error: ' . $e->getMessage());
                return '';
            }
        }

        public function write(string $id, string $data): bool
        {
            try {
                $now = time();
                $hadRow = ($this->lastExpires[$id] ?? 0) > 0;
                if ($data === '' && !$hadRow) {
                    return true;
                }
                if (
                    $hadRow
                    && array_key_exists($id, $this->lastReadData)
                    && $this->lastReadData[$id] === $data
                    && (($this->lastExpires[$id] - $now) > ($this->ttl - 300))
                ) {
                    return true;
                }
                $expires = $now + $this->ttl;
                if ($this->isPgsql) {
                    $stmt = $this->pdo->prepare(
                        'INSERT INTO php_sessions (id, data, expires_at) VALUES (?, ?, ?)
                         ON CONFLICT (id) DO UPDATE SET data = EXCLUDED.data, expires_at = EXCLUDED.expires_at'
                    );
                } else {
                    $stmt = $pdo->prepare(
                        'INSERT INTO php_sessions (id, data, expires_at) VALUES (?, ?, ?)
                         ON DUPLICATE KEY UPDATE data = VALUES(data), expires_at = VALUES(expires_at)'
                    );
                }
                $ok = $stmt->execute([$id, $data, $expires]);
                if ($ok) {
                    $this->lastReadData[$id] = $data;
                    $this->lastExpires[$id]  = $expires;
                }
                return $ok;
            } catch (Throwable $e) {
                error_log('DbSessionHandler::write error: ' . $e->getMessage());
                return false;
            }
        }

        public function destroy(string $id): bool
        {
            try {
                $stmt = $this->pdo->prepare('DELETE FROM php_sessions WHERE id = ?');
                return $stmt->execute([$id]);
            } catch (Throwable $e) {
                error_log('DbSessionHandler::destroy error: ' . $e->getMessage());
                return false;
            }
        }

        public function gc(int $max_lifetime): int|false
        {
            try {
                $stmt = $this->pdo->prepare('DELETE FROM php_sessions WHERE expires_at < ?');
                $stmt->execute([time()]);
                return $stmt->rowCount();
            } catch (Throwable $e) {
                error_log('DbSessionHandler::gc error: ' . $e->getMessage());
                return false;
            }
        }
    }
}

if (!function_exists('initCloudSessionHandler')) {
    function initCloudSessionHandler(PDO $pdo): void
    {
        static $registered = false;
        if ($registered || PHP_SAPI === 'cli') {
            return;
        }
        if (session_status() !== PHP_SESSION_NONE) {
            return;
        }

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        // Always expire PHP session cookies on browser close (lifetime = 0) across both local & cloud hosts
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        $useDbSessions = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql')
            || getenv('VERCEL') === '1'
            || getenv('USE_DB_SESSIONS') === '1';

        if (!$useDbSessions) {
            $registered = true;
            return;
        }

        $ttl = (int) (getenv('SESSION_LIFETIME') ?: 86400);
        @ini_set('session.gc_maxlifetime', (string) $ttl);

        session_set_save_handler(new DbSessionHandler($pdo, $ttl), true);
        $registered = true;
    }
}
