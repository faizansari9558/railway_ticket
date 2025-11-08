<?php
// confirmation.php
require_once 'db_config.php';
check_user_login();
$conn = connect_db();

$user_id = $_SESSION['user_id'];
$pnr_list_str = trim($_GET['pnr'] ?? ''); 
$total_fare_paid = (float)($_GET['fare'] ?? 0);

if (empty($pnr_list_str) || $total_fare_paid <= 0) {
    header("Location: manage_bookings.php");
    exit;
}

// Prepare PNRs for SQL IN clause
$pnr_array = explode(',', $pnr_list_str);
$placeholders = implode(',', array_fill(0, count($pnr_array), '?'));
$type_string = str_repeat('s', count($pnr_array));

$bookings = [];

// --- 1. Fetch Booking Details based on PNRs ---
$sql_bookings = "
    SELECT 
        b.booking_id, b.pnr_number, b.journey_date, b.journey_type, b.return_date, b.final_fare, b.class_booked,
        t.train_no, t.train_name, t.duration,
        s_src.station_code AS source_code, s_dest.station_code AS dest_code,
        qf.quota_name
    FROM bookings b
    JOIN trains t ON t.train_id = b.train_id
    JOIN stations s_src ON s_src.station_id = t.source_station_id
    JOIN stations s_dest ON s_dest.station_id = t.destination_station_id
    JOIN quota_fares qf ON qf.id = b.quota_booked_id
    WHERE b.pnr_number IN ({$placeholders}) AND b.user_id = ?
";

$stmt = $conn->prepare($sql_bookings);
$bind_params = array_merge([$type_string . 'i'], $pnr_array, [$user_id]);
$stmt->bind_param(...$bind_params);
$stmt->execute();
$booking_results = $stmt->get_result();

if ($booking_results->num_rows === 0) {
    header("Location: manage_bookings.php");
    exit;
}
while ($row = $booking_results->fetch_assoc()) {
    $bookings[] = $row;
}
$stmt->close();

// --- 2. Fetch Passenger Details for ALL Bookings ---
$booking_ids = array_column($bookings, 'booking_id');
$p_placeholders = implode(',', array_fill(0, count($booking_ids), '?'));
$p_type_string = str_repeat('i', count($booking_ids));

$passengers = [];
$sql_passengers = "
    SELECT 
        booking_id, full_name, age, gender, fare_paid, berth_preference, seat_number
    FROM passengers
    WHERE booking_id IN ({$p_placeholders})
    ORDER BY passenger_id ASC
";
$stmt_pax = $conn->prepare($sql_passengers);
$stmt_pax->bind_param($p_type_string, ...$booking_ids);
$stmt_pax->execute();
$pax_results = $stmt_pax->get_result();

while ($row = $pax_results->fetch_assoc()) {
    $passengers[$row['booking_id']][] = $row;
}
$stmt_pax->close();

