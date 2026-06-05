<?php
// Start session
session_start();

// Include database connection
require_once 'connect.php';

// Function to log logout events
function logLogoutEvent($conn, $logoutType = 'manual') {
    try {
        // Get user information from session
        $userId = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
        $email = isset($_SESSION['email']) ? $_SESSION['email'] : null;
        
        // Get IP address and user agent
        $ipAddress = $_SERVER['REMOTE_ADDR'];
        $userAgent = $_SERVER['HTTP_USER_AGENT'];
        
        // Get session ID
        $sessionId = session_id();
        
        // Prepare SQL statement
        $stmt = $conn->prepare("INSERT INTO logout_logs (user_id, email, ip_address, user_agent, session_id, logout_type) 
                               VALUES (:user_id, :email, :ip_address, :user_agent, :session_id, :logout_type)");
        
        // Bind parameters
        $stmt->bindParam(':user_id', $userId);
        $stmt->bindParam(':email', $email);
        $stmt->bindParam(':ip_address', $ipAddress);
        $stmt->bindParam(':user_agent', $userAgent);
        $stmt->bindParam(':session_id', $sessionId);
        $stmt->bindParam(':logout_type', $logoutType);
        
        // Execute statement
        $stmt->execute();
        
        return true;
    } catch(PDOException $e) {
        error_log("Logout log error: " . $e->getMessage(), 0);
        return false;
    }
}

// Log the logout event before destroying the session
if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
    logLogoutEvent($conn);
}

// Unset all session variables
$_SESSION = array();

// Destroy the session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Clear remember me cookies if they exist
if (isset($_COOKIE['remember_token'])) {
    setcookie('remember_token', '', time() - 3600, '/');
}
if (isset($_COOKIE['user_email'])) {
    setcookie('user_email', '', time() - 3600, '/');
}

// Destroy the session
session_destroy();

// Redirect to welcome page
header("Location: login.php");
exit();
?>
