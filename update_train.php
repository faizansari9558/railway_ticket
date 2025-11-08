<?php
require_once 'db_config.php';
check_admin_login();

$conn = connect_db();

$available_days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

$train_id = (int)($_GET['id'] ?? 0);
if ($train_id <= 0) {
    $conn->close();
    die("<h1>Error: Invalid Train ID.</h1><p><a href='view_manage_trains.php'>Go back to Manage Trains</a></p>");
}

$train_data = [];
$train_runs = [];
$train_stops = [];
$train_quota_ids = [];
$train_coaches = []; // current coach composition

$stations = [];
$all_quotas = [];
$coach_types = [];
$train_types = [];

$success_message = $error_message = '';

/* ----------- Load reference data ----------- */
$station_rs = $conn->query("SELECT station_id, station_name, station_code FROM stations ORDER BY station_name");
while ($row = $station_rs->fetch_assoc()) $stations[] = $row;

$quota_rs = $conn->query("SELECT id, quota_name FROM quota_fares ORDER BY id");
while ($row = $quota_rs->fetch_assoc()) $all_quotas[] = $row;

$type_rs = $conn->query("SELECT type_id, type_name FROM train_types ORDER BY type_name");
while ($row = $type_rs->fetch_assoc()) $train_types[] = $row;

$coach_rs = $conn->query("SELECT coach_type_id, coach_code_prefix, coach_full_name, class_code, capacity FROM coach_types ORDER BY coach_full_name");
while ($row = $coach_rs->fetch_assoc()) $coach_types[] = $row;

/* ----------- Load current train ----------- */
$stmt = $conn->prepare("SELECT train_id, train_no, train_name, source_station_id, destination_station_id, duration, total_km, train_type_id FROM trains WHERE train_id = ?");
$stmt->bind_param("i", $train_id);
$stmt->execute();
$res = $stmt->get_result();
if ($res->num_rows === 0) {
    $stmt->close();
    $conn->close();
    die("<h1>Error: Train with ID $train_id not found.</h1><p><a href='view_manage_trains.php'>Go back to Manage Trains</a></p>");
}
$train_data = $res->fetch_assoc();
$stmt->close();

/* runs */
$run_rs = $conn->query("SELECT day FROM train_runs WHERE train_id = {$train_id}");
while ($row = $run_rs->fetch_assoc()) $train_runs[] = $row['day'];

/* stops */
$stop_rs = $conn->query("SELECT stop_name, arrival_time, departure_time, distance_km FROM train_stops WHERE train_id = {$train_id} ORDER BY stop_order");
while ($row = $stop_rs->fetch_assoc()) $train_stops[] = $row;

/* quotas */
$qt_rs = $conn->query("SELECT quota_id FROM train_quotas WHERE train_id = {$train_id}");
while ($row = $qt_rs->fetch_assoc()) $train_quota_ids[] = (int)$row['quota_id'];

