<?php

declare(strict_types=1);

namespace Trimex\Attendance;

use DateTimeImmutable;
use DateTimeZone;

final class AttendanceService
{
    public function __construct(private readonly AttendanceRepository $attendance)
    {
    }

    public function scan(string $rfid): array
    {
        return $this->attendance->recordScan(function () use ($rfid): array {
            $user = $this->attendance->findMemberForScan($rfid);
            if ($user === null) {
                return ['status' => 'error', 'message' => 'Account or ID does not exist'];
            }

            $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
            $date = $now->format('Y-m-d');
            $time = $now->format('Y-m-d H:i:s');
            $userId = (int) $user['user_id'];
            $visit = $this->attendance->findOpenVisit($userId, $date);

            if ($visit === null) {
                $this->attendance->createVisit($userId, $rfid, $time, $date);
                $action = 'Time In recorded';
                $timeIn = $time;
                $timeOut = null;
            } else {
                $this->attendance->closeVisit((int) $visit['attendance_id'], $time);
                $action = 'Time Out recorded';
                $timeIn = $visit['time_in'];
                $timeOut = $time;
            }

            return [
                'status' => 'success',
                'action' => $action,
                'user' => $user,
                'time_in' => $timeIn,
                'time_out' => $timeOut,
                'timestamp' => $now->format('F j, Y g:i a'),
            ];
        });
    }
}
