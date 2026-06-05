<?php

require_once 'connect.php';


$stmt = $conn->query("SELECT user_id FROM users WHERE role = 'user'");
$userIds = $stmt->fetchAll(PDO::FETCH_COLUMN);


$stmt = $conn->query("SELECT tour_package_id FROM tour_packages");
$tourIds = $stmt->fetchAll(PDO::FETCH_COLUMN);


$stmt = $conn->query("SELECT accommodation_id FROM accommodations");
$accommodationIds = $stmt->fetchAll(PDO::FETCH_COLUMN);


$stmt = $conn->query("SELECT transport_id FROM transport");
$transportIds = $stmt->fetchAll(PDO::FETCH_COLUMN);  


$bookingStatuses = ['pending', 'confirmed', 'cancelled', 'completed'];


$bookings = [];


for ($i = 0; $i < 15; $i++) {
    
    $userId = $userIds[array_rand($userIds)];
    $tourId = $tourIds[array_rand($tourIds)];
    
    
    $stmt = $conn->prepare("SELECT price FROM tour_packages WHERE tour_package_id = ?");
    $stmt->execute([$tourId]);
    $tourPrice = $stmt->fetchColumn();
    
    
    $numTravelers = rand(1, 5);
    
    
    $totalPrice = $tourPrice * $numTravelers;
    
    
    $bookingDate = date('Y-m-d H:i:s', strtotime('-' . rand(1, 30) . ' days'));
    

    $travelDate = date('Y-m-d', strtotime('+' . rand(30, 180) . ' days'));
    
    
    $bookingStatus = $bookingStatuses[array_rand($bookingStatuses)];
    
    
    $accommodationId = rand(0, 1) ? $accommodationIds[array_rand($accommodationIds)] : null;
    $transportId = rand(0, 1) ? $transportIds[array_rand($transportIds)] : null;
    
    $bookings[] = [
        'user_id' => $userId,
        'tour_id' => $tourId,
        'booking_date' => $bookingDate,
        'travel_date' => $travelDate,
        'number_of_travelers' => $numTravelers,
        'total_price' => $totalPrice,
        'emergency_contact_name' => 'Emergency Contact ' . ($i + 1),
        'emergency_contact_phone' => '+' . rand(1, 9) . rand(100, 999) . rand(100, 999) . rand(1000, 9999),
        'booking_status' => $bookingStatus,
        'special_request' => rand(0, 1) ? 'Special request for booking ' . ($i + 1) : null,
        'accommodation_id' => $accommodationId,
        'transport_id' => $transportId
    ];
}

try {
    
    $conn->beginTransaction();
    
    
    $stmt = $conn->prepare("INSERT INTO bookings (user_id, tour_id, booking_date, travel_date, number_of_travelers, total_price, emergency_contact_name, emergency_contact_phone, booking_status, special_request, accommodation_id, transport_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    foreach ($bookings as $booking) {
        $stmt->execute([
            $booking['user_id'],
            $booking['tour_id'],
            $booking['booking_date'],
            $booking['travel_date'],
            $booking['number_of_travelers'],
            $booking['total_price'],
            $booking['emergency_contact_name'],
            $booking['emergency_contact_phone'],
            $booking['booking_status'],
            $booking['special_request'],
            $booking['accommodation_id'],
            $booking['transport_id']
        ]);
        echo "Inserted booking for user ID: {$booking['user_id']}, tour ID: {$booking['tour_id']}<br>";
    }
    
    
    $conn->commit();
    
    echo "<p>Successfully inserted " . count($bookings) . " bookings.</p>";
} catch(PDOException $e) {
    
    $conn->rollBack();
    echo "Error: " . $e->getMessage();
}
?>