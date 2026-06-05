<?php

require_once 'connect.php';


$transportTypes = ['Flight', 'Train', 'Bus', 'Ferry', 'Private Car'];


$locations = [
    'New York', 'London', 'Paris', 'Tokyo', 'Sydney', 
    'Rome', 'Cairo', 'Rio de Janeiro', 'Bangkok', 'Dubai',
    'Berlin', 'Madrid', 'Amsterdam', 'Singapore', 'Hong Kong'
];


$transports = [];


for ($i = 0; $i < 20; $i++) {
    
    $departureIndex = array_rand($locations);
    $arrivalIndex = $departureIndex;
    while ($arrivalIndex == $departureIndex) {
        $arrivalIndex = array_rand($locations);
    }
    
    $departureLocation = $locations[$departureIndex];
    $arrivalLocation = $locations[$arrivalIndex];
    
    
    $type = $transportTypes[array_rand($transportTypes)];
    
    
    $price = rand(100, 1000) + (rand(0, 99) / 100);
    
    
    $departureTime = date('Y-m-d H:i:s', strtotime('+' . rand(1, 180) . ' days ' . rand(0, 23) . ':' . rand(0, 59) . ':00'));

    $arrivalTime = '';
    switch ($type) {
        case 'Flight':
            $arrivalTime = date('Y-m-d H:i:s', strtotime($departureTime . ' +' . rand(2, 15) . ' hours'));
            break;
        case 'Train':
            $arrivalTime = date('Y-m-d H:i:s', strtotime($departureTime . ' +' . rand(1, 8) . ' hours'));
            break;
        case 'Bus':
            $arrivalTime = date('Y-m-d H:i:s', strtotime($departureTime . ' +' . rand(1, 12) . ' hours'));
            break;
        case 'Ferry':
            $arrivalTime = date('Y-m-d H:i:s', strtotime($departureTime . ' +' . rand(1, 6) . ' hours'));
            break;
        case 'Private Car':
            $arrivalTime = date('Y-m-d H:i:s', strtotime($departureTime . ' +' . rand(1, 5) . ' hours'));
            break;
    }
    
    $transports[] = [
        'type' => $type,
        'departure_location' => $departureLocation,
        'arrival_location' => $arrivalLocation,
        'departure_time' => $departureTime,
        'arrival_time' => $arrivalTime,
        'price' => $price
    ];
}

try {

    $conn->beginTransaction();
    
    
    $stmt = $conn->prepare("INSERT INTO transport (type, departure_location, arrival_location, departure_time, arrival_time, price) VALUES (?, ?, ?, ?, ?, ?)");
    
    foreach ($transports as $transport) {
        $stmt->execute([
            $transport['type'],
            $transport['departure_location'],
            $transport['arrival_location'],
            $transport['departure_time'],
            $transport['arrival_time'],
            $transport['price']
        ]);
        echo "Inserted transport: {$transport['type']} from {$transport['departure_location']} to {$transport['arrival_location']}<br>";
    }
    
    
    $conn->commit();
    
    echo "<p>Successfully inserted " . count($transports) . " transport options.</p>";
} catch(PDOException $e) {

    $conn->rollBack();
    echo "Error: " . $e->getMessage();
}
?>