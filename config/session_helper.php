<?php
/**
 * Konfigurasi session aplikasi agar tahan idle lama & tidak saling mengunci antar request AJAX.
 */

if (!function_exists('app_is_https_request')) {
    function app_is_https_request(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if ((string)($_SERVER['SERVER_PORT'] ?? '') === '443') {
            return true;
        }
        $xfp = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        return $xfp === 'https';
    }
}

if (!function_exists('app_session_boot')) {
    /**
     * Memulai session PHP dengan masa aktif 12 jam dan cookie SameSite=Lax yang diperpanjang berkala.
     */
    function app_session_boot(int $ttlSeconds = 43200): void
    {
        $ttl = max(3600, $ttlSeconds);
        $isHttps = app_is_https_request();

        if (session_status() === PHP_SESSION_NONE) {
            @ini_set('session.gc_maxlifetime', (string)$ttl);
            @ini_set('session.cookie_lifetime', (string)$ttl);
            @ini_set('session.use_strict_mode', '1');
            @session_set_cookie_params([
                'lifetime' => $ttl,
                'path'     => '/',
                'domain'   => '',
                'secure'   => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            @session_start();
        }

        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            $now = time();
            $lastTouch = (int)($_SESSION['_app_cookie_touch'] ?? 0);
            if ($now - $lastTouch >= 300) {
                $_SESSION['_app_cookie_touch'] = $now;
                @setcookie(session_name(), session_id(), [
                    'expires'  => $now + $ttl,
                    'path'     => '/',
                    'domain'   => '',
                    'secure'   => $isHttps,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
        }
    }
}
