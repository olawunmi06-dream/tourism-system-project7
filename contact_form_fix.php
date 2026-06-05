<?php
// This is a fix for the contact form processing section in index.php

// Contact form processing - DUAL STORAGE: DATABASE + FILE BACKUP
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['name'], $_POST['email'], $_POST['subject'], $_POST['message'])) {
    // Sanitize and validate input
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $subject = trim($_POST['subject']);
    $message = trim($_POST['message']);
    
    // Debug - Log the form data
    error_log("Contact form submitted - Name: $name, Email: $email, Subject: $subject");
    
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
            } else {
                // Check if storage_method column exists
                $result = $conn->query("DESCRIBE contact_messages");
                $columns = [];
                while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
                    $columns[] = $row['Field'];
                }
                
                if (!in_array('storage_method', $columns)) {
                    $conn->exec("ALTER TABLE contact_messages ADD COLUMN storage_method VARCHAR(50) DEFAULT 'database'");
                }
            }
            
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
            
            // Debug - Log the values being bound
            error_log("Binding values - Message ID: $messageId, Name: $name, Email: $email, Subject: $subject");
            
            // Bind parameters directly with values, not variables
            $stmt->bindValue(':message_id', $messageId);
            $stmt->bindValue(':name', $name);
            $stmt->bindValue(':email', $email);
            $stmt->bindValue(':subject', $subject);
            $stmt->bindValue(':message', $message);
            $stmt->bindValue(':submission_date', $submissionDate);
            
            if ($stmt->execute()) {
                $databaseSaved = true;
                error_log("Contact form saved to database successfully - Message ID: $messageId");
            } else {
                $errorInfo = $stmt->errorInfo();
                $storageErrors[] = "Database insert failed: " . $errorInfo[2];
                error_log("Contact form database error: " . $errorInfo[2]);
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
                error_log("Contact form saved to file successfully - File: $logFile");
                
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
                error_log("Contact form file save failed");
            }
        } catch (Exception $e) {
            $storageErrors[] = "File error: " . $e->getMessage();
            error_log("Contact form file error: " . $e->getMessage(), 0);
        }
        
        // METHOD 3: Try to send email notification
        try {
            $to = "olawunmijamal2020@gmail.com"; // Your email address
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
                error_log("Contact form email sent successfully");
            } else {
                error_log("Contact form email failed to send");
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
?>