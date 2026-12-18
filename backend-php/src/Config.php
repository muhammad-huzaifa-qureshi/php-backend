<?php

declare(strict_types=1);

namespace App;

/**
 * Runtime configuration loaded from environment variables with sensible defaults.
 */
final class Config
{
    public readonly string $mlServiceUrl;
    public readonly string $dbPath;
    public readonly string $corsOrigin;
    public readonly string $appEnv;

    public function __construct(
        ?string $mlServiceUrl = null,
        ?string $dbPath = null,
        ?string $corsOrigin = null,
        ?string $appEnv = null,
    ) {
        $this->mlServiceUrl = rtrim($mlServiceUrl ?? $this->env('ML_SERVICE_URL', 'http://127.0.0.1:5001'), '/');
        $this->dbPath = $dbPath ?? $this->env('DB_PATH', __DIR__ . '/../storage/app.sqlite');
        $this->corsOrigin = $corsOrigin ?? $this->env('CORS_ORIGIN', '*');
        $this->appEnv = $appEnv ?? $this->env('APP_ENV', 'local');
    }

    private function env(string $key, string $default): string
    {
        $val = getenv($key);
        if ($val === false || $val === '') {
            return $default;
        }
        return $val;
    }
}
