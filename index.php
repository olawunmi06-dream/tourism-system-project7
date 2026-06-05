<?php
// Start session if not already started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Include database connection
require_once 'connect.php';

// Check if user is logged in
$isLoggedIn = isset($_SESSION['user_id']);

/**
 * Function to fetch all destinations from the database
 */
function getDestinations($conn) {
    try {
        // Prepare SQL statement to select all destinations
        $stmt = $conn->prepare("SELECT * FROM destinations ORDER BY destination_name ASC");
        $stmt->execute();
        
        // Fetch all destinations as an associative array
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        // Log error and return empty array
        error_log("Error fetching destinations: " . $e->getMessage(), 0);
        return [];
    }
}

/**
 * Function to fetch tour packages from the database
 */
function getTourPackages($conn, $limit = 8) {
    try {
        // Prepare SQL statement to select tour packages with destination info
        $sql = "SELECT tp.*, d.destination_name, d.city, d.image_url 
                FROM tour_packages tp
                JOIN destinations d ON tp.destination_id = d.destination_id
                WHERE tp.tour_status = 'available'
                ORDER BY tp.created_at DESC";
        
        if ($limit > 0) {
            $sql .= " LIMIT " . $limit;
        }
        
        $stmt = $conn->prepare($sql);
        $stmt->execute();
        
        // Fetch all tour packages as an associative array
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        // Log error and return empty array
        error_log("Error fetching tour packages: " . $e->getMessage(), 0);
        return [];
    }
}

/**
 * Function to fetch reviews from the database
 */
function getReviews($conn, $limit = 5) {
    try {
        // Prepare SQL statement to select reviews with user and tour package info
        $sql = "SELECT r.*, u.first_name, u.last_name, tp.tour_package_name, d.destination_name 
                FROM reviews r
                JOIN users u ON r.user_id = u.user_id
                JOIN tour_packages tp ON r.tour_package_id = tp.tour_package_id
                JOIN destinations d ON tp.destination_id = d.destination_id
                ORDER BY r.created_at DESC";
        
        if ($limit > 0) {
            $sql .= " LIMIT " . $limit;
        }
        
        $stmt = $conn->prepare($sql);
        $stmt->execute();
        
        // Fetch all reviews as an associative array
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        // Log error and return empty array
        error_log("Error fetching reviews: " . $e->getMessage(), 0);
        return [];
    }
}

/**
 * Function to ensure contact_messages table has correct structure
 */
function ensureContactTableStructure($conn) {
    try {
        // Check if table exists
        $tableCheck = $conn->query("SHOW TABLES LIKE 'contact_messages'");
        
        if ($tableCheck->rowCount() == 0) {
            // Create the table with correct structure
            $createTable = "
                CREATE TABLE contact_messages (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    message_id VARCHAR(20) NOT NULL UNIQUE,
                    name VARCHAR(100) NOT NULL,
                    email VARCHAR(100) NOT NULL,
                    subject VARCHAR(200) NOT NULL,
                    message TEXT NOT NULL,
                    submission_date DATETIME NOT NULL,
                    is_read TINYINT(1) DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    storage_method VARCHAR(50) DEFAULT 'database'
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ";
            $conn->exec($createTable);
            
            // Add indexes
            $conn->exec("CREATE INDEX idx_message_id ON contact_messages(message_id)");
            $conn->exec("CREATE INDEX idx_email ON contact_messages(email)");
            $conn->exec("CREATE INDEX idx_submission_date ON contact_messages(submission_date)");
            
            return true;
        } else {
            // Check if required columns exist
            $result = $conn->query("DESCRIBE contact_messages");
            $columns = [];
            while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
                $columns[] = $row['Field'];
            }
            
            // Add missing columns
            $requiredColumns = [
                'id' => 'INT AUTO_INCREMENT PRIMARY KEY',
                'message_id' => 'VARCHAR(20) NOT NULL',
                'name' => 'VARCHAR(100) NOT NULL',
                'email' => 'VARCHAR(100) NOT NULL',
                'subject' => 'VARCHAR(200) NOT NULL',
                'message' => 'TEXT NOT NULL',
                'submission_date' => 'DATETIME NOT NULL',
                'is_read' => 'TINYINT(1) DEFAULT 0',
                'created_at' => 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP',
                'storage_method' => 'VARCHAR(50) DEFAULT "database"'
            ];
            
            foreach ($requiredColumns as $column => $definition) {
                if (!in_array($column, $columns)) {
                    if ($column === 'id') {
                        $conn->exec("ALTER TABLE contact_messages ADD COLUMN id INT AUTO_INCREMENT PRIMARY KEY FIRST");
                    } else {
                        $conn->exec("ALTER TABLE contact_messages ADD COLUMN $column $definition");
                    }
                }
            }
            
            return true;
        }
    } catch (PDOException $e) {
        error_log("Error ensuring contact table structure: " . $e->getMessage(), 0);
        return false;
    }
}

