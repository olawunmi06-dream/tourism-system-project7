<?php
// Start session
session_start();

// Include database connection
require_once 'connect.php';

// Initialize variables
$errors = [];
$success = false;
$reviewTitle = $reviewText = $tripDate = '';
$tourPackageId = $overallRating = $accommodationRating = $transportationRating = $valueRating = $guideRating = 0;
$tripType = '';
$recommend = '';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    // Redirect to login page
    header("Location: login.php");
    exit();
}

// Get tour packages for dropdown
$tourPackages = [];
try {
    $stmt = $conn->query("SELECT tour_package_id, tour_package_name FROM tour_packages ORDER BY tour_package_name");
    $tourPackages = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching tour packages: " . $e->getMessage());
}

// Process form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Get user ID from session
    $userId = $_SESSION['user_id'];
    
    // Validate tour package
    if (empty($_POST['tour_package'])) {
        $errors['tour_package'] = "Please select a tour package";
    } else {
        $tourPackageId = sanitizeInput($_POST['tour_package']);
    }
    
    // Validate review title
    if (empty($_POST['review_title'])) {
        $errors['review_title'] = "Review title is required";
    } else {
        $reviewTitle = sanitizeInput($_POST['review_title']);
    }
    
    // Validate overall rating
    if (empty($_POST['overall_rating'])) {
        $errors['overall_rating'] = "Overall rating is required";
    } else {
        $overallRating = (int)$_POST['overall_rating'];
    }
    
    // Get other ratings (optional)
    $accommodationRating = !empty($_POST['accommodation_rating']) ? (int)$_POST['accommodation_rating'] : null;
    $transportationRating = !empty($_POST['transportation_rating']) ? (int)$_POST['transportation_rating'] : null;
    $valueRating = !empty($_POST['value_rating']) ? (int)$_POST['value_rating'] : null;
    $guideRating = !empty($_POST['guide_rating']) ? (int)$_POST['guide_rating'] : null;
    
    // Validate review text
    if (empty($_POST['review_text'])) {
        $errors['review_text'] = "Review text is required";
    } else {
        $reviewText = sanitizeInput($_POST['review_text']);
    }
    
    // Validate trip date
    if (empty($_POST['trip_date'])) {
        $errors['trip_date'] = "Trip date is required";
    } else {
        $tripDate = sanitizeInput($_POST['trip_date']);
        // Convert YYYY-MM format to YYYY-MM-01 for database
        $tripDate = $tripDate . "-01";
    }
    
    // Get trip type (optional)
    $tripType = !empty($_POST['trip_type']) ? sanitizeInput($_POST['trip_type']) : null;
    
    // Validate recommendation
    if (empty($_POST['recommend'])) {
        $errors['recommend'] = "Please indicate if you would recommend this tour";
    } else {
        $recommend = ($_POST['recommend'] === 'yes') ? 1 : 0;
    }
    
    // If no errors, save the review
    if (empty($errors)) {
        try {
            // Begin transaction
            $conn->beginTransaction();
            
            // Insert review
            $stmt = $conn->prepare("
                INSERT INTO reviews (
                    user_id, tour_package_id, review_title, review_text, 
                    overall_rating, accommodation_rating, transportation_rating, 
                    value_rating, guide_rating, trip_date, trip_type, recommend
                ) VALUES (
                    :user_id, :tour_package_id, :review_title, :review_text,
                    :overall_rating, :accommodation_rating, :transportation_rating,
                    :value_rating, :guide_rating, :trip_date, :trip_type, :recommend
                )
            ");
            
            // Bind parameters
            $stmt->bindParam(':user_id', $userId);
            $stmt->bindParam(':tour_package_id', $tourPackageId);
            $stmt->bindParam(':review_title', $reviewTitle);
            $stmt->bindParam(':review_text', $reviewText);
            $stmt->bindParam(':overall_rating', $overallRating);
            $stmt->bindParam(':accommodation_rating', $accommodationRating);
            $stmt->bindParam(':transportation_rating', $transportationRating);
            $stmt->bindParam(':value_rating', $valueRating);
            $stmt->bindParam(':guide_rating', $guideRating);
            $stmt->bindParam(':trip_date', $tripDate);
            $stmt->bindParam(':trip_type', $tripType);
            $stmt->bindParam(':recommend', $recommend);
            
            // Execute statement
            $stmt->execute();
            
            // Get the review ID
            $reviewId = $conn->lastInsertId();
            
            // Handle image uploads if any
            if (!empty($_FILES['photos']['name'][0])) {
                $uploadDir = 'uploads/reviews/';
                
                // Create directory if it doesn't exist
                if (!file_exists($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                
                // Process each file
                $fileCount = count($_FILES['photos']['name']);
                $maxFiles = 5; // Limit to 5 files
                
                if ($fileCount > $maxFiles) {
                    $fileCount = $maxFiles;
                }
                
                for ($i = 0; $i < $fileCount; $i++) {
                    // Skip empty entries
                    if (empty($_FILES['photos']['name'][$i])) continue;
                    
                    $fileName = $_FILES['photos']['name'][$i];
                    $fileType = $_FILES['photos']['type'][$i];
                    $fileSize = $_FILES['photos']['size'][$i];
                    $fileTmpName = $_FILES['photos']['tmp_name'][$i];
                    $fileError = $_FILES['photos']['error'][$i];
                    
                    // Validate file
                    if ($fileError !== UPLOAD_ERR_OK) {
                        continue;
                    }
                    
                    if ($fileSize > 5 * 1024 * 1024) { // 5MB limit
                        continue;
                    }
                    
                    if (!in_array($fileType, ['image/jpeg', 'image/png', 'image/jpg'])) {
                        continue;
                    }
                    
                    // Generate unique filename
                    $fileExtension = pathinfo($fileName, PATHINFO_EXTENSION);
                    $newFileName = 'review_' . $reviewId . '_' . uniqid() . '.' . $fileExtension;
                    $targetFilePath = $uploadDir . $newFileName;
                    
                    // Move file to target directory
                    if (move_uploaded_file($fileTmpName, $targetFilePath)) {
                        // Save image path to database
                        $imgStmt = $conn->prepare("INSERT INTO review_images (review_id, image_url) VALUES (:review_id, :image_url)");
                        $imgStmt->bindParam(':review_id', $reviewId);
                        $imgStmt->bindParam(':image_url', $targetFilePath);
                        $imgStmt->execute();
                    }
                }
            }
            
            // Commit transaction
            $conn->commit();
            
            // Set success flag
            $success = true;
            
            // Store review info in session for success page
            $_SESSION['review_success'] = true;
            $_SESSION['review_id'] = $reviewId;
            $_SESSION['review_title'] = $reviewTitle;
            $_SESSION['tour_package_id'] = $tourPackageId;
            
            // Get tour package name
            $packageStmt = $conn->prepare("SELECT tour_package_name FROM tour_packages WHERE tour_package_id = :id");
            $packageStmt->bindParam(':id', $tourPackageId);
            $packageStmt->execute();
            $packageName = $packageStmt->fetchColumn();
            $_SESSION['tour_package_name'] = $packageName;
            
            // Redirect to success page
            header("Location: review_success.php");
            exit();
            
        } catch (PDOException $e) {
            // Rollback transaction on error
            $conn->rollBack();
            error_log("Review submission error: " . $e->getMessage());
            $errors['db'] = "An error occurred while saving your review. Please try again later.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Share Your Experience - EXPLORE AND MORE</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        :root {
            --primary-color: #0066cc;
            --primary-dark: #0052a3;
            --primary-light: #e6f0ff;
            --accent-color: #ffcc00;
            --text-dark: #333;
            --text-light: #666;
            --border-color: #ddd;
            --error-color: #dc3545;
            --success-color: #28a745;
            --white: #fff;
            --shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            --transition: all 0.3s ease;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 0;
            background-color: #f8f9fa;
            color: var(--text-dark);
        }

        /* Header Styling - Bold Blue Header with Gradient */
        header {
            background: linear-gradient(135deg, #0066cc, #0052a3);
            padding: 0;
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }

        header .container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 20px;
            max-width: 1400px;
            margin: 0 auto;
        }

        header .logo h1 {
            margin: 0;
            font-size: 28px;
            font-weight: 700;
            color: white !important;
            font-style: normal !important;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
            position: relative;
            display: flex;
            align-items: center;
        }

        header .logo h1:before {
            content: '\f5eb';
            font-family: 'Font Awesome 5 Free';
            font-weight: 900;
            margin-right: 10px;
            font-size: 24px;
            color: var(--accent-color);
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); }
        }

        header nav ul {
            display: flex;
            list-style: none;
            margin: 0;
            padding: 0;
        }

        header nav ul li {
            margin: 0 15px;
        }

        header nav ul li a {
            color: white;
            text-decoration: none;
            font-weight: 500;
            font-size: 16px;
            position: relative;
            padding: 5px 0;
            transition: var(--transition);
        }

        header nav ul li a:after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 0;
            height: 2px;
            background-color: var(--accent-color);
            transition: var(--transition);
        }

        header nav ul li a:hover:after {
            width: 100%;
        }

        header .auth-buttons {
            display: flex;
            gap: 10px;
        }

        header .auth-buttons .btn {
            background-color: rgba(255, 255, 255, 0.15);
            border: 1px solid rgba(255, 255, 255, 0.3);
            color: white;
            padding: 8px 15px;
            border-radius: 4px;
            text-decoration: none;
            font-weight: 500;
            transition: var(--transition);
        }

        header .auth-buttons .btn:hover {
            background-color: rgba(255, 255, 255, 0.25);
            transform: translateY(-2px);
        }

        header .hamburger {
            display: none;
            flex-direction: column;
            cursor: pointer;
        }

        header .hamburger span {
            width: 25px;
            height: 3px;
            background-color: white;
            margin: 2px 0;
            border-radius: 3px;
            transition: var(--transition);
        }

        /* Main Content - Split Screen Layout */
        .main-container {
            display: flex;
            min-height: calc(100vh - 70px);
            background-color: #f8f9fa;
        }

        .left-panel {
            flex: 1;
            background: linear-gradient(rgba(0, 0, 0, 0.5), rgba(0, 0, 0, 0.7)), url('/placeholder.svg?height=800&width=600');
            background-size: cover;
            background-position: center;
            position: relative;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            color: white;
            padding: 40px;
            text-align: center;
            overflow: hidden;
        }

        .left-panel::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(135deg, rgba(0, 102, 204, 0.8), rgba(0, 82, 163, 0.8));
            z-index: 1;
        }

        .left-content {
            position: relative;
            z-index: 2;
            max-width: 500px;
        }

        .left-panel h2 {
            font-size: 36px;
            margin-bottom: 20px;
            font-weight: 700;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
        }

        .left-panel p {
            font-size: 18px;
            margin-bottom: 30px;
            line-height: 1.6;
        }

        .testimonial {
            background-color: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(10px);
            padding: 20px;
            border-radius: 10px;
            margin-top: 30px;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .testimonial p {
            font-style: italic;
            font-size: 16px;
            margin-bottom: 10px;
        }

        .testimonial-author {
            font-weight: 600;
            font-size: 14px;
        }

        .floating-icons {
            position: absolute;
            width: 100%;
            height: 100%;
            top: 0;
            left: 0;
            z-index: 1;
            overflow: hidden;
        }

        .floating-icon {
            position: absolute;
            color: rgba(255, 255, 255, 0.3);
            animation: float 15s infinite linear;
        }

        @keyframes float {
            0% { transform: translateY(0) rotate(0deg); opacity: 0; }
            10% { opacity: 1; }
            90% { opacity: 1; }
            100% { transform: translateY(-100vh) rotate(360deg); opacity: 0; }
        }

        .right-panel {
            flex: 1.5;
            padding: 40px;
            display: flex;
            flex-direction: column;
            overflow-y: auto;
        }

        /* Review Form Styling */
        .review-container {
            max-width: 900px;
            margin: 0 auto;
            background-color: var(--white);
            border-radius: 15px;
            box-shadow: var(--shadow);
            overflow: hidden;
            position: relative;
        }

        .review-header {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: white;
            padding: 30px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .review-header::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(90deg, var(--accent-color), var(--primary-light), var(--accent-color));
            animation: shimmer 2s infinite linear;
        }

        @keyframes shimmer {
            0% { background-position: -100% 0; }
            100% { background-position: 100% 0; }
        }

        .review-header h1 {
            font-size: 32px;
            margin-bottom: 10px;
            font-weight: 700;
            color: white;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
        }

        .review-header p {
            color: rgba(255, 255, 255, 0.9);
            font-size: 18px;
            max-width: 600px;
            margin: 0 auto;
        }

        .review-form-container {
            padding: 30px;
        }

        .review-form {
            display: grid;
            grid-template-columns: 1fr;
            gap: 25px;
        }

        .form-group {
            margin-bottom: 0;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--text-dark);
            font-size: 16px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 14px 16px;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            font-size: 16px;
            transition: var(--transition);
            background-color: #f9f9f9;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            border-color: var(--primary-color);
            outline: none;
            box-shadow: 0 0 0 3px rgba(0, 102, 204, 0.1);
            background-color: white;
        }

        .error-message {
            color: var(--error-color);
            font-size: 14px;
            margin-top: 5px;
            display: flex;
            align-items: center;
        }

        .error-message::before {
            content: '\f071';
            font-family: 'Font Awesome 5 Free';
            font-weight: 900;
            margin-right: 5px;
            font-size: 12px;
        }

        /* Enhanced Star Rating */
        .star-rating-container {
            background-color: #f9f9f9;
            padding: 15px;
            border-radius: 8px;
            border: 1px solid var(--border-color);
        }

        .star-rating {
            display: flex;
            flex-direction: row-reverse;
            justify-content: flex-end;
        }

        .star-rating input {
            display: none;
        }

        .star-rating label {
            cursor: pointer;
            width: auto;
            color: #ddd;
            font-size: 36px;
            padding: 5px;
            transition: all 0.2s;
        }

        .star-rating label:before {
            content: '\f005';
            font-family: 'Font Awesome 5 Free';
            font-weight: 900;
        }

        .star-rating input:checked ~ label {
            color: var(--accent-color);
            transform: scale(1.1);
        }

        .star-rating label:hover,
        .star-rating label:hover ~ label {
            color: var(--accent-color);
            transform: scale(1.1);
        }

        .rating-categories {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            margin-top: 15px;
        }

        .rating-category {
            background-color: white;
            padding: 15px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
        }

        .rating-category h4 {
            margin-top: 0;
            margin-bottom: 10px;
            color: var(--text-dark);
            font-size: 16px;
            display: flex;
            align-items: center;
        }

        .rating-category h4::before {
            margin-right: 8px;
            font-family: 'Font Awesome 5 Free';
            font-weight: 900;
            color: var(--primary-color);
        }

        .rating-category:nth-child(1) h4::before {
            content: '\f1ad'; /* Building */
        }

        .rating-category:nth-child(2) h4::before {
            content: '\f1b9'; /* Car */
        }

        .rating-category:nth-child(3) h4::before {
            content: '\f155'; /* Dollar */
        }

        .rating-category:nth-child(4) h4::before {
            content: '\f2bd'; /* User */
        }

        .rating-category .star-rating label {
            font-size: 24px;
        }

        /* Enhanced Upload Area */
        .upload-area {
            border: 2px dashed var(--primary-color);
            border-radius: 12px;
            padding: 30px;
            text-align: center;
            cursor: pointer;
            transition: var(--transition);
            background-color: rgba(0, 102, 204, 0.05);
            position: relative;
        }

        .upload-area:hover {
            border-color: var(--primary-dark);
            background-color: rgba(0, 102, 204, 0.1);
        }

        .upload-area i {
            font-size: 48px;
            color: var(--primary-color);
            margin-bottom: 15px;
        }

        .upload-area p {
            color: var(--text-dark);
            margin-bottom: 10px;
            font-size: 16px;
        }

        .upload-area p.small {
            color: var(--text-light);
            font-size: 14px;
        }

        .upload-area .btn {
            display: inline-block;
            margin-top: 15px;
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 25px;
            font-weight: 600;
            transition: var(--transition);
            box-shadow: 0 4px 6px rgba(0, 102, 204, 0.2);
        }

        .upload-area .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 8px rgba(0, 102, 204, 0.3);
        }

        .uploaded-images {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-top: 20px;
        }

        .uploaded-image {
            position: relative;
            width: 120px;
            height: 120px;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            transition: var(--transition);
        }

        .uploaded-image:hover {
            transform: scale(1.05);
        }

        .uploaded-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .uploaded-image .remove-image {
            position: absolute;
            top: 5px;
            right: 5px;
            background-color: rgba(0, 0, 0, 0.6);
            color: white;
            border-radius: 50%;
            width: 24px;
            height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 12px;
            transition: var(--transition);
        }

        .uploaded-image .remove-image:hover {
            background-color: var(--error-color);
            transform: scale(1.1);
        }

        /* Recommendation Radio Buttons */
        .recommend-options {
            display: flex;
            gap: 20px;
            margin-top: 10px;
        }

        .recommend-option {
            flex: 1;
            position: relative;
            border-radius: 8px;
            overflow: hidden;
        }

        .recommend-option input {
            position: absolute;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }

        .recommend-option label {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background-color: #f9f9f9;
            border: 2px solid var(--border-color);
            border-radius: 8px;
            transition: var(--transition);
            cursor: pointer;
        }

        .recommend-option input:checked + label {
            border-color: var(--primary-color);
            background-color: rgba(0, 102, 204, 0.05);
        }

        .recommend-option:first-child input:checked + label {
            border-color: var(--success-color);
            background-color: rgba(40, 167, 69, 0.05);
        }

        .recommend-option:last-child input:checked + label {
            border-color: var(--error-color);
            background-color: rgba(220, 53, 69, 0.05);
        }

        .recommend-option label i {
            font-size: 32px;
            margin-bottom: 10px;
        }

        .recommend-option:first-child label i {
            color: var(--success-color);
        }

        .recommend-option:last-child label i {
            color: var(--error-color);
        }

        .recommend-option label span {
            font-weight: 600;
            font-size: 16px;
        }

        /* Form Actions */
        .form-actions {
            display: flex;
            justify-content: space-between;
            margin-top: 40px;
        }

        .form-actions .btn {
            padding: 14px 30px;
            font-size: 16px;
            font-weight: 600;
            border-radius: 8px;
            transition: var(--transition);
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: white;
            border: none;
            box-shadow: 0 4px 6px rgba(0, 102, 204, 0.2);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 8px rgba(0, 102, 204, 0.3);
        }

        .btn-secondary {
            background-color: #f1f1f1;
            color: var(--text-dark);
            border: 1px solid var(--border-color);
        }

        .btn-secondary:hover {
            background-color: #e5e5e5;
        }

        /* Footer Styling */
        footer {
            background: linear-gradient(135deg, #1a1a1a, #333);
            color: white;
            padding: 60px 0 20px;
        }

        footer .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }

        .footer-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 30px;
            margin-bottom: 40px;
        }

        .footer-about h3,
        .footer-links h3,
        .footer-contact h3 {
            color: white;
            margin-bottom: 20px;
            font-size: 18px;
            position: relative;
            padding-bottom: 10px;
        }

        .footer-about h3:after,
        .footer-links h3:after,
        .footer-contact h3:after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 50px;
            height: 2px;
            background-color: var(--primary-color);
        }

        .footer-about p {
            margin-bottom: 20px;
            line-height: 1.6;
            color: rgba(255, 255, 255, 0.7);
        }

        .social-links {
            display: flex;
            gap: 15px;
        }

        .social-links a {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            background-color: rgba(255, 255, 255, 0.1);
            color: white;
            border-radius: 50%;
            transition: var(--transition);
        }

        .social-links a:hover {
            background-color: var(--primary-color);
            transform: translateY(-3px);
        }

        .footer-links ul {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .footer-links ul li {
            margin-bottom: 10px;
        }

        .footer-links ul li a {
            color: rgba(255, 255, 255, 0.7);
            text-decoration: none;
            transition: var(--transition);
            display: flex;
            align-items: center;
        }

        .footer-links ul li a:before {
            content: '\f105';
            font-family: 'Font Awesome 5 Free';
            font-weight: 900;
            margin-right: 10px;
            color: var(--primary-color);
            transition: var(--transition);
        }

        .footer-links ul li a:hover {
            color: white;
            padding-left: 5px;
        }

        .footer-links ul li a:hover:before {
            color: var(--accent-color);
        }

        .footer-contact p {
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            color: rgba(255, 255, 255, 0.7);
        }

        .footer-contact p i {
            margin-right: 10px;
            color: var(--primary-color);
        }

        .footer-bottom {
            text-align: center;
            padding-top: 20px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            color: rgba(255, 255, 255, 0.5);
            font-size: 14px;
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .main-container {
                flex-direction: column;
            }

            .left-panel {
                display: none;
            }

            .right-panel {
                flex: 1;
                padding: 20px;
            }

            .review-container {
                max-width: 100%;
            }
        }

        @media (max-width: 992px) {
            .footer-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            header .container {
                flex-wrap: wrap;
            }

            header nav {
                display: none;
            }

            header .hamburger {
                display: flex;
            }

            .rating-categories {
                grid-template-columns: 1fr;
            }

            .form-actions {
                flex-direction: column;
                gap: 15px;
            }

            .form-actions .btn {
                width: 100%;
            }
        }

        @media (max-width: 576px) {
            .footer-grid {
                grid-template-columns: 1fr;
            }

            .review-header {
                padding: 20px;
            }

            .review-header h1 {
                font-size: 24px;
            }

            .review-form-container {
                padding: 20px;
            }
        }

        /* Animation for Form Elements */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .form-group {
            animation: fadeIn 0.5s ease forwards;
        }

        .form-group:nth-child(1) { animation-delay: 0.1s; }
        .form-group:nth-child(2) { animation-delay: 0.2s; }
        .form-group:nth-child(3) { animation-delay: 0.3s; }
        .form-group:nth-child(4) { animation-delay: 0.4s; }
        .form-group:nth-child(5) { animation-delay: 0.5s; }
        .form-group:nth-child(6) { animation-delay: 0.6s; }
        .form-group:nth-child(7) { animation-delay: 0.7s; }
        .form-group:nth-child(8) { animation-delay: 0.8s; }
    </style>
</head>
<body>
    <!-- Header -->
    <header>
        <div class="container">
            <div class="logo">
                <h1>EXPLORE AND MORE</h1>
            </div>
            <nav>
                <ul>
                    <li><a href="index.php">Home</a></li>
                    <li><a href="index.php#destinations">Destinations</a></li>
                    <li><a href="index.php#packages">Tour Packages</a></li>
                    <li><a href="index.php#about">About Us</a></li>
                    <li><a href="index.php#contact">Contact</a></li>
                </ul>
            </nav>
            <div class="auth-buttons">
                <?php if (isset($_SESSION['user_id'])): ?>
                    <a href="my-bookings.php"class=" btn btn-primary">My bookings</a>
                    <a href="logout.php" class="btn btn-primary">Logout</a>
                <?php else: ?>
                    <a href="login.php" class="btn btn-primary">Login</a>
                    <a href="register.php" class="btn btn-primary">Register</a>
                <?php endif; ?>
            </div>
            <div class="hamburger">  
                <span></span>
                <span></span>
                <span></span>
            </div>
        </div> 
    </header>
  
    <div class="main-container">
        <!-- Left Panel with Travel Imagery and Testimonials -->
        <div class="left-panel">
            <div class="floating-icons">
                <i class="fas fa-camera floating-icon" style="top: 15%; left: 20%; font-size: 24px; animation-duration: 20s;"></i>
                <i class="fas fa-map-marker-alt floating-icon" style="top: 30%; left: 80%; font-size: 28px; animation-duration: 25s;"></i>
                <i class="fas fa-plane floating-icon" style="top: 50%; left: 10%; font-size: 30px; animation-duration: 18s;"></i>
                <i class="fas fa-star floating-icon" style="top: 70%; left: 70%; font-size: 20px; animation-duration: 22s;"></i>
                <i class="fas fa-comments floating-icon" style="top: 85%; left: 30%; font-size: 26px; animation-duration: 19s;"></i>
            </div>
            
            <div class="left-content">
                <h2>Your Feedback Matters</h2>
                <p>Share your travel experiences to help us improve and inspire other travelers on their journey.</p>
                
                <div class="testimonial">
                    <p>"The feedback from our travelers has been instrumental in creating better experiences for everyone. Your honest review helps us grow."</p>
                    <div class="testimonial-author">- The EXPLORE AND MORE Team</div>
                </div>
                
                <div class="testimonial">
                    <p>"I found my dream vacation after reading reviews from fellow travelers. Now it's my turn to pay it forward!"</p>
                    <div class="testimonial-author">- Sarah T., Satisfied Traveler</div>
                </div>
            </div>
        </div>
        
        <!-- Right Panel with Review Form -->
        <div class="right-panel">
            <div class="review-container">
                <div class="review-header">
                    <h1>Share Your Experience</h1>
                    <p>Your feedback helps us improve and assists other travelers in making decisions</p>
                </div>
                
                <?php if (!empty($errors) && isset($errors['db'])): ?>
                <div class="error-message" style="text-align: center; margin: 20px; padding: 15px; background-color: #f8d7da; border-radius: 8px; border-left: 4px solid #dc3545;">
                    <i class="fas fa-exclamation-circle" style="margin-right: 10px; color: #dc3545;"></i>
                    <?php echo $errors['db']; ?>
                </div>
                <?php endif; ?>
                
                <div class="review-form-container">
                    <form class="review-form" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post" id="reviewForm" enctype="multipart/form-data">
                        <!-- Tour Package Selection -->
                        <div class="form-group">
                            <label for="tour_package">
                                <i class="fas fa-suitcase" style="margin-right: 8px; color: var(--primary-color);"></i>
                                Tour Package*
                            </label>
                            <select id="tour_package" name="tour_package" required>
                                <option value="">-- Select Tour Package --</option>
                                <?php foreach ($tourPackages as $package): ?>
                                <option value="<?php echo $package['tour_package_id']; ?>" <?php echo ($tourPackageId == $package['tour_package_id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($package['tour_package_name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (isset($errors['tour_package'])): ?>
                            <div class="error-message"><?php echo $errors['tour_package']; ?></div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Review Title -->
                        <div class="form-group">
                            <label for="review_title">
                                <i class="fas fa-heading" style="margin-right: 8px; color: var(--primary-color);"></i>
                                Review Title*
                            </label>
                            <input type="text" id="review_title" name="review_title" placeholder="Summarize your experience in a few words" required value="<?php echo htmlspecialchars($reviewTitle); ?>">
                            <?php if (isset($errors['review_title'])): ?>
                            <div class="error-message"><?php echo $errors['review_title']; ?></div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Overall Rating -->
                        <div class="form-group">
                            <label>
                                <i class="fas fa-star" style="margin-right: 8px; color: var(--primary-color);"></i>
                                Overall Rating*
                            </label>
                            <div class="star-rating-container">
                                <div class="star-rating">
                                    <input type="radio" id="star5" name="overall_rating" value="5" required <?php echo ($overallRating == 5) ? 'checked' : ''; ?>>
                                    <label for="star5" title="5 stars"></label>
                                    <input type="radio" id="star4" name="overall_rating" value="4" <?php echo ($overallRating == 4) ? 'checked' : ''; ?>>
                                    <label for="star4" title="4 stars"></label>
                                    <input type="radio" id="star3" name="overall_rating" value="3" <?php echo ($overallRating == 3) ? 'checked' : ''; ?>>
                                    <label for="star3" title="3 stars"></label>
                                    <input type="radio" id="star2" name="overall_rating" value="2" <?php echo ($overallRating == 2) ? 'checked' : ''; ?>>
                                    <label for="star2" title="2 stars"></label>
                                    <input type="radio" id="star1" name="overall_rating" value="1" <?php echo ($overallRating == 1) ? 'checked' : ''; ?>>
                                    <label for="star1" title="1 star"></label>
                                </div>
                                <?php if (isset($errors['overall_rating'])): ?>
                                <div class="error-message"><?php echo $errors['overall_rating']; ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Category Ratings -->
                        <div class="form-group">
                            <label>
                                <i class="fas fa-list" style="margin-right: 8px; color: var(--primary-color);"></i>
                                Category Ratings
                            </label>
                            <div class="rating-categories">
                                <!-- Accommodation Rating -->
                                <div class="rating-category">
                                    <h4>Accommodation</h4>
                                    <div class="star-rating">
                                        <input type="radio" id="accommodation5" name="accommodation_rating" value="5" <?php echo ($accommodationRating == 5) ? 'checked' : ''; ?>>
                                        <label for="accommodation5"></label>
                                        <input type="radio" id="accommodation4" name="accommodation_rating" value="4" <?php echo ($accommodationRating == 4) ? 'checked' : ''; ?>>
                                        <label for="accommodation4"></label>
                                        <input type="radio" id="accommodation3" name="accommodation_rating" value="3" <?php echo ($accommodationRating == 3) ? 'checked' : ''; ?>>
                                        <label for="accommodation3"></label>
                                        <input type="radio" id="accommodation2" name="accommodation_rating" value="2" <?php echo ($accommodationRating == 2) ? 'checked' : ''; ?>>
                                        <label for="accommodation2"></label>
                                        <input type="radio" id="accommodation1" name="accommodation_rating" value="1" <?php echo ($accommodationRating == 1) ? 'checked' : ''; ?>>
                                        <label for="accommodation1"></label>
                                    </div>
                                </div>
                                
                                <!-- Transportation Rating -->
                                <div class="rating-category">
                                    <h4>Transportation</h4>
                                    <div class="star-rating">
                                        <input type="radio" id="transportation5" name="transportation_rating" value="5" <?php echo ($transportationRating == 5) ? 'checked' : ''; ?>>
                                        <label for="transportation5"></label>
                                        <input type="radio" id="transportation4" name="transportation_rating" value="4" <?php echo ($transportationRating == 4) ? 'checked' : ''; ?>>
                                        <label for="transportation4"></label>
                                        <input type="radio" id="transportation3" name="transportation_rating" value="3" <?php echo ($transportationRating == 3) ? 'checked' : ''; ?>>
                                        <label for="transportation3"></label>
                                        <input type="radio" id="transportation2" name="transportation_rating" value="2" <?php echo ($transportationRating == 2) ? 'checked' : ''; ?>>
                                        <label for="transportation2"></label>
                                        <input type="radio" id="transportation1" name="transportation_rating" value="1" <?php echo ($transportationRating == 1) ? 'checked' : ''; ?>>
                                        <label for="transportation1"></label>
                                    </div>
                                </div>
                                
                                <!-- Value for Money Rating -->
                                <div class="rating-category">
                                    <h4>Value for Money</h4>
                                    <div class="star-rating">
                                        <input type="radio" id="value5" name="value_rating" value="5" <?php echo ($valueRating == 5) ? 'checked' : ''; ?>>
                                        <label for="value5"></label>
                                        <input type="radio" id="value4" name="value_rating" value="4" <?php echo ($valueRating == 4) ? 'checked' : ''; ?>>
                                        <label for="value4"></label>
                                        <input type="radio" id="value3" name="value_rating" value="3" <?php echo ($valueRating == 3) ? 'checked' : ''; ?>>
                                        <label for="value3"></label>
                                        <input type="radio" id="value2" name="value_rating" value="2" <?php echo ($valueRating == 2) ? 'checked' : ''; ?>>
                                        <label for="value2"></label>
                                        <input type="radio" id="value1" name="value_rating" value="1" <?php echo ($valueRating == 1) ? 'checked' : ''; ?>>
                                        <label for="value1"></label>
                                    </div>
                                </div>
                                
                                <!-- Tour Guide Rating -->
                                <div class="rating-category">
                                    <h4>Tour Guide</h4>
                                    <div class="star-rating">
                                        <input type="radio" id="guide5" name="guide_rating" value="5" <?php echo ($guideRating == 5) ? 'checked' : ''; ?>>
                                        <label for="guide5"></label>
                                        <input type="radio" id="guide4" name="guide_rating" value="4" <?php echo ($guideRating == 4) ? 'checked' : ''; ?>>
                                        <label for="guide4"></label>
                                        <input type="radio" id="guide3" name="guide_rating" value="3" <?php echo ($guideRating == 3) ? 'checked' : ''; ?>>
                                        <label for="guide3"></label>
                                        <input type="radio" id="guide2" name="guide_rating" value="2" <?php echo ($guideRating == 2) ? 'checked' : ''; ?>>
                                        <label for="guide2"></label>
                                        <input type="radio" id="guide1" name="guide_rating" value="1" <?php echo ($guideRating == 1) ? 'checked' : ''; ?>>
                                        <label for="guide1"></label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Review Text -->
                        <div class="form-group">
                            <label for="review_text">
                                <i class="fas fa-comment-alt" style="margin-right: 8px; color: var(--primary-color);"></i>
                                Your Review*
                            </label>
                            <textarea id="review_text" name="review_text" rows="6" placeholder="Share your experience in detail. What did you like? What could be improved? Any tips for other travelers?" required><?php echo htmlspecialchars($reviewText); ?></textarea>
                            <?php if (isset($errors['review_text'])): ?>
                            <div class="error-message"><?php echo $errors['review_text']; ?></div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Trip Date -->
                        <div class="form-group">
                            <label for="trip_date">
                                <i class="fas fa-calendar-alt" style="margin-right: 8px; color: var(--primary-color);"></i>
                                When did you travel?*
                            </label>
                            <input type="month" id="trip_date" name="trip_date" required value="<?php echo htmlspecialchars(substr($tripDate, 0, 7)); ?>">
                            <?php if (isset($errors['trip_date'])): ?>
                            <div class="error-message"><?php echo $errors['trip_date']; ?></div>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Trip Type -->
                        <div class="form-group">
                            <label for="trip_type">
                                <i class="fas fa-users" style="margin-right: 8px; color: var(--primary-color);"></i>
                                Trip Type
                            </label>
                            <select id="trip_type" name="trip_type">
                                <option value="">-- Select Trip Type --</option>
                                <option value="family" <?php echo ($tripType == 'family') ? 'selected' : ''; ?>>Family</option>
                                <option value="couple" <?php echo ($tripType == 'couple') ? 'selected' : ''; ?>>Couple</option>
                                <option value="solo" <?php echo ($tripType == 'solo') ? 'selected' : ''; ?>>Solo</option>
                                <option value="friends" <?php echo ($tripType == 'friends') ? 'selected' : ''; ?>>Friends</option>
                                <option value="business" <?php echo ($tripType == 'business') ? 'selected' : ''; ?>>Business</option>
                            </select>
                        </div>
                        
                        <!-- Photo Upload -->
                        <div class="form-group">
                            <label>
                                <i class="fas fa-images" style="margin-right: 8px; color: var(--primary-color);"></i>
                                Share Your Photos
                            </label>
                            <div class="upload-area" onclick="document.getElementById('photo_upload').click()">
                                <i class="fas fa-cloud-upload-alt"></i>
                                <p>Drag & drop photos here or click to browse</p>
                                <p class="small">Maximum 5 photos, 5MB each (JPG, PNG)</p>
                                <input type="file" id="photo_upload" name="photos[]" multiple accept="image/*" style="display: none;" onchange="handleFileSelect(event)">
                                <button type="button" class="btn">Select Photos</button>
                            </div>
                            <div class="uploaded-images" id="uploaded_images"></div>
                        </div>
                        
                        <!-- Recommendation -->
                        <div class="form-group">
                            <label>
                                <i class="fas fa-thumbs-up" style="margin-right: 8px; color: var(--primary-color);"></i>
                                Would you recommend this tour to others?*
                            </label>
                            <div class="recommend-options">
                                <div class="recommend-option">
                                    <input type="radio" id="recommend_yes" name="recommend" value="yes" required <?php echo ($recommend === '1' || $recommend === 1) ? 'checked' : ''; ?>>
                                    <label for="recommend_yes">
                                        <i class="fas fa-thumbs-up"></i>
                                        <span>Yes, I recommend</span>
                                    </label>
                                </div>
                                <div class="recommend-option">
                                    <input type="radio" id="recommend_no" name="recommend" value="no" <?php echo ($recommend === '0' || $recommend === 0) ? 'checked' : ''; ?>>
                                    <label for="recommend_no">
                                        <i class="fas fa-thumbs-down"></i>
                                        <span>No, I don't recommend</span>
                                    </label>
                                </div>
                            </div>
                            <?php if (isset($errors['recommend'])): ?>
                            <div class="error-message"><?php echo $errors['recommend']; ?></div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="form-actions">
                            <a href="index.php" class="btn btn-secondary">
                                <i class="fas fa-arrow-left" style="margin-right: 8px;"></i>
                                Cancel
                            </a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-paper-plane" style="margin-right: 8px;"></i>
                                Submit Review
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
  
    <!-- Footer -->
    <footer>
        <div class="container">
            <div class="footer-grid">
                <div class="footer-about">
                    <h3>EXPLORE AND MORE</h3>
                    <p>We are dedicated to providing exceptional travel experiences that create lasting memories for our customers.</p>
                    <div class="social-links">
                        <a href="#"><i class="fab fa-facebook-f"></i></a>
                        <a href="#"><i class="fab fa-twitter"></i></a>
                        <a href="#"><i class="fab fa-instagram"></i></a>
                        <a href="#"><i class="fab fa-linkedin-in"></i></a>
                    </div>
                </div>
                <div class="footer-links">
                    <h3>Quick Links</h3>
                    <ul>
                        <li><a href="index.php">Home</a></li>
                        <li><a href="index.php#destinations">Destinations</a></li>
                        <li><a href="index.php#packages">Tour Packages</a></li>
                        <li><a href="index.php#about">About Us</a></li>
                        <li><a href="index.php#contact">Contact</a></li>
                    </ul>
                </div>
                <div class="footer-links">
                    <h3>Support</h3>
                    <ul>
                        <li><a href="#">FAQ</a></li>
                        <li><a href="#">Terms & Conditions</a></li>
                        <li><a href="#">Privacy Policy</a></li>
                        <li><a href="#">Booking Policy</a></li>
                        <li><a href="#">Help Center</a></li>
                    </ul>
                </div>
                <div class="footer-contact">
                    <h3>Contact Us</h3>
                    <p><i class="fas fa-map-marker-alt"></i> 123 Travel Street, City, Country</p>
                    <p><i class="fas fa-phone-alt"></i> +1 234 567 890</p>
                    <p><i class="fas fa-envelope"></i> info@exploreandmore.com</p>
                </div>
            </div>
            <div class="footer-bottom">
                <p>&copy; <?php echo date('Y'); ?> EXPLORE AND MORE. All rights reserved.</p>
            </div>
        </div>
    </footer>
  
    <script>
        // Handle file selection for photo upload
        function handleFileSelect(event) {
            const files = event.target.files;
            const uploadedImagesContainer = document.getElementById('uploaded_images');
            
            // Limit to 5 files
            if (files.length > 5) {
                alert('You can only upload a maximum of 5 images.');
                return;
            }
            
            // Clear previous uploads
            uploadedImagesContainer.innerHTML = '';
            
            // Process each file
            for (let i = 0; i < files.length; i++) {
                const file = files[i];
                
                // Check file size (5MB limit)
                if (file.size > 5 * 1024 * 1024) {
                    alert(`File ${file.name} exceeds the 5MB size limit.`);
                    continue;
                }
                
                // Check file type
                if (!file.type.match('image.*')) {
                    alert(`File ${file.name} is not an image.`);
                    continue;
                }
                
                // Create image preview
                const reader = new FileReader();
                reader.onload = function(e) {
                    const imageContainer = document.createElement('div');
                    imageContainer.className = 'uploaded-image';
                    
                    const img = document.createElement('img');
                    img.src = e.target.result;
                    
                    const removeButton = document.createElement('div');
                    removeButton.className = 'remove-image';
                    removeButton.innerHTML = '<i class="fas fa-times"></i>';
                    removeButton.onclick = function(e) {
                        e.stopPropagation(); // Prevent triggering the upload area click
                        uploadedImagesContainer.removeChild(imageContainer);
                    };
                    
                    imageContainer.appendChild(img);
                    imageContainer.appendChild(removeButton);
                    uploadedImagesContainer.appendChild(imageContainer);
                };
                
                reader.readAsDataURL(file);
            }
        }
        
        // Mobile menu toggle
        document.querySelector('.hamburger').addEventListener('click', function() {
            const nav = document.querySelector('header nav');
            if (nav.style.display === 'block') {
                nav.style.display = 'none';
            } else {
                nav.style.display = 'block';
            }
        });
    </script>
</body>
</html>
