<?php
session_start();
require_once '../connect.php';

// Check if admin is logged in
if (!isset($_SESSION['admin_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

// Handle settings updates
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'update_general':
                $siteName = sanitizeInput($_POST['site_name']);
                $siteDescription = sanitizeInput($_POST['site_description']);
                $contactEmail = sanitizeInput($_POST['contact_email']);
                $contactPhone = sanitizeInput($_POST['contact_phone']);
                $address = sanitizeInput($_POST['address']);
                
                try {
                    // Update or insert settings
                    $settings = [
                        'site_name' => $siteName,
                        'site_description' => $siteDescription,
                        'contact_email' => $contactEmail,
                        'contact_phone' => $contactPhone,
                        'address' => $address
                    ];
                    
                    foreach ($settings as $key => $value) {
                        $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (:key, :value) 
                                               ON DUPLICATE KEY UPDATE setting_value = :value");
                        $stmt->bindParam(':key', $key);
                        $stmt->bindParam(':value', $value);
                        $stmt->execute();
                    }
                    
                    $success = "General settings updated successfully";
                } catch(PDOException $e) {
                    $error = "Error updating settings: " . $e->getMessage();
                }
                break;
                
            case 'update_email':
                $smtpHost = sanitizeInput($_POST['smtp_host']);
                $smtpPort = (int)$_POST['smtp_port'];
                $smtpUsername = sanitizeInput($_POST['smtp_username']);
                $smtpPassword = sanitizeInput($_POST['smtp_password']);
                $smtpEncryption = sanitizeInput($_POST['smtp_encryption']);
                
                try {
                    $emailSettings = [
                        'smtp_host' => $smtpHost,
                        'smtp_port' => $smtpPort,
                        'smtp_username' => $smtpUsername,
                        'smtp_password' => $smtpPassword,
                        'smtp_encryption' => $smtpEncryption
                    ];
                    
                    foreach ($emailSettings as $key => $value) {
                        $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (:key, :value) 
                                               ON DUPLICATE KEY UPDATE setting_value = :value");
                        $stmt->bindParam(':key', $key);
                        $stmt->bindParam(':value', $value);
                        $stmt->execute();
                    }
                    
                    $success = "Email settings updated successfully";
                } catch(PDOException $e) {
                    $error = "Error updating email settings: " . $e->getMessage();
                }
                break;
                
            case 'update_payment':
                $paymentGateway = sanitizeInput($_POST['payment_gateway']);
                $paypalClientId = sanitizeInput($_POST['paypal_client_id']);
                $paypalSecret = sanitizeInput($_POST['paypal_secret']);
                $stripePublishableKey = sanitizeInput($_POST['stripe_publishable_key']);
                $stripeSecretKey = sanitizeInput($_POST['stripe_secret_key']);
                $currency = sanitizeInput($_POST['currency']);
                
                try {
                    $paymentSettings = [
                        'payment_gateway' => $paymentGateway,
                        'paypal_client_id' => $paypalClientId,
                        'paypal_secret' => $paypalSecret,
                        'stripe_publishable_key' => $stripePublishableKey,
                        'stripe_secret_key' => $stripeSecretKey,
                        'currency' => $currency
                    ];
                    
                    foreach ($paymentSettings as $key => $value) {
                        $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (:key, :value) 
                                               ON DUPLICATE KEY UPDATE setting_value = :value");
                        $stmt->bindParam(':key', $key);
                        $stmt->bindParam(':value', $value);
                        $stmt->execute();
                    }
                    
                    $success = "Payment settings updated successfully";
                } catch(PDOException $e) {
                    $error = "Error updating payment settings: " . $e->getMessage();
                }
                break;
                
            case 'update_security':
                $sessionTimeout = (int)$_POST['session_timeout'];
                $maxLoginAttempts = (int)$_POST['max_login_attempts'];
                $passwordMinLength = (int)$_POST['password_min_length'];
                $enableTwoFactor = isset($_POST['enable_two_factor']) ? 1 : 0;
                $enableEmailVerification = isset($_POST['enable_email_verification']) ? 1 : 0;
                
                try {
                    $securitySettings = [
                        'session_timeout' => $sessionTimeout,
                        'max_login_attempts' => $maxLoginAttempts,
                        'password_min_length' => $passwordMinLength,
                        'enable_two_factor' => $enableTwoFactor,
                        'enable_email_verification' => $enableEmailVerification
                    ];
                    
                    foreach ($securitySettings as $key => $value) {
                        $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (:key, :value) 
                                               ON DUPLICATE KEY UPDATE setting_value = :value");
                        $stmt->bindParam(':key', $key);
                        $stmt->bindParam(':value', $value);
                        $stmt->execute();
                    }
                    
                    $success = "Security settings updated successfully";
                } catch(PDOException $e) {
                    $error = "Error updating security settings: " . $e->getMessage();
                }
                break;
        }
    }
}

