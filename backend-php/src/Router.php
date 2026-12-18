<?php

declare(strict_types=1);

namespace App;

use Throwable;

/**
 * REST API router for T20 Predictor PHP backend.
 */
final class Router
{
    public function __construct(
        private readonly Config $config,
        private readonly HttpClientInterface $http,
        private readonly AuthService $auth,
        private readonly PredictionRepository $predictions,
    ) {
    }

    /**
     * Handle an incoming HTTP request and return structured response data.
     *
     * @param array<string, string> $query
     * @param array<string, mixed>|null $jsonBody
     * @return array{status: int, headers: array<string, string>, body: array<string, mixed>}
     */
    public function handle(
        string $method,
        string $path,
        array $query = [],
        ?array $jsonBody = null,
        ?string $authHeader = null,
    ): array {
        $method = strtoupper($method);
        $path = '/' . trim($path, '/');

        if ($method === 'OPTIONS') {
            return $this->response(204, []);
        }

        if ($method === 'GET' && $path === '/health') {
            return $this->handleHealth();
        }

        if ($method === 'GET' && $path === '/api/models') {
            return $this->response(200, [
                'models' => array_values(Validation::modelCatalog()),
            ]);
        }

        if ($method === 'POST' && $path === '/api/auth/register') {
            return $this->handleRegister($jsonBody);
        }

        if ($method === 'POST' && $path === '/api/auth/login') {
            return $this->handleLogin($jsonBody);
        }

        if ($method === 'POST' && $path === '/api/auth/logout') {
            $user = $this->auth->authenticate($authHeader);
            if ($user === null) {
                return $this->response(401, ['error' => 'Unauthorized']);
            }
            $this->auth->logout($user['token']);
            return $this->response(200, ['status' => 'logged_out']);
        }

        if ($method === 'GET' && $path === '/api/auth/me') {
            $user = $this->auth->authenticate($authHeader);
            if ($user === null) {
                return $this->response(401, ['error' => 'Unauthorized']);
            }
            unset($user['token']);
            return $this->response(200, ['user' => $user]);
        }

        if ($method === 'POST' && preg_match('#^/(?:api/)?predict/([a-zA-Z0-9_-]+)$#', $path, $matches) === 1) {
            return $this->handlePredict($matches[1], $jsonBody, $authHeader);
        }

        if ($method === 'GET' && $path === '/api/predictions') {
            return $this->handleListPredictions($query, $authHeader);
        }

        if ($method === 'GET' && preg_match('#^/api/predictions/(\d+)$#', $path, $matches) === 1) {
            $record = $this->predictions->findById((int) $matches[1]);
            if ($record === null) {
                return $this->response(404, ['error' => 'Prediction record not found']);
            }
            return $this->response(200, $record);
        }

        if ($method === 'DELETE' && preg_match('#^/api/predictions/(\d+)$#', $path, $matches) === 1) {
            $user = $this->auth->authenticate($authHeader);
            if ($user === null) {
                return $this->response(401, ['error' => 'Unauthorized']);
            }
            $deleted = $this->predictions->deleteById((int) $matches[1], $user['id']);
            if (!$deleted) {
                return $this->response(404, ['error' => 'Prediction record not found or not owned by user']);
            }
            return $this->response(200, ['status' => 'deleted', 'id' => (int) $matches[1]]);
        }

        return $this->response(404, ['error' => "Route '{$method} {$path}' not found"]);
    }

    /**
     * @return array{status: int, headers: array<string, string>, body: array<string, mixed>}
     */
    private function handleHealth(): array
    {
        $mlStatus = 'unreachable';
        $models = array_keys(Validation::modelCatalog());

        try {
            $res = $this->http->request('GET', $this->config->mlServiceUrl . '/health');
            if ($res['status'] === 200 && ($res['body']['status'] ?? '') === 'ok') {
                $mlStatus = 'ok';
                if (is_array($res['body']['models'] ?? null)) {
                    $models = $res['body']['models'];
                }
            } else {
                $mlStatus = 'degraded';
            }
        } catch (Throwable) {
            $mlStatus = 'unreachable';
        }

        return $this->response(200, [
            'status' => 'ok',
            'service' => 'php-backend',
            'ml_service' => $mlStatus,
            'models' => $models,
        ]);
    }

