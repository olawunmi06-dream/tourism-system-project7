<?php
// Start session
session_start();

// Include database connection
require_once 'connect.php';

// Check if this is a form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['process_payment'])) {
    // Set content type for JSON response
    header('Content-Type: application/json');
    
    try {
        // Check if user is logged in and has a current booking
        if (!isset($_SESSION['user_id']) || !isset($_SESSION['current_booking'])) {
            throw new Exception('No active booking session found');
        }

        $booking_id = $_SESSION['current_booking']['booking_id'];
        $user_id = $_SESSION['user_id'];

        // Validate required fields
        $required_fields = ['payment_method', 'amount', 'billing_country', 'billing_state', 
                           'billing_address', 'billing_city', 'billing_zip'];

        foreach ($required_fields as $field) {
            if (!isset($_POST[$field]) || empty($_POST[$field])) {
                throw new Exception("Missing required field: $field");
            }
        }

        // Sanitize input data
        $payment_method = sanitizeInput($_POST['payment_method']);
        $amount = round((float)$_POST['amount'], 2); // Ensure proper rounding
        $billing_country = sanitizeInput($_POST['billing_country']);
        $billing_state = sanitizeInput($_POST['billing_state']);
        $billing_address = sanitizeInput($_POST['billing_address']);
        $billing_city = sanitizeInput($_POST['billing_city']);
        $billing_zip = sanitizeInput($_POST['billing_zip']);

        // Credit card specific fields
        $card_holder = '';
        $card_number = '';
        $expiry_date = '';

        if ($payment_method === 'credit_card') {
            $card_holder = sanitizeInput($_POST['card_holder']);
            $card_number = sanitizeInput($_POST['card_number']);
            $expiry_date = sanitizeInput($_POST['expiry_date']);
            
            if (empty($card_holder) || empty($card_number) || empty($expiry_date)) {
                throw new Exception('Credit card details are required');
            }
            
            // Basic card number validation (remove spaces and check length)
            $clean_card_number = str_replace(' ', '', $card_number);
            if (!preg_match('/^\d{13,19}$/', $clean_card_number)) {
                throw new Exception('Invalid card number format');
            }
            
            // Hash the card number for security (in real implementation, use proper encryption)
            $card_number = hash('sha256', $clean_card_number);
        }

        // FIX: Synchronize database total with session before validation
        if (isset($_SESSION['current_booking']['pricing']['grand_total'])) {
            $sessionTotal = round($_SESSION['current_booking']['pricing']['grand_total'], 2);
            
            // Update database to match session
            $syncSql = "UPDATE bookings SET total_price = :session_total WHERE booking_id = :booking_id AND user_id = :user_id";
            $syncStmt = $conn->prepare($syncSql);
            $syncStmt->bindParam(':session_total', $sessionTotal);
            $syncStmt->bindParam(':booking_id', $booking_id);
            $syncStmt->bindParam(':user_id', $user_id);
            $syncStmt->execute();
            
            // Log for debugging
            error_log("Synchronized booking total - Booking ID: $booking_id, Session Total: $sessionTotal, Payment Amount: $amount");
        }

        // Validate amount matches booking
        $sql = "SELECT total_price FROM bookings WHERE booking_id = :booking_id AND user_id = :user_id";
        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':booking_id', $booking_id);
        $stmt->bindParam(':user_id', $user_id);
        $stmt->execute();

        $booking = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$booking) {
            throw new Exception('Booking not found');
        }

        // Enhanced validation with better error reporting
        $bookingTotal = round($booking['total_price'], 2);
        $difference = abs($bookingTotal - $amount);
        
        if ($difference > 0.01) {
            // Log detailed error information
            error_log("Payment validation failed - Booking ID: $booking_id, DB Total: $bookingTotal, Payment Amount: $amount, Difference: $difference");
            
            throw new Exception(
                "Payment amount ($" . number_format($amount, 2) . 
                ") does not match booking total ($" . number_format($bookingTotal, 2) . 
                "). Please refresh the page and try again."
            );
        }

        // Begin transaction
        $conn->beginTransaction();

        // Insert payment record
        $sql = "INSERT INTO payments (
                    booking_id, amount, payment_method, payment_status,
                    card_holder, card_number, expiry_date,
                    billing_country, billing_state, billing_address,
                    billing_city, billing_zip
                ) VALUES (
                    :booking_id, :amount, :payment_method, :payment_status,
                    :card_holder, :card_number, :expiry_date,
                    :billing_country, :billing_state, :billing_address,
                    :billing_city, :billing_zip
                )";

        // Determine payment status based on method
        $payment_status = 'pending';
        if ($payment_method === 'credit_card') {
            // In a real implementation, you would integrate with a payment processor here
            // For demo purposes, we'll simulate successful payment
            $payment_status = 'completed';
        } elseif ($payment_method === 'bank_transfer') {
            $payment_status = 'pending'; // Requires manual verification
        }

        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':booking_id', $booking_id);
        $stmt->bindParam(':amount', $amount);
        $stmt->bindParam(':payment_method', $payment_method);
        $stmt->bindParam(':payment_status', $payment_status);
        $stmt->bindParam(':card_holder', $card_holder);
        $stmt->bindParam(':card_number', $card_number);
        $stmt->bindParam(':expiry_date', $expiry_date);
        $stmt->bindParam(':billing_country', $billing_country);
        $stmt->bindParam(':billing_state', $billing_state);
        $stmt->bindParam(':billing_address', $billing_address);
        $stmt->bindParam(':billing_city', $billing_city);
        $stmt->bindParam(':billing_zip', $billing_zip);

        if (!$stmt->execute()) {
            throw new Exception('Failed to process payment');
        }

        $payment_id = $conn->lastInsertId();

        // Update booking status based on payment status
        $booking_status = ($payment_status === 'completed') ? 'confirmed' : 'pending';

        $sql = "UPDATE bookings SET booking_status = :booking_status WHERE booking_id = :booking_id";
        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':booking_status', $booking_status);
        $stmt->bindParam(':booking_id', $booking_id);

        if (!$stmt->execute()) {
            throw new Exception('Failed to update booking status');
        }

        // Store payment confirmation data in session
        $_SESSION['payment_confirmation'] = [
            'payment_id' => $payment_id,
            'booking_id' => $booking_id,
            'amount' => $amount,
            'payment_method' => $payment_method,
            'payment_status' => $payment_status,
            'booking_status' => $booking_status
        ];

        // Commit transaction
        $conn->commit();

        // Return success response
        echo json_encode([
            'success' => true,
            'message' => 'Payment processed successfully',
            'redirect_url' => 'booking-confirmation.php'
        ]);
        exit();

    } catch (Exception $e) {
        // Rollback transaction if it was started
        if ($conn->inTransaction()) {
            $conn->rollback();
        }
        
        // Log error
        error_log("Payment error: " . $e->getMessage());
        
        // Return error response
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
        exit();
    }
}

