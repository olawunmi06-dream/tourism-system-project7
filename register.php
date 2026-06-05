  <?php

session_start();


require_once 'connect.php';


$firstName = $lastName = $email = $phone = $password = $confirmPassword = "";
$errors = [];
$registrationSuccess = false;

// Check if user is already logged in
if (isset($_SESSION['user_id'])) {
    // Redirect to index page
    header("Location: index.php");
    exit();
}


if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    if (empty($_POST["firstName"])) {
        $errors["firstName"] = "First name is required";
    } else {
        $firstName = sanitizeInput($_POST["firstName"]);
        
        if (!preg_match("/^[a-zA-Z ]*$/", $firstName)) {
            $errors["firstName"] = "Only letters and white space allowed";
        }
    }

    
    if (empty($_POST["lastName"])) {
        $errors["lastName"] = "Last name is required";
    } else {
        $lastName = sanitizeInput($_POST["lastName"]);
    
        if (!preg_match("/^[a-zA-Z ]*$/", $lastName)) {
            $errors["lastName"] = "Only letters and white space allowed";
        }
    }

    
    if (empty($_POST["email"])) {
        $errors["email"] = "Email is required";
    } else {
        $email = sanitizeInput($_POST["email"]);
        
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors["email"] = "Invalid email format";
        } else {
            
            try {
                $stmt = $conn->prepare("SELECT email FROM users WHERE email = :email");
                $stmt->bindParam(':email', $email);
                $stmt->execute();
                
                if ($stmt->rowCount() > 0) {
                    $errors["email"] = "Email already exists. Please use a different email or login.";
                }
            } catch(PDOException $e) {
                error_log("Email check error: " . $e->getMessage(), 0);
                $errors["db"] = "Database error occurred. Please try again later.";
            }
        }
    }

   