/* coach composition */
$tc_rs = $conn->query("
    SELECT tc.coach_type_id, ct.coach_full_name, ct.coach_code_prefix, ct.class_code, tc.num_coaches
    FROM train_coaches tc
    JOIN coach_types ct ON ct.coach_type_id = tc.coach_type_id
    WHERE tc.train_id = {$train_id}
    ORDER BY ct.class_code, ct.coach_full_name
");
while ($row = $tc_rs->fetch_assoc()) $train_coaches[] = $row;

/* ----------- Handle POST (update) ----------- */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $train_no  = trim($_POST['train_no'] ?? '');
    $train_name = trim($_POST['train_name'] ?? '');
    $source_id = (int)($_POST['source'] ?? 0);
    $destination_id = (int)($_POST['destination'] ?? 0);
    $duration  = trim($_POST['duration'] ?? '');
    $total_km  = (int)($_POST['total_km'] ?? 0);
    $train_type_id = isset($_POST['train_type_id']) && $_POST['train_type_id'] !== '' ? (int)$_POST['train_type_id'] : null;

    $runs_on = $_POST['runs_on'] ?? [];
    $quotas_post = $_POST['quotas'] ?? [];

    // Coach composition posted arrays
    $coach_type_ids = $_POST['coach_type_id'] ?? [];
    $num_coaches_arr = $_POST['num_coaches'] ?? [];

    // Stops
    $stops_post = $_POST['stop_name'] ?? [];
    $arrivals_post = $_POST['arrival_time'] ?? [];
    $departures_post = $_POST['departure_time'] ?? [];
    $distances_post = $_POST['distance_km'] ?? [];

    // Basic validation
    if ($source_id === $destination_id) {
        $error_message = "Source and Destination cannot be the same. Update failed.";
    } elseif (!$train_no || !$train_name || !$source_id || !$destination_id || !$duration || $total_km <= 0) {
        $error_message = "Please fill all required fields correctly.";
    } else {
        try {
            $conn->begin_transaction();

            // Update train master
            $stmt = $conn->prepare("UPDATE trains SET train_no = ?, train_name = ?, source_station_id = ?, destination_station_id = ?, duration = ?, total_km = ?, train_type_id = ? WHERE train_id = ?");
            $stmt->bind_param("ssiisiii", $train_no, $train_name, $source_id, $destination_id, $duration, $total_km, $train_type_id, $train_id);
            $stmt->execute();
            $stmt->close();

            // Clear dependent rows
            $conn->query("DELETE FROM train_runs WHERE train_id = {$train_id}");
            $conn->query("DELETE FROM train_stops WHERE train_id = {$train_id}");
            $conn->query("DELETE FROM train_quotas WHERE train_id = {$train_id}");
            $conn->query("DELETE FROM train_coaches WHERE train_id = {$train_id}");

            // Re-insert runs
            if (!empty($runs_on)) {
                $stmt_runs = $conn->prepare("INSERT INTO train_runs (train_id, day) VALUES (?, ?)");
                foreach ($runs_on as $day) {
                    $day = substr($day, 0, 10);
                    $stmt_runs->bind_param("is", $train_id, $day);
                    $stmt_runs->execute();
                }
                $stmt_runs->close();
            }

            // Re-insert quotas
            if (!empty($quotas_post)) {
                $stmt_q = $conn->prepare("INSERT INTO train_quotas (train_id, quota_id) VALUES (?, ?)");
                foreach ($quotas_post as $qid) {
                    $qid = (int)$qid;
                    $stmt_q->bind_param("ii", $train_id, $qid);
                    $stmt_q->execute();
                }
                $stmt_q->close();
            }

            // Re-insert coach composition
            if (!empty($coach_type_ids)) {
                $stmt_c = $conn->prepare("INSERT INTO train_coaches (train_id, coach_type_id, num_coaches) VALUES (?, ?, ?)");
                foreach ($coach_type_ids as $idx => $ctid) {
                    $ctid = (int)$ctid;
                    $numc = (int)($num_coaches_arr[$idx] ?? 0);
                    if ($ctid > 0 && $numc > 0) {
                        $stmt_c->bind_param("iii", $train_id, $ctid, $numc);
                        $stmt_c->execute();
                    }
                }
                $stmt_c->close();
            }

            // Re-insert stops
            if (!empty($stops_post)) {
                $stmt_s = $conn->prepare("INSERT INTO train_stops (train_id, stop_name, stop_order, arrival_time, departure_time, distance_km) VALUES (?, ?, ?, ?, ?, ?)");
                foreach ($stops_post as $i => $stop_name) {
                    if (!$stop_name) continue;
                    $stop_order = $i + 1;
                    $arrival = $arrivals_post[$i] ?? null;
                    $departure = $departures_post[$i] ?? null;
                    $distance = (int)($distances_post[$i] ?? 0);
                    // bind: i s i s s i
                    $stmt_s->bind_param("isissi", $train_id, $stop_name, $stop_order, $arrival, $departure, $distance);
                    $stmt_s->execute();
                }
                $stmt_s->close();
            }

            $conn->commit();

            $success_message = "Train #{$train_no} - {$train_name} has been successfully updated!";

            // Refresh cached page data after save
            $train_data = [
                'train_no' => $train_no,
                'train_name' => $train_name,
                'source_station_id' => $source_id,
                'destination_station_id' => $destination_id,
                'duration' => $duration,
                'total_km' => $total_km,
                'train_type_id' => $train_type_id
            ];

            // Re-load dependent data
            $train_runs = $train_stops = $train_quota_ids = $train_coaches = [];

            $run_rs = $conn->query("SELECT day FROM train_runs WHERE train_id = {$train_id}");
            while ($row = $run_rs->fetch_assoc()) $train_runs[] = $row['day'];

            $stop_rs = $conn->query("SELECT stop_name, arrival_time, departure_time, distance_km FROM train_stops WHERE train_id = {$train_id} ORDER BY stop_order");
            while ($row = $stop_rs->fetch_assoc()) $train_stops[] = $row;

            $qt_rs = $conn->query("SELECT quota_id FROM train_quotas WHERE train_id = {$train_id}");
            while ($row = $qt_rs->fetch_assoc()) $train_quota_ids[] = (int)$row['quota_id'];

            $tc_rs = $conn->query("
                SELECT tc.coach_type_id, ct.coach_full_name, ct.coach_code_prefix, ct.class_code, tc.num_coaches
                FROM train_coaches tc
                JOIN coach_types ct ON ct.coach_type_id = tc.coach_type_id
                WHERE tc.train_id = {$train_id}
                ORDER BY ct.class_code, ct.coach_full_name
            ");
            while ($row = $tc_rs->fetch_assoc()) $train_coaches[] = $row;

        } catch (Throwable $e) {
            $conn->rollback();
            $error_message = "Failed to update train: " . $e->getMessage();
        }
    }
}

$conn->close();

/* helpers */
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update Train Details</title>
    <style>
        body { font-family: Arial, sans-serif; background-color: #f4f7fa; margin: 0; padding: 0; }
        .header { background-color: #007bff; color: white; padding: 15px 30px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1); }
        .header h1 { margin: 0; font-size: 1.5em; }
        .header-links a { color: white; text-decoration: none; padding: 8px 15px; border-radius: 6px; background-color: #0056b3; margin-left: 10px; transition: background-color 0.3s; }
        .header-links a:hover { background-color: #004499; }
        .container { padding: 30px; max-width: 1000px; margin: 0 auto; }
        .form-card { background: #fff; padding: 30px; border-radius: 10px; box-shadow: 0 4px 8px rgba(0, 0, 0, 0.05); }
        .form-card h2 { margin-top: 0; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; margin-bottom: 20px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 20px; }
        .input-group { display: flex; flex-direction: column; }
        .input-group label { margin-bottom: 5px; font-weight: bold; color: #555; }
        .input-group input, .input-group select { padding: 10px; border: 1px solid #ccc; border-radius: 6px; box-sizing: border-box; font-size: 1em; }
        .section-header { background-color: #e9ecef; padding: 10px; margin: 20px 0 15px; border-radius: 6px; font-weight: bold; color: #333; }
        .btn-add { background-color: #28a745; color: white; border: none; padding: 8px 15px; border-radius: 6px; cursor: pointer; transition: background-color 0.3s; margin-bottom: 15px; }
        .btn-add:hover { background-color: #1e7e34; }
        .btn-remove { background-color: #dc3545; color: white; border: none; padding: 5px 10px; border-radius: 6px; cursor: pointer; transition: background-color 0.3s; margin-left: 10px; }
        .stops-grid { display: grid; grid-template-columns: 2fr 1fr 1fr 1fr 50px; gap: 10px; align-items: center; padding: 10px 0; border-bottom: 1px dashed #eee; }
        .coaches-grid { display: grid; grid-template-columns: 2fr 1fr 50px; gap: 10px; align-items: center; padding: 10px 0; border-bottom: 1px dashed #eee; }
        .stops-grid:last-child, .coaches-grid:last-child { border-bottom: none; }
        .form-footer { padding-top: 20px; border-top: 2px solid #eee; margin-top: 30px; text-align: right; }
        .submit-btn { background-color: #ffc107; color: #333; padding: 15px 30px; border: none; border-radius: 8px; font-size: 1.1em; cursor: pointer; font-weight: bold; transition: background-color 0.3s; }
        .submit-btn:hover { background-color: #e0a800; }
        .runs-on-checkboxes { display: flex; gap: 15px; flex-wrap: wrap; }
        .runs-on-checkboxes label { display: flex; align-items: center; font-weight: normal; }
        .runs-on-checkboxes input[type="checkbox"] { margin-right: 5px; width: auto; }
        .quota-checkboxes { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; padding: 10px 0; }
        .message-success { background-color: #d4edda; color: #155724; padding: 15px; margin-bottom: 20px; border: 1px solid #c3e6cb; border-radius: 6px; }
        .message-error { background-color: #f8d7da; color: #721c24; padding: 15px; margin-bottom: 20px; border: 1px solid #f5c6cb; border-radius: 6px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Update Train #<?php echo h($train_data['train_no'] . " - " . $train_data['train_name']); ?></h1>
        <div class="header-links">
            <a href="admin_dashboard.php">Dashboard</a>
            <a href="view_manage_trains.php">Manage Trains</a>
            <a href="admin_logout.php">Logout</a>
        </div>
    </div>

    <div class="container">
        <?php if ($success_message): ?>
            <div class="message-success"><?php echo h($success_message); ?></div>
        <?php endif; ?>
        <?php if ($error_message): ?>
            <div class="message-error"><?php echo h($error_message); ?></div>
        <?php endif; ?>

        <form method="post" action="update_train.php?id=<?php echo (int)$train_id; ?>" class="form-card" autocomplete="off" novalidate>
            <input type="hidden" name="train_id" value="<?php echo (int)$train_id; ?>">

            <h2>Basic Train Information</h2>
            <div class="form-grid">
                <div class="input-group">
                    <label for="train_no">Train Number (Unique)</label>
                    <input type="text" id="train_no" name="train_no" value="<?php echo h($train_data['train_no']); ?>" required>
                </div>
                <div class="input-group">
                    <label for="train_name">Train Name</label>
                    <input type="text" id="train_name" name="train_name" value="<?php echo h($train_data['train_name']); ?>" required>
                </div>
                <br>
                <div class="input-group">
                    <label for="source">From (Source Station)</label>
                    <select id="source" name="source" required>
                        <option value="">Select Source</option>
                        <?php foreach ($stations as $s): ?>
                            <option value="<?php echo (int)$s['station_id']; ?>" <?php echo ($s['station_id'] == $train_data['source_station_id']) ? 'selected' : ''; ?>>
                                <?php echo h("{$s['station_name']} ({$s['station_code']})"); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="input-group">
                    <label for="destination">To (Destination Station)</label>
                    <select id="destination" name="destination" required>
                        <option value="">Select Destination</option>
                        <?php foreach ($stations as $s): ?>
                            <option value="<?php echo (int)$s['station_id']; ?>" <?php echo ($s['station_id'] == $train_data['destination_station_id']) ? 'selected' : ''; ?>>
                                <?php echo h("{$s['station_name']} ({$s['station_code']})"); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <br>
                <div class="input-group">
                    <label for="duration">Duration (e.g., 10h 30m)</label>
                    <input type="text" id="duration" name="duration" value="<?php echo h($train_data['duration']); ?>" required>
                </div>
                <div class="input-group">
                    <label for="total_km">Total KM</label>
                    <input type="number" id="total_km" name="total_km" value="<?php echo h($train_data['total_km']); ?>" required min="1">
                </div>
                <br>
                <div class="input-group">
                    <label for="train_type_id">Train Type</label>
                    <select id="train_type_id" name="train_type_id">
                        <option value="">Select Train Type</option>
                        <?php foreach ($train_types as $tt): ?>
                            <option value="<?php echo (int)$tt['type_id']; ?>" <?php echo (!empty($train_data['train_type_id']) && $train_data['train_type_id'] == $tt['type_id']) ? 'selected' : ''; ?>>
                                <?php echo h($tt['type_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="section-header">Runs on: Days of the Week</div>
            <div class="input-group">
                <div class="runs-on-checkboxes">
                    <?php foreach ($available_days as $day): ?>
                        <label><input type="checkbox" name="runs_on[]" value="<?php echo h($day); ?>" <?php echo in_array($day, $train_runs) ? 'checked' : ''; ?>> <?php echo h($day); ?></label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="section-header">Available Quotas</div>
            <div class="quota-checkboxes">
                <?php foreach ($all_quotas as $q): ?>
                    <label>
                        <input type="checkbox" name="quotas[]" value="<?php echo (int)$q['id']; ?>" <?php echo in_array((int)$q['id'], $train_quota_ids) ? 'checked' : ''; ?>>
                        <?php echo h($q['quota_name']); ?>
                    </label>
                <?php endforeach; ?>
            </div>

            <div class="section-header">Coach Composition</div>
            <div id="coaches-container"></div>
            <button type="button" class="btn-add" onclick="addCoachRow()">+ Add Coach Type</button>

            <div class="section-header">Intermediate Train Stops / Route</div>
            <div id="stops-container"></div>
            <button type="button" class="btn-add" onclick="addStopRow()">+ Add Stop</button>

            <div class="form-footer">
                <button type="submit" class="submit-btn">Update Train Details</button>
            </div>
        </form>
    </div>

    <script>
        // Data from PHP
        const AVAILABLE_STATIONS = <?php echo json_encode($stations); ?>;
        const EXISTING_STOPS = <?php echo json_encode($train_stops); ?>;
        const COACH_TYPES = <?php echo json_encode($coach_types); ?>;
        const EXISTING_COACHES = <?php echo json_encode($train_coaches); ?>;

        function removeRow(btn) { btn.parentElement.remove(); }

        function stationOptions(selectedName = '') {
            return `
                <option value="">Select Stop Station</option>
                ${AVAILABLE_STATIONS.map(s => `
                    <option value="${s.station_name}" ${s.station_name === selectedName ? 'selected' : ''}>
                        ${s.station_name} (${s.station_code})
                    </option>`).join('')}
            `;
        }

        function addStopRow(stop_name = '', arrival = '', departure = '', distance = '') {
            const container = document.getElementById('stops-container');
            const row = document.createElement('div');
            row.className = 'stops-grid';
            row.innerHTML = `
                <div class="input-group">
                    <label>Stop Name</label>
                    <select name="stop_name[]" required>${stationOptions(stop_name)}</select>
                </div>
                <div class="input-group">
                    <label>Arrival Time</label>
                    <input type="time" name="arrival_time[]" value="${arrival ? arrival.substring(0,5) : ''}">
                </div>
                <div class="input-group">
                    <label>Departure Time</label>
                    <input type="time" name="departure_time[]" value="${departure ? departure.substring(0,5) : ''}" required>
                </div>
                <div class="input-group">
                    <label>Distance (KM)</label>
                    <input type="number" name="distance_km[]" min="0" value="${distance ?? ''}" placeholder="0">
                </div>
                <button type="button" class="btn-remove" onclick="removeRow(this)">X</button>
            `;
            container.appendChild(row);
        }

        function coachTypeOptions(selectedId = 0) {
            return `
                <option value="">Select Coach Type</option>
                ${COACH_TYPES.map(ct => `
                    <option value="${ct.coach_type_id}" ${Number(ct.coach_type_id) === Number(selectedId) ? 'selected' : ''}>
                        ${ct.coach_full_name} (${ct.coach_code_prefix}) - Class ${ct.class_code}
                    </option>`).join('')}
            `;
        }

        function addCoachRow(coach_type_id = '', num_coaches = '') {
            const container = document.getElementById('coaches-container');
            const row = document.createElement('div');
            row.className = 'coaches-grid';
            row.innerHTML = `
                <div class="input-group">
                    <label>Coach Type</label>
                    <select name="coach_type_id[]" required>${coachTypeOptions(coach_type_id)}</select>
                </div>
                <div class="input-group">
                    <label>Number of Coaches</label>
                    <input type="number" name="num_coaches[]" min="1" value="${num_coaches ?? ''}" required>
                </div>
                <button type="button" class="btn-remove" onclick="removeRow(this)">X</button>
            `;
            container.appendChild(row);
        }

        function loadExistingData() {
            // Stops
            const stopsContainer = document.getElementById('stops-container');
            stopsContainer.innerHTML = '';
            if (EXISTING_STOPS.length) {
                EXISTING_STOPS.forEach(s => addStopRow(s.stop_name, s.arrival_time, s.departure_time, s.distance_km));
            } else {
                addStopRow();
            }

            // Coaches
            const coachContainer = document.getElementById('coaches-container');
            coachContainer.innerHTML = '';
            if (EXISTING_COACHES.length) {
                EXISTING_COACHES.forEach(c => addCoachRow(c.coach_type_id, c.num_coaches));
            } else {
                addCoachRow();
            }
        }

        document.addEventListener('DOMContentLoaded', loadExistingData);
    </script>
</body>
</html>
