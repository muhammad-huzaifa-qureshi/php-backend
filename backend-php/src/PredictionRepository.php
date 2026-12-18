<?php

declare(strict_types=1);

namespace App;

use PDO;

/**
 * Persistence for prediction history and record/catalog queries.
 */
final class PredictionRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $result
     */
    public function save(?int $userId, string $model, array $input, array $result): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO predictions (user_id, model, input_json, result_json, prediction_value, unit, created_at)
             VALUES (:user_id, :model, :input_json, :result_json, :prediction_value, :unit, :created_at)'
        );
        $stmt->execute([
            'user_id' => $userId,
            'model' => $model,
            'input_json' => json_encode($input, JSON_THROW_ON_ERROR),
            'result_json' => json_encode($result, JSON_THROW_ON_ERROR),
            'prediction_value' => (float) ($result['prediction'] ?? 0.0),
            'unit' => (string) ($result['unit'] ?? 'runs'),
            'created_at' => gmdate('c'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAll(?int $userId = null, ?string $model = null, int $limit = 50): array
    {
        $conditions = [];
        $params = [];

        if ($userId !== null) {
            $conditions[] = 'user_id = :user_id';
            $params['user_id'] = $userId;
        }
        if ($model !== null && $model !== '') {
            $conditions[] = 'model = :model';
            $params['model'] = $model;
        }

        $where = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $limit = max(1, min($limit, 100));

        $sql = "SELECT id, user_id, model, input_json, result_json, prediction_value, unit, created_at
                FROM predictions {$where}
                ORDER BY id DESC
                LIMIT {$limit}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $rows = $stmt->fetchAll();
        return array_map(fn (array $row): array => $this->formatRow($row), $rows);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, user_id, model, input_json, result_json, prediction_value, unit, created_at
             FROM predictions WHERE id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $this->formatRow($row);
    }

    public function deleteById(int $id, int $userId): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM predictions WHERE id = :id AND user_id = :user_id');
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'user_id' => $row['user_id'] !== null ? (int) $row['user_id'] : null,
            'model' => (string) $row['model'],
            'input' => json_decode((string) $row['input_json'], true),
            'result' => json_decode((string) $row['result_json'], true),
            'prediction' => (float) $row['prediction_value'],
            'unit' => (string) $row['unit'],
            'created_at' => (string) $row['created_at'],
        ];
    }
}
