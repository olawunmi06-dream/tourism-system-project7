<?php
// Start session
session_start();

// Include database connection
require_once 'connect.php';

// Function to log login attempts
function logLoginAttempt($conn, $userId, $email, $status, $failureReason = null) {
    try {
        // Get IP address
        $ipAddress = $_SERVER['REMOTE_ADDR'];
        
        // Get user agent
        $userAgent = $_SERVER['HTTP_USER_AGENT'];
        
        // Get session ID
        $sessionId = session_id();
        
        // Prepare SQL statement
        $stmt = $conn->prepare("INSERT INTO login_logs (user_id, email, ip_address, user_agent, status, failure_reason, session_id) 
                               VALUES (:user_id, :email, :ip_address, :user_agent, :status, :failure_reason, :session_id)");
        
        // Bind parameters
        $stmt->bindParam(':user_id', $userId);
        $stmt->bindParam(':email', $email);
        $stmt->bindParam(':ip_address', $ipAddress);
        $stmt->bindParam(':user_agent', $userAgent);
        $stmt->bindParam(':status', $status);
        $stmt->bindParam(':failure_reason', $failureReason);
        $stmt->bindParam(':session_id', $sessionId);
        
        // Execute statement
        $stmt->execute();
        
        return true;
    } catch(PDOException $e) {
        error_log("Login log error: " . $e->getMessage(), 0);
        return false;
    }
}

// Initialize variables
$email = $password = "";
$errors = [];
$loginSuccess = false;

// Check if user is already logged in
if (isset($_SESSION['user_id'])) {
    // Redirect to index page
    header("Location: index.php");
    exit();
}

// Check for registration success message
$registrationSuccess = isset($_SESSION['registration_success']) && $_SESSION['registration_success'] === true;
if ($registrationSuccess) {
    // Clear the session variable
    unset($_SESSION['registration_success']);
}

// Process form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Validate email
    if (empty($_POST["email"])) {
        $errors["email"] = "Email is required";
    } else {
        $email = sanitizeInput($_POST["email"]);
    }

    // Validate password
    if (empty($_POST["password"])) {
        $errors["password"] = "Password is required";
    } else {
        $password = $_POST["password"]; // Don't sanitize password
    }

    // If no validation errors, attempt to authenticate
    if (empty($errors)) {
        try {
            // Prepare SQL statement
            $stmt = $conn->prepare("SELECT user_id, first_name, last_name, email, password, role FROM users WHERE email = :email");
            $stmt->bindParam(':email', $email);
            $stmt->execute();
            
            // Check if user exists
            if ($stmt->rowCount() > 0) {
                $user = $stmt->fetch(); 
                
                // Verify password
                if (password_verify($password, $user['password'])) {
                    // Password is correct, start a new session
                    session_regenerate_id(true); // Prevent session fixation attacks
                    
                    // Store user data in session
                    $_SESSION['user_id'] = $user['user_id'];
                    $_SESSION['first_name'] = $user['first_name'];
                    $_SESSION['last_name'] = $user['last_name'];
                    $_SESSION['email'] = $user['email'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['logged_in'] = true;
                    
                    // Log successful login
                    logLoginAttempt($conn, $user['user_id'], $email, 'success');
                    
                    // Handle remember me functionality if checked
                    if (isset($_POST['remember']) && $_POST['remember'] == 'on') {
                        // Set cookies that expire in 30 days
                        $token = bin2hex(random_bytes(32)); // Generate a secure token
                        setcookie('remember_token', $token, time() + (86400 * 30), "/"); // 30 days
                        setcookie('user_email', $email, time() + (86400 * 30), "/"); // 30 days
                    }
                    
                    // Set login success flag
                    $loginSuccess = true;
                    
                    // Redirect to index page
                    header("Location: index.php");
                    exit();
                } else {
                    // Password is incorrect
                    $errors["login"] = "Invalid email or password";
                    
                    // Log failed login attempt
                    logLoginAttempt($conn, 0, $email, 'failed', 'Invalid password');
                }
            } else {
                // User does not exist
                $errors["login"] = "Invalid email or password";
                
                // Log failed login attempt
                logLoginAttempt($conn, 0, $email, 'failed', 'User not found');
            }
        } catch(PDOException $e) {
            error_log("Login error: " . $e->getMessage(), 0);
            $errors["db"] = "Login failed. Please try again later.";
            
            // Log database error
            logLoginAttempt($conn, 0, $email, 'error', 'Database error: ' . $e->getMessage());
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - EXPLORE AND MORE</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* Modern Color Variables */
        :root {
            --primary-blue: #0066cc;
            --primary-blue-dark: #0055aa;
            --primary-blue-light: #e6f0ff;
            --primary-blue-lighter: #f0f7ff;
            --primary-blue-gradient-start: #0066cc;
            --primary-blue-gradient-end: #004999;
            --accent-gold: #FFD700;
            --accent-coral: #FF6B6B;
            --text-light: #ffffff;
            --text-dark: #333333;
            --error-color: #dc3545;
            --success-color: #28a745;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

        body {
            background-color: #f5f5f5;
            overflow-x: hidden;
            min-height: 100vh;
        }

        /* Header */
        header {
            background-color: rgba(0, 0, 0, 0.2);
            backdrop-filter: blur(10px);
            position: fixed;
            width: 100%;
            top: 0;
            z-index: 1000;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        header .container {
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px 5%;
            max-width: 1200px;
            margin: 0 auto;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .logo h1 {
            font-size: 2rem;
            color: var(--text-light);
            font-style: italic;
            font-weight: 700;
            text-shadow: 1px 1px 3px rgba(0, 0, 0, 0.3);
        }

        .logo-icon {
            font-size: 2rem;
            color: var(--accent-gold);
        }

        /* Main Container with Background */
        .login-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 100px 20px 20px;
            background: linear-gradient(135deg, var(--primary-blue-gradient-start), var(--primary-blue-gradient-end));
            position: relative;
            overflow: hidden;
        }

        /* Parallax Background */
        .parallax-bg {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: 
    url('https://images.unsplash.com/photo-1469474968028-56623f02e42e?ixlib=rb-4.0.3&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D&auto=format&fit=crop&w=1920&q=80');
            background-size: cover;
            background-position: center;
            background-attachment: fixed;
            opacity: 0.15;
            z-index: 0;
        }

        /* Floating Elements */
        .floating-elements {
            position: absolute;
            width: 100%;
            height: 100%;
            top: 0;
            left: 0;
            pointer-events: none;
            z-index: 1;
            overflow: hidden;
        }

        .floating-element {
            position: absolute;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(2px);
            animation: float 15s infinite ease-in-out;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0) rotate(0deg); }
            50% { transform: translateY(-20px) rotate(5deg); }
        }

        /* Login Content */
        .login-content {
            max-width: 900px;
            width: 100%;
            display: flex;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            position: relative;
            z-index: 2;
        }

        /* Left Side - Tourism Image */
        .login-image {
            flex: 1;
            background: linear-gradient(
    135deg,
    rgba(0, 102, 204, 0.9),
    rgba(138, 43, 226, 0.8)
),
url('https://images.unsplash.com/photo-1488646953014-85cb44e25828?ixlib=rb-4.0.3&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D&auto=format&fit=crop&w=1000&q=80');
            background-size: cover;
            background-position: center;
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 500px;
        }

        .login-image-content {
            color: var(--text-light);
            text-align: center;
            padding: 40px;
            max-width: 90%;
            position: relative;
            z-index: 2;
        }

        .login-image-content h2 {
            font-size: 2.5rem;
            margin-bottom: 20px;
            font-weight: 700;
            text-shadow: 2px 2px 8px rgba(0, 0, 0, 0.3);
        }

        .login-image-content p {
            font-size: 1.2rem;
            margin-bottom: 30px;
            line-height: 1.6;
            text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.3);
        }

        .login-image-content .features {
            display: flex;
            flex-direction: column;
            gap: 15px;
            margin-top: 30px;
        }

        .feature-item {
            display: flex;
            align-items: center;
            gap: 15px;
            font-size: 1rem;
        }

        .feature-item i {
            font-size: 1.5rem;
            color: var(--accent-gold);
            width: 30px;
        }

        /* Right Side - Form */
        .login-form-container {
            flex: 1;
            padding: 50px 40px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            position: relative;
            overflow: hidden;
        }

        .login-form-container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-gold), var(--primary-blue));
            background-size: 200% 100%;
            animation: shimmer 3s ease-in-out infinite;
        }

        @keyframes shimmer {
            0%, 100% { background-position: 200% 0; }
            50% { background-position: -200% 0; }
        }

        .login-header {
            text-align: center;
            margin-bottom: 40px;
            position: relative;
        }

        .login-header::after {
            content: '';
            position: absolute;
            bottom: -15px;
            left: 50%;
            transform: translateX(-50%);
            width: 60px;
            height: 3px;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-gold));
            border-radius: 2px;
        }

        .login-header h1 {
            font-size: 2.4rem;
            background: linear-gradient(135deg, var(--primary-blue), var(--primary-blue-dark));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 10px;
            font-weight: 700;
            letter-spacing: -0.5px;
        }

        .login-header p {
            color: #64748b;
            font-size: 1.1rem;
            font-weight: 400;
        }

        .form-group {
            margin-bottom: 28px;
            position: relative;
        }

        .form-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 600;
            color: var(--text-dark);
            font-size: 0.95rem;
            position: relative;
            padding-left: 8px;
        }

        .form-group label::before {
            content: '';
            position: absolute;
            left: 0;
            top: 50%;
            transform: translateY(-50%);
            width: 3px;
            height: 16px;
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-gold));
            border-radius: 2px;
        }

        .form-group input {
            width: 100%;
            padding: 18px 24px;
            border: 2px solid #e2e8f0;
            border-radius: 16px;
            font-size: 1rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            font-family: inherit;
            position: relative;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.02);
        }

        .form-group input:focus {
            border-color: var(--primary-blue);
            background: #ffffff;
            outline: none;
            box-shadow: 
                0 0 0 4px rgba(0, 102, 204, 0.1),
                0 8px 25px rgba(0, 102, 204, 0.15);
            transform: translateY(-2px);
        }

        .form-group input:hover:not(:focus) {
            border-color: #cbd5e1;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }

        .form-group input::placeholder {
            color: #94a3b8;
            font-weight: 400;
        }

        .error-message {
            color: var(--error-color);
            font-size: 0.85rem;
            margin-top: 8px;
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            background: linear-gradient(135deg, rgba(220, 53, 69, 0.05), rgba(220, 53, 69, 0.02));
            border-radius: 8px;
            border-left: 3px solid var(--error-color);
            animation: slideIn 0.3s ease-out;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .error-message::before {
            content: "⚠";
            font-size: 1rem;
            color: var(--error-color);
        }

        .success-message {
            color: var(--success-color);
            font-size: 1rem;
            text-align: center;
            padding: 20px;
            margin-bottom: 25px;
            background: linear-gradient(135deg, rgba(40, 167, 69, 0.1), rgba(40, 167, 69, 0.05));
            border-radius: 16px;
            border: 1px solid rgba(40, 167, 69, 0.2);
            position: relative;
            overflow: hidden;
        }

        .success-message::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--success-color), #20c997);
        }

        .form-options {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 35px;
            font-size: 0.95rem;
            padding: 15px 0;
        }

        .remember-me {
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
        }

        .remember-me input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: var(--primary-blue);
            cursor: pointer;
        }

        .remember-me label {
            margin: 0;
            color: #475569;
            cursor: pointer;
            font-weight: 500;
        }

        .forgot-password a {
            color: var(--primary-blue);
            text-decoration: none;
            font-weight: 600;
            position: relative;
            transition: all 0.3s ease;
        }

        .forgot-password a::after {
            content: '';
            position: absolute;
            width: 0;
            height: 2px;
            bottom: -2px;
            left: 0;
            background: var(--primary-blue);
            transition: width 0.3s ease;
        }

        .forgot-password a:hover::after {
            width: 100%;
        }

        .btn-primary {
            display: block;
            width: 100%;
            padding: 20px;
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--primary-blue-dark) 50%, var(--primary-blue) 100%);
            background-size: 200% 100%;
            color: var(--text-light);
            border: none;
            border-radius: 16px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            text-align: center;
            text-decoration: none;
            position: relative;
            overflow: hidden;
            box-shadow: 
                0 8px 25px rgba(0, 102, 204, 0.3),
                inset 0 1px 0 rgba(255, 255, 255, 0.1);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .btn-primary::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s ease;
        }

        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 
                0 15px 35px rgba(0, 102, 204, 0.4),
                inset 0 1px 0 rgba(255, 255, 255, 0.2);
            background-position: 100% 0;
        }

        .btn-primary:hover::before {
            left: 100%;
        }

        .btn-primary:active {
            transform: translateY(-1px);
            box-shadow: 0 8px 20px rgba(0, 102, 204, 0.3);
        }

        .social-login {
            margin-top: 35px;
            position: relative;
        }

        .social-login::before {
            content: '';
            position: absolute;
            top: -20px;
            left: 50%;
            transform: translateX(-50%);
            width: 50px;
            height: 1px;
            background: linear-gradient(90deg, transparent, #cbd5e1, transparent);
        }

        .social-login-text {
            text-align: center;
            margin-bottom: 20px;
            color: #64748b;
            position: relative;
            font-weight: 500;
        }

        .social-login-text::before,
        .social-login-text::after {
            content: "";
            position: absolute;
            top: 50%;
            width: calc(50% - 70px);
            height: 1px;
            background: linear-gradient(90deg, transparent, #e2e8f0, transparent);
        }

        .social-login-text::before {
            left: 0;
        }

        .social-login-text::after {
            right: 0;
        }

        .social-buttons {
            display: flex;
            justify-content: center;
            gap: 20px;
        }

        .social-button {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 55px;
            height: 55px;
            border-radius: 50%;
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            border: 2px solid #e2e8f0;
            font-size: 1.3rem;
            transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            position: relative;
            overflow: hidden;
        }

        .social-button::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.8) 0%, transparent 70%);
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .social-button:hover {
            transform: translateY(-5px) scale(1.05);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15);
        }

        .social-button:hover::before {
            opacity: 1;
        }

        .social-button.facebook {
            color: #3b5998;
            border-color: rgba(59, 89, 152, 0.2);
        }

        .social-button.facebook:hover {
            background: linear-gradient(135deg, #3b5998, #2d4373);
            color: white;
            border-color: #3b5998;
        }

        .social-button.google {
            color: #db4437;
            border-color: rgba(219, 68, 55, 0.2);
        }

        .social-button.google:hover {
            background: linear-gradient(135deg, #db4437, #c23321);
            color: white;
            border-color: #db4437;
        }

        .social-button.twitter {
            color: #1da1f2;
            border-color: rgba(29, 161, 242, 0.2);
        }

        .social-button.twitter:hover {
            background: linear-gradient(135deg, #1da1f2, #1991db);
            color: white;
            border-color: #1da1f2;
        }

        .login-footer {
            text-align: center;
            margin-top: 35px;
            color: #64748b;
            position: relative;
        }

        .login-footer::before {
            content: '';
            position: absolute;
            top: -20px;
            left: 50%;
            transform: translateX(-50%);
            width: 50px;
            height: 1px;
            background: linear-gradient(90deg, transparent, #cbd5e1, transparent);
        }

        .login-footer p {
            margin-bottom: 12px;
            font-size: 0.95rem;
        }

        .login-footer a {
            color: var(--primary-blue);
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            position: relative;
            padding: 2px 8px;
            border-radius: 6px;
        }

        .login-footer a:hover {
            background: rgba(0, 102, 204, 0.1);
            color: var(--primary-blue-dark);
            transform: translateY(-1px);
        }

        /* Responsive Design */
        @media (max-width: 992px) {
            .login-content {
                flex-direction: column;
                margin: 20px;
                max-width: 600px;
            }

            .login-image {
                min-height: 300px;
            }

            .login-image-content h2 {
                font-size: 2rem;
            }

            .login-form-container {
                padding: 40px 30px;
            }
        }

        @media (max-width: 768px) {
            .login-container {
                padding: 80px 15px 15px;
            }

            .login-content {
                margin: 10px;
            }

            .login-image {
                min-height: 250px;
            }

            .login-image-content {
                padding: 30px 20px;
            }

            .login-image-content h2 {
                font-size: 1.8rem;
            }

            .login-form-container {
                padding: 30px 25px;
            }

            .login-header h1 {
                font-size: 1.8rem;
            }

            .form-options {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
        }

        @media (max-width: 576px) {
            .login-image-content h2 {
                font-size: 1.6rem;
            }

            .login-image-content p {
                font-size: 1rem;
            }

            .login-form-container {
                padding: 25px 20px;
            }

            .form-group input {
                padding: 16px 20px;
                font-size: 0.95rem;
            }

            .btn-primary {
                padding: 18px;
                font-size: 1rem;
            }

            .login-header h1 {
                font-size: 1.6rem;
            }

            .social-buttons {
                gap: 15px;
            }

            .social-button {
                width: 50px;
                height: 50px;
                font-size: 1.2rem;
            }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <header>
        <div class="container">
            <div class="logo">
                <i class="fas fa-compass logo-icon"></i>
                <h1>EXPLORE AND MORE</h1>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <div class="login-container">
        <!-- Parallax Background -->
        <div class="parallax-bg"></div>
        
        <!-- Floating Elements -->
        <div class="floating-elements">
            <div class="floating-element" style="width: 80px; height: 80px; top: 15%; left: 10%;"></div>
            <div class="floating-element" style="width: 120px; height: 120px; top: 70%; left: 85%;"></div>
            <div class="floating-element" style="width: 60px; height: 60px; top: 25%; left: 80%;"></div>
            <div class="floating-element" style="width: 100px; height: 100px; top: 60%; left: 15%;"></div>
        </div>

        <div class="login-content">
            <!-- Tourism Image Side -->
            <div class="login-image">
                <div class="login-image-content">
                    <h2>Welcome <span style="color: var(--accent-gold);">Back!</span></h2>
                    <p>Log in to access your account and continue exploring amazing destinations around the world.</p>
                    
                    <div class="features">
                        <div class="feature-item">
                            <i class="fas fa-map-marked-alt"></i>
                            <span>Access your saved destinations</span>
                        </div>
                        <div class="feature-item">
                            <i class="fas fa-bookmark"></i>
                            <span>View your booking history</span>
                        </div>
                        <div class="feature-item">
                            <i class="fas fa-user-circle"></i>
                            <span>Manage your travel profile</span>
                        </div>
                        <div class="feature-item">
                            <i class="fas fa-bell"></i>
                            <span>Get personalized travel alerts</span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Form Side -->
            <div class="login-form-container">
                <div class="login-header">
                    <h1>Login to Your Account</h1>
                    <p>Enter your credentials to access your account</p>
                </div>
                
                <?php if ($registrationSuccess): ?>
                <div class="success-message">
                    Registration successful! You can now login with your credentials.
                </div>
                <?php endif; ?>
                
                <?php if (isset($errors["login"]) || isset($errors["db"])): ?>
                <div class="error-message" style="text-align: center; margin-bottom: 20px; justify-content: center;">
                    <?php echo isset($errors["login"]) ? $errors["login"] : $errors["db"]; ?>
                </div>
                <?php endif; ?>
                
                <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post">
                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input type="email" id="email" name="email" value="<?php echo $email; ?>" placeholder="Enter your email">
                        <?php if (isset($errors["email"])): ?>
                            <div class="error-message"><?php echo $errors["email"]; ?></div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-group">
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" placeholder="Enter your password">
                        <?php if (isset($errors["password"])): ?>
                            <div class="error-message"><?php echo $errors["password"]; ?></div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-options">
                        <div class="remember-me">
                            <input type="checkbox" id="remember" name="remember">
                            <label for="remember">Remember me</label>
                        </div>
                        
                        <div class="forgot-password">
                            <a href="forgot_password.php">Forgot password?</a>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn-primary">Login</button>
                </form>
                
                <div class="social-login">
                    <div class="social-login-text">Or login with</div>
                    
                    <div class="social-buttons">
                        <a href="#" class="social-button facebook">
                            <i class="fab fa-facebook-f"></i>
                        </a>
                        
                        <a href="#" class="social-button google">
                            <i class="fab fa-google"></i>
                        </a>
                        
                        <a href="#" class="social-button twitter">
                            <i class="fab fa-twitter"></i>
                        </a>
                    </div>
                </div>
                
                <div class="login-footer">
                    <p>Don't have an account? <a href="register.php">Register</a></p>
                    <p style="margin-top: 10px;"><a href="welcome-page.html">Back to Welcome Page</a></p>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Animate floating elements
        const floatingElements = document.querySelectorAll('.floating-element');
        floatingElements.forEach((el, index) => {
            const duration = 15 + Math.random() * 10;
            const delay = Math.random() * 5;
            el.style.animation = `float ${duration}s infinite ease-in-out ${delay}s`;
        });

        // Form enhancement
        const inputs = document.querySelectorAll('input');
        inputs.forEach(input => {
            input.addEventListener('focus', function() {
                this.parentElement.style.transform = 'translateY(-2px)';
            });
            
            input.addEventListener('blur', function() {
                this.parentElement.style.transform = 'translateY(0)';
            });
        });
    </script>
</body>
</html>