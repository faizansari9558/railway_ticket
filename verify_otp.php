<?php
require_once 'db_config.php'; // Includes session_start() and connect_db()

$error_message = '';
$success_message = '';

// Must have pending registration + OTP in session
if (!isset($_SESSION['reg_data'], $_SESSION['otp'], $_SESSION['otp_expiry'])) {
    header("Location: user_registration.php?error=session_expired");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['verify_otp'])) {
    $submitted_otp = trim($_POST['otp'] ?? '');

    // 1) Expiry check
    if (time() > (int)$_SESSION['otp_expiry']) {
        $error_message = "OTP has expired. Please register again.";
        unset($_SESSION['reg_data'], $_SESSION['otp'], $_SESSION['otp_expiry']);
    } elseif ($submitted_otp !== (string)$_SESSION['otp']) {
        $error_message = "Invalid OTP. Please try again.";
    } else {
        // 2) OTP is valid — create the user
        $conn = connect_db();
        $reg = $_SESSION['reg_data'];

        // Pull fields from session (already validated earlier)
        // Note: user_registration.php stored 'username' and 'password_hash'
        $username      = trim($reg['username']      ?? $reg['user_id'] ?? '');
        $full_name     = trim($reg['full_name']     ?? '');
        $password_hash =        $reg['password_hash'] ?? null;   // precomputed in user_registration.php
        $email         = trim($reg['email']         ?? '');
        $contact_no    = trim($reg['contact_no']    ?? '');
        $user_type     = trim($reg['user_type']     ?? 'User');  // 'User' | 'Agent'
        $gender        = trim($reg['gender']        ?? '');
        $dob           = trim($reg['dob']           ?? '');      // YYYY-MM-DD expected
        $address       = trim($reg['address']       ?? '');
        $city          = trim($reg['city']          ?? '');
        $pincode       = trim($reg['pincode']       ?? '');
        $state         = trim($reg['state']         ?? '');

        // Minimal sanity check
        if ($username === '' || $password_hash === null || $email === '') {
            $error_message = "Registration data is incomplete. Please register again.";
            unset($_SESSION['reg_data'], $_SESSION['otp'], $_SESSION['otp_expiry']);
        } else {
            // 3) Enforce uniqueness right before insert
            $chk = $conn->prepare("SELECT user_id FROM users WHERE username = ? OR email = ? LIMIT 1");
            if ($chk === false) {
                $error_message = "Database error (prepare uniqueness): " . $conn->error;
            } else {
                $chk->bind_param("ss", $username, $email);
                $chk->execute();
                $chk->store_result();

                if ($chk->num_rows > 0) {
                    $error_message = "An account with this username or email already exists. Please login or use a different username/email.";
                    $chk->close();
                } else {
                    $chk->close();

                    // 4) Insert new verified user (is_verified = 1, bookings_this_month = 0)
                    $stmt = $conn->prepare("
                        INSERT INTO users
                            (username, full_name, password, email, contact_no, gender, dob, address, city, pincode, state, user_type, is_verified, bookings_this_month)
                        VALUES
                            (?,        ?,         ?,        ?,     ?,          ?,     ?,   ?,       ?,    ?,       ?,     ?,         1,            0)
                    ");
                    if ($stmt === false) {
                        $error_message = "Database error (prepare insert): " . $conn->error;
                    } else {
                        $stmt->bind_param(
                            "ssssssssssss",
                            $username,
                            $full_name,
                            $password_hash,   // store hashed password in `password`
                            $email,
                            $contact_no,
                            $gender,
                            $dob,
                            $address,
                            $city,
                            $pincode,
                            $state,
                            $user_type
                        );

                        if ($stmt->execute()) {
                            $success_message = "Registration successful! Your username is <strong>" . htmlspecialchars($username, ENT_QUOTES, 'UTF-8') . "</strong>. You can now log in.";
                            // Clear registration session data
                            unset($_SESSION['reg_data'], $_SESSION['otp'], $_SESSION['otp_expiry']);
                        } else {
                            // Duplicate edge or other DB error
                            if ($conn->errno === 1062) {
                                $error_message = "An account with this username or email already exists.";
                            } else {
                                $error_message = "Database error. Failed to register user: " . $conn->error;
                            }
                        }
                        $stmt->close();
                    }
                }
            }
            $conn->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify OTP</title>
    <style>
        body { font-family: Arial, sans-serif; background-color: #f4f4f4; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin:0; }
        .container { background: #fff; padding: 2rem; border-radius: 8px; box-shadow: 0 4px 10px rgba(0,0,0,0.1); width: 100%; max-width: 420px; text-align: center; }
        h1 { color: #333; margin-top: 0; }
        p { color: #555; line-height: 1.6; }
        .form-group { display: flex; flex-direction: column; margin-bottom: 1.2rem; text-align: left; }
        .form-group label { margin-bottom: 6px; font-weight: bold; color: #555; }
        .form-group input { padding: 10px; border: 1px solid #ccc; border-radius: 6px; font-size: 1.2rem; text-align: center; letter-spacing: 0.5rem; }
        .btn { background-color: #28a745; color: white; padding: 12px; border: none; border-radius: 6px; cursor: pointer; font-size: 1rem; width: 100%; transition: background-color 0.3s; }
        .btn:hover { background-color: #218838; }
        .message-error { background-color: #f8d7da; color: #721c24; padding: 10px; border: 1px solid #f5c6cb; border-radius: 6px; margin-bottom: 1rem; }
        .message-success { background-color: #d4edda; color: #155724; padding: 10px; border: 1px solid #c3e6cb; border-radius: 6px; margin-bottom: 1rem; }
        .login-link a { color: #007bff; text-decoration: none; font-weight: bold; }
    </style>
</head>
<body>
    <div class="container">
        <h1>Verify Your Account</h1>

        <?php if (!empty($success_message)): ?>
            <div class="message-success"><?php echo $success_message; ?></div>
            <div class="login-link">
                <p><a href="user_login.php">Click here to Login</a></p>
            </div>
        <?php else: ?>
            <p>
                An OTP has been sent to your email address
                (<?php echo htmlspecialchars($_SESSION['reg_data']['email'] ?? 'your email', ENT_QUOTES, 'UTF-8'); ?>).
                Please enter the 6-digit code below. It will expire in 5 minutes.
            </p>

            <?php if (!empty($error_message)): ?>
                <div class="message-error"><?php echo htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <form action="verify_otp.php" method="post" autocomplete="off">
                <div class="form-group">
                    <label for="otp">Enter OTP</label>
                    <input type="text" name="otp" id="otp" maxlength="6" pattern="\d{6}" required>
                </div>
                <button type="submit" name="verify_otp" class="btn">Verify OTP</button>
            </form>

            <div class="login-link" style="margin-top: 1rem;">
                <p><a href="user_registration.php">Resend OTP?</a></p>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
