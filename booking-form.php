<?php
// Start session if not already started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Include database connection
require_once 'connect.php';

/**
 * Function to get destinations from database
 */
function getDestinations($conn) {
    try {
        $sql = "SELECT 
                    destination_id,
                    destination_name,
                    city,
                    description,
                    image_url
                FROM destinations 
                ORDER BY destination_name ASC";
        
        $stmt = $conn->prepare($sql);
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching destinations: " . $e->getMessage(), 0);
        return [];
    }
}

/**
 * Function to get tour packages from database
 */
function getTourPackages($conn, $destination_id = null) {
    try {
        $sql = "SELECT 
                    tp.tour_package_id,
                    tp.tour_package_name,
                    tp.description,
                    tp.duration,
                    tp.price,
                    tp.start_date,
                    tp.end_date,
                    tp.capacity,
                    tp.tour_status,
                    tp.tour_language,
                    tp.destination_id,
                    d.destination_name,
                    d.city,
                    d.description as destination_description
                FROM tour_packages tp
                LEFT JOIN destinations d ON tp.destination_id = d.destination_id
                WHERE tp.tour_status = 'available'";
        
        if ($destination_id) {
            $sql .= " AND tp.destination_id = :destination_id";
        }
        
        $sql .= " ORDER BY d.destination_name, tp.price ASC";
        
        $stmt = $conn->prepare($sql);
        
        if ($destination_id) {
            $stmt->bindParam(':destination_id', $destination_id);
        }
        
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching tour packages: " . $e->getMessage(), 0);
        return [];
    }
}

