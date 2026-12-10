<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Controllers/WebController.php';

$controller = new WebController();
$page = $_GET['page'] ?? 'search';

if (str_starts_with($page, 'api-')) {
    $controller->handleApi($page);
    exit;
}

$controller->renderPage($page);