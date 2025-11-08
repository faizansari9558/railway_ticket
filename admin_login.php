<?php
require_once 'db_config.php';

// If already logged in, go to dashboard
if (!empty($_SESSION['admin_logged_in'])) {
    redirect_safe('admin_dashboard.php');
}

$login_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Basic input normalization
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $login_error = 'Please enter both username and password.';
    } else {
        try {
            $conn = connect_db();

            // Look up admin by username
            $stmt = $conn->prepare('SELECT admin_id, username, password FROM admins WHERE username = ? LIMIT 1');
            $stmt->bind_param('s', $username);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($row = $result->fetch_assoc()) {
                $stored = $row['password'];

                // Accept hashed (password_hash) or legacy plaintext (from your current dump)
                $ok = password_verify($password, $stored) || hash_equals($stored, $password);

                if ($ok) {
                    // Regenerate session ID to prevent fixation
                    session_regenerate_id(true);
                    $_SESSION['admin_logged_in'] = true;
                    $_SESSION['admin_id'] = (int)$row['admin_id'];
                    $_SESSION['admin_username'] = $row['username'];

                    // Optional: if you want to upgrade plaintext to hash automatically
                    if (!password_get_info($stored)['algo']) {
                        $newHash = password_hash($password, PASSWORD_DEFAULT);
                        $upd = $conn->prepare('UPDATE admins SET password = ? WHERE admin_id = ?');
                        $upd->bind_param('si', $newHash, $row['admin_id']);
                        $upd->execute();
                        $upd->close();
                    }

                    $stmt->close();
                    $conn->close();
                    redirect_safe('admin_dashboard.php');
                } else {
                    $login_error = 'Invalid username or password.';
                }
            } else {
                $login_error = 'Invalid username or password.';
            }

            if (isset($stmt) && $stmt instanceof mysqli_stmt) $stmt->close();
            if (isset($conn) && $conn instanceof mysqli) $conn->close();
        } catch (Throwable $e) {
            // In production, log $e->getMessage()
            $login_error = 'Unable to process login right now. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login - Railway System</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #f0f2f5;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
        }
        .login-container {
            background: #fff;
            padding: 40px;
            border-radius: 12px;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 400px;
            text-align: center;
        }
        .login-container h2 {
            margin-bottom: 30px;
            color: #333;
        }
        .input-group {
            margin-bottom: 20px;
            text-align: left;
        }
        .input-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
            color: #555;
        }
        .input-group input {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 8px;
            box-sizing: border-box;
            font-size: 16px;
        }
        .login-btn {
            width: 100%;
            padding: 12px;
            background-color: #007bff;
            color: white;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 18px;
            transition: background-color 0.3s, transform 0.1s;
        }
        .login-btn:hover {
            background-color: #0056b3;
            transform: translateY(-1px);
        }
        .error-message {
            color: #dc3545;
            margin-top: 15px;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <h2>Admin Panel Login</h2>
        <form method="post" action="admin_login.php" autocomplete="off" novalidate>
            <div class="input-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" required autofocus>
            </div>
            <div class="input-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required>
            </div>
            <button type="submit" class="login-btn">Log In</button>
            <?php if (!empty($login_error)): ?>
                <p class="error-message"><?php echo htmlspecialchars($login_error, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
        </form>
    </div>
</body>
</html>
