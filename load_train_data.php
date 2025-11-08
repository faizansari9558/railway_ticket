<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'db_config.php';
if (empty($_SESSION['admin_logged_in'])) {
    exit("<p style='color: red;'>Session expired. Please log in again.</p>");
}

$conn = connect_db();
$search = trim($_GET['search'] ?? '');

/**
 * We’ll:
 * - Get source/destination names
 * - Aggregate run days
 * - Aggregate quotas
 * - Aggregate coach composition (classes) from coach_types/train_coaches
 */

$sql = "
SELECT
    t.train_id,
    t.train_no,
    t.train_name,
    ss.station_name AS source_name,
    ds.station_name AS destination_name,
    t.duration,
    t.total_km,
    -- Run days in natural order
    GROUP_CONCAT(DISTINCT tr.day ORDER BY FIELD(tr.day,'Mon','Tue','Wed','Thu','Fri','Sat','Sun')) AS run_days,
    -- Quotas via derived table
    q.quotas,
    -- Coach composition via derived table
    c.classes
FROM trains t
LEFT JOIN stations ss ON t.source_station_id = ss.station_id
LEFT JOIN stations ds ON t.destination_station_id = ds.station_id
LEFT JOIN train_runs tr ON t.train_id = tr.train_id

-- Derived: quotas per train
LEFT JOIN (
    SELECT tq.train_id,
           GROUP_CONCAT(DISTINCT qf.quota_name ORDER BY qf.quota_name) AS quotas
    FROM train_quotas tq
    JOIN quota_fares qf ON qf.id = tq.quota_id
    GROUP BY tq.train_id
) q ON q.train_id = t.train_id

-- Derived: class/coach summary per train (e.g., 1A×1, 2A×2)
LEFT JOIN (
    SELECT a.train_id,
           GROUP_CONCAT(
               CONCAT(a.class_code,'×',a.coach_count)
               ORDER BY FIELD(a.class_code,'1A','2A','3A','EC','CC','SL','2S'), a.class_code
           ) AS classes
    FROM (
        SELECT tc.train_id, ct.class_code, SUM(tc.num_coaches) AS coach_count
        FROM train_coaches tc
        JOIN coach_types ct ON ct.coach_type_id = tc.coach_type_id
        GROUP BY tc.train_id, ct.class_code
    ) a
    GROUP BY a.train_id
) c ON c.train_id = t.train_id
";

$params = [];
$types  = '';

if ($search !== '') {
    $sql .= "
    WHERE
        t.train_no LIKE ? OR
        t.train_name LIKE ? OR
        ss.station_name LIKE ? OR
        ds.station_name LIKE ? OR
        t.duration LIKE ?
    ";
    $like = '%'.$search.'%';
    $params = [$like, $like, $like, $like, $like];
    $types  = 'sssss';
}

$sql .= "
GROUP BY t.train_id
ORDER BY t.train_no ASC
";

try {
    if ($search !== '') {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = $conn->query($sql);
    }

    if ($result === false) {
        throw new Exception($conn->error);
    }

    if ($result->num_rows > 0) {
        echo "<table>
                <thead>
                    <tr>
                        <th>Train No</th>
                        <th>Name</th>
                        <th>Source</th>
                        <th>Destination</th>
                        <th>Duration</th>
                        <th>Total KM</th>
                        <th>Runs On</th>
                        <th>Classes (Coach Count)</th>
                        <th>Available Quotas</th>
                        <th style='width: 150px;'>Actions</th>
                    </tr>
                </thead>
                <tbody>";
        while ($row = $result->fetch_assoc()) {
            $train_id   = (int)$row['train_id'];
            $train_no   = htmlspecialchars($row['train_no'] ?? '', ENT_QUOTES, 'UTF-8');
            $train_name = htmlspecialchars($row['train_name'] ?? '', ENT_QUOTES, 'UTF-8');
            $src        = htmlspecialchars($row['source_name'] ?? '', ENT_QUOTES, 'UTF-8');
            $dst        = htmlspecialchars($row['destination_name'] ?? '', ENT_QUOTES, 'UTF-8');
            $duration   = htmlspecialchars($row['duration'] ?? '', ENT_QUOTES, 'UTF-8');
            $total_km   = htmlspecialchars($row['total_km'] ?? '', ENT_QUOTES, 'UTF-8');
            $run_days   = htmlspecialchars($row['run_days'] ?? '', ENT_QUOTES, 'UTF-8');
            $classes    = htmlspecialchars($row['classes'] ?? '—', ENT_QUOTES, 'UTF-8');
            $quotas     = htmlspecialchars($row['quotas'] ?? '—', ENT_QUOTES, 'UTF-8');

            echo "<tr>
                    <td>{$train_no}</td>
                    <td>{$train_name}</td>
                    <td>{$src}</td>
                    <td>{$dst}</td>
                    <td>{$duration}</td>
                    <td>{$total_km}</td>
                    <td>{$run_days}</td>
                    <td><span style='font-weight: bold; color: #007bff;'>{$classes}</span></td>
                    <td><span style='font-weight: bold; color: #007bff;'>{$quotas}</span></td>
                    <td class='action-cell'>
                        <a href='update_train.php?id={$train_id}' class='action-btn update-btn' style='text-decoration:none;'>Update</a>
                        <br><br>
                        <button type='button' class='action-btn delete-btn' onclick=\"deleteTrain({$train_id}, '{$train_no}')\">Delete</button>
                    </td>
                </tr>";
        }
        echo "</tbody></table>";
    } else {
        echo "<p style='text-align: center; color: #777; padding: 20px;'>No trains found matching your criteria.</p>";
    }

    if (isset($stmt)) $stmt->close();
} catch (Throwable $e) {
    echo "<p style='color: red;'>Database Error: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "</p>";
    // Optional hint if schema is out of sync
    if (strpos($e->getMessage(), 'Unknown column') !== false) {
        echo "<p style='color: #c77d00; font-weight: bold;'>⚠️ Schema check: ensure tables like <code>train_quotas</code>, <code>train_coaches</code>, and <code>coach_types</code> exist and match your latest SQL.</p>";
    }
}

$conn->close();
