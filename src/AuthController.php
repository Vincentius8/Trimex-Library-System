<?php

declare(strict_types=1);

namespace Trimex;

use PDOException;

final class AuthController
{
    public function __construct(private readonly Database $database = new Database())
    {
    }

    public function adminLogin(): void
    {
        $this->login('admin');
    }

    public function facultyLogin(): void
    {
        $this->login('faculty');
    }

    public function studentLogin(): void
    {
        $this->login('student');
    }

    public function adminLogout(): void
    {
        $this->logout('../admin_login.php');
    }

    public function studentLogout(): void
    {
        $this->logout('../student_login.php');
    }

    private function login(string $role): void
    {
        Session::start();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        header('Content-Type: application/json');
        $isAdmin = $role === 'admin';
        $idField = $isAdmin ? 'school_id' : 'library_id';
        $id = is_string($_POST[$idField] ?? null) ? trim($_POST[$idField]) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        if ($isAdmin) {
            $password = trim($password);
        }

        if ($id === '' || $id === '0' || $password === '' || $password === '0') {
            $this->respond(false, 'Please fill in all required fields.');
        }

        try {
            $connection = $this->database->connection();
            $sql = $isAdmin
                ? 'SELECT admin_id, school_id, password FROM admin WHERE school_id = ?'
                : 'SELECT user_id, library_id, firstname, lastname, password, role FROM users WHERE library_id = ? LIMIT 1';
            $statement = $connection->prepare($sql);
            $statement->execute([$id]);
            $account = $statement->fetch();

            if (!$account) {
                $this->respond(false, $isAdmin
                    ? 'No admin account found with that School ID.'
                    : 'No account found for the provided Library ID.');
            }

            if ($role === 'faculty' && !in_array($account['role'], ['teacher', 'faculty'], true)) {
                $this->respond(false, 'This account is not authorized for faculty access.');
            }

            if (!password_verify($password, $account['password'])) {
                $this->respond(false, 'Invalid password.');
            }

            if ($isAdmin) {
                $_SESSION['admin_id'] = $account['admin_id'];
                $_SESSION['school_id'] = $account['school_id'];
            } else {
                $_SESSION['user_id'] = $account['user_id'];
                $_SESSION['library_id'] = $account['library_id'];
                $_SESSION['user_name'] = $account['firstname'] . ' ' . $account['lastname'];
                if ($role === 'faculty') {
                    $_SESSION['role'] = $account['role'];
                }
            }

            $this->respond(true, 'Login successful.');
        } catch (PDOException $exception) {
            $message = match ($role) {
                'admin' => 'An error occurred during login. Please try again later.',
                'faculty' => 'Database error occurred. Please try again.',
                default => 'Database error: ' . $exception->getMessage(),
            };
            $this->respond(false, $message);
        }
    }

    private function respond(bool $success, string $message): never
    {
        echo json_encode(['status' => $success ? 'success' : 'error', 'message' => $message]);
        exit;
    }

    private function logout(string $location): never
    {
        Session::start();
        session_destroy();
        header('Location: ' . $location);
        exit;
    }
}
