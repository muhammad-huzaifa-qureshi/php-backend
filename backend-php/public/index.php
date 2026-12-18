<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use App\AuthService;
use App\Config;
use App\CurlHttpClient;
use App\Database;
use App\PredictionRepository;
use App\Router;

$config = new Config();
$db = new Database($config->dbPath);
$router = new Router(
    $config,
    new CurlHttpClient(),
    new AuthService($db->pdo()),
    new PredictionRepository($db->pdo()),
);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($uri, PHP_URL_PATH);
$path = is_string($path) ? $path : '/';

/** @var array<string, string> $query */
$query = [];
foreach ($_GET as $k => $v) {
    if (is_string($v)) {
        $query[(string) $k] = $v;
    }
}

$rawBody = file_get_contents('php://input');
$jsonBody = null;
if (is_string($rawBody) && trim($rawBody) !== '') {
    $decoded = json_decode($rawBody, true);
    if (is_array($decoded)) {
        $jsonBody = $decoded;
    }
}

$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? null;
if ($authHeader === null && function_exists('apache_request_headers')) {
    $headers = apache_request_headers();
    $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? null;
}

$result = $router->handle(
    $method,
    $path,
    $query,
    $jsonBody,
    is_string($authHeader) ? $authHeader : null
);

http_response_code($result['status']);
foreach ($result['headers'] as $name => $value) {
    header("{$name}: {$value}");
}

if ($result['status'] !== 204) {
    echo json_encode($result['body'], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
}
