<?php
// generate_pdf.php
require_once 'db_config.php';
check_user_login();
$conn = connect_db();

// IMPORTANT: You MUST include your PDF library here.
// Example: require_once('vendor/autoload.php'); // If using Composer for mPDF
// Example: require_once('tcpdf/tcpdf.php');     // If using TCPDF

$user_id = $_SESSION['user_id'];
$pnr_list_str = trim($_GET['pnr'] ?? ''); 

if (empty($pnr_list_str)) {
    die("Error: No PNR provided for PDF generation.");
}

// Prepare PNRs for SQL IN clause
$pnr_array = explode(',', $pnr_list_str);
$placeholders = implode(',', array_fill(0, count($pnr_array), '?'));
$type_string = str_repeat('s', count($pnr_array));

$bookings = [];
$booking_ids = [];

// --- 1. Fetch Booking Details based on PNRs ---
// This SQL fetches all necessary trip data for the PDF receipt.
$sql_bookings = "
    SELECT 
        b.booking_id, b.pnr_number, b.journey_date, b.journey_type, b.return_date, b.final_fare, b.class_booked,
        b.booking_time, b.travel_insurance, b.assured_flex,
        t.train_no, t.train_name, t.duration,
        s_src.station_code AS source_code, s_src.station_name AS source_name, 
        s_dest.station_code AS dest_code, s_dest.station_name AS dest_name,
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
    die("Error: Booking details not found or do not belong to you.");
}
while ($row = $booking_results->fetch_assoc()) {
    $bookings[] = $row;
    $booking_ids[] = $row['booking_id'];
}
$stmt->close();

// --- 2. Fetch Passenger Details for ALL Bookings ---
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
    // Group passengers by their booking_id
    $passengers[$row['booking_id']][] = $row;
}
$stmt_pax->close();
$conn->close();

// --- 3. Generate HTML Content for PDF ---
ob_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Railway Ticket - PNR: <?php echo htmlspecialchars($pnr_list_str); ?></title>
    <style>
        body { font-family: sans-serif; font-size: 10pt; }
        .header { background-color: #007bff; color: white; padding: 10px; text-align: center; margin-bottom: 20px; }
        .header h1 { margin: 0; font-size: 16pt; }
        .pnr-box { border: 2px solid #dc3545; padding: 10px; margin-bottom: 15px; text-align: center; font-size: 14pt; font-weight: bold; background-color: #fff3cd; }
        .section-title { font-size: 12pt; color: #343a40; border-bottom: 1px solid #ccc; padding-bottom: 5px; margin-top: 15px; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 15px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f0f0f0; }
        .fare-total { text-align: right; font-size: 11pt; font-weight: bold; padding-top: 10px; border-top: 2px solid #333; }
        .details-grid { display: block; margin-bottom: 10px; }
        .details-grid div { float: left; width: 33%; }
    </style>
</head>
<body>

    <div class="header">
        <h1>E-Ticket Confirmation - Indian Railway</h1>
        <p>Booked on: <?php echo date('Y-m-d H:i:s'); ?></p>
    </div>

    <div class="pnr-box">
        PNR(s): <?php echo htmlspecialchars($pnr_list_str); ?>
    </div>
    
    <?php 
    $grand_total = 0;
    foreach ($bookings as $index => $booking): 
        $journey_label = ($index === 0) ? 'OUTBOUND JOURNEY' : 'RETURN JOURNEY';
        $grand_total += $booking['final_fare'];
    ?>
    
    <div style="page-break-inside: avoid;">
        <div class="section-title"><?php echo $journey_label; ?></div>

        <table>
            <tr>
                <th>Train No/Name</th>
                <th>Journey Date</th>
                <th>Departure Time</th>
                <th>Arrival Time</th>
                <th>Duration</th>
            </tr>
            <tr>
                <td><?php echo htmlspecialchars("{$booking['train_no']} - {$booking['train_name']}"); ?></td>
                <td><?php echo htmlspecialchars($booking['journey_date']); ?></td>
                <td><?php echo htmlspecialchars($booking['departure_time']); ?></td>
                <td><?php echo htmlspecialchars($booking['arrival_time']); ?></td>
                <td><?php echo htmlspecialchars($booking['duration']); ?></td>
            </tr>
        </table>
        
        <table>
            <tr>
                <th>Route</th>
                <th>Class</th>
                <th>Quota</th>
                <th>Status</th>
                <th>Options</th>
            </tr>
            <tr>
                <td><?php echo htmlspecialchars("{$booking['source_name']} ({$booking['source_code']}) to {$booking['dest_name']} ({$booking['dest_code']})"); ?></td>
                <td><?php echo htmlspecialchars($booking['class_booked']); ?></td>
                <td><?php echo htmlspecialchars($booking['quota_name']); ?></td>
                <td>Confirmed</td>
                <td>Insurance: <?php echo ($booking['travel_insurance'] ? 'Yes' : 'No'); ?>, Flex: <?php echo ($booking['assured_flex'] ? 'Yes' : 'No'); ?></td>
            </tr>
        </table>

        <div class="section-title">Passengers (PNR: <?php echo htmlspecialchars($booking['pnr_number']); ?>)</div>
        <table>
            <thead>
                <tr>
                    <th>S.No</th>
                    <th>Name</th>
                    <th>Age/Gender</th>
                    <th>Berth Preference</th>
                    <th>Seat No.</th>
                    <th>Fare Paid</th>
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
                        <td><?php echo htmlspecialchars($pax['seat_number'] ?: 'CNF/Allocated'); ?></td>
                        <td>₹<?php echo number_format($pax['fare_paid'], 2); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <div style="text-align: right; margin-bottom: 20px;">
             **Booking Total: ₹<?php echo number_format($booking['final_fare'], 2); ?>**
        </div>
    </div>
    <?php endforeach; ?>

    <div class="fare-total">
        GRAND TOTAL PAID: ₹<?php echo number_format($grand_total, 2); ?>
    </div>

</body>
</html>
<?php
$html_content = ob_get_clean();
// --- 4. TCPDF/mPDF Execution (PLACEHOLDER) ---

/*
// Example using TCPDF:
$pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
// Set document information
$pdf->SetCreator(PDF_CREATOR);
$pdf->SetTitle('E-Ticket - PNR ' . $pnr_list_str);
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetAutoPageBreak(TRUE, 10);
$pdf->AddPage();
$pdf->writeHTML($html_content, true, false, true, false, '');

// Close and output PDF document
$pdf->Output('E-Ticket_' . $pnr_list_str . '.pdf', 'D'); // 'D' forces download
*/

// For pure HTML output for testing:
echo $html_content; 

exit;
?>