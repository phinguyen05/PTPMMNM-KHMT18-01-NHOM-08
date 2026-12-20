<?php

declare(strict_types=1);

namespace App;

use PDO;

class QueryRepository
{
    public function __construct(
        private PDO $pdo,
        private PythonServiceClient $pythonClient
    ) {}

    public function analyzeWithRetrySupport(string $queryToken, string $originalName, string $storedPath, int $topK = 5): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM analysis_queries WHERE query_token = :token");
        $stmt->execute([':token' => $queryToken]);
        $existing = $stmt->fetch();

        if (!$existing) {
            if ($storedPath === '') {
                return [
                    'ok'          => false,
                    'http_code'   => 404,
                    'error_code'  => 'QUERY_NOT_FOUND',
                    'message'     => 'Không tìm thấy bản ghi truy vấn trước đó để thử lại. Vui lòng tải lại tệp âm thanh.',
                    'query_id'    => null,
                    'query_token' => $queryToken,
                ];
            }

            $ins = $this->pdo->prepare(
                "INSERT INTO analysis_queries (query_token, original_filename, stored_path, status)
                 VALUES (:token, :orig, :path, 'pending')"
            );
            $ins->execute([
                ':token' => $queryToken,
                ':orig'  => $originalName,
                ':path'  => $storedPath,
            ]);
            $queryId = (int) $this->pdo->lastInsertId();
        } else {
            $queryId = (int) $existing['id'];
            $storedPath = (string) $existing['stored_path'];
        }

        $res = $this->pythonClient->analyze($storedPath, $topK);

        if ($res['ok']) {
            $data = $res['data'];
            $upd = $this->pdo->prepare(
                "UPDATE analysis_queries
                 SET predicted_family = :family, confidence = :conf, result_json = :json,
                     status = 'completed', error_code = NULL, error_message = NULL
                 WHERE id = :id"
            );
            $upd->execute([
                ':family' => $data['predicted_family'] ?? null,
                ':conf'   => isset($data['confidence']) ? (float) $data['confidence'] : null,
                ':json'   => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ':id'     => $queryId,
            ]);
        } else {
            $upd = $this->pdo->prepare(
                "UPDATE analysis_queries
                 SET status = 'failed', error_code = :code, error_message = :msg
                 WHERE id = :id"
            );
            $upd->execute([
                ':code' => substr((string) ($res['error_code'] ?? 'PYTHON_ERROR'), 0, 60),
                ':msg'  => (string) ($res['message'] ?? 'Lỗi xử lý từ dịch vụ Python.'),
                ':id'   => $queryId,
            ]);
        }

        $res['query_id'] = $queryId;
        $res['query_token'] = $queryToken;
        return $res;
    }

    public function saveFeedback(int $queryId, ?int $selectedSampleId, ?string $expectedFamily, ?string $comment): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO search_feedbacks (query_id, selected_sample_id, expected_family, comment)
             VALUES (:qid, :sid, :family, :comment)"
        );
        $stmt->execute([
            ':qid'     => $queryId,
            ':sid'     => $selectedSampleId,
            ':family'  => ($expectedFamily !== null && $expectedFamily !== '') ? strtolower(trim($expectedFamily)) : null,
            ':comment' => $comment,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function listRecentFeedbacks(int $limit = 50): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT f.id, f.query_id, f.selected_sample_id, f.expected_family, f.comment, f.created_at,
                    q.original_filename, q.predicted_family, s.sample_code
             FROM search_feedbacks f
             LEFT JOIN analysis_queries q ON q.id = f.query_id
             LEFT JOIN audio_samples s ON s.id = f.selected_sample_id
             ORDER BY f.id DESC
             LIMIT :lim"
        );
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}