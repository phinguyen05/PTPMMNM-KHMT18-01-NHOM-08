<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config;
use App\PythonServiceClient;
use App\QueryRepository;
use App\SampleRepository;

class ApiController
{
    private array $allowedExtensions = ['wav', 'mp3', 'ogg', 'flac'];

    public function __construct(
        private SampleRepository $sampleRepo,
        private QueryRepository $queryRepo,
        private PythonServiceClient $pythonClient
    ) {}

    public function health(): void
    {
        $pyHealth = $this->pythonClient->health();
        $samples = $this->sampleRepo->listPublished();

        $this->json([
            'php_status'        => 'ok',
            'published_samples' => count($samples),
            'python_service'    => $pyHealth['ok'] ? $pyHealth['data'] : [
                'status'     => 'unavailable',
                'error_code' => $pyHealth['error_code'] ?? 'PYTHON_UNAVAILABLE',
                'message'    => $pyHealth['message'] ?? 'Không kết nối được Python service.',
            ],
        ]);
    }

    public function listSamples(): void
    {
        $family = isset($_GET['family']) ? trim((string) $_GET['family']) : null;
        $pitch  = (isset($_GET['pitch']) && $_GET['pitch'] !== '') ? (int) $_GET['pitch'] : null;

        $items = $this->sampleRepo->listPublished($family, $pitch);
        $this->json(['samples' => $items]);
    }

    public function compareSamples(): void
    {
        $rawIds = (string) ($_GET['ids'] ?? '');
        $ids = array_values(array_filter(array_map('intval', explode(',', $rawIds)), fn($v) => $v > 0));

        if (count($ids) !== 2) {
            $this->json(['error_code' => 'INVALID_COMPARE_IDS', 'message' => 'Cần chọn đúng 2 mẫu âm thanh để so sánh.'], 400);
            return;
        }

        $items = $this->sampleRepo->findByIds($ids);
        $this->json(['samples' => $items]);
    }

    public function createSample(): void
    {
        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $this->json(['error_code' => 'UPLOAD_ERROR', 'message' => 'Vui lòng chọn tệp âm thanh hợp lệ.'], 400);
            return;
        }

