<?php

declare(strict_types=1);

namespace Trimex\Attendance;

use PDO;
use Throwable;

final class AttendanceRepository
{
    public function __construct(private readonly PDO $connection)
    {
    }

    public function recordScan(callable $record): array
    {
        $this->connection->exec("SET time_zone = '+08:00'");
        $this->connection->beginTransaction();

        try {
            $result = $record();
            $this->connection->commit();
            return $result;
        } catch (Throwable $exception) {
            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }
            throw $exception;
        }
    }

    public function findMemberForScan(string $rfid): ?array
    {
        $query = $this->connection->prepare(
            'SELECT user_id, firstname, lastname, library_id, profile_image
               FROM users WHERE rfid = ? FOR UPDATE'
        );
        $query->execute([$rfid]);
        return $query->fetch() ?: null;
    }

    public function findOpenVisit(int $userId, string $date): ?array
    {
        $query = $this->connection->prepare(
            'SELECT attendance_id, time_in FROM attendance
              WHERE user_id = ? AND record_date = ? AND time_out IS NULL
              ORDER BY attendance_id LIMIT 1 FOR UPDATE'
        );
        $query->execute([$userId, $date]);
        return $query->fetch() ?: null;
    }

    public function createVisit(int $userId, string $rfid, string $time, string $date): void
    {
        $query = $this->connection->prepare(
            'INSERT INTO attendance (user_id, rfid, time_in, record_date, created_at, updated_at)
             VALUES (?, ?, ?, ?, NOW(), NOW())'
        );
        $query->execute([$userId, $rfid, $time, $date]);
    }

    public function closeVisit(int $visitId, string $time): void
    {
        $query = $this->connection->prepare(
            'UPDATE attendance SET time_out = ?, updated_at = NOW() WHERE attendance_id = ?'
        );
        $query->execute([$time, $visitId]);
    }

    public function listVisits(): array
    {
        return $this->connection->query(
            'SELECT u.lastname, u.firstname, u.library_id, u.role, a.time_in, a.time_out
               FROM attendance a JOIN users u ON a.user_id = u.user_id
              ORDER BY a.time_in DESC'
        )->fetchAll();
    }
}
