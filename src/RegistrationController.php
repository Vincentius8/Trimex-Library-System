<?php

namespace Trimex;

use PDO;
use PDOException;

final class RegistrationController
{
    private const TRIMEX_DOMAIN = '@trimexcolleges.edu.ph';
    private const STUDENT_DOMAINS = [
        self::TRIMEX_DOMAIN,
        '@faculty.trimexcolleges.edu.ph',
        '@student.trimexcolleges.edu.ph',
    ];

    public function __construct(private readonly Database $database = new Database())
    {
    }

    public function registerStudent(): array
    {
        return $this->register(false);
    }

    public function registerFaculty(): array
    {
        return $this->register(true);
    }

    private function register(bool $faculty): array
    {
        $success_message = $error_message = null;
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return compact('success_message', 'error_message');
        }

        $post = $_POST;
        $email = trim($post['email'] ?? '');
        $libraryId = trim($post['library_id'] ?? '');
        $domains = $faculty ? [self::TRIMEX_DOMAIN] : self::STUDENT_DOMAINS;
        $validDomain = false;
        foreach ($domains as $domain) {
            if (str_ends_with(strtolower($email), $domain)) {
                $validDomain = true;
                break;
            }
        }

        if (!$validDomain) {
            $error_message = $faculty
                ? 'Email must end with @trimexcolleges.edu.ph.'
                : 'Email must end with a valid Trimex domain.';
            return compact('success_message', 'error_message');
        }

        try {
            $pdo = $this->database->connection();
            if ($this->idExists($pdo, $libraryId)) {
                $error_message = 'An account with this Library ID already exists.';
            } else {
                $query = $pdo->prepare(
                    'INSERT INTO users (library_id, role, firstname, lastname, email, password, rfid, contact)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $query->execute([
                    $libraryId,
                    $faculty ? trim($post['role'] ?? '') : 'student',
                    trim($post['firstname'] ?? ''),
                    trim($post['lastname'] ?? ''),
                    $email,
                    password_hash(trim($post['password'] ?? ''), PASSWORD_DEFAULT),
                    'RFID' . uniqid(),
                    trim($post['contact'] ?? ''),
                ]);
                $success_message = 'Successfully Registered! Redirecting to Login...';
            }
        } catch (PDOException $exception) {
            $error_message = ($faculty ? 'Database error: ' : 'Error: ') . $exception->getMessage();
        }

        return compact('success_message', 'error_message');
    }

    private function idExists(PDO $pdo, string $libraryId): bool
    {
        $query = $pdo->prepare(
            'SELECT EXISTS(SELECT 1 FROM users WHERE library_id = ?)
                 OR EXISTS(SELECT 1 FROM admin WHERE school_id = ?)'
        );
        $query->execute([$libraryId, $libraryId]);

        return (bool) $query->fetchColumn();
    }
}
