<?php
// manage_bookings.php
require_once 'db_config.php'; 
check_user_login();

$conn = connect_db();
$user_pk_id = $_SESSION['user_id'];

// 1. Fetch user data for header
$stmt_user = $conn->prepare("SELECT user_id FROM users WHERE user_id = ?");
$stmt_user->bind_param("i", $user_pk_id);
$stmt_user->execute();
$user_data = $stmt_user->get_result()->fetch_assoc();
$stmt_user->close();

// --- PNR Search Logic ---
$pnr_search = $conn->real_escape_string($_GET['pnr_search'] ?? '');
$sql_where = "WHERE b.user_id = ?";
$sql_params = [$user_pk_id];
$sql_types = "i";

if (!empty($pnr_search)) {
    $sql_where .= " AND b.pnr_number = ?";
    $sql_params[] = $pnr_search;
    $sql_types .= "s";
}

// --- Fetch all bookings for this user ---
$bookings = [];
$sql = "
    SELECT b.booking_id, b.pnr_number, b.journey_date, b.class_booked, b.status, b.final_fare,
           t.train_no, t.train_name,
           s_src.station_name AS source_station,
           s_dest.station_name AS destination_station
    FROM bookings b
    JOIN trains t ON b.train_id = t.train_id
    -- NOTE: These joins show the TRAIN's ultimate source/destination, not the user's specific segment.
    JOIN stations s_src ON t.source_station_id = s_src.station_id
    JOIN stations s_dest ON t.destination_station_id = s_dest.station_id
    $sql_where
    ORDER BY b.journey_date DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param($sql_types, ...$sql_params);
