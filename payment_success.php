<?php
// payment_success.php
require_once 'db_config.php'; 
check_user_login();
$conn = connect_db();

// --- START HELPER FUNCTIONS (Moved to top to prevent Fatal Error) ---

/**
 * Generates a unique 10-digit PNR number.
 */
function generate_pnr($conn) {
    do {
        $pnr = mt_rand(1000000000, 9999999999);
        $check = $conn->query("SELECT pnr_number FROM bookings WHERE pnr_number = '{$pnr}'");
    } while ($check->num_rows > 0);
    return (string)$pnr;
}

/**
 * Displays the result page with the requested style.
 */
function display_result($title, $message, $type) {
    // User data is retrieved via session for simplicity
    
    $color_map = [
        'success' => ['bg' => '#d4edda', 'text' => '#155724', 'border' => '#c3e6cb'],
        'error'   => ['bg' => '#f8d7da', 'text' => '#721c24', 'border' => '#f5c6cb']
    ];
    $style = $color_map[$type] ?? $color_map['error'];
    
    // Start HTML Output
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?php echo htmlspecialchars($title); ?> - Railway Reservation</title>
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
            .container { max-width: 800px; margin: 2rem auto; padding: 2rem; background: #fff; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); text-align: center;}
            
            .result-box { 
                background: <?php echo $style['bg']; ?>; 
                color: <?php echo $style['text']; ?>; 
                padding: 25px; 
                border: 1px solid <?php echo $style['border']; ?>; 
                border-radius: 8px; 
                margin-bottom: 30px; 
            }
            .result-box h2 { color: <?php echo $style['text']; ?>; margin-top: 0; font-size: 2em; }
            .btn-link { 
                background-color: #007bff; 
                color: white; 
                padding: 12px 25px; 
                border: none; 
                border-radius: 4px; 
                cursor: pointer; 
                font-size: 1.1rem; 
                text-decoration: none;
                display: inline-block;
                margin: 10px 10px;
            }
            .btn-link:hover { background-color: #0056b3; }
        </style>
    </head>
    <body>
        <div class="header">
            <h1>Online Railway Ticket Reservation</h1>
            <div class="user-info">
                Logged in as: <strong><?php echo htmlspecialchars($_SESSION['user_id'] ?? 'User'); ?></strong> | 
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
            <div class="result-box">
                <h2><?php echo htmlspecialchars($title); ?></h2>
                <p style="font-size: 1.2em;"><?php echo htmlspecialchars($message); ?></p>
            </div>
            
            <a href="search_trains.php" class="btn-link" style="background-color: #28a745;">Try New Search</a>
        </div>
    </body>
    </html>
    <?php
}
// --- END HELPER FUNCTIONS ---


// --- 1. Verify and Decode Data ---

$tx_status = $_GET['tx_status'] ?? 'FAILURE'; // Get simulated status
$tx_amount = (float)($_GET['tx_amount'] ?? 0);
$encoded_metadata = $_GET['metadata'] ?? ''; 

if ($tx_status !== 'SUCCESS' || $encoded_metadata === '') {
    display_result("Payment Failed", "Transaction status: " . htmlspecialchars($tx_status) . ". Booking metadata missing.", "error");
    $conn->close();
    exit;
}

// 2. Decode the booking data and perform sanity checks
$booking_data = json_decode(base64_decode(urldecode($encoded_metadata)), true);

// --- CORRECTION FOR FLOAT COMPARISON (TX03) ---
$expected_fare = number_format($booking_data['final_fare_total'] ?? 0, 2, '.', '');
$received_fare = number_format($tx_amount, 2, '.', '');

if (!isset($booking_data['user_id']) || $expected_fare !== $received_fare) {
    display_result("Error", "Security check failed: Amount mismatch or invalid data. [Code: TX03]", "error");
    $conn->close();
    exit;
}
// --- END CORRECTION ---

// 3. Start Secure Transaction and Finalize Booking
$conn->begin_transaction();
$pnr_number = generate_pnr($conn); 
$status = 'Confirmed'; 

try {
    // Extract variables from decoded data
    $user_id = $booking_data['user_id'];
    $train_id = $booking_data['train_id'];
    $journey_date = $booking_data['journey_date'];
    $source_id = $booking_data['source_id']; 
    $dest_id = $booking_data['dest_id'];
    $quota_id = $booking_data['quota_id'];
    $class_code = $booking_data['class_code'];
    $fare_per_passenger = $booking_data['fare_per_passenger'];
    $final_fare_total = $booking_data['final_fare_total'];
    $journey_type = $booking_data['journey_type'];
    $return_date = $booking_data['return_date'];
    $travel_insurance = $booking_data['travel_insurance'];
    $assured_flex = $booking_data['assured_flex'];
    $passengers_data = $booking_data['passengers'];
    
    // --- Database INSERT LOGIC ---
    
    // (A) Insert into bookings table
    $booking_sql = "
        INSERT INTO bookings 
        (user_id, pnr_number, train_id, journey_date, journey_type, return_date, class_booked, quota_booked_id, status, travel_insurance, assured_flex, final_fare, payment_method)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'UPI')
    ";
    $stmt_book = $conn->prepare($booking_sql);
    $stmt_book->bind_param(
        "isissisididd", 
        $user_id, $pnr_number, $train_id, $journey_date, $journey_type, $return_date, 
        $class_code, $quota_id, $status, $travel_insurance, $assured_flex, $final_fare_total
    );
    if (!$stmt_book->execute()) {
        throw new Exception("Booking insertion failed: " . $stmt_book->error);
    }
    $booking_id = $conn->insert_id;
    $stmt_book->close();

    // (B) Insert into passengers table
    $passenger_sql = "
        INSERT INTO passengers 
        (booking_id, full_name, age, gender, quota_used_id, fare_paid, berth_preference, seat_number) 
        VALUES (?, ?, ?, ?, ?, ?, ?, 'CNF')
    ";
    $stmt_pass = $conn->prepare($passenger_sql);

    foreach ($passengers_data as $p) {
        $name = trim($p['name']);
        $age = (int)$p['age'];
        $gender = trim($p['gender']);
        $berth_preference = trim($p['berth_preference'] ?? 'Any');
        
        $stmt_pass->bind_param(
            "isisids", 
            $booking_id, $name, $age, $gender, $quota_id, $fare_per_passenger, $berth_preference
        );
        if (!$stmt_pass->execute()) {
            throw new Exception("Passenger insertion failed: " . $stmt_pass->error);
        }
    }
    $stmt_pass->close();
    
    // (C) Update user monthly booking count
    $user_update_sql = "UPDATE users SET bookings_this_month = bookings_this_month + 1 WHERE user_id = ?";
    $stmt_user = $conn->prepare($user_update_sql);
    $stmt_user->bind_param("i", $user_id);
    $stmt_user->execute();
    $stmt_user->close();

    // 4. Commit Transaction and Redirect to Confirmation
    $conn->commit();
    header("Location: confirmation.php?pnr={$pnr_number}&fare={$final_fare_total}");
    exit;

} catch (Exception $e) {
    // 5. Rollback on Error
    $conn->rollback();
    error_log("Finalization failed: " . $e->getMessage());
    display_result("Booking Failed", "Payment received but database error occurred. Refund will be processed. [Code: TX04]", "error");
}

$conn->close();