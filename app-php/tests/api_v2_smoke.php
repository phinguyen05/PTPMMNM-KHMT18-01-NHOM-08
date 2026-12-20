<?php

declare(strict_types=1);

$baseUrl = rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/');
$rootDir = dirname(__DIR__, 2);

$passed = 0;
$failed = 0;

function check(string $name, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        echo "[PASS] {$name}\n";
        $passed++;
    } else {
        echo "[FAIL] {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
        $failed++;
    }
}

function httpCall(string $method, string $url, ?array $multipartFields = null): array
{
    $ch = curl_init($url);
    $headers = [];

    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if ($multipartFields !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $multipartFields);
        }
    }

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 60,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int {
            $trimmed = trim($line);
            if ($trimmed === '') {
                return strlen($line);
            }
            if (preg_match('#^HTTP/\S+\s+\d+#i', $trimmed)) {
                $headers = [];
                return strlen($line);
            }
            $parts = explode(':', $trimmed, 2);
            if (count($parts) === 2) {
                $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return strlen($line);
        },
    ]);

    $body = curl_exec($ch);
    $errNo = curl_errno($ch);
    $errMsg = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [
        'status'  => $status,
        'body'    => $body === false ? '' : (string) $body,
        'json'    => $body !== false ? json_decode((string) $body, true) : null,
        'headers' => $headers,
        'error'   => $errNo !== 0 ? $errMsg : '',
    ];
}

echo "=== Chạy kiểm thử PHP Backend API v2 tại {$baseUrl} ===\n";

$expectedFamilies = ['bass', 'brass', 'guitar', 'keyboard', 'organ', 'string'];

// 1. Kiểm tra /api/health
$res = httpCall('GET', $baseUrl . '/api/health');
$py = $res['json']['python_service'] ?? [];
$actualFamilies = $res['json']['supported_families'] ?? [];
sort($actualFamilies);
check(
    'GET /api/health trả 200, model_loaded=true và đủ 6 họ',
    $res['status'] === 200
        && ($res['json']['php_status'] ?? '') === 'ok'
        && ($py['model_loaded'] ?? false) === true
        && $actualFamilies === $expectedFamilies,
    "status={$res['status']} err={$res['error']} body=" . substr($res['body'], 0, 220)
);
check(
    'GET /api/health indexed_samples khớp published_samples',
    ($res['json']['published_samples'] ?? -1) > 0
        && ($py['indexed_samples'] ?? -2) === ($res['json']['published_samples'] ?? -1),
    "published=" . ($res['json']['published_samples'] ?? 'null') . " indexed=" . ($py['indexed_samples'] ?? 'null')
);

// 2. Kiểm tra /api/samples & lọc theo họ
$res = httpCall('GET', $baseUrl . '/api/samples?family=bass');
$bassSamples = $res['json']['samples'] ?? [];
$allBass = is_array($bassSamples) && count($bassSamples) > 0;
foreach ($bassSamples as $row) {
    if (($row['instrument_family'] ?? '') !== 'bass') {
        $allBass = false;
        break;
    }
}
check(
    'GET /api/samples?family=bass trả dữ liệu đúng họ',
    $res['status'] === 200 && $allBass,
    "status={$res['status']} count=" . (is_array($bassSamples) ? count($bassSamples) : 0)
);

// 3. Kiểm tra /api/samples/compare thiếu ID
$res = httpCall('GET', $baseUrl . '/api/samples/compare?ids=1');
check(
    'GET /api/samples/compare?ids=1 trả 400 INVALID_COMPARE_IDS',
    $res['status'] === 400 && ($res['json']['error_code'] ?? '') === 'INVALID_COMPARE_IDS',
    "status={$res['status']} code=" . ($res['json']['error_code'] ?? 'null')
);

// 4. Kiểm tra Retry với query_token không tồn tại
$res = httpCall('POST', $baseUrl . '/api/analyze', [
    'query_token' => 'nonexistent_smoke_token_0001',
]);
check(
    'POST /api/analyze (token không tồn tại, không file) trả 404 QUERY_NOT_FOUND & can_retry=false',
    $res['status'] === 404
        && ($res['json']['error_code'] ?? '') === 'QUERY_NOT_FOUND'
        && ($res['json']['can_retry'] ?? true) === false,
    "status={$res['status']} body=" . substr($res['body'], 0, 200)
);

// Tạo tệp giả .txt để test từ chối định dạng
$fakeTxt = sys_get_temp_dir() . '/php_smoke_invalid_' . bin2hex(random_bytes(4)) . '.txt';
file_put_contents($fakeTxt, 'not an audio file');

