<?php

declare(strict_types=1);

final class AuthController
{
    private UserModel $users;
    private string $templatesDir;
    private ?array $resolvedUser = null;
    private bool $userResolved = false;

    public function __construct(UserModel $users, string $templatesDir)
    {
        $this->users = $users;
        $this->templatesDir = $templatesDir;
    }

    public function currentUser(): ?array
    {
        if ($this->userResolved) {
            return $this->resolvedUser;
        }
        $this->userResolved = true;

        $u = $_SESSION['user'] ?? null;
        if (!is_array($u)) {
            $this->resolvedUser = null;
            return null;
        }

        // Giữ nguyên phiên Khách trải nghiệm (không có bản ghi trong MySQL)
        if (($u['role'] ?? '') === 'guest' || ($u['provider'] ?? '') === 'guest') {
            $this->resolvedUser = $u;
            return $this->resolvedUser;
        }

        // Tài khoản thật: đối chiếu lại role & status trực tiếp từ bảng users
        $id = (string) ($u['id'] ?? '');
        if (!ctype_digit($id)) {
            \App\AuthGuard::logoutUser();
            $this->resolvedUser = null;
            return null;
        }

        $fresh = $this->users->findById($id);
        if (!$fresh || ($fresh['status'] ?? '') !== 'active') {
            \App\AuthGuard::logoutUser();
            $this->resolvedUser = null;
            return null;
        }

        $sanitized = $this->users->sanitize($fresh);
        $_SESSION['user'] = $sanitized;
        $this->resolvedUser = $sanitized;
        return $this->resolvedUser;
    }

    public function isGuest(): bool
    {
        $u = $this->currentUser();
        return $u !== null && (($u['role'] ?? '') === 'guest' || ($u['provider'] ?? '') === 'guest');
    }

    public function isRegisteredUser(): bool
    {
        $u = $this->currentUser();
        return $u !== null && !$this->isGuest();
    }

    public function isAdmin(): bool
    {
        $u = $this->currentUser();
        return $this->isRegisteredUser() && ($u['role'] ?? '') === 'admin';
    }

    public function handleAuthPage(string $mode): void
    {
        $authError = null;
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'POST') {
            if (!AppHelper::csrfValid($_POST['csrf_token'] ?? null)) {
                $authError = 'Phiên làm việc không hợp lệ (CSRF). Vui lòng thử lại.';
            } else {
                $action = (string) ($_POST['action'] ?? $mode);
                if ($action === 'guest') {
                    session_regenerate_id(true);
                    $_SESSION['user'] = [
                        'id' => 'guest_' . bin2hex(random_bytes(4)),
                        'displayName' => 'Khách trải nghiệm',
                        'email' => '',
                        'role' => 'guest',
                        'provider' => 'guest',
                    ];
                    $this->resolvedUser = $_SESSION['user'];
                    $this->userResolved = true;
                    AppHelper::redirect(AppHelper::url('home'));
                } elseif ($action === 'register') {
                    $authError = $this->register();
                } else {
                    $authError = $this->login();
                }
            }
        }

        $showFirstAdmin = false;
        $csrf = AppHelper::csrfToken();
        $authMode = $mode;
        require $this->templatesDir . '/auth.php';
        exit;
    }

    private function register(): ?string
    {
        $name = trim((string) ($_POST['display_name'] ?? ''));
        $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
        $pw = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            return 'Tên hiển thị phải từ 2 đến 80 ký tự.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'Địa chỉ email không hợp lệ.';
        }
        if (strlen($pw) < 6) {
            return 'Mật khẩu bắt buộc tối thiểu 6 ký tự.';
        }
        if ($pw !== $confirm) {
            return 'Mật khẩu xác nhận không khớp.';
        }
        if ($this->users->findByEmail($email) !== null) {
            return 'Email này đã được đăng ký. Vui lòng chuyển sang đăng nhập.';
        }

        // Bắt buộc gán role = 'user', bỏ qua mọi tham số role/claim_first_admin từ client
        try {
            $record = $this->users->create([
                'displayName' => $name,
                'email' => $email,
                'passwordHash' => password_hash($pw, PASSWORD_DEFAULT),
                'role' => 'user',
                'status' => 'active',
            ]);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                return 'Email này đã được đăng ký. Vui lòng chuyển sang đăng nhập.';
            }
            throw $e;
        }

        \App\AuthGuard::loginUser($record);
        $this->resolvedUser = null;
        $this->userResolved = false;
        AppHelper::redirect(AppHelper::url('home'));
        return null;
    }

    private function login(): ?string
    {
        $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
        $pw = (string) ($_POST['password'] ?? '');
        $found = $this->users->findByEmail($email);

        if (!$found || empty($found['passwordHash']) || !password_verify($pw, (string) $found['passwordHash'])) {
            return 'Email hoặc mật khẩu không chính xác.';
        }
        if (($found['status'] ?? 'active') !== 'active') {
            return 'Tài khoản của bạn đã bị khóa.';
        }

        \App\AuthGuard::loginUser($found);
        $this->resolvedUser = null;
        $this->userResolved = false;
        AppHelper::redirect(AppHelper::url('home'));
        return null;
    }

    public function handleLogout(): void
    {
        if (AppHelper::csrfValid($_POST['csrf_token'] ?? null)) {
            \App\AuthGuard::logoutUser();
            $this->resolvedUser = null;
            $this->userResolved = false;
        }
        AppHelper::redirect(AppHelper::url('home'));
    }
}