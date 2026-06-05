<?php

session_start();


require_once 'connect.php';


header('Content-Type: application/json');


if (!function_exists('sanitizeInput')) {
    function sanitizeInput($data) {
        $data = trim($data);
        $data = stripslashes($data);
        $data = htmlspecialchars($data);
        return $data;
    }
}

try {
    
    if (!isset($_SESSION['user_id'])) {
        throw new Exception('User not logged in');
    }

    
    $required_fields = ['tour_package_id', 'travel_date', 'num_travelers', 'emergency_contact_name', 'emergency_contact_phone'];
    foreach ($required_fields as $field) {
        if (!isset($_POST[$field]) || empty($_POST[$field])) {
            throw new Exception("Missing required field: $field");
        }
    }

    
    $user_id = $_SESSION['user_id'];
    $tour_package_id = (int)$_POST['tour_package_id']; // Updated to use tour_package_id
    $travel_date = sanitizeInput($_POST['travel_date']);
    $num_travelers = (int)$_POST['num_travelers'];
    $emergency_contact_name = sanitizeInput($_POST['emergency_contact_name']);
    $emergency_contact_phone = sanitizeInput($_POST['emergency_contact_phone']);
    $special_request = isset($_POST['special_request']) ? sanitizeInput($_POST['special_request']) : '';

    
    $travel_date_obj = new DateTime($travel_date);
    $today = new DateTime();
    if ($travel_date_obj <= $today) {
        throw new Exception('Travel date must be in the future');
    }

    
    if ($tour_package_id <= 0) {
        throw new Exception('Invalid tour package selected');
    }

    // Get tour package details and calculate total price
    $sql = "SELECT tp.*, d.destination_name, d.city 
            FROM tour_packages tp 
            LEFT JOIN destinations d ON tp.destination_id = d.destination_id 
            WHERE tp.tour_package_id = :tour_package_id AND tp.tour_status = 'available'";
    
    $stmt = $conn->prepare($sql);
    $stmt->bindParam(':tour_package_id', $tour_package_id, PDO::PARAM_INT);
    $stmt->execute();
    
    $tour_package = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$tour_package) {
        throw new Exception('Tour package not found or not available');
    }

    // Check capacity - Updated to use tour_package_id
    $sql = "SELECT COALESCE(SUM(number_of_travelers), 0) as booked_travelers 
            FROM bookings 
            WHERE tour_package_id = :tour_package_id AND booking_status IN ('pending', 'confirmed')";
    
    $stmt = $conn->prepare($sql);
    $stmt->bindParam(':tour_package_id', $tour_package_id, PDO::PARAM_INT);
    $stmt->execute();
    
    $booked_result = $stmt->fetch(PDO::FETCH_ASSOC);
    $available_capacity = $tour_package['capacity'] - $booked_result['booked_travelers'];
    
    if ($num_travelers > $available_capacity) {
        throw new Exception("Only $available_capacity spots available for this tour");
    }

    // Calculate total price
    $total_price = $tour_package['price'] * $num_travelers;

    // Begin transaction
    $conn->beginTransaction();

    // Insert booking record - Updated to use tour_package_id
    $sql = "INSERT INTO bookings (
                user_id, tour_package_id, travel_date, number_of_travelers, 
                total_price, emergency_contact_name, emergency_contact_phone, 
                special_request, booking_status
            ) VALUES (
                :user_id, :tour_package_id, :travel_date, :num_travelers, 
                :total_price, :emergency_contact_name, :emergency_contact_phone, 
                :special_request, 'pending'
            )";
    
    $stmt = $conn->prepare($sql);
    $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
    $stmt->bindParam(':tour_package_id', $tour_package_id, PDO::PARAM_INT);
    $stmt->bindParam(':travel_date', $travel_date);
    $stmt->bindParam(':num_travelers', $num_travelers, PDO::PARAM_INT);
    $stmt->bindParam(':total_price', $total_price);
    $stmt->bindParam(':emergency_contact_name', $emergency_contact_name);
    $stmt->bindParam(':emergency_contact_phone', $emergency_contact_phone);
    $stmt->bindParam(':special_request', $special_request);
    
    if (!$stmt->execute()) {
        throw new Exception('Failed to create booking');
    }

    $booking_id = $conn->lastInsertId();

    // Store booking data in session for next steps
    $_SESSION['current_booking'] = [
        'booking_id' => $booking_id,
        'tour_package_id' => $tour_package_id, // Updated field name
        'tour_name' => $tour_package['tour_package_name'],
        'destination' => $tour_package['destination_name'] . ', ' . $tour_package['city'],
        'travel_date' => $travel_date,
        'num_travelers' => $num_travelers,
        'tour_price' => $total_price,
        'duration' => $tour_package['duration']
    ];

    // Commit transaction
    $conn->commit();

    // Return success response with enhanced message
    echo json_encode([
        'success' => true,
        'message' => 'Booking created successfully! Your booking ID is #' . $booking_id,
        'booking_id' => $booking_id,
        'redirect_url' => 'accommodation-transport-form-debug.php',
        'show_success_modal' => true,
        'success_title' => '🎉 Booking Created Successfully!',
        'success_details' => 'Your booking ID is #' . $booking_id . '. You will now proceed to select accommodation and transport options.'
    ]);  

} catch (Exception $e) {
    // Rollback transaction if it was started
    if ($conn->inTransaction()) {
        $conn->rollback();
    }
    
    // Log error with more details
    error_log("Booking error: " . $e->getMessage() . " | POST data: " . print_r($_POST, true));
    
    // Return error response with enhanced message
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
        'show_error_modal' => true,
        'error_title' => '❌ Booking Failed',
        'error_details' => $e->getMessage(),
        'debug_info' => [
            'received_fields' => array_keys($_POST),
            'expected_fields' => $required_fields
        ]
    ]);
}
?>
