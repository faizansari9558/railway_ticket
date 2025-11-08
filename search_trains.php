<?php
// search_trains.php
require_once 'db_config.php';
// Assuming check_user_login() and connect_db() are defined in db_config.php
check_user_login(); // Ensure the user is logged in

$conn = connect_db();

// 1. Fetch User Data
$user_pk_id = $_SESSION['user_id'];
// Corrected to use 'user_id' for display
$stmt = $conn->prepare("SELECT user_id, full_name, user_type FROM users WHERE user_id = ?"); 
$stmt->bind_param("i", $user_pk_id);
$stmt->execute();
$result = $stmt->get_result();
$user_data = $result->fetch_assoc();
$stmt->close();

// 2. Fetch all stations for dropdowns
$stations = [];
$station_result = $conn->query("SELECT station_id, station_name, station_code FROM stations ORDER BY station_name ASC");
while ($row = $station_result->fetch_assoc()) {
    $stations[] = $row;
}

// 3. Fetch all quotas for dropdown
$quotas = [];
$quota_result = $conn->query("SELECT id, quota_name FROM quota_fares ORDER BY id ASC");
while ($row = $quota_result->fetch_assoc()) {
    $quotas[] = $row;
}

$conn->close();

// Set current date for minimum date validation
$today = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Ticket - Railway Reservation</title>
    <style>
        /* CSS remains unchanged */
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; background-color: #f4f7fa; margin: 0; padding: 0; }
        .header { background-color: #007bff; color: white; padding: 1rem 2rem; box-shadow: 0 2px 5px rgba(0,0,0,0.1); display: flex; justify-content: space-between; align-items: center; }
        .header h1 { margin: 0; font-size: 1.5rem; }
        .header .user-info { font-size: 0.9rem; }
        .header .user-info a { color: #ffc107; text-decoration: none; font-weight: bold; }
        .nav { background-color: #343a40; }
        .nav ul { list-style: none; margin: 0; padding: 0; display: flex; }
        .nav li a { display: block; color: white; padding: 14px 20px; text-decoration: none; transition: background-color 0.2s; }
        .nav li a:hover, .nav li a.active { background-color: #007bff; }
        .container { max-width: 1200px; margin: 2rem auto; padding: 2rem; background: #fff; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        
        .tab-buttons { display: flex; border-bottom: 2px solid #dee2e6; margin-bottom: 1.5rem; }
        .tab-btn { background: none; border: none; padding: 10px 20px; font-size: 1.1rem; cursor: pointer; color: #007bff; margin-bottom: -2px; }
        .tab-btn.active { border-bottom: 2px solid #007bff; font-weight: bold; }
        .tab-content { display: none; }
        .tab-content.active { display: block; }
        
        .search-container { background: #fdfdfd; border: 1px solid #e0e0e0; padding: 2rem; border-radius: 8px; }
        .search-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; align-items: end; }
        .form-group { display: flex; flex-direction: column; }
        .form-group label { margin-bottom: 5px; font-weight: bold; color: #555; }
        .form-group input, .form-group select { padding: 10px; border: 1px solid #ccc; border-radius: 4px; font-size: 1rem; background: #fff; }
        .btn { background-color: #28a745; color: white; padding: 12px 15px; border: none; border-radius: 4px; cursor: pointer; font-size: 1rem; font-weight: bold; width: 100%; }
        .btn:hover { background-color: #218838; }

        .journey-type { display: flex; gap: 20px; margin-bottom: 1rem; }
        .journey-type label { font-weight: bold; }
        
        #search-results { margin-top: 2rem; }
        .loading-msg { text-align: center; color: #777; padding: 2rem; font-size: 1.1rem; }
        .error-msg { background: #f8d7da; color: #721c24; padding: 1rem; border: 1px solid #f5c6cb; border-radius: 4px; text-align: center; }

    </style>
</head>
<body>
    
    <div class="header">
        <h1>Online Railway Ticket Reservation</h1>
        <div class="user-info">
            Logged in as: <strong><?php echo htmlspecialchars($user_data['user_id'] ?? 'User'); ?></strong> | 
            <a href="user_logout.php">Logout</a>
        </div>
    </div>

    <div class="nav">
        <ul>
            <li><a href="user_dashboard.php">Dashboard</a></li>
            <li><a class="active" href="search_trains.php">Booking Ticket</a></li>
            <li><a href="manage_bookings.php">My Bookings / PNR Status</a></li>
        </ul>
    </div>

    <div class="container">
        <h2>Find Your Train</h2>
        
        <div class="tab-buttons">
            <button class="tab-btn active" onclick="openTab('search-by-station')">Search by Station</button>
            <button class="tab-btn" onclick="openTab('search-by-number')">Search by Train No.</button>
        </div>

        <div id="search-by-station" class="tab-content active">
            <div class="search-container">
                <form id="form-station-search">
                    <input type="hidden" name="action" value="search_by_station">
                    
                    <div class="journey-type">
                        <label><input type="radio" name="journey_type" value="Single" checked onchange="toggleReturnDate(false)"> Single Journey</label>
                        <label><input type="radio" name="journey_type" value="Return" onchange="toggleReturnDate(true)"> Return Journey</label>
                    </div>

                    <div class="search-grid">
                        <div class="form-group">
                            <label for="source">From</label>
                            <select name="source" id="source" required>
                                <option value="">Select Source Station</option>
                                <?php foreach ($stations as $station): ?>
                                    <option value="<?php echo $station['station_id']; ?>">
                                        <?php echo htmlspecialchars("{$station['station_name']} ({$station['station_code']})"); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="destination">To</label>
                            <select name="destination" id="destination" required>
                                <option value="">Select Destination Station</option>
                                <?php foreach ($stations as $station): ?>
                                    <option value="<?php echo $station['station_id']; ?>">
                                        <?php echo htmlspecialchars("{$station['station_name']} ({$station['station_code']})"); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="journey_date">Travel Date</label>
                            <input type="date" name="journey_date" id="journey_date" required min="<?php echo $today; ?>">
                        </div>
                        <div class="form-group" id="return-date-group" style="display: none;">
                            <label for="return_date">Return Date</label>
                            <input type="date" name="return_date" id="return_date" min="<?php echo $today; ?>">
                        </div>
                        <div class="form-group">
                            <label for="quota_station">Quota</label>
                            <select name="quota" id="quota_station" required>
                                <?php foreach ($quotas as $quota): ?>
                                    <option value="<?php echo $quota['id']; ?>"><?php echo htmlspecialchars($quota['quota_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>&nbsp;</label>
                            <button type="submit" class="btn">Find Trains</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div id="search-by-number" class="tab-content">
            <div class="search-container">
                <form id="form-number-search">
                    <input type="hidden" name="action" value="search_by_train_no">
                    <div class="search-grid" style="grid-template-columns: 2fr 1fr 1fr 1fr;">
                        <div class="form-group">
                            <label for="train_no">Train Number or Name</label>
                            <input type="text" name="train_no" id="train_no" placeholder="Enter Train No. or Name" required>
                        </div>
                        <div class="form-group">
                            <label for="journey_date_num">Travel Date</label>
                            <input type="date" name="journey_date" id="journey_date_num" required min="<?php echo $today; ?>">
                        </div>
                        <div class="form-group">
                            <label for="quota_num">Quota</label>
                            <select name="quota" id="quota_num" required>
                                <?php foreach ($quotas as $quota): ?>
                                    <option value="<?php echo $quota['id']; ?>"><?php echo htmlspecialchars($quota['quota_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>&nbsp;</label>
                            <button type="submit" class="btn">Find Train</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>


        <div id="search-results">
            </div>
    </div>

    <script>
        // --- JS remains unchanged ---
        function openTab(tabName) {
            let i, tabcontent, tablinks;
            tabcontent = document.getElementsByClassName("tab-content");
            for (i = 0; i < tabcontent.length; i++) {
                tabcontent[i].style.display = "none";
            }
            tablinks = document.getElementsByClassName("tab-btn");
            for (i = 0; i < tablinks.length; i++) {
                tablinks[i].className = tablinks[i].className.replace(" active", "");
            }
            document.getElementById(tabName).style.display = "block";
            if (event && event.currentTarget) {
                event.currentTarget.className += " active";
            }
            document.getElementById('search-results').innerHTML = ''; // Clear results on tab switch
        }

        function toggleReturnDate(show) {
            document.getElementById('return-date-group').style.display = show ? 'block' : 'none';
            document.getElementById('return_date').required = show;
        }

        const resultsDiv = document.getElementById('search-results');
        
        document.getElementById('form-station-search').addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            
            const source = formData.get('source');
            const dest = formData.get('destination');
            if (source === dest) {
                resultsDiv.innerHTML = '<p class="error-msg">Source and Destination cannot be the same.</p>';
                return;
            }
            if (formData.get('journey_type') === 'Return' && formData.get('return_date') < formData.get('journey_date')) {
                 resultsDiv.innerHTML = '<p class="error-msg">Return date must be on or after the travel date.</p>';
                 return;
            }

            performSearch(formData);
        });

        document.getElementById('form-number-search').addEventListener('submit', function(e) {
            e.preventDefault();
            performSearch(new FormData(this));
        });

        function performSearch(formData) {
            resultsDiv.innerHTML = '<p class="loading-msg">Searching for trains...</p>';
            
            fetch('find_trains_ajax.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.text())
            .then(data => {
                resultsDiv.innerHTML = data;
            })
            .catch(error => {
                resultsDiv.innerHTML = '<p class="error-msg">An error occurred while searching. Please try again.</p>';
                console.error('Search Error:', error);
            });
        }
    </script>
</body>
</html>