<?php

declare(strict_types=1);

namespace App\Controllers;

use App\QueryRepository;
use App\SampleRepository;

class WebController
{
    private const NOTE_NAMES = ['C', 'C#', 'D', 'D#', 'E', 'F', 'F#', 'G', 'G#', 'A', 'A#', 'B'];

    public function __construct(
        private SampleRepository $sampleRepo,
        private QueryRepository $queryRepo
    ) {}

    public static function formatPitch(int $pitch): string
    {
        $octave = intdiv($pitch, 12) - 1;
        $note = self::NOTE_NAMES[$pitch % 12] ?? 'C';
        return "{$pitch} ({$note}{$octave})";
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
        $allSamples = $page === 'admin'
            ? $this->sampleRepo->listAll()
            : $this->sampleRepo->listPublished();
        $feedbacks = $page === 'admin'
            ? $this->queryRepo->listRecentFeedbacks()
            : [];

        include __DIR__ . '/../../templates/layout.php';
    }
}