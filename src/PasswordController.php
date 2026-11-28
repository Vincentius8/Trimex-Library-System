<?php

namespace Trimex;

use PDO;
use PDOException;

final class PasswordController
{
    public function __construct(private readonly Database $database = new Database())
    {
    }

    public function forgotPassword(): array
    {
        $pdo = $this->database->connection();

        $message = "";

        try {
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                // Secure input
                $library_id = trim($_POST['library_id']);

                // Lookup user_id using Library ID
                $stmt = $pdo->prepare("SELECT user_id FROM users WHERE library_id = :library_id");
                $stmt->bindParam(':library_id', $library_id, PDO::PARAM_STR);
                $stmt->execute();
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                $stmt = null;

                if ($user) {
                    $user_id = $user['user_id'];

                    // Check for existing pending reset request
                    $stmt = $pdo->prepare("
                        SELECT COUNT(*) FROM password_requests
                        WHERE user_id = :user_id AND status = 'pending'
                    ");
                    $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
                    $stmt->execute();
                    $pendingCount = $stmt->fetchColumn();
                    $stmt = null;

                    if ($pendingCount > 0) {
                        $message = "The reset password request is already submitted. Please wait for admin approval.";
                    } else {
                        // Insert password reset request
                        $stmt = $pdo->prepare("
                            INSERT INTO password_requests (user_id, request_date, status)
                            VALUES (:user_id, NOW(), 'pending')
                        ");
                        $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);

                        if ($stmt->execute()) {
                            $message = "Password reset request submitted. Please wait for admin approval, But go to the librarian first.";
                        } else {
                            $message = "Error: Unable to submit your request.";
                        }
                        $stmt = null;
                    }
                } else {
                    $message = "Library ID not found.";
                }
            }
        } catch (PDOException $e) {
            error_log("Database error in forgot_password.php: " . $e->getMessage());
            $message = "An error occurred while processing your request.";
        }

        return compact('message');
    }

    public function passwordRequests(): array
    {
        $passRequestsResult = [];

        Session::start(Session::MONTH);

        Session::requireAdmin();

        $pdo = $this->database->connection();
        $admin_id = $_SESSION['admin_id'];
        $message = "";

        try {
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                // Approve password request
                if (isset($_POST['approve_password_request_id'])) {
                    $req_id = intval($_POST['approve_password_request_id']);

                    $stmt = $pdo->prepare("SELECT user_id FROM password_requests WHERE request_id = :req_id");
                    $stmt->bindParam(':req_id', $req_id, PDO::PARAM_INT);
                    $stmt->execute();
                    $user = $stmt->fetch();

                    if ($user && isset($user['user_id'])) {
                        $user_id = $user['user_id'];

                        // Generate temporary password
                        $tempPassword = substr(str_shuffle("abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789"), 0, 10);
                        $hashedPassword = password_hash($tempPassword, PASSWORD_DEFAULT);

                        // Update user's password
                        $stmt = $pdo->prepare("UPDATE users SET password = :password WHERE user_id = :user_id");
                        $stmt->bindParam(':password', $hashedPassword);
                        $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
                        $stmt->execute();

                        // Mark the request as approved
                        $stmt = $pdo->prepare("UPDATE password_requests SET status = 'approved' WHERE request_id = :req_id");
                        $stmt->bindParam(':req_id', $req_id, PDO::PARAM_INT);
                        $stmt->execute();

                        $message = "Request approved. Temporary password: $tempPassword";
                    } else {
                        $message = "Error: User not found for this request.";
                    }
                }

                // Decline password request
                if (isset($_POST['decline_password_request_id'])) {
                    $req_id = intval($_POST['decline_password_request_id']);
                    $stmt = $pdo->prepare("UPDATE password_requests SET status = 'declined' WHERE request_id = :req_id");
                    $stmt->bindParam(':req_id', $req_id, PDO::PARAM_INT);
                    $stmt->execute();

                    $message = "Request declined.";
                }
            }

            // Fetch pending password reset requests
            $sql = "SELECT pr.request_id, u.library_id, u.firstname, u.lastname, pr.request_date, pr.status
                    FROM password_requests pr
                    JOIN users u ON pr.user_id = u.user_id
                    WHERE pr.status = 'pending'";
            $stmt = $pdo->prepare($sql);
            $stmt->execute();
            $passRequestsResult = $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {
            error_log("Error in password_request.php: " . $e->getMessage());
            $message = "An error occurred while processing your request.";
        }

        return compact('message', 'passRequestsResult');
    }

