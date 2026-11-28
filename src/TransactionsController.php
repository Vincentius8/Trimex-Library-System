<?php

namespace Trimex;

use PDOException;

final class TransactionsController
{
    public function __construct(private readonly Database $database = new Database())
    {
    }

    public function transactions(): array
    {
        $error = null;
        Session::start();
        Session::requireAdmin();
        $pdo = $this->database->connection();

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['record_id'], $_POST['record_type'], $_POST['due_date'])) {
            $record_id = filter_input(INPUT_POST, 'record_id', FILTER_VALIDATE_INT);
            $record_type = $_POST['record_type'];
            $new_due_date = $_POST['due_date'];

            if (!$record_id || !$new_due_date || !in_array($record_type, ['Transaction', 'Reservation'])) {
                $this->displayError("Invalid input.");
            }

            try {
                if ($record_type === 'Transaction') {
                    $stmt = $pdo->prepare("UPDATE book_transactions SET due_date = ? WHERE transaction_id = ?");
                } else {
                    $stmt = $pdo->prepare("UPDATE reservations SET due_date = ? WHERE reservation_id = ?");
                }

                $stmt->execute([$new_due_date, $record_id]);
                header("Location: transaction.php?message=Due date updated successfully.");
                exit;
            } catch (PDOException $e) {
                $error = "Error updating due date. Please try again.";
            }
        }

        if (isset($_GET['action'], $_GET['id'], $_GET['type']) && $_GET['action'] === 'edit') {
            $record_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
            $record_type = $_GET['type'];

            if (!$record_id || !in_array($record_type, ['Transaction', 'Reservation'])) {
                $this->displayError("Invalid record.");
            }

            try {
                if ($record_type === 'Transaction') {
                    $sql = "SELECT
                                t.transaction_id AS record_id,
                                'Transaction' AS record_type,
                                t.due_date,
                                CASE WHEN t.return_date IS NULL THEN 'borrowed' ELSE 'returned' END AS status,
                                CONCAT(u.firstname, ' ', u.lastname) AS student_name,
                                b.title
                            FROM book_transactions t
                            JOIN users u ON t.user_id = u.user_id
                            JOIN books b ON t.book_id = b.book_id
                            WHERE t.transaction_id = ?";
                } else {
                    $sql = "SELECT
                                r.reservation_id AS record_id,
                                'Reservation' AS record_type,
                                r.due_date,
                                r.status,
                                CONCAT(u.firstname, ' ', u.lastname) AS student_name,
                                b.title
                            FROM reservations r
                            JOIN users u ON r.user_id = u.user_id
                            JOIN books b ON r.book_id = b.book_id
                            WHERE r.reservation_id = ?";
                }

                $stmt = $pdo->prepare($sql);
                $stmt->execute([$record_id]);
                $fetched_record = $stmt->fetch();

                if (!$fetched_record) {
                    $this->displayError("Record not found.");
                }

                $currentStatus = strtolower($fetched_record['status']);
                if (in_array($currentStatus, ['returned', 'cancelled'])) {
                    echo "Due date cannot be edited. This record is already " . htmlspecialchars($fetched_record['status']) . ".";
                    echo '<p><a href="transaction.php">Back to Records</a></p>';
                    exit;
                }

                return compact('fetched_record', 'error');
            } catch (PDOException $e) {
                $this->displayError("Database error: " . $e->getMessage());
            }
        }

        $searchTerm = isset($_GET['search']) ? trim($_GET['search']) : '';
        $filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';

        try {
            $baseQuery = "SELECT id, record_type, status, start_date, due_date, return_date, fine_amount,
                                 library_id, student_name, title
                          FROM (
                            SELECT t.transaction_id AS id,
                                   'Transaction' AS record_type,
                                   CASE WHEN t.return_date IS NULL THEN 'Borrowed' ELSE 'Returned' END AS status,
                                   t.borrow_date AS start_date,
                                   t.due_date,
                                   t.return_date,
                                   t.fine_amount,
                                   u.library_id,
                                   CONCAT(u.firstname, ' ', u.lastname) AS student_name,
                                   b.title
                            FROM book_transactions t
                            JOIN users u ON t.user_id = u.user_id
                            JOIN books b ON t.book_id = b.book_id
                            UNION ALL
                            SELECT r.reservation_id AS id,
                                   'Reservation' AS record_type,
                                   r.status,
                                   r.reservation_date AS start_date,
                                   r.due_date,
                                   r.return_date,
                                   r.fine_amount,
                                   u.library_id,
                                   CONCAT(u.firstname, ' ', u.lastname) AS student_name,
                                   b.title
                            FROM reservations r
                            JOIN users u ON r.user_id = u.user_id
                            JOIN books b ON r.book_id = b.book_id
                          ) AS combined";

            $whereClauses = [];
            $params = [];

            if ($searchTerm !== '') {
                $whereClauses[] = "(library_id LIKE ? OR student_name LIKE ? OR title LIKE ?)";
                $like = "%" . $searchTerm . "%";
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
            }

            if ($filter === 'transaction') {
                $whereClauses[] = "record_type = ?";
                $params[] = "Transaction";
            } elseif ($filter === 'reservation') {
                $whereClauses[] = "record_type = ?";
                $params[] = "Reservation";
            }

            if (!empty($whereClauses)) {
                $baseQuery .= " WHERE " . implode(" AND ", $whereClauses);
            }

            $baseQuery .= " ORDER BY start_date DESC";
            $stmt = $pdo->prepare($baseQuery);
            $stmt->execute($params);
            $result = $stmt->fetchAll();

        } catch (PDOException $e) {
            $this->displayError("Error fetching records: " . $e->getMessage());
        }

        return compact('result', 'searchTerm', 'filter');
    }

    private function displayError($message)
    {
        echo "<p style='color:red;'>$message</p>";
        exit;

    }
}
