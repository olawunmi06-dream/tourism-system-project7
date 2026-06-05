<?php
session_start();
require_once 'connect.php';

$response = array();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = trim($_POST['email']);
    
    if (empty($email)) {
        $response['success'] = false;
        $response['message'] = 'Email is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $response['success'] = false;
        $response['message'] = 'Please enter a valid email address.';
    } else {
        try {
            // First, let's find out what columns exist in the users table
            $stmt = $conn->prepare("DESCRIBE users");
            $stmt->execute();
            $columns = $stmt->fetchAll();
            
            $available_columns = array_column($columns, 'Field');
            
            // Determine which ID column to use
            $id_column = 'id';
            if (in_array('user_id', $available_columns)) {
                $id_column = 'user_id';
            } elseif (in_array('ID', $available_columns)) {
                $id_column = 'ID';
            }
            
            // Determine which name column to use
            $name_column = 'email'; // fallback to email if no name column
            if (in_array('first_name', $available_columns)) {
                $name_column = 'first_name';
            } elseif (in_array('name', $available_columns)) {
                $name_column = 'name';
            } elseif (in_array('full_name', $available_columns)) {
                $name_column = 'full_name';
            } elseif (in_array('username', $available_columns)) {
                $name_column = 'username';
            }
            
            // Build the query dynamically
            $query = "SELECT $id_column, email, $name_column FROM users WHERE email = ?";
            
            // Add status check if status column exists
            if (in_array('status', $available_columns)) {
                $query .= " AND status = 'active'";
            }
            
            $stmt = $conn->prepare($query);
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            
            if ($user) {
                // Generate reset token
                $reset_token = bin2hex(random_bytes(32));
                $expires_at = date('Y-m-d H:i:s', strtotime('+24 hours')); // Extended to 24 hours
                
                // Try to insert into password_resets table
                try {
                    $stmt = $conn->prepare("DESCRIBE password_resets");
                    $stmt->execute();
                    $table_exists = true;
                } catch (Exception $e) {
                    $table_exists = false;
                }
                
                if ($table_exists) {
                    // Delete any existing tokens for this email (allow fresh start each time)
                    $stmt = $conn->prepare("DELETE FROM password_resets WHERE email = ?");
                    $stmt->execute([$email]);
                    
                    // Insert new reset token
                    $stmt = $conn->prepare("INSERT INTO password_resets (user_id, email, token, expires_at, created_at) VALUES (?, ?, ?, ?, NOW())");
                    $stmt->execute([$user[$id_column], $email, $reset_token, $expires_at]);
                }
                
                // Redirect to reset password page with token
                $reset_url = "reset-password.php?token=" . $reset_token . "&email=" . urlencode($email);
                header("Location: " . $reset_url);
                exit();
                
            } else {
                // Don't reveal if email exists or not for security
                $response['success'] = true;
                $response['message'] = 'If an account with that email exists, a password reset link has been sent.';
            }
            
        } catch (Exception $e) {
            error_log("Forgot password error: " . $e->getMessage());
            $response['success'] = false;
            $response['message'] = 'An error occurred. Please try again later.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - EXPLORE AND MORE</title>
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
        
        input[type="email"] {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 16px;
        }
        
        input[type="email"]:focus {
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
    </style>
</head>
<body>
    <!-- Simple Header -->
    <div class="header">
        <h1 class="company-name">EXPLORE AND MORE</h1>
    </div>

    <div class="auth-container">
        <div class="auth-header">
            <h1>Forgot Password</h1>
            <p>Enter your email address below and we'll send you a link to reset your password.</p>
        </div>
        
        <?php if (isset($response['message'])): ?>
            <div class="message <?php echo $response['success'] ? 'success-message' : 'error-message'; ?>">
                <p><?php echo htmlspecialchars($response['message']); ?></p>
            </div>
        <?php endif; ?>
        
        <form class="auth-form" method="POST">
            <div class="form-group">
                <label for="email">Email Address*</label>
                <input type="email" id="email" name="email" placeholder="Enter your registered email" required value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
            </div>
            
            <button type="submit" class="btn">Send Reset Link</button>
            
            <div class="auth-footer">
                <p>Remember your password? <a href="login.php">Back to Login</a></p>
            </div>
        </form>
    </div>
</body>
</html>