    public function changePassword(): void
    {
        Session::start();

        // Check if user is logged in
        Session::requireMember();

        $pdo = $this->database->connection();

        try {
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $user_id          = intval($_POST['user_id']);
                $current_password = trim($_POST['current_password']);
                $new_password     = trim($_POST['new_password']);
                $confirm_password = trim($_POST['confirm_password']);

                if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
                    die("❌ All password fields are required.");
                }

                if ($new_password !== $confirm_password) {
                    die("❌ New password and confirm password do not match.");
                }

                // Get current password hash from DB
                $stmt = $pdo->prepare("SELECT password FROM users WHERE user_id = ?");
                $stmt->execute([$user_id]);
                $userData = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$userData || !password_verify($current_password, $userData['password'])) {
                    die("❌ Incorrect current password.");
                }

                // Hash and update new password
                $newHashed = password_hash($new_password, PASSWORD_DEFAULT);
                $updateStmt = $pdo->prepare("UPDATE users SET password = ? WHERE user_id = ?");
                $updateStmt->execute([$newHashed, $user_id]);

                header("Location: user_profile.php");
                exit;
            }

        } catch (PDOException $e) {
            error_log("PDO Error: " . $e->getMessage());
            die("❌ Database error. Please try again later.");
        }
    }

    public function updatePassword(): void
    {
        $pdo = $this->database->connection();

        Session::start();
        if (!isset($_SESSION['user_id'])) {
            echo json_encode(["status" => "error", "message" => "User not logged in."]);
            exit();
        }

        try {
            if ($_SERVER["REQUEST_METHOD"] === "POST") {
                $user_id = $_SESSION['user_id'];
                $current_password = $_POST['current_password'] ?? '';
                $new_password = $_POST['new_password'] ?? '';

                if (empty($current_password) || empty($new_password)) {
                    $_SESSION['message'] = ["status" => "error", "text" => "❌ Please fill in all fields."];
                    header("Location: update_password.php");
                    exit();
                }

                // Fetch the current hashed password from the database
                $stmt = $pdo->prepare("SELECT password FROM users WHERE user_id = :user_id");
                $stmt->execute([':user_id' => $user_id]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($user) {
                    $hashed_password = $user['password'];

                    // Verify current password
                    if (password_verify($current_password, $hashed_password)) {
                        // Hash new password
                        $new_hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

                        // Update password
                        $updateStmt = $pdo->prepare("UPDATE users SET password = :new_password WHERE user_id = :user_id");
                        $updateSuccess = $updateStmt->execute([
                            ':new_password' => $new_hashed_password,
                            ':user_id' => $user_id
                        ]);

                        if ($updateSuccess) {
                            $_SESSION['message'] = ["status" => "success", "text" => "✅ Password updated successfully!"];
                        } else {
                            $_SESSION['message'] = ["status" => "error", "text" => "❌ Failed to update password. Please try again."];
                        }
                    } else {
                        $_SESSION['message'] = ["status" => "error", "text" => "❌ Incorrect current password."];
                    }
                } else {
                    $_SESSION['message'] = ["status" => "error", "text" => "❌ User not found."];
                }

                header("Location: update_password.php");
                exit();
            }
        } catch (PDOException $e) {
            $_SESSION['message'] = ["status" => "error", "text" => "❌ Database error: " . htmlspecialchars($e->getMessage())];
            header("Location: update_password.php");
            exit();
        }
    }

    public function requestPasswordReset(): void
    {
        Session::start();
        $pdo = $this->database->connection();

        header('Content-Type: application/json');

        if ($_SERVER["REQUEST_METHOD"] === "POST") {
            $library_id = isset($_POST["library_id"]) ? trim($_POST["library_id"]) : '';

            if (empty($library_id)) {
                echo json_encode(["status" => "error", "message" => "Library ID is required."]);
                exit;
            }

            try {
                // 1. Check if user exists
                $stmt = $pdo->prepare("SELECT id FROM users WHERE library_id = ?");
                $stmt->execute([$library_id]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($user) {
                    $user_id = $user['id'];

                    // 2. Check for existing pending request
                    $stmt = $pdo->prepare("SELECT request_id FROM password_requests WHERE user_id = ? AND status = 'pending'");
                    $stmt->execute([$user_id]);

                    if ($stmt->rowCount() > 0) {
                        echo json_encode(["status" => "error", "message" => "You already have a pending request."]);
                    } else {
                        // 3. Insert new request
                        $stmt = $pdo->prepare("
                            INSERT INTO password_requests (user_id, request_date, status)
                            VALUES (?, NOW(), 'pending')
                        ");

                        if ($stmt->execute([$user_id])) {
                            echo json_encode(["status" => "success", "message" => "Password reset request sent."]);
                        } else {
                            echo json_encode(["status" => "error", "message" => "Failed to request reset."]);
                        }
                    }
                } else {
                    echo json_encode(["status" => "error", "message" => "Library ID not found."]);
                }

            } catch (PDOException $e) {
                // Log error in real app
                echo json_encode(["status" => "error", "message" => "Database error. Please try again."]);
            }
        }
    }
}
