<?php

namespace Trimex;

use PDO;
use Throwable;

final class WalkInController
{
    private const BORROW_LIMIT = 3;
    private const FINE_PER_DAY = 5;

    public function __construct(private readonly Database $database = new Database())
    {
    }

    public function walkIn(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        $post = $_POST;
        $borrow = isset($post['walk_in_borrow']);
        if (!$borrow && !isset($post['walk_in_return'])) {
            return;
        }

        $pdo = $this->database->connection();
        try {
            $pdo->beginTransaction();
            $message = $borrow ? $this->borrow($pdo, $post) : $this->returnBook($pdo, $post);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            die('Error processing request: ' . $exception->getMessage());
        }

        $parameter = $borrow ? 'borrow_msg' : 'return_msg';
        header("Location: ../walk_in.php?$parameter=$message");
        exit;
    }

    private function borrow(PDO $pdo, array $post): string
    {
        $member = $pdo->prepare('SELECT user_id FROM users WHERE library_id = ? FOR UPDATE');
        $member->execute([$post['walk_in_user_library'] ?? '']);
        $userId = $member->fetchColumn();

        $findBook = $pdo->prepare('SELECT book_id, status FROM books WHERE accession_no = ? FOR UPDATE');
        $findBook->execute([$post['walk_in_book_accession'] ?? '']);
        $book = $findBook->fetch();

        if (!$userId || !$book) {
            return '❌ Invalid Library ID or Accession Number.';
        }
        if (strtolower($book['status']) !== 'available') {
            return '❌ Book is currently borrowed.';
        }

        $openLoans = $pdo->prepare(
            'SELECT COUNT(*) FROM book_transactions WHERE user_id = ? AND return_date IS NULL'
        );
        $openLoans->execute([$userId]);
        if ((int) $openLoans->fetchColumn() >= self::BORROW_LIMIT) {
            return '❌ Borrow limit reached. Return existing books first.';
        }

        $save = $pdo->prepare(
            'INSERT INTO book_transactions (user_id, book_id, borrow_date, due_date) VALUES (?, ?, ?, ?)'
        );
        $save->execute([$userId, $book['book_id'], $post['walk_in_borrow_date'], $post['walk_in_due_date']]);
        $this->setBookStatus($pdo, (int) $book['book_id'], 'borrowed');

        return '✅ Borrow recorded successfully.';
    }

    private function returnBook(PDO $pdo, array $post): string
    {
        $findLoan = $pdo->prepare(
            'SELECT bt.transaction_id, bt.due_date, b.book_id
               FROM book_transactions bt
               JOIN users u ON bt.user_id = u.user_id
               JOIN books b ON bt.book_id = b.book_id
              WHERE u.library_id = ? AND b.accession_no = ? AND bt.return_date IS NULL
              ORDER BY bt.borrow_date DESC LIMIT 1 FOR UPDATE'
        );
        $findLoan->execute([$post['walk_in_user_library_return'] ?? '', $post['walk_in_book_accession_return'] ?? '']);
        $loan = $findLoan->fetch();
        if (!$loan) {
            return '❌ No active borrow found for this user/book.';
        }

        $returnDate = $post['walk_in_borrow_date_return'];
        $secondsLate = strtotime($returnDate) - strtotime($loan['due_date']);
        $penalty = max(0, floor($secondsLate / 86400)) * self::FINE_PER_DAY;

        $save = $pdo->prepare(
            'UPDATE book_transactions SET return_date = ?, fine_amount = ? WHERE transaction_id = ?'
        );
        $save->execute([$returnDate, $penalty, $loan['transaction_id']]);
        $this->setBookStatus($pdo, (int) $loan['book_id'], 'available');

        return "✅ Return recorded. Penalty: ₱$penalty";
    }

    private function setBookStatus(PDO $pdo, int $bookId, string $status): void
    {
        $update = $pdo->prepare('UPDATE books SET status = ? WHERE book_id = ?');
        $update->execute([$status, $bookId]);
    }
}
