<?php

declare(strict_types=1);

final class AudioClassifierService
{
    private const FAMILY_LABELS = [
        'bass'     => ['vnFamily' => 'Dây',  'instrument' => 'Đàn Bass (bass)'],
        'brass'    => ['vnFamily' => 'Hơi',  'instrument' => 'Kèn đồng (brass)'],
        'guitar'   => ['vnFamily' => 'Dây',  'instrument' => 'Đàn Guitar (guitar)'],
        'keyboard' => ['vnFamily' => 'Phím', 'instrument' => 'Đàn Phím / Keyboard (keyboard)'],
        'organ'    => ['vnFamily' => 'Phím', 'instrument' => 'Đàn Organ (organ)'],
        'string'   => ['vnFamily' => 'Dây',  'instrument' => 'Nhạc cụ Dây kéo (string)'],
    ];

    private StorageManager $storage;
    private SampleRepository $samples;

    public function __construct(StorageManager $storage, SampleRepository $samples)
    {
        $this->storage = $storage;
        $this->samples = $samples;
    }

    private function queryFilePath(string $queryId): ?string
    {
        if (!preg_match('/^qry_[a-f0-9]{12}$/', $queryId)) {
            return null;
        }
        $dir = realpath($this->storage->queriesDir());
        if ($dir === false) {
            return null;
        }
        return $dir . DIRECTORY_SEPARATOR . $queryId . '.json';
    }

    public function createQuery(string $audioBase64, string $mimeType, string $fileName, float $durationSec = 0.0): array
    {
        $clean = str_contains($audioBase64, ',')
            ? substr($audioBase64, strpos($audioBase64, ',') + 1)
            : $audioBase64;
        $decoded = base64_decode($clean, true);
        if ($decoded === false || strlen($decoded) === 0) {
            throw new RuntimeException('Dữ liệu âm thanh không hợp lệ.');
        }
        if (strlen($decoded) > AppConfig::MAX_UPLOAD_BYTES) {
            throw new RuntimeException('Tệp âm thanh vượt quá giới hạn 6 MB.');
        }

        $queryId = 'qry_' . bin2hex(random_bytes(6));
        $record = [
            'queryId' => $queryId,
            'fileName' => mb_substr(basename($fileName), 0, 120),
            'mimeType' => preg_match('#^audio/[a-zA-Z0-9.+\-]+$#', $mimeType) ? $mimeType : 'audio/wav',
            'durationSec' => round($durationSec, 2),
            'audioBase64' => $clean,
            'createdAt' => gmdate('c'),
        ];

        $path = $this->queryFilePath($queryId);
        if ($path === null) {
            throw new RuntimeException('Không thể tạo mã truy vấn.');
        }
        $this->storage->writeJson($path, $record);
        $this->pruneOldQueries();

        if ($durationSec > AppConfig::MAX_AI_DURATION_SEC) {
            return ['queryId' => $queryId, 'tooLong' => true];
        }
        return $record;
    }