$stmt->execute();
$result = $stmt->get_result();
while($row = $result->fetch_assoc()) {
    $bookings[] = $row;
}
$stmt->close();
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Bookings - Railway Reservation</title>
    <style>
        /* CSS consistent with all previous pages */
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; background-color: #f4f7fa; margin: 0; padding: 0; }
        .header { background-color: #007bff; color: white; padding: 1rem 2rem; box-shadow: 0 2px 5px rgba(0,0,0,0.1); display: flex; justify-content: space-between; align-items: center; }
        .header h1 { margin: 0; font-size: 1.5rem; }
        .header .user-info { font-size: 0.9rem; }
        .header .user-info a { color: #ffc107; text-decoration: none; font-weight: bold; }
        .nav { background-color: #343a40; }
        .nav ul { list-style: none; margin: 0; padding: 0; display: flex; }
        .nav li a { display: block; color: white; padding: 14px 20px; text-decoration: none; }
        .nav li a:hover, .nav li a.active { background-color: #007bff; }
        .container { max-width: 1200px; margin: 2rem auto; padding: 2rem; background: #fff; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        
        .search-bar { display: flex; gap: 10px; margin-bottom: 2rem; }
        .search-bar input { flex-grow: 1; padding: 10px; font-size: 1rem; border: 1px solid #ccc; border-radius: 4px; }
        .search-bar button { padding: 10px 20px; font-size: 1rem; background: #007bff; color: white; border: none; border-radius: 4px; cursor: pointer; }

        .table-container { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9rem; }
        th, td { padding: 12px; border-bottom: 1px solid #ddd; }
        th { background-color: #f0f0f0; }
        .status-Confirmed { color: #28a745; font-weight: bold; }
        .status-Cancelled { color: #dc3545; font-weight: bold; text-decoration: line-through; }
        .btn-cancel { background-color: #dc3545; color: white; padding: 5px 10px; border: none; border-radius: 4px; cursor: pointer; text-decoration: none; font-size: 0.9rem; }
        .btn-cancel:hover { background-color: #c82333; }
        .btn-print { background-color: #5a6268; color: white; padding: 5px 10px; border: none; border-radius: 4px; cursor: pointer; text-decoration: none; font-size: 0.9rem; }
        .message { padding: 15px; margin-bottom: 20px; border-radius: 5px; }
        .message-success { background: #d4edda; color: #155724; }
        .message-error { background: #f8d7da; color: #721c24; }
        .note-warning { color: #856404; background-color: #fff3cd; border: 1px solid #ffeeba; padding: 10px; border-radius: 4px; margin-top: 15px;}
    </style>
</head>
<body>
    
    <div class="header">
        <h1>Online Railway Ticket Reservation</h1>
        <div class="user-info">
            Logged in as: <strong><?php echo htmlspecialchars($user_data['user_id'] ?? 'User'); ?></strong> | 
            <a href="user_logout.php">Logout</a>
        </div>
    </div>

    <div class="nav">
        <ul>
            <li><a href="user_dashboard.php">Dashboard</a></li>
            <li><a href="search_trains.php">Booking Ticket</a></li>
            <li><a class="active" href="manage_bookings.php">My Bookings / PNR Status</a></li>
        </ul>
    </div>

    <div class="container">
        <h2>Your Bookings</h2>

        <form action="manage_bookings.php" method="GET" class="search-bar">
            <input type="text" name="pnr_search" placeholder="Enter PNR to search..." value="<?php echo htmlspecialchars($pnr_search); ?>">
            <button type="submit">Search</button>
        </form>
        
        <?php if (isset($_GET['status']) && $_GET['status'] == 'cancelled'): ?>
            <div class="message message-success">
                Ticket successfully cancelled. Refund of ₹<?php echo htmlspecialchars($_GET['refund'] ?? '0'); ?> has been processed.
            </div>
        <?php endif; ?>
        <?php if (isset($_GET['status']) && $_GET['status'] == 'error'): ?>
            <div class="message message-error">
                Error: <?php echo htmlspecialchars(urldecode($_GET['msg'] ?? 'Unknown error')); ?>
            </div>
        <?php endif; ?>
        
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>PNR</th>
                        <th>Train (No/Name)</th>
                        <th>Journey Date</th>
                        <th>From (Train Source)</th>
                        <th>To (Train Dest)</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($bookings)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; color: #777; padding: 20px;">
                                <?php echo !empty($pnr_search) ? 'No booking found for this PNR.' : 'You have no bookings.'; ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($bookings as $booking): 
                            // Check if journey date is in the past (only date comparison needed here)
                            $is_past = strtotime($booking['journey_date']) < strtotime(date('Y-m-d'));
                            $can_cancel = $booking['status'] == 'Confirmed' && !$is_past;
                        ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($booking['pnr_number']); ?></strong></td>
                            <td><?php echo htmlspecialchars("{$booking['train_no']} - {$booking['train_name']}"); ?></td>
                            <td><?php echo htmlspecialchars($booking['journey_date']); ?></td>
                            <td><?php echo htmlspecialchars($booking['source_station']); ?></td>
                            <td><?php echo htmlspecialchars($booking['destination_station']); ?></td>
                            <td><span class="status-<?php echo $booking['status']; ?>"><?php echo $booking['status']; ?></span></td>
                            <td>
                                <?php if ($booking['status'] == 'Confirmed'): ?>
                                    <a href="print_ticket.php?pnr=<?php echo $booking['pnr_number']; ?>" class="btn-print" target="_blank" style="margin-right: 5px;">Print</a>
                                <?php endif; ?>
                                
                                <?php if ($can_cancel): ?>
                                    <a href="cancel_ticket.php?id=<?php echo $booking['booking_id']; ?>" class="btn-cancel" 
                                       onclick="return confirm('Are you sure you want to cancel PNR <?php echo $booking['pnr_number']; ?>? Note: Cancellation rules apply.')">Cancel</a>
                                <?php elseif ($booking['status'] == 'Cancelled'): ?>
                                    (Cancelled)
                                <?php else: ?>
                                    (Past Journey)
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <div class="note-warning">
            **Important Note on Stations:** The 'From' and 'To' columns currently show the **train's ultimate source and destination**. The actual intermediate stops for your ticket are confirmed on the booking/print page.
        </div>
    </div>
</body>
</html>