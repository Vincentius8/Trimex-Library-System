<?php

declare(strict_types=1);

namespace Trimex;

final class Session
{
    public const MONTH = 30 * 24 * 60 * 60;
    public const YEAR = 365 * 24 * 60 * 60;

    public static function start(?int $lifetime = null): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if ($lifetime !== null) {
            ini_set('session.gc_maxlifetime', (string) $lifetime);
            session_set_cookie_params($lifetime);
        }

        session_start();
    }

    public static function requireAdmin(string $redirect = 'admin_login.php'): void
    {
        self::requireIdentity('admin_id', $redirect);
    }

    public static function requireMember(string $redirect = 'student_login.php'): void
    {
        self::requireIdentity('user_id', $redirect);
    }

    private static function requireIdentity(string $key, string $redirect): void
    {
        if (!isset($_SESSION[$key])) {
            header('Location: ' . $redirect);
            exit;
        }
    }
}
