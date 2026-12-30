<?php

declare(strict_types=1);

$uriPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

// 1. Cho phép PHP built-in server (php -S ... -t public public/index.php) phục vụ thẳng file tĩnh (CSS/JS/ảnh/embed).
if (PHP_SAPI === 'cli-server') {
    $staticFile = __DIR__ . $uriPath;
    if ($uriPath !== '/' && $uriPath !== '/index.php' && is_file($staticFile)) {
        return false;
    }
}

$rootDir = dirname(__DIR__);
require_once $rootDir . '/src/AuthGuard.php';

// 2. Phục vụ trực tiếp tệp âm thanh thư viện NSynth tại /storage/library/<filename>
if ($method === 'GET' && str_starts_with($uriPath, '/storage/library/')) {
    $fileName = rawurldecode(basename($uriPath));
    $fullPath = $rootDir . '/storage/library/' . $fileName;
    if ($fileName !== '' && is_file($fullPath)) {
        $mime = function_exists('mime_content_type') ? (mime_content_type($fullPath) ?: 'audio/wav') : 'audio/wav';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($fullPath));
        header('Accept-Ranges: bytes');
        readfile($fullPath);
        exit;
    }
    http_response_code(404);
    exit('Audio not found');
}

// 3. Điều hướng các REST API chuẩn (/api/...) sang Router/ApiController (MySQL + Python FastAPI v2)
if (str_starts_with($uriPath, '/api/')) {
    try {
        require_once $rootDir . '/src/Config.php';
        require_once $rootDir . '/src/Database.php';
        require_once $rootDir . '/src/PythonServiceClient.php';
        require_once $rootDir . '/src/SampleRepository.php';
        require_once $rootDir . '/src/QueryRepository.php';
        require_once $rootDir . '/src/Controllers/ApiController.php';
        require_once $rootDir . '/src/Router.php';

        \App\Config::load(dirname($rootDir) . '/.env');
        $pdo = \App\Database::getConnection();
        $pythonClient = new \App\PythonServiceClient();
        $sampleRepo = new \App\SampleRepository($pdo, $pythonClient);
        $queryRepo = new \App\QueryRepository($pdo, $pythonClient);
        $api = new \App\Controllers\ApiController($sampleRepo, $queryRepo, $pythonClient);
        $router = new \App\Router($api);

        if ($router->dispatch($method, $uriPath)) {
            exit;
        }
    } catch (Throwable $ex) {
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'error_code' => 'BACKEND_UNAVAILABLE',
            'message' => 'Lỗi dịch vụ REST API PHP/MySQL: ' . $ex->getMessage(),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// 4. Điều hướng giao diện Web (Âm Sắc Studio) kết nối trực tiếp Python AI Service
require_once $rootDir . '/src/bootstrap.php';
require_once $rootDir . '/src/Models/SampleRepository.php';
require_once $rootDir . '/src/Models/CommentModel.php';
require_once $rootDir . '/src/Models/FeedbackModel.php';
require_once $rootDir . '/src/Models/UserModel.php';
require_once $rootDir . '/src/Services/AnalyticsService.php';
require_once $rootDir . '/src/Services/AudioStorageService.php';
require_once $rootDir . '/src/Services/AudioClassifierService.php';
require_once $rootDir . '/src/Controllers/AuthController.php';
require_once $rootDir . '/src/Controllers/WebController.php';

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

$templatesDir = $rootDir . '/templates';
$storage = new StorageManager($rootDir . '/storage');
$samples = new SampleRepository($storage);
$comments = new CommentModel($storage);
$feedback = new FeedbackModel($storage);
$users = new UserModel($storage);
$audioStorage = new AudioStorageService($storage);
$classifier = new AudioClassifierService($storage, $samples);
$analytics = new AnalyticsService($storage);
$auth = new AuthController($users, $templatesDir);

$controller = new WebController(
    $samples,
    $comments,
    $feedback,
    $users,
    $audioStorage,
    $classifier,
    $analytics,
    $auth,
    $templatesDir
);

$route = (string) ($_GET['route'] ?? 'home');
$controller->dispatch($route, $method);