// If not a form submission, continue with form display
// Check if user is logged in and has a current booking
if (!isset($_SESSION['user_id']) || !isset($_SESSION['current_booking'])) {
    header('Location: booking-form.php');
    exit();
}

$booking_data = $_SESSION['current_booking'];
$pricing = $booking_data['pricing'] ?? [];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Secure Payment - EXPLORE AND MORE</title>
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
        .payment-container {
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
                url('https://images.unsplash.com/photo-1556742049-0cfed4f6a45d?ixlib=rb-4.0.3&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D&auto=format&fit=crop&w=1920&q=80');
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

        /* Payment Content - Split Layout like register.php */
        .payment-content {
            max-width: 1400px;
            width: 100%;
            display: flex;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            position: relative;
            z-index: 2;
            min-height: 800px;
        }

        /* Left Side - Payment Security Image */
        .payment-image {
            flex: 1;
            background: linear-gradient(
                135deg,
                rgba(0, 102, 204, 0.85),
                rgba(40, 167, 69, 0.85)
            ),
            url('https://images.unsplash.com/photo-1563013544-824ae1b704d3?ixlib=rb-4.0.3&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D&auto=format&fit=crop&w=1000&q=80');
            background-size: cover;
            background-position: center;
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 800px;
        }

        .payment-image-content {
            color: var(--text-light);
            text-align: center;
            padding: 40px;
            max-width: 90%;
            position: relative;
            z-index: 2;
        }

        .payment-image-content h2 {
            font-size: 2.5rem;
            margin-bottom: 20px;
            font-weight: 700;
            text-shadow: 2px 2px 8px rgba(0, 0, 0, 0.3);
        }

        .payment-image-content p {
            font-size: 1.2rem;
            margin-bottom: 30px;
            line-height: 1.6;
            text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.3);
        }

        .payment-image-content .features {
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

        /* Right Side - Payment Form */
        .payment-form-container {
            flex: 1.2;
            padding: 40px;
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            position: relative;
            overflow-y: auto;
            max-height: 800px;
        }

        .payment-form-container::before {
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

        .payment-header {
            text-align: center;
            margin-bottom: 30px;
            position: relative;
        }

        .payment-header::after {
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

        .payment-header h1 {
            font-size: 2.2rem;
            background: linear-gradient(135deg, var(--primary-blue), var(--primary-blue-dark));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 10px;
            font-weight: 700;
            letter-spacing: -0.5px;
        }

        .payment-header p {
            color: #64748b;
            font-size: 1rem;
            font-weight: 400;
        }

        /* Payment Sections */
        .payment-section {
            margin-bottom: 30px;
            padding: 25px;
            background: linear-gradient(135deg, rgba(248, 250, 252, 0.8), rgba(241, 245, 249, 0.8));
            border-radius: 15px;
            border: 1px solid rgba(0, 102, 204, 0.1);
            position: relative;
            overflow: hidden;
        }

        .payment-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-gold));
        }

        .payment-section h2 {
            color: var(--primary-blue);
            margin-bottom: 20px;
            font-size: 1.4rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .payment-section h2 i {
            color: var(--accent-gold);
            font-size: 1.2rem;
        }

        /* Order Summary */
        .order-summary {
            background: linear-gradient(135deg, rgba(248, 250, 252, 0.9), rgba(241, 245, 249, 0.9));
            padding: 25px;
            border-radius: 15px;
            border: 1px solid rgba(0, 102, 204, 0.1);
            box-shadow: 0 8px 25px rgba(0, 102, 204, 0.1);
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

        .summary-item span:first-child {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .summary-item i {
            color: var(--accent-gold);
            width: 16px;
        }

        /* Payment Methods */
        .payment-methods {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }

        .payment-method {
            border: 2px solid #e2e8f0;
            border-radius: 15px;
            padding: 20px 15px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            position: relative;
            overflow: hidden;
        }

        .payment-method::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(0, 102, 204, 0.05), transparent);
            transition: left 0.6s ease;
        }

        .payment-method:hover::before {
            left: 100%;
        }

        .payment-method:hover {
            border-color: var(--primary-blue);
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(0, 102, 204, 0.15);
        }

        .payment-method.selected {
            border-color: var(--primary-blue);
            background: linear-gradient(135deg, rgba(0, 102, 204, 0.1), rgba(0, 102, 204, 0.05));
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 102, 204, 0.2);
        }

        .payment-method i {
            font-size: 2rem;
            color: var(--primary-blue);
            margin-bottom: 10px;
            display: block;
        }

        .payment-method h3 {
            margin-bottom: 8px;
            color: var(--primary-blue);
            font-size: 1rem;
            font-weight: 600;
        }

        .card-icons {
            display: flex;
            gap: 8px;
            justify-content: center;
            margin-top: 10px;
        }

        .card-icons i {
            font-size: 1.2rem;
            color: #64748b;
        }

        /* Form Elements */
        .form-group {
            margin-bottom: 20px;
            position: relative;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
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
        .form-group select {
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
        .form-group select:focus {
            border-color: var(--primary-blue);
            background: #ffffff;
            outline: none;
            box-shadow: 
                0 0 0 4px rgba(0, 102, 204, 0.1),
                0 8px 25px rgba(0, 102, 204, 0.15);
            transform: translateY(-2px);
        }

        .form-group input[readonly] {
            background: linear-gradient(135deg, #f1f5f9, #e2e8f0);
            color: #64748b;
            cursor: not-allowed;
        }

        /* Secure Badge */
        .secure-badge {
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 25px 0;
            padding: 15px;
            background: linear-gradient(135deg, rgba(40, 167, 69, 0.1), rgba(40, 167, 69, 0.05));
            border-radius: 12px;
            border: 1px solid rgba(40, 167, 69, 0.2);
            color: #28a745;
            font-weight: 600;
        }

        .secure-badge i {
            color: #28a745;
            margin-right: 10px;
            font-size: 1.2rem;
        }

        /* Payment Actions */
        .payment-actions {
            margin-top: 30px;
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding-top: 20px;
            border-top: 1px solid rgba(0, 102, 204, 0.1);
        }

        .payment-actions .btn {
            flex: 1;
            padding: 18px 25px;
            font-size: 1.05rem;
            font-weight: 600;
            border-radius: 12px;
            text-align: center;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            max-width: 250px;
        }

        .btn-back {
            background: linear-gradient(135deg, #6c757d, #5a6268);
            color: white;
            text-decoration: none;
        }

        .btn-back:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(108, 117, 125, 0.3);
        }

        .btn-payment {
            background: linear-gradient(135deg, var(--success-color) 0%, #1e7e34 50%, var(--success-color) 100%);
            background-size: 200% 100%;
            color: var(--text-light);
            border: none;
            cursor: pointer;
            position: relative;
            overflow: hidden;
            box-shadow: 0 8px 25px rgba(40, 167, 69, 0.3);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .btn-payment::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s ease;
        }

        .btn-payment:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(40, 167, 69, 0.4);
            background-position: 100% 0;
        }

        .btn-payment:hover::before {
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
            backdrop-filter: blur(10px);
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
        @media (max-width: 1200px) {
            .payment-content {
                max-width: 1000px;
            }
            
            .payment-form-container {
                flex: 1.3;
            }
        }

        @media (max-width: 992px) {
            .payment-content {
                flex-direction: column;
                margin: 20px;
                max-width: 700px;
            }

            .payment-image {
                min-height: 300px;
            }

            .payment-image-content h2 {
                font-size: 2rem;
            }

            .payment-form-container {
                padding: 30px;
                max-height: none;
            }

            .payment-methods {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
                gap: 0;
            }

            .payment-container {
                padding: 100px 15px 15px;
            }

            .payment-content {
                margin: 10px;
            }

            .payment-image {
                min-height: 250px;
            }

            .payment-image-content {
                padding: 30px 20px;
            }

            .payment-image-content h2 {
                font-size: 1.8rem;
            }

            .payment-form-container {
                padding: 25px 20px;
            }

            .payment-header h1 {
                font-size: 1.8rem;
            }

            .payment-actions {
                flex-direction: column;
            }

            .payment-actions .btn {
                max-width: none;
            }

            .payment-methods {
                grid-template-columns: 1fr;
                gap: 10px;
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
            .payment-image-content h2 {
                font-size: 1.6rem;
            }

            .payment-image-content p {
                font-size: 1rem;
            }

            .payment-form-container {
                padding: 20px 15px;
            }

            .form-group input,
            .form-group select {
                padding: 12px 16px;
            }

            .payment-actions .btn {
                padding: 15px 20px;
                font-size: 1rem;
            }

            .payment-header h1 {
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

            .payment-section {
                padding: 20px 15px;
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
    <div class="payment-container">
        <!-- Tourism Background -->
        <div class="parallax-bg"></div>
        
        <!-- Floating Elements -->
        <div class="floating-elements">
            <div class="floating-element" style="width: 80px; height: 80px; top: 15%; left: 10%;"></div>
            <div class="floating-element" style="width: 120px; height: 120px; top: 70%; left: 85%;"></div>
            <div class="floating-element" style="width: 60px; height: 60px; top: 25%; left: 80%;"></div>
            <div class="floating-element" style="width: 100px; height: 100px; top: 60%; left: 15%;"></div>
        </div>

        <div class="payment-content">
            <!-- Payment Security Image Side -->
            <div class="payment-image">
                <div class="payment-image-content">
                    <h2>Secure <span style="color: var(--accent-gold);">Payment</span> Gateway</h2>
                    <p>Complete your booking with confidence using our secure, encrypted payment system trusted by thousands of travelers worldwide.</p>
                    
                    <div class="features">
                        <div class="feature-item">
                            <i class="fas fa-shield-alt"></i>
                            <span>256-bit SSL encryption</span>
                        </div>
                        <div class="feature-item">
                            <i class="fas fa-lock"></i>
                            <span>PCI DSS compliant</span>
                        </div>
                        <div class="feature-item">
                            <i class="fas fa-credit-card"></i>
                            <span>Multiple payment options</span>
                        </div>
                        <div class="feature-item">
                            <i class="fas fa-undo"></i>
                            <span>100% refund guarantee</span>
                        </div>
                        <div class="feature-item">
                            <i class="fas fa-headset"></i>
                            <span>24/7 payment support</span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Payment Form Side -->
            <div class="payment-form-container">
                <div class="payment-header">
                    <h1>Secure Payment</h1>
                    <p>Complete your booking by making a secure payment</p>
                </div>
                
                <form id="paymentForm" method="POST" onsubmit="return handleFormSubmit(event)">
                    <input type="hidden" name="process_payment" value="1">
                    
                    <!-- Order Summary Section -->
                    <div class="payment-section">
                        <h2><i class="fas fa-receipt"></i> Order Summary</h2>
                        
                        <div class="order-summary">
                            <div class="summary-item">
                                <span><i class="fas fa-route"></i> Tour Package:</span>
                                <span><?php echo htmlspecialchars($booking_data['tour_name'] ?? 'N/A'); ?></span>
                            </div>
                            <div class="summary-item">
                                <span><i class="fas fa-map-marker-alt"></i> Destination:</span>
                                <span><?php echo htmlspecialchars($booking_data['destination'] ?? 'N/A'); ?></span>
                            </div>
                            <div class="summary-item">
                                <span><i class="fas fa-calendar-alt"></i> Travel Date:</span>
                                <span><?php echo htmlspecialchars($booking_data['travel_date'] ?? 'N/A'); ?></span>
                            </div>
                            <div class="summary-item">
                                <span><i class="fas fa-users"></i> Number of Travelers:</span>
                                <span><?php echo htmlspecialchars($booking_data['num_travelers'] ?? 'N/A'); ?></span>
                            </div>
                            
                            <?php if (isset($booking_data['accommodation'])): ?>
                            <div class="summary-item">
                                <span><i class="fas fa-bed"></i> Accommodation:</span>
                                <span><?php echo htmlspecialchars($booking_data['accommodation']['name']); ?> (<?php echo $booking_data['accommodation']['nights']; ?> nights)</span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($booking_data['transport'])): ?>
                            <div class="summary-item">
                                <span><i class="fas fa-plane"></i> Transport:</span>
                                <span><?php echo htmlspecialchars(ucfirst($booking_data['transport']['type'])); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <div class="summary-item">
                                <span><i class="fas fa-tag"></i> Tour Package Price:</span>
                                <span>$<?php echo number_format($pricing['tour_total'] ?? 0, 2); ?></span>
                            </div>
                            
                            <?php if (isset($pricing['accommodation_total']) && $pricing['accommodation_total'] > 0): ?>
                            <div class="summary-item">
                                <span><i class="fas fa-hotel"></i> Accommodation Price:</span>
                                <span>$<?php echo number_format($pricing['accommodation_total'], 2); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($pricing['transport_total']) && $pricing['transport_total'] > 0): ?>
                            <div class="summary-item">
                                <span><i class="fas fa-car"></i> Transport Price:</span>
                                <span>$<?php echo number_format($pricing['transport_total'], 2); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <div class="summary-item">
                                <span><i class="fas fa-percentage"></i> Taxes & Fees:</span>
                                <span>$<?php echo number_format($pricing['taxes'] ?? 0, 2); ?></span>
                            </div>
                            <div class="summary-item">
                                <span><i class="fas fa-dollar-sign"></i> Total Amount:</span>
                                <span>$<?php echo number_format($pricing['grand_total'] ?? 0, 2); ?></span>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Payment Method Section -->
                    <div class="payment-section">
                        <h2><i class="fas fa-credit-card"></i> Payment Method</h2>
                        
                        <div class="payment-methods">
                            <div class="payment-method selected" onclick="selectPaymentMethod(this, 'credit_card')">
                                <i class="fas fa-credit-card"></i>
                                <h3>Credit Card</h3>
                                <div class="card-icons">
                                    <i class="fab fa-cc-visa"></i>
                                    <i class="fab fa-cc-mastercard"></i>
                                    <i class="fab fa-cc-amex"></i>
                                </div>
                            </div>
                            
                            <div class="payment-method" onclick="selectPaymentMethod(this, 'paypal')">
                                <i class="fab fa-paypal"></i>
                                <h3>PayPal</h3>
                            </div>
                            
                            <div class="payment-method" onclick="selectPaymentMethod(this, 'bank_transfer')">
                                <i class="fas fa-university"></i>
                                <h3>Bank Transfer</h3>
                            </div>
                        </div>
                        
                        <input type="hidden" id="payment_method" name="payment_method" value="credit_card">
                        <input type="hidden" name="booking_id" value="<?php echo $booking_data['booking_id']; ?>">
                        <input type="hidden" name="amount" value="<?php echo $pricing['grand_total'] ?? 0; ?>">
                    </div>
                    
                    <!-- Credit Card Details -->
                    <div id="credit_card_details" class="payment-section">
                        <h2><i class="fas fa-credit-card"></i> Card Details</h2>
                        
                        <div class="form-group">
                            <label for="card_holder">Cardholder Name*</label>
                            <input type="text" id="card_holder" name="card_holder" required placeholder="Name as it appears on your card">
                        </div>
                        
                        <div class="form-group">
                            <label for="card_number">Card Number*</label>
                            <input type="text" id="card_number" name="card_number" required placeholder="XXXX XXXX XXXX XXXX" maxlength="19">
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="expiry_date">Expiry Date*</label>
                                <input type="text" id="expiry_date" name="expiry_date" required placeholder="MM/YY" maxlength="5">
                            </div>
                            
                            <div class="form-group">
                                <label for="cvv">CVV*</label>
                                <input type="text" id="cvv" name="cvv" required placeholder="XXX" maxlength="4">
                            </div>
                        </div>
                    </div>
                    
                    <!-- PayPal Details -->
                    <div id="paypal_details" class="payment-section" style="display: none;">
                        <h2><i class="fab fa-paypal"></i> PayPal</h2>
                        <p style="text-align: center; color: #64748b; font-size: 1.1rem; padding: 20px;">
                            <i class="fab fa-paypal" style="font-size: 2rem; color: #0070ba; margin-bottom: 15px; display: block;"></i>
                            You will be redirected to PayPal to complete your payment securely.
                        </p>
                    </div>
                    
                    <!-- Bank Transfer Details -->
                    <div id="bank_transfer_details" class="payment-section" style="display: none;">
                        <h2><i class="fas fa-university"></i> Bank Transfer Details</h2>
                        
                        <p style="margin-bottom: 20px; color: #64748b;">Please use the following details to make your bank transfer:</p>
                        
                        <div class="form-group">
                            <label>Bank Name</label>
                            <input type="text" value="Global Bank" readonly>
                        </div>
                        
                        <div class="form-group">
                            <label>Account Name</label>
                            <input type="text" value="EXPLORE AND MORE Ltd" readonly>
                        </div>
                        
                        <div class="form-group">
                            <label>Account Number</label>
                            <input type="text" value="1234567890" readonly>
                        </div>
                        
                        <div class="form-group">
                            <label>SWIFT/BIC Code</label>
                            <input type="text" value="GLBANKXXX" readonly>
                        </div>
                        
                        <div class="form-group">
                            <label>Reference</label>
                            <input type="text" value="BOOKING-<?php echo $booking_data['booking_id']; ?>" readonly>
                        </div>
                        
                        <p style="margin-top: 20px; padding: 15px; background: rgba(255, 193, 7, 0.1); border-radius: 8px; color: #856404; border-left: 4px solid #ffc107;">
                            <i class="fas fa-info-circle" style="margin-right: 8px;"></i>
                            Please include your booking reference in the transfer details. Your booking will be confirmed once payment is received.
                        </p>
                    </div>
                    
                    <!-- Billing Address -->
                    <div class="payment-section">
                        <h2><i class="fas fa-map-marker-alt"></i> Billing Address</h2>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="billing_country">Country*</label>
                                <select id="billing_country" name="billing_country" required>
                                    <option value="">Select Country</option>
                                    <option value="US">United States</option>
                                    <option value="UK">United Kingdom</option>
                                    <option value="CA">Canada</option>
                                    <option value="AU">Australia</option>
                                    <option value="FR">France</option>
                                    <option value="DE">Germany</option>
                                    <option value="JP">Japan</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label for="billing_state">State/Province*</label>
                                <input type="text" id="billing_state" name="billing_state" required>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="billing_address">Address*</label>
                            <input type="text" id="billing_address" name="billing_address" required>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="billing_city">City*</label>
                                <input type="text" id="billing_city" name="billing_city" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="billing_zip">Zip/Postal Code*</label>
                                <input type="text" id="billing_zip" name="billing_zip" required>
                            </div>
                        </div>
                    </div>
                    
                    <div class="secure-badge">
                        <i class="fas fa-lock"></i>
                        <span>Your payment information is secure. We use encryption to protect your personal data.</span>
                    </div>
                    
                    <div class="payment-actions">
                        <a href="accommodation-transport-form-debug.php" class="btn btn-back">
                            <i class="fas fa-arrow-left"></i> Back to Accommodation
                        </a>
                        <button type="submit" class="btn btn-payment">
                            <i class="fas fa-lock"></i> Complete Payment
                        </button>
                    </div>
                </form>  
            </div>
        </div>
    </div>
  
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
            const inputs = document.querySelectorAll('input, select');
            inputs.forEach(input => {
                input.addEventListener('focus', function() {
                    this.parentElement.style.transform = 'translateY(-2px)';
                });
                
                input.addEventListener('blur', function() {
                    this.parentElement.style.transform = 'translateY(0)';
                });
            });
        });

        function selectPaymentMethod(element, method) {
            // Remove selected class from all methods
            const methods = document.querySelectorAll('.payment-methods .payment-method');
            methods.forEach(method => {
                method.classList.remove('selected');
            });
            
            // Add selected class to clicked method
            element.classList.add('selected');
            
            // Update hidden input value
            document.getElementById('payment_method').value = method;
            
            // Show/hide relevant details sections
            document.getElementById('credit_card_details').style.display = (method === 'credit_card') ? 'block' : 'none';
            document.getElementById('paypal_details').style.display = (method === 'paypal') ? 'block' : 'none';
            document.getElementById('bank_transfer_details').style.display = (method === 'bank_transfer') ? 'block' : 'none';
        }
        
        // Format credit card number with spaces
        document.getElementById('card_number').addEventListener('input', function(e) {
            let value = e.target.value.replace(/\s+/g, '').replace(/[^0-9]/gi, '');
            let formattedValue = '';
            
            for (let i = 0; i < value.length; i++) {
                if (i > 0 && i % 4 === 0) {
                    formattedValue += ' ';
                }
                formattedValue += value[i];
            }
            
            e.target.value = formattedValue;
        });
        
        // Format expiry date with slash
        document.getElementById('expiry_date').addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            
            if (value.length > 2) {
                value = value.substring(0, 2) + '/' + value.substring(2, 4);
            }
            
            e.target.value = value;
        });
        
        // Validate CVV to be numbers only
        document.getElementById('cvv').addEventListener('input', function(e) {
            e.target.value = e.target.value.replace(/\D/g, '');
        });

        // Form submission handler
        async function handleFormSubmit(event) {
            event.preventDefault();
            
            // Validate payment method specific fields
            const paymentMethod = document.getElementById('payment_method').value;
            
            if (paymentMethod === 'credit_card') {
                const cardHolder = document.getElementById('card_holder').value;
                const cardNumber = document.getElementById('card_number').value;
                const expiryDate = document.getElementById('expiry_date').value;
                const cvv = document.getElementById('cvv').value;
                
                if (!cardHolder || !cardNumber || !expiryDate || !cvv) {
                    showErrorModal('Missing Information', 'Please fill in all credit card details');
                    return false;
                }
                
                // Basic card validation
                const cleanCardNumber = cardNumber.replace(/\s/g, '');
                if (cleanCardNumber.length < 13 || cleanCardNumber.length > 19) {
                    showErrorModal('Invalid Card', 'Please enter a valid card number');
                    return false;
                }
                
                // Expiry date validation
                if (!/^\d{2}\/\d{2}$/.test(expiryDate)) {
                    showErrorModal('Invalid Expiry', 'Please enter a valid expiry date (MM/YY)');
                    return false;
                }
                
                // CVV validation
                if (cvv.length < 3 || cvv.length > 4) {
                    showErrorModal('Invalid CVV', 'Please enter a valid CVV code');
                    return false;
                }
            }
            
            // Validate billing address
            const billingCountry = document.getElementById('billing_country').value;
            const billingState = document.getElementById('billing_state').value;
            const billingAddress = document.getElementById('billing_address').value;
            const billingCity = document.getElementById('billing_city').value;
            const billingZip = document.getElementById('billing_zip').value;
            
            if (!billingCountry || !billingState || !billingAddress || !billingCity || !billingZip) {
                showErrorModal('Missing Information', 'Please fill in all billing address fields');
                return false;
            }
            
            showLoading();
            
            const form = event.target;
            const formData = new FormData(form);
            
            try {
                const response = await fetch('payment-form.php', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                hideLoading();
                
                if (result.success) {
                    showSuccessModal(
                        '💳 Payment Successful!',
                        'Your payment has been processed successfully. You will be redirected to your booking confirmation.',
                        () => {
                            window.location.href = result.redirect_url;
                        }
                    );
                } else {
                    showErrorModal('Payment Failed', result.message);
                }
            } catch (error) {
                hideLoading();
                console.error('Error:', error);
                showErrorModal('Connection Error', 'An error occurred while processing your payment. Please try again.');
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
