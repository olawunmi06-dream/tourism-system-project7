<?php
session_start();
require_once 'connect.php';

$response = array();
$token = $_GET['token'] ?? '';
$email = $_GET['email'] ?? '';

// Validate token and email
if (empty($token) || empty($email)) {
    $response['error'] = 'Invalid reset link.';
} else {
    // Check if token is valid and not expired (removed the "used = 0" check)
    try {
        $stmt = $conn->prepare("SELECT * FROM password_resets WHERE token = ? AND email = ? AND expires_at > NOW()");
        $stmt->execute([$token, $email]);
        $reset_record = $stmt->fetch();
        
        if (!$reset_record) {
            $response['error'] = 'Invalid or expired reset link.';
        }
    } catch (Exception $e) {
        $response['error'] = 'An error occurred. Please try again.';
    }
}

// Handle password reset form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($response['error'])) {
    $new_password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    if (empty($new_password) || empty($confirm_password)) {
        $response['error'] = 'Please fill in all fields.';
    } elseif ($new_password !== $confirm_password) {
        $response['error'] = 'Passwords do not match.';
    } elseif (strlen($new_password) < 6) {
        $response['error'] = 'Password must be at least 6 characters long.';
    } else {
        try {
            // Hash the new password
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            
            // Update user password
            $stmt = $conn->prepare("UPDATE users SET password = ? WHERE email = ?");
            $stmt->execute([$hashed_password, $email]);
            
            // Don't mark token as used - allow unlimited resets
            // Users can use the same token multiple times until it expires
            
            $response['success'] = 'Password has been reset successfully! You can reset it again anytime using the same link.';
            
            // Redirect to login page after 5 seconds (increased time to read message)
            header("refresh:5;url=login.php");
            
        } catch (Exception $e) {
            error_log("Password reset error: " . $e->getMessage());
            $response['error'] = 'An error occurred. Please try again.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - EXPLORE AND MORE</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: Arial, sans-serif;
            background-color: #f5f5f5;
            min-height: 100vh;
        }
        
        /* Simple Header */
        .header {
            background-color: #fff;
            padding: 20px 0;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 40px;
        }
        
        .company-name {
            text-align: center;
            font-size: 2.5rem;
            font-weight: bold;
            color: #0066cc;
            font-style: italic;
        }
        
        .auth-container {
            max-width: 500px;
            margin: 0 auto;
            padding: 40px;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }
        
        .auth-header {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .auth-header h1 {
            color: #0066cc;
            margin-bottom: 15px;
            font-size: 2rem;
        }
        
        .auth-header p {
            color: #666;
            line-height: 1.6;
        }
        
        .message {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 4px;
        }
        
        .success-message {
            background-color: #e6f7e6;
            border-left: 4px solid #4CAF50;
            color: #2e7d32;
        }
        
        .error-message {
            background-color: #ffebee;
            border-left: 4px solid #f44336;
            color: #c62828;
        }
        
        .form-group {
            margin-bottom: 25px;
        }
        
        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #333;
        }
        
        input[type="password"] {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 16px;
        }
        
        input[type="password"]:focus {
            border-color: #0066cc;
            outline: none;
        }
        
        .btn {
            width: 100%;
            padding: 14px;
            font-size: 16px;
            font-weight: 600;
            background-color: #0066cc;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            margin-top: 10px;
        }
        
        .btn:hover {
            background-color: #0052a3;
        }
        
        .btn:disabled {
            background-color: #ccc;
            cursor: not-allowed;
        }
        
        .auth-footer {
            text-align: center;
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid #eee;
            color: #666;
        }
        
        .auth-footer a {
            color: #0066cc;
            text-decoration: none;
            font-weight: 500;
        }
        
        .auth-footer a:hover {
            text-decoration: underline;
        }
        
        .reset-again {
            text-align: center;
            margin-top: 20px;
            padding: 15px;
            background-color: #f8f9fa;
            border-radius: 4px;
            border: 1px solid #dee2e6;
        }
        
        .reset-again a {
            color: #0066cc;
            text-decoration: none;
            font-weight: 500;
        }
    </style>
</head>
<body>
    <!-- Simple Header -->
    <div class="header">
        <h1 class="company-name">EXPLORE AND MORE</h1>
    </div>

    <div class="auth-container">
        <div class="auth-header">
            <h1>Reset Your Password</h1>
            <p>Please enter your new password below.</p>
        </div>
        
        <?php if (isset($response['success'])): ?>
            <div class="message success-message">
                <p><?php echo htmlspecialchars($response['success']); ?></p>
                <p>You will be redirected to the login page in 5 seconds...</p>
            </div>
            
            <div class="reset-again">
                <p><strong>Want to change your password again?</strong></p>
                <p><a href="javascript:history.back()">Go back to reset form</a> or <a href="forgot_password.php">Request new reset link</a></p>
            </div>
            
        <?php elseif (isset($response['error'])): ?>
            <div class="message error-message">
                <p><?php echo htmlspecialchars($response['error']); ?></p>
            </div>
        <?php endif; ?>
        
        <?php if (!isset($response['error'])): ?>
        <form class="auth-form" method="POST">
            <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
            <input type="hidden" name="email" value="<?php echo htmlspecialchars($email); ?>">
            
            <div class="form-group">
                <label for="password">New Password*</label>
                <input type="password" id="password" name="password" placeholder="Enter your new password" required minlength="6">
            </div>
            
            <div class="form-group">
                <label for="confirm_password">Confirm New Password*</label>
                <input type="password" id="confirm_password" name="confirm_password" placeholder="Confirm your new password" required minlength="6">
            </div>
            
            <button type="submit" class="btn" <?php echo isset($response['success']) ? 'disabled' : ''; ?>>
                Reset Password
            </button>
            
            <?php if (!isset($response['success'])): ?>
            <div class="reset-again">
                <p><small>You can use this link multiple times to reset your password until it expires (24 hours).</small></p>
            </div>
            <?php endif; ?>
        </form>
        <?php endif; ?>
        
        <div class="auth-footer">
            <p>Remember your password? <a href="login.php">Back to Login</a></p>
        </div>
    </div>
</body>
</html>