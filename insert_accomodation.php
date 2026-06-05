<?php

require_once 'connect.php';


$stmt = $conn->query("SELECT destination_id FROM destinations");
$destinationIds = $stmt->fetchAll(PDO::FETCH_COLUMN);


$accommodationTypes = ['Hotel', 'Resort', 'Apartment', 'Villa', 'Hostel', 'Guesthouse', 'Boutique Hotel'];


$accommodations = [
    [
        'name' => 'Grand Hotel',
        'address' => '123 Main Street',
        'price_per_night' => 199.99,
    ],
    [
        'name' => 'Seaside Resort',
        'address' => '456 Beach Road',
        'price_per_night' => 299.99,
    ],
    [
        'name' => 'City Center Apartments',
        'address' => '789 Downtown Avenue',
        'price_per_night' => 149.99,
    ],
    [
        'name' => 'Mountain View Lodge',
        'address' => '101 Highland Drive',
        'price_per_night' => 179.99,
    ],
    [
        'name' => 'Riverside Inn',
        'address' => '202 River Lane',
        'price_per_night' => 129.99,
    ],
    [
        'name' => 'Luxury Palace Hotel',
        'address' => '303 Royal Boulevard',
        'price_per_night' => 399.99,
    ],
    [
        'name' => 'Cozy Bed & Breakfast',
        'address' => '404 Garden Street',
        'price_per_night' => 89.99,
    ],
    [
        'name' => 'Ocean Breeze Resort',
        'address' => '505 Coastal Highway',
        'price_per_night' => 249.99,
    ],
    [
        'name' => 'Historic District Hotel',
        'address' => '606 Heritage Road',
        'price_per_night' => 159.99,
    ],
    [
        'name' => 'Modern City Lofts',
        'address' => '707 Urban Street',
        'price_per_night' => 189.99,
    ],
    [
        'name' => 'Tranquil Retreat',
        'address' => '808 Peaceful Lane',
        'price_per_night' => 219.99,
    ],
    [
        'name' => 'Family Resort & Spa',
        'address' => '909 Leisure Avenue',
        'price_per_night' => 279.99,
    ],
    [
        'name' => 'Business District Hotel',
        'address' => '1010 Commerce Street',
        'price_per_night' => 169.99,
    ],
    [
        'name' => 'Beachfront Villas',
        'address' => '1111 Shoreline Drive',
        'price_per_night' => 349.99,
    ],
    [
        'name' => 'Budget Friendly Inn',
        'address' => '1212 Economy Road',
        'price_per_night' => 79.99,
    ]
];

try {
    
    $conn->beginTransaction();
    

    $stmt = $conn->prepare("INSERT INTO accommodations (name, address, destination_id, price_per_night, type) VALUES (?, ?, ?, ?, ?)");
    
    foreach ($accommodations as $accommodation) {
        
        $destinationId = $destinationIds[array_rand($destinationIds)];
        $type = $accommodationTypes[array_rand($accommodationTypes)];
        
        $stmt->execute([
            $accommodation['name'],
            $accommodation['address'],
            $destinationId,
            $accommodation['price_per_night'],
            $type
        ]);
        echo "Inserted accommodation: {$accommodation['name']}<br>";
    }
    
    
    $conn->commit();
    
    echo "<p>Successfully inserted " . count($accommodations) . " accommodations.</p>";
} catch(PDOException $e) {
    
    $conn->rollBack();
    echo "Error: " . $e->getMessage();
}
?>