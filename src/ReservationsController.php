<?php

namespace Trimex;

use PDO;
use PDOException;

final class ReservationsController
{
    public function __construct(private readonly Database $database = new Database())
    {
    }

    public function reserve(): void
    {
        /**
         * Submit a new reservation using PDO.
         * Enforce 3 active reservation cap, insert the new reservation,
         * update the book status, and set flash messages accordingly.
         */

        Session::start();
        Session::requireMember('../student_login.php');

        $pdo = $this->database->connection();

        $user_id = $_SESSION['user_id'];

        try {

            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM reservations
                WHERE user_id = :user_id
                  AND return_date IS NULL
                  AND status IN ('pending','approved','return_requested')
            ");
            $stmt->execute(['user_id' => $user_id]);
            $active = (int)$stmt->fetchColumn();

            if ($active >= 3) {
                $_SESSION['flash'] = [
                    'type' => 'error',
                    'text' => 'You can only reserve up to 3 books.'
                ];
                header("Location: ../student_dashboard.php");
                exit;
            }

            if (isset($_POST['book_id']) && is_numeric($_POST['book_id'])) {
                $book_id = (int)$_POST['book_id'];

                $pdo->beginTransaction();

                // Insert reservation
                $stmt = $pdo->prepare("
                    INSERT INTO reservations (user_id, book_id, reservation_date, due_date, status)
                    VALUES (:user_id, :book_id, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 3 DAY), 'pending')
                ");
                $stmt->execute([
                    'user_id' => $user_id,
                    'book_id' => $book_id
                ]);

                // Mark book as reserved
                $stmt = $pdo->prepare("UPDATE books SET status = 'reserved' WHERE book_id = :book_id");
                $stmt->execute(['book_id' => $book_id]);

                $pdo->commit();

                $_SESSION['flash'] = [
                    'type' => 'success',
                    'text' => 'Reservation submitted successfully.'
                ];
            }

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $_SESSION['flash'] = [
                'type' => 'error',
                'text' => 'Error submitting reservation.'
            ];

        }

        header("Location: ../student_dashboard.php");
        exit;
    }