// Get data from database
$destinations = getDestinations($conn);
$tourPackages = getTourPackages($conn);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Your Tour - EXPLORE AND MORE</title>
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

        /* Enhanced Header - Styled like index page with bold blue */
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
            justify-content: space-between;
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

        /* Navigation */
        nav ul {
            display: flex;
            list-style: none;
            gap: 35px;
        }

        nav ul li a {
            text-decoration: none;
            color: var(--text-light);
            font-weight: 600;
            font-size: 1.05rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            padding: 12px 20px;
            border-radius: 12px;
        }

        nav ul li a::before {
            content: '';
            position: absolute;
            bottom: 0;
            left: 50%;
            width: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--accent-gold), var(--text-light));
            transition: all 0.3s ease;
            transform: translateX(-50%);
            border-radius: 2px;
        }

        nav ul li a:hover,
        nav ul li a.active {
            color: var(--accent-gold);
            background: rgba(255, 255, 255, 0.1);
            transform: translateY(-2px);
        }

        nav ul li a:hover::before,
        nav ul li a.active::before {
            width: 80%;
        }

        /* Auth Buttons */
        .auth-buttons {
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

        /* Main Container with Background */
        .booking-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 120px 20px 20px;
            background: linear-gradient(135deg, var(--primary-blue-gradient-start), var(--primary-blue-gradient-end));
            position: relative;
            overflow: hidden;
        }

        /* Tourism Background */
        .parallax-bg {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: 
                url('https://images.unsplash.com/photo-1488646953014-85cb44e25828?ixlib=rb-4.0.3&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D&auto=format&fit=crop&w=1920&q=80');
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

        /* Booking Content - Split Layout like register.php */
        .booking-content {
            max-width: 1200px;
            width: 100%;
            display: flex;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            position: relative;
            z-index: 2;
            min-height: 700px;
        }

        /* Left Side - Tourism Image */
        .booking-image {
            flex: 1;
            background: linear-gradient(
                135deg,
                rgba(0, 102, 204, 0.85),
                rgba(255, 107, 0, 0.85)
            ),
            url('https://images.unsplash.com/photo-1469474968028-56623f02e42e?ixlib=rb-4.0.3&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D&auto=format&fit=crop&w=1000&q=80');
            background-size: cover;
            background-position: center;
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 700px;
        }

        .booking-image-content {
            color: var(--text-light);
            text-align: center;
            padding: 40px;
            max-width: 90%;
            position: relative;
            z-index: 2;
        }

        .booking-image-content h2 {
            font-size: 2.5rem;
            margin-bottom: 20px;
            font-weight: 700;
            text-shadow: 2px 2px 8px rgba(0, 0, 0, 0.3);
        }

        .booking-image-content p {
            font-size: 1.2rem;
            margin-bottom: 30px;
            line-height: 1.6;
            text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.3);
        }

        .booking-image-content .features {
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

        /* Right Side - Booking Form */
        .booking-form-container {
            flex: 1;
            padding: 50px 40px;
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            position: relative;
            overflow-y: auto;
            max-height: 700px;
        }

        .booking-form-container::before {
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

        .booking-header {
            text-align: center;
            margin-bottom: 30px;
            position: relative;
        }

        .booking-header::after {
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

        .booking-header h1 {
            font-size: 2.4rem;
            background: linear-gradient(135deg, var(--primary-blue), var(--primary-blue-dark));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 10px;
            font-weight: 700;
            letter-spacing: -0.5px;
        }

        .booking-header p {
            color: #64748b;
            font-size: 1.1rem;
            font-weight: 400;
        }

        /* Form Styles */
        .form-group {
            margin-bottom: 25px;
            position: relative;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 25px;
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
        .form-group select,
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
        .form-group select:focus,
        .form-group textarea:focus {
            border-color: var(--primary-blue);
            background: #ffffff;
            outline: none;
            box-shadow: 
                0 0 0 4px rgba(0, 102, 204, 0.1),
                0 8px 25px rgba(0, 102, 204, 0.15);
            transform: translateY(-2px);
        }

        .form-group textarea {
            resize: vertical;
            min-height: 80px;
        }

        /* Enhanced Info Boxes */
        .filter-info {
            background: linear-gradient(135deg, rgba(0, 102, 204, 0.1), rgba(0, 102, 204, 0.05));
            padding: 15px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            border-left: 4px solid var(--primary-blue);
            animation: slideIn 0.3s ease-out;
        }

        .filter-info p {
            margin: 0;
            color: var(--primary-blue);
            font-size: 0.95rem;
            font-weight: 500;
        }

        .destination-info,
        .tour-package-details {
            background: linear-gradient(135deg, rgba(248, 250, 252, 0.95), rgba(241, 245, 249, 0.95));
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: none;
            border: 1px solid rgba(0, 102, 204, 0.1);
            box-shadow: 0 4px 15px rgba(0, 102, 204, 0.05);
        }

        .destination-info.show,
        .tour-package-details.show {
            display: block;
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

        .destination-info h4,
        .tour-package-details h4 {
            color: var(--primary-blue);
            margin-bottom: 10px;
            font-size: 1.2rem;
            font-weight: 600;
        }

        .tour-meta {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 12px;
            margin-top: 15px;
        }

        .tour-meta-item {
            background: white;
            padding: 12px 15px;
            border-radius: 8px;
            border-left: 3px solid var(--primary-blue);
            box-shadow: 0 2px 8px rgba(0, 102, 204, 0.1);
        }

        .tour-meta-item strong {
            color: var(--primary-blue);
            font-weight: 600;
        }

        /* Booking Summary */
        .booking-summary {
            background: linear-gradient(135deg, rgba(248, 250, 252, 0.95), rgba(241, 245, 249, 0.95));
            padding: 25px;
            border-radius: 15px;
            margin: 25px 0;
            border: 1px solid rgba(0, 102, 204, 0.1);
            box-shadow: 0 8px 25px rgba(0, 102, 204, 0.1);
        }

        .booking-summary h3 {
            margin-bottom: 20px;
            color: var(--primary-blue);
            font-size: 1.3rem;
            font-weight: 700;
            text-align: center;
            position: relative;
        }

        .booking-summary h3::after {
            content: '';
            position: absolute;
            bottom: -8px;
            left: 50%;
            transform: translateX(-50%);
            width: 40px;
            height: 2px;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-gold));
            border-radius: 1px;
        }

        .summary-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
            padding: 10px 0;
            border-bottom: 1px solid rgba(0, 102, 204, 0.1);
            font-size: 0.95rem;
        }

        .summary-item:last-child {
            border-bottom: 2px solid var(--primary-blue);
            font-weight: 700;
            font-size: 1.1rem;
            color: var(--primary-blue);
            margin-top: 10px;
            padding-top: 15px;
        }

        /* Enhanced Buttons */
        .booking-actions {
            margin-top: 30px;
            display: flex;
            justify-content: space-between;
            gap: 15px;
        }

        .booking-actions .btn {
            flex: 1;
            padding: 18px 25px;
            font-size: 1.05rem;
            font-weight: 600;
            border-radius: 12px;
            text-align: center;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .btn-cancel {
            background: linear-gradient(135deg, #6c757d, #5a6268);
            color: white;
            text-decoration: none;
        }

        .btn-cancel:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(108, 117, 125, 0.3);
        }

        .btn-submit {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--primary-blue-dark) 50%, var(--primary-blue) 100%);
            background-size: 200% 100%;
            color: var(--text-light);
            border: none;
            cursor: pointer;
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

        /* Enhanced Message Modals */
        .message-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.6);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 10000;
            backdrop-filter: blur(5px);
        }

        .message-modal {
            background: white;
            padding: 40px;
            border-radius: 20px;
            text-align: center;
            max-width: 450px;
            width: 90%;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: modalSlideIn 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            position: relative;
            overflow: hidden;
        }

        .message-modal::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-gold), var(--primary-blue));
        }

        @keyframes modalSlideIn {
            from {
                transform: translateY(-50px) scale(0.9);
                opacity: 0;
            }
            to {
                transform: translateY(0) scale(1);
                opacity: 1;
            }
        }

        .message-icon {
            font-size: 70px;
            margin-bottom: 25px;
            animation: bounce 0.6s ease-out;
        }

        @keyframes bounce {
            0%, 20%, 50%, 80%, 100% { transform: translateY(0); }
            40% { transform: translateY(-10px); }
            60% { transform: translateY(-5px); }
        }

        .success-icon {
            color: var(--success-color);
        }

        .error-icon {
            color: var(--error-color);
        }

        .message-title {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 15px;
            color: #333;
        }

        .message-details {
            color: #666;
            margin-bottom: 30px;
            line-height: 1.6;
            font-size: 1.05rem;
        }

        .message-button {
            background: linear-gradient(135deg, var(--primary-blue), var(--primary-blue-dark));
            color: white;
            border: none;
            padding: 15px 35px;
            border-radius: 25px;
            font-size: 1.05rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 8px 25px rgba(0, 102, 204, 0.3);
        }

        .message-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 35px rgba(0, 102, 204, 0.4);
        }

        /* Loading Spinner */
        .loading-spinner {
            display: none;
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            z-index: 9999;
            background: rgba(255, 255, 255, 0.95);
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
        }

        .spinner {
            width: 60px;
            height: 60px;
            border: 6px solid #f3f3f3;
            border-top: 6px solid var(--primary-blue);
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Responsive Design */
        @media (max-width: 992px) {
            .booking-content {
                flex-direction: column;
                margin: 20px;
                max-width: 600px;
            }

            .booking-image {
                min-height: 300px;
            }

            .booking-image-content h2 {
                font-size: 2rem;
            }

            .booking-form-container {
                padding: 40px 30px;
                max-height: none;
            }
        }

        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
                gap: 0;
            }

            .booking-container {
                padding: 100px 15px 15px;
            }

            .booking-content {
                margin: 10px;
            }

            .booking-image {
                min-height: 250px;
            }

            .booking-image-content {
                padding: 30px 20px;
            }

            .booking-image-content h2 {
                font-size: 1.8rem;
            }

            .booking-form-container {
                padding: 30px 25px;
            }

            .booking-header h1 {
                font-size: 1.8rem;
            }

            .booking-actions {
                flex-direction: column;
            }

            .tour-meta {
                grid-template-columns: 1fr;
            }

            header .container {
                flex-direction: column;
                gap: 20px;
            }

            nav ul {
                flex-direction: column;
                gap: 10px;
                text-align: center;
            }

            .auth-buttons {
                justify-content: center;
            }
        }

        @media (max-width: 576px) {
            .booking-image-content h2 {
                font-size: 1.6rem;
            }

            .booking-image-content p {
                font-size: 1rem;
            }

            .booking-form-container {
                padding: 25px 20px;
            }

            .form-group input,
            .form-group select,
            .form-group textarea {
                padding: 12px 16px;
            }

            .booking-actions .btn {
                padding: 15px 20px;
                font-size: 1rem;
            }

            .booking-header h1 {
                font-size: 1.6rem;
            }

            .message-modal {
                padding: 30px 25px;
            }

            .message-icon {
                font-size: 60px;
            }

            .message-title {
                font-size: 1.5rem;
            }
        }

        /* Hamburger Menu for Mobile */
        .hamburger {
            display: none;
            flex-direction: column;
            cursor: pointer;
            gap: 4px;
        }

        .hamburger span {
            width: 25px;
            height: 3px;
            background: white;
            border-radius: 2px;
            transition: all 0.3s ease;
        }

        @media (max-width: 768px) {
            .hamburger {
                display: flex;
            }

            nav {
                display: none;
            }
        }
    </style>