// Contact form processing - DUAL STORAGE: DATABASE + FILE BACKUP
$contactSuccess = false;
$contactError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['name'], $_POST['email'], $_POST['subject'], $_POST['message'])) {
    // Sanitize and validate input
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $subject = trim($_POST['subject']);
    $message = trim($_POST['message']);
    
    // Validation
    if (empty($name)) {
        $contactError = "Name is required.";
    } elseif (empty($email)) {
        $contactError = "Email is required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $contactError = "Please enter a valid email address.";
    } elseif (empty($subject)) {
        $contactError = "Subject is required.";
    } elseif (empty($message)) {
        $contactError = "Message is required.";
    } elseif (strlen($name) > 100) {
        $contactError = "Name must be less than 100 characters.";
    } elseif (strlen($email) > 100) {
        $contactError = "Email must be less than 100 characters.";
    } elseif (strlen($subject) > 200) {
        $contactError = "Subject must be less than 200 characters.";
    } elseif (strlen($message) > 5000) {
        $contactError = "Message must be less than 5000 characters.";
    } else {
        // Generate unique message ID
        $messageId = 'MSG' . date('Ymd') . sprintf('%06d', mt_rand(1, 999999));
        $submissionDate = date('Y-m-d H:i:s');
        
        // Storage results tracking
        $databaseSaved = false;
        $fileSaved = false;
        $emailSent = false;
        $storageErrors = [];
        
        // METHOD 1: Try to save to database
        try {
            // Ensure table structure is correct
            if (ensureContactTableStructure($conn)) {
                // Check if message ID already exists (very unlikely but good practice)
                $checkStmt = $conn->prepare("SELECT id FROM contact_messages WHERE message_id = :message_id");
                $checkStmt->bindParam(':message_id', $messageId);
                $checkStmt->execute();
                
                // If message ID exists, generate a new one
                $attempts = 0;
                while ($checkStmt->rowCount() > 0 && $attempts < 10) {
                    $messageId = 'MSG' . date('Ymd') . sprintf('%06d', mt_rand(1, 999999));
                    $checkStmt->bindParam(':message_id', $messageId);
                    $checkStmt->execute();
                    $attempts++;
                }
                
                // Insert contact message into database
                $stmt = $conn->prepare("
                    INSERT INTO contact_messages (message_id, name, email, subject, message, submission_date, is_read, storage_method) 
                    VALUES (:message_id, :name, :email, :subject, :message, :submission_date, 0, 'database')
                ");
                
                $stmt->bindValue(':message_id', $messageId);
                $stmt->bindValue(':name', $name);
                $stmt->bindValue(':email', $email);
                $stmt->bindValue(':subject', $subject);
                $stmt->bindValue(':message', $message);
                $stmt->bindValue(':submission_date', $submissionDate);
                
                if ($stmt->execute()) {
                    $databaseSaved = true;
                } else {
                    $storageErrors[] = "Database insert failed";
                }
            } else {
                $storageErrors[] = "Could not ensure database table structure";
            }
            
        } catch(PDOException $e) {
            $storageErrors[] = "Database error: " . $e->getMessage();
            error_log("Contact form database error: " . $e->getMessage(), 0);
        } catch(Exception $e) {
            $storageErrors[] = "Database general error: " . $e->getMessage();
            error_log("Contact form database general error: " . $e->getMessage(), 0);
        }
        
        // METHOD 2: Save to file (always attempt this as backup)
        try {
            $logDir = 'contact_logs';
            if (!is_dir($logDir)) {
                if (!mkdir($logDir, 0755, true)) {
                    throw new Exception("Could not create contact_logs directory");
                }
            }
            
            $logFile = $logDir . '/contact_' . date('Ymd_His') . '_' . $messageId . '.txt';
            $logContent = "=== CONTACT FORM SUBMISSION ===\n";
            $logContent .= "Message ID: $messageId\n";
            $logContent .= "Submission Date: $submissionDate\n";
            $logContent .= "Database Saved: " . ($databaseSaved ? 'YES' : 'NO') . "\n";
            $logContent .= "Storage Method: " . ($databaseSaved ? 'Database + File' : 'File Only') . "\n";
            $logContent .= "================================\n\n";
            $logContent .= "Name: $name\n";
            $logContent .= "Email: $email\n";
            $logContent .= "Subject: $subject\n\n";
            $logContent .= "Message:\n$message\n\n";
            $logContent .= "================================\n";
            $logContent .= "Server Info:\n";
            $logContent .= "IP Address: " . ($_SERVER['REMOTE_ADDR'] ?? 'Unknown') . "\n";
            $logContent .= "User Agent: " . ($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown') . "\n";
            $logContent .= "Timestamp: " . time() . "\n";
            
            if (file_put_contents($logFile, $logContent)) {
                $fileSaved = true;
                
                // If database failed, try to update the file with database error info
                if (!$databaseSaved && !empty($storageErrors)) {
                    $errorContent = "\n\nDATABASE ERRORS:\n";
                    foreach ($storageErrors as $error) {
                        $errorContent .= "- $error\n";
                    }
                    file_put_contents($logFile, $errorContent, FILE_APPEND);
                }
            } else {
                $storageErrors[] = "File save failed";
            }
        } catch (Exception $e) {
            $storageErrors[] = "File error: " . $e->getMessage();
            error_log("Contact form file error: " . $e->getMessage(), 0);
        }
        
        // METHOD 3: Try to send email notification
        try {
            $to = "olawunmijamal2020@gmail.com"; // Change this to your email address
            $emailSubject = "Contact Form: " . $subject; 
            
            $emailBody = "New contact form submission received:\n\n";
            $emailBody .= "Message ID: " . $messageId . "\n";
            $emailBody .= "Date: " . $submissionDate . "\n";
            $emailBody .= "Storage: ";
            if ($databaseSaved && $fileSaved) {
                $emailBody .= "Database + File\n";
            } elseif ($databaseSaved) {
                $emailBody .= "Database Only\n";
            } elseif ($fileSaved) {
                $emailBody .= "File Only\n";
            } else {
                $emailBody .= "STORAGE FAILED!\n";
            }
            $emailBody .= "\n";
            $emailBody .= "Name: " . $name . "\n";
            $emailBody .= "Email: " . $email . "\n";
            $emailBody .= "Subject: " . $subject . "\n\n";
            $emailBody .= "Message:\n" . $message . "\n";
            
            if (!empty($storageErrors)) {
                $emailBody .= "\n\nStorage Errors:\n";
                foreach ($storageErrors as $error) {
                    $emailBody .= "- $error\n";
                }
            }
            
            $headers = "From: " . $email . "\r\n";
            $headers .= "Reply-To: " . $email . "\r\n";
            
            if (mail($to, $emailSubject, $emailBody, $headers)) {
                $emailSent = true;
            }
        } catch (Exception $e) {
            error_log("Contact form email error: " . $e->getMessage(), 0);
        }
        
        // Determine success based on storage methods
        if ($databaseSaved || $fileSaved) {
            $storageMethod = '';
            if ($databaseSaved && $fileSaved) {
                $storageMethod = 'database and file backup';
            } elseif ($databaseSaved) {
                $storageMethod = 'database';
            } elseif ($fileSaved) {
                $storageMethod = 'file backup';
            }
            
            $_SESSION['contact_success'] = "Thank you for your message! We have received your inquiry (Message ID: $messageId) and saved it to our $storageMethod. We will get back to you within 24 hours.";
            
            // Redirect to prevent form resubmission
            header("Location: index.php#contact");
            exit();
        } else {
            // Both storage methods failed
            $contactError = "We're sorry, but there was an error saving your message. Please try again later or contact us directly at info@exploreandmore.com";
            if (!empty($storageErrors)) {
                error_log("All contact form storage methods failed: " . implode(', ', $storageErrors), 0);
            }
        }
    }
    
    // If there's an error, store it in session
    if (!empty($contactError)) {
        $_SESSION['contact_error'] = $contactError;
    }
}

// Get destinations from database
$destinations = getDestinations($conn);

// Get tour packages from database
$tourPackages = getTourPackages($conn);

// Get reviews from database
$reviews = getReviews($conn);


?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EXPLORE AND MORE - Online Tourism Management</title>
    <link rel="stylesheet" href="style.css">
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

        /* Enhanced Header - Styled like register page with bold blue */
        header {
            background: linear-gradient(135deg, rgba(0, 102, 204, 0.95), rgba(0, 85, 170, 0.95));
            backdrop-filter: blur(20px);
            position: fixed;
            width: 100%;
            top: 0;
            z-index: 1000;
            border-bottom: 2px solid rgba(255, 215, 0, 0.3);
            box-shadow: 0 8px 32px rgba(0, 102, 204, 0.3);
        }

        header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-gold), var(--primary-blue));
            background-size: 200% 100%;
            animation: shimmer 3s ease-in-out infinite;
        }

        @keyframes shimmer {
            0%, 100% { background-position: 200% 0; }
            50% { background-position: -200% 0; }
        }

        header .container {
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 25px 5%;
            max-width: 1200px;
            margin: 0 auto;
            position: relative;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 20px;
            position: relative;
        }

        .logo::before {
            content: '';
            position: absolute;
            top: -10px;
            left: -15px;
            right: -15px;
            bottom: -10px;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.1), rgba(255, 215, 0, 0.1));
            border-radius: 15px;
            z-index: -1;
        }

        .logo h1 {
            font-size: 2.5rem;
            color: var(--text-light);
            font-style: italic;
            font-weight: 700;
            text-shadow: 2px 2px 8px rgba(0, 0, 0, 0.3);
            background: linear-gradient(135deg, #ffffff, #f0f8ff);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            letter-spacing: -1px;
        }

        .logo-icon {
            font-size: 2.5rem;
            color: var(--accent-gold);
            text-shadow: 2px 2px 8px rgba(0, 0, 0, 0.3);
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }

        /* Enhanced Navigation */
        nav {
            position: fixed;
            width: 100%;
            top: 95px;
            z-index: 999;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.95), rgba(248, 250, 252, 0.95));
            backdrop-filter: blur(20px);
            box-shadow: 0 8px 32px rgba(0, 102, 204, 0.15);
            border-bottom: 1px solid rgba(0, 102, 204, 0.1);
        }

        nav .container {
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 18px 5%;
            max-width: 1200px;
            margin: 0 auto;
        }

        nav ul {
            display: flex;
            list-style: none;
            gap: 35px;
        }

        nav ul li a {
            text-decoration: none;
            color: var(--text-dark);
            font-weight: 600;
            font-size: 1.05rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            padding: 12px 20px;
            border-radius: 12px;
            background: linear-gradient(135deg, transparent, transparent);
        }

        nav ul li a::before {
            content: '';
            position: absolute;
            bottom: 0;
            left: 50%;
            width: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-gold));
            transition: all 0.3s ease;
            transform: translateX(-50%);
            border-radius: 2px;
        }

        nav ul li a:hover,
        nav ul li a.active {
            color: var(--primary-blue);
            background: linear-gradient(135deg, rgba(0, 102, 204, 0.1), rgba(0, 102, 204, 0.05));
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 102, 204, 0.2);
        }

        nav ul li a:hover::before,
        nav ul li a.active::before {
            width: 80%;
        }

        nav ul li a[href="my-bookings.php"] {
            color: var(--primary-blue) !important;
            font-weight: 700;
            position: relative;
            background: linear-gradient(135deg, rgba(0, 102, 204, 0.15), rgba(0, 102, 204, 0.1));
        }

        nav ul li a[href="my-bookings.php"]:after {
            content: "NEW";
            position: absolute;
            top: -8px;
            right: -10px;
            background: linear-gradient(135deg, #ff6b6b, #ff5252);
            color: white;
            font-size: 10px;
            padding: 3px 8px;
            border-radius: 12px;
            font-weight: bold;
            animation: bounce 2s infinite;
            box-shadow: 0 4px 15px rgba(255, 107, 107, 0.4);
        }

        @keyframes bounce {
            0%, 20%, 50%, 80%, 100% { transform: translateY(0); }
            40% { transform: translateY(-5px); }
            60% { transform: translateY(-3px); }
        }

        /* Enhanced Auth Buttons */
        .auth-buttons {
            position: fixed;
            top: 25px;
            right: 25px;
            z-index: 1001;
            display: flex;
            gap: 15px;
        }

        .btn {
            padding: 12px 24px;
            border-radius: 12px;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.95rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border: none;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            position: relative;
            overflow: hidden;
        }

        .btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s ease;
        }

        .btn:hover::before {
            left: 100%;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary-blue), var(--primary-blue-dark));
            color: var(--text-light);
            box-shadow: 0 8px 25px rgba(0, 102, 204, 0.3);
        }

        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(0, 102, 204, 0.4);
        }

        .btn-outline {
            background: rgba(255, 255, 255, 0.9);
            color: var(--primary-blue);
            border: 2px solid var(--primary-blue);
            backdrop-filter: blur(10px);
        }

        .btn-outline:hover {
            background: var(--primary-blue);
            color: var(--text-light);
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(0, 102, 204, 0.4);
        }

        /* Alert Styles */
        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 12px;
            font-weight: 500;
            animation: slideIn 0.3s ease-out;
        }

        .alert-success {
            background: linear-gradient(135deg, rgba(40, 167, 69, 0.1), rgba(40, 167, 69, 0.05));
            color: #155724;
            border: 1px solid rgba(40, 167, 69, 0.2);
            border-left: 4px solid var(--success-color);
        }

        .alert-error {
            background: linear-gradient(135deg, rgba(220, 53, 69, 0.1), rgba(220, 53, 69, 0.05));
            color: #721c24;
            border: 1px solid rgba(220, 53, 69, 0.2);
            border-left: 4px solid var(--error-color);
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Form Styles */
        .form-group {
            margin-bottom: 25px;
            position: relative;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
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

        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 15px 20px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 1rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            font-family: inherit;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.02);
        }

        .form-group input:focus,
        .form-group textarea:focus {
            border-color: var(--primary-blue);
            background: #ffffff;
            outline: none;
            box-shadow: 
                0 0 0 4px rgba(0, 102, 204, 0.1),
                0 8px 25px rgba(0, 102, 204, 0.15);
            transform: translateY(-2px);
        }

        .form-group input:hover:not(:focus),
        .form-group textarea:hover:not(:focus) {
            border-color: #cbd5e1;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }

        .form-group textarea {
            resize: vertical;
            min-height: 120px;
        }

        /* Character Counter */
        .char-counter {
            text-align: right;
            font-size: 0.8rem;
            color: #666;
            margin-top: 5px;
            transition: color 0.3s ease;
        }

        .char-counter.warning {
            color: var(--error-color);
        }

        /* Contact Form Specific Styles */
        .contact-form-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 40px;
            position: relative;
            overflow: hidden;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.1);
        }

        .contact-form-container::before {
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

        .contact-header {
            text-align: center;
            margin-bottom: 30px;
            position: relative;
        }

        .contact-header::after {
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

        .contact-header h2 {
            font-size: 2rem;
            background: linear-gradient(135deg, var(--primary-blue), var(--primary-blue-dark));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 10px;
            font-weight: 700;
        }

        .contact-header p {
            color: #64748b;
            font-size: 1rem;
        }

        /* Enhanced Button Styles */
        .btn-submit {
            width: 100%;
            padding: 18px;
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--primary-blue-dark) 50%, var(--primary-blue) 100%);
            background-size: 200% 100%;
            color: var(--text-light);
            border: none;
            border-radius: 12px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            position: relative;
            overflow: hidden;
            box-shadow: 0 8px 25px rgba(0, 102, 204, 0.3);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .btn-submit::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s ease;
        }

        .btn-submit:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(0, 102, 204, 0.4);
            background-position: 100% 0;
        }

        .btn-submit:hover::before {
            left: 100%;
        }

        .btn-submit:active {
            transform: translateY(-1px);
        }

        .btn-submit:disabled {
            opacity: 0.7;
            cursor: not-allowed;
            transform: none;
        }

        /* Enhanced Dashboard Section Styles - Bold Blue Theme */
        .user-dashboard {
            background: linear-gradient(135deg, var(--primary-blue-gradient-start) 0%, var(--primary-blue-gradient-end) 100%);
            padding: 80px 0;
            margin: 40px 0;
            position: relative;
            overflow: hidden;
        }

        .user-dashboard::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: 
                radial-gradient(circle at 20% 80%, rgba(255, 215, 0, 0.1) 0%, transparent 50%),
                radial-gradient(circle at 80% 20%, rgba(255, 255, 255, 0.1) 0%, transparent 50%);
            z-index: 1;
        }

        .user-dashboard .section-header {
            text-align: center;
            margin-bottom: 50px;
            position: relative;
            z-index: 2;
        }

        .user-dashboard .section-header h2 {
            color: white;
            margin-bottom: 15px;
            font-size: 3rem;
            font-weight: 700;
            text-shadow: 2px 2px 8px rgba(0, 0, 0, 0.3);
            background: linear-gradient(135deg, #ffffff, #f0f8ff);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            letter-spacing: -1px;
        }

        .user-dashboard .section-header p {
            color: rgba(255,255,255,0.95);
            font-size: 1.3rem;
            font-weight: 400;
            text-shadow: 1px 1px 3px rgba(0, 0, 0, 0.2);
        }

        .dashboard-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 40px;
            max-width: 1000px;
            margin: 0 auto;
            position: relative;
            z-index: 2;
        }

        .dashboard-card {
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.98), rgba(248, 250, 252, 0.95));
            backdrop-filter: blur(20px);
            padding: 45px 30px;
            border-radius: 25px;
            text-align: center;
            box-shadow: 
                0 20px 60px rgba(0, 0, 0, 0.15),
                0 8px 32px rgba(0, 102, 204, 0.1);
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .dashboard-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-gold), var(--primary-blue));
            background-size: 200% 100%;
            animation: shimmer 3s ease-in-out infinite;
        }

        .dashboard-card::after {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(0, 102, 204, 0.05), transparent);
            transition: left 0.6s ease;
        }

        .dashboard-card:hover::after {
            left: 100%;
        }

        .dashboard-card:hover {
            transform: translateY(-12px) scale(1.02);
            box-shadow: 
                0 30px 80px rgba(0, 0, 0, 0.2),
                0 15px 50px rgba(0, 102, 204, 0.2);
        }

        .dashboard-card .card-icon {
            font-size: 4rem;
            margin-bottom: 25px;
            display: block;
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-gold));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            text-shadow: 2px 2px 8px rgba(0, 102, 204, 0.2);
        }

        .dashboard-card h3 {
            color: var(--primary-blue);
            margin-bottom: 20px;
            font-size: 1.6rem;
            font-weight: 700;
            letter-spacing: -0.5px;
        }

        .dashboard-card p {
            color: #64748b;
            margin-bottom: 30px;
            line-height: 1.7;
            font-size: 1.05rem;
            font-weight: 400;
        }

        .dashboard-card .btn {
            width: 100%;
            padding: 15px 25px;
            font-weight: 700;
            font-size: 1.05rem;
            border-radius: 15px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            background: linear-gradient(135deg, var(--primary-blue), var(--primary-blue-dark));
            color: white;
            border: none;
            box-shadow: 0 8px 25px rgba(0, 102, 204, 0.3);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .dashboard-card .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(0, 102, 204, 0.4);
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

        /* Success Message Styling */
        .booking-success-banner {
            background: linear-gradient(135deg, #28a745, #20c997);
            color: white;
            padding: 20px;
            border-radius: 15px;
            margin: 20px 0;
            text-align: center;
            box-shadow: 0 8px 25px rgba(40, 167, 69, 0.3);
            animation: slideInFromTop 0.5s ease-out;
        }

        @keyframes slideInFromTop {
            from {
                opacity: 0;
                transform: translateY(-30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Testimonial Slider */
        .testimonial-slider {
            position: relative;
            overflow: hidden;
            border-radius: 15px;
        }

        .testimonial-slide {
            display: none;
            opacity: 0;
            transition: opacity 0.5s ease-in-out;
        }

        .testimonial-slide.active {
            display: block;
            opacity: 1;
        }

        .testimonial-controls {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 20px;
            margin-top: 30px;
        }

        .testimonial-controls button {
            background: var(--primary-blue);
            color: white;
            border: none;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .testimonial-controls button:hover {
            background: var(--primary-blue-dark);
            transform: scale(1.1);
        }

        .testimonial-dots {
            display: flex;
            gap: 10px;
        }

        .dot {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #ddd;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .dot.active {
            background: var(--primary-blue);
            transform: scale(1.2);
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .auth-buttons {
                position: relative;
                top: auto;
                right: auto;
                margin: 10px 0;
                justify-content: center;
            }

            nav {
                position: relative;
                top: auto;
            }

            nav ul {
                flex-direction: column;
                gap: 10px;
                text-align: center;
            }

            .dashboard-grid {
                grid-template-columns: 1fr !important;
                gap: 25px !important;
                padding: 0 20px;
            }

            .user-dashboard .section-header h2 {
                font-size: 2.2rem;
            }

            .dashboard-card {
                padding: 35px 25px;
            }

            nav ul li a[href="my-bookings.php"]:after {
                display: none;
            }

            .contact-form-container {
                padding: 25px 20px;
            }

            .form-group input,
            .form-group textarea {
                padding: 12px 16px;
            }

            header .container {
                padding: 20px 5%;
            }

            .logo h1 {
                font-size: 2rem;
            }

            .logo-icon {
                font-size: 2rem;
            }
        }

        @media (max-width: 480px) {
            .dashboard-grid {
                padding: 0 15px;
            }
            
            .user-dashboard {
                padding: 60px 0;
            }
            
            .btn-submit {
                padding: 15px;
                font-size: 1rem;
            }

            .contact-header h2 {
                font-size: 1.5rem;
            }

            .user-dashboard .section-header h2 {
                font-size: 1.8rem;
            }

            .dashboard-card {
                padding: 30px 20px;
            }
        }

        /* Loading Animation */
        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255,255,255,.3);
            border-radius: 50%;
            border-top-color: #fff;
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* Ripple Effect */
        .ripple {
            position: absolute;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.3);
            transform: scale(0);
            animation: ripple-animation 0.6s linear;
            pointer-events: none;
        }

        @keyframes ripple-animation {
            to {
                transform: scale(4);
                opacity: 0;
            }
        }

        /* Welcome Notification */
        .welcome-notification {
            position: fixed;
            top: 20px;
            right: 20px;
            background: linear-gradient(135deg, #28a745, #20c997);
            color: white;
            padding: 15px 20px;
            border-radius: 10px;
            box-shadow: 0 8px 25px rgba(40, 167, 69, 0.3);
            z-index: 1000;
            opacity: 0;
            transform: translateX(100%);
            transition: all 0.5s ease;
            max-width: 300px;
        }

        .welcome-notification.show {
            opacity: 1;
            transform: translateX(0);
        }

        .welcome-notification .close-btn {
            background: none;
            border: none;
            color: white;
            font-size: 1.2rem;
            cursor: pointer;
            margin-left: auto;
            padding: 0;
            width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
    </style>
</head>
<body>
    <!-- Enhanced Header Section - Styled like register page -->
    <header>
        <div class="container">
            <div class="logo">
                <i class="fas fa-compass logo-icon"></i>
                <h1>EXPLORE AND MORE</h1>
            </div>
        </div>
    </header>

    <!-- Enhanced Navigation -->
    <nav>
        <div class="container">
            <ul>
                <li><a href="#home" class="active">Home</a></li>
                <li><a href="#destinations">Destinations</a></li>
                <li><a href="#packages">Tour Packages</a></li>
                <li><a href="#ola">About Us</a></li> 
                <li><a href="#contact">Contact</a></li>
                <?php if ($isLoggedIn): ?>
                    <li><a href="my-bookings.php">
                        <i class="fas fa-suitcase-rolling"></i> My Bookings
                    </a></li>
                <?php endif; ?>
            </ul>
        </div>
    </nav>

    <!-- Enhanced Auth Buttons -->
    <div class="auth-buttons">
        <?php if ($isLoggedIn): ?>
            <a href="logout.php" class="btn btn-primary">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        <?php else: ?>
            <a href="login.php" class="btn btn-primary">
                <i class="fas fa-sign-in-alt"></i> Login
            </a>
            <a href="register.php" class="btn btn-outline">
                <i class="fas fa-user-plus"></i> Register
            </a>
        <?php endif; ?>
    </div>

    <!-- Success Banner for Recent Bookings -->
    <?php if ($isLoggedIn && isset($_SESSION['recent_booking'])): ?>
    <div class="booking-success-banner">
        <div class="container">
            <h3>🎉 Welcome Back! Your Recent Booking is Confirmed</h3>
            <p>Booking ID: #<?php echo $_SESSION['recent_booking']['booking_id']; ?> - <?php echo $_SESSION['recent_booking']['tour_name']; ?></p>
            <a href="my-bookings.php" class="btn btn-outline" style="color: white; border-color: white;">View All Bookings</a>
        </div>
    </div>
    <?php unset($_SESSION['recent_booking']); endif; ?>

    <!-- Hero Section - Keep as requested -->
    <section id="home" class="hero" style="background-image: url(images/destinations/hero.jpg); background-size: cover; background-position: center; min-height: 100vh; display: flex; align-items: center; justify-content: center; position: relative; margin-top: 160px;">
        <div class="absolute-overlay" style="position: absolute; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0, 0, 0, 0.4);"></div>
        <div class="container" style="position: relative; z-index: 10; text-align: center; color: white;">
            <div class="hero-content">
                <h1 style="color:blue;font-style: italic; font-size: 3.5rem; margin-bottom: 1rem;">Discover the World with Us</h1>
                <p style="font-style: oblique; font-size: 1.5rem; margin-bottom: 2rem;">Explore amazing destinations and create unforgettable memories</p>
                <div class="search-box" style="display: flex; max-width: 500px; margin: 0 auto; background: white; border-radius: 50px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.3);">
                    <input type="text" placeholder="Search destinations..." style="flex: 1; padding: 15px 25px; border: none; outline: none; font-size: 1rem;">
                    <button class="btn btn-primary" style="border-radius: 0 50px 50px 0; padding: 15px 30px;">Search</button>
                </div>
            </div>
        </div>
    </section>

    <!-- Enhanced User Dashboard Section (For logged-in users) - Bold Blue Theme -->
    <?php if ($isLoggedIn): ?>
    <section class="user-dashboard" style="background-image: url(images/destinations/welcome.jpg); background-size: cover; background-position: center;">
        <div class="container">    
            <div class="section-header">
                <h2>Welcome Back!</h2>
                <p>Manage your bookings and explore new destinations</p>
            </div>   
            
            <div class="dashboard-grid">
                <div class="dashboard-card">
                    <span class="card-icon">🧳</span>
                    <h3>My Bookings</h3>
                    <p>View and manage all your travel bookings in one convenient place</p>
                    <a href="my-bookings.php" class="btn btn-primary">
                        <i class="fas fa-suitcase-rolling"></i> View Bookings
                    </a>
                </div>
                
                <div class="dashboard-card">
                    <span class="card-icon">✈</span>
                    <h3>Book New Trip</h3>
                    <p>Discover amazing destinations and book your next adventure today</p>
                    <a href="booking-form.php" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Book Now
                    </a>
                </div>
                
                <div class="dashboard-card">
                    <span class="card-icon">⭐</span>
                    <h3>Share Experience</h3>
                    <p>Write a review about your recent trip and help other travelers</p>
                    <a href="reviews-form.php" class="btn btn-primary">
                        <i class="fas fa-star"></i> Write Review
                    </a>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- Featured Destinations -->
    <section id="destinations" class="destinations" style="padding: 80px 0;">
        <div class="container">
            <div class="section-header" style="text-align: center; margin-bottom: 60px;">
                <h2 style="color: blue; font-style: italic; font-size: 2.5rem; margin-bottom: 1rem;">Popular Destinations</h2>
                <p style="color: blue; font-style: italic; font-size: 1.2rem;">Explore our most visited places around the world</p>
            </div>
            <div class="destination-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 30px;">
                <?php if (empty($destinations)): ?>
                    <p>No destinations found. Please check back later.</p>
                <?php else: ?>
                    <?php foreach ($destinations as $destination): ?>
                        <div class="destination-card" style="background: white; border-radius: 15px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.1); transition: transform 0.3s ease;">
                            <div class="destination-img" style="height: 200px; overflow: hidden;">
                                <?php 
                                $imageUrl = !empty($destination['image_url']) ? $destination['image_url'] : '/placeholder.svg?height=300&width=400';
                                ?>
                                <img src="<?php echo htmlspecialchars($imageUrl); ?>" alt="<?php echo htmlspecialchars($destination['destination_name']); ?>" style="width: 100%; height: 100%; object-fit: cover;">
                            </div>
                            <div class="destination-info" style="padding: 25px;">
                                <h3 style="font-size: 1.3rem; margin-bottom: 10px;"><?php echo htmlspecialchars($destination['destination_name']); ?>, <?php echo htmlspecialchars($destination['city']); ?></h3>
                                <p style="color: #666; margin-bottom: 20px;"><?php echo htmlspecialchars(substr($destination['description'], 0, 100)); ?>...</p>
                                <a href="destination.php?id=<?php echo $destination['destination_id']; ?>&slug=<?php echo strtolower(str_replace(' ', '-', $destination['destination_name'])); ?>" class="btn btn-primary">View Details</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- Tour Packages -->
    <section id="packages" class="packages" style="padding: 80px 0; background: #f8f9fa;">
        <div class="container">
            <div class="section-header" style="text-align: center; margin-bottom: 60px;">
                <h2 style="font-size: 2.5rem; margin-bottom: 1rem;">Tour Packages</h2>
                <p style="font-size: 1.2rem; color: #666;">Choose from our carefully crafted tour packages</p>
            </div>
            <div class="package-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 30px; margin-bottom: 60px;">
                <?php if (empty($tourPackages)): ?>
                    <p>No tour packages found. Please check back later.</p>
                <?php else: ?>
                    <?php foreach ($tourPackages as $package): ?>
                        <div class="package-card" data-package-id="<?php echo $package['tour_package_id']; ?>" style="background: white; border-radius: 15px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.1); transition: transform 0.3s ease; position: relative;">
                            <div class="package-img" style="height: 250px; overflow: hidden; position: relative;">
                                <?php 
                                $imageUrl = !empty($package['image_url']) ? $package['image_url'] : '/placeholder.svg?height=250&width=350';
                                ?>
                                <img src="<?php echo htmlspecialchars($imageUrl); ?>" alt="<?php echo htmlspecialchars($package['tour_package_name']); ?>" style="width: 100%; height: 100%; object-fit: cover;">
                                <div class="package-price" style="position: absolute; top: 15px; right: 15px; background: var(--primary-blue); color: white; padding: 8px 15px; border-radius: 20px; font-weight: bold;">$<?php echo number_format($package['price'], 2); ?></div>
                            </div>
                            <div class="package-info" style="padding: 25px;">
                                <h3 style="font-size: 1.3rem; margin-bottom: 15px;"><?php echo htmlspecialchars($package['tour_package_name']); ?></h3>
                                <div class="package-details" style="display: flex; flex-wrap: wrap; gap: 15px; margin-bottom: 15px; font-size: 0.9rem; color: #666;">
                                    <span style="display: flex; align-items: center; gap: 5px;"><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($package['destination_name']); ?>, <?php echo htmlspecialchars($package['city']); ?></span>
                                    <span style="display: flex; align-items: center; gap: 5px;"><i class="fas fa-calendar-alt"></i> <?php echo $package['duration']; ?> Days</span>
                                    <span style="display: flex; align-items: center; gap: 5px;"><i class="fas fa-users"></i> Max <?php echo $package['capacity']; ?> People</span>
                                </div>
                                <p style="color: #666; margin-bottom: 20px;"><?php echo htmlspecialchars(substr($package['description'], 0, 100)); ?>...</p>
                                <a href="booking-form.php" class="btn btn-primary" style="width: 100%; text-align: center;">Book Now</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <!-- Enhanced Centralized Booking and Review Buttons -->
            <div class="package-actions" style="text-align: center; display: flex; justify-content: center; align-items: center; gap: 20px; flex-wrap: wrap;">
                <a href="booking-form.php" class="btn btn-primary" style="padding: 15px 30px; font-size: 1.1rem;">
                    <i class="fas fa-calendar-check"></i> Book a Tour
                </a>
                
                <?php if ($isLoggedIn): ?>
                    <a href="my-bookings.php" class="btn" style="background: #28a745; color: white; padding: 15px 30px; font-size: 1.1rem;">
                        <i class="fas fa-suitcase-rolling"></i> View My Bookings
                    </a>
                <?php endif; ?>
                
                <a href="reviews-form.php" class="btn btn-primary" style="padding: 15px 30px; font-size: 1.1rem;">
                    <i class="fas fa-star"></i> Write a Review
                </a>
            </div>
        </div>
    </section>  
     
    <!-- Enhanced About Us Section with Images -->
    <section class="why-us" style="padding: 80px 0;">  
        <div class="container">
            <div class="section-header" style="text-align: center; margin-bottom: 60px;">
                <h2 id="ola" style="font-size: 2.5rem; margin-bottom: 1rem;">About us</h2>
                <p style="font-size: 1.2rem; color: #666;">We provide the best travel experience for our customers</p>
            </div>
            <div class="features-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));  style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 30px;">
                <div class="feature-card" style="background: white; padding: 40px 25px; border-radius: 15px; text-align: center; box-shadow: 0 10px 30px rgba(0,0,0,0.1); transition: transform 0.3s ease; position: relative; overflow: hidden;">
                    <div class="feature-image" style="width: 100px; height: 100px; margin: 0 auto 20px; border-radius: 50%; overflow: hidden; box-shadow: 0 8px 25px rgba(0, 102, 204, 0.2);">
                        <img src="https://images.unsplash.com/photo-1488646953014-85cb44e25828?ixlib=rb-4.0.3&auto=format&fit=crop&w=200&q=80" alt="Global Destinations" style="width: 100%; height: 100%; object-fit: cover;">
                    </div>
                    <div class="feature-icon" style="width: 80px; height: 80px; background: linear-gradient(135deg, var(--primary-blue), var(--primary-blue-dark)); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: -50px auto 20px; position: relative; z-index: 2;">
                        <i class="fas fa-globe" style="font-size: 2rem; color: white;"></i>
                    </div>
                    <h3 style="font-size: 1.3rem; margin-bottom: 15px;">Worldwide Destinations</h3>
                    <p style="color: #666;">We offer tours to over 100 countries across all continents.</p>
                </div>
                <div class="feature-card" style="background: white; padding: 40px 25px; border-radius: 15px; text-align: center; box-shadow: 0 10px 30px rgba(0,0,0,0.1); transition: transform 0.3s ease; position: relative; overflow: hidden;">
                    <div class="feature-image" style="width: 100px; height: 100px; margin: 0 auto 20px; border-radius: 50%; overflow: hidden; box-shadow: 0 8px 25px rgba(0, 102, 204, 0.2);">
                        <img src="https://images.unsplash.com/photo-1554224155-6726b3ff858f?ixlib=rb-4.0.3&auto=format&fit=crop&w=200&q=80" alt="Best Prices" style="width: 100%; height: 100%; object-fit: cover;">
                    </div>
                    <div class="feature-icon" style="width: 80px; height: 80px; background: linear-gradient(135deg, var(--primary-blue), var(--primary-blue-dark)); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: -50px auto 20px; position: relative; z-index: 2;">
                        <i class="fas fa-dollar-sign" style="font-size: 2rem; color: white;"></i>
                    </div>
                    <h3 style="font-size: 1.3rem; margin-bottom: 15px;">Best Price Guarantee</h3>
                    <p style="color: #666;">We promise to offer the best rates with no hidden charges.</p>
                </div>
                <div class="feature-card" style="background: white; padding: 40px 25px; border-radius: 15px; text-align: center; box-shadow: 0 10px 30px rgba(0,0,0,0.1); transition: transform 0.3s ease; position: relative; overflow: hidden;">
                    <div class="feature-image" style="width: 100px; height: 100px; margin: 0 auto 20px; border-radius: 50%; overflow: hidden; box-shadow: 0 8px 25px rgba(0, 102, 204, 0.2);">
                        <img src="https://images.unsplash.com/photo-1556742049-0cfed4f6a45d?ixlib=rb-4.0.3&auto=format&fit=crop&w=200&q=80" alt="Customer Support" style="width: 100%; height: 100%; object-fit: cover;">
                    </div>
                    <div class="feature-icon" style="width: 80px; height: 80px; background: linear-gradient(135deg, var(--primary-blue), var(--primary-blue-dark)); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: -50px auto 20px; position: relative; z-index: 2;">
                        <i class="fas fa-headset" style="font-size: 2rem; color: white;"></i>
                    </div>
                    <h3 style="font-size: 1.3rem; margin-bottom: 15px;">24/7 Customer Support</h3>
                    <p style="color: #666;">Our support team is available round the clock to assist you.</p>
                </div>
                <div class="feature-card" style="background: white; padding: 40px 25px; border-radius: 15px; text-align: center; box-shadow: 0 10px 30px rgba(0,0,0,0.1); transition: transform 0.3s ease; position: relative; overflow: hidden;">
                    <div class="feature-image" style="width: 100px; height: 100px; margin: 0 auto 20px; border-radius: 50%; overflow: hidden; box-shadow: 0 8px 25px rgba(0, 102, 204, 0.2);">
                        <img src="https://images.unsplash.com/photo-1563013544-824ae1b704d3?ixlib=rb-4.0.3&auto=format&fit=crop&w=200&q=80" alt="Secure Booking" style="width: 100%; height: 100%; object-fit: cover;">
                    </div>
                    <div class="feature-icon" style="width: 80px; height: 80px; background: linear-gradient(135deg, var(--primary-blue), var(--primary-blue-dark)); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: -50px auto 20px; position: relative; z-index: 2;">
                        <i class="fas fa-shield-alt" style="font-size: 2rem; color: white;"></i>
                    </div>
                    <h3 style="font-size: 1.3rem; margin-bottom: 15px;">Secure Booking</h3>
                    <p style="color: #666;">Your payments and personal information are always protected.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Awards Section -->
    <section class="awards" style="padding: 80px 0; background: #f8f9fa;">
        <div class="container">
            <div class="section-header" style="text-align: center; margin-bottom: 60px;">
                <h2 style="font-size: 2.5rem; margin-bottom: 1rem;">Our Awards & Recognition</h2>
                <p style="font-size: 1.2rem; color: #666;">Excellence recognized by industry leaders and customers alike</p>
            </div>
            <div class="awards-container" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 25px;">
                <div class="award-item" style="background: white; padding: 30px 20px; border-radius: 15px; text-align: center; box-shadow: 0 10px 30px rgba(0,0,0,0.1); transition: transform 0.3s ease;">
                    <div class="award-icon" style="width: 60px; height: 60px; background: linear-gradient(135deg, #FFD700, #FFA500); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                        <i class="fas fa-trophy" style="font-size: 1.5rem; color: white;"></i>
                    </div>
                    <div class="award-info">
                        <h3 style="font-size: 1rem; margin-bottom: 8px;">Best Tour Operator 2024</h3>
                        <p style="font-size: 0.85rem; color: #666; margin-bottom: 8px;">World Travel Awards</p>
                        <span class="award-year" style="background: var(--primary-blue); color: white; padding: 4px 12px; border-radius: 15px; font-size: 0.8rem;">2024</span>
                    </div>
                </div>
                <div class="award-item" style="background: white; padding: 30px 20px; border-radius: 15px; text-align: center; box-shadow: 0 10px 30px rgba(0,0,0,0.1); transition: transform 0.3s ease;">
                    <div class="award-icon" style="width: 60px; height: 60px; background: linear-gradient(135deg, #FFD700, #FFA500); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                        <i class="fas fa-medal" style="font-size: 1.5rem; color: white;"></i>
                    </div>
                    <div class="award-info">
                        <h3 style="font-size: 1rem; margin-bottom: 8px;">Excellence in Customer Service</h3>
                        <p style="font-size: 0.85rem; color: #666; margin-bottom: 8px;">International Tourism Association</p>
                        <span class="award-year" style="background: var(--primary-blue); color: white; padding: 4px 12px; border-radius: 15px; font-size: 0.8rem;">2023</span>
                    </div>
                </div>
                <div class="award-item" style="background: white; padding: 30px 20px; border-radius: 15px; text-align: center; box-shadow: 0 10px 30px rgba(0,0,0,0.1); transition: transform 0.3s ease;">
                    <div class="award-icon" style="width: 60px; height: 60px; background: linear-gradient(135deg, #FFD700, #FFA500); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                        <i class="fas fa-award" style="font-size: 1.5rem; color: white;"></i>
                    </div>
                    <div class="award-info">
                        <h3 style="font-size: 1rem; margin-bottom: 8px;">Sustainable Tourism Award</h3>
                        <p style="font-size: 0.85rem; color: #666; margin-bottom: 8px;">Global Sustainable Tourism Council</p>
                        <span class="award-year" style="background: var(--primary-blue); color: white; padding: 4px 12px; border-radius: 15px; font-size: 0.8rem;">2023</span>
                    </div>
                </div>
                <div class="award-item" style="background: white; padding: 30px 20px; border-radius: 15px; text-align: center; box-shadow: 0 10px 30px rgba(0,0,0,0.1); transition: transform 0.3s ease;">
                    <div class="award-icon" style="width: 60px; height: 60px; background: linear-gradient(135deg, #FFD700, #FFA500); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                        <i class="fas fa-star" style="font-size: 1.5rem; color: white;"></i>
                    </div>
                    <div class="award-info">
                        <h3 style="font-size: 1rem; margin-bottom: 8px;">Top Luxury Travel Provider</h3>
                        <p style="font-size: 0.85rem; color: #666; margin-bottom: 8px;">Luxury Travel Guide</p>
                        <span class="award-year" style="background: var(--primary-blue); color: white; padding: 4px 12px; border-radius: 15px; font-size: 0.8rem;">2022</span>
                    </div>
                </div>
                <div class="award-item" style="background: white; padding: 30px 20px; border-radius: 15px; text-align: center; box-shadow: 0 10px 30px rgba(0,0,0,0.1); transition: transform 0.3s ease;">
                    <div class="award-icon" style="width: 60px; height: 60px; background: linear-gradient(135deg, #FFD700, #FFA500); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px;">
                        <i class="fas fa-certificate" style="font-size: 1.5rem; color: white;"></i>
                    </div>
                    <div class="award-info">
                        <h3 style="font-size: 1rem; margin-bottom: 8px;">Innovation in Travel Technology</h3>
                        <p style="font-size: 0.85rem; color: #666; margin-bottom: 8px;">Travel Tech Awards</p>
                        <span class="award-year" style="background: var(--primary-blue); color: white; padding: 4px 12px; border-radius: 15px; font-size: 0.8rem;">2022</span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Testimonials -->
    <section class="testimonials" style="padding: 80px 0;">
        <div class="container">
            <div class="section-header" style="text-align: center; margin-bottom: 60px;">
                <h2 style="font-size: 2.5rem; margin-bottom: 1rem;">What Our Customers Say</h2>
                <p style="font-size: 1.2rem; color: #666;">Read testimonials from our satisfied travelers</p>
            </div>
            <div class="testimonial-slider" style="max-width: 800px; margin: 0 auto;">
                <?php if (empty($reviews)): ?>
                    <div class="testimonial-slide active">
                        <div class="testimonial-content" style="background: white; padding: 40px; border-radius: 15px; box-shadow: 0 10px 30px rgba(0,0,0,0.1); text-align: center;">
                            <div class="rating" style="margin-bottom: 20px;">
                                <i class="fas fa-star" style="color: #FFD700;"></i>
                                <i class="fas fa-star" style="color: #FFD700;"></i>
                                <i class="fas fa-star" style="color: #FFD700;"></i>
                                <i class="fas fa-star" style="color: #FFD700;"></i>
                                <i class="fas fa-star" style="color: #FFD700;"></i>
                            </div>
                            <h3 style="font-size: 1.3rem; margin-bottom: 15px;">Amazing European Adventure</h3>
                            <p style="font-style: italic; color: #666; margin-bottom: 25px; font-size: 1.1rem;">"The European Adventure tour was absolutely amazing! The guides were knowledgeable and the accommodations were excellent. Will definitely book with EXPLORE AND MORE again!"</p>
                            <div class="testimonial-author" style="display: flex; align-items: center; justify-content: center; gap: 15px;">
                                <img src="/placeholder.svg?height=60&width=60" alt="John Doe" style="width: 60px; height: 60px; border-radius: 50%; object-fit: cover;">
                                <div style="text-align: left;">
                                    <h4 style="font-size: 1.1rem; margin-bottom: 5px;">John Doe</h4>
                                    <span style="color: #666; font-size: 0.9rem;">Traveled to Europe</span>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($reviews as $index => $review): ?>
                        <div class="testimonial-slide <?php echo ($index === 0) ? 'active' : ''; ?>">
                            <div class="testimonial-content" style="background: white; padding: 40px; border-radius: 15px; box-shadow: 0 10px 30px rgba(0,0,0,0.1); text-align: center;">
                                <div class="rating" style="margin-bottom: 20px;">
                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                        <i class="fas fa-star" style="color: <?php echo ($i <= $review['overall_rating']) ? '#FFD700' : '#e0e0e0'; ?>;"></i>
                                    <?php endfor; ?>
                                </div>
                                <h3 style="font-size: 1.3rem; margin-bottom: 15px;"><?php echo htmlspecialchars($review['review_title']); ?></h3>
                                <p style="font-style: italic; color: #666; margin-bottom: 25px; font-size: 1.1rem;">"<?php echo htmlspecialchars(substr($review['review_text'], 0, 200)); ?><?php echo (strlen($review['review_text']) > 200) ? '...' : ''; ?>"</p>
                                <div class="testimonial-author" style="display: flex; align-items: center; justify-content: center; gap: 15px;">
                                    <img src="/placeholder.svg?height=60&width=60&text=<?php echo urlencode(substr($review['first_name'], 0, 1) . substr($review['last_name'], 0, 1)); ?>" alt="<?php echo htmlspecialchars($review['first_name'] . ' ' . $review['last_name']); ?>" style="width: 60px; height: 60px; border-radius: 50%; object-fit: cover;">
                                    <div style="text-align: left;">
                                        <h4 style="font-size: 1.1rem; margin-bottom: 5px;"><?php echo htmlspecialchars($review['first_name'] . ' ' . $review['last_name']); ?></h4>
                                        <span style="color: #666; font-size: 0.9rem; display: block;">Traveled to <?php echo htmlspecialchars($review['destination_name']); ?></span>
                                        <span style="color: #999; font-size: 0.8rem;">
                                            <?php echo date('F Y', strtotime($review['trip_date'])); ?> • 
                                            <?php echo ucfirst($review['trip_type']); ?> Trip
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <div class="testimonial-controls">
                <button class="prev-btn"><i class="fas fa-chevron-left"></i></button>
                <div class="testimonial-dots">
                    <?php if (empty($reviews)): ?>
                        <span class="dot active"></span>
                        <span class="dot"></span>
                        <span class="dot"></span>
                    <?php else: ?>
                        <?php foreach ($reviews as $index => $review): ?>
                            <span class="dot <?php echo ($index === 0) ? 'active' : ''; ?>"></span>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <button class="next-btn"><i class="fas fa-chevron-right"></i></button>
            </div>
            <div style="text-center; margin-top: 30px;">
                <a href="reviews.php" class="btn btn-outline" style="margin-right: 15px;">Read All Reviews</a>
                <a href="reviews-form.php" class="btn btn-primary">Write a Review</a>
            </div>
        </div>
    </section>

    <!-- Newsletter -->
    <section class="newsletter" style="padding: 80px 0; background: linear-gradient(135deg, var(--primary-blue), #764ba2);">
        <div class="container">
            <div class="newsletter-content" style="text-align: center; color: white;">
                <h2 style="font-size: 2.5rem; margin-bottom: 1rem;">Subscribe to Our Newsletter</h2>
                <p style="font-size: 1.2rem; margin-bottom: 2rem; opacity: 0.9;">Get the latest travel deals and updates delivered to your inbox</p>
                <form class="newsletter-form" action="subscribe.php" method="post" style="display: flex; max-width: 500px; margin: 0 auto; gap: 10px;">
                    <input type="email" name="email" placeholder="Enter your email address" required style="flex: 1; padding: 15px 20px; border: none; border-radius: 25px; font-size: 1rem;">
                    <button class="btn" style="background-color: white; color: var(--primary-blue); padding: 15px 30px; border: none; border-radius: 25px; font-weight: 600;" type="submit">Subscribe</button>
                </form>
            </div>
        </div>
    </section>

    <!-- Contact Section - Styled like register form -->
    <section id="contact" class="contact" style="padding: 80px 0; background: linear-gradient(135deg, var(--primary-blue-gradient-start), var(--primary-blue-gradient-end)); position: relative; overflow: hidden;">
        <!-- Parallax Background -->
        <div class="parallax-bg" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; background-image: url('https://images.unsplash.com/photo-1507525428034-b723cf961d3e?ixlib=rb-4.0.3&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D&auto=format&fit=crop&w=1920&q=80'); background-size: cover; background-position: center; background-attachment: fixed; opacity: 0.15; z-index: 0;"></div>

        <!-- Floating Elements -->
        <div class="floating-elements">
            <div class="floating-element" style="width: 80px; height: 80px; top: 15%; left: 10%;"></div>
            <div class="floating-element" style="width: 120px; height: 120px; top: 70%; left: 85%;"></div>
            <div class="floating-element" style="width: 60px; height: 60px; top: 25%; left: 80%;"></div>
            <div class="floating-element" style="width: 100px; height: 100px; top: 60%; left: 15%;"></div>
        </div>

        <div class="container" style="position: relative; z-index: 10;">
            <div class="section-header" style="text-align: center; margin-bottom: 60px;">
                <h2 style="color: white; font-size: 2.5rem; margin-bottom: 1rem;">Contact Us</h2>
                <p style="color: rgba(255,255,255,0.9); font-size: 1.2rem;">Have questions or need assistance? Reach out to our team</p>
            </div>
            <div class="contact-container" style="display: grid; lg:grid-template-columns: 1fr 1fr; gap: 60px; align-items: start; max-width: 1200px; margin: 0 auto;">
                <div class="contact-info" style="display: grid; gap: 25px;">
                    <div class="contact-card" style="background: rgba(255, 255, 255, 0.95); backdrop-filter: blur(20px); padding: 25px; border-radius: 15px; display: flex; align-items: center; gap: 20px; transition: all 0.3s ease;">
                        <div class="contact-icon" style="width: 60px; height: 60px; background: linear-gradient(135deg, var(--primary-blue), var(--primary-blue-dark)); border-radius: 50%; display: flex; align-items: center; justify-content: center;">
                            <i class="fas fa-map-marker-alt" style="color: white; font-size: 1.5rem;"></i>
                        </div>
                        <div class="contact-details">
                            <h3 style="font-size: 1.2rem; margin-bottom: 5px;">Our Location</h3>
                            <p style="color: #666;">123 Travel Street, City, Country</p>
                        </div>
                    </div>
                    <div class="contact-card" style="background: rgba(255, 255, 255, 0.95); backdrop-filter: blur(20px); padding: 25px; border-radius: 15px; display: flex; align-items: center; gap: 20px; transition: all 0.3s ease;">
                        <div class="contact-icon" style="width: 60px; height: 60px; background: linear-gradient(135deg, var(--primary-blue), var(--primary-blue-dark)); border-radius: 50%; display: flex; align-items: center; justify-content: center;">
                            <i class="fas fa-phone-alt" style="color: white; font-size: 1.5rem;"></i>
                        </div>
                        <div class="contact-details">
                            <h3 style="font-size: 1.2rem; margin-bottom: 5px;">Phone Number</h3>
                            <p style="color: #666;">+1 234 567 890</p>
                        </div>
                    </div>
                    <div class="contact-card" style="background: rgba(255, 255, 255, 0.95); backdrop-filter: blur(20px); padding: 25px; border-radius: 15px; display: flex; align-items: center; gap: 20px; transition: all 0.3s ease;">
                        <div class="contact-icon" style="width: 60px; height: 60px; background: linear-gradient(135deg, var(--primary-blue), var(--primary-blue-dark)); border-radius: 50%; display: flex; align-items: center; justify-content: center;">
                            <i class="fas fa-envelope" style="color: white; font-size: 1.5rem;"></i>
                        </div>
                        <div class="contact-details">
                            <h3 style="font-size: 1.2rem; margin-bottom: 5px;">Email Address</h3>
                            <p style="color: #666;">info@exploreandmore.com</p>
                        </div>
                    </div>
                    <div class="contact-card" style="background: rgba(255, 255, 255, 0.95); backdrop-filter: blur(20px); padding: 25px; border-radius: 15px; display: flex; align-items: center; gap: 20px; transition: all 0.3s ease;">
                        <div class="contact-icon" style="width: 60px; height: 60px; background: linear-gradient(135deg, var(--primary-blue), var(--primary-blue-dark)); border-radius: 50%; display: flex; align-items: center; justify-content: center;">
                            <i class="fas fa-clock" style="color: white; font-size: 1.5rem;"></i>
                        </div>
                        <div class="contact-details">
                            <h3 style="font-size: 1.2rem; margin-bottom: 5px;">Working Hours</h3>
                            <p style="color: #666;">Mon - Fri: 9:00 AM - 6:00 PM</p>
                        </div>
                    </div> 
                </div>
                <div class="contact-form-container">
                    <?php
                        if (isset($_SESSION['contact_success'])) {
                            echo '<div class="alert alert-success">' . htmlspecialchars($_SESSION['contact_success']) . '</div>';
                            unset($_SESSION['contact_success']);
                        }
                        if (isset($_SESSION['contact_error'])) {
                            echo '<div class="alert alert-error">' . htmlspecialchars($_SESSION['contact_error']) . '</div>';
                            unset($_SESSION['contact_error']);
                        }
                    ?>
                    <div class="contact-header">
                        <h2>Contact Form</h2>
                        <p>Send us a message and we'll get back to you</p>
                    </div>
                    
                    <form action="index.php#contact" id="contact-form" method="post">
                        <div class="form-group">
                            <label for="name">Name:</label>
                            <input type="text" id="name" name="name" required maxlength="100" 
                                   value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>" placeholder="Enter your full name">
                        </div>

                        <div class="form-group">
                            <label for="email">Email:</label>
                            <input type="email" id="email" name="email" required maxlength="100"
                                   value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>" placeholder="Enter your email address">
                        </div>

                        <div class="form-group">
                            <label for="subject">Subject:</label>
                            <input type="text" id="subject" name="subject" required maxlength="200"
                                   value="<?php echo isset($_POST['subject']) ? htmlspecialchars($_POST['subject']) : ''; ?>" placeholder="Enter message subject">
                        </div>

                        <div class="form-group">
                            <label for="message">Message:</label>
                            <textarea id="message" name="message" required maxlength="5000" rows="6" placeholder="Enter your message here..."><?php echo isset($_POST['message']) ? htmlspecialchars($_POST['message']) : ''; ?></textarea>
                            <div class="char-counter" id="char-counter">5000 characters remaining</div>
                        </div>

                        <button type="submit" class="btn-submit" id="submit-btn">
                            <span id="submit-text">Send Message</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer style="background: #1a1a1a; color: white; padding: 60px 0 20px;">
        <div class="container">
            <div class="footer-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 40px; margin-bottom: 40px;">
                <div class="footer-about">
                    <h3 style="font-size: 1.5rem; margin-bottom: 20px;">EXPLORE AND MORE</h3>
                    <p style="color: #ccc; margin-bottom: 25px; line-height: 1.6;">We are dedicated to providing exceptional travel experiences that create lasting memories for our customers.</p>
                    <div class="social-links" style="display: flex; gap: 15px;">
                        <a href="#" style="color: #ccc; font-size: 1.5rem; transition: color 0.3s ease;"><i class="fab fa-facebook-f"></i></a>
                        <a href="#" style="color: #ccc; font-size: 1.5rem; transition: color 0.3s ease;"><i class="fab fa-twitter"></i></a>
                        <a href="#" style="color: #ccc; font-size: 1.5rem; transition: color 0.3s ease;"><i class="fab fa-instagram"></i></a>
                        <a href="#" style="color: #ccc; font-size: 1.5rem; transition: color 0.3s ease;"><i class="fab fa-linkedin-in"></i></a>
                    </div>
                </div>
                <div class="footer-links">
                    <h3 style="font-size: 1.3rem; margin-bottom: 20px;">Quick Links</h3>
                    <ul style="list-style: none; padding: 0;">
                        <li style="margin-bottom: 10px;"><a href="#home" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">Home</a></li>
                        <li style="margin-bottom: 10px;"><a href="#destinations" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">Destinations</a></li>
                        <li style="margin-bottom: 10px;"><a href="#packages" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">Tour Packages</a></li>
                        <li style="margin-bottom: 10px;"><a href="#about" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">About Us</a></li>
                        <li style="margin-bottom: 10px;"><a href="#contact" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">Contact</a></li>
                        <?php if ($isLoggedIn): ?>
                            <li style="margin-bottom: 10px;"><a href="my-bookings.php" style="color: var(--primary-blue); font-weight: bold; text-decoration: none; transition: color 0.3s ease;">My Bookings</a></li>
                        <?php endif; ?>
                    </ul>
                </div>
                <div class="footer-links">
                    <h3 style="font-size: 1.3rem; margin-bottom: 20px;">Support</h3>
                    <ul style="list-style: none; padding: 0;">
                        <li style="margin-bottom: 10px;"><a href="#" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">FAQ</a></li>
                        <li style="margin-bottom: 10px;"><a href="#" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">Terms & Conditions</a></li>
                        <li style="margin-bottom: 10px;"><a href="#" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">Privacy Policy</a></li>
                        <li style="margin-bottom: 10px;"><a href="#" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">Booking Policy</a></li>
                        <li style="margin-bottom: 10px;"><a href="#" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">Help Center</a></li>
                        <?php if ($isLoggedIn): ?>
                            <li style="margin-bottom: 10px;"><a href="profile.php" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">My Profile</a></li>
                            <li style="margin-bottom: 10px;"><a href="booking-history.php" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">Booking History</a></li>
                        <?php endif; ?>
                    </ul>
                </div>
                <div class="footer-contact">
                    <h3 style="font-size: 1.3rem; margin-bottom: 20px;">Contact Us</h3>
                    <p style="color: #ccc; margin-bottom: 10px; display: flex; align-items: center; gap: 10px;"><i class="fas fa-map-marker-alt"></i> 123 Travel Street, City, Country</p>
                    <p style="color: #ccc; margin-bottom: 10px; display: flex; align-items: center; gap: 10px;"><i class="fas fa-phone-alt"></i> +1 234 567 890</p>
                    <p style="color: #ccc; margin-bottom: 10px; display: flex; align-items: center; gap: 10px;"><i class="fas fa-envelope"></i> info@exploreandmore.com</p>
                </div>
            </div>
            <div class="footer-bottom" style="border-top: 1px solid #333; padding-top: 20px; text-align: center;">
                <p style="color: #999;">&copy; <?php echo date('Y'); ?> EXPLORE AND MORE. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <script>
        // All JavaScript functionality integrated
        document.addEventListener("DOMContentLoaded", function() {
            // Animate floating elements
            const floatingElements = document.querySelectorAll('.floating-element');
            floatingElements.forEach((el, index) => {
                const duration = 15 + Math.random() * 10;
                const delay = Math.random() * 5;
                el.style.animation = `float ${duration}s infinite ease-in-out ${delay}s`;
            });

            // Form enhancement
            const inputs = document.querySelectorAll('input, textarea');
            inputs.forEach(input => {
                input.addEventListener('focus', function() {
                    this.parentElement.style.transform = 'translateY(-2px)';
                });
                
                input.addEventListener('blur', function() {
                    this.parentElement.style.transform = 'translateY(0)';
                });
            });

            // Dashboard Cards Hover Effects
            const dashboardCards = document.querySelectorAll(".dashboard-card");
            dashboardCards.forEach((card) => {
                card.addEventListener("mouseenter", function () {
                    this.style.transform = "translateY(-12px) scale(1.02)";
                    this.style.boxShadow = "0 30px 80px rgba(0, 0, 0, 0.2), 0 15px 50px rgba(0, 102, 204, 0.2)";
                });

                card.addEventListener("mouseleave", function () {
                    this.style.transform = "translateY(0) scale(1)";
                    this.style.boxShadow = "0 20px 60px rgba(0, 0, 0, 0.15), 0 8px 32px rgba(0, 102, 204, 0.1)";
                });
            });

            // Feature Cards Hover Effects
            const featureCards = document.querySelectorAll(".feature-card");
            featureCards.forEach((card) => {
                card.addEventListener("mouseenter", function () {
                    this.style.transform = "translateY(-5px)";
                    this.style.boxShadow = "0 15px 35px rgba(0,0,0,0.15)";
                });

                card.addEventListener("mouseleave", function () {
                    this.style.transform = "translateY(0)";
                    this.style.boxShadow = "0 10px 30px rgba(0,0,0,0.1)";
                });
            });

            // Award Items Hover Effects
            const awardItems = document.querySelectorAll(".award-item");
            awardItems.forEach((item) => {
                item.addEventListener("mouseenter", function () {
                    this.style.transform = "translateY(-5px)";
                    this.style.boxShadow = "0 15px 35px rgba(0,0,0,0.15)";
                });

                item.addEventListener("mouseleave", function () {
                    this.style.transform = "translateY(0)";
                    this.style.boxShadow = "0 10px 30px rgba(0,0,0,0.1)";
                });
            });

            // Destination and Package Cards Hover Effects
            const destinationCards = document.querySelectorAll(".destination-card");
            destinationCards.forEach((card) => {
                card.addEventListener("mouseenter", function () {
                    this.style.transform = "translateY(-5px)";
                    this.style.boxShadow = "0 15px 35px rgba(0,0,0,0.15)";
                });

                card.addEventListener("mouseleave", function () {
                    this.style.transform = "translateY(0)";
                    this.style.boxShadow = "0 10px 30px rgba(0,0,0,0.1)";
                });
            });

            const packageCards = document.querySelectorAll(".package-card");
            packageCards.forEach((card) => {
                card.addEventListener("mouseenter", function () {
                    this.style.transform = "translateY(-5px)";
                    this.style.boxShadow = "0 15px 35px rgba(0,0,0,0.15)";
                });

                card.addEventListener("mouseleave", function () {
                    this.style.transform = "translateY(0)";
                    this.style.boxShadow = "0 10px 30px rgba(0,0,0,0.1)";
                });
            });

            // Contact Cards Hover Effects
            const contactCards = document.querySelectorAll(".contact-card");
            contactCards.forEach((card) => {
                card.addEventListener("mouseenter", function () {
                    this.style.background = "white";
                    this.style.transform = "translateY(-3px)";
                    this.style.boxShadow = "0 15px 35px rgba(0,0,0,0.15)";
                });

                card.addEventListener("mouseleave", function () {
                    this.style.background = "rgba(255, 255, 255, 0.95)";
                    this.style.transform = "translateY(0)";
                    this.style.boxShadow = "0 10px 30px rgba(0,0,0,0.1)";
                });
            });

            // Testimonial Slider Functionality
            const testimonialSlides = document.querySelectorAll('.testimonial-slide');
            const testimonialDots = document.querySelectorAll('.dot');
            const prevBtn = document.querySelector('.prev-btn');
            const nextBtn = document.querySelector('.next-btn');
            let currentSlide = 0;
            const totalSlides = testimonialSlides.length;

            // Function to show the current slide
            function showSlide() {
                testimonialSlides.forEach((slide, index) => {
                    slide.classList.remove('active');
                    if (testimonialDots[index]) {
                        testimonialDots[index].classList.remove('active');
                    }
                });
                if (testimonialSlides[currentSlide]) {
                    testimonialSlides[currentSlide].classList.add('active');
                }
                if (testimonialDots[currentSlide]) {
                    testimonialDots[currentSlide].classList.add('active');
                }
            }

            // Function to handle next button click
            function nextSlide() {
                if (totalSlides > 1) {
                    currentSlide = (currentSlide + 1) % totalSlides;
                    showSlide();
                }
            }

            // Function to handle previous button click
            function prevSlide() {
                if (totalSlides > 1) {
                    currentSlide = (currentSlide - 1 + totalSlides) % totalSlides;
                    showSlide();
                }
            }
            
            // Event listeners for buttons
            if (prevBtn && nextBtn) {
                prevBtn.addEventListener('click', prevSlide);
                nextBtn.addEventListener('click', nextSlide);
            }

            // Event listeners for dots
            testimonialDots.forEach((dot, index) => {
                dot.addEventListener('click', () => {
                    currentSlide = index;
                    showSlide();
                });
            });

            // Initialize the first slide
            showSlide();
            
            // Auto-rotate slides every 5 seconds
            if (totalSlides > 1) {
                setInterval(nextSlide, 5000);
            }

            // Smooth scrolling for navigation links
            document.querySelectorAll('a[href^="#"]').forEach(anchor => {
                anchor.addEventListener('click', function (e) {
                    e.preventDefault();
                    const target = document.querySelector(this.getAttribute('href'));
                    if (target) {
                        target.scrollIntoView({
                            behavior: 'smooth',
                            block: 'start'
                        });
                    }
                });
            });

            // Enhanced form validation and character counter
            const contactForm = document.getElementById('contact-form');
            const messageTextarea = document.getElementById('message');
            const charCounter = document.getElementById('char-counter');
            const submitBtn = document.getElementById('submit-btn');
            const submitText = document.getElementById('submit-text');

            // Character counter for textarea
            if (messageTextarea && charCounter) {
                function updateCharCount() {
                    const remaining = 5000 - messageTextarea.value.length;
                    charCounter.textContent = `${remaining} characters remaining`;
                    charCounter.classList.toggle('warning', remaining < 100);
                }
                
                messageTextarea.addEventListener('input', updateCharCount);
                updateCharCount();
            }

            // Form submission with enhanced validation
            if (contactForm) {
                contactForm.addEventListener('submit', function(e) {
                    const name = document.getElementById('name').value.trim();
                    const email = document.getElementById('email').value.trim();
                    const subject = document.getElementById('subject').value.trim();
                    const message = document.getElementById('message').value.trim();
                    
                    // Client-side validation
                    if (!name || !email || !subject || !message) {
                        e.preventDefault();
                        alert('Please fill in all required fields.');
                        return false;
                    }
                    
                    if (name.length > 100) {
                        e.preventDefault();
                        alert('Name must be less than 100 characters.');
                        return false;
                    }
                    
                    if (email.length > 100) {
                        e.preventDefault();
                        alert('Email must be less than 100 characters.');
                        return false;
                    }
                    
                    if (subject.length > 200) {
                        e.preventDefault();
                        alert('Subject must be less than 200 characters.');
                        return false;
                    }
                    
                    if (message.length > 5000) {
                        e.preventDefault();
                        alert('Message must be less than 5000 characters.');
                        return false;
                    }

                    // Email validation
                    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                    if (!emailRegex.test(email)) {
                        e.preventDefault();
                        alert('Please enter a valid email address.');
                        return false;
                    }
                    
                    // Show loading state
                    if (submitBtn && submitText) {
                        submitText.innerHTML = '<span class="loading"></span> Sending...';
                        submitBtn.disabled = true;
                    }
                });
            }

            // Add loading animation for buttons
            document.querySelectorAll('.btn').forEach(button => {
                button.addEventListener('click', function(e) {
                    // Don't add loading for form submit buttons or navigation links
                    if (this.type === 'submit' || this.getAttribute('href')?.startsWith('#')) {
                        return;
                    }
                    
                    // Add loading state for other buttons
                    const originalText = this.innerHTML;
                    this.innerHTML = '<span class="loading"></span> Loading...';
                    this.disabled = true;
                    
                    // Reset after 2 seconds (adjust as needed)
                    setTimeout(() => {
                        this.innerHTML = originalText;
                        this.disabled = false;
                    }, 2000);
                });
            });

            // Welcome message for logged-in users
            <?php if ($isLoggedIn): ?>
            // Show a subtle welcome notification
            const welcomeNotification = document.createElement('div');
            welcomeNotification.className = 'welcome-notification';
            welcomeNotification.innerHTML = `
                <div style="display: flex; align-items: center; gap: 10px;">
                    <i class="fas fa-user-check" style="font-size: 1.2rem;"></i>
                    <div>
                        <div style="font-weight: bold; margin-bottom: 5px;">Welcome back!</div>
                        <div style="font-size: 0.9rem; opacity: 0.9;">Ready for your next adventure?</div>
                    </div>
                    <button class="close-btn">×</button>
                </div>
            `;
            
            document.body.appendChild(welcomeNotification);
            
            // Animate in
            setTimeout(() => {
                welcomeNotification.classList.add('show');
            }, 100);
            
            // Close button functionality
            welcomeNotification.querySelector('.close-btn').addEventListener('click', function() {
                welcomeNotification.classList.remove('show');
                setTimeout(() => {
                    if (welcomeNotification.parentElement) {
                        welcomeNotification.remove();
                    }
                }, 500);
            });
            
            // Auto-hide after 5 seconds
            setTimeout(() => {
                welcomeNotification.classList.remove('show');
                setTimeout(() => {
                    if (welcomeNotification.parentElement) {
                        welcomeNotification.remove();
                    }
                }, 500);
            }, 5000);
            <?php endif; ?>

            // Search functionality enhancement
            const searchInput = document.querySelector('.search-box input');
            const searchButton = document.querySelector('.search-box button');
            
            if (searchInput && searchButton) {
                searchInput.addEventListener('keypress', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        performSearch();
                    }
                });

                searchButton.addEventListener('click', function(e) {
                    e.preventDefault();
                    performSearch();
                });

                function performSearch() {
                    const searchTerm = searchInput.value.trim();
                    if (searchTerm) {
                        // Redirect to search results page or filter destinations
                        window.location.href = `search.php?q=${encodeURIComponent(searchTerm)}`;
                    }
                }
            }

            // Package card click tracking
            document.querySelectorAll('.package-card').forEach(card => {
                card.addEventListener('click', function(e) {
                    // Don't trigger if clicking on the book now button
                    if (e.target.classList.contains('btn') || e.target.closest('.btn')) {
                        return;
                    }
                    
                    const packageId = this.dataset.packageId;
                    if (packageId) {
                        // Track package view
                        console.log('Package viewed:', packageId);
                        // You can add analytics tracking here
                    }
                });
            });

            // Newsletter form enhancement
            const newsletterForm = document.querySelector('.newsletter-form');
            if (newsletterForm) {
                newsletterForm.addEventListener('submit', function(e) {
                    const emailInput = this.querySelector('input[type="email"]');
                    const submitBtn = this.querySelector('button');
                    
                    if (emailInput.value.trim()) {
                        submitBtn.innerHTML = '<span class="loading"></span> Subscribing...';
                        submitBtn.disabled = true;
                    }
                });
            }

            // Add ripple effect to buttons
            document.querySelectorAll('.btn, .btn-primary, .btn-outline, .btn-submit').forEach(button => {
                button.addEventListener('click', function(e) {
                    const ripple = document.createElement('span');
                    const rect = this.getBoundingClientRect();
                    const size = Math.max(rect.width, rect.height);
                    const x = e.clientX - rect.left - size / 2;
                    const y = e.clientY - rect.top - size / 2;
                    
                    ripple.className = 'ripple';
                    ripple.style.width = ripple.style.height = size + 'px';
                    ripple.style.left = x + 'px';
                    ripple.style.top = y + 'px';
                    
                    this.style.position = 'relative';
                    this.style.overflow = 'hidden';
                    this.appendChild(ripple);
                    
                    setTimeout(() => {
                        ripple.remove();
                    }, 600);
                });
            });

            // Social links hover effects
            document.querySelectorAll('.social-links a').forEach(link => {
                link.addEventListener('mouseenter', function() {
                    this.style.color = 'var(--primary-blue)';
                    this.style.transform = 'translateY(-3px)';
                });
                
                link.addEventListener('mouseleave', function() {
                    this.style.color = '#ccc';
                    this.style.transform = 'translateY(0)';
                });
            });

            // Footer links hover effects
            document.querySelectorAll('.footer-links a').forEach(link => {
                link.addEventListener('mouseenter', function() {
                    this.style.color = 'white';
                    this.style.paddingLeft = '5px';
                });
                
                link.addEventListener('mouseleave', function() {
                    this.style.color = '#ccc';
                    this.style.paddingLeft = '0';
                });
            });

            // Intersection Observer for scroll animations
            const observerOptions = {
                threshold: 0.1,
                rootMargin: '0px 0px -50px 0px'
            };

            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.style.opacity = '1';
                        entry.target.style.transform = 'translateY(0)';
                    }
                });
            }, observerOptions);

            // Observe elements for scroll animations
            document.querySelectorAll('.destination-card, .package-card, .feature-card, .award-item, .testimonial-slide').forEach(el => {
                el.style.opacity = '0';
                el.style.transform = 'translateY(30px)';
                el.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
                observer.observe(el);
            });

            // Navbar scroll effect
            let lastScrollTop = 0;
            const navbar = document.querySelector('nav');
            
            window.addEventListener('scroll', function() {
                let scrollTop = window.pageYOffset || document.documentElement.scrollTop;
                
                if (scrollTop > lastScrollTop && scrollTop > 100) {
                    // Scrolling down
                    navbar.style.transform = 'translateY(-100%)';
                } else {
                    // Scrolling up
                    navbar.style.transform = 'translateY(0)';
                }
                
                lastScrollTop = scrollTop;
            });

            // Add scroll-to-top functionality
            const scrollToTopBtn = document.createElement('button');
            scrollToTopBtn.innerHTML = '<i class="fas fa-chevron-up"></i>';
            scrollToTopBtn.style.cssText = `
                position: fixed;
                bottom: 30px;
                right: 30px;
                width: 50px;
                height: 50px;
                background: var(--primary-blue);
                color: white;
                border: none;
                border-radius: 50%;
                cursor: pointer;
                opacity: 0;
                visibility: hidden;
                transition: all 0.3s ease;
                z-index: 1000;
                box-shadow: 0 4px 15px rgba(0, 102, 204, 0.3);
            `;
            
            document.body.appendChild(scrollToTopBtn);
            
            window.addEventListener('scroll', function() {
                if (window.pageYOffset > 300) {
                    scrollToTopBtn.style.opacity = '1';
                    scrollToTopBtn.style.visibility = 'visible';
                } else {
                    scrollToTopBtn.style.opacity = '0';
                    scrollToTopBtn.style.visibility = 'hidden';
                }
            });
            
            scrollToTopBtn.addEventListener('click', function() {
                window.scrollTo({
                    top: 0,
                    behavior: 'smooth'
                });
            });

            // Add hover effect to scroll-to-top button
            scrollToTopBtn.addEventListener('mouseenter', function() {
                this.style.transform = 'translateY(-3px)';
                this.style.boxShadow = '0 8px 25px rgba(0, 102, 204, 0.4)';
            });
            
            scrollToTopBtn.addEventListener('mouseleave', function() {
                this.style.transform = 'translateY(0)';
                this.style.boxShadow = '0 4px 15px rgba(0, 102, 204, 0.3)';
            });

            console.log('All JavaScript functionality loaded successfully!');
        });
    </script>
</body>
</html>
