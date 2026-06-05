<?php
// Start session for flash messages
session_start();

// Include database connection
require_once 'connect.php';

// Initialize variables
$email = '';
$response = array();

// Function to generate random token
function generateToken($length = 32) {
    return bin2hex(random_bytes($length / 2));
}

// Process form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Validate email
    if (empty($_POST['email'])) {
        $response['status'] = 'error';
        $response['message'] = 'Email address is required';
    } else {
        $email = sanitizeInput($_POST['email']);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $response['status'] = 'error';
            $response['message'] = 'Invalid email format';
        } else {
            try {
                // Check if email already exists
                $checkStmt = $conn->prepare("SELECT id, confirmed FROM subscribers WHERE email = :email");
                $checkStmt->bindParam(':email', $email);
                $checkStmt->execute();
                
                if ($checkStmt->rowCount() > 0) {
                    $existing = $checkStmt->fetch();
                    if ($existing['confirmed'] == 1) {
                        $response['status'] = 'info';
                        $response['message'] = 'You are already subscribed to our newsletter!';
                    } else {
                        $response['status'] = 'info';
                        $response['message'] = 'Your email is already registered. Please check your inbox for confirmation.';
                    }
                } else {
                    // Generate unique token
                    $token = generateToken();
                    
                    // Insert new subscriber
                    $stmt = $conn->prepare("INSERT INTO subscribers (email, token, confirmed) VALUES (:email, :token, 0)");
                    $stmt->bindParam(':email', $email);
                    $stmt->bindParam(':token', $token);
                    
                    if ($stmt->execute()) {
                        $response['status'] = 'success';
                        $response['message'] = 'Thank you for subscribing! You have been added to our newsletter.';
                    } else {
                        $response['status'] = 'error';
                        $response['message'] = 'Failed to subscribe. Please try again.';
                    }
                }
                
            } catch (PDOException $e) {
                error_log("Newsletter subscription error: " . $e->getMessage());
                $response['status'] = 'error';
                $response['message'] = 'An error occurred. Please try again later.';
            }
        }
    }
    
    // Handle AJAX requests
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode($response);
        exit();
    }
    
    // Handle regular form submission - redirect back with message
    $_SESSION['newsletter_message'] = $response['message'];
    $_SESSION['newsletter_status'] = $response['status'];
    
    // Redirect back to referring page or home
    $redirect_url = isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : 'index.php';
    header("Location: " . $redirect_url);
    exit();
    
} else {
    // If not POST request, redirect to home
    header("Location: index.php");
    exit();
}
?>