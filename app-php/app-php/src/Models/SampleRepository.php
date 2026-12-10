<?php
declare(strict_types=1);

class SampleRepository
{
    public function all(): array
    {
        return [
            [
                'id' => 12,
                'name' => 'Guitar C4 #12',
                'family' => 'guitar',
                'pitch' => '60 (C4)',
                'url' => '/storage/library/guitar_c4_12.wav',
                'source' => 'NSynth Dataset (Google Magenta)',
                'license' => 'CC BY 4.0',
                'published' => true,
            ],
            [
                'id' => 24,
                'name' => 'Flute G4 #24',
                'family' => 'flute',
                'pitch' => '67 (G4)',
                'url' => '/storage/library/flute_g4_24.wav',
                'source' => 'NSynth Dataset (Google Magenta)',
                'license' => 'CC BY 4.0',
                'published' => true,
            ],
            [
                'id' => 99,
                'name' => 'Brass C4 #99 (Tệp lỗi test)',
                'family' => 'brass',
                'pitch' => '60 (C4)',
                'url' => '/storage/library/missing_file.wav',
                'source' => 'NSynth Test Suite',
                'license' => 'CC BY 4.0',
                'published' => true,
            ],
        ];
    }

    public function getFeedbacks(): array
    {
        return [
            [
                'id' => 'FB-101',
                'query_id' => 'qry_a1b2c3d4',
                'sample_id' => '24',
                'note' => 'Âm thực tế là Oboe (Reed), không phải Flute.',
                'created_at' => '10/12/2026 20:15',
            ],
        ];
    }

    public function saveFeedback(string $queryId, string $sampleId, string $note): void
    {
        // Hook lưu vào MySQL trong database/ khi nối DB thật
    }
}