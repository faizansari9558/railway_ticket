<?php
require_once 'db_config.php';
check_admin_login();

$conn = connect_db();
$stations = [];
$quotas = [];
$train_types = [];
$coach_types = [];

$success_message = $error_message = '';

$available_days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

/* --- Load reference data --- */
$station_rs = $conn->query("SELECT station_id, station_name, station_code FROM stations ORDER BY station_name");
while ($row = $station_rs->fetch_assoc()) $stations[] = $row;

$quota_rs = $conn->query("SELECT id, quota_name FROM quota_fares ORDER BY quota_name");
while ($row = $quota_rs->fetch_assoc()) $quotas[] = $row;

$type_rs = $conn->query("SELECT type_id, type_name, is_superfast FROM train_types ORDER BY type_name");
while ($row = $type_rs->fetch_assoc()) $train_types[] = $row;

$coach_rs = $conn->query("SELECT coach_type_id, coach_code_prefix, coach_full_name, class_code, capacity FROM coach_types ORDER BY coach_full_name");
while ($row = $coach_rs->fetch_assoc()) $coach_types[] = $row;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Basic train fields
    $train_no  = trim($_POST['train_no'] ?? '');
    $train_name = trim($_POST['train_name'] ?? '');
    $source_id = (int)($_POST['source'] ?? 0);
    $destination_id = (int)($_POST['destination'] ?? 0);
    $duration  = trim($_POST['duration'] ?? '');
    $total_km  = (int)($_POST['total_km'] ?? 0);
    $train_type_id = !empty($_POST['train_type_id']) ? (int)$_POST['train_type_id'] : null;

    // Multi-selects
    $runs_on = $_POST['runs_on'] ?? [];
    $quotas_selected = $_POST['quotas'] ?? [];

    // Coach composition
    $coach_type_ids = $_POST['coach_type_id'] ?? [];
    $num_coaches_arr = $_POST['num_coaches'] ?? [];

    // Stops
    $stops = $_POST['stop_name'] ?? [];
    $arrivals = $_POST['arrival_time'] ?? [];
    $departures = $_POST['departure_time'] ?? [];
    $distances = $_POST['distance_km'] ?? [];

    // Validation
    if ($source_id === $destination_id) {
        $error_message = "Source and Destination cannot be the same.";
    } elseif (empty($train_no) || empty($train_name) || !$source_id || !$destination_id || empty($duration) || $total_km <= 0) {
        $error_message = "Please fill all required fields correctly.";
    } else {
        $conn->begin_transaction();
        try {
            // Insert into trains
            $stmt = $conn->prepare("INSERT INTO trains (train_no, train_name, source_station_id, destination_station_id, duration, total_km, train_type_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
            // s s i i s i i
            $stmt->bind_param("ssiisii", $train_no, $train_name, $source_id, $destination_id, $duration, $total_km, $train_type_id);
            $stmt->execute();
            $train_id = $conn->insert_id;
            $stmt->close();

            // Runs on
            if (!empty($runs_on)) {
                $stmt_runs = $conn->prepare("INSERT INTO train_runs (train_id, day) VALUES (?, ?)");
                foreach ($runs_on as $day) {
                    $day = substr($day, 0, 10);
                    $stmt_runs->bind_param("is", $train_id, $day);
                    $stmt_runs->execute();
                }
                $stmt_runs->close();
            }

            // Quotas
            if (!empty($quotas_selected)) {
                $stmt_q = $conn->prepare("INSERT INTO train_quotas (train_id, quota_id) VALUES (?, ?)");
                foreach ($quotas_selected as $qid) {
                    $qid = (int)$qid;
                    $stmt_q->bind_param("ii", $train_id, $qid);
                    $stmt_q->execute();
                }
                $stmt_q->close();
            }

            // Coach composition (train_coaches)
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

            // Stops (train_stops) — keep schema as stop_name + distance_km
            if (!empty($stops)) {
                $stmt_s = $conn->prepare("INSERT INTO train_stops (train_id, stop_name, stop_order, arrival_time, departure_time, distance_km) VALUES (?, ?, ?, ?, ?, ?)");
                foreach ($stops as $i => $stop_name) {
                    if (empty($stop_name)) continue;
                    $stop_order = $i + 1;
                    $arrival = $arrivals[$i] ?? null;     // may be null
                    $departure = $departures[$i] ?? null; // may be null
                    $distance = (int)($distances[$i] ?? 0);
                    // Types: i s i s s i
                    $stmt_s->bind_param("isissi", $train_id, $stop_name, $stop_order, $arrival, $departure, $distance);
                    $stmt_s->execute();
                }
                $stmt_s->close();
            }

            $conn->commit();
            $success_message = "Train #{$train_no} - {$train_name} has been successfully added!";
        } catch (Throwable $e) {
            $conn->rollback();
            // In production, log $e->getMessage()
            $error_message = "Failed to add train: " . $e->getMessage();
        }
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add New Train - Admin</title>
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
        .classes-grid, .stops-grid, .coaches-grid { display: grid; grid-template-columns: 2fr 1fr 50px; gap: 10px; align-items: center; padding: 10px 0; border-bottom: 1px dashed #eee; }
        .coaches-grid { grid-template-columns: 2fr 1fr 50px; }
        .stops-grid { grid-template-columns: 2fr 1fr 1fr 1fr 50px; }
        .classes-grid:last-child, .stops-grid:last-child, .coaches-grid:last-child { border-bottom: none; }
        .form-footer { padding-top: 20px; border-top: 2px solid #eee; margin-top: 30px; text-align: right; }
        .submit-btn { background-color: #007bff; color: white; padding: 15px 30px; border: none; border-radius: 8px; font-size: 1.1em; cursor: pointer; transition: background-color 0.3s; }
        .submit-btn:hover { background-color: #0056b3; }
        .runs-on-checkboxes { display: flex; gap: 15px; flex-wrap: wrap; }
        .runs-on-checkboxes label { display: flex; align-items: center; font-weight: normal; }
        .runs-on-checkboxes input[type="checkbox"] { margin-right: 5px; width: auto; }
        .message-success { background-color: #d4edda; color: #155724; padding: 15px; margin-bottom: 20px; border: 1px solid #c3e6cb; border-radius: 6px; }
        .message-error { background-color: #f8d7da; color: #721c24; padding: 15px; margin-bottom: 20px; border: 1px solid #f5c6cb; border-radius: 6px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Add New Train</h1>
        <div class="header-links">
            <a href="admin_dashboard.php">Dashboard</a>
            <a href="view_manage_trains.php">Manage Trains</a>
            <a href="admin_logout.php">Logout</a>
        </div>
    </div>

    <div class="container">
        <?php if ($success_message): ?>
            <div class="message-success"><?php echo htmlspecialchars($success_message, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
        <?php if ($error_message): ?>
            <div class="message-error"><?php echo htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <form method="post" action="add_train.php" class="form-card" autocomplete="off" novalidate>
            <h2>Basic Train Information</h2>
            <div class="form-grid">
                <div class="input-group">
                    <label for="train_no">Train Number (Unique)</label>
                    <input type="text" id="train_no" name="train_no" required>
                </div>
                <div class="input-group">
                    <label for="train_name">Train Name</label>
                    <input type="text" id="train_name" name="train_name" required>
                </div>
                <br>
                <div class="input-group">
                    <label for="source">From (Source Station)</label>
                    <select id="source" name="source" required>
                        <option value="">Select Source</option>
                        <?php foreach ($stations as $station): ?>
                            <option value="<?php echo $station['station_id']; ?>">
                                <?php echo htmlspecialchars("{$station['station_name']} ({$station['station_code']})"); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="input-group">
                    <label for="destination">To (Destination Station)</label>
                    <select id="destination" name="destination" required>
                        <option value="">Select Destination</option>
                        <?php foreach ($stations as $station): ?>
                            <option value="<?php echo $station['station_id']; ?>">
                                <?php echo htmlspecialchars("{$station['station_name']} ({$station['station_code']})"); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <br>
                <div class="input-group">
                    <label for="duration">Duration (e.g., 10h 30m)</label>
                    <input type="text" id="duration" name="duration" required>
                </div>
                <div class="input-group">
                    <label for="total_km">Total KM</label>
                    <input type="number" id="total_km" name="total_km" required min="1">
                </div>
                <br>
                <div class="input-group">
                    <label for="train_type_id">Train Type</label>
                    <select id="train_type_id" name="train_type_id">
                        <option value="">Select Train Type</option>
                        <?php foreach ($train_types as $tt): ?>
                            <option value="<?php echo (int)$tt['type_id']; ?>">
                                <?php echo htmlspecialchars($tt['type_name'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="section-header">Runs on: Days of the Week</div>
            <div class="input-group">
                <div class="runs-on-checkboxes">
                    <?php foreach ($available_days as $day): ?>
                        <label><input type="checkbox" name="runs_on[]" value="<?php echo $day; ?>"> <?php echo $day; ?></label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="section-header">Available Quotas (Select all that apply)</div>
            <div class="input-group">
                <div class="runs-on-checkboxes">
                    <?php foreach ($quotas as $quota): ?>
                        <label>
                            <input type="checkbox" name="quotas[]" value="<?php echo (int)$quota['id']; ?>">
                            <?php echo htmlspecialchars($quota['quota_name'], ENT_QUOTES, 'UTF-8'); ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="section-header">Coach Composition</div>
            <div id="coaches-container"></div>
            <button type="button" class="btn-add" onclick="addCoachRow()">+ Add Coach Type</button>

            <div class="section-header">Intermediate Train Stops / Route</div>
            <div id="stops-container"></div>
            <button type="button" class="btn-add" onclick="addStopRow()">+ Add Stop</button>

            <div class="form-footer">
                <button type="submit" class="submit-btn">Save Train Details</button>
            </div>
        </form>
    </div>

    <script>
        const AVAILABLE_STATIONS = <?php echo json_encode($stations); ?>;
        const COACH_TYPES = <?php echo json_encode($coach_types); ?>;

        function addCoachRow() {
            const container = document.getElementById('coaches-container');
            const row = document.createElement('div');
            row.className = 'coaches-grid';
            row.innerHTML = `
                <div class="input-group">
                    <label>Coach Type</label>
                    <select name="coach_type_id[]" required>
                        <option value="">Select Coach Type</option>
                        ${COACH_TYPES.map(ct => 
                            `<option value="${ct.coach_type_id}">
                                ${ct.coach_full_name} (${ct.coach_code_prefix}) - Class ${ct.class_code}
                            </option>`).join('')}
                    </select>
                </div>
                <div class="input-group">
                    <label>Number of Coaches</label>
                    <input type="number" name="num_coaches[]" min="1" required>
                </div>
                <button type="button" class="btn-remove" onclick="removeRow(this)">X</button>
            `;
            container.appendChild(row);
        }

        function addStopRow() {
            const container = document.getElementById('stops-container');
            const row = document.createElement('div');
            row.className = 'stops-grid';
            row.innerHTML = `
                <div class="input-group">
                    <label>Stop Name</label>
                    <select name="stop_name[]" required>
                        <option value="">Select Stop Station</option>
                        ${AVAILABLE_STATIONS.map(s => `<option value="${s.station_name}">${s.station_name} (${s.station_code})</option>`).join('')}
                    </select>
                </div>
                <div class="input-group">
                    <label>Arrival Time</label>
                    <input type="time" name="arrival_time[]">
                </div>
                <div class="input-group">
                    <label>Departure Time</label>
                    <input type="time" name="departure_time[]" required>
                </div>
                <div class="input-group">
                    <label>Distance (KM)</label>
                    <input type="number" name="distance_km[]" min="0" placeholder="0">
                </div>
                <button type="button" class="btn-remove" onclick="removeRow(this)">X</button>
            `;
            container.appendChild(row);
        }

        function removeRow(btn) {
            btn.parentElement.remove();
        }

        document.addEventListener('DOMContentLoaded', () => {
            if (!document.getElementById('coaches-container').children.length) addCoachRow();
            if (!document.getElementById('stops-container').children.length) addStopRow();
        });
    </script>
</body>
</html>
