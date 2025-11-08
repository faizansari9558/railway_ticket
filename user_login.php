<?php
require_once 'db_config.php'; // session_start(), connect_db(), redirect_safe()

$error_message = '';

// Already logged in? Go to dashboard.
if (!empty($_SESSION['user_id'])) {
    redirect_safe('user_dashboard.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $conn = connect_db();

    // 1) Read inputs
    $login_input = trim($_POST['user_id'] ?? '');   // username or email
    $password    = $_POST['password'] ?? '';

    if ($login_input === '' || $password === '') {
        $error_message = 'Please enter both User ID and Password.';
    } else {
        try {
            // 2) Look up by username OR email (both are UNIQUE in your schema)
            $stmt = $conn->prepare("
                SELECT user_id, username, email, password, user_type, is_verified
                FROM users
                WHERE username = ? OR email = ?
                LIMIT 1
            ");
            $stmt->bind_param('ss', $login_input, $login_input);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($row = $result->fetch_assoc()) {
                $stored = $row['password'];

                // 3) Accept either hashed (password_hash) or legacy plaintext
                $ok = password_verify($password, $stored) || hash_equals($stored, $password);

                if ($ok) {
                    if ((int)$row['is_verified'] === 1) {
                        // Optional: upgrade legacy plaintext to a hash after successful login
                        if (!password_get_info($stored)['algo']) {
                            $newHash = password_hash($password, PASSWORD_DEFAULT);
                            $upd = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ?");
                            $uid = (int)$row['user_id'];
                            $upd->bind_param('si', $newHash, $uid);
                            $upd->execute();
                            $upd->close();
                        }

                        // 4) Set session and redirect
                        session_regenerate_id(true);
                        $_SESSION['user_id']   = (int)$row['user_id'];
                        $_SESSION['username']  = $row['username'];
                        $_SESSION['user_type'] = $row['user_type']; // 'User' or 'Agent'

                        $stmt->close();
                        $conn->close();
                        redirect_safe('user_dashboard.php');
                    } else {
                        $error_message = 'Your account is not verified yet. Please verify your account to continue.';
                    }
                } else {
                    $error_message = 'Invalid User ID or Password.';
                }
            } else {
                $error_message = 'Invalid User ID or Password.';
            }

            if (isset($stmt) && $stmt instanceof mysqli_stmt) $stmt->close();
            if (isset($conn) && $conn instanceof mysqli) $conn->close();
        } catch (Throwable $e) {
            // In production, log $e->getMessage()
            $error_message = 'Unable to process login right now. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Login - Railway Reservation</title>
    <style>
        body { font-family: Arial, sans-serif; background-color: #f4f7fa; margin: 0; padding: 0; display: flex; justify-content: center; align-items: center; min-height: 100vh; }
        .container { background: #fff; padding: 60px; border-radius: 12px; box-shadow: 0 8px 16px rgba(0, 0, 0, 0.1); width: 100%; max-width: 400px; }
        h1 { text-align: center; color: #007bff; margin-bottom: 20px; font-size: 1.8em; }
        h3 { text-align: center; color: #007bff; margin-bottom: 14px; font-size: 1.2em; }
        p { text-align: center; color: #555; margin-bottom: 30px; }
        .form-group { margin-bottom: 20px; }
        label { display: block; margin-bottom: 8px; font-weight: bold; color: #333; }
        input[type="text"], input[type="password"], select { width: 100%; padding: 12px; border: 1px solid #ccc; border-radius: 8px; box-sizing: border-box; font-size: 1em; transition: border-color 0.3s; }
        input[type="text"]:focus, input[type="password"]:focus, select:focus { border-color: #007bff; outline: none; }
        .btn-login { background-color: #28a745; color: white; padding: 15px; border: none; border-radius: 8px; width: 100%; cursor: pointer; font-size: 1.1em; font-weight: bold; transition: background-color 0.3s; }
        .btn-login:hover { background-color: #1e7e34; }
        .link-text { text-align: center; margin-top: 20px; font-size: 0.95em; }
        .link-text a { color: #007bff; text-decoration: none; font-weight: bold; }
        .link-text a:hover { text-decoration: underline; }
        .message { padding: 12px; border-radius: 8px; margin-bottom: 20px; font-weight: bold; }
        .error { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .forgot-password { display: block; text-align: right; margin-top: 10px; font-size: 0.9em;}
    </style>
</head>
<body>
    <div class="container">
        <h1>Login</h1>
        <h3>Online Railway Ticket Reservation System</h3>
        <p>Access your booking portal</p>

        <?php if (!empty($error_message)): ?>
            <div class="message error"><?php echo htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <form action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" method="post" autocomplete="off" novalidate>
            <div class="form-group">
                <label for="user_id">Username or Email</label>
                <input type="text" name="user_id" id="user_id" placeholder="Enter username or email" required>
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" name="password" id="password" placeholder="Your Password" required>
                <a href="forgot_password.php" class="forgot-password">Forgot Password?</a>
            </div>
            <button type="submit" name="login" class="btn-login">Log In</button>
        </form>

        <div class="link-text">
            <p>Don't have an account? <a href="user_registration.php">Register here</a></p>
        </div>
    </div>
</body>
</html>