</head>
<body>
    <!-- Enhanced Header Section - Styled like index page -->
    <header>
        <div class="container">
            <div class="logo">
                <i class="fas fa-compass logo-icon"></i>
                <h1>EXPLORE AND MORE</h1>
            </div>
            <nav>
                <ul>
                    <li><a href="index.php#home">Home</a></li>
                    <li><a href="index.php#destinations">Destinations</a></li>
                    <li><a href="index.php#packages">Tour Packages</a></li>
                    <li><a href="index.php#ola">About Us</a></li>
                    <li><a href="index.php#contact">Contact</a></li>
                </ul>
            </nav>
            <div class="auth-buttons">
                <a href="logout.php" class="btn btn-primary">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
            <div class="hamburger">
                <span></span>
                <span></span>
                <span></span>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <div class="booking-container">
        <!-- Tourism Background -->
        <div class="parallax-bg"></div>
        
        <!-- Floating Elements -->
        <div class="floating-elements">
            <div class="floating-element" style="width: 80px; height: 80px; top: 15%; left: 10%;"></div>
            <div class="floating-element" style="width: 120px; height: 120px; top: 70%; left: 85%;"></div>
            <div class="floating-element" style="width: 60px; height: 60px; top: 25%; left: 80%;"></div>
            <div class="floating-element" style="width: 100px; height: 100px; top: 60%; left: 15%;"></div>
        </div>

        <div class="booking-content">
            <!-- Tourism Image Side -->
            <div class="booking-image">
                <div class="booking-image-content">
                    <h2>Book Your <span style="color: var(--accent-gold);">Dream</span> Adventure</h2>
                    <p>Select from our carefully curated tour packages and create unforgettable memories that will last a lifetime.</p>
                    
                    <div class="features">
                        <div class="feature-item">
                            <i class="fas fa-map-marked-alt"></i>
                            <span>Expertly planned itineraries</span>
                        </div>
                        <div class="feature-item">
                            <i class="fas fa-users"></i>
                            <span>Professional tour guides</span>
                        </div>
                        <div class="feature-item">
                            <i class="fas fa-star"></i>
                            <span>Premium accommodations</span>
                        </div>
                        <div class="feature-item">
                            <i class="fas fa-shield-alt"></i>
                            <span>Travel insurance included</span>
                        </div>
                        <div class="feature-item">
                            <i class="fas fa-clock"></i>
                            <span>24/7 customer support</span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Form Side -->
            <div class="booking-form-container">
                <div class="booking-header">
                    <h1>Book Your Tour</h1>
                    <p>Fill in the details below to book your dream vacation</p>
                </div>
                
                <form id="bookingForm" class="booking-form" action="process-booking.php" method="POST" onsubmit="return handleFormSubmit(event)">
                    <!-- Destination Selection -->
                    <div class="form-group">
                        <label for="destination">Filter by Destination (Optional)</label>
                        <select id="destination" name="destination" onchange="updateDestinationFilter()">
                            <option value="">-- All Destinations --</option>
                            <?php if (!empty($destinations)): ?>
                                <?php foreach ($destinations as $destination): ?>
                                    <option value="<?php echo $destination['destination_id']; ?>" 
                                            data-name="<?php echo htmlspecialchars($destination['destination_name']); ?>"
                                            data-city="<?php echo htmlspecialchars($destination['city']); ?>"
                                            data-description="<?php echo htmlspecialchars($destination['description']); ?>">
                                        <?php echo htmlspecialchars($destination['destination_name']); ?>, <?php echo htmlspecialchars($destination['city']); ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>

                    <!-- Destination Info Display -->
                    <div id="destination-info" class="destination-info">
                        <h4 id="destination-title"></h4>
                        <p id="destination-description"></p>
                    </div>

                    <!-- Tour Package Filter Info -->
                    <div id="tour-filter-info" class="filter-info" style="display: none;">
                        <p><i class="fas fa-filter"></i> Showing tour packages for: <span id="filter-destination-name">All Destinations</span></p>
                    </div>
                    
                    <!-- Tour Selection -->
                    <div class="form-group">
                        <label for="tour_package_id">Select Tour Package*</label>
                        <select id="tour_package_id" name="tour_package_id" required onchange="updateTourDetails()">
                            <option value="">-- Select a Tour Package --</option>
                            <?php if (empty($tourPackages)): ?>
                                <option value="" disabled>No tour packages available</option>
                            <?php else: ?>
                                <?php foreach ($tourPackages as $package): ?>
                                    <option value="<?php echo $package['tour_package_id']; ?>" 
                                            data-price="<?php echo $package['price']; ?>"
                                            data-duration="<?php echo $package['duration']; ?>"
                                            data-destination-id="<?php echo $package['destination_id']; ?>"
                                            data-destination-name="<?php echo htmlspecialchars($package['destination_name']); ?>"
                                            data-destination-city="<?php echo htmlspecialchars($package['city']); ?>"
                                            data-description="<?php echo htmlspecialchars($package['description']); ?>"
                                            data-start-date="<?php echo $package['start_date']; ?>"
                                            data-end-date="<?php echo $package['end_date']; ?>"
                                            data-capacity="<?php echo $package['capacity']; ?>"
                                            data-language="<?php echo htmlspecialchars($package['tour_language']); ?>">
                                        <?php echo htmlspecialchars($package['tour_package_name']); ?> - 
                                        <?php echo htmlspecialchars($package['destination_name']); ?>, <?php echo htmlspecialchars($package['city']); ?> - 
                                        $<?php echo number_format($package['price'], 2); ?> (<?php echo $package['duration']; ?> days)
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>

                    <!-- Tour Package Details -->
                    <div id="tour-package-details" class="tour-package-details">
                        <h4 id="tour-title"></h4>
                        <p id="tour-description"></p>
                        <div class="tour-meta">
                            <div class="tour-meta-item">
                                <strong>Duration:</strong> <span id="tour-duration">-</span>
                            </div>
                            <div class="tour-meta-item">
                                <strong>Language:</strong> <span id="tour-language">-</span>
                            </div>
                            <div class="tour-meta-item">
                                <strong>Capacity:</strong> <span id="tour-capacity">-</span>
                            </div>
                            <div class="tour-meta-item">
                                <strong>Available:</strong> <span id="tour-dates">-</span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="travel_date">Travel Date*</label>
                            <input type="date" id="travel_date" name="travel_date" required min="<?php echo date('Y-m-d'); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="num_travelers">Number of Travelers*</label>
                            <input type="number" id="num_travelers" name="num_travelers" min="1" max="10" value="1" required onchange="updateTotalPrice()">
                        </div>
                    </div>
                    
                    <!-- Contact Information -->
                    <div class="form-row">
                        <div class="form-group">
                            <label for="emergency_contact_name">Emergency Contact Name*</label>
                            <input type="text" id="emergency_contact_name" name="emergency_contact_name" required placeholder="Enter emergency contact name">
                        </div>
                        
                        <div class="form-group">
                            <label for="emergency_contact_phone">Emergency Contact Phone*</label>
                            <input type="tel" id="emergency_contact_phone" name="emergency_contact_phone" required placeholder="Enter emergency contact phone">
                        </div>
                    </div>
                    
                    <!-- Additional Information -->
                    <div class="form-group">
                        <label for="special_request">Special Requests</label>
                        <textarea id="special_request" name="special_request" rows="4" placeholder="Any special requirements or requests..."></textarea>
                    </div>
                    
                    <!-- Booking Summary -->
                    <div class="booking-summary">
                        <h3><i class="fas fa-clipboard-list"></i> Booking Summary</h3>
                        <div class="summary-item">
                            <span><i class="fas fa-route"></i> Tour Package:</span>
                            <span id="summary_tour">Not selected</span>
                        </div>
                        <div class="summary-item">
                            <span><i class="fas fa-map-marker-alt"></i> Destination:</span>
                            <span id="summary_destination">-</span>
                        </div>
                        <div class="summary-item">
                            <span><i class="fas fa-calendar-alt"></i> Duration:</span>
                            <span id="summary_duration">-</span>
                        </div>
                        <div class="summary-item">
                            <span><i class="fas fa-calendar-check"></i> Travel Date:</span>
                            <span id="summary_date">-</span>
                        </div>
                        <div class="summary-item">
                            <span><i class="fas fa-users"></i> Number of Travelers:</span>
                            <span id="summary_travelers">1</span>
                        </div>
                        <div class="summary-item">
                            <span><i class="fas fa-tag"></i> Price per Person:</span>
                            <span id="summary_price_per_person">$0.00</span>
                        </div>
                        <div class="summary-item">
                            <span><i class="fas fa-dollar-sign"></i> Total Price:</span>
                            <span id="summary_total_price">$0.00</span>
                        </div>
                    </div>
                    
                    <div class="booking-actions">
                        <a href="index.php" class="btn btn-cancel">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                        <button type="submit" class="btn btn-submit">
                            <i class="fas fa-arrow-right"></i> Continue to Accommodation
                        </button>
                    </div>
                </form>   
            </div>
        </div>
    </div>

    <!-- Store data for JavaScript -->
    <script>
        const destinationsData = <?php echo json_encode($destinations); ?>;
        const tourPackagesData = <?php echo json_encode($tourPackages); ?>;
    </script>
  
    <script>
        document.addEventListener("DOMContentLoaded", function() {
            // Animate floating elements
            const floatingElements = document.querySelectorAll('.floating-element');
            floatingElements.forEach((el, index) => {
                const duration = 15 + Math.random() * 10;
                const delay = Math.random() * 5;
                el.style.animation = `float ${duration}s infinite ease-in-out ${delay}s`;
            });

            // Form enhancement
            const inputs = document.querySelectorAll('input, select, textarea');
            inputs.forEach(input => {
                input.addEventListener('focus', function() {
                    this.parentElement.style.transform = 'translateY(-2px)';
                });
                
                input.addEventListener('blur', function() {
                    this.parentElement.style.transform = 'translateY(0)';
                });
            });
        });

        // Function to update destination filter
        function updateDestinationFilter() {
            const destinationSelect = document.getElementById('destination');
            const selectedOption = destinationSelect.options[destinationSelect.selectedIndex];
            const destinationInfo = document.getElementById('destination-info');
            const destinationTitle = document.getElementById('destination-title');
            const destinationDescription = document.getElementById('destination-description');
            const filterInfo = document.getElementById('tour-filter-info');
            const filterDestinationName = document.getElementById('filter-destination-name');
            
            if (destinationSelect.value) {
                const destinationName = selectedOption.getAttribute('data-name');
                const destinationCity = selectedOption.getAttribute('data-city');
                const description = selectedOption.getAttribute('data-description');
                
                // Update destination info
                destinationTitle.textContent = destinationName + ', ' + destinationCity;
                destinationDescription.textContent = description;
                destinationInfo.classList.add('show');
                
                // Update filter info
                filterDestinationName.textContent = destinationName + ', ' + destinationCity;
                filterInfo.style.display = 'block';
                
                // Filter tour packages
                filterTourPackagesByDestination(destinationSelect.value);
            } else {
                destinationInfo.classList.remove('show');
                filterDestinationName.textContent = 'All Destinations';
                filterInfo.style.display = 'none';
                
                // Show all tour packages
                showAllTourPackages();
            }
        }
        
        // Filter tour packages by destination
        function filterTourPackagesByDestination(destinationId) {
            const tourSelect = document.getElementById('tour_package_id');
            const options = tourSelect.querySelectorAll('option');
            
            // Reset tour selection
            tourSelect.value = '';
            updateTourDetails();
            
            options.forEach(option => {
                if (option.value === '') {
                    option.style.display = 'block'; // Keep the default option
                } else {
                    const optionDestinationId = option.getAttribute('data-destination-id');
                    if (optionDestinationId === destinationId) {
                        option.style.display = 'block';
                    } else {
                        option.style.display = 'none';
                    }
                }
            });
        }
        
        // Show all tour packages
        function showAllTourPackages() {
            const tourSelect = document.getElementById('tour_package_id');
            const options = tourSelect.querySelectorAll('option');
            
            options.forEach(option => {
                option.style.display = 'block';
            });
        }
        
        // Function to update tour details when a tour is selected
        function updateTourDetails() {
            const tourSelect = document.getElementById('tour_package_id');
            const selectedOption = tourSelect.options[tourSelect.selectedIndex];
            const tourDetails = document.getElementById('tour-package-details');
            
            if (tourSelect.value) {
                const price = selectedOption.getAttribute('data-price');
                const duration = selectedOption.getAttribute('data-duration');
                const destinationName = selectedOption.getAttribute('data-destination-name');
                const destinationCity = selectedOption.getAttribute('data-destination-city');
                const description = selectedOption.getAttribute('data-description');
                const startDate = selectedOption.getAttribute('data-start-date');
                const endDate = selectedOption.getAttribute('data-end-date');
                const capacity = selectedOption.getAttribute('data-capacity');
                const language = selectedOption.getAttribute('data-language');
                const tourName = selectedOption.text.split(' - ')[0];
                
                // Update tour details
                document.getElementById('tour-title').textContent = tourName;
                document.getElementById('tour-description').textContent = description;
                document.getElementById('tour-duration').textContent = duration + ' days';
                document.getElementById('tour-language').textContent = language;
                document.getElementById('tour-capacity').textContent = capacity + ' people';
                
                if (startDate && endDate) {
                    const start = new Date(startDate).toLocaleDateString('en-US', {month: 'short', day: 'numeric', year: 'numeric'});
                    const end = new Date(endDate).toLocaleDateString('en-US', {month: 'short', day: 'numeric', year: 'numeric'});
                    document.getElementById('tour-dates').textContent = start + ' - ' + end;
                } else {
                    document.getElementById('tour-dates').textContent = 'Flexible dates';
                }
                
                tourDetails.classList.add('show');
                
                // Update summary
                document.getElementById('summary_tour').textContent = tourName;
                document.getElementById('summary_destination').textContent = destinationName + ', ' + destinationCity;
                document.getElementById('summary_duration').textContent = duration + ' days';
                document.getElementById('summary_price_per_person').textContent = '$' + parseFloat(price).toFixed(2);
                
                // Update total price
                updateTotalPrice();
            } else {
                // Reset tour details and summary if no tour selected
                tourDetails.classList.remove('show');
                document.getElementById('summary_tour').textContent = 'Not selected';
                document.getElementById('summary_destination').textContent = '-';
                document.getElementById('summary_duration').textContent = '-';
                document.getElementById('summary_price_per_person').textContent = '$0.00';
                document.getElementById('summary_total_price').textContent = '$0.00';
            }
        }
        
        // Function to update total price
        function updateTotalPrice() {
            const tourSelect = document.getElementById('tour_package_id');
            const numTravelers = document.getElementById('num_travelers').value;
            
            if (tourSelect.value && numTravelers) {
                const selectedOption = tourSelect.options[tourSelect.selectedIndex];
                const price = selectedOption.getAttribute('data-price');
                const totalPrice = price * numTravelers;
                
                document.getElementById('summary_travelers').textContent = numTravelers;
                document.getElementById('summary_total_price').textContent = '$' + totalPrice.toFixed(2);
            }
        }
        
        // Function to update travel date in summary
        document.getElementById('travel_date').addEventListener('change', function() {
            if (this.value) {
                const date = new Date(this.value);
                const formattedDate = date.toLocaleDateString('en-US', {
                    year: 'numeric',
                    month: 'long',
                    day: 'numeric'
                });
                document.getElementById('summary_date').textContent = formattedDate;
            }
        });

        // Enhanced form submission handler
        async function handleFormSubmit(event) {
            event.preventDefault();
            
            // Show loading
            showLoading();
            
            const form = event.target;
            const formData = new FormData(form);
            
            try {
                const response = await fetch('process-booking.php', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                hideLoading();
                
                if (result.success) {
                    if (result.show_success_modal) {
                        showSuccessModal(
                            result.success_title || 'Success!',
                            result.success_details || result.message,
                            () => {
                                window.location.href = result.redirect_url;
                            }
                        );
                    } else {
                        showSuccessModal('🎉 Booking Created Successfully!', 'Your booking has been created. Proceeding to accommodation selection...', () => {
                            window.location.href = 'accommodation-transport-form-debug.php';  
                        });
                    }
                } else {
                    if (result.show_error_modal) {
                        showErrorModal(
                            result.error_title || 'Error',
                            result.error_details || result.message
                        );
                    } else {
                        showErrorModal('Booking Failed', result.message);
                    }
                }
            } catch (error) {
                hideLoading();
                console.error('Error:', error);
                showErrorModal('Connection Error', 'An error occurred while submitting the booking. Please try again.');
            }
            
            return false;
        }

        // Enhanced message functions
        function showSuccessModal(title, message, callback) {
            const overlay = document.createElement('div');
            overlay.className = 'message-overlay';
            overlay.style.display = 'flex';
            
            overlay.innerHTML = `
                <div class="message-modal">
                    <div class="message-icon success-icon">✅</div>
                    <div class="message-title">${title}</div>
                    <div class="message-details">${message}</div>
                    <button class="message-button" onclick="this.closest('.message-overlay').remove()">Continue</button>
                </div>
            `;
            
            document.body.appendChild(overlay);
            
            if (callback) {
                overlay.querySelector('.message-button').onclick = () => {
                    overlay.remove();
                    callback();
                };
            }
        }

        function showErrorModal(title, message) {
            const overlay = document.createElement('div');
            overlay.className = 'message-overlay';
            overlay.style.display = 'flex';
            
            overlay.innerHTML = `
                <div class="message-modal">
                    <div class="message-icon error-icon">❌</div>
                    <div class="message-title">${title}</div>
                    <div class="message-details">${message}</div>
                    <button class="message-button" onclick="this.closest('.message-overlay').remove()">Try Again</button>
                </div>
            `;
            
            document.body.appendChild(overlay);
        }

        function showLoading() {
            const loading = document.createElement('div');
            loading.className = 'loading-spinner';
            loading.style.display = 'block';
            loading.innerHTML = '<div class="spinner"></div>';
            document.body.appendChild(loading);
        }

        function hideLoading() {
            const loading = document.querySelector('.loading-spinner');
            if (loading) {
                loading.remove();
            }
        }

        // Hamburger menu functionality
        document.querySelector('.hamburger').addEventListener('click', function() {
            const nav = document.querySelector('nav');
            nav.style.display = nav.style.display === 'block' ? 'none' : 'block';
        });
    </script>
</body>   
</html>
