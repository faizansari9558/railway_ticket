<?php
// cancel_ticket.php
require_once 'db_config.php';
check_user_login();

$conn = connect_db();
$user_pk_id = $_SESSION['user_id'];
$booking_id = (int)($_GET['id'] ?? 0);

if ($booking_id === 0) {
    header("Location: manage_bookings.php?status=error&msg=Invalid booking ID.");
    exit;
}

// Start transaction to ensure atomicity
$conn->begin_transaction();

try {
    // 1. Fetch booking details AND lock the row for update (using the train's main source stop time as the best estimate)
    $stmt = $conn->prepare("
        SELECT 
            b.*, 
            ts.departure_time
        FROM bookings b
        JOIN trains t ON b.train_id = t.train_id
        -- Joining to the train's starting stop's departure time for the most restrictive cancellation window.
        JOIN train_stops ts ON ts.train_id = b.train_id AND ts.stop_order = (
            SELECT MIN(ts2.stop_order) 
            FROM train_stops ts2 
            WHERE ts2.train_id = b.train_id 
        )
        WHERE b.booking_id = ? AND b.user_id = ? FOR UPDATE
    ");
    $stmt->bind_param("ii", $booking_id, $user_pk_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        throw new Exception("Booking not found or does not belong to you.");
    }
    
    $booking = $result->fetch_assoc();
    $stmt->close();
    
    // 2. Check status and timing
    if ($booking['status'] == 'Cancelled') {
        throw new Exception("This ticket is already cancelled.");
    }
    
    // Combine date and departure time for precise journey start timestamp
    $journey_start_datetime = $booking['journey_date'] . ' ' . $booking['departure_time'];
    $journey_timestamp = strtotime($journey_start_datetime);
    $current_timestamp = time();
    
    // Check if journey date is in the past
    if ($journey_timestamp < $current_timestamp) {
        throw new Exception("Cannot cancel a past journey. Journey started at " . date('Y-m-d H:i:s', $journey_timestamp));
    }
    
    // 3. Calculate Refund based on your rules (from terms_conditions)
    $total_fare = (float)$booking['final_fare'];
    $refund_amount = 0.00;
    $cancellation_fee = $total_fare; 
    $hours_before_journey = ($journey_timestamp - $current_timestamp) / 3600;

    if ($booking['assured_flex'] == 1) {
        // Rule: If Assured Flex is purchased, full payment is refunded.
        $refund_amount = $total_fare;
        $cancellation_fee = 0; 
    } elseif ($hours_before_journey > 24) {
        // Rule: 70% Refund if cancellation is Before 24 Hours.
        $refund_amount = round($total_fare * 0.70, 2);
        $cancellation_fee = $total_fare - $refund_amount;
    } elseif ($hours_before_journey > 4) {
        // Rule: 50% Refund if cancellation is Before 4 Hours.
        $refund_amount = round($total_fare * 0.50, 2);
        $cancellation_fee = $total_fare - $refund_amount;
    } else {
        // Rule: No refund otherwise (within 4 hours).
        $refund_amount = 0.00;
        $cancellation_fee = $total_fare;
    }

    // 4. Update booking status
    $stmt_update = $conn->prepare("UPDATE bookings SET status = 'Cancelled' WHERE booking_id = ?");
    $stmt_update->bind_param("i", $booking_id);
    $stmt_update->execute();
    $stmt_update->close();
    
    // 5. Log this cancellation in the cancellation_history table
    $stmt_log = $conn->prepare("INSERT INTO cancellation_history (booking_id, refund_amount, cancellation_fee) VALUES (?, ?, ?)");
    $stmt_log->bind_param("idd", $booking_id, $refund_amount, $cancellation_fee);
    $stmt_log->execute();
    $stmt_log->close();
    
    // 6. Decrement user's booking count for the month
    $conn->query("UPDATE users SET bookings_this_month = bookings_this_month - 1 WHERE user_id = $user_pk_id AND bookings_this_month > 0");

    // Commit transaction
    $conn->commit();
    
    // Redirect with success message
    header("Location: manage_bookings.php?status=cancelled&refund=" . number_format($refund_amount, 2));
    exit;

} catch (Exception $e) {
    // Rollback on any error
    $conn->rollback();
    error_log("Cancellation failed for booking ID $booking_id: " . $e->getMessage());
    header("Location: manage_bookings.php?status=error&msg=" . urlencode($e->getMessage()));
    exit;
} finally {
    if (isset($conn) && $conn) {
        $conn->close();
    }
}
?>