    public function cancelReservation(): void
    {
        /**
         * Cancel a *pending* reservation. Approved borrows can’t be cancelled here.
         */

        Session::start();
        Session::requireMember('../student_login.php');

        $pdo = $this->database->connection();

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['book_id'])) {
            $book_id = (int) $_POST['book_id'];
            $user_id = (int) $_SESSION['user_id'];

            try {
                // 1. Check if reservation exists and is eligible for cancellation
                $stmt = $pdo->prepare("
                    SELECT status
                      FROM reservations
                     WHERE user_id = :user_id
                       AND book_id = :book_id
                       AND status IN ('pending', 'approved')
                       AND return_date IS NULL
                     LIMIT 1
                ");
                $stmt->execute(['user_id' => $user_id, 'book_id' => $book_id]);
                $reservation = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($reservation) {
                    if ($reservation['status'] === 'approved') {
                        $_SESSION['flash'] = [
                            'type' => 'error',
                            'text' => 'This reservation has been approved and cannot be cancelled.'
                        ];
                        header("Location: ../student_dashboard.php");
                        exit;
                    }

                    // 2. Cancel the reservation (pending only)
                    $cancel = $pdo->prepare("
                        UPDATE reservations
                           SET status = 'cancelled'
                         WHERE user_id = :user_id
                           AND book_id = :book_id
                           AND status = 'pending'
                           AND return_date IS NULL
                    ");
                    $cancel->execute(['user_id' => $user_id, 'book_id' => $book_id]);

                    // 3. Free the book if reservation was cancelled
                    if ($cancel->rowCount() > 0) {
                        $bookUpdate = $pdo->prepare("UPDATE books SET status = 'available' WHERE book_id = :book_id");
                        $bookUpdate->execute(['book_id' => $book_id]);

                        $_SESSION['flash'] = [
                            'type' => 'success',
                            'text' => 'Your reservation has been cancelled.'
                        ];
                    } else {
                        $_SESSION['flash'] = [
                            'type' => 'error',
                            'text' => 'Error cancelling your reservation.'
                        ];
                    }
                }

            } catch (PDOException $e) {
                // Log this in production
                $_SESSION['flash'] = [
                    'type' => 'error',
                    'text' => 'A database error occurred. Please try again later.'
                ];
            }
        }

        header("Location: ../student_dashboard.php");
        exit;
    }

    public function requestReturn(): void
    {
        Session::start();

        // Ensure the student is logged in
        Session::requireMember();

        $pdo = $this->database->connection();

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['book_id']) && is_numeric($_POST['book_id'])) {
            $book_id = (int)$_POST['book_id'];
            $user_id = $_SESSION['user_id'];

            try {
                $stmt = $pdo->prepare("
                    UPDATE reservations
                       SET status = 'return_requested'
                     WHERE user_id = :user_id
                       AND book_id = :book_id
                       AND status = 'approved'
                       AND return_date IS NULL
                ");

                $stmt->execute([
                    'user_id' => $user_id,
                    'book_id' => $book_id
                ]);

                if ($stmt->rowCount() > 0) {
                    $message = "Your return request has been submitted. Please wait for admin approval.";
                } else {
                    $message = "Error submitting return request or no active borrow found.";
                }

            } catch (PDOException $e) {
                // Log the error in real-world app
                $message = "Something went wrong. Please try again later.";
            }

            header("Location: ../student_dashboard.php?return_message=" . urlencode($message));
            exit;

        } else {
            header("Location: ../student_dashboard.php");
            exit;
        }
    }

    public function manageRequests(): array
    {
        $message = null;

        Session::start(Session::MONTH);

        Session::requireAdmin();

        $pdo = $this->database->connection();

        try {

            $stmt = $pdo->prepare("SELECT CONCAT(firstname, ' ', lastname) AS username FROM admin WHERE admin_id = ?");
            $stmt->execute([$_SESSION['admin_id']]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $username = $row['username'] ?? '';

            $message = '';

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {

                // APPROVE RESERVATION
                if (!empty($_POST['approve_reservation_id'])) {
                    $res_id = (int) $_POST['approve_reservation_id'];

                    $stmt = $pdo->prepare("
                        UPDATE reservations
                        SET status = 'approved',
                            due_date = DATE_ADD(CURDATE(), INTERVAL 3 DAY)
                        WHERE reservation_id = ?
                          AND status = 'pending'
                    ");
                    $stmt->execute([$res_id]);

                    if ($stmt->rowCount() > 0) {
                        $stmt = $pdo->prepare("SELECT book_id, user_id FROM reservations WHERE reservation_id = ?");
                        $stmt->execute([$res_id]);
                        $res = $stmt->fetch(PDO::FETCH_ASSOC);

                        if ($res) {
                            $book_id = (int) $res['book_id'];
                            $thisUserId = (int) $res['user_id'];

                            $pdo->prepare("UPDATE books SET status = 'borrowed' WHERE book_id = ?")
                                ->execute([$book_id]);

                            $pdo->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)")
                                ->execute([$thisUserId, "Your reservation request has been approved. Please return on time."]);

                            $message = "Reservation approved, due date set, and book marked as borrowed.";
                        } else {
                            $message = "Reservation approved, but error retrieving book info.";
                        }
                    } else {
                        $message = "Error updating reservation.";
                    }
                }

                // APPROVE RETURN
                if (!empty($_POST['approve_return_id'])) {
                    $res_id = (int) $_POST['approve_return_id'];

                    $stmt = $pdo->prepare("SELECT due_date, user_id FROM reservations WHERE reservation_id = ? AND status = 'return_requested'");
                    $stmt->execute([$res_id]);
                    $row = $stmt->fetch(PDO::FETCH_ASSOC);

                    if ($row) {
                        $dueDate = $row['due_date'];
                        $thisUserId = (int) $row['user_id'];

                        $stmt = $pdo->prepare("
                            UPDATE reservations
                            SET status = 'returned',
                                return_date = CURDATE(),
                                fine_amount = CASE
                                    WHEN DATEDIFF(CURDATE(), due_date) > 0
                                    THEN DATEDIFF(CURDATE(), due_date) * 5
                                    ELSE 0
                                END
                            WHERE reservation_id = ?
                              AND status = 'return_requested'
                        ");
                        $stmt->execute([$res_id]);

                        if ($stmt->rowCount() > 0) {
                            $stmt = $pdo->prepare("SELECT book_id FROM reservations WHERE reservation_id = ?");
                            $stmt->execute([$res_id]);
                            $res = $stmt->fetch(PDO::FETCH_ASSOC);

                            if ($res) {
                                $book_id = (int) $res['book_id'];

                                $pdo->prepare("UPDATE books SET status = 'available' WHERE book_id = ?")
                                    ->execute([$book_id]);

                                $pdo->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)")
                                    ->execute([$thisUserId, "Your return request has been approved. Check if you have any fines."]);

                                $message = "Return request approved, book available, and fine calculated.";
                            } else {
                                $message = "Return approved, but error retrieving book info.";
                            }
                        } else {
                            $message = "Error updating return status.";
                        }
                    } else {
                        $message = "Reservation record not found or not in 'return_requested' status.";
                    }
                }

                // CANCEL RESERVATION
                if (!empty($_POST['cancel_reservation_id'])) {
                    $res_id = (int) $_POST['cancel_reservation_id'];

                    $stmt = $pdo->prepare("UPDATE reservations SET status = 'cancelled' WHERE reservation_id = ?");
                    $stmt->execute([$res_id]);

                    if ($stmt->rowCount() > 0) {
                        $stmt = $pdo->prepare("SELECT book_id, user_id FROM reservations WHERE reservation_id = ?");
                        $stmt->execute([$res_id]);
                        $res = $stmt->fetch(PDO::FETCH_ASSOC);

                        if ($res) {
                            $book_id = (int) $res['book_id'];
                            $thisUserId = (int) $res['user_id'];

                            $pdo->prepare("UPDATE books SET status = 'available' WHERE book_id = ?")
                                ->execute([$book_id]);

                            $pdo->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)")
                                ->execute([$thisUserId, "Your reservation request has been cancelled by the admin."]);

                            $message = "Reservation cancelled and book marked as available.";
                        } else {
                            $message = "Reservation cancelled, but error retrieving book info.";
                        }
                    } else {
                        $message = "Error updating reservation.";
                    }
                }
            }

            $resRequests = $pdo->query("
                SELECT r.reservation_id, u.library_id, u.firstname, u.lastname, b.title, r.reservation_date, r.status
                FROM reservations r
                JOIN users u ON r.user_id = u.user_id
                JOIN books b ON r.book_id = b.book_id
                WHERE r.status = 'pending'
            ")->fetchAll(PDO::FETCH_ASSOC);

            $returnRequests = $pdo->query("
                SELECT r.reservation_id, u.library_id, u.firstname, u.lastname, b.title, r.reservation_date, r.status
                FROM reservations r
                JOIN users u ON r.user_id = u.user_id
                JOIN books b ON r.book_id = b.book_id
                WHERE r.status = 'return_requested'
            ")->fetchAll(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {
            die("Database error: " . $e->getMessage());
        }

        return compact('message', 'resRequests', 'returnRequests');
    }
}
