<?php

declare(strict_types=1);

namespace BusinessReporting\ImportPreview;

use RuntimeException;

final class ReviewedImport
{
    private const LIFETIME = 1200;

    public static function startSession(): void
    {
        ini_set('session.use_strict_mode', '1');
        session_name('reporting_preview');
        session_cache_limiter('');
        session_set_cookie_params([
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Strict',
            'secure' => in_array($_SERVER['HTTPS'] ?? '', ['on', '1'], true),
        ]);
        if (!@session_start()) {
            throw new RuntimeException('The preview session is unavailable.');
        }

        $now = time();
        if (isset($_SESSION['reviewed_import']) && $_SESSION['reviewed_import']['expires'] <= $now) {
            self::discard();
        }
        foreach ($_SESSION['confirmed_imports'] ?? [] as $token => $expires) {
            if ($expires <= $now) {
                unset($_SESSION['confirmed_imports'][$token]);
            }
        }
    }

    public static function csrfToken(): string
    {
        return $_SESSION['import_csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function checkCsrf(mixed $token): bool
    {
        return is_string($token) && isset($_SESSION['import_csrf']) && hash_equals($_SESSION['import_csrf'], $token);
    }

    public static function discard(): void
    {
        unset($_SESSION['reviewed_import']);
    }

    public static function stage(string $feed, array $rows): ?string
    {
        foreach ($rows as $row) {
            if (!in_array($row['status'], ['ready', 'duplicate'], true)) {
                return null;
            }
        }

        $token = bin2hex(random_bytes(32));
        $_SESSION['reviewed_import'] = [
            'token' => $token,
            'expires' => time() + self::LIFETIME,
            'feed' => $feed,
            'rows' => $rows,
        ];
        return $token;
    }

    public static function find(mixed $token): ?array
    {
        if (!is_string($token) || strlen($token) !== 64) {
            return null;
        }
        $review = $_SESSION['reviewed_import'] ?? null;
        $now = time();
        if ($review !== null && $review['expires'] > $now && hash_equals($review['token'], $token)) {
            return $review;
        }
        $expires = $_SESSION['confirmed_imports'][$token] ?? 0;
        return $expires > $now ? ['token' => $token, 'expires' => $expires] : null;
    }

    public static function complete(array $review): void
    {
        if (isset($review['rows'])) {
            $_SESSION['confirmed_imports'][$review['token']] = $review['expires'];
            self::discard();
        }
    }
}
