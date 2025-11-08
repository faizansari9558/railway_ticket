<?php
// process_booking.php
require_once 'db_config.php'; 
check_user_login();
$conn = connect_db();

// --- START HELPER FUNCTIONS (MOVED TO TOP TO PREVENT FATAL ERROR) ---

/**
 * Generates a unique 10-digit PNR number.
 */
function generate_pnr($conn) {
    do {
        // Generate a 10-digit random number
        $pnr = mt_rand(1000000000, 9999999999);
        $check = $conn->query("SELECT pnr_number FROM bookings WHERE pnr_number = '{$pnr}'");
    } while ($check->num_rows > 0);
    return (string)$pnr;
}

/**
 * Displays the result page with the requested style.
 */
function display_result($title, $message, $type, $details = []) {
    // User data fetch is simplified for error page display
    // We rely directly on $_SESSION for user_id display to keep the helper fast
    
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


// --- START MAIN LOGIC ---

// --- 1. Retrieve Data from POST and Session ---
$user_id = $_SESSION['user_id'];
$train_id = (int)($_POST['train_id'] ?? 0);
$journey_date = trim($_POST['journey_date'] ?? '');
$source_id = (int)($_POST['source_id'] ?? 0);
$dest_id = (int)($_POST['dest_id'] ?? 0);
$quota_id = (int)($_POST['quota_id'] ?? 0);
$class_code = trim($_POST['class_code'] ?? '');
$fare_per_passenger = (float)($_POST['fare_per_passenger'] ?? 0);
$num_passengers = (int)($_POST['num_passengers'] ?? 0);
$journey_type = trim($_POST['journey_type'] ?? 'Single');
$return_date = trim($_POST['return_date'] ?? NULL);
$travel_insurance = isset($_POST['travel_insurance']) ? 1 : 0;
$assured_flex = isset($_POST['assured_flex']) ? 1 : 0;
$passengers_data = $_POST['passenger'] ?? [];

// Basic Validation
if ($train_id === 0 || $journey_date === '' || $num_passengers === 0 || $fare_per_passenger <= 0 || count($passengers_data) !== $num_passengers) {
    display_result("Error", "Invalid data submitted. Please try booking again. [Code: P01]", "error");
    $conn->close();
    exit;
}

$final_fare_total = $fare_per_passenger * $num_passengers;

// --- 2. FINAL AVAILABILITY CHECK ---

$capacity_sql = "
    SELECT (ct.capacity * SUM(tc.num_coaches)) AS total_capacity
    FROM train_coaches tc
    JOIN coach_types ct ON ct.coach_type_id = tc.coach_type_id
    WHERE tc.train_id = ? AND ct.class_code = ?
    GROUP BY ct.capacity
";
$stmt_cap = $conn->prepare($capacity_sql);
$stmt_cap->bind_param("is", $train_id, $class_code);
$stmt_cap->execute();
$total_capacity = (int)($stmt_cap->get_result()->fetch_assoc()['total_capacity'] ?? 0);
$stmt_cap->close();

$booked_sql = "
    SELECT COUNT(p.passenger_id) AS booked_count
    FROM bookings b
    JOIN passengers p ON p.booking_id = b.booking_id
    WHERE b.train_id = ? AND b.journey_date = ? AND b.class_booked = ? AND b.status = 'Confirmed'
";
$stmt_booked = $conn->prepare($booked_sql);
$stmt_booked->bind_param("iss", $train_id, $journey_date, $class_code);
$stmt_booked->execute();
$booked_count = (int)($stmt_booked->get_result()->fetch_assoc()['booked_count'] ?? 0);
$stmt_booked->close();

$remaining_seats = $total_capacity - $booked_count;

if ($remaining_seats < $num_passengers) {
    display_result("Booking Failed", "Insufficient seats available. Only {$remaining_seats} seats remaining. [Code: P03]", "error");
    $conn->close();
    exit;
}


// --- 3. Start Transaction and Insert Data ---

$payment_successful = true; 
if (!$payment_successful) {
    display_result("Payment Failed", "The payment could not be processed. [Code: P04]", "error");
    $conn->close();
    exit;
}

$conn->begin_transaction();
$pnr_number = generate_pnr($conn); // <--- CALL NOW WORKS
$status = 'Confirmed'; 
$successful_pnr_numbers = [$pnr_number]; 

try {
    // --- 3a. Insert into bookings table ---
    $booking_sql = "
        INSERT INTO bookings 
        (user_id, pnr_number, train_id, journey_date, journey_type, return_date, class_booked, quota_booked_id, status, travel_insurance, assured_flex, final_fare)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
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

    // --- 3b. Insert into passengers table ---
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
    
    // --- 3c. Update user monthly booking count ---
    $user_update_sql = "UPDATE users SET bookings_this_month = bookings_this_month + 1 WHERE user_id = ?";
    $stmt_user = $conn->prepare($user_update_sql);
    $stmt_user->bind_param("i", $user_id);
    if (!$stmt_user->execute()) {
        throw new Exception("User update failed: " . $stmt_user->error);
    }
    $stmt_user->close();


    // --- 4. Commit Transaction and Redirect to Confirmation ---
    $conn->commit();
    $pnr_redirect = implode(',', $successful_pnr_numbers);
    header("Location: confirmation.php?pnr={$pnr_redirect}&fare={$final_fare_total}");
    exit;

} catch (Exception $e) {
    // --- 5. Rollback on Error ---
    $conn->rollback();
    error_log("Booking failed: " . $e->getMessage());
    display_result("Booking Failed", "A system error occurred. Please contact support. Error: " . substr($e->getMessage(), 0, 50) . "...", "error");
    $conn->close();
    exit;
}