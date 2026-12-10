<?php
declare(strict_types=1);

class AudioClassifierService
{
    public function recognize(string $fileName, ?string $retryQueryId = null): array
    {
        $queryId = $retryQueryId ?: ('qry_' . substr(bin2hex(random_bytes(4)), 0, 8));

        if (stripos($fileName, 'error') !== false || stripos($fileName, 'timeout') !== false) {
            return [
                'status' => 'error',
                'query_id' => $queryId,
                'message' => 'Dịch vụ Python gặp lỗi hoặc timeout khi xử lý tệp "' . htmlspecialchars($fileName) . '".',
            ];
        }

        return [
            'status' => 'ok',
            'query_id' => $queryId,
            'predicted_family' => 'Guitar',
            'confidence' => 0.94,
            'nearest_samples' => [
                [
                    'id' => 12,
                    'name' => 'Guitar C4 #12',
                    'family' => 'guitar',
                    'pitch' => '60 (C4)',
                    'source' => 'NSynth / CC BY 4.0',
                    'url' => '/storage/library/guitar_c4_12.wav',
                ],
                [
                    'id' => 24,
                    'name' => 'Flute G4 #24',
                    'family' => 'flute',
                    'pitch' => '67 (G4)',
                    'source' => 'NSynth / CC BY 4.0',
                    'url' => '/storage/library/flute_g4_24.wav',
                ],
            ],
        ];
    }
}