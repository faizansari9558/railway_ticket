<?php
require_once 'db_config.php';
check_admin_login(); // Ensure the admin is logged in
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View / Manage Trains</title>
    <style>
        html, body {
            height: 100%;
            margin: 0;
        }
        body {
            font-family: Arial, sans-serif;
            background-color: #f4f7fa;
            display: flex;
            flex-direction: column;
        }
        .header {
            background-color: #007bff;
            color: white;
            padding: 15px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
        .header h1 {
            margin: 0;
            font-size: 1.5em;
        }
        .header-links a {
            color: white;
            text-decoration: none;
            padding: 8px 15px;
            border-radius: 6px;
            background-color: #0056b3;
            margin-left: 10px;
            transition: background-color 0.3s;
        }
        .header-links a:hover {
            background-color: #004499;
        }
        .container {
            flex: 1; /* push footer down */
            padding: 30px;
            max-width: 1400px;
            margin: 0 auto;
            width: 100%;
            box-sizing: border-box;
        }
        h2 {
            color: #333;
            margin-bottom: 20px;
        }
        .form-row {
            display: flex;
            gap: 15px;
            margin-bottom: 20px;
            align-items: center;
        }
        .form-row input[type="text"] {
            flex-grow: 1;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 8px;
            font-size: 1em;
        }
        .form-row a button {
            background-color: #28a745;
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 8px;
            cursor: pointer;
            transition: background-color 0.3s;
            font-weight: bold;
        }
        .form-row a button:hover {
            background-color: #1e7e34;
        }
        #result {
            margin-top: 20px;
            overflow-x: auto;
            background: #fff;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.05);
        }
        #result table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.9em;
            text-align: left;
        }
        #result th, #result td {
            padding: 12px 15px;
            border-bottom: 1px solid #ddd;
        }
        #result th {
            background-color: #f0f0f0;
            font-weight: bold;
            color: #333;
        }
        .action-btn {
            padding: 6px 10px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            color: white;
            font-size: 0.9em;
            margin-right: 5px;
            transition: opacity 0.2s;
        }
        .action-btn:hover { opacity: 0.85; }
        .update-btn { background-color: #ffc107; color: #212529; }
        .delete-btn { background-color: #dc3545; }

        .message-error {
            background-color: #f8d7da;
            color: #721c24;
            padding: 15px;
            margin-top: 10px;
            border: 1px solid #f5c6cb;
            border-radius: 6px;
        }
        .message-info {
            text-align: center;
            color: #777;
            margin: 10px 0 0;
        }

        footer {
            text-align: center;
            padding: 15px;
            background: #007bff;
            color: #fff;
            font-size: 0.9em;
            margin-top: auto; /* sticky bottom */
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>View / Manage Trains</h1>
        <div class="header-links">
            <a href="admin_dashboard.php">Dashboard</a>
            <a href="admin_logout.php">Logout</a>
        </div>
    </div>

    <div class="container">
        <h2>All Trains in System</h2>
        <div class="form-row">
            <input
                id="searchInput"
                type="text"
                placeholder="Type train no, name, source, or destination to search..."
                aria-label="Search trains"
            >
            <a href="add_train.php"><button type="button">Add New Train</button></a>
        </div>

        <div id="result">
            <p class="message-info">Loading train data...</p>
        </div>
    </div>

    <footer>
        &copy; <?php echo date('Y'); ?> Railway Ticket Reservation System |
        Version <?php echo number_format(1.00, 2); ?>
    </footer>

    <script>
        const resultEl = document.getElementById('result');
        const inputEl = document.getElementById('searchInput');

        // Small debounce to avoid spamming the server on every keystroke
        let debounceTimer = null;
        function debounce(fn, delay = 300) {
            return (...args) => {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(() => fn(...args), delay);
            };
        }

        async function searchData(q) {
            try {
                const url = 'load_train_data.php?search=' + encodeURIComponent(q || '');
                const res = await fetch(url, { method: 'GET', credentials: 'same-origin' });
                if (!res.ok) throw new Error('Network response was not ok');
                const html = await res.text();
                resultEl.innerHTML = html; // expecting trusted HTML from your PHP
            } catch (err) {
                resultEl.innerHTML = "<div class='message-error'>Error loading data. Please try again.</div>";
            }
        }

        const debouncedSearch = debounce((e) => searchData(e.target.value), 300);

        inputEl.addEventListener('keyup', debouncedSearch);

        // Safe delete trigger
        function deleteTrain(trainId, trainNo) {
            if (!trainId) return;
            if (confirm(`Are you sure you want to DELETE Train ${trainNo} (ID: ${trainId})? This action cannot be undone.`)) {
                // Use GET as your existing endpoint expects, but encode the id just in case
                window.location.href = `delete_train.php?id=${encodeURIComponent(trainId)}`;
            }
        }

        // Expose delete function to inline onclick (if your load_train_data.php uses it)
        window.deleteTrain = deleteTrain;

        // Initial load
        document.addEventListener('DOMContentLoaded', () => {
            searchData('');
        });
    </script>
</body>
</html>