        $ext = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $this->allowedExtensions, true)) {
            $this->json(['error_code' => 'UNSUPPORTED_FORMAT', 'message' => 'Chỉ hỗ trợ .wav, .mp3, .ogg, .flac.'], 400);
            return;
        }

        $family = trim((string) ($_POST['instrument_family'] ?? ''));
        $pitch  = (int) ($_POST['pitch'] ?? 60);
        if ($family === '') {
            $this->json(['error_code' => 'MISSING_FAMILY', 'message' => 'Thiếu thông tin họ nhạc cụ.'], 400);
            return;
        }

        $libraryDir = __DIR__ . '/../../storage/library';
        if (!is_dir($libraryDir)) {
            mkdir($libraryDir, 0775, true);
        }

        $code = $family . '_custom_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3));
        $fileName = $code . '.' . $ext;
        $destPath = $libraryDir . '/' . $fileName;

        if (!move_uploaded_file($_FILES['file']['tmp_name'], $destPath)) {
            $this->json(['error_code' => 'SAVE_FAILED', 'message' => 'Không thể lưu tệp âm thanh.'], 500);
            return;
        }

        $id = $this->sampleRepo->create([
            'sample_code'       => $code,
            'instrument_family' => $family,
            'instrument_code'   => trim((string) ($_POST['instrument_code'] ?? $code)),
            'pitch'             => $pitch,
            'source_name'       => trim((string) ($_POST['source_name'] ?? 'Nhập thủ công')),
            'usage_license'     => trim((string) ($_POST['usage_license'] ?? 'Nội bộ nhóm 08')),
            'file_path'         => '../app-php/storage/library/' . $fileName,
            'public_url'        => '/storage/library/' . $fileName,
            'status'            => ($_POST['status'] ?? 'published') === 'unpublished' ? 'unpublished' : 'published',
        ]);

        $this->json(['id' => $id, 'sample_code' => $code, 'message' => 'Đã thêm âm mẫu và đồng bộ chỉ mục.'], 201);
    }

    public function updateSample(int $id): void
    {
        $input = json_decode((string) file_get_contents('php://input'), true) ?? $_POST;
        $family = trim((string) ($input['instrument_family'] ?? ''));
        $pitch  = (int) ($input['pitch'] ?? 60);
        $status = ($input['status'] ?? 'published') === 'unpublished' ? 'unpublished' : 'published';

        if ($family === '') {
            $this->json(['error_code' => 'MISSING_FAMILY', 'message' => 'Họ nhạc cụ không được để trống.'], 400);
            return;
        }

        $syncRes = $this->sampleRepo->updateLabelAndStatus($id, $family, $pitch, $status);
        $this->json([
            'id'         => $id,
            'status'     => $status,
            'index_sync' => $syncRes['ok'] ? ($syncRes['data'] ?? ['status' => 'rebuilt']) : ['status' => 'deferred'],
        ]);
    }

    public function analyze(): void
    {
        $topK = isset($_POST['top_k']) ? max(1, min(10, (int) $_POST['top_k'])) : 5;
        $queryToken = trim((string) ($_POST['query_token'] ?? ''));

        // Trường hợp bấm thử lại (Retry) từ bản ghi đã lưu trước đó
        if ($queryToken !== '' && (!isset($_FILES['file']) || $_FILES['file']['error'] === UPLOAD_ERR_NO_FILE)) {
            $res = $this->queryRepo->analyzeWithRetrySupport($queryToken, '', '', $topK);
            $this->sendAnalyzeResponse($res);
            return;
        }

        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $this->json(['error_code' => 'UPLOAD_ERROR', 'message' => 'Vui lòng tải lên tệp âm thanh nốt đơn.'], 400);
            return;
        }

        $origName = (string) $_FILES['file']['name'];
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, $this->allowedExtensions, true)) {
            $this->json([
                'error_code' => 'UNSUPPORTED_FORMAT',
                'message'    => 'Định dạng tệp không hợp lệ. Chỉ chấp nhận .wav, .mp3, .ogg, .flac.',
            ], 400);
            return;
        }

        $uploadDir = __DIR__ . '/../../storage/uploads';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        if ($queryToken === '') {
            $queryToken = bin2hex(random_bytes(16));
        }

        $storedPath = $uploadDir . '/' . $queryToken . '.' . $ext;
        if (!file_exists($storedPath)) {
            if (!move_uploaded_file($_FILES['file']['tmp_name'], $storedPath)) {
                $this->json(['error_code' => 'SAVE_FAILED', 'message' => 'Không thể lưu tệp tải lên.'], 500);
                return;
            }
        }

        $res = $this->queryRepo->analyzeWithRetrySupport($queryToken, $origName, $storedPath, $topK);
        $this->sendAnalyzeResponse($res);
    }

    public function feedback(): void
    {
        $input = json_decode((string) file_get_contents('php://input'), true) ?? $_POST;
        $queryId = (int) ($input['query_id'] ?? 0);
        if ($queryId <= 0) {
            $this->json(['error_code' => 'INVALID_QUERY_ID', 'message' => 'Thiếu mã truy vấn cần phản hồi.'], 400);
            return;
        }

        $selectedId = isset($input['selected_sample_id']) && $input['selected_sample_id'] !== ''
            ? (int) $input['selected_sample_id']
            : null;
        $expectedFamily = isset($input['expected_family']) ? trim((string) $input['expected_family']) : null;
        $comment = isset($input['comment']) ? trim((string) $input['comment']) : null;

        $feedbackId = $this->queryRepo->saveFeedback($queryId, $selectedId, $expectedFamily, $comment);
        $this->json(['feedback_id' => $feedbackId, 'message' => 'Đã ghi nhận phản hồi để cải thiện kho mẫu.'], 201);
    }

    public function rebuildIndex(): void
    {
        $res = $this->sampleRepo->syncPythonIndex();
        if (!$res['ok']) {
            $this->json(['error_code' => $res['error_code'], 'message' => $res['message']], $res['http_code'] ?: 503);
            return;
        }
        $this->json($res['data']);
    }

    private function sendAnalyzeResponse(array $res): void
    {
        if (!$res['ok']) {
            $this->json([
                'ok'          => false,
                'query_id'    => $res['query_id'],
                'query_token' => $res['query_token'],
                'error_code'  => $res['error_code'],
                'message'     => $res['message'],
                'can_retry'   => true,
            ], $res['http_code'] ?: 503);
            return;
        }

        $data = $res['data'];
        $similar = $data['similar_samples'] ?? [];
        $ids = array_column($similar, 'sample_id');
        $dbSamples = [];
        foreach ($this->sampleRepo->findByIds($ids) as $row) {
            $dbSamples[(int) $row['id']] = $row;
        }

        // Bổ sung thông tin tệp audio, nguồn và giấy phép từ MySQL vào danh sách Python trả về
        foreach ($similar as &$item) {
            $sid = (int) ($item['sample_id'] ?? 0);
            if (isset($dbSamples[$sid])) {
                $item['sample_code']   = $dbSamples[$sid]['sample_code'];
                $item['public_url']    = $dbSamples[$sid]['public_url'];
                $item['source_name']   = $dbSamples[$sid]['source_name'];
                $item['usage_license'] = $dbSamples[$sid]['usage_license'];
            }
        }
        $data['similar_samples'] = $similar;

        $this->json([
            'ok'          => true,
            'query_id'    => $res['query_id'],
            'query_token' => $res['query_token'],
            'analysis'    => $data,
        ]);
    }

    private function json(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}