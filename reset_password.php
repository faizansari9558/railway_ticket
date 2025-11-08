<?php
require_once 'db_config.php'; // Includes session_start() and connect_db()

// If your db_config.php already started the session, this is safe:
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$conn = connect_db();

$token       = $conn->real_escape_string($_GET['token'] ?? '');
$message     = '';
$message_type= 'error';
$show_form   = false;
$user_id     = null;  // Will be set by session or token mode
$form_action = "reset_password.php"; // Form action will vary by mode

// ---- SESSION MODE (user already logged in) ----
if (!empty($_SESSION['user_id'])) {
    $user_id   = (int)$_SESSION['user_id'];
    $show_form = true;
    $form_action = "reset_password.php";
}
// ---- TOKEN MODE (from email link) ----
elseif (!empty($token)) {
    $now  = time();
    $stmt = $conn->prepare("SELECT user_id FROM users WHERE reset_token = ? AND reset_expiry > ? LIMIT 1");
    if ($stmt === false) {
        $message = "Database error (prepare). " . $conn->error;
    } else {
        $stmt->bind_param("si", $token, $now);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $res->num_rows === 1) {
            $row       = $res->fetch_assoc();
            $user_id   = (int)$row['user_id'];
            $show_form = true;
            // Keep token in URL so post goes through same route
            $form_action = "reset_password.php?token=" . htmlspecialchars($token, ENT_QUOTES, 'UTF-8');
        } else {
            $message = "Invalid or expired reset token. Please request a new one.";
        }
        $stmt->close();
    }
}
// ---- NEITHER SESSION NOR TOKEN ----
else {
    $message = "Invalid session or token. Please log in or use your email reset link.";
}

// ---- Handle POST (works for both modes) ----
if ($show_form && $_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_password'])) {
    $password        = $_POST['password'] ?? '';
    $confirm_password= $_POST['confirm_password'] ?? '';

    // Basic validation
    if (strlen($password) < 6) {
        $message = "Password must be at least 6 characters long.";
        $message_type = 'error';
    } elseif ($password !== $confirm_password) {
        $message = "Passwords do not match.";
        $message_type = 'error';
    } else {
        $can_update = false;

        // SESSION MODE: verify old password
        if (!empty($_SESSION['user_id'])) {
            $old_password = $_POST['old_password'] ?? '';
            if ($old_password === '') {
                $message = "You must enter your old password.";
                $message_type = 'error';
            } else {
                // Compare with users.password (hashed)
                $stmt_chk = $conn->prepare("SELECT password FROM users WHERE user_id = ? LIMIT 1");
                if ($stmt_chk === false) {
                    $message = "Database error (prepare). " . $conn->error;
                    $message_type = 'error';
                } else {
                    $stmt_chk->bind_param("i", $user_id);
                    $stmt_chk->execute();
                    $res = $stmt_chk->get_result();
                    $row = $res ? $res->fetch_assoc() : null;
                    $stmt_chk->close();

                    if ($row && password_verify($old_password, $row['password'])) {
                        $can_update = true;
                    } else {
                        $message = "Incorrect old password.";
                        $message_type = 'error';
                    }
                }
            }
        } else {
            // TOKEN MODE: no old password check
            $can_update = true;
        }

        if ($can_update) {
            $hash = password_hash($password, PASSWORD_DEFAULT);

            // Update hash in users.password and clear reset token/expiry
            $stmt_upd = $conn->prepare("UPDATE users SET password = ?, reset_token = NULL, reset_expiry = NULL WHERE user_id = ? LIMIT 1");
            if ($stmt_upd === false) {
                $message = "Database error (prepare). " . $conn->error;
                $message_type = 'error';
            } else {
                $stmt_upd->bind_param("si", $hash, $user_id);
                if ($stmt_upd->execute()) {
                    if (!empty($_SESSION['user_id'])) {
                        // If they were logged in, log them out and redirect to login
                        session_unset();
                        session_destroy();
                        header("Location: user_login.php?status=pw_changed");
                        exit;
                    } else {
                        // Token mode success
                        $message = "Password successfully updated! You can now log in.";
                        $message_type = 'success';
                        $show_form = false;
                    }
                } else {
                    $message = "An error occurred while updating the password. Please try again.";
                    $message_type = 'error';
                }
                $stmt_upd->close();
            }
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
    <title>Reset Password</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; background-color: #f4f7fa; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; }
        .container { background: #fff; padding: 40px; border-radius: 12px; box-shadow: 0 8px 16px rgba(0, 0, 0, 0.1); width: 100%; max-width: 420px; text-align: center; }
        h1 { color: #333; margin-bottom: 20px; }
        .form-group { margin-bottom: 18px; text-align: left; }
        label { display: block; margin-bottom: 8px; font-weight: bold; color: #333; }
        input[type="password"] { width: 100%; padding: 12px; border: 1px solid #ccc; border-radius: 8px; box-sizing: border-box; font-size: 1em; }
        .btn-submit { background-color: #28a745; color: white; padding: 14px; border: none; border-radius: 8px; width: 100%; cursor: pointer; font-size: 1.05em; font-weight: bold; }
        .login-link { margin-top: 20px; }
        .message { padding: 12px; border-radius: 8px; margin-bottom: 20px; font-weight: bold; }
        .message.success { background-color: #d4edda; color: #155724; }
        .message.error { background-color: #f8d7da; color: #721c24; }
    </style>
</head>
<body>
    <div class="container">
        <h1>Create New Password</h1>

        <?php if (!empty($message)): ?>
            <div class="message <?php echo htmlspecialchars($message_type, ENT_QUOTES, 'UTF-8'); ?>">
                <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <?php if ($show_form): ?>
            <form action="<?php echo $form_action; ?>" method="post" autocomplete="off">
                <?php if (!empty($_SESSION['user_id'])): ?>
                    <div class="form-group">
                        <label for="old_password">Old Password</label>
                        <input type="password" name="old_password" id="old_password" required>
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <label for="password">New Password (min 6 characters)</label>
                    <input type="password" name="password" id="password" minlength="6" required>
                </div>
                <div class="form-group">
                    <label for="confirm_password">Confirm New Password</label>
                    <input type="password" name="confirm_password" id="confirm_password" minlength="6" required>
                </div>
                <button type="submit" name="update_password" class="btn-submit">Update Password</button>
            </form>
        <?php else: ?>
            <div class="login-link">
                <a href="user_login.php">Back to Login</a>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