    /**
     * @param array<string, mixed>|null $jsonBody
     * @return array{status: int, headers: array<string, string>, body: array<string, mixed>}
     */
    private function handleRegister(?array $jsonBody): array
    {
        if ($jsonBody === null) {
            return $this->response(400, ['error' => 'Expected a JSON object']);
        }

        $err = Validation::validateRegister($jsonBody);
        if ($err !== null) {
            return $this->response(400, ['error' => $err]);
        }

        $result = $this->auth->register(
            (string) $jsonBody['name'],
            (string) $jsonBody['email'],
            (string) $jsonBody['password']
        );

        if (isset($result['error'])) {
            return $this->response((int) $result['status'], ['error' => $result['error']]);
        }

        return $this->response(201, $result);
    }

    /**
     * @param array<string, mixed>|null $jsonBody
     * @return array{status: int, headers: array<string, string>, body: array<string, mixed>}
     */
    private function handleLogin(?array $jsonBody): array
    {
        if ($jsonBody === null) {
            return $this->response(400, ['error' => 'Expected a JSON object']);
        }

        $err = Validation::validateLogin($jsonBody);
        if ($err !== null) {
            return $this->response(400, ['error' => $err]);
        }

        $result = $this->auth->login((string) $jsonBody['email'], (string) $jsonBody['password']);
        if (isset($result['error'])) {
            return $this->response((int) $result['status'], ['error' => $result['error']]);
        }

        return $this->response(200, $result);
    }

    /**
     * @param array<string, mixed>|null $jsonBody
     * @return array{status: int, headers: array<string, string>, body: array<string, mixed>}
     */
    private function handlePredict(string $kind, ?array $jsonBody, ?string $authHeader): array
    {
        $catalog = Validation::modelCatalog();
        if (!isset($catalog[$kind])) {
            return $this->response(404, ['error' => "Unknown model '{$kind}'"]);
        }

        if ($jsonBody === null) {
            return $this->response(400, ['error' => 'Expected a JSON object']);
        }

        $validationError = Validation::validatePrediction($kind, $jsonBody);
        if ($validationError !== null) {
            return $this->response(400, $validationError);
        }

        try {
            $mlResponse = $this->http->request(
                'POST',
                $this->config->mlServiceUrl . '/predict/' . $kind,
                $jsonBody
            );
        } catch (Throwable $e) {
            return $this->response(502, [
                'error' => 'ML inference service unavailable',
                'detail' => $e->getMessage(),
            ]);
        }

        if ($mlResponse['status'] !== 200) {
            return $this->response($mlResponse['status'], $mlResponse['body']);
        }

        $user = $this->auth->authenticate($authHeader);
        $userId = $user !== null ? $user['id'] : null;

        $recordId = $this->predictions->save($userId, $kind, $jsonBody, $mlResponse['body']);

        $payload = $mlResponse['body'];
        $payload['record_id'] = $recordId;
        if ($userId !== null) {
            $payload['user_id'] = $userId;
        }

        return $this->response(200, $payload);
    }

    /**
     * @param array<string, string> $query
     * @return array{status: int, headers: array<string, string>, body: array<string, mixed>}
     */
    private function handleListPredictions(array $query, ?string $authHeader): array
    {
        $userId = null;
        if (($query['mine'] ?? '') === 'true') {
            $user = $this->auth->authenticate($authHeader);
            if ($user === null) {
                return $this->response(401, ['error' => 'Unauthorized']);
            }
            $userId = $user['id'];
        }

        $model = isset($query['model']) && $query['model'] !== '' ? $query['model'] : null;
        $limit = isset($query['limit']) ? (int) $query['limit'] : 50;

        $items = $this->predictions->listAll($userId, $model, $limit);

        return $this->response(200, [
            'count' => count($items),
            'predictions' => $items,
        ]);
    }

    /**
     * @param array<string, mixed> $body
     * @return array{status: int, headers: array<string, string>, body: array<string, mixed>}
     */
    private function response(int $status, array $body): array
    {
        return [
            'status' => $status,
            'headers' => [
                'Content-Type' => 'application/json',
                'Access-Control-Allow-Origin' => $this->config->corsOrigin,
                'Access-Control-Allow-Methods' => 'GET, POST, DELETE, OPTIONS',
                'Access-Control-Allow-Headers' => 'Content-Type, Authorization',
            ],
            'body' => $body,
        ];
    }
}
