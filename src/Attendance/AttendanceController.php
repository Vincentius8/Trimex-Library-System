<?php

declare(strict_types=1);

namespace Trimex\Attendance;

use PDOException;
use Trimex\Database;
use Trimex\Session;

final class AttendanceController
{
    public function __construct(private readonly Database $database = new Database())
    {
    }

    public function record(mixed $value): void
    {
        header('Content-Type: application/json');

        $rfid = is_string($value) ? trim($value) : '';
        if ($rfid === '' || $rfid === '0') {
            echo json_encode(['status' => 'error', 'message' => 'RFID not provided']);
            return;
        }

        try {
            $repository = new AttendanceRepository($this->database->connection());
            $result = (new AttendanceService($repository))->scan($rfid);
        } catch (PDOException $exception) {
            $result = ['status' => 'error', 'message' => 'Server error: ' . $exception->getMessage()];
        }

        echo json_encode($result);
    }

    public function records(): array
    {
        Session::start(Session::MONTH);
        Session::requireAdmin();

        try {
            return (new AttendanceRepository($this->database->connection()))->listVisits();
        } catch (PDOException $exception) {
            error_log('Error fetching attendance records: ' . $exception->getMessage());
            return [];
        }
    }
}
