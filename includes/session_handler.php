<?php
/**
 * MySQL-backed PHP Session Handler
 *
 * Ensures PHP sessions persist across stateless/ephemeral container instances
 * (such as Vercel Docker/FrankenPHP deployments).
 */

class ScoreHiveSessionHandler implements SessionHandlerInterface
{
    private mysqli $conn;
    private int $ttl;

    public function __construct(mysqli $conn, int $ttl = 7200)
    {
        $this->conn = $conn;
        $this->ttl  = $ttl;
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
            $minTime = time() - $this->ttl;
            $stmt = $this->conn->prepare(
                "SELECT data FROM user_sessions WHERE session_id = ? AND last_activity >= ?"
            );
            $stmt->bind_param('si', $id, $minTime);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($row = $res->fetch_assoc()) {
                $stmt->close();
                return (string)$row['data'];
            }
            $stmt->close();
            return '';
        } catch (Throwable $e) {
            error_log('Session read failed: ' . $e->getMessage());
            return '';
        }
    }

    public function write(string $id, string $data): bool
    {
        try {
            $now = time();
            $stmt = $this->conn->prepare(
                "INSERT INTO user_sessions (session_id, data, last_activity)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE data = VALUES(data), last_activity = VALUES(last_activity)"
            );
            $stmt->bind_param('ssi', $id, $data, $now);
            $ok = $stmt->execute();
            $stmt->close();
            return $ok;
        } catch (Throwable $e) {
            error_log('Session write failed: ' . $e->getMessage());
            return false;
        }
    }

    public function destroy(string $id): bool
    {
        try {
            $stmt = $this->conn->prepare("DELETE FROM user_sessions WHERE session_id = ?");
            $stmt->bind_param('s', $id);
            $ok = $stmt->execute();
            $stmt->close();
            return $ok;
        } catch (Throwable $e) {
            error_log('Session destroy failed: ' . $e->getMessage());
            return false;
        }
    }

    public function gc(int $max_lifetime): int|false
    {
        try {
            $cutoff = time() - $max_lifetime;
            $stmt = $this->conn->prepare("DELETE FROM user_sessions WHERE last_activity < ?");
            $stmt->bind_param('i', $cutoff);
            $stmt->execute();
            $deleted = $stmt->affected_rows;
            $stmt->close();
            return $deleted;
        } catch (Throwable $e) {
            error_log('Session gc failed: ' . $e->getMessage());
            return false;
        }
    }
}
