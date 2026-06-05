<?php

require_once 'connect.php';


$stmt = $conn->query("
    SELECT b.booking_id, b.user_id, b.tour_id, t.tour_package_id, b.travel_date 
    FROM bookings b
    JOIN tour_packages t ON b.tour_id = t.tour_package_id
    WHERE b.booking_status = 'completed'
");
$completedBookings = $stmt->fetchAll(PDO::FETCH_ASSOC);


$reviewTitles = [
    'Amazing experience!',
    'Highly recommended tour',
    'Unforgettable journey',
    'Great value for money',
    'Exceeded my expectations',
    'Wonderful memories',
    'A trip to remember',
    'Could have been better',
    'Mixed feelings about this tour',
    'Fantastic adventure'
];


$reviewTexts = [
    'This tour was absolutely amazing! The guides were knowledgeable and friendly, the accommodations were comfortable, and the itinerary was perfect. I would definitely recommend this tour to anyone looking for an unforgettable experience.',
    'I had a wonderful time on this tour. The destinations were beautiful, and the tour was well-organized. The only downside was that some activities felt a bit rushed. Overall, it was a great experience.',
    'This tour exceeded all my expectations. The guides went above and beyond to make sure everyone had a great time. The accommodations were luxurious, and the food was delicious. I can\'t wait to book another tour with this company!',
    'While the destinations were beautiful, I was disappointed with the accommodations and transportation. The hotels were not as advertised, and the bus was uncomfortable for long journeys. The guide was friendly but not very knowledgeable.',
    'This tour offered great value for money. We saw so many amazing places in a short amount of time. The guide was excellent and made sure everyone was having a good time. The accommodations were basic but clean and comfortable.',
    'I had an incredible experience on this tour. The itinerary was well-planned, and we had enough free time to explore on our own. The guide was passionate about the destinations and shared interesting facts and stories. Highly recommended!',
    'This tour was good but not great. Some activities were fantastic, while others were disappointing. The accommodations varied in quality, and the transportation was sometimes delayed. The guide was helpful but seemed inexperienced.',
    'I can\'t say enough good things about this tour! From start to finish, everything was perfectly organized. The guide was exceptional, the accommodations were comfortable, and the destinations were breathtaking. This was truly a trip of a lifetime.',
    'This tour was a mixed bag. The destinations were beautiful, but the pace was too rushed. We didn\'t have enough time to fully appreciate each place. The guide was knowledgeable but sometimes difficult to understand. The accommodations were decent.',
    'I had a fantastic time on this tour. The small group size made for a more personalized experience. The guide was friendly and accommodating, and the itinerary included a good mix of popular attractions and off-the-beaten-path gems.'
];


$tripTypes = ['family', 'couple', 'solo', 'friends', 'business'];


$reviews = [];

foreach ($completedBookings as $booking) {
    
    if (rand(1, 10) <= 8) {
        
        $overallRating = rand(3, 5); 
        $accommodationRating = rand(1, 5);
        $transportationRating = rand(1, 5);
        $valueRating = rand(1, 5);
        $guideRating = rand(1, 5);
        
        
        $reviewTitle = $reviewTitles[array_rand($reviewTitles)];
        $reviewText = $reviewTexts[array_rand($reviewTexts)];
        
        
        $tripDate = $booking['travel_date'];
        
        
        $tripType = $tripTypes[array_rand($tripTypes)];
        
        
        $recommend = ($overallRating >= 4) ? 1 : (rand(0, 1));
        
        $reviews[] = [
            'user_id' => $booking['user_id'],
            'tour_package_id' => $booking['tour_package_id'],
            'review_title' => $reviewTitle,
            'review_text' => $reviewText,
            'overall_rating' => $overallRating,
            'accommodation_rating' => $accommodationRating,
            'transportation_rating' => $transportationRating,
            'value_rating' => $valueRating,
            'guide_rating' => $guideRating,
            'trip_date' => $tripDate,
            'trip_type' => $tripType,
            'recommend' => $recommend
        ];
    }
}

try {
    
    $conn->beginTransaction();
    
    
    $stmt = $conn->prepare("INSERT INTO reviews (user_id, tour_package_id, review_title, review_text, overall_rating, accommodation_rating, transportation_rating, value_rating, guide_rating, trip_date, trip_type, recommend) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    foreach ($reviews as $review) {
        $stmt->execute([
            $review['user_id'],
            $review['tour_package_id'],
            $review['review_title'],
            $review['review_text'],
            $review['overall_rating'],
            $review['accommodation_rating'],
            $review['transportation_rating'],
            $review['value_rating'],
            $review['guide_rating'],
            $review['trip_date'],
            $review['trip_type'],
            $review['recommend']
        ]);
        echo "Inserted review for user ID: {$review['user_id']}, tour package ID: {$review['tour_package_id']}<br>";
    }
    
    
    $conn->commit();
    
    echo "<p>Successfully inserted " . count($reviews) . " reviews.</p>";
} catch(PDOException $e) {
    
    $conn->rollBack();
    echo "Error: " . $e->getMessage();
}
?>