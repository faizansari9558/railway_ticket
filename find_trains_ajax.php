<?php
// find_trains_ajax.php
require_once 'db_config.php';
check_user_login();
$conn = connect_db();

header('Content-Type: text/html; charset=UTF-8');
function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

$action = $_POST['action'] ?? '';
$quota_id = (int)($_POST['quota'] ?? 0);

// --- Load quota info ---
$quota = ['quota_name' => 'General', 'percentage' => 0];
if ($quota_id > 0) {
    $s = $conn->prepare("SELECT quota_name, percentage FROM quota_fares WHERE id = ?");
    $s->bind_param("i", $quota_id);
    $s->execute();
    $quota = $s->get_result()->fetch_assoc() ?: $quota;
    $s->close();
}
$quota_name = $quota['quota_name'];
$quota_pct  = (float)$quota['percentage'];

/**
 * Helper: render a single train with computed classes
 */
function render_train_card($train, $classes, $params, $quota_name, $quota_pct) {
    $train_id     = (int)$train['train_id'];
    $train_no     = h($train['train_no']);
    $train_name   = h($train['train_name']);
    $source_name  = h($train['source_name']); // Station Code
    $dest_name    = h($train['dest_name']);   // Station Code
    $duration     = h($train['duration']);
    $journey_date = h($params['journey_date']);
    $source_id    = (int)$params['source_id'];
    $dest_id      = (int)$params['dest_id'];
    $quota_id     = (int)$params['quota_id'];
    $journey_type = h($params['journey_type']);
    $return_date  = h($params['return_date']);

    ob_start(); ?>
    <div style="border:1px solid #e5e7eb;border-radius:8px;margin-bottom:16px;overflow:hidden;background:#fff">
        <div style="padding:12px 16px;background:#f8fafc;border-bottom:1px solid #e5e7eb">
            <strong><?php echo $train_no . ' - ' . $train_name; ?></strong> 
            <span style="float:right; color:#6b7280; font-size:0.9em;">
                <?php echo "Duration: {$duration} | Route: {$source_name} to {$dest_name}"; ?>
            </span>
        </div>
        <div style="padding:12px 16px">
            <table style="width:100%;border-collapse:collapse">
                <thead>
                    <tr style="background:#f3f4f6">
                        <th style="text-align:left;padding:8px;border:1px solid #e5e7eb">Class</th>
                        <th style="text-align:left;padding:8px;border:1px solid #e5e7eb">Base Fare</th>
                        <th style="text-align:left;padding:8px;border:1px solid #e5e7eb">With Quota (<?php echo h($quota_name); ?>)</th>
                        <th style="text-align:left;padding:8px;border:1px solid #e5e7eb">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($classes as $c):
                    $class_code = $c['class_code']; 
                    $class_name = $c['class_name'];
                    $base       = (float)$c['final_base_fare'];
                    // Apply quota percentage (discount if negative, surcharge if positive)
                    $with_quota = $base + ($base * ($quota_pct / 100));
                ?>
                    <tr>
                        <td style="padding:8px;border:1px solid #e5e7eb"><?php echo h($class_name); ?></td>
                        <td style="padding:8px;border:1px solid #e5e7eb">₹<?php echo number_format($base, 2); ?></td>
                        <td style="padding:8px;border:1px solid #e5e7eb">₹<?php echo number_format($with_quota, 2); ?></td>
                        <td style="padding:8px;border:1px solid #e5e7eb">
                            <a
                                href="book_ticket.php?train_id=<?php echo $train_id; ?>
&journey_date=<?php echo urlencode($journey_date); ?>
&source_id=<?php echo $source_id; ?>
&dest_id=<?php echo $dest_id; ?>
&quota_id=<?php echo $quota_id; ?>
&class_code=<?php echo urlencode($class_code); ?>
&final_fare=<?php echo number_format($with_quota, 2, '.', ''); ?>
&journey_type=<?php echo urlencode($journey_type); ?>
&return_date=<?php echo urlencode($return_date); ?>"
                                style="background:#2563eb;color:#fff;padding:8px 12px;border-radius:6px;text-decoration:none;display:inline-block"
                            >Book</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Helper: Calculate the FULL base fare for the specific journey (stop-to-stop).
 */
function calculate_class_fares(mysqli $conn, int $train_id, int $distance_km, int $is_superfast): array {
    // 1. Fetch Class rules and reservation fees available on this specific train
    $sql = "
        SELECT
            fr.class_code,
            fr.class_name,
            fr.min_distance_km,
            fr.base_fare_at_min_dist,
            fr.rate_per_km_after_min,
            fr.reservation_fee,
            -- Apply Superfast charge only if the train is marked as superfast
            fr.superfast_charge * ? AS actual_superfast_charge 
        FROM train_coaches tc
        JOIN coach_types ct ON ct.coach_type_id = tc.coach_type_id
        JOIN fare_rules fr ON fr.class_code = ct.class_code
        WHERE tc.train_id = ?
        GROUP BY fr.class_code, fr.class_name, fr.min_distance_km, fr.base_fare_at_min_dist, fr.rate_per_km_after_min, fr.reservation_fee, fr.superfast_charge
        ORDER BY fr.base_fare_at_min_dist ASC
    ";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $is_superfast, $train_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $classes = $res->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    $fares = [];
    foreach ($classes as $class) {
        $base_fare = (float)$class['base_fare_at_min_dist'];
        $min_dist = (int)$class['min_distance_km'];
        $rate_per_km = (float)$class['rate_per_km_after_min'];
        $reservation_fee = (float)$class['reservation_fee'];
        $superfast_charge = (float)$class['actual_superfast_charge'];

        $distance_charge = 0;
        
        // Calculate distance-based fare component
        if ($distance_km > $min_dist) {
            $distance_charge = ($distance_km - $min_dist) * $rate_per_km;
        }
        
        // Total Base Fare = Base Fare + Distance Charge + Reservation Fee + Superfast Charge
        $final_base_fare = $base_fare + $distance_charge + $reservation_fee + $superfast_charge;

        $fares[] = [
            'class_code' => $class['class_code'],
            'class_name' => $class['class_name'],
            'final_base_fare' => round($final_base_fare, 2)
        ];
    }
    return $fares;
}


// --- ACTION: search by station ---
if ($action === 'search_by_station') {
    $source_id     = (int)($_POST['source'] ?? 0);
    $dest_id       = (int)($_POST['destination'] ?? 0);
    $journey_date  = trim($_POST['journey_date'] ?? '');
    $journey_type  = trim($_POST['journey_type'] ?? 'Single');
    $return_date   = trim($_POST['return_date'] ?? '');

    if ($source_id <= 0 || $dest_id <= 0 || $journey_date === '') {
        echo '<div class="error-msg">Invalid input.</div>'; exit;
    }

    $day_abbr = date('D', strtotime($journey_date));
    $day_search = ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];
    $day_index = array_search($day_abbr, $day_search);
    $target_day = $day_search[$day_index];

    $sql = "
        SELECT 
            t.train_id, t.train_no, t.train_name, t.duration,
            ts_src.distance_km AS source_distance,
            ts_dest.distance_km AS dest_distance,
            (ts_dest.distance_km - ts_src.distance_km) AS journey_distance_km,
            tt.is_superfast,
            s_src.station_code AS source_name,
            s_dest.station_code AS dest_name
        FROM trains t
        
        JOIN train_stops ts_src ON t.train_id = ts_src.train_id
        JOIN stations s_src ON s_src.station_id = ?
        
        JOIN train_stops ts_dest ON t.train_id = ts_dest.train_id
        JOIN stations s_dest ON s_dest.station_id = ?
        
        JOIN train_runs tr ON t.train_id = tr.train_id
        
        JOIN train_types tt ON tt.type_id = t.train_type_id
        
        WHERE 
            ts_src.stop_name = s_src.station_name AND 
            ts_dest.stop_name = s_dest.station_name AND
            ts_src.stop_order < ts_dest.stop_order AND
            tr.day = ?
        GROUP BY t.train_id, t.train_no, t.train_name, t.duration, ts_src.distance_km, ts_dest.distance_km, tt.is_superfast
        ORDER BY ts_src.departure_time ASC
    ";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iis", $source_id, $dest_id, $target_day);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($res->num_rows === 0) {
        echo '<div class="error-msg">No trains found running between these stations on ' . h($journey_date) . ' (' . h($target_day) . ').</div>'; 
        exit;
    }

    $output = '';
    $params = [
        'journey_date' => $journey_date,
        'source_id'    => $source_id,
        'dest_id'      => $dest_id,
        'quota_id'     => $quota_id,
        'journey_type' => $journey_type,
        'return_date'  => $return_date
    ];

    while ($t = $res->fetch_assoc()) {
        $train_id = (int)$t['train_id'];
        $distance = (int)$t['journey_distance_km'];
        $is_superfast = (int)$t['is_superfast'];
        
        $classes = calculate_class_fares($conn, $train_id, $distance, $is_superfast);
        
        if (!$classes) continue;
        
        $output .= render_train_card($t, $classes, $params, $quota_name, $quota_pct);
    }
    
    echo $output ?: '<div class="error-msg">Trains found, but no available classes for booking.</div>';
    
    $stmt->close();
    $conn->close();
    exit;
}