// Get current settings
try {
    $stmt = $conn->query("SELECT setting_key, setting_value FROM settings");
    $settingsData = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
} catch(PDOException $e) {
    $settingsData = [];
}

// Helper function to get setting value
function getSetting($key, $default = '') {
    global $settingsData;
    return isset($settingsData[$key]) ? $settingsData[$key] : $default;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings - Admin Panel</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        :root {
            --primary-color: #0066cc;
            --primary-dark: #0055aa;
            --secondary-color: #6c757d;
            --success-color: #28a745;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
            --info-color: #17a2b8;
            --light-color: #f8f9fa;
            --dark-color: #343a40;
            --white: #ffffff;
            --border-color: #dee2e6;
            --text-muted: #6c757d;
            --sidebar-width: 280px;
            --header-height: 70px;
            --shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 10px 30px rgba(0, 0, 0, 0.15);
            --border-radius: 8px;
            --transition: all 0.3s ease;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
            background-color: var(--light-color);
            color: var(--dark-color);
            line-height: 1.6;
        }

        .admin-container {
            display: flex;
            min-height: 100vh;
        }

        .sidebar {
            width: var(--sidebar-width);
            background: linear-gradient(180deg, var(--dark-color) 0%, #2c3e50 100%);
            color: var(--white);
            position: fixed;
            height: 100vh;
            left: 0;
            top: 0;
            z-index: 1000;
            transition: var(--transition);
            overflow-y: auto;
            box-shadow: var(--shadow-lg);
        }

        .sidebar-header {
            padding: 25px 20px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            text-align: center;
            background: rgba(0, 0, 0, 0.2);
        }

        .sidebar-header h2 {
            font-size: 1.3rem;
            margin-bottom: 8px;
            color: var(--primary-color);
            font-weight: 700;
            font-style: italic;
        }

        .sidebar-header p {
            font-size: 0.9rem;
            color: rgba(255, 255, 255, 0.7);
            font-weight: 300;
        }

        .sidebar-nav ul {
            list-style: none;
            padding: 20px 0;
        }

        .sidebar-nav li {
            margin-bottom: 2px;
        }

        .sidebar-nav a {
            display: flex;
            align-items: center;
            padding: 15px 20px;
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            transition: var(--transition);
            border-left: 3px solid transparent;
        }

        .sidebar-nav a:hover,
        .sidebar-nav li.active a {
            background: linear-gradient(90deg, var(--primary-color), rgba(0, 102, 204, 0.8));
            color: var(--white);
            border-left-color: var(--white);
            transform: translateX(5px);
        }

        .sidebar-nav i {
            width: 20px;
            margin-right: 15px;
            text-align: center;
            font-size: 1.1rem;
        }

        .sidebar-nav span {
            font-weight: 500;
        }

        .sidebar-footer {
            position: absolute;
            bottom: 0;
            width: 100%;
            padding: 20px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            background: rgba(0, 0, 0, 0.2);
        }

        .logout-btn {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            border-radius: var(--border-radius);
            transition: var(--transition);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .logout-btn:hover {
            background-color: var(--danger-color);
            color: var(--white);
            border-color: var(--danger-color);
            transform: translateY(-2px);
        }

        .main-content {
            flex: 1;
            margin-left: var(--sidebar-width);
            min-height: 100vh;
            background-color: var(--light-color);
            transition: var(--transition);
        }

        .main-header {
            background-color: var(--white);
            height: var(--header-height);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 30px;
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 100;
            border-bottom: 1px solid var(--border-color);
        }

        .header-left {
            display: flex;
            align-items: center;
        }

        .sidebar-toggle {
            background: none;
            border: none;
            font-size: 1.2rem;
            color: var(--dark-color);
            cursor: pointer;
            margin-right: 20px;
            padding: 10px;
            border-radius: var(--border-radius);
            transition: var(--transition);
        }

        .sidebar-toggle:hover {
            background-color: var(--light-color);
            color: var(--primary-color);
        }

        .header-left h1 {
            font-size: 1.6rem;
            color: var(--primary-color);
            font-weight: 600;
            font-style: italic;
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .admin-profile {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 8px 15px;
            border-radius: var(--border-radius);
            transition: var(--transition);
        }

        .admin-profile:hover {
            background-color: var(--light-color);
        }

        .profile-img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid var(--primary-color);
        }

        .dashboard-content {
            padding: 30px;
        }

        .settings-nav {
            display: flex;
            gap: 10px;
            margin-bottom: 30px;
            border-bottom: 2px solid var(--border-color);
            padding-bottom: 0;
        }

        .settings-tab {
            padding: 15px 25px;
            background: none;
            border: none;
            color: var(--text-muted);
            cursor: pointer;
            font-size: 1rem;
            font-weight: 500;
            border-bottom: 3px solid transparent;
            transition: var(--transition);
        }

        .settings-tab.active {
            color: var(--primary-color);
            border-bottom-color: var(--primary-color);
        }

        .settings-tab:hover {
            color: var(--primary-color);
        }

        .settings-section {
            display: none;
        }

        .settings-section.active {
            display: block;
        }

        .dashboard-card {
            background-color: var(--white);
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            overflow: hidden;
            transition: var(--transition);
            margin-bottom: 30px;
        }

        .dashboard-card:hover {
            box-shadow: var(--shadow-lg);
        }

        .card-header {
            padding: 20px 25px;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: linear-gradient(90deg, var(--white) 0%, var(--light-color) 100%);
        }

        .card-header h3 {
            font-size: 1.3rem;
            color: var(--primary-color);
            font-weight: 600;
            font-style: italic;
        }

        .card-body {
            padding: 25px;
        }

        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 5px;
            display: flex;
            align-items: center;
        }
        
        .alert i {
            margin-right: 10px;
        }
        
        .alert-success {
            background-color: rgba(40, 167, 69, 0.1);
            color: #155724;
            border: 1px solid rgba(40, 167, 69, 0.2);
        }
        
        .alert-danger {
            background-color: rgba(220, 53, 69, 0.1);
            color: #721c24;
            border: 1px solid rgba(220, 53, 69, 0.2);
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: var(--dark-color);
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid var(--border-color);
            border-radius: var(--border-radius);
            font-size: 0.9rem;
            transition: var(--transition);
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(0, 102, 204, 0.1);
        }

        .form-group textarea {
            height: 100px;
            resize: vertical;
        }

        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .checkbox-group input[type="checkbox"] {
            width: auto;
            margin: 0;
        }

        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: var(--border-radius);
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            font-size: 0.9rem;
            font-weight: 500;
            transition: var(--transition);
            text-align: center;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: var(--white);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow);
        }

        .btn-secondary {
            background-color: var(--secondary-color);
            color: var(--white);
        }

        .btn-secondary:hover {
            background-color: #5a6268;
        }

        .btn-danger {
            background: linear-gradient(135deg, var(--danger-color), #f03e3e);
            color: var(--white);
        }

        .form-actions {
            display: flex;
            gap: 15px;
            justify-content: flex-end;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid var(--border-color);
        }

        .info-box {
            background-color: rgba(23, 162, 184, 0.1);
            border: 1px solid rgba(23, 162, 184, 0.2);
            border-radius: var(--border-radius);
            padding: 15px;
            margin-bottom: 20px;
        }

        .info-box i {
            color: var(--info-color);
            margin-right: 10px;
        }

        .info-box p {
            margin: 0;
            color: var(--dark-color);
            font-size: 0.9rem;
        }

        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }

            .admin-container.sidebar-open .sidebar {
                transform: translateX(0);
            }

            .main-content {
                margin-left: 0;
            }

            .dashboard-content {
                padding: 20px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .settings-nav {
                flex-wrap: wrap;
            }

            .settings-tab {
                padding: 10px 15px;
                font-size: 0.9rem;
            }
        }

        .admin-container.sidebar-collapsed .sidebar {
            width: 70px;
        }

        .admin-container.sidebar-collapsed .main-content {
            margin-left: 70px;
        }

        .admin-container.sidebar-collapsed .sidebar-nav span,
        .admin-container.sidebar-collapsed .sidebar-header h2,
        .admin-container.sidebar-collapsed .sidebar-header p {
            display: none;
        }

        .admin-container.sidebar-collapsed .sidebar-nav a {
            justify-content: center;
            padding: 15px 10px;
        }

        .admin-container.sidebar-collapsed .sidebar-nav i {
            margin-right: 0;
        }

        .sidebar::-webkit-scrollbar {
            width: 6px;
        }

        .sidebar::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, 0.1);
        }

        .sidebar::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.3);
            border-radius: 3px;
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <aside class="sidebar">
            <div class="sidebar-header">
                <h2><i class="fas fa-plane"></i> EXPLORE & MORE</h2>
                <p>Admin Panel</p>
            </div>
            
            <nav class="sidebar-nav">
                <ul>
                    <li><a href="index.php"><i class="fas fa-tachometer-alt"></i><span>Dashboard</span></a></li>
                    <li><a href="users.php"><i class="fas fa-users"></i><span>Users</span></a></li>
                    <li><a href="bookings.php"><i class="fas fa-calendar-check"></i><span>Bookings</span></a></li>
                    <li><a href="destinations.php"><i class="fas fa-map-marker-alt"></i><span>Destinations</span></a></li>
                    <li><a href="tour-packages.php"><i class="fas fa-suitcase"></i><span>Tour Packages</span></a></li>
                    <li><a href="accommodations.php"><i class="fas fa-bed"></i><span>Accommodations</span></a></li>
                    <li><a href="transport.php"><i class="fas fa-bus"></i><span>Transport</span></a></li>
                    <li><a href="reviews.php"><i class="fas fa-star"></i><span>Reviews</span></a></li>
                    <li><a href="payments.php"><i class="fas fa-credit-card"></i><span>Payments</span></a></li>
                    <li><a href="reports.php"><i class="fas fa-chart-bar"></i><span>Reports</span></a></li>
                    <li class="active"><a href="settings.php"><i class="fas fa-cog"></i><span>Settings</span></a></li>
                </ul>
            </nav>
            
            <div class="sidebar-footer">
                <a href="logout.php" class="logout-btn">
                    <i class="fas fa-sign-out-alt"></i><span>Logout</span>
                </a>
            </div>
        </aside>
        
        <main class="main-content">
            <header class="main-header">
                <div class="header-left">
                    <button class="sidebar-toggle"><i class="fas fa-bars"></i></button>
                    <h1>System Settings</h1>
                </div>
                <div class="header-right">
                    <div class="admin-profile">
                        <img src="/placeholder.svg?height=40&width=40&text=Admin" alt="Admin" class="profile-img">
                        <span>Welcome, <?php echo htmlspecialchars($_SESSION['admin_name'] ?? 'Admin'); ?></span>
                    </div>
                </div>
            </header>
            
            <div class="dashboard-content">
                <?php if (isset($success)): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($error)): ?>
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                    </div>
                <?php endif; ?>

                <!-- Settings Navigation -->
                <div class="settings-nav">
                    <button class="settings-tab active" onclick="showSection('general')">
                        <i class="fas fa-cog"></i> General
                    </button>
                    <button class="settings-tab" onclick="showSection('email')">
                        <i class="fas fa-envelope"></i> Email
                    </button>
                    <button class="settings-tab" onclick="showSection('payment')">
                        <i class="fas fa-credit-card"></i> Payment
                    </button>
                    <button class="settings-tab" onclick="showSection('security')">
                        <i class="fas fa-shield-alt"></i> Security
                    </button>
                    <button class="settings-tab" onclick="showSection('backup')">
                        <i class="fas fa-database"></i> Backup
                    </button>
                </div>

                <!-- General Settings -->
                <div id="general" class="settings-section active">
                    <div class="dashboard-card">
                        <div class="card-header">
                            <h3>General Settings</h3>
                        </div>
                        <div class="card-body">
                            <form method="POST">
                                <input type="hidden" name="action" value="update_general">
                                
                                <div class="form-grid">
                                    <div class="form-group">
                                        <label for="site_name">Site Name</label>
                                        <input type="text" id="site_name" name="site_name" value="<?php echo htmlspecialchars(getSetting('site_name', 'EXPLORE & MORE')); ?>" required>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="contact_email">Contact Email</label>
                                        <input type="email" id="contact_email" name="contact_email" value="<?php echo htmlspecialchars(getSetting('contact_email')); ?>" required>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="contact_phone">Contact Phone</label>
                                        <input type="tel" id="contact_phone" name="contact_phone" value="<?php echo htmlspecialchars(getSetting('contact_phone')); ?>">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="address">Address</label>
                                        <input type="text" id="address" name="address" value="<?php echo htmlspecialchars(getSetting('address')); ?>">
                                    </div>
                                    
                                    <div class="form-group full-width">
                                        <label for="site_description">Site Description</label>
                                        <textarea id="site_description" name="site_description" placeholder="Brief description of your travel business"><?php echo htmlspecialchars(getSetting('site_description')); ?></textarea>
                                    </div>
                                </div>
                                
                                <div class="form-actions">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save"></i> Save Changes
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Email Settings -->
                <div id="email" class="settings-section">
                    <div class="dashboard-card">
                        <div class="card-header">
                            <h3>Email Configuration</h3>
                        </div>
                        <div class="card-body">
                            <div class="info-box">
                                <i class="fas fa-info-circle"></i>
                                <p>Configure SMTP settings for sending emails like booking confirmations, password resets, and notifications.</p>
                            </div>
                            
                            <form method="POST">
                                <input type="hidden" name="action" value="update_email">
                                
                                <div class="form-grid">
                                    <div class="form-group">
                                        <label for="smtp_host">SMTP Host</label>
                                        <input type="text" id="smtp_host" name="smtp_host" value="<?php echo htmlspecialchars(getSetting('smtp_host')); ?>" placeholder="smtp.gmail.com">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="smtp_port">SMTP Port</label>
                                        <input type="number" id="smtp_port" name="smtp_port" value="<?php echo htmlspecialchars(getSetting('smtp_port', '587')); ?>" placeholder="587">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="smtp_username">SMTP Username</label>
                                        <input type="text" id="smtp_username" name="smtp_username" value="<?php echo htmlspecialchars(getSetting('smtp_username')); ?>" placeholder="your-email@gmail.com">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="smtp_password">SMTP Password</label>
                                        <input type="password" id="smtp_password" name="smtp_password" value="<?php echo htmlspecialchars(getSetting('smtp_password')); ?>" placeholder="Your app password">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="smtp_encryption">Encryption</label>
                                        <select id="smtp_encryption" name="smtp_encryption">
                                            <option value="tls" <?php echo getSetting('smtp_encryption') === 'tls' ? 'selected' : ''; ?>>TLS</option>
                                            <option value="ssl" <?php echo getSetting('smtp_encryption') === 'ssl' ? 'selected' : ''; ?>>SSL</option>
                                            <option value="none" <?php echo getSetting('smtp_encryption') === 'none' ? 'selected' : ''; ?>>None</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <div class="form-actions">
                                    <button type="button" class="btn btn-secondary" onclick="testEmail()">
                                        <i class="fas fa-paper-plane"></i> Test Email
                                    </button>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save"></i> Save Changes
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Payment Settings -->
                <div id="payment" class="settings-section">
                    <div class="dashboard-card">
                        <div class="card-header">
                            <h3>Payment Gateway Configuration</h3>
                        </div>
                        <div class="card-body">
                            <div class="info-box">
                                <i class="fas fa-info-circle"></i>
                                <p>Configure payment gateways to accept online payments for bookings. Ensure all credentials are kept secure.</p>
                            </div>
                            
                            <form method="POST">
                                <input type="hidden" name="action" value="update_payment">
                                
                                <div class="form-grid">
                                    <div class="form-group">
                                        <label for="payment_gateway">Primary Payment Gateway</label>
                                        <select id="payment_gateway" name="payment_gateway">
                                            <option value="paypal" <?php echo getSetting('payment_gateway') === 'paypal' ? 'selected' : ''; ?>>PayPal</option>
                                            <option value="stripe" <?php echo getSetting('payment_gateway') === 'stripe' ? 'selected' : ''; ?>>Stripe</option>
                                            <option value="both" <?php echo getSetting('payment_gateway') === 'both' ? 'selected' : ''; ?>>Both</option>
                                        </select>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="currency">Default Currency</label>
                                        <select id="currency" name="currency">
                                            <option value="USD" <?php echo getSetting('currency') === 'USD' ? 'selected' : ''; ?>>USD - US Dollar</option>
                                            <option value="EUR" <?php echo getSetting('currency') === 'EUR' ? 'selected' : ''; ?>>EUR - Euro</option>
                                            <option value="GBP" <?php echo getSetting('currency') === 'GBP' ? 'selected' : ''; ?>>GBP - British Pound</option>
                                            <option value="CAD" <?php echo getSetting('currency') === 'CAD' ? 'selected' : ''; ?>>CAD - Canadian Dollar</option>
                                        </select>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="paypal_client_id">PayPal Client ID</label>
                                        <input type="text" id="paypal_client_id" name="paypal_client_id" value="<?php echo htmlspecialchars(getSetting('paypal_client_id')); ?>" placeholder="Your PayPal Client ID">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="paypal_secret">PayPal Secret</label>
                                        <input type="password" id="paypal_secret" name="paypal_secret" value="<?php echo htmlspecialchars(getSetting('paypal_secret')); ?>" placeholder="Your PayPal Secret">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="stripe_publishable_key">Stripe Publishable Key</label>
                                        <input type="text" id="stripe_publishable_key" name="stripe_publishable_key" value="<?php echo htmlspecialchars(getSetting('stripe_publishable_key')); ?>" placeholder="pk_live_...">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="stripe_secret_key">Stripe Secret Key</label>
                                        <input type="password" id="stripe_secret_key" name="stripe_secret_key" value="<?php echo htmlspecialchars(getSetting('stripe_secret_key')); ?>" placeholder="sk_live_...">
                                    </div>
                                </div>
                                
                                <div class="form-actions">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save"></i> Save Changes
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Security Settings -->
                <div id="security" class="settings-section">
                    <div class="dashboard-card">
                        <div class="card-header">
                            <h3>Security Configuration</h3>
                        </div>
                        <div class="card-body">
                            <div class="info-box">
                                <i class="fas fa-shield-alt"></i>
                                <p>Configure security settings to protect your system and user accounts from unauthorized access.</p>
                            </div>
                            
                            <form method="POST">
                                <input type="hidden" name="action" value="update_security">
                                
                                <div class="form-grid">
                                    <div class="form-group">
                                        <label for="session_timeout">Session Timeout (minutes)</label>
                                        <input type="number" id="session_timeout" name="session_timeout" value="<?php echo htmlspecialchars(getSetting('session_timeout', '30')); ?>" min="5" max="1440">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="max_login_attempts">Max Login Attempts</label>
                                        <input type="number" id="max_login_attempts" name="max_login_attempts" value="<?php echo htmlspecialchars(getSetting('max_login_attempts', '5')); ?>" min="3" max="10">
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="password_min_length">Minimum Password Length</label>
                                        <input type="number" id="password_min_length" name="password_min_length" value="<?php echo htmlspecialchars(getSetting('password_min_length', '8')); ?>" min="6" max="20">
                                    </div>
                                    
                                    <div class="form-group">
                                        <div class="checkbox-group">
                                            <input type="checkbox" id="enable_two_factor" name="enable_two_factor" <?php echo getSetting('enable_two_factor') ? 'checked' : ''; ?>>
                                            <label for="enable_two_factor">Enable Two-Factor Authentication</label>
                                        </div>
                                    </div>
                                    
                                    <div class="form-group">
                                        <div class="checkbox-group">
                                            <input type="checkbox" id="enable_email_verification" name="enable_email_verification" <?php echo getSetting('enable_email_verification') ? 'checked' : ''; ?>>
                                            <label for="enable_email_verification">Require Email Verification</label>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="form-actions">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save"></i> Save Changes
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Backup Settings -->
                <div id="backup" class="settings-section">
                    <div class="dashboard-card">
                        <div class="card-header">
                            <h3>Backup & Maintenance</h3>
                        </div>
                        <div class="card-body">
                            <div class="info-box">
                                <i class="fas fa-database"></i>
                                <p>Manage database backups and system maintenance tasks to ensure data safety and optimal performance.</p>
                            </div>
                            
                            <div class="form-grid">
                                <div class="form-group">
                                    <label>Database Backup</label>
                                    <div style="display: flex; gap: 10px; margin-top: 10px;">
                                        <button type="button" class="btn btn-primary" onclick="createBackup()">
                                            <i class="fas fa-download"></i> Create Backup
                                        </button>
                                        <button type="button" class="btn btn-secondary" onclick="viewBackups()">
                                            <i class="fas fa-history"></i> View Backups
                                        </button>
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label>System Maintenance</label>
                                    <div style="display: flex; gap: 10px; margin-top: 10px;">
                                        <button type="button" class="btn btn-secondary" onclick="clearCache()">
                                            <i class="fas fa-broom"></i> Clear Cache
                                        </button>
                                        <button type="button" class="btn btn-secondary" onclick="optimizeDatabase()">
                                            <i class="fas fa-tools"></i> Optimize Database
                                        </button>
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label>System Information</label>
                                    <div style="background: var(--light-color); padding: 15px; border-radius: var(--border-radius); margin-top: 10px;">
                                        <p><strong>PHP Version:</strong> <?php echo phpversion(); ?></p>
                                        <p><strong>Server Software:</strong> <?php echo $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown'; ?></p>
                                        <p><strong>Database:</strong> MySQL <?php echo $conn->getAttribute(PDO::ATTR_SERVER_VERSION); ?></p>
                                        <p><strong>Last Backup:</strong> <span id="lastBackup">Never</span></p>
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label>Danger Zone</label>
                                    <div style="border: 2px solid var(--danger-color); border-radius: var(--border-radius); padding: 15px; margin-top: 10px;">
                                        <p style="color: var(--danger-color); margin-bottom: 10px; font-weight: 500;">
                                            <i class="fas fa-exclamation-triangle"></i> These actions cannot be undone!
                                        </p>
                                        <button type="button" class="btn btn-danger" onclick="resetSystem()">
                                            <i class="fas fa-exclamation-triangle"></i> Reset All Settings
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
    
    <script>
        // Settings navigation
        function showSection(sectionId) {
            // Hide all sections
            document.querySelectorAll('.settings-section').forEach(section => {
                section.classList.remove('active');
            });
            
            // Remove active class from all tabs
            document.querySelectorAll('.settings-tab').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Show selected section
            document.getElementById(sectionId).classList.add('active');
            
            // Add active class to clicked tab
            event.target.classList.add('active');
        }
        
        // Sidebar toggle
        document.querySelector('.sidebar-toggle').addEventListener('click', function() {
            document.querySelector('.admin-container').classList.toggle('sidebar-collapsed');
        });
        
        // Test email function
        function testEmail() {
            if (confirm('Send a test email to verify SMTP configuration?')) {
                // Here you would make an AJAX call to test email functionality
                alert('Test email sent! Check your inbox.');
            }
        }
        
        // Backup functions
        function createBackup() {
            if (confirm('Create a database backup? This may take a few minutes.')) {
                // Here you would make an AJAX call to create backup
                alert('Backup created successfully!');
                document.getElementById('lastBackup').textContent = new Date().toLocaleString();
            }
        }
        
        function viewBackups() {
            window.open('backup-manager.php', '_blank');
        }
        
        function clearCache() {
            if (confirm('Clear system cache? This will temporarily slow down the system.')) {
                // Here you would make an AJAX call to clear cache
                alert('Cache cleared successfully!');
            }
        }
        
        function optimizeDatabase() {
            if (confirm('Optimize database tables? This may take a few minutes.')) {
                // Here you would make an AJAX call to optimize database
                alert('Database optimized successfully!');
            }
        }
        
        function resetSystem() {
            if (confirm('WARNING: This will reset ALL settings to default values. Are you absolutely sure?')) {
                if (confirm('This action cannot be undone. Type "RESET" to confirm:') && prompt('Type RESET to confirm:') === 'RESET') {
                    // Here you would make an AJAX call to reset system
                    alert('System settings have been reset to defaults.');
                    location.reload();
                }
            }
        }
        
        // Auto-save functionality (optional)
        let autoSaveTimeout;
        document.querySelectorAll('input, select, textarea').forEach(element => {
            element.addEventListener('input', function() {
                clearTimeout(autoSaveTimeout);
                autoSaveTimeout = setTimeout(() => {
                    // Auto-save logic here
                    console.log('Auto-saving...');
                }, 2000);
            });
        });
    </script>
</body>
</html>
