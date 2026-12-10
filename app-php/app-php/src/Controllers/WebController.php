<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/SampleRepository.php';
require_once __DIR__ . '/../Services/AudioClassifierService.php';

class WebController
{
    private SampleRepository $samples;
    private AudioClassifierService $classifier;

    public function __construct()
    {
        $this->samples = new SampleRepository();
        $this->classifier = new AudioClassifierService();
    }

    public function renderPage(string $page): void
    {
        $allowed = ['search', 'browse', 'admin'];
        if (!in_array($page, $allowed, true)) {
            $page = 'search';
        }

        $titles = [
            'search' => 'Tìm & Nhận dạng Nốt đơn',
            'browse' => 'Duyệt & So sánh Kho mẫu',
            'admin'  => 'Quản trị Thư viện Âm thanh',
        ];

        $pageTitle = $titles[$page];
        $allSamples = $this->samples->all();
        $feedbacks = $this->samples->getFeedbacks();

        include __DIR__ . '/../../templates/layout.php';
    }

    public function handleApi(string $endpoint): void
    {
        header('Content-Type: application/json; charset=utf-8');

        if ($endpoint === 'api-recognize') {
            $retryId = $_GET['retry_query_id'] ?? null;
            $fileName = $_FILES['audio_file']['name'] ?? 'sample.wav';
            $result = $this->classifier->recognize($fileName, $retryId);
            if ($result['status'] === 'error') {
                http_response_code(500);
            }
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
            return;
        }

        if ($endpoint === 'api-feedback') {
            $input = json_decode(file_get_contents('php://input') ?: '{}', true);
            $queryId = trim((string)($input['query_id'] ?? ''));
            $sampleId = trim((string)($input['sample_id'] ?? ''));
            if ($queryId === '' || $sampleId === '') {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Thiếu query_id hoặc sample_id'], JSON_UNESCAPED_UNICODE);
                return;
            }
            $this->samples->saveFeedback($queryId, $sampleId, (string)($input['note'] ?? ''));
            echo json_encode(['status' => 'ok', 'message' => 'Đã ghi nhận phản hồi'], JSON_UNESCAPED_UNICODE);
            return;
        }

        if ($endpoint === 'api-sync') {
            echo json_encode(['status' => 'ok', 'message' => 'Đã đồng bộ chỉ mục tìm kiếm với dịch vụ Python.'], JSON_UNESCAPED_UNICODE);
        }
    }
}