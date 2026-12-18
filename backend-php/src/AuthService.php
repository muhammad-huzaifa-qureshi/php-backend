<?php

declare(strict_types=1);

namespace App;

use PDO;

/**
 * User registration, login, and Bearer token session management.
 */
final class AuthService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array{user: array{id: int, name: string, email: string, created_at: string}, token: string}|array{error: string, status: int}
     */
    public function register(string $name, string $email, string $password): array
    {
        $normalizedEmail = strtolower(trim($email));
        $stmt = $this->pdo->prepare('SELECT id FROM users WHERE email = :email');
        $stmt->execute(['email' => $normalizedEmail]);
        if ($stmt->fetch() !== false) {
            return ['error' => 'Email is already registered', 'status' => 409];
        }

        $now = gmdate('c');
        $hash = password_hash($password, PASSWORD_DEFAULT);

        $insert = $this->pdo->prepare(
            'INSERT INTO users (name, email, password_hash, created_at) VALUES (:name, :email, :hash, :created_at)'
        );
        $insert->execute([
            'name' => trim($name),
            'email' => $normalizedEmail,
            'hash' => $hash,
            'created_at' => $now,
        ]);

        $userId = (int) $this->pdo->lastInsertId();
        $token = $this->createSession($userId, $now);

        return [
            'user' => [
                'id' => $userId,
                'name' => trim($name),
                'email' => $normalizedEmail,
                'created_at' => $now,
            ],
            'token' => $token,
        ];
    }

    /**
     * @return array{user: array{id: int, name: string, email: string, created_at: string}, token: string}|array{error: string, status: int}
     */
    public function login(string $email, string $password): array
    {
        $normalizedEmail = strtolower(trim($email));
        $stmt = $this->pdo->prepare('SELECT id, name, email, password_hash, created_at FROM users WHERE email = :email');
        $stmt->execute(['email' => $normalizedEmail]);
        $row = $stmt->fetch();

        if ($row === false || !password_verify($password, (string) $row['password_hash'])) {
            return ['error' => 'Invalid email or password', 'status' => 401];
        }

        $userId = (int) $row['id'];
        $token = $this->createSession($userId, gmdate('c'));

        return [
            'user' => [
                'id' => $userId,
                'name' => (string) $row['name'],
                'email' => (string) $row['email'],
                'created_at' => (string) $row['created_at'],
            ],
            'token' => $token,
        ];
    }

    public function logout(string $token): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM sessions WHERE token = :token');
        $stmt->execute(['token' => $token]);
    }

    /**
     * Extract and verify Bearer token from Authorization header.
     *
     * @return array{id: int, name: string, email: string, created_at: string, token: string}|null
     */
    public function authenticate(?string $authHeader): ?array
    {
        if ($authHeader === null || !str_starts_with($authHeader, 'Bearer ')) {
            return null;
        }

        $token = trim(substr($authHeader, 7));
        if ($token === '') {
            return null;
        }

        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.name, u.email, u.created_at
             FROM sessions s
             JOIN users u ON u.id = s.user_id
             WHERE s.token = :token'
        );
        $stmt->execute(['token' => $token]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'email' => (string) $row['email'],
            'created_at' => (string) $row['created_at'],
            'token' => $token,
        ];
    }

    private function createSession(int $userId, string $now): string
    {
        $token = bin2hex(random_bytes(24));
        $stmt = $this->pdo->prepare(
            'INSERT INTO sessions (user_id, token, created_at) VALUES (:user_id, :token, :created_at)'
        );
        $stmt->execute([
            'user_id' => $userId,
            'token' => $token,
            'created_at' => $now,
        ]);
        return $token;
    }
}
