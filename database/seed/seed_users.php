<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app-php/src/Config.php';
require_once __DIR__ . '/../../app-php/src/Database.php';

$password = $argv[1] ?? (getenv('ADMIN_INIT_PASSWORD') ?: '');
if ($password === '') {
    fwrite(STDERR, "Cách chạy: php database/seed/seed_users.php <mat_khau>\n");
    exit(1);
}

\App\Config::load(__DIR__ . '/../../.env');
$pdo = \App\Database::getConnection();

$email = 'admin@gmail.com';
$fullName = 'Quản trị hệ thống';
$hash = password_hash($password, PASSWORD_DEFAULT);

$stmt = $pdo->prepare(
    'INSERT INTO users (full_name, email, password_hash, role, status)
     VALUES (:full_name, :email, :password_hash, :role, :status)
     ON DUPLICATE KEY UPDATE
         password_hash = VALUES(password_hash),
         role = VALUES(role),
         status = VALUES(status)'
);
$stmt->execute([
    ':full_name' => $fullName,
    ':email' => $email,
    ':password_hash' => $hash,
    ':role' => 'admin',
    ':status' => 'active',
]);

echo "Đã tạo/cập nhật tài khoản quản trị: {$email} (role=admin)\n";