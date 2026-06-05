<?php
session_start();

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h3>Debug Information:</h3>";

// Check if connect.php exists and can be included
if (file_exists('connect.php')) {
    echo "✓ connect.php file found<br>";
    require_once 'connect.php';
    
    // Check if connection variable exists
    if (isset($conn)) {
        echo "✓ Database connection variable \$conn exists<br>";
        
        // Test the connection
        try {
            $test_query = $conn->query("SELECT 1");
            echo "✓ Database connection is working<br>";
        } catch (Exception $e) {
            echo "✗ Database connection test failed: " . $e->getMessage() . "<br>";
        }
    } else {
        echo "✗ Database connection variable \$conn not found<br>";
    }
} else {
    echo "✗ connect.php file not found<br>";
}

// Check if users table exists
try {
    $stmt = $conn->prepare("DESCRIBE users");
    $stmt->execute();
    $columns = $stmt->fetchAll();
    echo "✓ Users table found with columns: ";
    foreach ($columns as $column) {
        echo $column['Field'] . " ";
    }
    echo "<br>";
} catch (Exception $e) {
    echo "✗ Users table check failed: " . $e->getMessage() . "<br>";
}

// Check if password_resets table exists
try {
    $stmt = $conn->prepare("DESCRIBE password_resets");
    $stmt->execute();
    echo "✓ password_resets table exists<br>";
} catch (Exception $e) {
    echo "✗ password_resets table doesn't exist: " . $e->getMessage() . "<br>";
    echo "<p>You need to create the password_resets table. Run this SQL:</p>";
    echo "<pre>
CREATE TABLE IF NOT EXISTS `password_resets` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `user_id` int(11) NOT NULL,
    `email` varchar(255) NOT NULL,
    `token` varchar(255) NOT NULL,
    `expires_at` datetime NOT NULL,
    `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
    `used` tinyint(1) DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `email` (`email`),
    KEY `token` (`token`),
    KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    </pre>";
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    echo "<h3>Form Processing Debug:</h3>";
    
    $email = $_POST['email'] ?? '';
    echo "Email received: " . htmlspecialchars($email) . "<br>";
    
    if (empty($email)) {
        echo "✗ Email is empty<br>";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo "✗ Email format is invalid<br>";
    } else {
        echo "✓ Email format is valid<br>";
        
        try {
            // Check if email exists in database
            $stmt = $conn->prepare("SELECT id, email, first_name FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            
            if ($user) {
                echo "✓ User found in database: " . htmlspecialchars($user['email']) . "<br>";
            } else {
                echo "✗ No user found with email: " . htmlspecialchars($email) . "<br>";
                echo "Available users in database:<br>";
                
                // Show existing users for debugging
                $stmt = $conn->prepare("SELECT email FROM users LIMIT 5");
                $stmt->execute();
                $users = $stmt->fetchAll();
                foreach ($users as $u) {
                    echo "- " . htmlspecialchars($u['email']) . "<br>";
                }
            }
        } catch (Exception $e) {
            echo "✗ Database query failed: " . $e->getMessage() . "<br>";
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Debug Forgot Password</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .form-container { max-width: 400px; margin-top: 20px; }
        input[type="email"] { width: 100%; padding: 10px; margin: 10px 0; }
        button { padding: 10px 20px; background: #0066cc; color: white; border: none; cursor: pointer; }
    </style>
</head>
<body>
    <div class="form-container">
        <h3>Test Form:</h3>
        <form method="POST">
            <input type="email" name="email" placeholder="Enter email to test" required>
            <button type="submit">Test Reset</button>
        </form>
    </div>
</body>
</html>