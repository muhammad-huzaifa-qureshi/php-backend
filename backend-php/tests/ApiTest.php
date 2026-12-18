<?php

declare(strict_types=1);

namespace Tests;

use App\AuthService;
use App\Config;
use App\Database;
use App\HttpClientInterface;
use App\PredictionRepository;
use App\Router;
use PHPUnit\Framework\TestCase;

final class ApiTest extends TestCase
{
    private Router $router;

    protected function setUp(): void
    {
        $config = new Config('http://ml-mock:5001', ':memory:', '*', 'testing');
        $db = new Database(':memory:');

        $mockHttp = new class implements HttpClientInterface {
            public function request(string $method, string $url, ?array $payload = null): array
            {
                if (str_ends_with($url, '/health')) {
                    return [
                        'status' => 200,
                        'body' => ['status' => 'ok', 'models' => ['batting', 'bowling', 'win']],
                    ];
                }

                if (str_ends_with($url, '/predict/batting')) {
                    return [
                        'status' => 200,
                        'body' => [
                            'model' => 'batting',
                            'target' => 'Runs',
                            'prediction' => 30.2,
                            'unit' => 'runs',
                            'base' => 14.1,
                            'contributions' => [
                                ['label' => 'Balls', 'input' => 20, 'value' => 9.5],
                            ],
                        ],
                    ];
                }

                if (str_ends_with($url, '/predict/bowling')) {
                    return [
                        'status' => 200,
                        'body' => [
                            'model' => 'bowling',
                            'target' => 'Conceded',
                            'prediction' => 31.8,
                            'unit' => 'runs',
                            'base' => 20.0,
                            'contributions' => [
                                ['label' => 'Economy', 'input' => 8, 'value' => 6.4],
                            ],
                        ],
                    ];
                }

                if (str_ends_with($url, '/predict/win')) {
                    return [
                        'status' => 200,
                        'body' => [
                            'model' => 'win',
                            'target' => 'Win probability',
                            'prediction' => 68.3,
                            'unit' => '%',
                            'base' => 45.2,
                            'contributions' => [
                                ['label' => 'Required Run Rate', 'input' => 9.44, 'value' => 17.1],
                                ['label' => 'Wickets In Hand', 'input' => 8, 'value' => 6.0],
                            ],
                        ],
                    ];
                }

                return ['status' => 404, 'body' => ['error' => 'Not found']];
            }
        };

        $this->router = new Router(
            $config,
            $mockHttp,
            new AuthService($db->pdo()),
            new PredictionRepository($db->pdo()),
        );
    }

    public function testHealthEndpoint(): void
    {
        $res = $this->router->handle('GET', '/health');
        self::assertSame(200, $res['status']);
        self::assertSame('ok', $res['body']['status']);
        self::assertSame('ok', $res['body']['ml_service']);
        self::assertSame(['batting', 'bowling', 'win'], $res['body']['models']);
    }

    public function testModelCatalogEndpoint(): void
    {
        $res = $this->router->handle('GET', '/api/models');
        self::assertSame(200, $res['status']);
        self::assertCount(3, $res['body']['models']);
    }

    public function testRegisterLoginMeAndLogoutFlow(): void
    {
        $reg = $this->router->handle('POST', '/api/auth/register', [], [
            'name' => 'Huzaifa',
            'email' => 'huzaifa@example.com',
            'password' => 'secret123',
        ]);
        self::assertSame(201, $reg['status']);
        self::assertArrayHasKey('token', $reg['body']);

        $login = $this->router->handle('POST', '/api/auth/login', [], [
            'email' => 'huzaifa@example.com',
            'password' => 'secret123',
        ]);
        self::assertSame(200, $login['status']);
        $token = (string) $login['body']['token'];

        $me = $this->router->handle('GET', '/api/auth/me', [], null, 'Bearer ' . $token);
        self::assertSame(200, $me['status']);
        self::assertSame('huzaifa@example.com', $me['body']['user']['email']);

        $logout = $this->router->handle('POST', '/api/auth/logout', [], null, 'Bearer ' . $token);
        self::assertSame(200, $logout['status']);

        $meAfter = $this->router->handle('GET', '/api/auth/me', [], null, 'Bearer ' . $token);
        self::assertSame(401, $meAfter['status']);
    }

    public function testPredictEndpointsAndRecordPersistence(): void
    {
        $reg = $this->router->handle('POST', '/api/auth/register', [], [
            'name' => 'Tester',
            'email' => 'tester@example.com',
            'password' => 'secret123',
        ]);
        $token = (string) $reg['body']['token'];

        $win = $this->router->handle(
            'POST',
            '/predict/win',
            [],
            ['target' => 180, 'score' => 95, 'wickets' => 2, 'balls_bowled' => 66],
            'Bearer ' . $token
        );
        self::assertSame(200, $win['status']);
        self::assertSame('%', $win['body']['unit']);
        self::assertArrayHasKey('record_id', $win['body']);

        $list = $this->router->handle('GET', '/api/predictions', ['mine' => 'true'], null, 'Bearer ' . $token);
        self::assertSame(200, $list['status']);
        self::assertSame(1, $list['body']['count']);

        $recordId = (int) $win['body']['record_id'];
        $detail = $this->router->handle('GET', '/api/predictions/' . $recordId);
        self::assertSame(200, $detail['status']);
        self::assertSame('win', $detail['body']['model']);

        $del = $this->router->handle('DELETE', '/api/predictions/' . $recordId, [], null, 'Bearer ' . $token);
        self::assertSame(200, $del['status']);
    }

    public function testValidationErrors(): void
    {
        $missing = $this->router->handle('POST', '/predict/batting', [], ['balls' => 20]);
        self::assertSame(400, $missing['status']);

        $outOfRange = $this->router->handle('POST', '/predict/batting', [], [
            'balls' => 0,
            'fours' => 1,
            'sixes' => 0,
            'strike_rate' => 100,
        ]);
        self::assertSame(400, $outOfRange['status']);

        $scoreAtTarget = $this->router->handle('POST', '/predict/win', [], [
            'target' => 180,
            'score' => 180,
            'wickets' => 2,
            'balls_bowled' => 66,
        ]);
        self::assertSame(400, $scoreAtTarget['status']);

        $unknown = $this->router->handle('POST', '/predict/fielding', [], ['balls' => 10]);
        self::assertSame(404, $unknown['status']);
    }
}
