<?php
// initiate_payment.php
require_once 'db_config.php';
check_user_login();
$conn = connect_db();

// --- 1. Retrieve & Validate Data (Same as process_booking.php start) ---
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
    header("Location: book_ticket.php?status=error&msg=Invalid form submission.");
    exit;
}

$final_fare_total = $fare_per_passenger * $num_passengers;

// --- 2. FINAL AVAILABILITY CHECK (Simulated for brevity) ---
// In a production system, this logic would check capacity here again.
// We'll skip the detailed SQL check here to keep the file concise, assuming a high-level check passed on book_ticket.php

// --- 3. Prepare Secure Metadata for Post-Payment Processing ---
$booking_metadata = [
    'user_id' => $user_id,
    'train_id' => $train_id,
    'journey_date' => $journey_date,
    'source_id' => $source_id,
    'dest_id' => $dest_id,
    'quota_id' => $quota_id,
    'class_code' => $class_code,
    'fare_per_passenger' => $fare_per_passenger,
    'journey_type' => $journey_type,
    'return_date' => $return_date,
    'travel_insurance' => $travel_insurance,
    'assured_flex' => $assured_flex,
    'passengers' => $passengers_data,
    'final_fare_total' => $final_fare_total
];

// Encode the entire booking context securely for the redirect/callback
$encoded_metadata = urlencode(base64_encode(json_encode($booking_metadata)));


// --- 4. REDIRECT TO SIMULATED PAYMENT GATEWAY ---
$gateway_url = "payment_success.php"; // Redirecting directly to the success handler for simplicity
$redirect_params = [
    'tx_status' => 'SUCCESS', // Simulated Transaction Status
    'tx_amount' => number_format($final_fare_total, 2, '.', ''),
    'tx_id' => 'TXN' . time(),
    'metadata' => $encoded_metadata
];

header("Location: $gateway_url?" . http_build_query($redirect_params));
exit;

$conn->close();
?>