    private function pruneOldQueries(): void
    {
        $files = glob($this->storage->queriesDir() . '/qry_*.json') ?: [];
        if (count($files) <= AppConfig::MAX_SAVED_QUERIES) {
            return;
        }
        usort($files, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
        foreach (array_slice($files, AppConfig::MAX_SAVED_QUERIES) as $old) {
            @unlink($old);
        }
    }

    public function loadQuery(string $queryId): ?array
    {
        $path = $this->queryFilePath($queryId);
        if ($path === null || !is_file($path)) {
            return null;
        }
        $data = $this->storage->readJson($path, []);
        return !empty($data['audioBase64']) ? $data : null;
    }

    /**
     * Gọi trực tiếp dịch vụ Python FastAPI (`POST /analyze`, mô hình `nsynth-timbre-v2`)
     * để nhận dạng 6 họ nhạc cụ, đo cao độ pYIN, lọc nhiễu micro và tìm Top-5 mẫu âm sắc gần nhất.
     */
    public function classifyQuery(array $query): array
    {
        $queryId = (string) ($query['queryId'] ?? '');
        if ((float) ($query['durationSec'] ?? 0) > AppConfig::MAX_AI_DURATION_SEC) {
            throw new RuntimeException('Tệp âm thanh dài hơn 5 giây. Vui lòng cắt ngắn đoạn nốt đơn rồi thử lại.');
        }

        if (!function_exists('curl_init')) {
            throw new RuntimeException('Máy chủ PHP chưa bật extension cURL để kết nối dịch vụ Python AI.');
        }

        $rawBytes = base64_decode((string) ($query['audioBase64'] ?? ''), true);
        if ($rawBytes === false || $rawBytes === '') {
            throw new RuntimeException('Không thể giải mã dữ liệu âm thanh đã lưu.');
        }

        $fileName = (string) ($query['fileName'] ?? 'sample.wav');
        $ext = strtolower((string) pathinfo($fileName, PATHINFO_EXTENSION));
        if (!in_array($ext, ['wav', 'mp3', 'ogg', 'flac'], true)) {
            $ext = 'wav';
            $fileName = pathinfo($fileName, PATHINFO_FILENAME) . '.wav';
        }

        $tmpFile = $this->writeTempAudio($rawBytes, $ext);
        try {
            $pyRes = $this->postMultipartToPython('/analyze', [
                'file' => new CURLFile($tmpFile, (string) ($query['mimeType'] ?? 'audio/wav'), $fileName),
                'top_k' => '5',
            ], AppConfig::pythonTimeoutSeconds());
        } finally {
            @unlink($tmpFile);
        }

        $rawFamily = strtolower((string) ($pyRes['predicted_family'] ?? 'guitar'));
        $mapped = self::FAMILY_LABELS[$rawFamily] ?? ['vnFamily' => 'Dây', 'instrument' => ucfirst($rawFamily)];
        $vnFamily = $mapped['vnFamily'];
        $confidencePct = max(0, min(100, (int) round(((float) ($pyRes['confidence'] ?? 0.0)) * 100)));

        $noteName = (string) ($pyRes['detected_note_name'] ?? '—');
        $pitchMidi = $pyRes['detected_pitch'] ?? null;
        $pitchDisplay = $pitchMidi !== null ? "{$noteName} (MIDI {$pitchMidi})" : $noteName;

        // Tổng hợp mô tả chi tiết (xác suất 6 họ + SNR + trạng thái lọc nhiễu + cảnh báo)
        $summaryParts = [];
        $probs = is_array($pyRes['probabilities'] ?? null) ? $pyRes['probabilities'] : [];
        if (!empty($probs)) {
            $topProbs = [];
            foreach (array_slice($probs, 0, 4, true) as $famKey => $probVal) {
                $topProbs[] = $famKey . ': ' . round(((float) $probVal) * 100, 1) . '%';
            }
            $summaryParts[] = 'Phân bố xác suất (6 họ NSynth): ' . implode(' · ', $topProbs);
        }
        $snr = isset($pyRes['estimated_snr_db']) ? (float) $pyRes['estimated_snr_db'] : null;
        $denoised = !empty($pyRes['denoised_applied']);
        if ($snr !== null) {
            $summaryParts[] = sprintf(
                'SNR ước lượng: %.1f dB · Lọc nhiễu Wiener: %s',
                $snr,
                $denoised ? 'Đã kích hoạt (thu micro/ồn nền)' : 'Không cần (âm sạch)'
            );
        }
        if (!empty($pyRes['audio_quality_warning'])) {
            $summaryParts[] = 'Lưu ý: ' . (string) $pyRes['audio_quality_warning'];
        }

        $matches = $this->resolvePythonMatches(
            is_array($pyRes['similar_samples'] ?? null) ? $pyRes['similar_samples'] : [],
            $vnFamily,
            $noteName
        );

        return [
            'queryId' => $queryId,
            'predictedFamily' => $vnFamily,
            'predictedFamilyRaw' => $rawFamily,
            'predictedInstrument' => $mapped['instrument'],
            'detectedPitch' => $pitchDisplay,
            'timbreSummary' => implode(' | ', $summaryParts),
            'confidence' => $confidencePct,
            'probabilities' => $probs,
            'estimatedSnrDb' => $snr,
            'denoisedApplied' => $denoised,
            'lowConfidence' => !empty($pyRes['low_confidence']),
            'matches' => $matches,
        ];
    }

    /**
     * Gọi dịch vụ Python FastAPI (`POST /convert`) để tách giai điệu bằng pYIN + Onset
     * và tổng hợp lại bằng kho mẫu NSynth của họ nhạc cụ đích.
     */
    public function convertMelody(
        string $audioBase64,
        string $mimeType,
        string $fileName,
        string $targetFamily
    ): array {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('Máy chủ PHP chưa bật extension cURL để kết nối dịch vụ Python AI.');
        }

        $clean = str_contains($audioBase64, ',')
            ? substr($audioBase64, strpos($audioBase64, ',') + 1)
            : $audioBase64;
        $rawBytes = base64_decode($clean, true);
        if ($rawBytes === false || $rawBytes === '') {
            throw new RuntimeException('Dữ liệu tệp giai điệu không hợp lệ.');
        }
        if (strlen($rawBytes) > 12 * 1024 * 1024) {
            throw new RuntimeException('Tệp giai điệu vượt quá giới hạn 12 MB.');
        }

        $fam = strtolower(trim($targetFamily));
        if (!isset(self::FAMILY_LABELS[$fam])) {
            throw new RuntimeException('Họ nhạc cụ đích không hợp lệ. Chọn 1 trong: bass, brass, guitar, keyboard, organ, string.');
        }

        $safeName = mb_substr(basename($fileName !== '' ? $fileName : 'melody.wav'), 0, 120);
        $ext = strtolower((string) pathinfo($safeName, PATHINFO_EXTENSION));
        if (!in_array($ext, ['wav', 'mp3', 'ogg', 'flac'], true)) {
            $ext = 'wav';
            $safeName = pathinfo($safeName, PATHINFO_FILENAME) . '.wav';
        }

        $tmpFile = $this->writeTempAudio($rawBytes, $ext);
        try {
            $pyRes = $this->postMultipartToPython('/convert', [
                'file' => new CURLFile($tmpFile, $mimeType !== '' ? $mimeType : 'audio/wav', $safeName),
                'target_family' => $fam,
                'response_format' => 'json',
            ], max(35, AppConfig::pythonTimeoutSeconds()));
        } finally {
            @unlink($tmpFile);
        }

        return [
            'targetFamily' => (string) ($pyRes['target_family'] ?? $fam),
            'targetLabel' => self::FAMILY_LABELS[$fam]['instrument'],
            'inputDurationSeconds' => (float) ($pyRes['input_duration_seconds'] ?? 0.0),
            'outputDurationSeconds' => (float) ($pyRes['output_duration_seconds'] ?? 0.0),
            'noteCount' => (int) ($pyRes['note_count'] ?? 0),
            'notes' => is_array($pyRes['notes'] ?? null) ? $pyRes['notes'] : [],
            'synthesisStats' => is_array($pyRes['synthesis_stats'] ?? null) ? $pyRes['synthesis_stats'] : [],
            'audioMimeType' => (string) ($pyRes['audio_mime_type'] ?? 'audio/wav'),
            'audioBase64' => (string) ($pyRes['audio_base64'] ?? ''),
        ];
    }

