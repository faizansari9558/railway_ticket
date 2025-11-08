<?php
require_once 'db_config.php'; // Includes session_start() and connect_db()

$message = '';
$message_type = 'info';
$show_password_form = false; // Controls which form to show

// Convenience HTML escaper
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

// If user already verified email earlier in this session, keep the password form visible (GET refresh, etc.)
if (!empty($_SESSION['reset_email_verified'])) {
    $show_password_form = true;
}

// --- STATE 1 -> 2: User submitted an email to check ---
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['check_email'])) {
    $conn = connect_db();
    $email = trim($_POST['email'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
        $message_type = 'error';
    } else {
        $stmt_check = $conn->prepare("SELECT user_id FROM users WHERE email = ? LIMIT 1");
        if ($stmt_check === false) {
            $message = "Database error (prepare). " . $conn->error;
            $message_type = 'error';
        } else {
            $stmt_check->bind_param("s", $email);
            $stmt_check->execute();
            $result = $stmt_check->get_result();

            if ($result && $result->num_rows === 1) {
                // Email exists — allow password reset form
                $_SESSION['reset_email_verified'] = $email;
                $show_password_form = true;
                $message = "Email verified. Please set your new password.";
                $message_type = 'success';
            } else {
                // Email not found (you can show generic message to avoid enumeration, but following your current behavior)
                $message = "No account found with that email address.";
                $message_type = 'error';
                $show_password_form = false;
                unset($_SESSION['reset_email_verified']);
            }
            $stmt_check->close();
        }
    }
    $conn->close();
}

// --- STATE 2 -> 3: User submitted a new password ---
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_password'])) {
    $conn = connect_db();

    // Enforce that the email was verified in Step 1
    $email_from_session = $_SESSION['reset_email_verified'] ?? '';
    $email_from_form    = trim($_POST['email'] ?? '');

    if ($email_from_session === '' || !hash_equals((string)$email_from_session, (string)$email_from_form)) {
        // Either no verified email in session or mismatch (possible tampering)
        $message = "Password reset session has expired or is invalid. Please verify your email again.";
        $message_type = 'error';
        $show_password_form = false;
        unset($_SESSION['reset_email_verified']);
    } else {
        $new_password     = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        // Basic validation
        if ($new_password !== $confirm_password) {
            $message = "Passwords do not match. Please try again.";
            $message_type = 'error';
            $show_password_form = true;
        } elseif (strlen($new_password) < 6) {
            $message = "Password must be at least 6 characters long.";
            $message_type = 'error';
            $show_password_form = true;
        } else {
            // Hash and update. IMPORTANT: your schema uses `password` column (hashed value)
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

            $stmt_update = $conn->prepare("UPDATE users SET password = ? WHERE email = ? LIMIT 1");
            if ($stmt_update === false) {
                $message = "Database error (prepare). " . $conn->error;
                $message_type = 'error';
                $show_password_form = true;
            } else {
                $stmt_update->bind_param("ss", $hashed_password, $email_from_session);
                if ($stmt_update->execute()) {
                    $message = "Password updated successfully! You can now log in.";
                    $message_type = 'success';
                    $show_password_form = false;

                    // Clear reset state
                    unset($_SESSION['reset_email_verified']);
                } else {
                    $message = "An error occurred while updating the password. Please try again.";
                    $message_type = 'error';
                    $show_password_form = true;
                }
                $stmt_update->close();
            }
        }
    }
    $conn->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password</title>
    <!-- SweetAlert for nicer popups -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/sweetalert/2.1.2/sweetalert.min.js" integrity="sha512-AA1Bz5SX2eUqQv8G8P9LkCkq5b9h0QWQmW3y9dTq+R3a8H2y9eXbb0Xr0bG1i1n8c9G1q4C7d7i5t6g2QXr3Hw==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; background-color: #f4f7fa; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; }
        .container { background: #fff; padding: 40px; border-radius: 12px; box-shadow: 0 8px 16px rgba(0, 0, 0, 0.1); width: 100%; max-width: 420px; text-align: center; }
        h1 { color: #333; margin-bottom: 20px; }
        p { color: #555; margin-bottom: 20px; }
        .form-group { margin-bottom: 16px; text-align: left; }
        label { display: block; margin-bottom: 8px; font-weight: bold; color: #333; }
        input[type="email"], input[type="password"] { width: 100%; padding: 12px; border: 1px solid #ccc; border-radius: 8px; box-sizing: border-box; font-size: 1em; }
        .btn-submit { background-color: #007bff; color: white; padding: 12px; border: none; border-radius: 8px; width: 100%; cursor: pointer; font-size: 1.05em; font-weight: bold; }
        .login-link { margin-top: 18px; }
    </style>
</head>
<body>

    <?php if ($message && $message_type === 'success'): ?>
    <script>
        setTimeout(function () {
            swal("Success!", "<?php echo addslashes($message); ?>", "success");
        }, 100);
    </script>
    <?php endif; ?>

    <?php if ($message && $message_type === 'error'): ?>
    <script>
        setTimeout(function () {
            swal("Failed!", "<?php echo addslashes($message); ?>", "error");
        }, 100);
    </script>
    <?php endif; ?>

    <div class="container">
        <?php if ($show_password_form): ?>
            <!-- STATE 2: Set New Password -->
            <h1>Set New Password</h1>
            <p>Please enter your new password for <?php echo h($_SESSION['reset_email_verified']); ?>.</p>

            <form action="forgot_password.php" method="post" autocomplete="off">
                <!-- Bind email to verified session value; still pass it (and re-check on server) -->
                <input type="hidden" name="email" value="<?php echo h($_SESSION['reset_email_verified']); ?>">
                <div class="form-group">
                    <label for="new_password">New Password (min 6 characters)</label>
                    <input type="password" name="new_password" id="new_password" minlength="6" required>
                </div>
                <div class="form-group">
                    <label for="confirm_password">Confirm New Password</label>
                    <input type="password" name="confirm_password" id="confirm_password" minlength="6" required>
                </div>
                <button type="submit" name="update_password" class="btn-submit">Update Password</button>
            </form>

        <?php else: ?>
            <!-- STATE 1: Check Email -->
            <h1>Forgot Password</h1>
            <p>Enter your email address to verify your account.</p>

            <form action="forgot_password.php" method="post" autocomplete="off">
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" name="email" id="email" required>
                </div>
                <button type="submit" name="check_email" class="btn-submit">Check Email</button>
            </form>
        <?php endif; ?>

        <div class="login-link">
            <a href="user_login.php">Back to Login</a>
        </div>
    </div>
</body>
</html>