if (empty($_POST["phone"])) {
    $errors["phone"] = "Phone number is required";
} else {
    $phone = sanitizeInput($_POST["phone"]);
    
    $phoneDigitsOnly = preg_replace('/[^0-9]/', '', $phone);
    
    
    if (strlen($phoneDigitsOnly) < 7 || strlen($phoneDigitsOnly) > 15) {
        $errors["phone"] = "Phone number must have between 7 and 15 digits";
    }
}

    
    if (empty($_POST["password"])) {
        $errors["password"] = "Password is required";
    } else {
        $password = $_POST["password"]; 
        
        if (strlen($password) < 8) {
            $errors["password"] = "Password must be at least 8 characters long";
        } elseif (!preg_match("/[A-Z]/", $password)) {
            $errors["password"] = "Password must contain at least one uppercase letter";
        } elseif (!preg_match("/[a-z]/", $password)) {
            $errors["password"] = "Password must contain at least one lowercase letter";
        } elseif (!preg_match("/[0-9]/", $password)) {
            $errors["password"] = "Password must contain at least one number";
        }
    }

    
    if (empty($_POST["confirmPassword"])) {
        $errors["confirmPassword"] = "Please confirm your password";
    } else {
        $confirmPassword = $_POST["confirmPassword"]; // Don't sanitize password
        if ($password != $confirmPassword) {
            $errors["confirmPassword"] = "Passwords do not match";
        }
    }

    
    if (empty($errors)) {
        try {
        
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            
            
            $stmt = $conn->prepare("INSERT INTO users (first_name, last_name, email, password, phone, role) 
                                    VALUES (:firstName, :lastName, :email, :password, :phone, 'user')");
            
        
            $stmt->bindParam(':firstName', $firstName);
            $stmt->bindParam(':lastName', $lastName);
            $stmt->bindParam(':email', $email);
            $stmt->bindParam(':password', $hashedPassword);
            $stmt->bindParam(':phone', $phone);
            
            
            $stmt->execute();
            
            
            $registrationSuccess = true;
            
        
            $firstName = $lastName = $email = $phone = $password = $confirmPassword = "";
            
            
            $_SESSION['registration_success'] = true;
            header("Location: login.php");
            exit();
            
        } catch(PDOException $e) {
            error_log("Registration error: " . $e->getMessage(), 0);
            $errors["db"] = "Registration failed. Please try again later.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - EXPLORE AND MORE</title>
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
        .register-container {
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
                url('https://images.unsplash.com/photo-1507525428034-b723cf961d3e?ixlib=rb-4.0.3&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D&auto=format&fit=crop&w=1920&q=80');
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

        /* Register Content */
        .register-content {
            max-width: 1000px;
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
        .register-image {
            flex: 1;
            background: linear-gradient(
                135deg,
                rgba(0, 102, 204, 0.85),
                rgba(255, 107, 0, 0.85)
            ),
            url('https://images.unsplash.com/photo-1571896349842-33c89424de2d?ixlib=rb-4.0.3&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D&auto=format&fit=crop&w=1000&q=80');
            background-size: cover;
            background-position: center;
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 600px;
        }

        .register-image-content {
            color: var(--text-light);
            text-align: center;
            padding: 40px;
            max-width: 90%;
            position: relative;
            z-index: 2;
        }

        .register-image-content h2 {
            font-size: 2.5rem;
            margin-bottom: 20px;
            font-weight: 700;
            text-shadow: 2px 2px 8px rgba(0, 0, 0, 0.3);
        }

        .register-image-content p {
            font-size: 1.2rem;
            margin-bottom: 30px;
            line-height: 1.6;
            text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.3);
        }

        .register-image-content .features {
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
        .register-form-container {
    flex: 1;
    padding: 50px 40px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
    position: relative;
    overflow: hidden;
}

.register-form-container::before {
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

.register-header {
    text-align: center;
    margin-bottom: 40px;
    position: relative;
}

.register-header::after {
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

.register-header h1 {
    font-size: 2.4rem;
    background: linear-gradient(135deg, var(--primary-blue), var(--primary-blue-dark));
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    margin-bottom: 10px;
    font-weight: 700;
    letter-spacing: -0.5px;
}

.register-header p {
    color: #64748b;
    font-size: 1.1rem;
    font-weight: 400;
}

.form-group {
    margin-bottom: 28px;
    position: relative;
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 25px;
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

/* Enhanced Input Icons */
.form-group {
    position: relative;
}

.form-group input[type="text"]::before,
.form-group input[type="email"]::before,
.form-group input[type="tel"]::before,
.form-group input[type="password"]::before {
    font-family: "Font Awesome 6 Free";
    position: absolute;
    right: 20px;
    top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    font-weight: 900;
    pointer-events: none;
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

.terms {
    display: flex;
    align-items: flex-start;
    margin-bottom: 35px;
    font-size: 0.95rem;
    gap: 15px;
    padding: 20px;
    background: linear-gradient(135deg, rgba(0, 102, 204, 0.03), rgba(0, 102, 204, 0.01));
    border-radius: 12px;
    border: 1px solid rgba(0, 102, 204, 0.1);
}

.terms input[type="checkbox"] {
    margin: 0;
    width: 20px;
    height: 20px;
    accent-color: var(--primary-blue);
    cursor: pointer;
    border-radius: 4px;
}

.terms label {
    margin: 0;
    line-height: 1.6;
    color: #475569;
    cursor: pointer;
}

.terms a {
    color: var(--primary-blue);
    text-decoration: none;
    font-weight: 600;
    position: relative;
}

.terms a::after {
    content: '';
    position: absolute;
    width: 0;
    height: 2px;
    bottom: -2px;
    left: 0;
    background: var(--primary-blue);
    transition: width 0.3s ease;
}

.terms a:hover::after {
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

.register-footer {
    text-align: center;
    margin-top: 35px;
    color: #64748b;
    position: relative;
}

.register-footer::before {
    content: '';
    position: absolute;
    top: -20px;
    left: 50%;
    transform: translateX(-50%);
    width: 50px;
    height: 1px;
    background: linear-gradient(90deg, transparent, #cbd5e1, transparent);
}

.register-footer p {
    margin-bottom: 12px;
    font-size: 0.95rem;
}

.register-footer a {
    color: var(--primary-blue);
    text-decoration: none;
    font-weight: 600;
    transition: all 0.3s ease;
    position: relative;
    padding: 2px 8px;
    border-radius: 6px;
}

.register-footer a:hover {
    background: rgba(0, 102, 204, 0.1);
    color: var(--primary-blue-dark);
    transform: translateY(-1px);
}

/* Enhanced Responsive Design */
@media (max-width: 992px) {
    .register-form-container {
        padding: 40px 30px;
    }
    
    .register-header h1 {
        font-size: 2rem;
    }
}

@media (max-width: 768px) {
    .form-row {
        grid-template-columns: 1fr;
        gap: 0;
    }

    .register-form-container {
        padding: 30px 25px;
    }

    .register-header h1 {
        font-size: 1.8rem;
    }
    
    .form-group input {
        padding: 16px 20px;
    }
}

@media (max-width: 576px) {
    .register-form-container {
        padding: 25px 20px;
    }

    .form-group input {
        padding: 14px 18px;
        font-size: 0.95rem;
    }

    .btn-primary {
        padding: 18px;
        font-size: 1rem;
    }
    
    .register-header h1 {
        font-size: 1.6rem;
    }
}
        /* Right Side - Form */
        

        .register-header {
            text-align: center;
            margin-bottom: 40px;
        }

        .register-header h1 {
            font-size: 2.2rem;
            color: var(--primary-blue);
            margin-bottom: 10px;
            font-weight: 700;
        }

        .register-header p {
            color: #666;
            font-size: 1rem;
        }

        .form-group {
            margin-bottom: 25px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--text-dark);
            font-size: 0.95rem;
        }

        .form-group input {
            width: 100%;
            padding: 15px 18px;
            border: 2px solid #e1e5e9;
            border-radius: 12px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background-color: #f8f9fa;
            font-family: inherit;
        }

        .form-group input:focus {
            border-color: var(--primary-blue);
            background-color: var(--text-light);
            outline: none;
            box-shadow: 0 0 0 4px rgba(0, 102, 204, 0.1);
            transform: translateY(-2px);
        }

        .error-message {
            color: var(--error-color);
            font-size: 0.85rem;
            margin-top: 8px;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .error-message::before {
            content: "⚠";
            font-size: 0.9rem;
        }

        .success-message {
            color: var(--success-color);
            font-size: 1rem;
            text-align: center;
            padding: 15px;
            margin-bottom: 25px;
            background: linear-gradient(135deg, rgba(40, 167, 69, 0.1), rgba(40, 167, 69, 0.05));
            border-radius: 12px;
            border-left: 4px solid var(--success-color);
        }

        .terms {
            display: flex;
            align-items: flex-start;
            margin-bottom: 30px;
            font-size: 0.9rem;
            gap: 12px;
        }

        .terms input[type="checkbox"] {
            margin: 0;
            width: 18px;
            height: 18px;
            accent-color: var(--primary-blue);
        }

        .terms label {
            margin: 0;
            line-height: 1.5;
        }

        .terms a {
            color: var(--primary-blue);
            text-decoration: none;
            font-weight: 600;
        }

        .terms a:hover {
            text-decoration: underline;
        }

        .btn-primary {
            display: block;
            width: 100%;
            padding: 18px;
            background: linear-gradient(135deg, var(--primary-blue), var(--primary-blue-dark));
            color: var(--text-light);
            border: none;
            border-radius: 12px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            text-align: center;
            text-decoration: none;
            position: relative;
            overflow: hidden;
            box-shadow: 0 8px 25px rgba(0, 102, 204, 0.3);
        }

        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(0, 102, 204, 0.4);
        }

        .btn-primary:active {
            transform: translateY(-1px);
        }

        .register-footer {
            text-align: center;
            margin-top: 30px;
            color: #666;
        }

        .register-footer a {
            color: var(--primary-blue);
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .register-footer a:hover {
            text-decoration: underline;
            color: var(--primary-blue-dark);
        }

        /* Responsive Design */
        @media (max-width: 992px) {
            .register-content {
                flex-direction: column;
                margin: 20px;
                max-width: 600px;
            }

            .register-image {
                min-height: 300px;
            }

            .register-image-content h2 {
                font-size: 2rem;
            }

            .register-form-container {
                padding: 40px 30px;
            }
        }

        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
                gap: 0;
            }

            .register-container {
                padding: 80px 15px 15px;
            }

            .register-content {
                margin: 10px;
            }

            .register-image {
                min-height: 250px;
            }

            .register-image-content {
                padding: 30px 20px;
            }

            .register-image-content h2 {
                font-size: 1.8rem;
            }

            .register-form-container {
                padding: 30px 25px;
            }

            .register-header h1 {
                font-size: 1.8rem;
            }
        }

        @media (max-width: 576px) {
            .register-image-content h2 {
                font-size: 1.6rem;
            }

            .register-image-content p {
                font-size: 1rem;
            }

            .register-form-container {
                padding: 25px 20px;
            }

            .form-group input {
                padding: 12px 15px;
            }

            .btn-primary {
                padding: 15px;
                font-size: 1rem;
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
    <div class="register-container">
        <!-- Parallax Background -->
        <div class="parallax-bg"></div>
        
        <!-- Floating Elements -->
        <div class="floating-elements">
            <div class="floating-element" style="width: 80px; height: 80px; top: 15%; left: 10%;"></div>
            <div class="floating-element" style="width: 120px; height: 120px; top: 70%; left: 85%;"></div>
            <div class="floating-element" style="width: 60px; height: 60px; top: 25%; left: 80%;"></div>
            <div class="floating-element" style="width: 100px; height: 100px; top: 60%; left: 15%;"></div>
        </div>

        <div class="register-content">
            <!-- Tourism Image Side -->
            <div class="register-image">
                <div class="register-image-content">
                    <h2>Join Our <span style="color: var(--accent-gold);">Adventure</span> Community</h2>
                    <p>Create an account to unlock exclusive travel deals, personalized recommendations, and seamless booking experiences.</p>
                    
                    <div class="features">
                        <div class="feature-item">
                            <i class="fas fa-globe-americas"></i>
                            <span>Access to 200+ destinations worldwide</span>
                        </div>
                        <div class="feature-item">
                            <i class="fas fa-tags"></i>
                            <span>Exclusive member discounts & deals</span>
                        </div>
                        <div class="feature-item">
                            <i class="fas fa-heart"></i>
                            <span>Personalized travel recommendations</span>
                        </div>
                        <div class="feature-item">
                            <i class="fas fa-shield-alt"></i>
                            <span>Secure booking & payment protection</span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Form Side -->
            <div class="register-form-container">
                <div class="register-header">
                    <h1>Create Your Account</h1>
                    <p>Fill in your details to get started on your journey</p>
                </div>
                
                <?php if ($registrationSuccess): ?>
                <div class="success-message">
                    Registration successful! You can now <a href="login.php">login</a> to your account.
                </div>
                <?php endif; ?>
                
                <?php if (isset($errors["db"])): ?>
                <div class="error-message" style="text-align: center; margin-bottom: 20px; justify-content: center;">
                    <?php echo $errors["db"]; ?>
                </div>
                <?php endif; ?>
                
                <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="firstName">First Name</label>
                            <input type="text" id="firstName" name="firstName" value="<?php echo $firstName; ?>" placeholder="Enter your first name">
                            <?php if (isset($errors["firstName"])): ?>
                                <div class="error-message"><?php echo $errors["firstName"]; ?></div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="form-group">
                            <label for="lastName">Last Name</label>
                            <input type="text" id="lastName" name="lastName" value="<?php echo $lastName; ?>" placeholder="Enter your last name">
                            <?php if (isset($errors["lastName"])): ?>
                                <div class="error-message"><?php echo $errors["lastName"]; ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input type="email" id="email" name="email" value="<?php echo $email; ?>" placeholder="Enter your email">
                        <?php if (isset($errors["email"])): ?>
                            <div class="error-message"><?php echo $errors["email"]; ?></div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input type="tel" id="phone" name="phone" value="<?php echo $phone; ?>" placeholder="Enter your phone number">
                        <?php if (isset($errors["phone"])): ?>
                            <div class="error-message"><?php echo $errors["phone"]; ?></div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="password">Password</label>
                            <input type="password" id="password" name="password" placeholder="Create a password">
                            <?php if (isset($errors["password"])): ?>
                                <div class="error-message"><?php echo $errors["password"]; ?></div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="form-group">
                            <label for="confirmPassword">Confirm Password</label>
                            <input type="password" id="confirmPassword" name="confirmPassword" placeholder="Confirm your password">
                            <?php if (isset($errors["confirmPassword"])): ?>
                                <div class="error-message"><?php echo $errors["confirmPassword"]; ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="terms">
                        <input type="checkbox" id="terms" name="terms" required>
                        <label for="terms">I agree to the <a href="#">Terms of Service</a> and <a href="#">Privacy Policy</a></label>
                    </div>
                    
                    <button type="submit" class="btn-primary">Create Account</button>
                </form>
                
                <div class="register-footer">
                    <p>Already have an account? <a href="login.php">Login</a></p>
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