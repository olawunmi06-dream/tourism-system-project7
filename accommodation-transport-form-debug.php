<?php
// Start session if not already started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Include database connection
require_once 'connect.php';

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Check if this is a form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['process_accommodation_transport'])) {
    // Set content type for JSON response
    header('Content-Type: application/json');
    
    try {
        // Debug: Log all POST data
        error_log("=== FORM SUBMISSION DEBUG ===");
        error_log("POST data: " . print_r($_POST, true));
        error_log("SESSION data: " . print_r($_SESSION, true));
        
        // Check if user is logged in and has a current booking
        if (!isset($_SESSION['user_id'])) {
            error_log("ERROR: No user_id in session");
            throw new Exception('User not logged in');
        }
        
        if (!isset($_SESSION['current_booking'])) {
            error_log("ERROR: No current_booking in session");
            throw new Exception('No active booking session found');
        }

        $booking_id = $_SESSION['current_booking']['booking_id'];
        $user_id = $_SESSION['user_id'];
        
        error_log("Booking ID: $booking_id, User ID: $user_id");

        // Validate required fields
        $required_fields = ['destination', 'accommodation_id', 'check_in_date', 'check_out_date', 
                           'num_adults', 'room_type', 'num_rooms'];
        
        $missing_fields = [];
        foreach ($required_fields as $field) {
            if (!isset($_POST[$field]) || empty($_POST[$field])) {
                $missing_fields[] = $field;
            }
        }
        
        if (!empty($missing_fields)) {
            error_log("Missing required fields: " . implode(', ', $missing_fields));
            throw new Exception("Missing required fields: " . implode(', ', $missing_fields));
        }

        // Sanitize and validate input data
        $destination_id = (int)$_POST['destination'];
        $accommodation_id = (int)$_POST['accommodation_id'];
        $check_in_date = sanitizeInput($_POST['check_in_date']);
        $check_out_date = sanitizeInput($_POST['check_out_date']);
        $num_adults = (int)$_POST['num_adults'];
        $num_children = (int)($_POST['num_children'] ?? 0);
        $room_type = sanitizeInput($_POST['room_type']);
        $num_rooms = (int)$_POST['num_rooms'];
        
        error_log("Parsed data - Destination: $destination_id, Accommodation: $accommodation_id, Check-in: $check_in_date, Check-out: $check_out_date");
        
        // Transport data (optional)
        $transport_id = !empty($_POST['transport_id']) ? (int)$_POST['transport_id'] : null;
        $departure_location = sanitizeInput($_POST['departure_location'] ?? '');
        $arrival_location = sanitizeInput($_POST['arrival_location'] ?? '');
        $departure_date = sanitizeInput($_POST['departure_date'] ?? '');
        $return_date = sanitizeInput($_POST['return_date'] ?? '');
        $num_passengers = (int)($_POST['num_passengers'] ?? $num_adults + $num_children);
        $travel_class = sanitizeInput($_POST['travel_class'] ?? 'economy');

        error_log("Transport data - ID: $transport_id, Passengers: $num_passengers, Class: $travel_class");

        // Validate dates
        $check_in = new DateTime($check_in_date);
        $check_out = new DateTime($check_out_date);
        $today = new DateTime();
        
        if ($check_in <= $today) {
            error_log("ERROR: Check-in date is not in the future");
            throw new Exception('Check-in date must be in the future');
        }
        
        if ($check_out <= $check_in) {
            error_log("ERROR: Check-out date is not after check-in date");
            throw new Exception('Check-out date must be after check-in date');
        }

        // Calculate nights
        $nights = $check_in->diff($check_out)->days;
        error_log("Calculated nights: $nights");

        // Get accommodation details and calculate price
        $sql = "SELECT * FROM accommodations WHERE accommodation_id = :accommodation_id";
        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':accommodation_id', $accommodation_id);
        $stmt->execute();
        
        $accommodation = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$accommodation) {
            error_log("ERROR: Accommodation not found for ID: $accommodation_id");
            throw new Exception('Accommodation not found');
        }
        
        error_log("Accommodation found: " . print_r($accommodation, true));

        // Calculate accommodation cost
        $accommodation_total = $accommodation['price_per_night'] * $nights * $num_rooms;
        error_log("Accommodation calculation: {$accommodation['price_per_night']} * $nights * $num_rooms = $accommodation_total");

        // Get transport details and calculate price (if selected)
        $transport_total = 0;
        $transport = null;
        
        if ($transport_id) {
            $sql = "SELECT * FROM transport WHERE transport_id = :transport_id";
            $stmt = $conn->prepare($sql);
            $stmt->bindParam(':transport_id', $transport_id);
            $stmt->execute();
            
            $transport = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($transport) {
                error_log("Transport found: " . print_r($transport, true));
                
                // Calculate transport cost based on passengers and class
                $class_multiplier = 1;
                if ($travel_class === 'business') $class_multiplier = 2;
                if ($travel_class === 'first') $class_multiplier = 3;
                
                $transport_total = $transport['price'] * $num_passengers * $class_multiplier;
                error_log("Transport calculation: {$transport['price']} * $num_passengers * $class_multiplier = $transport_total");
            } else {
                error_log("WARNING: Transport not found for ID: $transport_id");
            }
        } else {
            error_log("No transport selected");
        }

        // Get the original tour price from session
        $tour_total = $_SESSION['current_booking']['tour_price'] ?? 0;
        error_log("Tour total from session: $tour_total");
        
        // Calculate totals
        $subtotal = $accommodation_total + $transport_total;
        $taxes = $subtotal * 0.1; // 10% tax
        $grand_total = $tour_total + $subtotal + $taxes; // Include tour price

        error_log("Final calculations - Subtotal: $subtotal, Taxes: $taxes, Grand Total: $grand_total");

        // Begin transaction
        $conn->beginTransaction();
        error_log("Transaction started");

        // Update booking with complete calculated total
        $sql = "UPDATE bookings SET 
                    accommodation_id = :accommodation_id,
                    transport_id = :transport_id,
                    total_price = :grand_total
                WHERE booking_id = :booking_id AND user_id = :user_id";
        
        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':accommodation_id', $accommodation_id);
        $stmt->bindParam(':transport_id', $transport_id);
        $stmt->bindParam(':grand_total', $grand_total);
        $stmt->bindParam(':booking_id', $booking_id);
        $stmt->bindParam(':user_id', $user_id);
        
        $update_result = $stmt->execute();
        error_log("Database update result: " . ($update_result ? 'SUCCESS' : 'FAILED'));
        
        if (!$update_result) {
            $error_info = $stmt->errorInfo();
            error_log("Database update error: " . print_r($error_info, true));
            throw new Exception('Failed to update booking: ' . $error_info[2]);
        }

        // Store accommodation and transport data in session
        $_SESSION['current_booking']['accommodation'] = [
            'id' => $accommodation_id,
            'name' => $accommodation['name'],
            'address' => $accommodation['address'],
            'type' => $accommodation['type'],
            'check_in' => $check_in_date,
            'check_out' => $check_out_date,
            'nights' => $nights,
            'adults' => $num_adults,
            'children' => $num_children,
            'room_type' => $room_type,
            'rooms' => $num_rooms,
            'price_per_night' => $accommodation['price_per_night'],
            'total' => $accommodation_total
        ];

        if ($transport) {
            $_SESSION['current_booking']['transport'] = [
                'id' => $transport_id,
                'type' => $transport['type'],
                'departure_location' => $transport['departure_location'],
                'arrival_location' => $transport['arrival_location'],
                'departure_date' => $departure_date,
                'return_date' => $return_date,
                'passengers' => $num_passengers,
                'travel_class' => $travel_class,
                'price' => $transport['price'],
                'total' => $transport_total
            ];
        }

        // Store correct pricing information
        $_SESSION['current_booking']['pricing'] = [
            'tour_total' => $tour_total,
            'accommodation_total' => $accommodation_total,
            'transport_total' => $transport_total,
            'subtotal' => $subtotal,
            'taxes' => $taxes,
            'grand_total' => $grand_total
        ];

        error_log("Session data updated successfully");

        // Commit transaction
        $conn->commit();
        error_log("Transaction committed successfully");

        // Return success response
        $response = [
            'success' => true,
            'message' => 'Accommodation and transport details saved successfully',
            'redirect_url' => 'payment-form.php',
            'debug' => [
                'tour_total' => $tour_total,
                'accommodation_total' => $accommodation_total,
                'transport_total' => $transport_total,
                'grand_total' => $grand_total,
                'booking_id' => $booking_id,
                'user_id' => $user_id
            ]
        ];
        
        error_log("Sending success response: " . json_encode($response));
        echo json_encode($response);
        exit();

    } catch (Exception $e) {
        // Rollback transaction if it was started
        if ($conn->inTransaction()) {
            $conn->rollback();
            error_log("Transaction rolled back");
        }
        
        // Log error
        error_log("EXCEPTION: " . $e->getMessage());
        error_log("Stack trace: " . $e->getTraceAsString());
        
        // Return error response
        $error_response = [
            'success' => false,
            'message' => $e->getMessage(),
            'debug' => [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]
        ];
        
        error_log("Sending error response: " . json_encode($error_response));
        echo json_encode($error_response);
        exit();
    }
}

