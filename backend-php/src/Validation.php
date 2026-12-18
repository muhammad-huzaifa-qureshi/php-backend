<?php

declare(strict_types=1);

namespace App;

/**
 * Input specifications and validation rules matching the T20 ML models and auth flows.
 */
final class Validation
{
    /**
     * Model catalog metadata, validation ranges, and Postman examples.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function modelCatalog(): array
    {
        return [
            'batting' => [
                'name' => 'batting',
                'target' => 'Runs',
                'unit' => 'runs',
                'description' => 'Predicts batting runs from balls faced, boundaries, and strike rate (XGBoost Regressor + SHAP).',
                'inputs' => [
                    'balls' => ['min' => 1, 'max' => 100, 'type' => 'number'],
                    'fours' => ['min' => 0, 'max' => 25, 'type' => 'number'],
                    'sixes' => ['min' => 0, 'max' => 25, 'type' => 'number'],
                    'strike_rate' => ['min' => 0.0, 'max' => 500.0, 'type' => 'number'],
                ],
                'example' => ['balls' => 20, 'fours' => 3, 'sixes' => 2, 'strike_rate' => 150],
            ],
            'bowling' => [
                'name' => 'bowling',
                'target' => 'Conceded',
                'unit' => 'runs',
                'description' => 'Predicts runs conceded by a bowler from boundaries, balls bowled, and economy (XGBoost Regressor + SHAP).',
                'inputs' => [
                    'fours' => ['min' => 0, 'max' => 16, 'type' => 'number'],
                    'sixes' => ['min' => 0, 'max' => 12, 'type' => 'number'],
                    'balls' => ['min' => 1, 'max' => 24, 'type' => 'number'],
                    'economy' => ['min' => 0.0, 'max' => 36.0, 'type' => 'number'],
                ],
                'example' => ['fours' => 3, 'sixes' => 1, 'balls' => 24, 'economy' => 8],
            ],
            'win' => [
                'name' => 'win',
                'target' => 'Win probability',
                'unit' => '%',
                'description' => 'Predicts live 2nd-innings chase win probability with SHAP feature contributions (XGBoost Classifier).',
                'inputs' => [
                    'target' => ['min' => 40, 'max' => 400, 'type' => 'number'],
                    'score' => ['min' => 0, 'max' => 350, 'type' => 'number'],
                    'wickets' => ['min' => 0, 'max' => 9, 'type' => 'number'],
                    'balls_bowled' => ['min' => 0, 'max' => 119, 'type' => 'number'],
                ],
                'example' => ['target' => 180, 'score' => 95, 'wickets' => 2, 'balls_bowled' => 66],
            ],
        ];
    }

    /**
     * Validate prediction payload for a given model kind.
     *
     * @param array<string, mixed> $data
     * @return array{error: string, missing?: list<string>, extra?: list<string>}|null
     */
    public static function validatePrediction(string $kind, array $data): ?array
    {
        $catalog = self::modelCatalog();
        if (!isset($catalog[$kind])) {
            return ['error' => "Unknown model '{$kind}'"];
        }

        /** @var array<string, array{min: float|int, max: float|int, type: string}> $inputs */
        $inputs = $catalog[$kind]['inputs'];

        $missing = [];
        foreach (array_keys($inputs) as $key) {
            if (!array_key_exists($key, $data)) {
                $missing[] = $key;
            }
        }

        $extra = [];
        foreach (array_keys($data) as $key) {
            if (!array_key_exists((string) $key, $inputs)) {
                $extra[] = (string) $key;
            }
        }

        if ($missing !== [] || $extra !== []) {
            return [
                'error' => 'Input mismatch',
                'missing' => $missing,
                'extra' => $extra,
            ];
        }

        foreach ($inputs as $key => $range) {
            $value = $data[$key];
            if (is_bool($value) || (!is_int($value) && !is_float($value))) {
                return ['error' => "'{$key}' must be a number"];
            }
            if ($value < $range['min'] || $value > $range['max']) {
                return ['error' => "'{$key}' must be between {$range['min']} and {$range['max']}"];
            }
        }

        if ($kind === 'win' && $data['score'] >= $data['target']) {
            return ['error' => "'score' must be below the target"];
        }

        return null;
    }

    /**
     * @param array<string, mixed> $data
     * @return string|null Error message or null if valid
     */
    public static function validateRegister(array $data): ?string
    {
        $name = $data['name'] ?? null;
        $email = $data['email'] ?? null;
        $password = $data['password'] ?? null;

        if (!is_string($name) || trim($name) === '') {
            return "'name' is required";
        }
        if (!is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return "Valid 'email' is required";
        }
        if (!is_string($password) || strlen($password) < 6) {
            return "'password' must be at least 6 characters";
        }
        return null;
    }

    /**
     * @param array<string, mixed> $data
     * @return string|null Error message or null if valid
     */
    public static function validateLogin(array $data): ?string
    {
        $email = $data['email'] ?? null;
        $password = $data['password'] ?? null;

        if (!is_string($email) || trim($email) === '') {
            return "'email' is required";
        }
        if (!is_string($password) || $password === '') {
            return "'password' is required";
        }
        return null;
    }
}