    private function writeTempAudio(string $bytes, string $ext): string
    {
        $tmpBase = tempnam(sys_get_temp_dir(), 'amsac_ai_');
        if ($tmpBase === false) {
            throw new RuntimeException('Không thể tạo tệp tạm để gửi sang dịch vụ Python AI.');
        }
        $tmpFile = $tmpBase . '.' . $ext;
        @unlink($tmpBase);
        if (file_put_contents($tmpFile, $bytes) === false) {
            throw new RuntimeException('Không thể ghi dữ liệu âm thanh tạm.');
        }
        return $tmpFile;
    }

    private function postMultipartToPython(string $endpoint, array $fields, int $timeoutSec): array
    {
        $url = AppConfig::pythonServiceUrl() . $endpoint;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $timeoutSec,
            CURLOPT_NOPROXY => '127.0.0.1,localhost',
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Expect:'],
            CURLOPT_POSTFIELDS => $fields,
        ]);

        $resp = curl_exec($ch);
        $errNo = curl_errno($ch);
        $errMsg = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($resp === false || $errNo !== 0) {
            throw new RuntimeException(
                'Không kết nối được dịch vụ Python AI tại ' . AppConfig::pythonServiceUrl()
                . '. Hãy chắc chắn bạn đã bật uvicorn cổng 8000 (' . $errMsg . ').'
            );
        }

        $decoded = json_decode((string) $resp, true);
        if ($httpCode >= 400) {
            $detail = is_array($decoded) ? (string) ($decoded['message'] ?? $decoded['detail'] ?? '') : trim((string) $resp);
            throw new RuntimeException($detail !== '' ? $detail : "Dịch vụ Python AI trả về lỗi HTTP {$httpCode}.");
        }
        if (!is_array($decoded)) {
            throw new RuntimeException('Phản hồi JSON từ dịch vụ Python AI không hợp lệ.');
        }
        return $decoded;
    }

    private function resolvePythonMatches(array $similarSamples, string $vnFamily, string $noteName): array
    {
        $libraryMetaById = $this->loadPythonLibraryMetadata();
        $out = [];
        foreach ($similarSamples as $item) {
            $sid = (int) ($item['sample_id'] ?? 0);
            $meta = $libraryMetaById[$sid] ?? null;
            $rawFam = strtolower((string) ($item['instrument_family'] ?? ($meta['instrument_family'] ?? 'guitar')));
            $mapped = self::FAMILY_LABELS[$rawFam] ?? ['vnFamily' => $vnFamily, 'instrument' => ucfirst($rawFam)];
            $pitchInt = isset($item['pitch']) ? (int) $item['pitch'] : (int) ($meta['pitch'] ?? 60);
            $pitchLabel = (string) ($meta['note_name'] ?? $this->midiToNoteName($pitchInt));
            $freqHz = round(440.0 * (2.0 ** (($pitchInt - 69) / 12.0)), 1);
            $simPct = round(((float) ($item['similarity_score'] ?? 0.0)) * 100, 1);

            $filePath = (string) ($meta['file_path'] ?? '');
            $audioUrl = $filePath !== ''
                ? '/storage/library/' . rawurlencode(basename($filePath))
                : AppHelper::url('audio', [
                    'id' => 'nsynth_' . $sid,
                    'family' => $mapped['vnFamily'],
                    'freq' => (string) $freqHz,
                    'dur' => '2.0',
                ]);

            $out[] = [
                'id' => 'nsynth_' . $sid,
                'title' => (string) ($meta['title'] ?? ($mapped['instrument'] . ' ' . $pitchLabel)) . " (Độ tương đồng: {$simPct}%)",
                'instrumentName' => $mapped['instrument'],
                'family' => $mapped['vnFamily'],
                'pitch' => $pitchLabel,
                'frequencyHz' => $freqHz,
                'source' => (string) ($meta['source_name'] ?? 'Google Magenta NSynth (CC BY 4.0)'),
                'audioUrl' => $audioUrl,
                'imageUrl' => SampleRepository::imageForInstrument($rawFam, $mapped['vnFamily']),
            ];
        }

        if (!empty($out)) {
            return $out;
        }

        // Fallback về danh mục nội bộ nếu Python chưa có chỉ mục thư viện
        $catalog = $this->samples->filterPublished();
        return $this->resolveMatches($catalog, [], $vnFamily, $noteName);
    }

    private function loadPythonLibraryMetadata(): array
    {
        $metaPath = dirname(__DIR__, 3) . '/service-python/models/library_metadata.json';
        if (!is_file($metaPath)) {
            return [];
        }
        $raw = @file_get_contents($metaPath);
        if ($raw === false) {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }
        $byId = [];
        foreach ($decoded as $row) {
            if (isset($row['sample_id'])) {
                $byId[(int) $row['sample_id']] = $row;
            }
        }
        return $byId;
    }

    private function midiToNoteName(int $pitch): string
    {
        $names = ['C', 'C#', 'D', 'D#', 'E', 'F', 'F#', 'G', 'G#', 'A', 'A#', 'B'];
        $octave = intdiv($pitch, 12) - 1;
        return $names[(($pitch % 12) + 12) % 12] . $octave;
    }

    private function resolveMatches(array $catalog, array $matchedIds, string $family, string $pitch): array
    {
        $byId = [];
        foreach ($catalog as $s) {
            $byId[(string) $s['id']] = $s;
        }
        $picked = [];
        foreach ($matchedIds as $mid) {
            $key = (string) $mid;
            if (isset($byId[$key])) {
                $picked[$key] = $byId[$key];
            }
        }
        if (empty($picked)) {
            $targetPitch = AppHelper::pitchToNumber($pitch);
            $candidates = array_values(array_filter(
                $catalog,
                static fn(array $s): bool => ($s['family'] ?? '') === $family
            ));
            if (empty($candidates)) {
                $candidates = $catalog;
            }
            if ($targetPitch > 0) {
                usort(
                    $candidates,
                    static fn(array $a, array $b): int => abs(AppHelper::pitchToNumber((string) $a['pitch']) - $targetPitch)
                        <=> abs(AppHelper::pitchToNumber((string) $b['pitch']) - $targetPitch)
                );
            }
            foreach (array_slice($candidates, 0, 5) as $c) {
                $picked[(string) $c['id']] = $c;
            }
        }
        $out = [];
        foreach (array_values($picked) as $item) {
            if (empty($item['imageUrl'])) {
                $item['imageUrl'] = SampleRepository::imageForInstrument(
                    (string) ($item['instrumentSlug'] ?? $item['instrumentName'] ?? ''),
                    (string) ($item['family'] ?? 'Dây')
                );
            }
            $out[] = $item;
        }
        return $out;
    }
}