// If not a form submission, continue with form display
// Check if user has an active booking
if (!isset($_SESSION['user_id']) || !isset($_SESSION['current_booking'])) {
    error_log("Redirecting to booking form - User ID: " . (isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 'NOT SET') . ", Current booking: " . (isset($_SESSION['current_booking']) ? 'SET' : 'NOT SET'));
    header('Location: booking-form.php');
    exit();
}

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
 * Function to get accommodation options from database
 */
function getAccommodationOptions($conn, $destination_id = null) {
    try {
        $sql = "SELECT 
                    a.accommodation_id,
                    a.name,
                    a.address,
                    a.price_per_night,
                    a.type,
                    a.destination_id,
                    d.destination_name,
                    d.city
                FROM accommodations a
                LEFT JOIN destinations d ON a.destination_id = d.destination_id";
        
        if ($destination_id) {
            $sql .= " WHERE a.destination_id = :destination_id";
        }
        
        $sql .= " ORDER BY a.type, a.price_per_night ASC";
        
        $stmt = $conn->prepare($sql);
        
        if ($destination_id) {
            $stmt->bindParam(':destination_id', $destination_id);
        }
        
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching accommodation options: " . $e->getMessage(), 0);
        return [];
    }
}

/**
 * Function to get transport options from database
 */
