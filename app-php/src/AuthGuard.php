<?php

declare(strict_types=1);

namespace App;

use PDO;

final class AuthGuard
{
    public static function ensureSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'httponly' => true,
                'samesite' => 'Lax',
                'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
            ]);
            session_start();
        }
    }

    public static function loginUser(array $user): void
    {
        self::ensureSession();
        session_regenerate_id(true);
        $name = (string) ($user['displayName'] ?? $user['full_name'] ?? '');
        $_SESSION['user'] = [
            'id' => (string) $user['id'],
            'displayName' => $name,
            'full_name' => $name,
            'email' => (string) $user['email'],
            'role' => (string) $user['role'],
            'provider' => 'local',
        ];
    }

    public static function logoutUser(): void
    {
        self::ensureSession();
        $_SESSION = [];
        if (ini_get('session.use_cookies') && !headers_sent()) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
        }
        session_destroy();
    }

    public static function currentUser(?PDO $pdo = null): ?array
    {
        self::ensureSession();
        $sessionUser = $_SESSION['user'] ?? null;
        if (!is_array($sessionUser)) {
            return null;
        }
        if (($sessionUser['role'] ?? '') === 'guest' || ($sessionUser['provider'] ?? '') === 'guest') {
            return null;
        }

        $id = (string) ($sessionUser['id'] ?? '');
        if ($pdo === null) {
            return isset($sessionUser['email'], $sessionUser['role']) ? $sessionUser : null;
        }
        if (!ctype_digit($id)) {
            return null;
        }

        $stmt = $pdo->prepare('SELECT id, full_name, email, role, status FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => (int) $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row || $row['status'] !== 'active') {
            self::logoutUser();
            return null;
        }

        $_SESSION['user'] = [
            'id' => (string) $row['id'],
            'displayName' => (string) $row['full_name'],
            'full_name' => (string) $row['full_name'],
            'email' => (string) $row['email'],
            'role' => (string) $row['role'],
            'provider' => 'local',
        ];

        return $_SESSION['user'];
    }

    public static function isAdmin(?PDO $pdo = null): bool
    {
        $user = self::currentUser($pdo);
        return $user !== null && ($user['role'] ?? '') === 'admin';
    }

    public static function requireAuthJson(?PDO $pdo = null): array
    {
        $user = self::currentUser($pdo);
        if ($user === null) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'error' => 'UNAUTHENTICATED',
                'message' => 'Vui lòng đăng nhập để thực hiện chức năng này.',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        return $user;
    }

    public static function requireAdminJson(?PDO $pdo = null): array
    {
        $user = self::requireAuthJson($pdo);
        if (($user['role'] ?? '') !== 'admin') {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'error' => 'FORBIDDEN',
                'message' => 'Bạn không có quyền quản trị để thực hiện thao tác này.',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        return $user;
    }

    public static function requireAdminPage(?PDO $pdo = null): array
    {
        $user = self::currentUser($pdo);
        if ($user === null) {
            header('Location: /index.php?route=login');
            exit;
        }
        if (($user['role'] ?? '') !== 'admin') {
            http_response_code(403);
            header('Content-Type: text/html; charset=utf-8');
            echo '<h1>403 - Không có quyền truy cập</h1><p>Chức năng này chỉ dành cho tài khoản quản trị.</p><a href="/index.php">Về trang chủ</a>';
            exit;
        }
        return $user;
    }
}