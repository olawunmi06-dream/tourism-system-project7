<?php

require_once 'connect.php';


$stmt = $conn->query("SELECT review_id FROM reviews");
$reviewIds = $stmt->fetchAll(PDO::FETCH_COLUMN);


$sampleImageUrls = [
    'images/reviews/beach1.jpg',
    'images/reviews/mountain1.jpg',
    'images/reviews/city1.jpg',
    'images/reviews/restaurant1.jpg',
    'images/reviews/hotel1.jpg',
    'images/reviews/beach2.jpg',
    'images/reviews/mountain2.jpg',
    'images/reviews/city2.jpg',
    'images/reviews/restaurant2.jpg',
    'images/reviews/hotel2.jpg',
    'images/reviews/beach3.jpg',
    'images/reviews/mountain3.jpg',
    'images/reviews/city3.jpg',
    'images/reviews/restaurant3.jpg',
    'images/reviews/hotel3.jpg'
];


$reviewImages = [];

foreach ($reviewIds as $reviewId) {
    
    if (rand(1, 10) <= 6) {
        
        $numImages = rand(1, 3);
        
        for ($i = 0; $i < $numImages; $i++) {
            
            $imageUrl = $sampleImageUrls[array_rand($sampleImageUrls)];
            
            $reviewImages[] = [
                'review_id' => $reviewId,
                'image_url' => $imageUrl
            ];
        }
    }
}

try {
    
    $conn->beginTransaction();
    
    
    $stmt = $conn->prepare("INSERT INTO review_images (review_id, image_url) VALUES (?, ?)");
    
    foreach ($reviewImages as $image) {
        $stmt->execute([
            $image['review_id'],
            $image['image_url']
        ]);
        echo "Inserted image for review ID: {$image['review_id']}, image URL: {$image['image_url']}<br>";
    }
    

    $conn->commit();
    
    echo "<p>Successfully inserted " . count($reviewImages) . " review images.</p>";
} catch(PDOException $e) {
    
    $conn->rollBack();
    echo "Error: " . $e->getMessage();
}
?>