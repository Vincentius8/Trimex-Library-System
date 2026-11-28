<?php

require_once __DIR__ . '/vendor/autoload.php';

(new Trimex\PasswordController())->updatePassword();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Password Change</title>
    <link rel="icon" type="image/x-icon" href="img/LIBRARY LOGO.png">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Roboto', sans-serif;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            height: 100vh;
            margin: 0;
            background-color: #f4f4f4;
        }
        .message-box {
            background: #fff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0px 4px 6px rgba(0, 0, 0, 0.1);
            text-align: center;
            max-width: 400px;
        }
        .message {
            font-size: 18px;
            font-weight: 500;
            margin-bottom: 15px;
            padding: 10px;
            border-radius: 5px;
        }
        .success {
            color: #155724;
            background: #d4edda;
            border: 1px solid #c3e6cb;
        }
        .error {
            color: #721c24;
            background: #f8d7da;
            border: 1px solid #f5c6cb;
        }
        .back-btn {
            display: inline-block;
            padding: 10px 15px;
            background: #007bff;
            color: #fff;
            text-decoration: none;
            border-radius: 5px;
            font-size: 16px;
            font-weight: 500;
            transition: background 0.3s;
        }
        .back-btn:hover {
            background: #0056b3;
        }
    </style>
</head>
<body>

    <div class="message-box">
        <?php
        if (isset($_SESSION['message'])) {
            $message = $_SESSION['message'];
            echo "<p class='message " . ($message['status'] == 'success' ? "success" : "error") . "'>" . $message['text'] . "</p>";
            unset($_SESSION['message']); // Clear the message after displaying it
        }
        ?>
        <a href="user_profile.php" class="back-btn">Back</a>
    </div>

</body>
</html>
