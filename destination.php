<?php
// Start session if not already started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Include database connection
require_once 'connect.php';

// Check if user is logged in
$isLoggedIn = isset($_SESSION['user_id']);

// Initialize variables
$destination = null;
$relatedPackages = [];
$error = null;

// Get destination ID from URL parameter
$destinationId = isset($_GET['id']) ? intval($_GET['id']) : 0;
$destinationSlug = isset($_GET['slug']) ? $_GET['slug'] : '';

try {
    // If we have an ID, use it directly
    if ($destinationId > 0) {
        $stmt = $conn->prepare("SELECT * FROM destinations WHERE destination_id = :id");
        $stmt->bindParam(':id', $destinationId);
        $stmt->execute();
    } 
    // If we have a slug, use that instead
    elseif (!empty($destinationSlug)) {
        // Convert slug to destination name (e.g., "new-york" to "New York")
        $destinationName = str_replace('-', ' ', $destinationSlug);
        $destinationName = ucwords($destinationName); // Capitalize first letter of each word
        
        $stmt = $conn->prepare("SELECT * FROM destinations WHERE LOWER(REPLACE(destination_name, ' ', '-')) = :slug");
        $stmt->bindParam(':slug', $destinationSlug);
        $stmt->execute();
    } else {
        // No valid parameter provided
        $error = "No destination specified";
    }
    
    // If we executed a query, get the result
    if (isset($stmt) && $stmt->rowCount() > 0) {
        $destination = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Get related tour packages for this destination
        $packagesStmt = $conn->prepare("
            SELECT * FROM tour_packages 
            WHERE destination_id = :destination_id 
            AND tour_status = 'available'
            ORDER BY price ASC
        ");
        $packagesStmt->bindParam(':destination_id', $destination['destination_id']);
        $packagesStmt->execute();
        $relatedPackages = $packagesStmt->fetchAll(PDO::FETCH_ASSOC);
    } else if (!$error) {
        $error = "Destination not found";
    }
} catch(PDOException $e) {
    error_log("Error fetching destination: " . $e->getMessage(), 0);
    $error = "An error occurred while retrieving destination information";
}

// Get weather data (this would typically come from an API)
$weather = [
    'temperature' => '25°C',
    'condition' => 'Sunny',
    'humidity' => '65%',
    'best_time' => 'April to October'
];

// Function to get random attractions (in a real app, these would come from the database)
function getAttractions($city) {
    $attractions = [
        'Paris' => [
            ['name' => 'Eiffel Tower', 'description' => 'Iconic iron tower offering city views.'],
            ['name' => 'Louvre Museum', 'description' => 'World\'s largest art museum and historic monument.'],
            ['name' => 'Notre-Dame Cathedral', 'description' => 'Medieval Catholic cathedral known for its Gothic architecture.'],
            ['name' => 'Champs-Élysées', 'description' => 'Famous avenue known for luxury shops and cafes.']
        ],
        'Rome' => [
            ['name' => 'Colosseum', 'description' => 'Ancient amphitheater used for gladiatorial contests.'],
            ['name' => 'Vatican City', 'description' => 'Independent city-state and headquarters of the Roman Catholic Church.'],
            ['name' => 'Trevi Fountain', 'description' => 'Iconic 18th-century fountain known for coin-tossing tradition.'],
            ['name' => 'Roman Forum', 'description' => 'Ancient government buildings from the Roman Empire.']
        ],
        'New York' => [
            ['name' => 'Statue of Liberty', 'description' => 'Famous copper statue symbolizing freedom and democracy.'],
            ['name' => 'Empire State Building', 'description' => 'Iconic 102-story skyscraper with observation decks.'],
            ['name' => 'Central Park', 'description' => 'Urban park spanning 843 acres in the heart of Manhattan.'],
            ['name' => 'Times Square', 'description' => 'Major commercial intersection known for its bright lights and billboards.']
        ],
        'Tokyo' => [
            ['name' => 'Tokyo Skytree', 'description' => 'Tallest tower in Japan offering panoramic views.'],
            ['name' => 'Senso-ji Temple', 'description' => 'Ancient Buddhist temple in Asakusa.'],
            ['name' => 'Shibuya Crossing', 'description' => 'Famous pedestrian scramble crossing.'],
            ['name' => 'Meiji Shrine', 'description' => 'Shinto shrine dedicated to Emperor Meiji and Empress Shoken.']
        ],
        'default' => [
            ['name' => 'City Center', 'description' => 'The vibrant heart of the city.'],
            ['name' => 'Local Museum', 'description' => 'Showcasing the rich history and culture.'],
            ['name' => 'Main Square', 'description' => 'A gathering place for locals and tourists alike.'],
            ['name' => 'Historic District', 'description' => 'Preserved architecture from the city\'s past.']
        ]
    ];
    
    return isset($attractions[$city]) ? $attractions[$city] : $attractions['default'];
}

// Get travel tips (in a real app, these would come from the database)
$travelTips = [
    'Best time to visit is during the spring and fall seasons for mild weather.',
    'Public transportation is the most efficient way to get around.',
    'Local currency is widely accepted, but credit cards are convenient for most purchases.',
    'Try the local cuisine at authentic restaurants away from tourist areas.',
    'Book accommodations in advance, especially during peak tourist season.'
];

// Page title
$pageTitle = $destination ? $destination['destination_name'] . ', ' . $destination['city'] : 'Destination Details';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?> - EXPLORE AND MORE</title>
    <link rel="stylesheet" href="style.css">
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

        /* Enhanced Header - Styled like register page with bold blue */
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
            justify-content: center;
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

        /* Enhanced Navigation */
        nav {
            position: fixed;
            width: 100%;
            top: 95px;
            z-index: 999;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.95), rgba(248, 250, 252, 0.95));
            backdrop-filter: blur(20px);
            box-shadow: 0 8px 32px rgba(0, 102, 204, 0.15);
            border-bottom: 1px solid rgba(0, 102, 204, 0.1);
        }

        nav .container {
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 18px 5%;
            max-width: 1200px;
            margin: 0 auto;
        }

        nav ul {
            display: flex;
            list-style: none;
            gap: 35px;
        }

        nav ul li a {
            text-decoration: none;
            color: var(--text-dark);
            font-weight: 600;
            font-size: 1.05rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            padding: 12px 20px;
            border-radius: 12px;
            background: linear-gradient(135deg, transparent, transparent);
        }

        nav ul li a::before {
            content: '';
            position: absolute;
            bottom: 0;
            left: 50%;
            width: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-gold));
            transition: all 0.3s ease;
            transform: translateX(-50%);
            border-radius: 2px;
        }

        nav ul li a:hover,
        nav ul li a.active {
            color: var(--primary-blue);
            background: linear-gradient(135deg, rgba(0, 102, 204, 0.1), rgba(0, 102, 204, 0.05));
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 102, 204, 0.2);
        }

        nav ul li a:hover::before,
        nav ul li a.active::before {
            width: 80%;
        }

        nav ul li a[href="my-bookings.php"] {
            color: var(--primary-blue) !important;
            font-weight: 700;
            position: relative;
            background: linear-gradient(135deg, rgba(0, 102, 204, 0.15), rgba(0, 102, 204, 0.1));
        }

        nav ul li a[href="my-bookings.php"]:after {
            content: "NEW";
            position: absolute;
            top: -8px;
            right: -10px;
            background: linear-gradient(135deg, #ff6b6b, #ff5252);
            color: white;
            font-size: 10px;
            padding: 3px 8px;
            border-radius: 12px;
            font-weight: bold;
            animation: bounce 2s infinite;
            box-shadow: 0 4px 15px rgba(255, 107, 107, 0.4);
        }

        @keyframes bounce {
            0%, 20%, 50%, 80%, 100% { transform: translateY(0); }
            40% { transform: translateY(-5px); }
            60% { transform: translateY(-3px); }
        }

        /* Enhanced Auth Buttons */
        .auth-buttons {
            position: fixed;
            top: 25px;
            right: 25px;
            z-index: 1001;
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

        .btn-outline {
            background: rgba(255, 255, 255, 0.9);
            color: var(--primary-blue);
            border: 2px solid var(--primary-blue);
            backdrop-filter: blur(10px);
        }

        .btn-outline:hover {
            background: var(--primary-blue);
            color: var(--text-light);
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(0, 102, 204, 0.4);
        }

        /* Enhanced Dashboard Section Styles - Bold Blue Theme */
        .user-dashboard {
            background: linear-gradient(135deg, var(--primary-blue-gradient-start) 0%, var(--primary-blue-gradient-end) 100%);
            padding: 80px 0;
            margin: 40px 0;
            position: relative;
            overflow: hidden;
        }

        .user-dashboard::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: 
                radial-gradient(circle at 20% 80%, rgba(255, 215, 0, 0.1) 0%, transparent 50%),
                radial-gradient(circle at 80% 20%, rgba(255, 255, 255, 0.1) 0%, transparent 50%);
            z-index: 1;
        }

        .user-dashboard .section-header {
            text-align: center;
            margin-bottom: 50px;
            position: relative;
            z-index: 2;
        }

        .user-dashboard .section-header h2 {
            color: white;
            margin-bottom: 15px;
            font-size: 3rem;
            font-weight: 700;
            text-shadow: 2px 2px 8px rgba(0, 0, 0, 0.3);
            background: linear-gradient(135deg, #ffffff, #f0f8ff);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            letter-spacing: -1px;
        }

        .user-dashboard .section-header p {
            color: rgba(255,255,255,0.95);
            font-size: 1.3rem;
            font-weight: 400;
            text-shadow: 1px 1px 3px rgba(0, 0, 0, 0.2);
        }

        .dashboard-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 40px;
            max-width: 1000px;
            margin: 0 auto;
            position: relative;
            z-index: 2;
        }

        .dashboard-card {
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.98), rgba(248, 250, 252, 0.95));
            backdrop-filter: blur(20px);
            padding: 45px 30px;
            border-radius: 25px;
            text-align: center;
            box-shadow: 
                0 20px 60px rgba(0, 0, 0, 0.15),
                0 8px 32px rgba(0, 102, 204, 0.1);
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .dashboard-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-gold), var(--primary-blue));
            background-size: 200% 100%;
            animation: shimmer 3s ease-in-out infinite;
        }

        .dashboard-card::after {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(0, 102, 204, 0.05), transparent);
            transition: left 0.6s ease;
        }

        .dashboard-card:hover::after {
            left: 100%;
        }

        .dashboard-card:hover {
            transform: translateY(-12px) scale(1.02);
            box-shadow: 
                0 30px 80px rgba(0, 0, 0, 0.2),
                0 15px 50px rgba(0, 102, 204, 0.2);
        }

        .dashboard-card .card-icon {
            font-size: 4rem;
            margin-bottom: 25px;
            display: block;
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-gold));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            text-shadow: 2px 2px 8px rgba(0, 102, 204, 0.2);
        }

        .dashboard-card h3 {
            color: var(--primary-blue);
            margin-bottom: 20px;
            font-size: 1.6rem;
            font-weight: 700;
            letter-spacing: -0.5px;
        }

        .dashboard-card p {
            color: #64748b;
            margin-bottom: 30px;
            line-height: 1.7;
            font-size: 1.05rem;
            font-weight: 400;
        }

        .dashboard-card .btn {
            width: 100%;
            padding: 15px 25px;
            font-weight: 700;
            font-size: 1.05rem;
            border-radius: 15px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            background: linear-gradient(135deg, var(--primary-blue), var(--primary-blue-dark));
            color: white;
            border: none;
            box-shadow: 0 8px 25px rgba(0, 102, 204, 0.3);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .dashboard-card .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(0, 102, 204, 0.4);
        }

        /* Additional styles for destination page */
        .destination-hero {
            position: relative;
            height: 500px;
            background-size: cover;
            background-position: center;
            color: white;
            display: flex;
            align-items: flex-end;
            margin-top: 160px;
        }
        
        .destination-hero::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(to bottom, rgba(0,0,0,0.1) 0%, rgba(0,0,0,0.7) 100%);
        }
        
        .destination-hero-content {
            position: relative;
            padding: 40px;
            width: 100%;
        }
        
        .destination-hero h1 {
            font-size: 3rem;
            margin-bottom: 10px;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.5);
        }
        
        .destination-hero p {
            font-size: 1.2rem;
            max-width: 800px;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.5);
        }
        
        .destination-content {
            padding: 40px 0;
        }
        
        .destination-description {
            margin-bottom: 40px;
            font-size: 1.1rem;
            line-height: 1.8;
        }
        
        .destination-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 30px;
        }
        
        .destination-main {
            padding-right: 20px;
        }
        
        .destination-sidebar {
            background-color: #f8f9fa;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .sidebar-section {
            margin-bottom: 30px;
        }
        
        .sidebar-section h3 {
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid #e1e4e8;
            color: #0066cc;
        }
        
        .weather-info {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .weather-icon {
            font-size: 2.5rem;
            margin-right: 15px;
            color: #0066cc;
        }
        
        .weather-details p {
            margin: 5px 0;
        }
        
        .travel-tips li {
            margin-bottom: 10px;
            padding-left: 20px;
            position: relative;
        }
        
        .travel-tips li::before {
            content: '\f0eb';
            font-family: 'Font Awesome 5 Free';
            font-weight: 900;
            position: absolute;
            left: 0;
            color: #0066cc;
        }
        
        .packages-section {
            margin-bottom: 40px;
        }
        
        .error-container {
            text-align: center;
            padding: 100px 20px;
            margin-top: 160px;
        }
        
        .error-container h2 {
            font-size: 2rem;
            color: #dc3545;
            margin-bottom: 20px;
        }
        
        .error-container p {
            font-size: 1.1rem;
            margin-bottom: 30px;
            color: #666;
        }
        
        .btn-back {
            display: inline-block;
            padding: 10px 20px;
            background-color: #0066cc;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            transition: background-color 0.3s ease;
        }
        
        .btn-back:hover {
            background-color: #0055aa;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .auth-buttons {
                position: relative;
                top: auto;
                right: auto;
                margin: 10px 0;
                justify-content: center;
            }

            nav {
                position: relative;
                top: auto;
            }

            nav ul {
                flex-direction: column;
                gap: 10px;
                text-align: center;
            }

            .dashboard-grid {
                grid-template-columns: 1fr !important;
                gap: 25px !important;
                padding: 0 20px;
            }

            .user-dashboard .section-header h2 {
                font-size: 2.2rem;
            }

            .dashboard-card {
                padding: 35px 25px;
            }

            nav ul li a[href="my-bookings.php"]:after {
                display: none;
            }

            header .container {
                padding: 20px 5%;
            }

            .logo h1 {
                font-size: 2rem;
            }

            .logo-icon {
                font-size: 2rem;
            }

            .destination-grid {
                grid-template-columns: 1fr;
            }
            
            .destination-main {
                padding-right: 0;
            }
            
            .destination-hero {
                height: 400px;
            }
            
            .destination-hero h1 {
                font-size: 2.5rem;
            }
        }

        @media (max-width: 480px) {
            .dashboard-grid {
                padding: 0 15px;
            }
            
            .user-dashboard {
                padding: 60px 0;
            }

            .user-dashboard .section-header h2 {
                font-size: 1.8rem;
            }

            .dashboard-card {
                padding: 30px 20px;
            }

            .destination-hero {
                height: 300px;
            }
            
            .destination-hero-content {
                padding: 20px;
            }
            
            .destination-hero h1 {
                font-size: 2rem;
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
        </div>
    </header>

    <!-- Enhanced Navigation -->
    <nav>
        <div class="container">
            <ul>
                <li><a href="index.php#home">Home</a></li>
                <li><a href="index.php#destinations" class="active">Destinations</a></li>
                <li><a href="index.php#packages">Tour Packages</a></li>
                <li><a href="index.php#ola">About Us</a></li> 
                <li><a href="index.php#contact">Contact</a></li>
                <?php if ($isLoggedIn): ?>
                    <li><a href="my-bookings.php">
                        <i class="fas fa-suitcase-rolling"></i> My Bookings
                    </a></li>
                <?php endif; ?>
            </ul>
        </div>
    </nav>

    <!-- Enhanced Auth Buttons -->
    <div class="auth-buttons">
        <?php if ($isLoggedIn): ?>
            <a href="logout.php" class="btn btn-primary">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        <?php else: ?>
            <a href="login.php" class="btn btn-primary">
                <i class="fas fa-sign-in-alt"></i> Login
            </a>
            <a href="register.php" class="btn btn-outline">
                <i class="fas fa-user-plus"></i> Register
            </a>
        <?php endif; ?>
    </div>

    <!-- Main Content -->
    <?php if ($error): ?>
        <!-- Error Message -->
        <div class="error-container">
            <h2>Oops! Something went wrong</h2>
            <p><?php echo htmlspecialchars($error); ?></p>
            <a href="index.php#destinations" class="btn-back">Back to Destinations</a>
        </div>
    <?php else: ?>
        <!-- Destination Hero Section -->
        <section class="destination-hero" style="background-image: url('<?php echo htmlspecialchars($destination['image_url'] ?: '/placeholder.svg?height=500&width=1200'); ?>');">
            <div class="destination-hero-content">
                <h1><?php echo htmlspecialchars($destination['destination_name']); ?>, <?php echo htmlspecialchars($destination['city']); ?></h1>
                <p>Explore one of the world's most captivating destinations</p>
            </div>
        </section>

        <!-- Enhanced User Dashboard Section (For logged-in users) - Bold Blue Theme -->
        <?php if ($isLoggedIn): ?>
        <section class="user-dashboard" style="background-image: url(images/destinations/welcome.jpg); background-size: cover; background-position: center;">
            <div class="container">    
                <div class="section-header">
                    <h2>Welcome to <?php echo htmlspecialchars($destination['destination_name']); ?>!</h2>
                    <p>Explore this amazing destination and plan your perfect trip</p>
                </div>   
                
                <div class="dashboard-grid">
                    <div class="dashboard-card">
                        <span class="card-icon">🧳</span>
                        <h3>Book This Destination</h3>
                        <p>Ready to explore <?php echo htmlspecialchars($destination['destination_name']); ?>? Book your tour now!</p>
                        <a href="booking-form.php?destination=<?php echo $destination['destination_id']; ?>" class="btn btn-primary">
                            <i class="fas fa-calendar-check"></i> Book Now
                        </a>
                    </div>
                    
                    <div class="dashboard-card">
                        <span class="card-icon">⭐</span>
                        <h3>Share Your Experience</h3>
                        <p>Been to <?php echo htmlspecialchars($destination['destination_name']); ?> before? Share your thoughts!</p>
                        <a href="reviews-form.php?destination=<?php echo $destination['destination_id']; ?>" class="btn btn-primary">
                            <i class="fas fa-star"></i> Write Review
                        </a>
                    </div>
                    
                    <div class="dashboard-card">
                        <span class="card-icon">📋</span>
                        <h3>My Bookings</h3>
                        <p>View and manage all your travel bookings in one place</p>
                        <a href="my-bookings.php" class="btn btn-primary">
                            <i class="fas fa-suitcase-rolling"></i> View Bookings
                        </a>
                    </div>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <!-- Destination Content -->
        <div class="container destination-content">
            <div class="destination-grid">
                <div class="destination-main">
                    <!-- Description -->
                    <div class="destination-description">
                        <?php echo nl2br(htmlspecialchars($destination['description'])); ?>
                    </div>
                    
                    <!-- Booking and Review Buttons (Center) -->
                    <div class="packages-section">  
                        <h2>Book Your Tour</h2>
                        <p>Ready to explore <?php echo htmlspecialchars($destination['destination_name']); ?>? Book your tour now or share your experience with others.</p>
                        <div style="display: flex; justify-content: center; gap: 20px; margin-top: 30px;">
                            <a href="booking-form.php" class="btn btn-primary" style="padding: 15px 30px; font-size: 18px;">
                                <i class="fas fa-calendar-check"></i> Book Now
                            </a>
                            <a href="reviews-form.php" class="btn btn-outline" style="padding: 15px 30px; font-size: 18px;">
                                <i class="fas fa-star"></i> Write a Review
                            </a>
                        </div>
                    </div>
                </div>
                
                <div class="destination-sidebar">
                    <!-- Weather Information -->
                    <div class="sidebar-section">
                        <h3>Weather & Climate</h3>
                        <div class="weather-info">
                            <div class="weather-icon">
                                <i class="fas fa-sun"></i>
                            </div>
                            <div class="weather-details">
                                <p><strong>Current:</strong> <?php echo $weather['temperature']; ?>, <?php echo $weather['condition']; ?></p>
                                <p><strong>Humidity:</strong> <?php echo $weather['humidity']; ?></p>
                                <p><strong>Best Time to Visit:</strong> <?php echo $weather['best_time']; ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Travel Tips -->
                    <div class="sidebar-section">
                        <h3>Travel Tips</h3>
                        <ul class="travel-tips">
                            <?php foreach ($travelTips as $tip): ?>
                                <li><?php echo htmlspecialchars($tip); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    
                    <!-- Booking and Review Buttons -->
                    <div class="sidebar-section">
                        <h3>Tour Actions</h3>
                        <a href="booking-form.php" class="btn btn-primary" style="width: 100%; padding: 10px; background-color: #0066cc; color: white; border: none; border-radius: 4px; cursor: pointer; display: block; text-align: center; margin-bottom: 15px; text-decoration: none;">
                            <i class="fas fa-calendar-check"></i> Book Now
                        </a>
                        <a href="reviews-form.php" class="btn btn-outline" style="width: 100%; padding: 10px; background-color: white; color: #0066cc; border: 1px solid #0066cc; border-radius: 4px; cursor: pointer; display: block; text-align: center; text-decoration: none;">
                            <i class="fas fa-star"></i> Write a Review
                        </a>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Footer -->
    <footer style="background: #1a1a1a; color: white; padding: 60px 0 20px;">
        <div class="container">
            <div class="footer-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 40px; margin-bottom: 40px;">
                <div class="footer-about">
                    <h3 style="font-size: 1.5rem; margin-bottom: 20px;">EXPLORE AND MORE</h3>
                    <p style="color: #ccc; margin-bottom: 25px; line-height: 1.6;">We are dedicated to providing exceptional travel experiences that create lasting memories for our customers.</p>
                    <div class="social-links" style="display: flex; gap: 15px;">
                        <a href="#" style="color: #ccc; font-size: 1.5rem; transition: color 0.3s ease;"><i class="fab fa-facebook-f"></i></a>
                        <a href="#" style="color: #ccc; font-size: 1.5rem; transition: color 0.3s ease;"><i class="fab fa-twitter"></i></a>
                        <a href="#" style="color: #ccc; font-size: 1.5rem; transition: color 0.3s ease;"><i class="fab fa-instagram"></i></a>
                        <a href="#" style="color: #ccc; font-size: 1.5rem; transition: color 0.3s ease;"><i class="fab fa-linkedin-in"></i></a>
                    </div>
                </div>
                <div class="footer-links">
                    <h3 style="font-size: 1.3rem; margin-bottom: 20px;">Quick Links</h3>
                    <ul style="list-style: none; padding: 0;">
                        <li style="margin-bottom: 10px;"><a href="index.php#home" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">Home</a></li>
                        <li style="margin-bottom: 10px;"><a href="index.php#destinations" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">Destinations</a></li>
                        <li style="margin-bottom: 10px;"><a href="index.php#packages" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">Tour Packages</a></li>
                        <li style="margin-bottom: 10px;"><a href="index.php#ola" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">About Us</a></li>
                        <li style="margin-bottom: 10px;"><a href="index.php#contact" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">Contact</a></li>
                        <?php if ($isLoggedIn): ?>
                            <li style="margin-bottom: 10px;"><a href="my-bookings.php" style="color: var(--primary-blue); font-weight: bold; text-decoration: none; transition: color 0.3s ease;">My Bookings</a></li>
                        <?php endif; ?>
                    </ul>
                </div>
                <div class="footer-links">
                    <h3 style="font-size: 1.3rem; margin-bottom: 20px;">Support</h3>
                    <ul style="list-style: none; padding: 0;">
                        <li style="margin-bottom: 10px;"><a href="#" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">FAQ</a></li>
                        <li style="margin-bottom: 10px;"><a href="#" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">Terms & Conditions</a></li>
                        <li style="margin-bottom: 10px;"><a href="#" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">Privacy Policy</a></li>
                        <li style="margin-bottom: 10px;"><a href="#" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">Booking Policy</a></li>
                        <li style="margin-bottom: 10px;"><a href="#" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">Help Center</a></li>
                        <?php if ($isLoggedIn): ?>
                            <li style="margin-bottom: 10px;"><a href="profile.php" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">My Profile</a></li>
                            <li style="margin-bottom: 10px;"><a href="booking-history.php" style="color: #ccc; text-decoration: none; transition: color 0.3s ease;">Booking History</a></li>
                        <?php endif; ?>
                    </ul>
                </div>
                <div class="footer-contact">
                    <h3 style="font-size: 1.3rem; margin-bottom: 20px;">Contact Us</h3>
                    <p style="color: #ccc; margin-bottom: 10px; display: flex; align-items: center; gap: 10px;"><i class="fas fa-map-marker-alt"></i> 123 Travel Street, City, Country</p>
                    <p style="color: #ccc; margin-bottom: 10px; display: flex; align-items: center; gap: 10px;"><i class="fas fa-phone-alt"></i> +1 234 567 890</p>
                    <p style="color: #ccc; margin-bottom: 10px; display: flex; align-items: center; gap: 10px;"><i class="fas fa-envelope"></i> info@exploreandmore.com</p>
                </div>
            </div>
            <div class="footer-bottom" style="border-top: 1px solid #333; padding-top: 20px; text-align: center;">
                <p style="color: #999;">&copy; <?php echo date('Y'); ?> EXPLORE AND MORE. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <script>
        // Enhanced JavaScript functionality
        document.addEventListener("DOMContentLoaded", function() {
            // Dashboard Cards Hover Effects
            const dashboardCards = document.querySelectorAll(".dashboard-card");
            dashboardCards.forEach((card) => {
                card.addEventListener("mouseenter", function () {
                    this.style.transform = "translateY(-12px) scale(1.02)";
                    this.style.boxShadow = "0 30px 80px rgba(0, 0, 0, 0.2), 0 15px 50px rgba(0, 102, 204, 0.2)";
                });

                card.addEventListener("mouseleave", function () {
                    this.style.transform = "translateY(0) scale(1)";
                    this.style.boxShadow = "0 20px 60px rgba(0, 0, 0, 0.15), 0 8px 32px rgba(0, 102, 204, 0.1)";
                });
            });

            // Add ripple effect to buttons
            document.querySelectorAll('.btn, .btn-primary, .btn-outline').forEach(button => {
                button.addEventListener('click', function(e) {
                    const ripple = document.createElement('span');
                    const rect = this.getBoundingClientRect();
                    const size = Math.max(rect.width, rect.height);
                    const x = e.clientX - rect.left - size / 2;
                    const y = e.clientY - rect.top - size / 2;
                    
                    ripple.className = 'ripple';
                    ripple.style.width = ripple.style.height = size + 'px';
                    ripple.style.left = x + 'px';
                    ripple.style.top = y + 'px';
                    ripple.style.position = 'absolute';
                    ripple.style.borderRadius = '50%';
                    ripple.style.background = 'rgba(255, 255, 255, 0.3)';
                    ripple.style.transform = 'scale(0)';
                    ripple.style.animation = 'ripple-animation 0.6s linear';
                    ripple.style.pointerEvents = 'none';
                    
                    this.style.position = 'relative';
                    this.style.overflow = 'hidden';
                    this.appendChild(ripple);
                    
                    setTimeout(() => {
                        ripple.remove();
                    }, 600);
                });
            });

            // Smooth scrolling for navigation links
            document.querySelectorAll('a[href^="#"]').forEach(anchor => {
                anchor.addEventListener('click', function (e) {
                    e.preventDefault();
                    const target = document.querySelector(this.getAttribute('href'));
                    if (target) {
                        target.scrollIntoView({
                            behavior: 'smooth',
                            block: 'start'
                        });
                    }
                });
            });

            console.log('Enhanced destination page JavaScript loaded successfully!');
        });

        // Add CSS for ripple animation
        const style = document.createElement('style');
        style.textContent = `
            @keyframes ripple-animation {
                to {
                    transform: scale(4);
                    opacity: 0;
                }
            }
        `;
        document.head.appendChild(style);
    </script>
</body>
</html>
