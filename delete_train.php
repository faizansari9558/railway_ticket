<?php
require_once 'db_config.php';
check_admin_login();

$train_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($train_id <= 0) {
    redirect_safe('view_manage_trains.php?status=error&msg=' . urlencode('Invalid train ID.'));
}

$conn = connect_db();
// mysqli_report is already set in connect_db() to throw exceptions (per earlier db_config)

try {
    $conn->begin_transaction();

    // Attempt delete. Cascades will remove train_runs, train_stops, train_coaches, train_quotas.
    // Note: Deletion will FAIL if there are rows in `bookings` referencing this train (FK without ON DELETE).
    $stmt = $conn->prepare('DELETE FROM trains WHERE train_id = ?');
    $stmt->bind_param('i', $train_id);
    $stmt->execute();

    // If no row affected, the ID didn't exist
    if ($stmt->affected_rows === 0) {
        $conn->rollback();
        $stmt->close();
        $conn->close();
        redirect_safe('view_manage_trains.php?status=error&msg=' . urlencode('Train not found or already deleted.'));
    }

    $conn->commit();
    $stmt->close();
    $conn->close();

    redirect_safe('view_manage_trains.php?status=deleted&id=' . urlencode((string)$train_id));

} catch (mysqli_sql_exception $e) {
    // FK constraint error code for MySQL/MariaDB: 1451 (cannot delete/update parent row: a foreign key constraint fails)
    $msg = $e->getCode() === 1451
        ? 'Cannot delete this train because dependent records exist (e.g., bookings). Please cancel/remove related records first.'
        : 'Deletion failed: ' . $e->getMessage();

    // Roll back safely if still active
    if ($conn->errno) {
        // best-effort rollback
        try { $conn->rollback(); } catch (Throwable $ex) {}
    }
    if (isset($stmt) && $stmt instanceof mysqli_stmt) { $stmt->close(); }
    if (isset($conn) && $conn instanceof mysqli) { $conn->close(); }

    redirect_safe('view_manage_trains.php?status=error&msg=' . urlencode($msg));
} catch (Throwable $e) {
    // Any other unexpected error
    try { $conn->rollback(); } catch (Throwable $ex) {}
    if (isset($stmt) && $stmt instanceof mysqli_stmt) { $stmt->close(); }
    if (isset($conn) && $conn instanceof mysqli) { $conn->close(); }

    redirect_safe('view_manage_trains.php?status=error&msg=' . urlencode('Unexpected error: ' . $e->getMessage()));
}
