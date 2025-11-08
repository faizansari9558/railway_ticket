<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// --- PHPMailer Setup ---
require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';
// --- End PHPMailer Setup ---

require_once 'db_config.php'; // session_start(), connect_db()

$error_message = '';

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['register'])) {
    $conn = connect_db();

    // 1) Collect inputs (trim now; use prepared statements for DB)
    $username   = trim($_POST['user_id'] ?? '');   // UI label: User ID; DB column: username
    $full_name  = trim($_POST['full_name'] ?? '');
    $password   = $_POST['password'] ?? '';
    $confirm    = $_POST['confirm_password'] ?? '';
    $email      = trim($_POST['email'] ?? '');
    $contact_no = trim($_POST['contact_no'] ?? '');
    $user_type  = trim($_POST['user_type'] ?? 'user'); // 'user' | 'agent'
    $gender     = trim($_POST['gender'] ?? '');
    $dob        = trim($_POST['dob'] ?? '');
    $address    = trim($_POST['address'] ?? '');
    $city       = trim($_POST['city'] ?? '');
    $pincode    = trim($_POST['pincode'] ?? '');
    $state      = trim($_POST['state'] ?? '');
    $terms_ok   = isset($_POST['terms']);

    // 2) Normalize user_type to enum('User','Agent')
    $user_type = (strtolower($user_type) === 'agent') ? 'Agent' : 'User';

    // 3) Server-side validation
    if (
        $username === '' || $full_name === '' || $password === '' || $confirm === '' ||
        $email === '' || $contact_no === '' || $gender === '' || $dob === '' ||
        $address === '' || $city === '' || $pincode === '' || $state === ''
    ) {
        $error_message = "Please fill in all required fields.";
    } elseif ($password !== $confirm) {
        $error_message = "Passwords do not match.";
    } elseif (strlen($password) < 6) {
        $error_message = "Password must be at least 6 characters long.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = "Invalid email format.";
    } elseif (!preg_match('/^[7-9][0-9]{9}$/', $contact_no)) {
        $error_message = "Invalid contact number. Must be 10 digits starting with 7, 8, or 9.";
    } elseif (!preg_match('/^[A-Za-z0-9._-]{3,30}$/', $username)) {
        $error_message = "Username must be 3–30 characters long and contain only letters, numbers, dots, underscores, or hyphens (no spaces).";
    } elseif (!preg_match('/^[0-9]{6}$/', $pincode)) {
        $error_message = "Invalid pincode. Must be 6 digits.";
    } elseif (!$terms_ok) {
        $error_message = "You must accept the Terms and Conditions to register.";
    } else {
        // 4) Uniqueness check on username OR email — with guard on prepare()
        $sql_check = "SELECT user_id FROM users WHERE username = ? OR email = ? LIMIT 1";
        $stmt_check = $conn->prepare($sql_check);

        if ($stmt_check === false) {
            $error_message = "Database prepare() failed for uniqueness check. "
                           . "Check db_config.php and your schema. MySQL says: " . $conn->error;
        } else {
            $stmt_check->bind_param("ss", $username, $email);
            $stmt_check->execute();
            $stmt_check->store_result();

            if ($stmt_check->num_rows > 0) {
                $error_message = "This username or email is already registered.";
            } else {
                // 5) Passed checks: generate OTP and stash registration data
                $otp = random_int(100000, 999999);

                $_SESSION['otp'] = $otp;
                $_SESSION['otp_expiry'] = time() + 300; // 5 minutes

                // Pre-hash the password now; verify_otp.php will insert this into `users.password`
                $password_hash = password_hash($password, PASSWORD_DEFAULT);

                $_SESSION['reg_data'] = [
                    'username'      => $username,
                    'full_name'     => $full_name,
                    'password_hash' => $password_hash,
                    'email'         => $email,
                    'contact_no'    => $contact_no,
                    'user_type'     => $user_type, // 'User' | 'Agent'
                    'gender'        => $gender,
                    'dob'           => $dob,
                    'address'       => $address,
                    'city'          => $city,
                    'pincode'       => $pincode,
                    'state'         => $state,
                ];

                // 6) Send OTP email via PHPMailer
                $mail = new PHPMailer(true);
                try {
                    // ====== SMTP SETTINGS (Gmail with STARTTLS on 587) ======
                    $mail->isSMTP();
                    $mail->Host       = 'smtp.gmail.com';
                    $mail->SMTPAuth   = true;


                    $mail->Username   = 'faizansari9558@gmail.com';
                    $mail->Password   = 'uure fhjk ebfs ausx'; 
                    
                    // STARTTLS on 587:
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port       = 587;

                    // If you're on local XAMPP and cert issues occur, allow self-signed:
                    $mail->SMTPOptions = [
                        'ssl' => [
                            'verify_peer'       => false,
                            'verify_peer_name'  => false,
                            'allow_self_signed' => true,
                        ]
                    ];

                    // Optional verbose debugging (for temporary troubleshooting)
                    // $mail->SMTPDebug = 2; // or PHPMailer::DEBUG_SERVER;
                    // $mail->Debugoutput = function($str, $level){ error_log("PHPMailer[$level]: $str"); };

                    // Very important: setFrom must match authenticated account for Gmail
                    $mail->setFrom($mail->Username, 'Railway Reservation System');
                    $mail->addReplyTo($mail->Username, 'Railway Reservation System');

                    $mail->addAddress($email, $full_name);

                    $mail->CharSet = 'UTF-8';
                    $mail->isHTML(true);
                    $mail->Subject = 'Your OTP for Railway Reservation System';
                    $safeName = htmlspecialchars($full_name, ENT_QUOTES, 'UTF-8');
                    $mail->Body    = "Hello {$safeName},<br><br>"
                                   . "Your One-Time Password (OTP) for registration is: <b>{$otp}</b><br><br>"
                                   . "This OTP is valid for 5 minutes. Do not share it with anyone.<br><br>"
                                   . "Thank you,<br>Railway Reservation Team";
                    $mail->AltBody = "Hello {$full_name},\n\nYour OTP is: {$otp}\n\nValid for 5 minutes.";

                    // ====== If you prefer implicit SSL on port 465, use this instead: ======
                    // $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                    // $mail->Port       = 465;

                    if (!$mail->send()) {
                        // Should be caught by Exception, but just in case:
                        $error_message = "Failed to send OTP email. PHPMailer error: " . $mail->ErrorInfo;
                    } else {
                        header("Location: verify_otp.php");
                        exit;
                    }
                } catch (Exception $e) {
                    // Surface PHPMailer error precisely
                    $error_message = "Failed to send OTP email. Mailer Error: {$mail->ErrorInfo}";
                }
            }
            $stmt_check->close();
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
    <title>Registration - Online Railway Ticket Reservation System</title>
    <style>
        :root {
            --primary: #007bff;
            --primary-dark: #0056b3;
            --text: #333;
            --bg: #f4f4f4;
            --white: #fff;
        }
        html, body { height: 100%; }
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            color: var(--text);
            background-color: var(--bg);
            display: flex;
            flex-direction: column;
        }
        /* Header */
        .site-header {
            background: var(--primary);
            color: #fff;
            padding: 14px 20px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.08);
        }
        .site-header .wrap {
            max-width: 1100px;
            margin: 0 auto;
            display: flex; align-items: center; justify-content: space-between; gap: 16px;
        }
        .brand { display: flex; flex-direction: column; line-height: 1.2; }
        .brand .title { font-size: 1.1rem; font-weight: 700; letter-spacing: .2px; }
        .brand .subtitle { font-size: .9rem; opacity: .95; }
        .header-actions a {
            display: inline-block; color: #fff; text-decoration: none; font-weight: 600;
            border: 1px solid rgba(255,255,255,.5); padding: 6px 12px; border-radius: 6px;
        }
        .header-actions a:hover { background: rgba(255,255,255,.12); }

        /* Main */
        main { flex: 1; display: flex; align-items: center; }
        .container {
            background: var(--white);
            padding: 2rem;
            border-radius: 8px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
            width: 100%; max-width: 600px; margin: 32px auto;
        }
        h1 { text-align: center; color: var(--text); margin: 0 0 1rem; }

        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; }
        .form-group { display: flex; flex-direction: column; }
        .form-group.full-width { grid-column: 1 / -1; }
        .form-group label { margin-bottom: 5px; font-weight: bold; color: #555; }
        .form-group input, .form-group select { padding: 10px; border: 1px solid #ccc; border-radius: 4px; font-size: 1rem; background: #fff; }

        .btn {
            background-color: var(--primary); color: white; padding: 12px; border: none; border-radius: 6px;
            cursor: pointer; font-size: 1rem; width: 100%; margin-top: 1rem; font-weight: 700;
        }
        .btn:hover { background-color: var(--primary-dark); }
        .message-error {
            background-color: #f8d7da; color: #721c24; padding: 10px;
            border: 1px solid #f5c6cb; border-radius: 4px; margin-bottom: 1rem; text-align: center;
        }
        .login-link { text-align: center; margin-top: 1rem; }
        .login-link a { color: var(--primary); text-decoration: none; font-weight: 600; }
        .login-link a:hover { text-decoration: underline; }
        .terms { display: flex; align-items: center; gap: 10px; }

        /* Footer */
        .site-footer {
            background: #0f172a; color: #e2e8f0; padding: 18px 20px; margin-top: auto;
        }
        .site-footer .wrap {
            max-width: 1100px; margin: 0 auto;
            display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;
        }
        .site-footer a { color: #93c5fd; text-decoration: none; font-weight: 600; }
        .site-footer a:hover { text-decoration: underline; }
        .footer-small { opacity: .9; font-size: .92rem; }
    </style>
</head>
<body>
    <!-- Header -->
    <header class="site-header" role="banner">
        <div class="wrap">
            <div class="brand">
                <span class="title">Registration of Online Railway Ticket Reservation System</span>
                <span class="subtitle">Create your account to book tickets quickly and securely</span>
            </div>
            <div class="header-actions">
                <a href="user_login.php" title="Go to Login">Login</a>
            </div>
        </div>
    </header>

    <!-- Main -->
    <main role="main">
        <div class="container">
            <h1>Create Your Account</h1>

            <?php if (!empty($error_message)): ?>
                <div class="message-error"><?php echo htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <form action="user_registration.php" method="post" onsubmit="return validateForm()">
                <div class="form-grid">
                    <div class="form-group full-width">
                        <label for="user_type">Account Type</label>
                        <select name="user_type" id="user_type">
                            <option value="user">User/Passenger (10 tickets/month)</option>
                            <option value="agent">Agent (50 tickets/month)</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="user_id">Username</label>
                        <input type="text" name="user_id" id="user_id" placeholder="Create a unique username" required>
                    </div>
                    <div class="form-group">
                        <label for="full_name">Full Name</label>
                        <input type="text" name="full_name" id="full_name" placeholder="Enter your full name" required>
                    </div>
                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" name="email" id="email" placeholder="Enter your email address" required>
                    </div>
                    <div class="form-group">
                        <label for="contact_no">Contact No.</label>
                        <input type="tel" name="contact_no" id="contact_no" placeholder="10 digits, starting with 7-9" required>
                    </div>
                    <div class="form-group">
                        <label for="password">Password (min 6 characters)</label>
                        <input type="password" name="password" id="password" placeholder="Create a password" required>
                    </div>
                    <div class="form-group">
                        <label for="confirm_password">Confirm Password</label>
                        <input type="password" name="confirm_password" id="confirm_password" placeholder="Re-enter your password" required>
                    </div>
                    <div class="form-group">
                        <label for="gender">Gender</label>
                        <select name="gender" id="gender" required>
                            <option value="">Select Gender</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                            <option value="Others">Others</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="dob">Date of Birth</label>
                        <input type="date" name="dob" id="dob" required>
                    </div>
                    <div class="form-group full-width">
                        <label for="address">Address</label>
                        <input type="text" name="address" id="address" placeholder="Enter your address" required>
                    </div>
                    <div class="form-group">
                        <label for="city">City</label>
                        <input type="text" name="city" id="city" placeholder="Enter your city" required>
                    </div>
                    <div class="form-group">
                        <label for="pincode">Pincode</label>
                        <input type="text" name="pincode" id="pincode" placeholder="Enter your pincode" required>
                    </div>
                    <div class="form-group full-width">
                        <label for="state">State</label>
                        <input type="text" name="state" id="state" placeholder="Enter your state" required>
                    </div>
                    <div class="form-group full-width terms">
                        <input type="checkbox" name="terms" id="terms" required>
                        <label for="terms">I agree to the <a href="terms_conditions.php" target="_blank">Terms and Conditions</a></label>
                    </div>
                </div>
                <button type="submit" name="register" class="btn">Register & Send OTP</button>
            </form>

            <div class="login-link">
                <p>Already have an account? <a href="user_login.php">Login here</a></p>
            </div>
        </div>
    </main>

    <!-- Footer -->
    <footer class="site-footer" role="contentinfo">
        <div class="wrap">
            <div class="footer-small">© <?php echo date('Y'); ?> Railway Ticket Reservation System</div>
            <div>
                <a href="terms_conditions.php" target="_blank">Terms & Conditions</a>
                &nbsp;•&nbsp;
                <a href="user_login.php">Login</a>
            </div>
        </div>
    </footer>

    <script>
        (function () {
            function ensureErrorEl(id, afterEl) {
                let el = document.getElementById(id);
                if (!el) {
                    el = document.createElement("div");
                    el.id = id;
                    el.style.color = "red";
                    el.style.fontSize = "0.9rem";
                    el.style.marginTop = "4px";
                    afterEl.insertAdjacentElement("afterend", el);
                }
                return el;
            }
            function clearError(id, inputEl) {
                const el = document.getElementById(id);
                if (el) el.textContent = "";
                if (inputEl) inputEl.style.borderColor = '#ccc';
            }
            window.validateForm = function () {
                let isValid = true;

                const userIdEl = document.getElementById("user_id");
                const fullNameEl = document.getElementById("full_name");
                const emailEl = document.getElementById("email");
                const phoneEl = document.getElementById("contact_no");
                const passwordEl = document.getElementById("password");
                const confirmEl = document.getElementById("confirm_password");

                const userId = (userIdEl?.value || "").trim();
                const name = (fullNameEl?.value || "").trim();
                const email = (emailEl?.value || "").trim();
                const phone = (phoneEl?.value || "").trim();
                const password = passwordEl?.value || "";
                const confirm = confirmEl?.value || "";

                clearError("user_id-error", userIdEl);
                clearError("full_name-error", fullNameEl);
                clearError("email-error", emailEl);
                clearError("phone-error", phoneEl);
                clearError("password-error", passwordEl);
                clearError("confirm_password-error", confirmEl);

                if (!/^[A-Za-z0-9._-]{3,30}$/.test(userId)) {
                    const e = ensureErrorEl("user_id-error", userIdEl);
                    e.textContent = "Username must be 3–30 chars, letters/numbers/._- only.";
                    userIdEl.style.borderColor = 'red';
                    isValid = false;
                }
                if (!/^[A-Za-z\s]+$/.test(name)) {
                    const e = ensureErrorEl("full_name-error", fullNameEl);
                    e.textContent = "Full name can contain only letters and spaces.";
                    fullNameEl.style.borderColor = 'red';
                    isValid = false;
                }
                const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailPattern.test(email)) {
                    const e = ensureErrorEl("email-error", emailEl);
                    e.textContent = "Please enter a valid email address.";
                    emailEl.style.borderColor = 'red';
                    isValid = false;
                }
                if (!/^[7-9][0-9]{9}$/.test(phone)) {
                    const e = ensureErrorEl("phone-error", phoneEl);
                    e.textContent = "Phone must be 10 digits, starting with 7-9.";
                    phoneEl.style.borderColor = 'red';
                    isValid = false;
                }
                if (password.length < 6) {
                    const e = ensureErrorEl("password-error", passwordEl);
                    e.textContent = "Password must be at least 6 characters.";
                    passwordEl.style.borderColor = 'red';
                    isValid = false;
                }
                if (password !== confirm) {
                    const e = ensureErrorEl("confirm_password-error", confirmEl);
                    e.textContent = "Passwords do not match.";
                    confirmEl.style.borderColor = 'red';
                    isValid = false;
                }
                return isValid;
            };
        })();
    </script>
</body>
</html>
