<?php

require_once 'connect.php';


$destinations = [  //this is it 
    [
        'destination_name' => 'Paris',
        'city' => 'Paris',
        'description' => 'Paris, France\'s capital, is a major European city and a global center for art, fashion, gastronomy and culture. Its 19th-century cityscape is crisscrossed by wide boulevards and the River Seine. Beyond such landmarks as the Eiffel Tower and the 12th-century, Gothic Notre-Dame cathedral, the city is known for its cafe culture and designer boutiques along the Rue du Faubourg Saint-Honoré.',
        'image_url' => 'images/destinations/paris.jpg'
    ],
    [
        'destination_name' => 'Rome',
        'city' => 'Rome',
        'description' => 'Rome, Italy\'s capital, is a sprawling, cosmopolitan city with nearly 3,000 years of globally influential art, architecture and culture on display. Ancient ruins such as the Forum and the Colosseum evoke the power of the former Roman Empire. Vatican City, headquarters of the Roman Catholic Church, has St. Peter\'s Basilica and the Vatican Museums, which house masterpieces such as Michelangelo\'s Sistine Chapel frescoes.',
        'image_url' => 'images/destinations/rome.jpg'
    ],
    [
        'destination_name' => 'Tokyo',
        'city' => 'Tokyo',
        'description' => 'Tokyo, Japan\'s busy capital, mixes the ultramodern and the traditional, from neon-lit skyscrapers to historic temples. The opulent Meiji Shinto Shrine is known for its towering gate and surrounding woods. The Imperial Palace sits amid large public gardens. The city\'s many museums offer exhibits ranging from classical art (in the Tokyo National Museum) to a reconstructed kabuki theater (in the Edo-Tokyo Museum).',
        'image_url' => 'images/destinations/tokyo.jpg'
    ],
    [
        'destination_name' => 'New York',
        'city' => 'New York',
        'description' => 'New York City comprises 5 boroughs sitting where the Hudson River meets the Atlantic Ocean. At its core is Manhattan, a densely populated borough that\'s among the world\'s major commercial, financial and cultural centers. Its iconic sites include skyscrapers such as the Empire State Building and sprawling Central Park. Broadway theater is staged in neon-lit Times Square.',
        'image_url' => 'images/destinations/newyork.jpg'
    ],
    [
        'destination_name' => 'Sydney',
        'city' => 'Sydney',
        'description' => 'Sydney, capital of New South Wales and one of Australia\'s largest cities, is best known for its harbourfront Sydney Opera House, with a distinctive sail-like design. Massive Darling Harbour and the smaller Circular Quay port are hubs of waterside life, with the arched Harbour Bridge and esteemed Royal Botanic Garden nearby. Sydney Tower\'s outdoor platform, the Skywalk, offers 360-degree views of the city and suburbs.',
        'image_url' => 'images/destinations/sydney.jpg'
    ],
    [
        'destination_name' => 'Cairo',
        'city' => 'Cairo',
        'description' => 'Cairo, Egypt\'s sprawling capital, is set on the Nile River. At its heart is Tahrir Square and the vast Egyptian Museum, a trove of antiquities including royal mummies and gilded King Tutankhamun artifacts. Nearby, Giza is the site of the iconic pyramids and Great Sphinx, dating to the 26th century BC. In Gezira Island\'s leafy Zamalek district, 187m Cairo Tower affords panoramic city views.',
        'image_url' => 'images/destinations/cairo.jpg'
    ],
    [
        'destination_name' => 'Rio de Janeiro',
        'city' => 'Rio de Janeiro',
        'description' => 'Rio de Janeiro is a huge seaside city in Brazil, famed for its Copacabana and Ipanema beaches, 38m Christ the Redeemer statue atop Mount Corcovado and for Sugarloaf Mountain, a granite peak with cable cars to its summit. The city is also known for its sprawling favelas (shanty towns). Its raucous Carnaval festival, featuring parade floats, flamboyant costumes and samba dancers, is considered the world\'s largest.',
        'image_url' => 'images/destinations/rio.jpg'
    ],
    [
        'destination_name' => 'Santorini',
        'city' => 'Santorini',
        'description' => 'Santorini is one of the Cyclades islands in the Aegean Sea. It was devastated by a volcanic eruption in the 16th century BC, forever shaping its rugged landscape. The whitewashed, cubiform houses of its 2 principal towns, Fira and Oia, cling to cliffs above an underwater caldera (crater). They overlook the sea, small islands to the west and beaches made up of black, red and white lava pebbles.',
        'image_url' => 'images/destinations/santorini.jpg'
    ],
    [
        'destination_name' => 'Machu Picchu',
        'city' => 'Cusco',
        'description' => 'Machu Picchu is an Incan citadel set high in the Andes Mountains in Peru, above the Urubamba River valley. Built in the 15th century and later abandoned, it\'s renowned for its sophisticated dry-stone walls that fuse huge blocks without the use of mortar, intriguing buildings that play on astronomical alignments and panoramic views. Its exact former use remains a mystery.',
        'image_url' => 'images/destinations/machupicchu.jpg'
    ],
    [
        'destination_name' => 'Bali',
        'city' => 'Denpasar',
        'description' => 'Bali is an Indonesian island known for its forested volcanic mountains, iconic rice paddies, beaches and coral reefs. The island is home to religious sites such as cliffside Uluwatu Temple. To the south, the beachside city of Kuta has lively bars, while Seminyak, Sanur and Nusa Dua are popular resort towns. The island is also known for its yoga and meditation retreats.',
        'image_url' => 'images/destinations/bali.jpg'
    ]
];

try {
    
    $conn->beginTransaction();
    
    $stmt = $conn->prepare("INSERT INTO destinations (destination_name, city, description, image_url) VALUES (?, ?, ?, ?)");
    
    foreach ($destinations as $destination) {
        $stmt->execute([
            $destination['destination_name'],
            $destination['city'],
            $destination['description'],
            $destination['image_url']
        ]);
        echo "Inserted destination: {$destination['destination_name']}<br>";
    }
    
    
    $conn->commit();
    
    echo "<p>Successfully inserted " . count($destinations) . " destinations.</p>";
} catch(PDOException $e) {
    
    $conn->rollBack();
    echo "Error: " . $e->getMessage();
}
?>