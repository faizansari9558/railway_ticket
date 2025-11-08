<?php
// user_dashboard.php
require_once 'db_config.php';
check_user_login(); // Ensure the user is logged in

$conn = connect_db();

// 1) Session data
$user_pk_id = (int)($_SESSION['user_id'] ?? 0);   // users.user_id (PK)
$user_type  = $_SESSION['user_type'] ?? 'User';   // 'User' or 'Agent'

// 2) Fetch user details from 'users'
$stmt = $conn->prepare("
    SELECT username, full_name, bookings_this_month
    FROM users
    WHERE user_id = ?
    LIMIT 1
");
$stmt->bind_param("i", $user_pk_id);
$stmt->execute();
$res = $stmt->get_result();
$user_data = $res->fetch_assoc() ?: ['username' => 'user', 'full_name' => 'Passenger', 'bookings_this_month' => 0];
$stmt->close();
$conn->close();

// 3) Compute limits
$monthly_limit      = ($user_type === 'Agent') ? AGENT_LIMIT : USER_LIMIT;
$bookings_made      = (int)($user_data['bookings_this_month'] ?? 0);
$bookings_remaining = max(0, $monthly_limit - $bookings_made);

// helper
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Dashboard - Railway Reservation</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; background-color: #f4f7fa; margin: 0; padding: 0; }
        .header { background-color: #007bff; color: white; padding: 1rem 2rem; box-shadow: 0 2px 5px rgba(0,0,0,0.1); display: flex; justify-content: space-between; align-items: center; }
        .header h1 { margin: 0; font-size: 1.5rem; }
        .header .user-info { font-size: 0.9rem; }
        .header .user-info a { color: #ffc107; text-decoration: none; font-weight: bold; }
        .nav { background-color: #343a40; }
        .nav ul { list-style: none; margin: 0; padding: 0; display: flex; }
        .nav li a { display: block; color: white; padding: 14px 20px; text-decoration: none; transition: background-color 0.2s; }
        .nav li a:hover, .nav li a.active { background-color: #007bff; }
        .container { max-width: 1200px; margin: 1.35rem auto; padding: 2rem; }
        .welcome-box { background-color: #ffffff; border: 1px solid #e0e0e0; padding: 2rem; border-radius: 8px; text-align: center; margin-bottom: 2rem; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        .welcome-box h2 { color: #007bff; font-size: 2.2rem; margin-bottom: 0.5rem; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; }
        .stat-card { background: #fff; border: 1px solid #e0e0e0; padding: 20px; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); text-align: center; transition: transform 0.2s; }
        .stat-card:hover { transform: translateY(-5px); }
        .stat-card h3 { color: #555; font-size: 1rem; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 0.5px; }
        .stat-card p { font-size: 2.5rem; font-weight: bold; color: #28a745; margin: 0; }
        .stat-card.limit p { color: #007bff; }
        .stat-card.remaining p { color: #ffc107; }
        .action-link { display: block; margin-top: 15px; color: #007bff; text-decoration: none; font-weight: bold; }
        .action-link:hover { text-decoration: underline; }
        /* Footer fixed line within grid (no scroll) */
        .footer {
            background:#0f172a;
            color:#e2e8f0;
            padding: 10px 14px;
            font-size:.9rem;
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:10px;
        }
        .footer a { color:#93c5fd; text-decoration:none; font-weight:600; }
        .footer a:hover { text-decoration:underline; }
    </style>
</head>
<body>
    <div class="header h1">
        <h1>Online Railway Ticket Reservation</h1>
        <div class="user-info">
            Logged in as: <strong><?php echo h($user_data['username'] ?? 'User'); ?></strong> (<?php echo h($user_type); ?>) |
            <a href="user_logout.php">Logout</a>
        </div>
    </div>

    <div class="nav">
        <ul>
            <li><a class="active" href="user_dashboard.php">Dashboard</a></li>
            <li><a href="search_trains.php">Booking Ticket</a></li>
            <li><a href="manage_bookings.php">My Bookings / PNR Status</a></li>
            <li><a href="reset_password.php">Change Password</a></li>
        </ul>
    </div>

    <div class="container">
        <div class="welcome-box">
            <h2>Welcome to Railway Ticket Reservation System</h2>
            <p>Hello, <strong><?php echo h($user_data['full_name'] ?? 'Passenger'); ?></strong>! You are logged in as a <strong><?php echo h($user_type); ?></strong>.</p>
        </div>

        <h3>Your Monthly Booking Summary</h3>
        <hr style="border: 0; border-top: 1px solid #eee; margin-bottom: 1.5rem;">

        <div class="stats-grid">
            <div class="stat-card limit">
                <h3>Monthly Booking Limit</h3>
                <p><?php echo $monthly_limit; ?></p>
                <span class="action-link">Max tickets for your account type.</span>
            </div>

            <div class="stat-card">
                <h3>Bookings Made This Month</h3>
                <p><?php echo $bookings_made; ?></p>
                <a href="manage_bookings.php" class="action-link">View Past Bookings</a>
            </div>

            <div class="stat-card remaining">
                <h3>Bookings Remaining</h3>
                <p><?php echo $bookings_remaining; ?></p>
                <?php if ($bookings_remaining > 0): ?>
                    <a href="search_trains.php" class="action-link">Book Your Next Ticket Now</a>
                <?php else: ?>
                    <span class="action-link" style="color: #dc3545;">You have reached your monthly limit.</span>
                <?php endif; ?>
            </div>
        </div>
    </div>
     <!-- Footer (fixed in page grid) -->
    <footer class="footer">
        <div>© <?php echo date('Y'); ?> Railway Ticket Reservation System</div>
        <div>
            <a href="terms_conditions.php" target="_blank">Terms &amp; Conditions</a>
            &nbsp;•&nbsp;
            <a href="user_dashboard.php">Dashboard</a>
        </div>
    </footer>
</body>
</html>