function getTransportOptions($conn, $destination_city = null, $accommodation_address = null) {
    try {
        $sql = "SELECT 
                    transport_id,
                    type,
                    departure_location,
                    arrival_location,
                    departure_time,
                    arrival_time,
                    price
                FROM transport";
        
        $conditions = [];
        $params = [];
        
        if ($destination_city) {
            $conditions[] = "(departure_location LIKE :destination_city OR arrival_location LIKE :destination_city)";
            $params[':destination_city'] = "%$destination_city%";
        }
        
        if ($accommodation_address) {
            $conditions[] = "(departure_location LIKE :accommodation_address OR arrival_location LIKE :accommodation_address)";
            $params[':accommodation_address'] = "%$accommodation_address%";
        }
        
        if (!empty($conditions)) {
            $sql .= " WHERE " . implode(" OR ", $conditions);
        }
        
        $sql .= " ORDER BY type, price ASC";
        
        $stmt = $conn->prepare($sql);
        
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching transport options: " . $e->getMessage(), 0);
        return [];
    }
}

// Get data from database
$destinations = getDestinations($conn);
$accommodationOptions = getAccommodationOptions($conn);
$transportOptions = getTransportOptions($conn);

error_log("Page load - Destinations: " . count($destinations) . ", Accommodations: " . count($accommodationOptions) . ", Transport: " . count($transportOptions));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accommodation & Transport - EXPLORE AND MORE</title>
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

        /* Debug Toggle */
        .debug-toggle {
            position: fixed;
            top: 100px;
            right: 20px;
            background: rgba(102, 102, 102, 0.9);
            color: white;
            padding: 8px 15px;
            border: none;
            border-radius: 20px;
            cursor: pointer;
            font-size: 12px;
            z-index: 1001;
            backdrop-filter: blur(10px);
            transition: all 0.3s ease;
        }

        .debug-toggle:hover {
            background: rgba(102, 102, 102, 1);
            transform: translateY(-2px);
        }

        .debug-info {
            position: fixed;
            top: 140px;
            right: 20px;
            background: rgba(240, 240, 240, 0.95);
            padding: 15px;
            border-radius: 10px;
            font-family: monospace;
            font-size: 11px;
            max-width: 300px;
            z-index: 1001;
            backdrop-filter: blur(10px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
            display: none;
        }

        /* Main Container with Background */
        .accommodation-container {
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
                url('https://images.unsplash.com/photo-1564501049412-61c2a3083791?ixlib=rb-4.0.3&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D&auto=format&fit=crop&w=1920&q=80');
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

        /* Accommodation Content - Split Layout like register.php */
        .accommodation-content {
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

        /* Left Side - Tourism Image */
        .accommodation-image {
            flex: 1;
            background: linear-gradient(
                135deg,
                rgba(0, 102, 204, 0.85),
                rgba(255, 107, 0, 0.85)
            ),
            url('https://images.unsplash.com/photo-1551882547-ff40c63fe5fa?ixlib=rb-4.0.3&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D&auto=format&fit=crop&w=1000&q=80');
            background-size: cover;
            background-position: center;
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 800px;
        }

        .accommodation-image-content {
            color: var(--text-light);
            text-align: center;
            padding: 40px;
            max-width: 90%;
            position: relative;
            z-index: 2;
        }

        .accommodation-image-content h2 {
            font-size: 2.5rem;
            margin-bottom: 20px;
            font-weight: 700;
            text-shadow: 2px 2px 8px rgba(0, 0, 0, 0.3);
        }

        .accommodation-image-content p {
            font-size: 1.2rem;
            margin-bottom: 30px;
            line-height: 1.6;
            text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.3);
        }

        .accommodation-image-content .features {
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
        .accommodation-form-container {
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

        .accommodation-form-container::before {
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

        .form-header {
            text-align: center;
            margin-bottom: 30px;
            position: relative;
        }

        .form-header::after {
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

        .form-header h1 {
            font-size: 2.2rem;
            background: linear-gradient(135deg, var(--primary-blue), var(--primary-blue-dark));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 10px;
            font-weight: 700;
            letter-spacing: -0.5px;
        }

        .form-header p {
            color: #64748b;
            font-size: 1rem;
            font-weight: 400;
        }

        /* Enhanced Tabs */
        .tabs {
            display: flex;
            margin-bottom: 30px;
            border-bottom: 1px solid rgba(0, 102, 204, 0.1);
            background: rgba(248, 250, 252, 0.5);
            border-radius: 12px 12px 0 0;
            overflow: hidden;
        }

        .tab {
            flex: 1;
            padding: 18px 25px;
            cursor: pointer;
            font-weight: 600;
            color: #64748b;
            border-bottom: 3px solid transparent;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            text-align: center;
            position: relative;
            background: linear-gradient(135deg, transparent, transparent);
        }

        .tab::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(135deg, rgba(0, 102, 204, 0.05), transparent);
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .tab:hover {
            color: var(--primary-blue);
            background: rgba(0, 102, 204, 0.05);
            transform: translateY(-2px);
        }

        .tab:hover::before {
            opacity: 1;
        }

        .tab.active {
            color: var(--primary-blue);
            border-bottom-color: var(--primary-blue);
            background: linear-gradient(135deg, rgba(0, 102, 204, 0.1), rgba(0, 102, 204, 0.05));
            font-weight: 700;
        }

        .tab.active::before {
            opacity: 1;
        }

        .tab-content {
            display: none;
            animation: fadeIn 0.3s ease-in-out;
        }

        .tab-content.active {
            display: block;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Form Sections */
        .form-section {
            margin-bottom: 30px;
            padding: 25px;
            background: linear-gradient(135deg, rgba(248, 250, 252, 0.8), rgba(241, 245, 249, 0.8));
            border-radius: 15px;
            border: 1px solid rgba(0, 102, 204, 0.1);
            position: relative;
            overflow: hidden;
        }

        .form-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-gold));
        }

        .form-section h2 {
            color: var(--primary-blue);
            margin-bottom: 20px;
            font-size: 1.4rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-section h2 i {
            color: var(--accent-gold);
            font-size: 1.2rem;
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

        /* Option Cards */
        .option-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }

        .option-card {
            border: 2px solid #e2e8f0;
            border-radius: 15px;
            padding: 20px;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            position: relative;
            overflow: hidden;
        }

        .option-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(0, 102, 204, 0.05), transparent);
            transition: left 0.6s ease;
        }

        .option-card:hover::before {
            left: 100%;
        }

        .option-card:hover {
            border-color: var(--primary-blue);
            transform: translateY(-5px);
            box-shadow: 0 15px 35px rgba(0, 102, 204, 0.15);
        }

        .option-card.selected {
            border-color: var(--primary-blue);
            background: linear-gradient(135deg, rgba(0, 102, 204, 0.1), rgba(0, 102, 204, 0.05));
            transform: translateY(-3px);
            box-shadow: 0 12px 30px rgba(0, 102, 204, 0.2);
        }

        .option-card h3 {
            margin-bottom: 12px;
            color: var(--primary-blue);
            font-size: 1.2rem;
            font-weight: 700;
        }

        .option-card p {
            color: #64748b;
            margin-bottom: 10px;
            font-size: 0.95rem;
            line-height: 1.5;
        }

        .option-card .price {
            font-weight: 700;
            color: var(--primary-blue);
            font-size: 1.1rem;
            background: linear-gradient(135deg, var(--primary-blue), var(--primary-blue-dark));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .option-card i {
            font-size: 2rem;
            color: var(--accent-gold);
            margin-bottom: 15px;
            display: block;
        }

        /* No Data Message */
        .no-data-message {
            text-align: center;
            padding: 50px 30px;
            color: #64748b;
            font-style: italic;
            grid-column: 1 / -1;
            background: linear-gradient(135deg, rgba(248, 250, 252, 0.8), rgba(241, 245, 249, 0.8));
            border-radius: 15px;
            border: 2px dashed #cbd5e1;
        }

        .no-data-message i {
            font-size: 3rem;
            color: #cbd5e1;
            margin-bottom: 20px;
            display: block;
        }

        .no-data-message h3 {
            color: var(--primary-blue);
            margin-bottom: 10px;
            font-size: 1.3rem;
        }

        /* Form Actions */
        .form-actions {
            margin-top: 30px;
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding-top: 20px;
            border-top: 1px solid rgba(0, 102, 204, 0.1);
        }

        .form-actions .btn {
            flex: 1;
            padding: 18px 25px;
            font-size: 1.05rem;
            font-weight: 600;
            border-radius: 12px;
            text-align: center;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            max-width: 200px;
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

        .btn-continue {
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

        .btn-continue::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s ease;
        }

        .btn-continue:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(0, 102, 204, 0.4);
            background-position: 100% 0;
        }

        .btn-continue:hover::before {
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
            .accommodation-content {
                max-width: 1000px;
            }
            
            .accommodation-form-container {
                flex: 1.3;
            }
        }

        @media (max-width: 992px) {
            .accommodation-content {
                flex-direction: column;
                margin: 20px;
                max-width: 700px;
            }

            .accommodation-image {
                min-height: 300px;
            }

            .accommodation-image-content h2 {
                font-size: 2rem;
            }

            .accommodation-form-container {
                padding: 30px;
                max-height: none;
            }

            .option-cards {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
                gap: 0;
            }

            .accommodation-container {
                padding: 100px 15px 15px;
            }

            .accommodation-content {
                margin: 10px;
            }

            .accommodation-image {
                min-height: 250px;
            }

            .accommodation-image-content {
                padding: 30px 20px;
            }

            .accommodation-image-content h2 {
                font-size: 1.8rem;
            }

            .accommodation-form-container {
                padding: 25px 20px;
            }

            .form-header h1 {
                font-size: 1.8rem;
            }

            .form-actions {
                flex-direction: column;
            }

            .form-actions .btn {
                max-width: none;
            }

            .tabs {
                flex-direction: column;
            }

            .tab {
                text-align: left;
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

            .debug-toggle,
            .debug-info {
                position: relative;
                top: auto;
                right: auto;
                margin: 10px 0;
            }
        }

        @media (max-width: 576px) {
            .accommodation-image-content h2 {
                font-size: 1.6rem;
            }

            .accommodation-image-content p {
                font-size: 1rem;
            }

            .accommodation-form-container {
                padding: 20px 15px;
            }

            .form-group input,
            .form-group select {
                padding: 12px 16px;
            }

            .form-actions .btn {
                padding: 15px 20px;
                font-size: 1rem;
            }

            .form-header h1 {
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

            .option-cards {
                grid-template-columns: 1fr;
                gap: 15px;
            }

            .form-section {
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
    <!-- Debug toggle button -->
    <button class="debug-toggle" onclick="toggleDebug()">
        <i class="fas fa-bug"></i> Debug Info
    </button>
    
    <div class="debug-info" id="debug-info">
        <strong><i class="fas fa-info-circle"></i> Debug Information:</strong><br>
        User ID: <?php echo isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 'NOT SET'; ?><br>
        Current Booking: <?php echo isset($_SESSION['current_booking']) ? 'SET' : 'NOT SET'; ?><br>
        <?php if (isset($_SESSION['current_booking'])): ?>
            Booking ID: <?php echo $_SESSION['current_booking']['booking_id'] ?? 'NOT SET'; ?><br>
            Tour Price: <?php echo $_SESSION['current_booking']['tour_price'] ?? 'NOT SET'; ?><br>
        <?php endif; ?>
        Destinations Count: <?php echo count($destinations); ?><br>
        Accommodations Count: <?php echo count($accommodationOptions); ?><br>
        Transport Count: <?php echo count($transportOptions); ?>
    </div>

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
    <div class="accommodation-container">
        <!-- Tourism Background -->
        <div class="parallax-bg"></div>
        
        <!-- Floating Elements -->
        <div class="floating-elements">
            <div class="floating-element" style="width: 80px; height: 80px; top: 15%; left: 10%;"></div>
            <div class="floating-element" style="width: 120px; height: 120px; top: 70%; left: 85%;"></div>
            <div class="floating-element" style="width: 60px; height: 60px; top: 25%; left: 80%;"></div>
            <div class="floating-element" style="width: 100px; height: 100px; top: 60%; left: 15%;"></div>
        </div>

        <div class="accommodation-content">
            <!-- Tourism Image Side -->
            <div class="accommodation-image">
                <div class="accommodation-image-content">
                    <h2>Perfect <span style="color: var(--accent-gold);">Stay</span> & Travel</h2>
                    <p>Choose from luxury accommodations and convenient transport options to complete your perfect getaway experience.</p>
                    
                    <div class="features">
                        <div class="feature-item">
                            <i class="fas fa-hotel"></i>
                            <span>Luxury accommodations worldwide</span>
                        </div>
                        <div class="feature-item">
                            <i class="fas fa-plane"></i>
                            <span>Convenient transport options</span>
                        </div>
                        <div class="feature-item">
                            <i class="fas fa-concierge-bell"></i>
                            <span>Premium guest services</span>
                        </div>
                        <div class="feature-item">
                            <i class="fas fa-wifi"></i>
                            <span>Modern amenities included</span>
                        </div>
                        <div class="feature-item">
                            <i class="fas fa-calendar-check"></i>
                            <span>Flexible booking options</span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Form Side -->
            <div class="accommodation-form-container">
                <div class="form-header">
                    <h1>Accommodation & Transport</h1>
                    <p>Choose your perfect stay and transportation for your dream vacation</p>
                </div>
                
                <div class="tabs">
                    <div class="tab active" onclick="openTab('accommodation')">
                        <i class="fas fa-bed"></i> Accommodation
                    </div>
                    <div class="tab" onclick="openTab('transport')">
                        <i class="fas fa-car"></i> Transport
                    </div>
                    <div class="tab" onclick="openTab('summary')">
                        <i class="fas fa-clipboard-list"></i> Summary
                    </div>
                </div>
                
                <form id="accommodationTransportForm" method="POST" onsubmit="return handleFormSubmit(event)">
                    <input type="hidden" name="process_accommodation_transport" value="1">
                    
                    <!-- Accommodation Tab -->
                    <div id="accommodation" class="tab-content active">
                        <!-- Destination Section -->
                        <div class="form-section">
                            <h2><i class="fas fa-map-marker-alt"></i> Select Your Destination</h2>
                            
                            <div class="form-group">
                                <label for="destination">Choose Destination*</label>
                                <select id="destination" name="destination" required onchange="updateDestinationInfo()">
                                    <option value="">-- Select Destination --</option>
                                    <?php if (empty($destinations)): ?>
                                        <option value="" disabled>No destinations available</option>
                                    <?php else: ?>
                                        <?php foreach ($destinations as $destination): ?>
                                            <option value="<?php echo $destination['destination_id']; ?>" 
                                                    data-name="<?php echo htmlspecialchars($destination['destination_name']); ?>"
                                                    data-city="<?php echo htmlspecialchars($destination['city']); ?>">
                                                <?php echo htmlspecialchars($destination['destination_name']); ?>, <?php echo htmlspecialchars($destination['city']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </select>
                            </div>
                        </div>
                        
                        <!-- Accommodation Section -->
                        <div class="form-section">
                            <h2><i class="fas fa-hotel"></i> Available Accommodations</h2>
                            
                            <div class="option-cards" id="accommodation-cards">
                                <div class="no-data-message">
                                    <i class="fas fa-bed"></i>
                                    <h3>Select a Destination First</h3>
                                    <p>Please choose your destination above to view available accommodations.</p>
                                </div>
                            </div>
                            
                            <input type="hidden" id="accommodation_id" name="accommodation_id" value="">
                        </div>
                        
                        <!-- Booking Details -->
                        <div class="form-section">
                            <h2><i class="fas fa-calendar-alt"></i> Booking Details</h2>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="check_in_date">Check-in Date*</label>
                                    <input type="date" id="check_in_date" name="check_in_date" required min="<?php echo date('Y-m-d'); ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="check_out_date">Check-out Date*</label>
                                    <input type="date" id="check_out_date" name="check_out_date" required min="<?php echo date('Y-m-d', strtotime('+1 day')); ?>">
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="num_adults">Number of Adults*</label>
                                    <input type="number" id="num_adults" name="num_adults" min="1" max="10" value="2" required>
                                </div>
                                
                                <div class="form-group">
                                    <label for="num_children">Number of Children</label>
                                    <input type="number" id="num_children" name="num_children" min="0" max="6" value="0">
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="room_type">Room Type*</label>
                                    <select id="room_type" name="room_type" required>
                                        <option value="">-- Select Room Type --</option>
                                        <option value="single">Single Room</option>
                                        <option value="double">Double Room</option>
                                        <option value="twin">Twin Room</option>
                                        <option value="deluxe">Deluxe Room</option>
                                        <option value="suite">Suite</option>
                                        <option value="family">Family Room</option>
                                    </select>
                                </div>
                                
                                <div class="form-group">
                                    <label for="num_rooms">Number of Rooms*</label>
                                    <input type="number" id="num_rooms" name="num_rooms" min="1" max="5" value="1" required>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-actions">
                            <a href="booking-form.php" class="btn btn-back">
                                <i class="fas fa-arrow-left"></i> Back to Booking
                            </a>
                            <button type="button" class="btn btn-continue" onclick="openTab('transport')">
                                Continue to Transport <i class="fas fa-arrow-right"></i>
                            </button>
                        </div>
                    </div>
                    
                    <!-- Transport Tab -->
                    <div id="transport" class="tab-content">
                        <div class="form-section">
                            <h2><i class="fas fa-plane"></i> Transport (Optional)</h2>
                            <p>You can skip transport selection if not needed.</p>
                            
                            <div class="option-cards" id="transport-cards">
                                <div class="no-data-message">
                                    <i class="fas fa-car"></i>
                                    <h3>Transport Options</h3>
                                    <p>Transport selection is optional. You can proceed without selecting transport.</p>
                                </div>
                            </div>
                            
                            <input type="hidden" id="transport_id" name="transport_id" value="">
                            <input type="hidden" id="num_passengers" name="num_passengers" value="2">
                            <input type="hidden" id="travel_class" name="travel_class" value="economy">
                            <input type="hidden" id="departure_location" name="departure_location" value="">
                            <input type="hidden" id="arrival_location" name="arrival_location" value="">
                            <input type="hidden" id="departure_date" name="departure_date" value="">
                            <input type="hidden" id="return_date" name="return_date" value="">
                        </div>
                        
                        <div class="form-actions">
                            <button type="button" class="btn btn-back" onclick="openTab('accommodation')">
                                <i class="fas fa-arrow-left"></i> Back to Accommodation
                            </button>
                            <button type="button" class="btn btn-continue" onclick="openTab('summary')">
                                Continue to Summary <i class="fas fa-arrow-right"></i>
                            </button>
                        </div>
                    </div>
                    
                    <!-- Summary Tab -->
                    <div id="summary" class="tab-content">
                        <div class="form-section">
                            <h2><i class="fas fa-clipboard-list"></i> Booking Summary</h2>
                            <div id="summary-content">
                                <div class="no-data-message">
                                    <i class="fas fa-info-circle"></i>
                                    <h3>Complete Your Selection</h3>
                                    <p>Please complete the accommodation selection first to view your booking summary.</p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-actions">
                            <button type="button" class="btn btn-back" onclick="openTab('transport')">
                                <i class="fas fa-arrow-left"></i> Back to Transport
                            </button>
                            <button type="submit" class="btn btn-continue">
                                <i class="fas fa-credit-card"></i> Proceed to Payment
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Store destinations data for JavaScript -->
    <script>
        const destinationsData = <?php echo json_encode($destinations); ?>;
        const accommodationsData = <?php echo json_encode($accommodationOptions); ?>;
        const transportData = <?php echo json_encode($transportOptions); ?>;
        
        console.log('Data loaded:', {
            destinations: destinationsData.length,
            accommodations: accommodationsData.length,
            transport: transportData.length
        });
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
            const inputs = document.querySelectorAll('input, select');
            inputs.forEach(input => {
                input.addEventListener('focus', function() {
                    this.parentElement.style.transform = 'translateY(-2px)';
                });
                
                input.addEventListener('blur', function() {
                    this.parentElement.style.transform = 'translateY(0)';
                });
            });

            // Update summary when form fields change
            document.getElementById('room_type').addEventListener('change', updateSummary);
            document.getElementById('num_rooms').addEventListener('input', updateSummary);
            document.getElementById('num_adults').addEventListener('input', updateSummary);
            document.getElementById('num_children').addEventListener('input', updateSummary);
            document.getElementById('check_in_date').addEventListener('change', updateSummary);
            document.getElementById('check_out_date').addEventListener('change', updateSummary);
        });

        function toggleDebug() {
            const debugInfo = document.getElementById('debug-info');
            debugInfo.style.display = debugInfo.style.display === 'none' ? 'block' : 'none';
        }

        // Tab functionality
        function openTab(tabName) {
            console.log('Opening tab:', tabName);
            
            const tabContents = document.querySelectorAll('.tab-content');
            tabContents.forEach(content => {
                content.classList.remove('active');
            });
            
            const tabs = document.querySelectorAll('.tab');
            tabs.forEach(tab => {
                tab.classList.remove('active');
            });
            
            document.getElementById(tabName).classList.add('active');
            
            document.querySelectorAll('.tab').forEach(tab => {
                if (tab.textContent.toLowerCase().includes(tabName)) {
                    tab.classList.add('active');
                }
            });
        }
        
        // Update destination info and filter accommodations
        function updateDestinationInfo() {
            const destinationSelect = document.getElementById('destination');
            const selectedOption = destinationSelect.options[destinationSelect.selectedIndex];
            
            console.log('Destination selected:', selectedOption.value);
            
            if (selectedOption.value) {
                filterAccommodationsByDestination(selectedOption.value);
            } else {
                resetAccommodationOptions();
            }
        }
        
        // Filter accommodations by destination
        function filterAccommodationsByDestination(destinationId) {
            console.log('Filtering accommodations for destination:', destinationId);
            
            const accommodationCards = document.getElementById('accommodation-cards');
            
            // Filter accommodations data
            const filteredAccommodations = accommodationsData.filter(acc => 
                acc.destination_id == destinationId
            );
            
            console.log('Filtered accommodations:', filteredAccommodations.length);
            
            if (filteredAccommodations.length > 0) {
                // Generate accommodation cards
                let cardsHTML = '';
                filteredAccommodations.forEach(accommodation => {
                    cardsHTML += `
                        <div class="option-card" onclick="selectAccommodation(this, ${accommodation.accommodation_id})">
                            <i class="fas fa-hotel"></i>
                            <h3>${accommodation.name}</h3>
                            <p><strong>Type:</strong> ${accommodation.type.charAt(0).toUpperCase() + accommodation.type.slice(1)}</p>
                            <p><strong>Location:</strong> ${accommodation.address}</p>
                            <p class="price">$${parseFloat(accommodation.price_per_night).toFixed(2)}/night</p>
                        </div>
                    `;
                });
                accommodationCards.innerHTML = cardsHTML;
            } else {
                accommodationCards.innerHTML = `
                    <div class="no-data-message">
                        <i class="fas fa-bed"></i>
                        <h3>No Accommodations Available</h3>
                        <p>No accommodations found for the selected destination.</p>
                    </div>
                `;
            }
        }
        
        // Reset accommodation options
        function resetAccommodationOptions() {
            const accommodationCards = document.getElementById('accommodation-cards');
            accommodationCards.innerHTML = `
                <div class="no-data-message">
                    <i class="fas fa-bed"></i>
                    <h3>Select a Destination First</h3>
                    <p>Please choose your destination above to view available accommodations.</p>
                </div>
            `;
        }
        
        // Accommodation selection
        function selectAccommodation(element, accommodationId) {
            console.log('Accommodation selected:', accommodationId);
            
            const options = document.querySelectorAll('#accommodation .option-cards .option-card');
            options.forEach(option => {
                option.classList.remove('selected');
            });
            
            element.classList.add('selected');
            document.getElementById('accommodation_id').value = accommodationId;
            
            // Update summary
            updateSummary();
        }
        
        function updateSummary() {
            const destination = document.getElementById('destination');
            const accommodationId = document.getElementById('accommodation_id').value;
            const checkIn = document.getElementById('check_in_date').value;
            const checkOut = document.getElementById('check_out_date').value;
            const roomType = document.getElementById('room_type').value;
            const numRooms = document.getElementById('num_rooms').value;
            const numAdults = document.getElementById('num_adults').value;
            const numChildren = document.getElementById('num_children').value;
            
            const summaryContent = document.getElementById('summary-content');
            
            if (destination.value && accommodationId && checkIn && checkOut && roomType) {
                const selectedAccommodation = accommodationsData.find(acc => acc.accommodation_id == accommodationId);
                const selectedDestination = destination.options[destination.selectedIndex];
                
                // Calculate nights
                const checkInDate = new Date(checkIn);
                const checkOutDate = new Date(checkOut);
                const nights = Math.ceil((checkOutDate - checkInDate) / (1000 * 60 * 60 * 24));
                
                // Calculate total price
                const pricePerNight = selectedAccommodation ? parseFloat(selectedAccommodation.price_per_night) : 0;
                const totalPrice = pricePerNight * nights * numRooms;
                
                summaryContent.innerHTML = `
                    <div style="background: linear-gradient(135deg, rgba(248, 250, 252, 0.8), rgba(241, 245, 249, 0.8)); padding: 25px; border-radius: 15px; border: 1px solid rgba(0, 102, 204, 0.1);">
                        <h3 style="color: var(--primary-blue); margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
                            <i class="fas fa-clipboard-check"></i> Booking Details
                        </h3>
                        <div style="display: grid; gap: 15px;">
                            <div style="display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid rgba(0, 102, 204, 0.1);">
                                <span><i class="fas fa-map-marker-alt" style="color: var(--accent-gold); margin-right: 8px;"></i><strong>Destination:</strong></span>
                                <span>${selectedDestination.text}</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid rgba(0, 102, 204, 0.1);">
                                <span><i class="fas fa-hotel" style="color: var(--accent-gold); margin-right: 8px;"></i><strong>Accommodation:</strong></span>
                                <span>${selectedAccommodation ? selectedAccommodation.name : 'Selected'}</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid rgba(0, 102, 204, 0.1);">
                                <span><i class="fas fa-calendar-check" style="color: var(--accent-gold); margin-right: 8px;"></i><strong>Check-in:</strong></span>
                                <span>${new Date(checkIn).toLocaleDateString('en-US', {year: 'numeric', month: 'long', day: 'numeric'})}</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid rgba(0, 102, 204, 0.1);">
                                <span><i class="fas fa-calendar-times" style="color: var(--accent-gold); margin-right: 8px;"></i><strong>Check-out:</strong></span>
                                <span>${new Date(checkOut).toLocaleDateString('en-US', {year: 'numeric', month: 'long', day: 'numeric'})}</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid rgba(0, 102, 204, 0.1);">
                                <span><i class="fas fa-moon" style="color: var(--accent-gold); margin-right: 8px;"></i><strong>Nights:</strong></span>
                                <span>${nights} night${nights !== 1 ? 's' : ''}</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid rgba(0, 102, 204, 0.1);">
                                <span><i class="fas fa-bed" style="color: var(--accent-gold); margin-right: 8px;"></i><strong>Room Type:</strong></span>
                                <span>${roomType.charAt(0).toUpperCase() + roomType.slice(1)} Room</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid rgba(0, 102, 204, 0.1);">
                                <span><i class="fas fa-door-open" style="color: var(--accent-gold); margin-right: 8px;"></i><strong>Rooms:</strong></span>
                                <span>${numRooms} room${numRooms !== '1' ? 's' : ''}</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid rgba(0, 102, 204, 0.1);">
                                <span><i class="fas fa-users" style="color: var(--accent-gold); margin-right: 8px;"></i><strong>Guests:</strong></span>
                                <span>${numAdults} Adult${numAdults !== '1' ? 's' : ''}${numChildren > 0 ? `, ${numChildren} Child${numChildren !== '1' ? 'ren' : ''}` : ''}</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; padding: 15px 0; border-top: 2px solid var(--primary-blue); margin-top: 10px; font-weight: 700; font-size: 1.1rem; color: var(--primary-blue);">
                                <span><i class="fas fa-dollar-sign" style="color: var(--accent-gold); margin-right: 8px;"></i><strong>Total Price:</strong></span>
                                <span>$${totalPrice.toFixed(2)}</span>
                            </div>
                        </div>
                    </div>
                `;
            } else {
                summaryContent.innerHTML = `
                    <div class="no-data-message">
                        <i class="fas fa-info-circle"></i>
                        <h3>Complete Your Selection</h3>
                        <p>Please complete the accommodation selection first to view your booking summary.</p>
                    </div>
                `;
            }
        }

        // Form submission handler with enhanced debugging
        async function handleFormSubmit(event) {
            event.preventDefault();
            
            console.log('=== FORM SUBMISSION STARTED ===');
            
            // Validate required fields
            const destination = document.getElementById('destination').value;
            const accommodationId = document.getElementById('accommodation_id').value;
            const checkInDate = document.getElementById('check_in_date').value;
            const checkOutDate = document.getElementById('check_out_date').value;
            const roomType = document.getElementById('room_type').value;
            
            console.log('Form validation:', {
                destination,
                accommodationId,
                checkInDate,
                checkOutDate,
                roomType
            });
            
            if (!destination) {
                showErrorModal('Missing Information', 'Please select a destination');
                openTab('accommodation');
                return false;
            }
            
            if (!accommodationId) {
                showErrorModal('Missing Information', 'Please select an accommodation');
                openTab('accommodation');
                return false;
            }
            
            if (!checkInDate || !checkOutDate) {
                showErrorModal('Missing Information', 'Please select check-in and check-out dates');
                openTab('accommodation');
                return false;
            }
            
            if (!roomType) {
                showErrorModal('Missing Information', 'Please select a room type');
                openTab('accommodation');
                return false;
            }
            
            showLoading();
            
            const form = event.target;
            const formData = new FormData(form);
            
            // Log all form data
            console.log('Form data being sent:');
            for (let pair of formData.entries()) {
                console.log(pair[0] + ': ' + pair[1]);
            }
            
            try {
                console.log('Sending request to server...');
                
                const response = await fetch('accommodation-transport-form-debug.php', {
                    method: 'POST',
                    body: formData
                });
                
                console.log('Response received:', {
                    status: response.status,
                    statusText: response.statusText,
                    headers: Object.fromEntries(response.headers.entries())
                });
                
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                
                const contentType = response.headers.get('content-type');
                console.log('Content type:', contentType);
                
                if (!contentType || !contentType.includes('application/json')) {
                    const text = await response.text();
                    console.error('Non-JSON response received:', text);
                    hideLoading();
                    showErrorModal('Server Error', 'Received non-JSON response. Check console for details.');
                    return false;
                }
                
                const result = await response.json();
                console.log('Server response:', result);
                
                hideLoading();
                
                if (result.success) {
                    console.log('Success! Redirecting to:', result.redirect_url);
                    showSuccessModal(
                        '🏨 Details Saved Successfully!',
                        'Your accommodation and transport details have been saved. Proceeding to payment...',
                        () => {
                            window.location.href = result.redirect_url;
                        }
                    );
                } else {
                    console.error('Server returned error:', result);
                    showErrorModal('Save Failed', result.message);
                }
            } catch (error) {
                hideLoading();
                console.error('Request failed:', error);
                showErrorModal('Connection Error', 'An error occurred while saving your details. Check the console for details.');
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
