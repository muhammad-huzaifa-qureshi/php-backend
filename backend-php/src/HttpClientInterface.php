<?php

declare(strict_types=1);

namespace App;

/**
 * Abstraction for HTTP calls to the internal Flask ML microservice.
 */
interface HttpClientInterface
{
    /**
     * @param array<string, mixed>|null $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    public function request(string $method, string $url, ?array $payload = null): array;
}
