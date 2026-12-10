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
    exit("Không tìm thấy {$metaFile}. Hãy chạy python scripts/download_data.py trước.\n");
}

if (!is_dir($libraryDir)) {
    mkdir($libraryDir, 0775, true);
}

$targetFamilies = ['brass', 'flute', 'guitar', 'keyboard', 'string'];
$limitPerFamily = 25;
$counts = array_fill_keys($targetFamilies, 0);

$examples = json_decode(file_get_contents($metaFile), true);
$sql = "INSERT IGNORE INTO audio_samples 
        (sample_code, instrument_family, instrument_code, pitch, source_name, usage_license, file_path, public_url, status)
        VALUES (:sample_code, :family, :inst_code, :pitch, :source_name, :license, :file_path, :public_url, 'published')";
$stmt = $pdo->prepare($sql);

$inserted = 0;
foreach ($examples as $key => $item) {
    $family = $item['instrument_family_str'] ?? '';
    if (!in_array($family, $targetFamilies, true) || $counts[$family] >= $limitPerFamily) {
        continue;
    }

    $wavName = $key . '.wav';
    $srcWav = $rawDir . '/audio/' . $wavName;
    if (!file_exists($srcWav)) {
        continue;
    }

    $destWav = $libraryDir . '/' . $wavName;
    if (!file_exists($destWav)) {
        copy($srcWav, $destWav);
    }

    // Đường dẫn tương đối tính từ service-python/ đúng theo api-contract.md
    $pythonRelativePath = '../app-php/storage/library/' . $wavName;
    $publicUrl = '/storage/library/' . $wavName;
    $sourceStr = 'NSynth (' . ($item['instrument_source_str'] ?? 'unknown') . ')';

    $stmt->execute([
        ':sample_code' => $key,
        ':family'      => $family,
        ':inst_code'   => $item['instrument_str'] ?? $key,
        ':pitch'       => (int) ($item['pitch'] ?? 60),
        ':source_name' => $sourceStr,
        ':license'     => 'CC BY 4.0 - Google Magenta NSynth',
        ':file_path'   => $pythonRelativePath,
        ':public_url'  => $publicUrl,
    ]);

    $counts[$family]++;
    $inserted++;
}

echo "Đã nạp {$inserted} mẫu âm thanh vào MySQL và app-php/storage/library/.\n";