// --- ACTION: search by train number/name ---
if ($action === 'search_by_train_no') {
    $needle = trim($_POST['train_no'] ?? '');
    $journey_date = trim($_POST['journey_date'] ?? '');
    if ($needle === '' || $journey_date === '') {
        echo '<div class="error-msg">Please enter train number/name and date.</div>'; exit;
    }

    $day_abbr = date('D', strtotime($journey_date));
    $day_search = ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];
    $day_index = array_search($day_abbr, $day_search);
    $target_day = $day_search[$day_index];

    $like = "%{$needle}%";
    $sql = "
        SELECT 
            t.train_id, t.train_no, t.train_name, t.source_station_id, t.destination_station_id, t.duration, t.total_km,
            tt.is_superfast,
            s_src.station_code AS source_name,
            s_dest.station_code AS dest_name
        FROM trains t
        JOIN train_runs tr ON tr.train_id = t.train_id
        JOIN train_types tt ON tt.type_id = t.train_type_id
        JOIN stations s_src ON s_src.station_id = t.source_station_id
        JOIN stations s_dest ON s_dest.station_id = t.destination_station_id
        WHERE (t.train_no LIKE ? OR t.train_name LIKE ?)
        AND tr.day = ?
        ORDER BY t.train_no ASC
    ";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sss", $like, $like, $target_day);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($res->num_rows === 0) {
        echo '<div class="error-msg">No trains match your search running on ' . h($target_day) . '.</div>'; exit;
    }

    while ($t = $res->fetch_assoc()) {
        $train_id = (int)$t['train_id'];
        $total_km = (int)$t['total_km'];
        $is_superfast = (int)$t['is_superfast'];
        
        $params = [
            'journey_date' => $journey_date,
            'source_id'    => (int)$t['source_station_id'],
            'dest_id'      => (int)$t['destination_station_id'],
            'quota_id'     => $quota_id,
            'journey_type' => 'Single',
            'return_date'  => ''
        ];

        $classes = calculate_class_fares($conn, $train_id, $total_km, $is_superfast);
        
        if (!$classes) continue;

        echo render_train_card($t, $classes, $params, $quota_name, $quota_pct);
    }
    $stmt->close();
    $conn->close();
    exit;
}

echo '<div class="error-msg">Unknown action.</div>';
$conn->close();