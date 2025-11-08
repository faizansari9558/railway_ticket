<?php
// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Database Credentials (phpMyAdmin / MariaDB local)
 * Adjust if your local creds differ.
 */
define('DB_SERVER', 'localhost');
define('DB_USERNAME', 'root');
define('DB_PASSWORD', '');
define('DB_NAME', 'railway_ticket'); // <-- fixed: use your actual DB name

/**
 * Booking Logic Constants
 * Keep as-is; your business logic can reference these.
 */
define('USER_LIMIT', 10);
define('AGENT_LIMIT', 50);
define('INSURANCE_COST_PER_PERSON', 0.45);
define('FLEX_CHARGE_PERCENT', 5.0);
define('SERVICE_CHARGE', 50.00);

/**
 * Optional: Centralize login paths so Admin/User panels can change later in one place.
 */
define('ADMIN_LOGIN_PATH', 'admin_login.php');
define('USER_LOGIN_PATH',  'user_login.php');

/**
 * Small helper to redirect safely (prevents partial output issues)
 */
function redirect_safe(string $path): void {
    if (!headers_sent()) {
        header("Location: {$path}");
    } else {
        echo "<script>location.href=".json_encode($path).";</script>";
    }
    exit;
}

/**
 * Database Connection
 * - Throws exceptions on error
 * - Forces utf8mb4
 */
function connect_db(): mysqli {
    // Throw mysqli errors as exceptions
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    try {
        $conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);
        $conn->set_charset('utf8mb4');
        return $conn;
    } catch (mysqli_sql_exception $e) {
        // In production, log this instead of echoing
        exit('Database connection failed. Please try again later.');
    }
}

/**
 * Admin Authentication Check
 * - Exits to admin login if not authenticated
 */
function check_admin_login(): void {
    if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
        // Clear only admin-related flags if you store more later
        $_SESSION = [];
        // Don't destroy the whole session cookie unless required
        redirect_safe(ADMIN_LOGIN_PATH);
    }
}

/**
 * User/Agent Authentication Check
 * - Exits to user login if not authenticated
 */
function check_user_login(): void {
    if (empty($_SESSION['user_id'])) {
        // Clear only user-related flags if you store more later
        $_SESSION = [];
        redirect_safe(USER_LOGIN_PATH);
    }
}
