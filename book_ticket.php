<?php
// book_ticket.php
require_once 'db_config.php';
check_user_login(); // Ensure the user is logged in
$conn = connect_db();

// 1. Get and Validate Booking Parameters from URL
$train_id     = (int)($_GET['train_id'] ?? 0);
$journey_date = trim($_GET['journey_date'] ?? '');
$source_id    = (int)($_GET['source_id'] ?? 0);
$dest_id      = (int)($_GET['dest_id'] ?? 0);
$quota_id     = (int)($_GET['quota_id'] ?? 0);
$class_code   = trim($_GET['class_code'] ?? '');
$final_fare   = (float)($_GET['final_fare'] ?? 0); 
$journey_type = trim($_GET['journey_type'] ?? 'Single');
$return_date  = trim($_GET['return_date'] ?? '');

if ($train_id === 0 || $source_id === 0 || $dest_id === 0 || $journey_date === '' || $class_code === '') {
    die('<div class="error-msg">Invalid booking request parameters. Please return to the search page.</div>');
}

// 2. Fetch Detailed Trip and Fare Information
$trip = [];
$sql = "
    SELECT
        t.train_no, t.train_name, t.total_km, t.duration, tt.is_superfast,
        s_src.station_name AS source_name, s_src.station_code AS source_code,
        s_dest.station_name AS dest_name, s_dest.station_code AS dest_code,
        fr.class_name,
        ts_src.departure_time,
        ts_dest.arrival_time,
        (ts_dest.distance_km - ts_src.distance_km) AS journey_distance
    FROM trains t
    JOIN train_stops ts_src ON t.train_id = ts_src.train_id
    JOIN train_stops ts_dest ON t.train_id = ts_dest.train_id
    JOIN stations s_src ON s_src.station_id = ?      /* 1st ? */
    JOIN stations s_dest ON s_dest.station_id = ?    /* 2nd ? */
    JOIN fare_rules fr ON fr.class_code = ?          /* 3rd ? */
    JOIN train_types tt ON tt.type_id = t.train_type_id
    WHERE 
        t.train_id = ? AND                           /* 4th ? */
        ts_src.stop_name = s_src.station_name AND 
        ts_dest.stop_name = s_dest.station_name AND
        ts_src.stop_order < ts_dest.stop_order
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("iisi", $source_id, $dest_id, $class_code, $train_id); 

$stmt->execute();
$trip = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$trip) {
    die('<div class="error-msg">Could not find trip details.</div>');
}

// --- Calculate Accurate Arrival Date and Time ---
$departure_datetime_str = $journey_date . ' ' . $trip['departure_time'];
try {
    $duration_str = str_replace(' min', 'M', str_replace('h ', 'H', trim($trip['duration'])));
    $duration_interval = 'PT' . $duration_str; 
    
    $arrival_dt_obj = new DateTime($departure_datetime_str);
    $arrival_dt_obj->add(new DateInterval($duration_interval));

    $calculated_arrival_date = $arrival_dt_obj->format('D, d M Y');
    $calculated_arrival_time = $arrival_dt_obj->format('H:i:s');
} catch (Exception $e) {
    $calculated_arrival_date = 'N/A';
    $calculated_arrival_time = 'N/A';
}
// ----------------------------------------------------------------

// Fetch Quota Name
$quota_name = 'General';
if ($quota_id > 0) {
    $s_q = $conn->prepare("SELECT quota_name FROM quota_fares WHERE id = ?");
    $s_q->bind_param("i", $quota_id);
    $s_q->execute();
    $quota_name = $s_q->get_result()->fetch_assoc()['quota_name'] ?? 'General';
    $s_q->close();
}


// 3. **CRITICAL LOGIC: Calculate Availability**
$availability = [];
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
$class_capacity = $stmt_cap->get_result()->fetch_assoc();
$stmt_cap->close();

if (!$class_capacity) {
    $availability = ['status' => 'Not Available', 'remaining' => 0];
} else {
    $total_seats = (int)$class_capacity['total_capacity'];

    $booked_sql = "
        SELECT COUNT(p.passenger_id) AS booked_count
        FROM bookings b
        JOIN passengers p ON p.booking_id = b.booking_id
        WHERE b.train_id = ? 
        AND b.journey_date = ? 
        AND b.class_booked = ? 
        AND b.status = 'Confirmed'
    ";
    
    $stmt_booked = $conn->prepare($booked_sql);
    $stmt_booked->bind_param("iss", $train_id, $journey_date, $class_code);
    $stmt_booked->execute();
    $booked_count = (int)($stmt_booked->get_result()->fetch_assoc()['booked_count'] ?? 0);
    $stmt_booked->close();

    $remaining_seats = $total_seats - $booked_count;
    
    $availability = [
        'status' => $remaining_seats > 0 ? 'Available' : 'Waitlist',
        'remaining' => max(0, $remaining_seats)
    ];
}


