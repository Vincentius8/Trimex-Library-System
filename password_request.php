<?php

require_once __DIR__ . '/vendor/autoload.php';

extract((new Trimex\PasswordController())->passwordRequests(), EXTR_SKIP);
?>




<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Password Requests - Library Admin Dashboard</title>
    <link rel="icon" type="image/x-icon" href="img/LIBRARY LOGO.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        * { margin:0; padding:0; box-sizing: border-box; }
        body { 
            font-family: 'Poppins', sans-serif; 
            background: linear-gradient(to right, #ece9e6, #ffffff);
            color: #333; 
            min-height: 100vh; 
            overflow-x: hidden; 
            padding: 20px;
        }

        /* Navbar */
        .navbar {
            background:rgb(136, 8, 4);
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            color: white;
        }
        .navbar h1 {
            font-size: 22px;
            font-weight: 600;
        }
        .back-button {
            background-color:#8B0000;
            color:rgb(255, 255, 255);
            border: none;
            padding: 8px 14px;
            cursor: pointer;
            border-radius: 5px;
            font-weight: 600;
            text-decoration: none;
            transition: 0.3s;
        }
        .back-button:hover {
            background-color:#B22222;
        }

        /* Content */
        .container {
            max-width: 1000px;
            margin: 20px auto;
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        h2 { margin-bottom: 20px; color: #003366; }
        .message {
            text-align: center;
            margin-bottom: 20px;
            font-weight: 500;
            color: green;
        }

        /* Table */
        .user-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        .user-table th, .user-table td {
            padding: 12px;
            border-bottom: 1px solid #ddd;
            text-align: left;
        }
        .user-table th {
            background-color: rgb(136, 8, 4);
            color: white;
            font-weight: 600;
        }
        .user-table tr:hover {
            background-color: #f1f1f1;
        }

        /* Buttons */
        .action-button {
            background-color:#B22222;
            color: white;
            border: none;
            padding: 6px 10px;
            cursor: pointer;
            border-radius: 4px;
            font-weight: 500;
            transition: 0.3s;
        }
        .action-button:hover {
            background-color: #8B0000;
        }
        .decline-button {
            background-color: #B22222;
            color: white;
        }
        .decline-button:hover {
            background-color: #8B0000;
        }
    </style>
</head>
<body>

    <!-- Navbar -->
    <div class="navbar">
        <a href="user_management.php" class="back-button">⬅ Back</a>
    </div>

    <!-- Content -->
    <div class="container">
        <h2>Password Reset Requests</h2>
        <p class="message"><?php echo $message; ?></p>

        <table class="user-table">
            <tr>
                <th>Library ID</th>
                <th>First Name</th>
                <th>Last Name</th>
                <th>Request Date</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
           <?php if (!empty($passRequestsResult)): ?>
    <?php foreach ($passRequestsResult as $row): ?>

        <tr>
            <td><?php echo htmlspecialchars($row['library_id']); ?></td>
            <td><?php echo htmlspecialchars($row['firstname']); ?></td>
            <td><?php echo htmlspecialchars($row['lastname']); ?></td>
            <td><?php echo htmlspecialchars($row['request_date']); ?></td>
            <td><?php echo htmlspecialchars($row['status']); ?></td>
            <td>
                <form method="post" style="display:inline;">
                    <input type="hidden" name="approve_password_request_id" value="<?php echo $row['request_id']; ?>">
                    <button type="submit" class="action-button">Approve</button>
                </form>
                <form method="post" style="display:inline;">
                    <input type="hidden" name="decline_password_request_id" value="<?php echo $row['request_id']; ?>">
                    <button type="submit" class="action-button decline-button">Decline</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
<?php else: ?>
    <tr><td colspan="6">No pending password reset requests.</td></tr>
<?php endif; ?>

        </table>
    </div>

</body>
</html>