// Fetch User Data for Header
$user_data = ['username' => 'User', 'user_id' => 'User']; 
$stmt_user = $conn->prepare("SELECT user_id, username FROM users WHERE user_id = ?"); 
$stmt_user->bind_param("i", $user_id);
$stmt_user->execute();
$user_data = $stmt_user->get_result()->fetch_assoc() ?: $user_data;
$stmt_user->close();

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Booking Confirmation</title>
    <style>
        /* CSS consistent with search_trains.php */
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; background-color: #f4f7fa; margin: 0; padding: 0; }
        .header { background-color: #007bff; color: white; padding: 1rem 2rem; box-shadow: 0 2px 5px rgba(0,0,0,0.1); display: flex; justify-content: space-between; align-items: center; }
        .header h1 { margin: 0; font-size: 1.5rem; }
        .header .user-info { font-size: 0.9rem; }
        .header .user-info a { color: #ffc107; text-decoration: none; font-weight: bold; }
        .nav { background-color: #343a40; }
        .nav ul { list-style: none; margin: 0; padding: 0; display: flex; }
        .nav li a { display: block; color: white; padding: 14px 20px; text-decoration: none; transition: background-color 0.2s; }
        .nav li a:hover { background-color: #007bff; }
        .container { max-width: 1000px; margin: 2rem auto; padding: 2rem; background: #fff; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        
        /* Confirmation Specific Styles */
        .status-confirmed { text-align: center; color: #155724; background: #d4edda; border: 1px solid #c3e6cb; padding: 15px; border-radius: 8px; font-size: 1.8rem; font-weight: bold; margin-bottom: 30px; }
        .pnr-section { text-align: center; margin-bottom: 2rem; }
        .pnr-section span { font-size: 1.5rem; font-weight: bold; color: #dc3545; background: #fff3cd; padding: 10px 20px; border: 1px dashed #ffc107; border-radius: 5px; }
        
        .journey-details { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem; margin-bottom: 2rem; }
        .journey-details div { padding: 10px; background: #f9f9f9; border-radius: 5px; border-left: 3px solid #007bff; }
        .journey-details strong { display: block; color: #555; }
        
        table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
        th, td { padding: 10px; border: 1px solid #ddd; text-align: left; }
        th { background-color: #f0f0f0; }
        
        .fare-details { text-align: right; font-size: 1.2rem; font-weight: bold; margin-top: 20px; padding-top: 15px; border-top: 2px solid #eee; }
        
        .booking-card { margin-bottom: 40px; border: 1px solid #ddd; padding: 20px; border-radius: 8px; }
        .booking-card h3 { margin-top: 0; color: #007bff; border-bottom: none; padding-bottom: 0; }

        /* Print/PDF Buttons */
        .action-buttons { text-align: center; margin-top: 30px; }
        .action-buttons .btn { margin: 0 10px; background-color: #28a745; text-decoration: none; display: inline-block; padding: 10px 20px; color: white; border-radius: 4px; }
        .action-buttons .btn-pdf { background-color: #dc3545; }

        /* Media Query for Print (hides non-ticket elements) */
        @media print {
            .header, .nav, .action-buttons, .fare-details, .btn-link { display: none !important; }
            .container { box-shadow: none; border: none; margin: 0; padding: 0; max-width: 100%; }
        }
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
            <li><a href="manage_bookings.php">My Bookings / PNR Status</a></li>
        </ul>
    </div>
    
    <div class="container">
        <h2>Booking Successful! 🎉</h2>
        <div class="status-confirmed">Your ticket is confirmed. Thank you for booking.</div>
        
        <div class="pnr-section">
            PNR(s): <span><?php echo htmlspecialchars(implode(' & ', $pnr_array)); ?></span>
        </div>

        <?php foreach ($bookings as $index => $booking): 
            $journey_label = ($index === 0) ? 'Outbound Journey' : 'Return Journey (Optional)';
        ?>
            <div class="booking-card">
                <h3><?php echo $journey_label; ?> (PNR: <?php echo htmlspecialchars($booking['pnr_number']); ?>)</h3>

                <div class="journey-details">
                    <div>
                        <strong>Train:</strong> <?php echo htmlspecialchars("{$booking['train_no']} - {$booking['train_name']}"); ?>
                    </div>
                    <div>
                        <strong>Route:</strong> <?php echo htmlspecialchars("{$booking['source_code']} to {$booking['dest_code']}"); ?>
                    </div>
                    <div>
                        <strong>Date:</strong> <?php echo htmlspecialchars(date('D, d M Y', strtotime($booking['journey_date']))); ?>
                    </div>
                    <div>
                        <strong>Duration:</strong> <?php echo htmlspecialchars($booking['duration']); ?>
                    </div>
                    <div>
                        <strong>Class:</strong> <?php echo htmlspecialchars($booking['class_booked']); ?>
                    </div>
                    <div>
                        <strong>Quota:</strong> <?php echo htmlspecialchars($booking['quota_name']); ?>
                    </div>
                </div>

                <h4>Passenger Details</h4>
                <table>
                    <thead>
                        <tr>
                            <th>S.No</th>
                            <th>Name</th>
                            <th>Age/Gender</th>
                            <th>Berth Pref.</th>
                            <th>Status/Seat</th>
                            <th>Fare Paid (Per Person)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $current_pax = $passengers[$booking['booking_id']] ?? [];
                        foreach ($current_pax as $i => $pax): 
                        ?>
                            <tr>
                                <td><?php echo $i + 1; ?></td>
                                <td><?php echo htmlspecialchars($pax['full_name']); ?></td>
                                <td><?php echo htmlspecialchars("{$pax['age']}/{$pax['gender']}"); ?></td>
                                <td><?php echo htmlspecialchars($pax['berth_preference']); ?></td>
                                <td><strong>CNF</strong> (<?php echo htmlspecialchars($pax['seat_number'] ?: 'Awaiting Allocation'); ?>)</td>
                                <td>₹<?php echo number_format($pax['fare_paid'], 2); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div style="text-align: right; font-weight: bold; margin-top: 10px;">
                    Booking Total: ₹<?php echo number_format($booking['final_fare'], 2); ?>
                </div>
            </div>
        <?php endforeach; ?>

        <div class="fare-details">
            <strong>Total Transaction Fare Paid: ₹<?php echo number_format($total_fare_paid, 2); ?></strong>
        </div>

        <div class="action-buttons">
            <a href="generate_pdf.php?pnr=<?php echo urlencode($pnr_list_str); ?>" class="btn btn-pdf">
                Download PDF
            </a>
            
            <button onclick="window.print()" class="btn">
                Print Ticket
            </button>
            
            <a href="manage_bookings.php" class="btn">View Bookings</a>
        </div>
        
    </div>
</body>
</html>