try {
    // 5. /api/analyze từ chối định dạng sai
    $res = httpCall('POST', $baseUrl . '/api/analyze', [
        'file' => new CURLFile($fakeTxt, 'text/plain', 'invalid.txt'),
    ]);
    check(
        'POST /api/analyze với .txt trả 400 UNSUPPORTED_FORMAT',
        $res['status'] === 400
            && ($res['json']['error_code'] ?? '') === 'UNSUPPORTED_FORMAT'
            && ($res['json']['can_retry'] ?? false) === false,
        "status={$res['status']} body=" . substr($res['body'], 0, 200)
    );

    // 6. /api/convert từ chối response_format sai
    $res = httpCall('POST', $baseUrl . '/api/convert', [
        'target_family'   => 'brass',
        'response_format' => 'mp3',
        'file'            => new CURLFile($fakeTxt, 'text/plain', 'invalid.txt'),
    ]);
    check(
        'POST /api/convert response_format=mp3 trả 400 INVALID_RESPONSE_FORMAT',
        $res['status'] === 400 && ($res['json']['error_code'] ?? '') === 'INVALID_RESPONSE_FORMAT',
        "status={$res['status']} body=" . substr($res['body'], 0, 200)
    );

    // 7. /api/convert từ chối target_family sai
    $res = httpCall('POST', $baseUrl . '/api/convert', [
        'target_family'   => 'piano',
        'response_format' => 'json',
        'file'            => new CURLFile($fakeTxt, 'text/plain', 'invalid.txt'),
    ]);
    check(
        'POST /api/convert target_family=piano trả 400 UNSUPPORTED_TARGET_FAMILY',
        $res['status'] === 400 && ($res['json']['error_code'] ?? '') === 'UNSUPPORTED_TARGET_FAMILY',
        "status={$res['status']} body=" . substr($res['body'], 0, 200)
    );

    // 8. /api/convert từ chối định dạng file sai
    $res = httpCall('POST', $baseUrl . '/api/convert', [
        'target_family'   => 'brass',
        'response_format' => 'json',
        'file'            => new CURLFile($fakeTxt, 'text/plain', 'invalid.txt'),
    ]);
    check(
        'POST /api/convert với .txt trả 400 UNSUPPORTED_FORMAT',
        $res['status'] === 400 && ($res['json']['error_code'] ?? '') === 'UNSUPPORTED_FORMAT',
        "status={$res['status']} body=" . substr($res['body'], 0, 200)
    );
} finally {
    if (file_exists($fakeTxt)) {
        @unlink($fakeTxt);
    }
}

// 9. Test live /api/analyze với 1 tệp WAV trong kho và tự dọn bản ghi test
$libraryWavs = glob($rootDir . '/app-php/storage/library/*.wav') ?: [];
if ($libraryWavs !== []) {
    $sampleWav = $libraryWavs[0];
    $testToken = 'smoke_v2_' . bin2hex(random_bytes(8));
    $res = httpCall('POST', $baseUrl . '/api/analyze', [
        'query_token' => $testToken,
        'top_k'       => '5',
        'file'        => new CURLFile($sampleWav, 'audio/wav', basename($sampleWav)),
    ]);

    $analysis = $res['json']['analysis'] ?? [];
    $requiredKeys = [
        'predicted_family', 'confidence', 'probabilities', 'duration_seconds',
        'detected_pitch', 'detected_note_name', 'estimated_snr_db',
        'denoised_applied', 'low_confidence', 'audio_quality_warning', 'similar_samples',
    ];
    $missingKeys = [];
    foreach ($requiredKeys as $k) {
        if (!array_key_exists($k, $analysis)) {
            $missingKeys[] = $k;
        }
    }

    check(
        'POST /api/analyze live trả 200 và đủ metadata v2',
        $res['status'] === 200 && ($res['json']['ok'] ?? false) === true && $missingKeys === [],
        "status={$res['status']} missing=" . implode(',', $missingKeys) . " body=" . substr($res['body'], 0, 220)
    );

    // Dọn bản ghi & tệp tạm của test live
    $uploadedCopy = $rootDir . '/app-php/storage/uploads/' . $testToken . '.wav';
    if (file_exists($uploadedCopy)) {
        @unlink($uploadedCopy);
    }
    try {
        require_once $rootDir . '/app-php/src/Config.php';
        require_once $rootDir . '/app-php/src/Database.php';
        App\Config::load($rootDir . '/.env');
        $pdo = App\Database::getConnection();
        $del = $pdo->prepare('DELETE FROM analysis_queries WHERE query_token = :token');
        $del->execute([':token' => $testToken]);
    } catch (\Throwable $e) {
        echo "[WARN] Không tự dọn được query test trong DB: {$e->getMessage()}\n";
    }
} else {
    echo "[SKIP] Không có tệp WAV nào trong app-php/storage/library để test live /api/analyze.\n";
}

// 10 & 11. Test live /api/convert (json và wav) với tệp demo Twinkle
$melodyWav = $rootDir . '/data/sample/demo/converted/source_twinkle_melody.wav';
if (file_exists($melodyWav)) {
    $resJson = httpCall('POST', $baseUrl . '/api/convert', [
        'target_family'   => 'brass',
        'response_format' => 'json',
        'file'            => new CURLFile($melodyWav, 'audio/wav', basename($melodyWav)),
    ]);
    check(
        'POST /api/convert (json) trả 200, note_count > 0 và audio_base64',
        $resJson['status'] === 200
            && ($resJson['json']['ok'] ?? false) === true
            && ($resJson['json']['target_family'] ?? '') === 'brass'
            && ($resJson['json']['note_count'] ?? 0) > 0
            && !empty($resJson['json']['audio_base64']),
        "status={$resJson['status']} body=" . substr($resJson['body'], 0, 220)
    );

    $resWav = httpCall('POST', $baseUrl . '/api/convert', [
        'target_family'   => 'guitar',
        'response_format' => 'wav',
        'file'            => new CURLFile($melodyWav, 'audio/wav', basename($melodyWav)),
    ]);
    check(
        'POST /api/convert (wav) trả audio/wav hợp lệ (RIFF) và header X-Note-Count',
        $resWav['status'] === 200
            && str_contains(strtolower($resWav['headers']['content-type'] ?? ''), 'audio/wav')
            && str_starts_with($resWav['body'], 'RIFF')
            && (int) ($resWav['headers']['x-note-count'] ?? 0) > 0,
        "status={$resWav['status']} ct=" . ($resWav['headers']['content-type'] ?? '') . " x-note-count=" . ($resWav['headers']['x-note-count'] ?? '')
    );
} else {
    echo "[SKIP] Không tìm thấy data/sample/demo/converted/source_twinkle_melody.wav để test /api/convert.\n";
}

echo "\nTổng kết: {$passed} PASS / {$failed} FAIL\n";
exit($failed > 0 ? 1 : 0);