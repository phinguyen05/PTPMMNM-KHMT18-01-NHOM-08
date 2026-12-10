<?php

declare(strict_types=1);

namespace App;

use PDO;

class SampleRepository
{
    public function __construct(
        private PDO $pdo,
        private PythonServiceClient $pythonClient
    ) {}

    public function listAll(): array
    {
        $stmt = $this->pdo->query("SELECT * FROM audio_samples ORDER BY id DESC");
        return $stmt->fetchAll();
    }

    public function listPublished(?string $family = null, ?int $pitch = null): array
    {
        $sql = "SELECT * FROM audio_samples WHERE status = 'published'";
        $params = [];

        if ($family !== null && $family !== '') {
            $sql .= " AND instrument_family = :family";
            $params[':family'] = $family;
        }
        if ($pitch !== null) {
            $sql .= " AND pitch = :pitch";
            $params[':pitch'] = $pitch;
        }

        $sql .= " ORDER BY id ASC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findByIds(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare("SELECT * FROM audio_samples WHERE id IN ({$placeholders}) AND status = 'published'");
        $stmt->execute(array_values($ids));
        return $stmt->fetchAll();
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO audio_samples (sample_code, instrument_family, instrument_code, pitch, source_name, usage_license, file_path, public_url, status)
             VALUES (:sample_code, :instrument_family, :instrument_code, :pitch, :source_name, :usage_license, :file_path, :public_url, :status)"
        );
        $stmt->execute([
            ':sample_code'       => $data['sample_code'],
            ':instrument_family' => $data['instrument_family'],
            ':instrument_code'   => $data['instrument_code'],
            ':pitch'             => (int) $data['pitch'],
            ':source_name'       => $data['source_name'] ?? 'Nhập thủ công',
            ':usage_license'     => $data['usage_license'] ?? 'Nội bộ nhóm 08',
            ':file_path'         => $data['file_path'],
            ':public_url'        => $data['public_url'],
            ':status'            => $data['status'] ?? 'published',
        ]);
        $id = (int) $this->pdo->lastInsertId();
        $this->syncPythonIndex();
        return $id;
    }

    public function updateLabelAndStatus(int $id, string $family, int $pitch, string $status): array
    {
        $stmt = $this->pdo->prepare(
            "UPDATE audio_samples SET instrument_family = :family, pitch = :pitch, status = :status WHERE id = :id"
        );
        $stmt->execute([
            ':family' => $family,
            ':pitch'  => $pitch,
            ':status' => $status,
            ':id'     => $id,
        ]);
        return $this->syncPythonIndex();
    }

    public function syncPythonIndex(): array
    {
        $stmt = $this->pdo->query(
            "SELECT id AS sample_id, file_path, instrument_family, pitch, status 
             FROM audio_samples WHERE status = 'published'"
        );
        $samples = $stmt->fetchAll();
        foreach ($samples as &$row) {
            $row['sample_id'] = (int) $row['sample_id'];
            $row['pitch'] = (int) $row['pitch'];
        }
        return $this->pythonClient->rebuildIndex($samples);
    }
}