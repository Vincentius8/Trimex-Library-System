<?php

require_once __DIR__ . '/vendor/autoload.php';

try {
    $pdo = (new Trimex\Database())->connection();
} catch (PDOException $exception) {
    die("Database connection failed: " . $exception->getMessage());
}
