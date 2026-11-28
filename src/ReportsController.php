<?php

namespace Trimex;

use PDO;
use PDOException;

final class ReportsController
{
    private const ROLES = ['student', 'teacher', 'faculty'];
    private const MONTHS = [
        1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
        5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
        9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
    ];

    public function __construct(private readonly Database $database = new Database())
    {
    }

    public function attendance(): array
    {
        Session::start(Session::MONTH);
        Session::requireAdmin();
        $pdo = $this->database->connection();

        try {
            $admin = $this->adminName($pdo);
        } catch (PDOException $exception) {
            error_log('Error fetching admin: ' . $exception->getMessage());
            $admin = ['admin_firstname' => '', 'admin_lastname' => ''];
        }

        $selectedYear = isset($_GET['year']) ? (int) $_GET['year'] : date('Y');
        $monthLabels = self::MONTHS;
        try {
            $attendanceData = $this->monthlyCounts($pdo, 'attendance', 'time_in', $selectedYear);
        } catch (PDOException $exception) {
            error_log('Error fetching attendance stats: ' . $exception->getMessage());
            $attendanceData = $this->emptyCounts();
        }

        $monthlyTotals = $this->monthlyTotals($attendanceData);
        $roleTotals = array_map('array_sum', $attendanceData);

        return $admin + compact('selectedYear', 'monthLabels', 'attendanceData', 'monthlyTotals', 'roleTotals');
    }

    public function circulation(): array
    {
        Session::start(Session::MONTH);
        Session::requireAdmin();
        $pdo = $this->database->connection();

        try {
            $admin = $this->adminName($pdo);
            $selectedYear = (int) ($_GET['year'] ?? date('Y'));
            $monthLabels = self::MONTHS;
            $borrows = $this->monthlyCounts($pdo, 'book_transactions', 'borrow_date', $selectedYear);
            $reservations = $this->monthlyCounts($pdo, 'reservations', 'reservation_date', $selectedYear);

            $combinedData = $this->emptyCounts();
            foreach ($combinedData as $role => $months) {
                foreach ($months as $month => $unused) {
                    $combinedData[$role][$month] = $borrows[$role][$month] + $reservations[$role][$month];
                }
            }

            $monthlyTotals = $this->monthlyTotals($combinedData);
            $walkInTotal = array_sum(array_map('array_sum', $borrows));
            $reserveTotal = array_sum(array_map('array_sum', $reservations));
        } catch (PDOException $exception) {
            die('Database error: ' . $exception->getMessage());
        }

        return $admin + compact('selectedYear', 'monthLabels', 'combinedData', 'monthlyTotals', 'walkInTotal', 'reserveTotal');
    }

    private function adminName(PDO $pdo): array
    {
        $query = $pdo->prepare('SELECT firstname, lastname FROM admin WHERE admin_id = ?');
        $query->execute([$_SESSION['admin_id']]);
        $admin = $query->fetch();

        return [
            'admin_firstname' => $admin['firstname'] ?? '',
            'admin_lastname' => $admin['lastname'] ?? '',
        ];
    }

    private function emptyCounts(): array
    {
        return array_fill_keys(self::ROLES, array_fill_keys(array_keys(self::MONTHS), 0));
    }

    private function monthlyCounts(PDO $pdo, string $table, string $dateColumn, int $year): array
    {
        // Table and column names come from fixed internal report definitions.
        $query = $pdo->prepare(
            "SELECT u.role, MONTH(r.$dateColumn) AS month, COUNT(*) AS total
               FROM $table r JOIN users u ON r.user_id = u.user_id
              WHERE YEAR(r.$dateColumn) = ?
              GROUP BY u.role, MONTH(r.$dateColumn)"
        );
        $query->execute([$year]);
        $counts = $this->emptyCounts();

        while ($row = $query->fetch()) {
            $role = strtolower($row['role']);
            $month = (int) $row['month'];
            if (isset($counts[$role][$month])) {
                $counts[$role][$month] = (int) $row['total'];
            }
        }

        return $counts;
    }

    private function monthlyTotals(array $counts): array
    {
        $totals = [];
        foreach (array_keys(self::MONTHS) as $month) {
            $totals[$month] = array_sum(array_column($counts, $month));
        }

        return $totals;
    }
}
