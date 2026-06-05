<?php
// Start session
session_start();

// Include database connection
require_once 'connect.php';

// Simple authentication (you should implement proper admin authentication)
$isAdmin = isset($_SESSION['is_admin']) && $_SESSION['is_admin'] === true;

// For demo purposes, you can set this to true or implement proper admin login
// $isAdmin = true; // Uncomment this line for testing

if (!$isAdmin) {
    // Simple admin login form
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_password'])) {
        // Change this password to something secure
        if ($_POST['admin_password'] === 'admin123') {
            $_SESSION['is_admin'] = true;
            header("Location: admin-contact-viewer.php");
            exit;
        } else {
            $loginError = "Invalid password";
        }
    }
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>Admin Login - Contact Viewer</title>
        <style>
            body { font-family: Arial, sans-serif; margin: 50px; }
            .login-form { max-width: 300px; margin: 0 auto; padding: 20px; border: 1px solid #ddd; border-radius: 5px; }
            input[type="password"] { width: 100%; padding: 10px; margin: 10px 0; }
            button { width: 100%; padding: 10px; background: #0066cc; color: white; border: none; border-radius: 3px; }
            .error { color: red; margin: 10px 0; }
        </style>
    </head>
    <body>
        <div class="login-form">
            <h2>Admin Login</h2>
            <?php if (isset($loginError)): ?>
                <div class="error"><?php echo $loginError; ?></div>
            <?php endif; ?>
            <form method="POST">
                <input type="password" name="admin_password" placeholder="Admin Password" required>
                <button type="submit">Login</button>
            </form>
            <p><small>Default password: admin123</small></p>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// Admin is logged in, show the contact viewer
$view = $_GET['view'] ?? 'database';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 10;
$offset = ($page - 1) * $limit;

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Messages Admin - EXPLORE AND MORE</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 20px;
            background-color: #f5f5f5;
        }
        .header {
            background: #0066cc;
            color: white;
            padding: 20px;
            margin: -20px -20px 20px -20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .nav-tabs {
            display: flex;
            margin-bottom: 20px;
            border-bottom: 2px solid #ddd;
        }
        .nav-tab {
            padding: 10px 20px;
            background: #f9f9f9;
            border: 1px solid #ddd;
            border-bottom: none;
            cursor: pointer;
            text-decoration: none;
            color: #333;
        }
        .nav-tab.active {
            background: white;
            border-bottom: 2px solid white;
            margin-bottom: -2px;
        }
        .content {
            background: white;
            padding: 20px;
            border-radius: 5px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        .message-card {
            border: 1px solid #ddd;
            margin-bottom: 15px;
            border-radius: 5px;
            overflow: hidden;
        }
        .message-header {
            background: #f9f9f9;
            padding: 15px;
            border-bottom: 1px solid #ddd;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .message-body {
            padding: 15px;
        }
        .message-meta {
            font-size: 0.9em;
            color: #666;
        }
        .status-badge {
            padding: 3px 8px;
            border-radius: 3px;
            font-size: 0.8em;
            font-weight: bold;
        }
        .status-database { background: #d4edda; color: #155724; }
        .status-file { background: #fff3cd; color: #856404; }
        .status-both { background: #cce5ff; color: #004085; }
        .pagination {
            margin-top: 20px;
            text-align: center;
        }
        .pagination a {
            display: inline-block;
            padding: 8px 12px;
            margin: 0 2px;
            background: #f9f9f9;
            border: 1px solid #ddd;
            text-decoration: none;
            color: #333;
        }
        .pagination a.active {
            background: #0066cc;
            color: white;
        }
        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        .stat-card {
            background: white;
            padding: 15px;
            border-radius: 5px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            text-align: center;
        }
        .stat-number {
            font-size: 2em;
            font-weight: bold;
            color: #0066cc;
        }
        .file-list {
            max-height: 400px;
            overflow-y: auto;
            border: 1px solid #ddd;
            border-radius: 5px;
        }
        .file-item {
            padding: 10px;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .file-item:hover {
            background: #f9f9f9;
        }
        .btn {
            padding: 5px 10px;
            background: #0066cc;
            color: white;
            text-decoration: none;
            border-radius: 3px;
            font-size: 0.9em;
        }
        .btn:hover {
            background: #0052a3;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>Contact Messages Admin Panel</h1>
        <div>
            <a href="index.php" style="color: white; text-decoration: none; margin-right: 20px;">← Back to Website</a>
            <a href="?logout=1" style="color: white; text-decoration: none;">Logout</a>
        </div>
    </div>

    <?php
    // Handle logout
    if (isset($_GET['logout'])) {
        session_destroy();
        header("Location: admin-contact-viewer.php");
        exit;
    }
    ?>

    <div class="nav-tabs">
        <a href="?view=database" class="nav-tab <?php echo $view === 'database' ? 'active' : ''; ?>">Database Messages</a>
        <a href="?view=files" class="nav-tab <?php echo $view === 'files' ? 'active' : ''; ?>">File Backups</a>
        <a href="?view=stats" class="nav-tab <?php echo $view === 'stats' ? 'active' : ''; ?>">Statistics</a>
    </div>

    <div class="content">
        <?php if ($view === 'database'): ?>
            <h2>Database Messages</h2>
            <?php
            try {
                // Check if table exists
                $tableCheck = $conn->query("SHOW TABLES LIKE 'contact_messages'");
                if ($tableCheck->rowCount() == 0) {
                    echo "<p>No contact_messages table found in database.</p>";
                } else {
                    // Get total count
                    $countStmt = $conn->query("SELECT COUNT(*) as total FROM contact_messages");
                    $totalMessages = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
                    
                    // Get messages with pagination
                    $stmt = $conn->prepare("
                        SELECT * FROM contact_messages 
                        ORDER BY submission_date DESC 
                        LIMIT :limit OFFSET :offset
                    ");
                    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
                    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
                    $stmt->execute();
                    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    echo "<p>Total messages in database: <strong>$totalMessages</strong></p>";
                    
                    if (empty($messages)) {
                        echo "<p>No messages found in database.</p>";
                    } else {
                        foreach ($messages as $msg) {
                            echo "<div class='message-card'>";
                            echo "<div class='message-header'>";
                            echo "<div>";
                            echo "<strong>" . htmlspecialchars($msg['name']) . "</strong> ";
                            echo "<span class='message-meta'>(" . htmlspecialchars($msg['email']) . ")</span><br>";
                            echo "<span class='message-meta'>ID: " . htmlspecialchars($msg['message_id']) . " | " . date('M j, Y g:i A', strtotime($msg['submission_date'])) . "</span>";
                            echo "</div>";
                            echo "<span class='status-badge status-database'>Database</span>";
                            echo "</div>";
                            echo "<div class='message-body'>";
                            echo "<h4>" . htmlspecialchars($msg['subject']) . "</h4>";
                            echo "<p>" . nl2br(htmlspecialchars($msg['message'])) . "</p>";
                            echo "</div>";
                            echo "</div>";
                        }
                        
                        // Pagination
                        $totalPages = ceil($totalMessages / $limit);
                        if ($totalPages > 1) {
                            echo "<div class='pagination'>";
                            for ($i = 1; $i <= $totalPages; $i++) {
                                $activeClass = ($i === $page) ? 'active' : '';
                                echo "<a href='?view=database&page=$i' class='$activeClass'>$i</a>";
                            }
                            echo "</div>";
                        }
                    }
                }
            } catch (PDOException $e) {
                echo "<p style='color: red;'>Database error: " . htmlspecialchars($e->getMessage()) . "</p>";
            }
            ?>

        <?php elseif ($view === 'files'): ?>
            <h2>File Backups</h2>
            <?php
            $logDir = 'contact_logs';
            if (!is_dir($logDir)) {
                echo "<p>No contact_logs directory found.</p>";
            } else {
                $files = glob($logDir . '/contact_*.txt');
                if (empty($files)) {
                    echo "<p>No contact log files found.</p>";
                } else {
                    // Sort files by modification time (newest first)
                    usort($files, function($a, $b) {
                        return filemtime($b) - filemtime($a);
                    });
                    
                    echo "<p>Total backup files: <strong>" . count($files) . "</strong></p>";
                    echo "<div class='file-list'>";
                    
                    foreach ($files as $file) {
                        $filename = basename($file);
                        $filesize = filesize($file);
                        $modified = date('M j, Y g:i A', filemtime($file));
                        
                        echo "<div class='file-item'>";
                        echo "<div>";
                        echo "<strong>$filename</strong><br>";
                        echo "<span class='message-meta'>$modified | " . number_format($filesize) . " bytes</span>";
                        echo "</div>";
                        echo "<a href='?view=files&read=" . urlencode($filename) . "' class='btn'>View</a>";
                        echo "</div>";
                    }
                    echo "</div>";
                    
                    // Show file content if requested
                    if (isset($_GET['read'])) {
                        $readFile = $logDir . '/' . basename($_GET['read']);
                        if (file_exists($readFile)) {
                            echo "<h3>File Content: " . htmlspecialchars(basename($_GET['read'])) . "</h3>";
                            echo "<pre style='background: #f9f9f9; padding: 15px; border-radius: 5px; white-space: pre-wrap;'>";
                            echo htmlspecialchars(file_get_contents($readFile));
                            echo "</pre>";
                        }
                    }
                }
            }
            ?>

        <?php elseif ($view === 'stats'): ?>
            <h2>Statistics</h2>
            <div class="stats">
                <?php
                // Database stats
                try {
                    $tableCheck = $conn->query("SHOW TABLES LIKE 'contact_messages'");
                    if ($tableCheck->rowCount() > 0) {
                        $dbCount = $conn->query("SELECT COUNT(*) as total FROM contact_messages")->fetch()['total'];
                        $dbToday = $conn->query("SELECT COUNT(*) as total FROM contact_messages WHERE DATE(submission_date) = CURDATE()")->fetch()['total'];
                    } else {
                        $dbCount = 0;
                        $dbToday = 0;
                    }
                } catch (PDOException $e) {
                    $dbCount = 'Error';
                    $dbToday = 'Error';
                }
                
                // File stats
                $logDir = 'contact_logs';
                $fileCount = 0;
                $filesToday = 0;
                if (is_dir($logDir)) {
                    $files = glob($logDir . '/contact_*.txt');
                    $fileCount = count($files);
                    
                    $today = date('Ymd');
                    foreach ($files as $file) {
                        if (strpos(basename($file), $today) !== false) {
                            $filesToday++;
                        }
                    }
                }
                ?>
                
                <div class="stat-card">
                    <div class="stat-number"><?php echo $dbCount; ?></div>
                    <div>Total Database Messages</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-number"><?php echo $dbToday; ?></div>
                    <div>Database Messages Today</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-number"><?php echo $fileCount; ?></div>
                    <div>Total File Backups</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-number"><?php echo $filesToday; ?></div>
                    <div>File Backups Today</div>
                </div>
            </div>
            
            <h3>Recent Activity</h3>
            <?php
            // Show recent messages from both sources
            $recentMessages = [];
            
            // Get recent database messages
            try {
                if ($tableCheck->rowCount() > 0) {
                    $stmt = $conn->query("SELECT message_id, name, email, subject, submission_date, 'database' as source FROM contact_messages ORDER BY submission_date DESC LIMIT 5");
                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $recentMessages[] = $row;
                    }
                }
            } catch (PDOException $e) {
                // Ignore database errors for stats
            }
            
            // Get recent file messages
            if (is_dir($logDir)) {
                $files = glob($logDir . '/contact_*.txt');
                usort($files, function($a, $b) {
                    return filemtime($b) - filemtime($a);
                });
                
                foreach (array_slice($files, 0, 5) as $file) {
                    $content = file_get_contents($file);
                    if (preg_match('/Message ID: (MSG\d+)/', $content, $matches)) {
                        $messageId = $matches[1];
                        preg_match('/Name: (.+)/', $content, $nameMatches);
                        preg_match('/Email: (.+)/', $content, $emailMatches);
                        preg_match('/Subject: (.+)/', $content, $subjectMatches);
                        
                        $recentMessages[] = [
                            'message_id' => $messageId,
                            'name' => $nameMatches[1] ?? 'Unknown',
                            'email' => $emailMatches[1] ?? 'Unknown',
                            'subject' => $subjectMatches[1] ?? 'Unknown',
                            'submission_date' => date('Y-m-d H:i:s', filemtime($file)),
                            'source' => 'file'
                        ];
                    }
                }
            }
            
            // Sort by date and show recent
            usort($recentMessages, function($a, $b) {
                return strtotime($b['submission_date']) - strtotime($a['submission_date']);
            });
            
            foreach (array_slice($recentMessages, 0, 10) as $msg) {
                $statusClass = $msg['source'] === 'database' ? 'status-database' : 'status-file';
                echo "<div class='message-card'>";
                echo "<div class='message-header'>";
                echo "<div>";
                echo "<strong>" . htmlspecialchars($msg['name']) . "</strong> ";
                echo "<span class='message-meta'>(" . htmlspecialchars($msg['email']) . ")</span><br>";
                echo "<span class='message-meta'>ID: " . htmlspecialchars($msg['message_id']) . " | " . date('M j, Y g:i A', strtotime($msg['submission_date'])) . "</span>";
                echo "</div>";
                echo "<span class='status-badge $statusClass'>" . ucfirst($msg['source']) . "</span>";
                echo "</div>";
                echo "<div class='message-body'>";
                echo "<h4>" . htmlspecialchars($msg['subject']) . "</h4>";
                echo "</div>";
                echo "</div>";
            }
            ?>
        <?php endif; ?>
    </div>
</body>
</html>