<?php

namespace Trimex;

use DateTime;
use PDO;
use PDOException;

final class DashboardController
{
    public function __construct(private readonly Database $database = new Database())
    {
    }

    public function admin(): array
    {
        Session::start(Session::MONTH);

        // Debug

        // Ensure admin is logged in
        Session::requireAdmin();

        $admin_id = $_SESSION['admin_id'];

        $pdo = $this->database->connection();

        try {
            $stmt = $pdo->prepare("SELECT firstname, profile_image FROM admin WHERE admin_id = :admin_id");
            $stmt->execute(['admin_id' => $admin_id]);
            $admin = $stmt->fetch();

            $admin_firstname = $admin['firstname'] ?? '';
            $admin_profile   = $admin['profile_image'] ?? '';

            error_log("DEBUG: Admin firstname: $admin_firstname, profile image: $admin_profile");
        } catch (PDOException $e) {
            error_log("ERROR: " . $e->getMessage());
        }

        $adminName = $admin_firstname ?: 'Admin';

        $totalBooks   = $this->countQuery($pdo, "SELECT COUNT(*) FROM books");
        $totalUsers   = $this->countQuery($pdo, "SELECT COUNT(*) FROM users");
        $recentTrans  = $this->countQuery($pdo, "SELECT COUNT(*) FROM book_transactions WHERE DATE(borrow_date) = CURDATE()");
        $pendingRes   = $this->countQuery($pdo, "SELECT COUNT(*) FROM reservations WHERE status = 'pending'");
        $pendingReturn= $this->countQuery($pdo, "SELECT COUNT(*) FROM reservations WHERE status = 'return_requested'");
        $pendingPass  = $this->countQuery($pdo, "SELECT COUNT(*) FROM password_requests WHERE status = 'pending'");
        $totalNotifications = $pendingRes + $pendingReturn + $pendingPass;

        $reservationDetails = [];
        try {
            $stmt = $pdo->query("SELECT r.reservation_id, u.firstname, u.lastname, u.library_id, r.reservation_date
                                 FROM reservations r
                                 JOIN users u ON r.user_id = u.user_id
                                 WHERE r.status = 'pending'");
            $reservationDetails = $stmt->fetchAll();
        } catch (PDOException $e) {
            error_log("ERROR fetching reservations: " . $e->getMessage());
        }

        $returnDetails = [];
        try {
            $stmt = $pdo->query("SELECT r.reservation_id, u.firstname, u.lastname, u.library_id, r.reservation_date
                                 FROM reservations r
                                 JOIN users u ON r.user_id = u.user_id
                                 WHERE r.status = 'return_requested'");
            $returnDetails = $stmt->fetchAll();
        } catch (PDOException $e) {
            error_log("ERROR fetching returns: " . $e->getMessage());
        }

        $passwordDetails = [];
        try {
            $stmt = $pdo->query("SELECT pr.request_id, u.firstname, u.lastname, u.library_id, pr.request_date
                                 FROM password_requests pr
                                 JOIN users u ON pr.user_id = u.user_id
                                 WHERE pr.status = 'pending'");
            $passwordDetails = $stmt->fetchAll();
        } catch (PDOException $e) {
            error_log("ERROR fetching password requests: " . $e->getMessage());
        }

        $book_search = "";
        $resultBooksSearch = [];

        if (isset($_GET['book_search'])) {
            $book_search = trim($_GET['book_search']);
        }

        try {
            if (!empty($book_search)) {
                $search_param = '%' . $book_search . '%';
                $sql = "SELECT * FROM books
                        WHERE accession_no LIKE :search
                           OR call_no LIKE :search
                           OR author LIKE :search
                           OR title LIKE :search
                           OR publisher LIKE :search
                           OR copies LIKE :search
                           OR copyright LIKE :search
                           OR course LIKE :search";

                $stmt = $pdo->prepare($sql);
                $stmt->execute(['search' => $search_param]);
                $resultBooksSearch = $stmt->fetchAll();
            } else {
                $stmt = $pdo->query("SELECT * FROM books");
                $resultBooksSearch = $stmt->fetchAll();
            }
        } catch (PDOException $e) {
            error_log("ERROR in book search: " . $e->getMessage());
        }

        return compact('adminName', 'totalBooks', 'totalUsers', 'recentTrans', 'totalNotifications', 'reservationDetails', 'returnDetails', 'passwordDetails', 'book_search', 'resultBooksSearch');
    }

    public function student(): array
    {
        Session::start(Session::MONTH);
        Session::requireMember();
        $pdo = $this->database->connection();

        try {

            $user_id   = $_SESSION['user_id'];
            $role      = $_SESSION['role']      ?? 'Student';
            $fullName  = $_SESSION['user_name'] ?? '';
            $firstName = $fullName ? explode(' ', $fullName)[0] : '';

            // 1. Profile picture
            $profilePic = 'img/default_profile.png';
            $stmt = $pdo->prepare("SELECT profile_image FROM users WHERE user_id = ?");
            $stmt->execute([$user_id]);
            if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                if (!empty($row['profile_image'])) {
                    $profilePic = $row['profile_image'];
                }
            }

            // 2. Notifications
            $notifications = [];
            $stmt = $pdo->prepare("SELECT message, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC");
            $stmt->execute([$user_id]);
            $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // 3. Active reservations
            $reservedStatus = [];
            $stmt = $pdo->prepare("SELECT book_id, status FROM reservations WHERE user_id = ? AND status IN ('pending','approved','return_requested') AND return_date IS NULL");
            $stmt->execute([$user_id]);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $reservedStatus[$row['book_id']] = $row['status'];
            }

            // 3.5. Active loans
            $activeLoans = [];
            $stmt = $pdo->query("SELECT book_id, user_id FROM book_transactions WHERE return_date IS NULL");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $activeLoans[$row['book_id']] = $row['user_id'];
            }

            // 4. Due & Overdue Reminders
            $finePerDay = 5;
            $today = new DateTime();
            $stmt = $pdo->prepare("
                SELECT b.title, b.author, bt.due_date
                  FROM book_transactions bt
                  JOIN books b ON bt.book_id = b.book_id
                 WHERE bt.user_id = ? AND bt.return_date IS NULL
            ");
            $stmt->execute([$user_id]);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $due = new DateTime($row['due_date']);
                $diff = (int)$today->diff($due)->format('%r%a');
                if ($diff <= 3 && $diff >= 0) {
                    $notifications[] = [
                        'message'    => "Reminder: return '{$row['title']}' ({$row['author']}) in {$diff} day(s).",
                        'created_at' => $today->format('Y-m-d H:i:s')
                    ];
                } elseif ($diff < 0) {
                    $d = abs($diff);
                    $fine = $d * $finePerDay;
                    $notifications[] = [
                        'message'    => "Overdue: '{$row['title']}' ({$row['author']}) – {$d} day(s) late. Fine ₱{$fine}.",
                        'created_at' => $today->format('Y-m-d H:i:s')
                    ];
                }
            }

            // 5. Book list
            $searchTerm = trim($_GET['search'] ?? '');
            if ($searchTerm !== '') {
                $like = "%{$searchTerm}%";
                $stmt = $pdo->prepare("
                    SELECT * FROM books
                     WHERE (course LIKE ? OR title LIKE ? OR author LIKE ?
                            OR publisher LIKE ? OR accession_no LIKE ?)
                       AND status NOT IN ('discarded','discard','missing')
                  ORDER BY course, title
                ");
                $stmt->execute([$like, $like, $like, $like, $like]);
                $bookRes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } else {
                $stmt = $pdo->query("
                    SELECT * FROM books
                     WHERE status NOT IN ('discarded','discard','missing')
                  ORDER BY course, title
                ");
                $bookRes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }

            // 6. Group books and attach statuses
            $groupedBooks = [];
            foreach ($bookRes as $row) {
                $row['user_status'] = $reservedStatus[$row['book_id']] ?? '';
                $row['loaned_by_other'] = isset($activeLoans[$row['book_id']]) && $activeLoans[$row['book_id']] !== $user_id;
                $course = $row['course'] ?: 'Uncategorized';
                $groupedBooks[$course][] = $row;
            }
            foreach ($groupedBooks as &$books) {
                usort($books, fn($a, $b) => strcasecmp($a['title'], $b['title']));
            }
            unset($books);

        } catch (PDOException $e) {
            die("Database error: " . $e->getMessage());
        }

        return compact('role', 'fullName', 'firstName', 'profilePic', 'notifications', 'searchTerm', 'groupedBooks');
    }

    private function countQuery($pdo, $sql)
    {
        try {
            $stmt = $pdo->query($sql);
            return $stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log("ERROR in countQuery: " . $e->getMessage());
            return 0;
        }

    }
}
