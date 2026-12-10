<?php

declare(strict_types=1);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path   = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

// 1. Cho phép PHP built-in server trả trực tiếp file tĩnh (CSS, JS, ảnh, trang embed của Duy)
if (PHP_SAPI === 'cli-server') {
    $staticFile = __DIR__ . $path;
    if ($path !== '/' && is_file($staticFile)) {
        return false;
    }
}

require_once __DIR__ . '/../src/Config.php';
require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/PythonServiceClient.php';
require_once __DIR__ . '/../src/SampleRepository.php';
require_once __DIR__ . '/../src/QueryRepository.php';
require_once __DIR__ . '/../src/Controllers/ApiController.php';
require_once __DIR__ . '/../src/Router.php';

use App\Config;
use App\Controllers\ApiController;
use App\Database;
use App\PythonServiceClient;
use App\QueryRepository;
use App\Router;
use App\SampleRepository;

Config::load(__DIR__ . '/../../.env');

// 2. Phục vụ tệp âm thanh từ thư mục storage/library/
if ($method === 'GET' && str_starts_with($path, '/storage/library/')) {
    $fileName = basename($path);
    $fullPath = __DIR__ . '/../storage/library/' . $fileName;
    if (is_file($fullPath)) {
        $mime = mime_content_type($fullPath) ?: 'audio/wav';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($fullPath));
        header('Accept-Ranges: bytes');
        readfile($fullPath);
        exit;
    }
    http_response_code(404);
    exit('Audio not found');
}

// 3. Khởi tạo dịch vụ và điều hướng toàn bộ API (/api/...)
$pdo          = Database::getConnection();
$pythonClient = new PythonServiceClient();
$sampleRepo   = new SampleRepository($pdo, $pythonClient);
$queryRepo    = new QueryRepository($pdo, $pythonClient);
$api          = new ApiController($sampleRepo, $queryRepo, $pythonClient);
$router       = new Router($api);

if ($router->dispatch($method, $path)) {
    exit;
}

// 4. Nạp giao diện của Duy từ thư mục app-php/templates/
$templateCandidates = [
    __DIR__ . '/../templates/home.php',
    __DIR__ . '/../templates/index.php',
];

foreach ($templateCandidates as $tpl) {
    if (is_file($tpl)) {
        require $tpl;
        exit;
    }
}

http_response_code(404);
echo 'Chưa tìm thấy tệp giao diện trong app-php/templates/.';