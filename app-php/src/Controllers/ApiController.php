<?php

declare(strict_types=1);

namespace App\Controllers;

use App\PythonServiceClient;
use App\QueryRepository;
use App\SampleRepository;

class ApiController
{
    public const SUPPORTED_FAMILIES = ['bass', 'brass', 'guitar', 'keyboard', 'organ', 'string'];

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
        $supportedFamilies = ($pyHealth['ok'] && isset($pyHealth['data']['supported_families']) && is_array($pyHealth['data']['supported_families']))
            ? $pyHealth['data']['supported_families']
            : self::SUPPORTED_FAMILIES;

        $this->json([
            'php_status'         => 'ok',
            'published_samples'  => count($samples),
            'supported_families' => $supportedFamilies,
            'python_service'     => $pyHealth['ok'] ? $pyHealth['data'] : [
                'status'     => 'unavailable',
                'error_code' => $pyHealth['error_code'] ?? 'PYTHON_UNAVAILABLE',
                'message'    => $pyHealth['message'] ?? 'Không kết nối được Python service.',
            ],
        ]);
    }

    public function listSamples(): void
    {
        $family = isset($_GET['family']) && trim((string) $_GET['family']) !== ''
            ? strtolower(trim((string) $_GET['family']))
            : null;
        $pitch = (isset($_GET['pitch']) && $_GET['pitch'] !== '') ? (int) $_GET['pitch'] : null;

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
        \App\AuthGuard::requireAdminJson(\App\Database::getConnection());
        $uploadError = $this->validateUploadedFile('file', 'Vui lòng chọn tệp âm thanh hợp lệ.');
        if ($uploadError !== null) {
            $this->json($uploadError['body'], $uploadError['status']);
            return;
        }

        $ext = strtolower(pathinfo((string) $_FILES['file']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $this->allowedExtensions, true)) {
            $this->json(['error_code' => 'UNSUPPORTED_FORMAT', 'message' => 'Chỉ hỗ trợ .wav, .mp3, .ogg, .flac.'], 400);
            return;
        }

        $family = strtolower(trim((string) ($_POST['instrument_family'] ?? '')));
        $pitch  = (int) ($_POST['pitch'] ?? 60);
        if ($family === '') {
            $this->json(['error_code' => 'MISSING_FAMILY', 'message' => 'Thiếu thông tin họ nhạc cụ.'], 400);
            return;
        }
        if (!in_array($family, self::SUPPORTED_FAMILIES, true)) {
            $this->json([
                'error_code' => 'INVALID_FAMILY',
                'message'    => 'Họ nhạc cụ không hợp lệ. Hỗ trợ: ' . implode(', ', self::SUPPORTED_FAMILIES) . '.',
            ], 400);
            return;
        }
        if ($pitch < 0 || $pitch > 127) {
            $this->json(['error_code' => 'INVALID_PITCH', 'message' => 'Cao độ MIDI phải nằm trong khoảng 0–127.'], 400);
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
        \App\AuthGuard::requireAdminJson(\App\Database::getConnection());
        $input = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }

        $family = strtolower(trim((string) ($input['instrument_family'] ?? '')));
        $pitch  = (int) ($input['pitch'] ?? 60);
        $status = ($input['status'] ?? 'published') === 'unpublished' ? 'unpublished' : 'published';

        if ($family === '') {
            $this->json(['error_code' => 'MISSING_FAMILY', 'message' => 'Họ nhạc cụ không được để trống.'], 400);
            return;
        }
        if (!in_array($family, self::SUPPORTED_FAMILIES, true)) {
            $this->json([
                'error_code' => 'INVALID_FAMILY',
                'message'    => 'Họ nhạc cụ không hợp lệ. Hỗ trợ: ' . implode(', ', self::SUPPORTED_FAMILIES) . '.',
            ], 400);
            return;
        }
        if ($pitch < 0 || $pitch > 127) {
            $this->json(['error_code' => 'INVALID_PITCH', 'message' => 'Cao độ MIDI phải nằm trong khoảng 0–127.'], 400);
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
        $topK = isset($_POST['top_k']) ? max(1, min(50, (int) $_POST['top_k'])) : 5;
        $queryToken = trim((string) ($_POST['query_token'] ?? ''));

        if ($queryToken !== '' && !preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $queryToken)) {
            $this->json(['error_code' => 'INVALID_QUERY_TOKEN', 'message' => 'Mã phiên truy vấn không hợp lệ.'], 400);
            return;
        }

        // Trường hợp bấm thử lại (Retry) từ bản ghi đã lưu trước đó
        if ($queryToken !== '' && (!isset($_FILES['file']) || $_FILES['file']['error'] === UPLOAD_ERR_NO_FILE)) {
            $res = $this->queryRepo->analyzeWithRetrySupport($queryToken, '', '', $topK);
            $this->sendAnalyzeResponse($res);
            return;
        }

        $uploadError = $this->validateUploadedFile('file', 'Vui lòng tải lên tệp âm thanh nốt đơn.');
        if ($uploadError !== null) {
            $this->json($uploadError['body'], $uploadError['status']);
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

    public function convert(): void
    {
        $responseFormat = strtolower(trim((string) ($_POST['response_format'] ?? 'json')));
        if (!in_array($responseFormat, ['json', 'wav'], true)) {
            $this->json([
                'ok'         => false,
                'error_code' => 'INVALID_RESPONSE_FORMAT',
                'message'    => 'Giá trị response_format chỉ hỗ trợ "json" hoặc "wav".',
            ], 400);
            return;
        }

        $targetFamily = strtolower(trim((string) ($_POST['target_family'] ?? '')));
        if (!in_array($targetFamily, self::SUPPORTED_FAMILIES, true)) {
            $this->json([
                'ok'         => false,
                'error_code' => 'UNSUPPORTED_TARGET_FAMILY',
                'message'    => 'Họ nhạc cụ đích không hợp lệ. Hỗ trợ: ' . implode(', ', self::SUPPORTED_FAMILIES) . '.',
            ], 400);
            return;
        }

        $uploadError = $this->validateUploadedFile('file', 'Vui lòng tải lên tệp giai điệu hợp lệ (tối đa 30 giây).');
        if ($uploadError !== null) {
            $this->json(['ok' => false] + $uploadError['body'], $uploadError['status']);
            return;
        }

        $origName = (string) $_FILES['file']['name'];
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, $this->allowedExtensions, true)) {
            $this->json([
                'ok'         => false,
                'error_code' => 'UNSUPPORTED_FORMAT',
                'message'    => 'Định dạng tệp không hợp lệ. Chỉ chấp nhận .wav, .mp3, .ogg, .flac.',
            ], 400);
            return;
        }

        $uploadDir = __DIR__ . '/../../storage/uploads';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        $tempPath = $uploadDir . '/convert_' . bin2hex(random_bytes(16)) . '.' . $ext;
        if (!move_uploaded_file($_FILES['file']['tmp_name'], $tempPath)) {
            $this->json([
                'ok'         => false,
                'error_code' => 'SAVE_FAILED',
                'message'    => 'Không thể lưu tạm tệp giai điệu tải lên.',
            ], 500);
            return;
        }

        try {
            $res = $this->pythonClient->convert($tempPath, $targetFamily, $responseFormat);
        } finally {
            if (file_exists($tempPath)) {
                @unlink($tempPath);
            }
        }

        if (!$res['ok']) {
            $this->json([
                'ok'         => false,
                'error_code' => $res['error_code'] ?? 'PYTHON_ERROR',
                'message'    => $res['message'] ?? 'Không chuyển đổi được giai điệu.',
            ], $res['http_code'] ?: 503);
            return;
        }

        if ($responseFormat === 'wav') {
            $rawBody = (string) ($res['raw_body'] ?? '');
            $headers = is_array($res['headers'] ?? null) ? $res['headers'] : [];
            $disposition = $this->sanitizeHeaderValue(
                $headers['content-disposition'] ?? 'attachment; filename="converted_' . $targetFamily . '.wav"'
            );
            $noteCount = $this->sanitizeHeaderValue($headers['x-note-count'] ?? '0');
            $headerFamily = $this->sanitizeHeaderValue($headers['x-target-family'] ?? $targetFamily);

            http_response_code(200);
            header('Content-Type: audio/wav');
            header('Content-Disposition: ' . $disposition);
            header('X-Note-Count: ' . $noteCount);
            header('X-Target-Family: ' . $headerFamily);
            header('Content-Length: ' . strlen($rawBody));
            echo $rawBody;
            return;
        }

        $this->json(['ok' => true] + ($res['data'] ?? []));
    }

    public function feedback(): void
    {
        \App\AuthGuard::requireAuthJson(\App\Database::getConnection());
        $input = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }

        $queryId = (int) ($input['query_id'] ?? 0);
        if ($queryId <= 0) {
            $this->json(['error_code' => 'INVALID_QUERY_ID', 'message' => 'Thiếu mã truy vấn cần phản hồi.'], 400);
            return;
        }

        $selectedId = isset($input['selected_sample_id']) && $input['selected_sample_id'] !== ''
            ? (int) $input['selected_sample_id']
            : null;
        $expectedFamily = isset($input['expected_family']) && trim((string) $input['expected_family']) !== ''
            ? strtolower(trim((string) $input['expected_family']))
            : null;
        $comment = isset($input['comment']) ? trim((string) $input['comment']) : null;

        $feedbackId = $this->queryRepo->saveFeedback($queryId, $selectedId, $expectedFamily, $comment);
        $this->json(['feedback_id' => $feedbackId, 'message' => 'Đã ghi nhận phản hồi để cải thiện kho mẫu.'], 201);
    }

    public function rebuildIndex(): void
    {
        \App\AuthGuard::requireAdminJson(\App\Database::getConnection());
        $res = $this->sampleRepo->syncPythonIndex();
        if (!$res['ok']) {
            $this->json(['error_code' => $res['error_code'], 'message' => $res['message']], $res['http_code'] ?: 503);
            return;
        }
        $this->json($res['data']);
    }

    private function validateUploadedFile(string $field, string $defaultMessage): ?array
    {
        if (!isset($_FILES[$field])) {
            return [
                'status' => 400,
                'body'   => ['error_code' => 'UPLOAD_ERROR', 'message' => $defaultMessage],
            ];
        }

        $error = (int) ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            return [
                'status' => 413,
                'body'   => [
                    'error_code' => 'FILE_TOO_LARGE',
                    'message'    => 'Kích thước tệp vượt quá giới hạn tải lên của máy chủ PHP (upload_max_filesize).',
                ],
            ];
        }
        if ($error !== UPLOAD_ERR_OK) {
            return [
                'status' => 400,
                'body'   => ['error_code' => 'UPLOAD_ERROR', 'message' => $defaultMessage],
            ];
        }
        if ((int) ($_FILES[$field]['size'] ?? 0) <= 0) {
            return [
                'status' => 422,
                'body'   => ['error_code' => 'INVALID_AUDIO', 'message' => 'Tệp âm thanh rỗng hoặc không hợp lệ.'],
            ];
        }

        return null;
    }

    private function sendAnalyzeResponse(array $res): void
    {
        if (!$res['ok']) {
            $httpCode = (int) ($res['http_code'] ?: 503);
            $errorCode = (string) ($res['error_code'] ?? 'PYTHON_ERROR');
            $canRetry = $httpCode >= 500 || in_array($errorCode, [
                'PYTHON_UNAVAILABLE',
                'PYTHON_TIMEOUT',
                'MODEL_NOT_READY',
                'PYTHON_ERROR',
            ], true);

            $this->json([
                'ok'          => false,
                'query_id'    => $res['query_id'],
                'query_token' => $res['query_token'],
                'error_code'  => $errorCode,
                'message'     => $res['message'],
                'can_retry'   => $canRetry,
            ], $httpCode);
            return;
        }

        $data = $res['data'];
        $similar = $data['similar_samples'] ?? [];
        $ids = array_column($similar, 'sample_id');
        $dbSamples = [];
        if ($ids !== []) {
            foreach ($this->sampleRepo->findByIds($ids) as $row) {
                $dbSamples[(int) $row['id']] = $row;
            }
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
        unset($item);
        $data['similar_samples'] = $similar;

        $this->json([
            'ok'          => true,
            'query_id'    => $res['query_id'],
            'query_token' => $res['query_token'],
            'analysis'    => $data,
        ]);
    }

    private function sanitizeHeaderValue(string $value): string
    {
        return str_replace(["\r", "\n"], '', $value);
    }

    private function json(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    public function login(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $raw = json_decode((string) file_get_contents('php://input'), true);
        $data = is_array($raw) ? $raw : $_POST;

        $email = mb_strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            http_response_code(400);
            echo json_encode(['error' => 'INVALID_CREDENTIALS', 'message' => 'Email hoặc mật khẩu không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $pdo = \App\Database::getConnection();
        $stmt = $pdo->prepare('SELECT id, full_name, email, password_hash, role, status FROM users WHERE LOWER(email) = :email LIMIT 1');
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            http_response_code(401);
            echo json_encode(['error' => 'INVALID_CREDENTIALS', 'message' => 'Sai email hoặc mật khẩu.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        if ($user['status'] !== 'active') {
            http_response_code(403);
            echo json_encode(['error' => 'ACCOUNT_LOCKED', 'message' => 'Tài khoản đã bị khóa.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        \App\AuthGuard::loginUser($user);
        unset($user['password_hash']);
        echo json_encode(['user' => $user], JSON_UNESCAPED_UNICODE);
    }

    public function register(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $raw = json_decode((string) file_get_contents('php://input'), true);
        $data = is_array($raw) ? $raw : $_POST;

        $fullName = trim((string) ($data['full_name'] ?? $data['display_name'] ?? ''));
        $email = mb_strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');

        if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 120) {
            http_response_code(400);
            echo json_encode(['error' => 'INVALID_NAME', 'message' => 'Họ tên phải từ 2 đến 120 ký tự.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode(['error' => 'INVALID_EMAIL', 'message' => 'Địa chỉ email không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        if (strlen($password) < 6) {
            http_response_code(400);
            echo json_encode(['error' => 'WEAK_PASSWORD', 'message' => 'Mật khẩu tối thiểu 6 ký tự.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $pdo = \App\Database::getConnection();
        $check = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = :email LIMIT 1');
        $check->execute([':email' => $email]);
        if ($check->fetch()) {
            http_response_code(409);
            echo json_encode(['error' => 'EMAIL_EXISTS', 'message' => 'Email này đã được đăng ký.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        // Bắt buộc gán role = 'user', bỏ qua mọi trường role từ phía client
        $stmt = $pdo->prepare(
            "INSERT INTO users (full_name, email, password_hash, role, status)
             VALUES (:full_name, :email, :password_hash, 'user', 'active')"
        );
        $stmt->execute([
            ':full_name' => $fullName,
            ':email' => $email,
            ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ]);

        $user = [
            'id' => (string) $pdo->lastInsertId(),
            'full_name' => $fullName,
            'email' => $email,
            'role' => 'user',
            'status' => 'active',
        ];
        \App\AuthGuard::loginUser($user);
        http_response_code(201);
        echo json_encode(['user' => $user], JSON_UNESCAPED_UNICODE);
    }

    public function logout(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        \App\AuthGuard::logoutUser();
        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function me(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $user = \App\AuthGuard::currentUser(\App\Database::getConnection());
        if ($user === null) {
            http_response_code(401);
            echo json_encode(['error' => 'UNAUTHENTICATED', 'user' => null], JSON_UNESCAPED_UNICODE);
            return;
        }
        echo json_encode(['user' => $user], JSON_UNESCAPED_UNICODE);
    }
}