// 4. Fetch Berth Preferences for the form (for dynamic passenger forms)
$berth_preferences = $conn->query("
    SELECT COLUMN_TYPE 
    FROM INFORMATION_SCHEMA.COLUMNS 
    WHERE TABLE_NAME = 'passengers' AND COLUMN_NAME = 'berth_preference'
")->fetch_assoc();
preg_match_all("/'([^']+)'/", $berth_preferences['COLUMN_TYPE'], $matches);
$berth_options = $matches[1];

// Fetch User Data for Header
$user_pk_id = $_SESSION['user_id'];
$user_data = ['user_id' => 'User']; 
$stmt_user = $conn->prepare("SELECT user_id, full_name, user_type FROM users WHERE user_id = ?"); 
$stmt_user->bind_param("i", $user_pk_id);
$stmt_user->execute();
$user_data = $stmt_user->get_result()->fetch_assoc() ?: $user_data;
$stmt_user->close();

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Ticket: <?php echo htmlspecialchars($trip['train_no']); ?></title>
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
        
        /* Trip Details & Form Styles */
        h2, h3 { color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; margin-bottom: 20px; }
        .trip-summary { display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; background: #e9f0ff; padding: 15px; border-radius: 6px; margin-bottom: 20px; border: 1px solid #cce0ff; }
        .summary-item strong { display: block; color: #555; font-size: 0.9em; margin-bottom: 3px; }
        .summary-item span { font-size: 1.1em; font-weight: bold; color: #007bff; }
        .fare-box { background: #d4edda; color: #155724; padding: 15px; border-radius: 6px; margin-bottom: 20px; border: 1px solid #c3e6cb; font-size: 1.2em; font-weight: bold; text-align: center; }
        .passenger-form-group { margin-bottom: 25px; border: 1px solid #ddd; padding: 15px; border-radius: 6px; }
        .passenger-form-group h4 { margin-top: 0; color: #007bff; }
        .form-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; margin-bottom: 10px; }
        .form-row label { display: block; margin-bottom: 5px; font-weight: bold; color: #555; }
        .form-row input, .form-row select { width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; }
        #add-passenger { background-color: #ffc107; color: #333; padding: 8px 15px; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; margin-bottom: 15px; }
        .btn-submit { background-color: #28a745; color: white; padding: 12px 20px; border: none; border-radius: 4px; cursor: pointer; font-size: 1.1em; font-weight: bold; width: 100%; }
        .availability-box { padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin-bottom: 20px; }
        .available { background: #d4edda; color: #155724; }
        .waitlist { background: #fff3cd; color: #856404; }
        .not-available { background: #f8d7da; color: #721c24; }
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
        <h2>Confirm & Book: <?php echo htmlspecialchars($trip['train_no'] . ' - ' . $trip['train_name']); ?></h2>
        <div class="trip-summary">
            <div class="summary-item">
                <strong>Route:</strong>
                <span><?php echo htmlspecialchars($trip['source_code'] . ' to ' . $trip['dest_code']); ?></span>
            </div>
            <div class="summary-item">
                <strong>Date & Departure:</strong>
                <span><?php echo htmlspecialchars(date('D, d M Y', strtotime($journey_date)) . ' @ ' . $trip['departure_time']); ?></span>
            </div>
            <div class="summary-item">
                <strong>Class & Quota:</strong>
                <span><?php echo htmlspecialchars($trip['class_name'] . ' (' . $class_code . ') | ' . $quota_name); ?></span>
            </div>
            <div class="summary-item">
                <strong>Arrival Date & Time:</strong>
                <span><?php echo htmlspecialchars($calculated_arrival_date . ' @ ' . $calculated_arrival_time); ?></span>
            </div>
        </div>

        <div class="fare-box">
            Fare per Passenger (incl. Tax/Charges/Quota): ₹<?php echo number_format($final_fare, 2); ?>
        </div>

        <div class="availability-box <?php echo strtolower($availability['status']); ?>">
            <?php 
                echo 'Availability: ' . htmlspecialchars($availability['status']) . ' | ';
                if ($availability['status'] === 'Available') {
                    echo 'Remaining Seats: ' . $availability['remaining'];
                } else {
                    echo 'Total Seats: ' . ($class_capacity['total_capacity'] ?? 'N/A');
                }
            ?>
        </div>

        <h3>Passenger Details (Max 6)</h3>
        <form id="booking-form" action="initiate_payment.php" method="POST"> 
            <input type="hidden" name="train_id" value="<?php echo $train_id; ?>">
            <input type="hidden" name="journey_date" value="<?php echo $journey_date; ?>">
            <input type="hidden" name="source_id" value="<?php echo $source_id; ?>">
            <input type="hidden" name="dest_id" value="<?php echo $dest_id; ?>">
            <input type="hidden" name="quota_id" value="<?php echo $quota_id; ?>">
            <input type="hidden" name="class_code" value="<?php echo $class_code; ?>">
            <input type="hidden" name="fare_per_passenger" id="fare_per_passenger" value="<?php echo number_format($final_fare, 2, '.', ''); ?>">
            <input type="hidden" name="num_passengers" id="num_passengers" value="1">
            <input type="hidden" name="journey_type" value="<?php echo htmlspecialchars($journey_type); ?>">
            <input type="hidden" name="return_date" value="<?php echo htmlspecialchars($return_date); ?>">


            <div id="passenger-container">
                <div class="passenger-form-group" data-passenger-id="1">
                    <h4>Passenger 1</h4>
                    <div class="form-row">
                        <div>
                            <label>Full Name</label>
                            <input type="text" name="passenger[1][name]" required>
                        </div>
                        <div>
                            <label>Age</label>
                            <input type="number" name="passenger[1][age]" min="1" max="120" required>
                        </div>
                        <div>
                            <label>Gender</label>
                            <select name="passenger[1][gender]" required>
                                <option value="Male">Male</option>
                                <option value="Female">Female</option>
                                <option value="Others">Others</option>
                            </select>
                        </div>
                        <div>
                            <label>Berth Preference</label>
                            <select name="passenger[1][berth_preference]">
                                <?php foreach ($berth_options as $berth): ?>
                                    <option value="<?php echo $berth; ?>"><?php echo htmlspecialchars($berth); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <button type="button" id="add-passenger">➕ Add Another Passenger</button>
            <p style="font-size: 1.1em; font-weight: bold;">Total Payable Amount: ₹<span id="total-fare"><?php echo number_format($final_fare, 2); ?></span></p>
            
            <div style="margin-top: 20px;">
                <label style="display:inline-block; margin-right: 20px;"><input type="checkbox" name="travel_insurance" value="1"> Opt-in for Travel Insurance</label>
                <label style="display:inline-block;"><input type="checkbox" name="assured_flex" value="1"> Opt-in for Assured Flex (Full refund on cancellation)</label>
            </div>

            <button type="submit" class="btn-submit" style="margin-top: 30px;">Proceed to Payment</button>
        </form>
    </div>

    <script>
        // JS remains unchanged
        let passengerCount = 1;
        const maxPassengers = 6;
        const container = document.getElementById('passenger-container');
        const addButton = document.getElementById('add-passenger');
        const numPassInput = document.getElementById('num_passengers');
        const farePerPassenger = parseFloat(document.getElementById('fare_per_passenger').value);
        const totalFareSpan = document.getElementById('total-fare');
        const remainingSeats = <?php echo $availability['remaining']; ?>; 

        function updateTotals() {
            totalFareSpan.textContent = (passengerCount * farePerPassenger).toFixed(2);
            numPassInput.value = passengerCount;
            
            if (passengerCount >= maxPassengers || passengerCount >= remainingSeats) {
                addButton.disabled = true;
            } else {
                addButton.disabled = false;
            }
        }
        
        function addPassenger() {
            if (passengerCount >= maxPassengers) return;
            if (passengerCount >= remainingSeats) {
                alert('Cannot add more passengers than available seats.');
                return;
            }

            passengerCount++;
            
            const newPassengerHTML = `
                <div class="passenger-form-group" data-passenger-id="${passengerCount}">
                    <h4>Passenger ${passengerCount} <span style="float:right; cursor:pointer; color: #dc3545;" onclick="removePassenger(this)">[Remove]</span></h4>
                    <div class="form-row">
                        <div>
                            <label>Full Name</label>
                            <input type="text" name="passenger[${passengerCount}][name]" required>
                        </div>
                        <div>
                            <label>Age</label>
                            <input type="number" name="passenger[${passengerCount}][age]" min="1" max="120" required>
                        </div>
                        <div>
                            <label>Gender</label>
                            <select name="passenger[${passengerCount}][gender]" required>
                                <option value="Male">Male</option>
                                <option value="Female">Female</option>
                                <option value="Others">Others</option>
                            </select>
                        </div>
                        <div>
                            <label>Berth Preference</label>
                            <select name="passenger[${passengerCount}][berth_preference]">
                                <?php foreach ($berth_options as $berth): ?>
                                    <option value="<?php echo $berth; ?>"><?php echo htmlspecialchars($berth); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            `;
            container.insertAdjacentHTML('beforeend', newPassengerHTML);
            updateTotals();
        }

        function removePassenger(removeButton) {
            if (passengerCount <= 1) return;
            
            const group = removeButton.closest('.passenger-form-group');
            group.remove();
            passengerCount--;
            
            let currentId = 1;
            document.querySelectorAll('.passenger-form-group').forEach(pGroup => {
                pGroup.querySelector('h4').innerHTML = `Passenger ${currentId} <span style="float:right; cursor:pointer; color: #dc3545;" onclick="removePassenger(this)">[Remove]</span>`;
                currentId++;
            });

            updateTotals();
        }

        addButton.addEventListener('click', addPassenger);

        updateTotals(); 
    </script>
</body>
</html>