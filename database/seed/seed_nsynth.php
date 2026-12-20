<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app-php/src/Config.php';
require_once __DIR__ . '/../../app-php/src/Database.php';

use App\Config;
use App\Database;

Config::load(__DIR__ . '/../../.env');
$pdo = Database::getConnection();

$rawDir = __DIR__ . '/../../data/raw/nsynth-test';
$metaFile = $rawDir . '/examples.json';
$libraryDir = __DIR__ . '/../../app-php/storage/library';

if (!file_exists($metaFile)) {
    exit("Không tìm thấy {$metaFile}. Hãy chạy python scripts/download_data.py trước (hoặc nạp từ database/seed/001_nsynth_seed.sql nếu đã có).\n");
}

if (!is_dir($libraryDir) && !mkdir($libraryDir, 0775, true) && !is_dir($libraryDir)) {
    exit("Không thể tạo thư mục {$libraryDir}.\n");
}

$targetFamilies = ['bass', 'brass', 'guitar', 'keyboard', 'organ', 'string'];
$limitPerFamily = 50;
$counts = array_fill_keys($targetFamilies, 0);

$examples = json_decode((string) file_get_contents($metaFile), true);
if (!is_array($examples)) {
    exit("Tệp {$metaFile} không phải JSON hợp lệ.\n");
}

$sql = "INSERT IGNORE INTO audio_samples 
        (sample_code, instrument_family, instrument_code, pitch, source_name, usage_license, file_path, public_url, status)
        VALUES (:sample_code, :family, :inst_code, :pitch, :source_name, :license, :file_path, :public_url, 'published')";
$stmt = $pdo->prepare($sql);

$inserted = 0;
$skipped = 0;
foreach ($examples as $key => $item) {
    if (!is_array($item)) {
        continue;
    }

    $family = strtolower(trim((string) ($item['instrument_family_str'] ?? '')));
    if (!in_array($family, $targetFamilies, true) || $counts[$family] >= $limitPerFamily) {
        continue;
    }

    $wavName = $key . '.wav';
    $srcWav = $rawDir . '/audio/' . $wavName;
    if (!file_exists($srcWav)) {
        continue;
    }

    $destWav = $libraryDir . '/' . $wavName;
    if (!file_exists($destWav) && !copy($srcWav, $destWav)) {
        fwrite(STDERR, "Cảnh báo: không sao chép được {$wavName}\n");
        continue;
    }

    // Đường dẫn tương đối tính từ service-python/ đúng theo docs/api-contract.md
    $pythonRelativePath = '../app-php/storage/library/' . $wavName;
    $publicUrl = '/storage/library/' . $wavName;
    $sourceStr = 'NSynth (' . ($item['instrument_source_str'] ?? 'unknown') . ')';

    $stmt->execute([
        ':sample_code' => $key,
        ':family'      => $family,
        ':inst_code'   => (string) ($item['instrument_str'] ?? $key),
        ':pitch'       => (int) ($item['pitch'] ?? 60),
        ':source_name' => $sourceStr,
        ':license'     => 'CC BY 4.0 - Google Magenta NSynth',
        ':file_path'   => $pythonRelativePath,
        ':public_url'  => $publicUrl,
    ]);

    if ($stmt->rowCount() > 0) {
        $inserted++;
    } else {
        $skipped++;
    }
    $counts[$family]++;
}

$totalSelected = array_sum($counts);
echo "Đã duyệt {$totalSelected} mẫu (thêm mới: {$inserted}, bỏ qua trùng: {$skipped}) vào MySQL và app-php/storage/library/.\n";
foreach ($counts as $family => $count) {
    echo "  - {$family}: {$count}/{$limitPerFamily}\n";
}