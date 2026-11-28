<?php

declare(strict_types=1);

namespace Trimex;

use Dotenv\Dotenv;
use PDO;

final class Database
{
    private ?PDO $connection = null;

    public function connection(): PDO
    {
        if ($this->connection !== null) {
            return $this->connection;
        }

        $environment = Dotenv::createImmutable(dirname(__DIR__));
        $environment->load();
        $environment->required(['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS']);

        return $this->connection = new PDO(
            sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $_ENV['DB_HOST'], $_ENV['DB_NAME']),
            $_ENV['DB_USER'],
            $_ENV['DB_PASS'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    }
}
