<?php
require_once __DIR__ . '/db.php';

/**
 * Shared PHP session handler backed by the PostgreSQL database.
 * Enables all load-balanced backend servers to share $_SESSION data
 * (CSRF token, upvote history, owner mode).
 */
final class QnaDbSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    private PDO $pdo;
    private int $maxLifetime;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->maxLifetime = max(60, (int)ini_get('session.gc_maxlifetime'));
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT data FROM php_sessions WHERE id = :id AND last_activity >= :min_activity'
            );
            $stmt->execute([
                'id' => $id,
                'min_activity' => time() - $this->maxLifetime,
            ]);
            $data = $stmt->fetchColumn();
            if ($data === false || $data === null) {
                return '';
            }
            $decoded = base64_decode((string)$data, true);
            return $decoded === false ? '' : $decoded;
        } catch (Throwable $e) {
            error_log('Shared session read failed: ' . $e->getMessage());
            return '';
        }
    }

    public function write(string $id, string $data): bool
    {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO php_sessions (id, data, last_activity)
                 VALUES (:id, :data, :last_activity)
                 ON CONFLICT (id) DO UPDATE
                 SET data = EXCLUDED.data, last_activity = EXCLUDED.last_activity'
            );
            $stmt->execute([
                'id' => $id,
                'data' => base64_encode($data),
                'last_activity' => time(),
            ]);
            return true;
        } catch (Throwable $e) {
            error_log('Shared session write failed: ' . $e->getMessage());
            return false;
        }
    }

    public function destroy(string $id): bool
    {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM php_sessions WHERE id = :id');
            $stmt->execute(['id' => $id]);
            return true;
        } catch (Throwable $e) {
            error_log('Shared session destroy failed: ' . $e->getMessage());
            return false;
        }
    }

    public function gc(int $max_lifetime): int|false
    {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM php_sessions WHERE last_activity < :min_activity');
            $stmt->execute(['min_activity' => time() - $max_lifetime]);
            return $stmt->rowCount();
        } catch (Throwable $e) {
            error_log('Shared session gc failed: ' . $e->getMessage());
            return false;
        }
    }

    public function validateId(string $id): bool
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT 1 FROM php_sessions WHERE id = :id AND last_activity >= :min_activity'
            );
            $stmt->execute([
                'id' => $id,
                'min_activity' => time() - $this->maxLifetime,
            ]);
            return $stmt->fetchColumn() !== false;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        try {
            $stmt = $this->pdo->prepare(
                'UPDATE php_sessions SET last_activity = :last_activity WHERE id = :id'
            );
            $stmt->execute([
                'id' => $id,
                'last_activity' => time(),
            ]);
            return $stmt->rowCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }
}
