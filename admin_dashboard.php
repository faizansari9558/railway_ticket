<?php
require_once 'db_config.php';
check_admin_login(); // Ensure the admin is logged in

$adminName = htmlspecialchars($_SESSION['admin_username'] ?? 'Administrator', ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | Railway Ticket System</title>
    <style>
        /* ===== Basic Layout ===== */
        html, body {
            height: 100%;
            margin: 0;
            font-family: Arial, sans-serif;
            background-color: #f4f7fa;
            display: flex;
            flex-direction: column;
        }

        /* ===== Header ===== */
        .header {
            background-color: #007bff;
            color: white;
            padding: 15px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
        .header h1 {
            margin: 0;
            font-size: 1.5em;
        }
        .header a {
            color: white;
            text-decoration: none;
            padding: 8px 15px;
            border-radius: 6px;
            background-color: #0056b3;
            transition: background-color 0.3s;
        }
        .header a:hover {
            background-color: #004499;
        }

        /* ===== Main Content ===== */
        .container {
            flex: 1; /* pushes footer to the bottom */
            padding: 30px;
            max-width: 1200px;
            margin: 0 auto;
            width: 100%;
            box-sizing: border-box;
        }
        .welcome-card {
            background: #fff;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.05);
            margin-bottom: 30px;
            border-left: 5px solid #007bff;
        }
        .welcome-card h2 {
            margin-top: 0;
            color: #333;
        }
        .dashboard-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }
        .action-card {
            background: #fff;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.08);
            text-align: center;
            transition: transform 0.2s;
        }
        .action-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.15);
        }
        .action-card h3 {
            color: #007bff;
            margin-bottom: 20px;
        }
        .action-card a {
            display: inline-block;
            background-color: #28a745;
            color: white;
            padding: 12px 25px;
            text-decoration: none;
            border-radius: 6px;
            font-weight: bold;
            transition: background-color 0.3s;
        }
        .action-card a:hover {
            background-color: #1e7e34;
        }

        /* ===== Footer ===== */
        footer {
            text-align: center;
            padding: 15px;
            background: #007bff;
            color: #fff;
            font-size: 0.9em;
            margin-top: auto; /* ensures footer stays at bottom */
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>Railway Admin Panel</h1>
        <a href="admin_logout.php">Logout</a>
    </div>

    <div class="container">
        <div class="welcome-card">
            <h2>Welcome, <?php echo $adminName; ?>!</h2>
            <p>Online Railway Ticket Reservation System</p>
            <p>Use the options below to manage trains, fares, and schedules.</p>
        </div>

        <div class="dashboard-grid">
            <div class="action-card">
                <h3>Create / Add New Train</h3>
                <p>Add all details including stops, classes, prices, and running days.</p>
                <a href="add_train.php">Add Train</a>
            </div>

            <div class="action-card">
                <h3>View / Manage Trains</h3>
                <p>Edit, update, or delete existing train schedules and fares.</p>
                <a href="view_manage_trains.php">Manage Trains</a>
            </div>
        </div>
    </div>

    <footer>
        &copy; <?php echo date('Y'); ?> Railway Ticket Reservation System |
        Version <?php echo number_format(1.00, 2); ?>
    </footer>
</body>
</html>
