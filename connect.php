<?php
// Database connection parameters
$host = "localhost";
$dbname = "online_tourism_management_system_db";
$username = "root";
$password = "";

// Create connection with error handling
try {
    $conn = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    // Set the PDO error mode to exception
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // Set default fetch mode to associative array
    $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    // Log the error to a file instead of displaying it (for production)
    error_log("Connection failed: " . $e->getMessage(), 0);
    // Display a user-friendly message
    die("We're experiencing technical difficulties. Please try again later.");
}

/**
 * Function to sanitize user input
 * @param string $data - The data to be sanitized
 * @return string - The sanitized data
 */
function sanitizeInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}
?>