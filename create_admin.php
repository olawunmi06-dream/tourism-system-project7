<?php
require_once 'connect.php';

try {
    // First, check if status column exists, if not add it
    $stmt = $conn->query("SHOW COLUMNS FROM users LIKE 'status'");
    if ($stmt->rowCount() == 0) {
        $conn->exec("ALTER TABLE users ADD COLUMN status ENUM('active', 'inactive') DEFAULT 'active' AFTER role");
        echo "Added status column to users table.<br>";
    }
    
    // Now create admin account
    $firstName = 'Admin';
    $lastName = 'User';
    $email = 'admin@exploreandmore.com';
    $phone = '+1234567890';
    $password = password_hash('admin123', PASSWORD_DEFAULT);
    $role = 'admin';
    $status = 'active';
    
    // Check if admin already exists
    $checkStmt = $conn->prepare("SELECT user_id FROM users WHERE email = ? AND role = 'admin'");
    $checkStmt->execute([$email]);
    
    if ($checkStmt->rowCount() > 0) {
        echo "Admin account already exists!<br>";
    } else {
        $stmt = $conn->prepare("INSERT INTO users (first_name, last_name, email, phone, password, role, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
        $stmt->execute([$firstName, $lastName, $email, $phone, $password, $role, $status]);
        echo "Admin account created successfully!<br>";
    }
    
    echo "<strong>Login Credentials:</strong><br>";
    echo "Email: admin@exploreandmore.com<br>";
    echo "Password: admin123<br>";
    echo "<a href='admin/login.php'>Login to Admin Panel</a>";
    
} catch(PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>