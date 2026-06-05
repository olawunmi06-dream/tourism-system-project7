<?php

require_once 'connect.php';

     
$stmt = $conn->query("SELECT destination_id FROM destinations");
$destinationIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

$stmt = $conn->query("SELECT user_id FROM users WHERE role = 'agent'");
$agentIds = $stmt->fetchAll(PDO::FETCH_COLUMN);


if (empty($agentIds)) {
    $stmt = $conn->query("SELECT user_id FROM users WHERE role = 'admin' LIMIT 1");
    $agentIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
}


$tourPackages = [   
    [
        'tour_package_name' => 'European Adventure',
        'description' => 'Experience the best of Europe with this 10-day adventure tour. Visit iconic landmarks, enjoy local cuisine, and immerse yourself in European culture.',
        'duration' => 10,
        'price' => 1999.99,
        'capacity' => 20,
        'tour_status' => 'available',
        'tour_language' => 'English'
    ],
    [
        'tour_package_name' => 'Asian Expedition',
        'description' => 'Discover the wonders of Asia with this comprehensive 14-day tour. From ancient temples to modern cities, experience the diversity of Asian cultures.',
        'duration' => 14,
        'price' => 2499.99,
        'capacity' => 15,
        'tour_status' => 'available',
        'tour_language' => 'English, Chinese'
    ],
    [
        'tour_package_name' => 'African Safari',
        'description' => 'Embark on an unforgettable 12-day safari adventure across Africa. Witness majestic wildlife in their natural habitat and experience authentic African culture.',
        'duration' => 12,
        'price' => 2799.99,
        'capacity' => 12,
        'tour_status' => 'available',
        'tour_language' => 'English, French'
    ],
    [
        'tour_package_name' => 'Greek Island Hopping',
        'description' => 'Explore the stunning Greek islands on this 8-day tour. Enjoy crystal-clear waters, beautiful beaches, and charming villages.',
        'duration' => 8,
        'price' => 1899.99,
        'capacity' => 18,
        'tour_status' => 'available',
        'tour_language' => 'English, Greek'
    ],
    [
        'tour_package_name' => 'Egyptian Wonders',
        'description' => 'Journey through time with this 7-day tour of Egypt\'s ancient wonders. Visit the pyramids, cruise the Nile, and explore historic temples.',
        'duration' => 7,
        'price' => 1699.99,
        'capacity' => 20,
        'tour_status' => 'available',
        'tour_language' => 'English, Arabic'
    ],
    [
        'tour_package_name' => 'Australian Highlights',
        'description' => 'Experience the best of Australia in this comprehensive 14-day tour. From vibrant cities to natural wonders, discover the diverse beauty of the land down under.',
        'duration' => 14,
        'price' => 2999.99,
        'capacity' => 16,
        'tour_status' => 'available',
        'tour_language' => 'English'
    ],
    [
        'tour_package_name' => 'Brazilian Adventure',
        'description' => 'Immerse yourself in the vibrant culture and natural beauty of Brazil with this 10-day tour. Experience the Amazon, Rio de Janeiro, and more.',
        'duration' => 10,
        'price' => 1899.99,
        'capacity' => 15,
        'tour_status' => 'available',
        'tour_language' => 'English, Portuguese'
    ],
    [
        'tour_package_name' => 'Peruvian Expedition',
        'description' => 'Discover the ancient wonders and natural beauty of Peru on this 9-day expedition. Explore Machu Picchu, the Sacred Valley, and more.',
        'duration' => 9,
        'price' => 2199.99,
        'capacity' => 14,
        'tour_status' => 'available',
        'tour_language' => 'English, Spanish'
    ],
    [
        'tour_package_name' => 'Japanese Cultural Tour',
        'description' => 'Immerse yourself in Japanese culture with this 10-day tour. Visit ancient temples, modern cities, and experience traditional customs.',
        'duration' => 10,
        'price' => 2399.99,
        'capacity' => 16,
        'tour_status' => 'available',
        'tour_language' => 'English, Japanese'
    ],
    [
        'tour_package_name' => 'New York City Explorer',
        'description' => 'Experience the energy and diversity of New York City with this 5-day urban adventure. Visit iconic landmarks, world-class museums, and vibrant neighborhoods.',
        'duration' => 5,
        'price' => 1299.99,
        'capacity' => 20,
        'tour_status' => 'available',
        'tour_language' => 'English'
    ]
];

try {
    
    $conn->beginTransaction();
    
    
    $stmt = $conn->prepare("INSERT INTO tour_packages (tour_package_name, description, destination_id, agent_id, duration, price, start_date, end_date, capacity, tour_status, tour_language) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    foreach ($tourPackages as $package) {
        
        $destinationId = $destinationIds[array_rand($destinationIds)];
        $agentId = $agentIds[array_rand($agentIds)];
        
        
        $startDate = date('Y-m-d', strtotime('+' . rand(30, 180) . ' days'));
        
        $endDate = date('Y-m-d', strtotime($startDate . ' + ' . $package['duration'] . ' days'));
        
        $stmt->execute([
            $package['tour_package_name'],
            $package['description'],
            $destinationId,
            $agentId,
            $package['duration'],
            $package['price'],
            $startDate,
            $endDate,
            $package['capacity'],
            $package['tour_status'],
            $package['tour_language']
        ]);
        echo "Inserted tour package: {$package['tour_package_name']}<br>";
    }
    

    $conn->commit();
    
    echo "<p>Successfully inserted " . count($tourPackages) . " tour packages.</p>";
} catch(PDOException $e) {
    
    $conn->rollBack();
    echo "Error: " . $e->getMessage();
}
?>