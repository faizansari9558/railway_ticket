<?php
require_once 'db_config.php';
$conn = connect_db();

// Fetch latest Terms & Conditions version
$stmt = $conn->prepare("SELECT version, content, updated_at FROM terms_conditions ORDER BY version DESC LIMIT 1");
$stmt->execute();
$result = $stmt->get_result();
$terms = $result->fetch_assoc();
$stmt->close();
$conn->close();

// Function to compact spacing (remove too many blank lines)
function compactText($text) {
    // Replace 3+ newlines with just 2 (so there's a visible but tight break)
    $text = preg_replace("/\n{3,}/", "\n\n", $text);
    return trim($text);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Terms and Conditions - Railway Reservation</title>
    <style>
        :root {
            --primary: #007bff;
            --text: #333;
            --bg: #f9fafb;
            --border: #e5e7eb;
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.3;
            margin: 0;
            padding: 40px 20px;
        }
        .container {
            background: #fff;
            max-width: 800px;
            margin: 0 auto;
            padding: 32px 40px;
            border-radius: 8px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.08);
        }
        h1 {
            color: var(--primary);
            border-bottom: 2px solid var(--border);
            padding-bottom: 8px;
            margin-top: 0;
            text-align: center;
        }
        .version-info {
            text-align: center;
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 1.2rem;
        }
        .content-container {
            font-size: 1rem;
            color: #222;
            white-space: pre-line;
            text-align: justify;
            line-height: 1.5;
        }
        .content-container p {
            margin: 0.5rem 0; /* Reduced spacing between paragraphs */
        }
        .btn-close {
            display: block;
            margin: 1.5rem auto 0;
            background-color: var(--primary);
            color: #fff;
            border: none;
            border-radius: 6px;
            padding: 10px 20px;
            cursor: pointer;
            font-size: 1rem;
            transition: background-color 0.25s;
        }
        .btn-close:hover {
            background-color: #0056b3;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Terms and Conditions</h1>

        <?php if ($terms): ?>
            <p class="version-info">
                Version <strong><?php echo htmlspecialchars($terms['version']); ?></strong> 
                &nbsp;|&nbsp; Updated on 
                <strong><?php echo date('F j, Y', strtotime($terms['updated_at'])); ?></strong>
            </p>
            <div class="content-container">
                <?php echo nl2br(htmlspecialchars(compactText($terms['content']))); ?>
            </div>
        <?php else: ?>
            <p style="text-align:center; color:#cc0000;">Could not load Terms and Conditions at this time.</p>
        <?php endif; ?>

        <button class="btn-close" onclick="window.close()">Close Window</button>
    </div>
</body>
</html>
