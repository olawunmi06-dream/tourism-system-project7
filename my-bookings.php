<?php
// Start session
session_start();

// Include database connection
require_once 'connect.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$user_id = $_SESSION['user_id'];

// Check if user has any bookings - NEW ACCESS CONTROL
$check_bookings_sql = "SELECT COUNT(*) as booking_count FROM bookings WHERE user_id = :user_id";
$check_stmt = $conn->prepare($check_bookings_sql);
$check_stmt->bindParam(':user_id', $user_id);
$check_stmt->execute();
$booking_check = $check_stmt->fetch(PDO::FETCH_ASSOC);

// If user has no bookings, redirect them to booking form with message
if ($booking_check['booking_count'] == 0) {
    $_SESSION['access_message'] = "You need to complete at least one booking to access the My Bookings page.";
    header('Location: booking-form.php');
    exit();
}

// Get filter parameters
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';
$date_filter = isset($_GET['date']) ? $_GET['date'] : 'all';
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

// Build query with filters (MODIFIED: b.tour_package_id in JOIN)
$sql = "SELECT b.*,
               tp.tour_package_name, tp.duration,
               d.destination_name, d.city,
               a.name as accommodation_name, a.address as accommodation_address,
               t.type as transport_type, t.departure_location, t.arrival_location,
               p.payment_method, p.payment_status, p.payment_date
        FROM bookings b
        LEFT JOIN tour_packages tp ON b.tour_package_id = tp.tour_package_id
        LEFT JOIN destinations d ON tp.destination_id = d.destination_id
        LEFT JOIN accommodations a ON b.accommodation_id = a.accommodation_id
        LEFT JOIN transport t ON b.transport_id = t.transport_id
        LEFT JOIN payments p ON b.booking_id = p.booking_id
        WHERE b.user_id = :user_id";

$params = [':user_id' => $user_id];

// Add status filter
if ($status_filter !== 'all') {
    $sql .= " AND b.booking_status = :status";
    $params[':status'] = $status_filter;
}

// Add date filter
if ($date_filter !== 'all') {
    switch ($date_filter) {
        case 'upcoming':
            $sql .= " AND b.travel_date >= CURDATE()";
            break;
        case 'past':
            $sql .= " AND b.travel_date < CURDATE()";
            break;
        case 'this_month':
            $sql .= " AND MONTH(b.travel_date) = MONTH(CURDATE()) AND YEAR(b.travel_date) = YEAR(CURDATE())";
            break;
    }
}

// Add search filter (MODIFIED: Searches tour name, destination, city, special request, or tour guide)
if (!empty($search)) {
    $sql .= " AND (tp.tour_package_name LIKE :search OR d.destination_name LIKE :search OR d.city LIKE :search OR b.special_request LIKE :search OR b.tour_guide LIKE :search)";
    $params[':search'] = "%$search%";
}

$sql .= " ORDER BY b.created_at DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get booking statistics
$stats_sql = "SELECT
                COUNT(*) as total_bookings,
                SUM(CASE WHEN booking_status = 'confirmed' THEN 1 ELSE 0 END) as confirmed_bookings,
                SUM(CASE WHEN booking_status = 'pending' THEN 1 ELSE 0 END) as pending_bookings,
                SUM(CASE WHEN booking_status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_bookings,
                SUM(total_price) as total_spent,
                COUNT(CASE WHEN travel_date >= CURDATE() THEN 1 END) as upcoming_trips,
                COUNT(CASE WHEN travel_date < CURDATE() THEN 1 END) as completed_trips
              FROM bookings WHERE user_id = :user_id";

$stats_stmt = $conn->prepare($stats_sql);
$stats_stmt->bindParam(':user_id', $user_id);
$stats_stmt->execute();
$stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);

// Get user's travel achievements
$achievements = [];
if ($stats['total_bookings'] >= 1) $achievements[] = "First Adventure";
if ($stats['total_bookings'] >= 5) $achievements[] = "Explorer";
if ($stats['total_bookings'] >= 10) $achievements[] = "Wanderer";
if ($stats['total_spent'] >= 5000) $achievements[] = "Premium Traveler";
if ($stats['completed_trips'] >= 3) $achievements[] = "Experienced Traveler";

// Get next upcoming trip (MODIFIED: b.tour_package_id in JOIN)
$next_trip_sql = "SELECT b.*, tp.tour_package_name, d.destination_name, d.city
                  FROM bookings b
                  LEFT JOIN tour_packages tp ON b.tour_package_id = tp.tour_package_id
                  LEFT JOIN destinations d ON tp.destination_id = d.destination_id
                  WHERE b.user_id = :user_id AND b.travel_date >= CURDATE() AND b.booking_status = 'confirmed'
                  ORDER BY b.travel_date ASC LIMIT 1";

$next_trip_stmt = $conn->prepare($next_trip_sql);
$next_trip_stmt->bindParam(':user_id', $user_id);
$next_trip_stmt->execute();
$next_trip = $next_trip_stmt->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Bookings - EXPLORE AND MORE</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        :root {
            --text-light: #ffffff;
            --accent-gold: #FFD700;
        }

        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .main-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 100px 20px 20px; /* Added top padding for fixed header */
            position: relative;
            z-index: 2;
        }

        .page-header {
            background: white;
            border-radius: 15px;
            padding: 40px;
            margin-bottom: 30px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(90deg, #667eea, #764ba2, #667eea);
            background-size: 200% 100%;
            animation: shimmer 3s ease-in-out infinite;
        }

        @keyframes shimmer {
            0%, 100% { background-position: 200% 0; }
            50% { background-position: -200% 0; }
        }

        .page-header h1 {
            color: #2d3436;
            margin-bottom: 15px;
            font-size: 2.8rem;
            background: linear-gradient(135deg, #667eea, #764ba2);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .page-header p {
            color: #636e72;
            font-size: 1.2rem;
            margin-bottom: 20px;
        }

        .welcome-message {
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), rgba(118, 75, 162, 0.1));
            padding: 20px;
            border-radius: 12px;
            margin-top: 20px;
            border-left: 4px solid #667eea;
        }

        .welcome-message h3 {
            color: #2d3436;
            margin-bottom: 10px;
            font-size: 1.3rem;
        }

        .welcome-message p {
            color: #636e72;
            margin-bottom: 0;
            font-size: 1rem;
        }

        /* Next Trip Card */
        .next-trip-card {
            background: linear-gradient(135deg, #00b894, #00cec9);
            color: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 8px 25px rgba(0, 184, 148, 0.3);
            position: relative;
            overflow: hidden;
        }

        .next-trip-card::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 100%;
            height: 100%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 0%, transparent 70%);
            animation: float 6s ease-in-out infinite;
        }

        .next-trip-content {
            position: relative;
            z-index: 2;
        }

        .next-trip-title {
            font-size: 1.5rem;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .next-trip-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-top: 15px;
        }

        .trip-detail {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .trip-detail i {
            font-size: 1.2rem;
            opacity: 0.9;
        }

        /* Achievements Section */
        .achievements-section {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        .achievements-title {
            color: #2d3436;
            margin-bottom: 20px;
            font-size: 1.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .achievements-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
        }

        .achievement-badge {
            background: linear-gradient(135deg, #fdcb6e, #e17055);
            color: white;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 4px 15px rgba(253, 203, 110, 0.3);
        }

        /* Statistics Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            text-align: center;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
            transition: transform 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--card-color), var(--card-color-light));
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .stat-icon {
            font-size: 2.5rem;
            margin-bottom: 15px;
        }

        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            color: #2d3436;
            margin-bottom: 5px;
        }

        .stat-label {
            color: #636e72;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Filters */
        .filters-container {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        .filters-title {
            color: #2d3436;
            margin-bottom: 20px;
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .filters-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            align-items: end;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
        }

        .filter-group label {
            font-weight: 600;
            color: #2d3436;
            margin-bottom: 8px;
        }

        .filter-group select,
        .filter-group input {
            padding: 12px;
            border: 2px solid #ddd;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.3s ease;
        }

        .filter-group select:focus,
        .filter-group input:focus {
            outline: none;
            border-color: #667eea;
        }

        .filter-btn {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .filter-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }

        /* Bookings Grid */
        .bookings-section {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        .bookings-title {
            color: #2d3436;
            margin-bottom: 20px;
            font-size: 1.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .bookings-grid {
            display: grid;
            gap: 25px;
        }

        .booking-card {
            background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            border: 1px solid #e9ecef;
        }

        .booking-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.15);
        }

        .booking-header {
            background: linear-gradient(135deg, #74b9ff, #0984e3);
            color: white;
            padding: 20px;
            position: relative;
        }

        .booking-id {
            font-size: 1.2rem;
            font-weight: bold;
            margin-bottom: 5px;
        }

        .booking-date {
            opacity: 0.9;
            font-size: 0.9rem;
        }

        .booking-status {
            position: absolute;
            top: 20px;
            right: 20px;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-confirmed {
            background: rgba(0, 184, 148, 0.2);
            color: #00b894;
            border: 2px solid #00b894;
        }

        .status-pending {
            background: rgba(253, 203, 110, 0.2);
            color: #fdcb6e;
            border: 2px solid #fdcb6e;
        }

        .status-cancelled {
            background: rgba(231, 76, 60, 0.2);
            color: #e74c3c;
            border: 2px solid #e74c3c;
        }

        .booking-content {
            padding: 25px;
        }

        .booking-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }

        .detail-section h4 {
            color: #2d3436;
            margin-bottom: 15px;
            font-size: 1.1rem;
            display: flex;
            align-items: center;
            gap: 8px;
            padding-bottom: 8px;
            border-bottom: 2px solid #f1f3f4;
        }

        .detail-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            padding: 8px 0;
        }

        .detail-label {
            color: #636e72;
            font-size: 0.9rem;
        }

        .detail-value {
            color: #2d3436;
            font-weight: 500;
        }

        .booking-message {
            background: linear-gradient(135deg, rgba(116, 185, 255, 0.1), rgba(9, 132, 227, 0.1));
            padding: 15px;
            border-radius: 10px;
            margin-top: 15px;
            border-left: 4px solid #74b9ff;
        }

        .booking-message p {
            color: #2d3436;
            margin: 0;
            font-size: 0.95rem;
            line-height: 1.5;
        }

        .no-bookings {
            text-align: center;
            padding: 60px 20px;
            background: white;
            border-radius: 15px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        .no-bookings i {
            font-size: 4rem;
            color: #ddd;
            margin-bottom: 20px;
        }

        .no-bookings h3 {
            color: #636e72;
            margin-bottom: 10px;
        }

        .no-bookings p {
            color: #b2bec3;
        }

        .action-btn {
            padding: 12px 25px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
            font-size: 0.9rem;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            margin-top: 20px;
        }

        .action-btn:hover {
            transform: translateY(-2px);
            box_shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }

        /* Travel Tips Section */
        .travel-tips {
            background: linear-gradient(135deg, #fd79a8, #fdcb6e);
            color: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 8px 25px rgba(253, 121, 168, 0.3);
        }

        .travel-tips h3 {
            margin-bottom: 15px;
            font-size: 1.4rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .tips-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }

        .tip-item {
            background: rgba(255, 255, 255, 0.1);
            padding: 15px;
            border-radius: 10px;
            backdrop-filter: blur(10px);
        }

        .tip-item h4 {
            margin-bottom: 8px;
            font-size: 1rem;
        }

        .tip-item p {
            font-size: 0.9rem;
            opacity: 0.9;
            margin: 0;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-container {
                padding: 10px;
            }

            .filters-grid {
                grid-template-columns: 1fr;
            }

            .booking-details {
                grid-template-columns: 1fr;
            }

            .next-trip-details {
                grid-template-columns: 1fr;
            }

            .tips-grid {
                grid-template-columns: 1fr;
            }
        }

        /* Header */
        header {
            background-color: rgba(0, 0, 0, 0.2);
            backdrop-filter: blur(10px);
            position: fixed;
            width: 100%;
            top: 0;
            z-index: 1000;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        header .container {
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px 5%;
            max-width: 1200px;
            margin: 0 auto;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .logo h1 {
            font-size: 2rem;
            color: var(--text-light);
            font-style: italic;
            font-weight: 700;
            text-shadow: 1px 1px 3px rgba(0, 0, 0, 0.3);
        }

        .logo-icon {
            font-size: 2rem;
            color: var(--accent-gold);
        }
    </style>
</head>
<body>
    <header>
        <div class="container">
            <div class="logo">
                <i class="fas fa-compass logo-icon"></i>
                <h1>EXPLORE AND MORE</h1>
            </div>
        </div>
    </header>

    <div class="main-container">
        <div class="page-header">
            <h1><i class="fas fa-suitcase-rolling"></i> My Travel Journey</h1>
            <p>Your personal travel dashboard - tracking adventures, memories, and dreams</p>

            <div class="welcome-message">
                <h3><i class="fas fa-heart"></i> Welcome back, <?php echo htmlspecialchars($_SESSION['first_name']); ?>!</h3>
                <p>Every journey begins with a single step. Here's your travel story so far - each booking represents a new adventure, a new memory, and a step closer to discovering the world's wonders.</p>
            </div>
        </div>

        <?php if ($next_trip): ?>
        <div class="next-trip-card">
            <div class="next-trip-content">
                <div class="next-trip-title">
                    <i class="fas fa-plane-departure"></i>
                    <span>Your Next Adventure Awaits!</span>
                </div>
                <div class="next-trip-details">
                    <div class="trip-detail">
                        <i class="fas fa-map-marker-alt"></i>
                        <span><?php echo htmlspecialchars($next_trip['destination_name'] . ', ' . $next_trip['city']); ?></span>
                    </div>
                    <div class="trip-detail">
                        <i class="fas fa-calendar-alt"></i>
                        <span><?php echo date('M j, Y', strtotime($next_trip['travel_date'])); ?></span>
                    </div>
                    <div class="trip-detail">
                        <i class="fas fa-users"></i>
                        <span><?php echo $next_trip['number_of_travelers']; ?> traveler(s)</span>
                    </div>
                    <div class="trip-detail">
                        <i class="fas fa-clock"></i>
                        <span><?php
                            $days_until = ceil((strtotime($next_trip['travel_date']) - time()) / (60 * 60 * 24));
                            echo $days_until . ' days to go!';
                        ?></span>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($achievements)): ?>
        <div class="achievements-section">
            <div class="achievements-title">
                <i class="fas fa-trophy"></i>
                <span>Your Travel Achievements</span>
            </div>
            <div class="achievements-grid">
                <?php foreach ($achievements as $achievement): ?>
                    <div class="achievement-badge">
                        <i class="fas fa-medal"></i>
                        <span><?php echo $achievement; ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card" style="--card-color: #667eea; --card-color-light: #a29bfe;">
                <div class="stat-icon" style="color: #667eea;">
                    <i class="fas fa-calendar-check"></i>
                </div>
                <div class="stat-number"><?php echo $stats['total_bookings']; ?></div>
                <div class="stat-label">Total Adventures</div>
            </div>
            <div class="stat-card" style="--card-color: #00b894; --card-color-light: #00cec9;">
                <div class="stat-icon" style="color: #00b894;">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-number"><?php echo $stats['confirmed_bookings']; ?></div>
                <div class="stat-label">Confirmed Trips</div>
            </div>
            <div class="stat-card" style="--card-color: #fdcb6e; --card-color-light: #ffeaa7;">
                <div class="stat-icon" style="color: #fdcb6e;">
                    <i class="fas fa-plane"></i>
                </div>
                <div class="stat-number"><?php echo $stats['upcoming_trips']; ?></div>
                <div class="stat-label">Upcoming Journeys</div>
            </div>
            <div class="stat-card" style="--card-color: #74b9ff; --card-color-light: #a29bfe;">
                <div class="stat-icon" style="color: #74b9ff;">
                    <i class="fas fa-dollar-sign"></i>
                </div>
                <div class="stat-number">$<?php echo number_format($stats['total_spent'], 0); ?></div>
                <div class="stat-label">Investment in Memories</div>
            </div>
        </div>

        <div class="travel-tips">
            <h3><i class="fas fa-lightbulb"></i> Travel Tips & Inspiration</h3>
            <div class="tips-grid">
                <div class="tip-item">
                    <h4><i class="fas fa-passport"></i> Document Safety</h4>
                    <p>Always keep digital copies of your important documents stored securely in the cloud.</p>
                </div>
                <div class="tip-item">
                    <h4><i class="fas fa-camera"></i> Capture Memories</h4>
                    <p>Don't forget to live in the moment - sometimes the best memories aren't photographed.</p>
                </div>
                <div class="tip-item">
                    <h4><i class="fas fa-globe"></i> Local Culture</h4>
                    <p>Learn a few basic phrases in the local language - it opens doors and hearts.</p>
                </div>
                <div class="tip-item">
                    <h4><i class="fas fa-heart"></i> Stay Flexible</h4>
                    <p>The best adventures often happen when you least expect them. Stay open to new experiences.</p>
                </div>
            </div>
        </div>

        <div class="filters-container">
            <div class="filters-title">
                <i class="fas fa-filter"></i>
                <span>Filter Your Travel History</span>
            </div>
            <form method="GET" action="">
                <div class="filters-grid">
                    <div class="filter-group">
                        <label for="status">Booking Status</label>
                        <select name="status" id="status">
                            <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Status</option>
                            <option value="confirmed" <?php echo $status_filter === 'confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                            <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="cancelled" <?php echo $status_filter === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="date">Travel Date</label>
                        <select name="date" id="date">
                            <option value="all" <?php echo $date_filter === 'all' ? 'selected' : ''; ?>>All Dates</option>
                            <option value="upcoming" <?php echo $date_filter === 'upcoming' ? 'selected' : ''; ?>>Upcoming Trips</option>
                            <option value="past" <?php echo $date_filter === 'past' ? 'selected' : ''; ?>>Past Trips</option>
                            <option value="this_month" <?php echo $date_filter === 'this_month' ? 'selected' : ''; ?>>This Month</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="search">Search</label>
                        <input type="text" name="search" id="search" placeholder="Search (e.g., destination, tour name, special requests)" value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                    <div class="filter-group">
                        <button type="submit" class="filter-btn">
                            <i class="fas fa-search"></i> Filter
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <div class="bookings-section">
            <div class="bookings-title">
                <i class="fas fa-book-open"></i>
                <span>Your Travel Story</span>
            </div>

            <div class="bookings-grid">
                <?php if (empty($bookings)): ?>
                    <div class="no-bookings">
                        <i class="fas fa-suitcase"></i>
                        <h3>No bookings found</h3>
                        <p>You haven't made any bookings yet or no bookings match your filters.</p>
                        <a href="booking-form.php" class="action-btn">
                            <i class="fas fa-plus"></i> Start Your Next Adventure
                        </a>
                    </div>
                <?php else: ?>
                    <?php foreach ($bookings as $booking): ?>
                        <div class="booking-card">
                            <div class="booking-header">
                                <div class="booking-id">
                                    <i class="fas fa-ticket-alt"></i> Booking #<?php echo $booking['booking_id']; ?>
                                </div>
                                <div class="booking-date">
                                    Booked on <?php echo date('M j, Y', strtotime($booking['created_at'])); ?>
                                </div>
                                <div class="booking-status status-<?php echo $booking['booking_status']; ?>">
                                    <?php echo ucfirst($booking['booking_status']); ?>
                                </div>
                            </div>

                            <div class="booking-content">
                                <div class="booking-details">
                                    <div class="detail-section">
                                        <h4><i class="fas fa-map-marked-alt"></i> Journey Details</h4>
                                        <div class="detail-item">
                                            <span class="detail-label">Adventure Package:</span>
                                            <span class="detail-value"><?php echo htmlspecialchars($booking['tour_package_name'] ?: 'N/A'); ?></span>
                                        </div>
                                        <div class="detail-item">
                                            <span class="detail-label">Destination:</span>
                                            <span class="detail-value"><?php echo htmlspecialchars($booking['destination_name'] && $booking['city'] ? $booking['destination_name'] . ', ' . $booking['city'] : 'N/A'); ?></span>
                                        </div>
                                        <div class="detail-item">
                                            <span class="detail-label">Travel Date:</span>
                                            <span class="detail-value"><?php echo date('M j, Y', strtotime($booking['travel_date'])); ?></span>
                                        </div>
                                        <div class="detail-item">
                                            <span class="detail-label">Duration:</span>
                                            <span class="detail-value"><?php echo htmlspecialchars($booking['duration'] ? $booking['duration'] . ' days' : 'N/A'); ?></span>
                                        </div>
                                        <div class="detail-item">
                                            <span class="detail-label">Fellow Travelers:</span>
                                            <span class="detail-value"><?php echo $booking['number_of_travelers']; ?> adventurer(s)</span>
                                        </div>
                                    </div>

                                    <div class="detail-section">
                                        <h4><i class="fas fa-credit-card"></i> Investment Details</h4>
                                        <div class="detail-item">
                                            <span class="detail-label">Total Investment:</span>
                                            <span class="detail-value" style="color: #00b894; font-weight: bold;">$<?php echo number_format($booking['total_price'], 2); ?></span>
                                        </div>
                                        <div class="detail-item">
                                            <span class="detail-label">Payment Method:</span>
                                            <span class="detail-value"><?php echo ucfirst(str_replace('_', ' ', $booking['payment_method'] ?: 'Credit Card')); ?></span>
                                        </div>
                                        <div class="detail-item">
                                            <span class="detail-label">Payment Status:</span>
                                            <span class="detail-value">
                                                <span class="booking-status status-<?php echo $booking['payment_status'] ?: 'confirmed'; ?>">
                                                    <?php echo ucfirst($booking['payment_status'] ?: 'Completed'); ?>
                                                </span>
                                            </span>
                                        </div>
                                        <?php if ($booking['accommodation_name']): ?>
                                        <div class="detail-item">
                                            <span class="detail-label">Accommodation:</span>
                                            <span class="detail-value"><?php echo htmlspecialchars($booking['accommodation_name']); ?></span>
                                        </div>
                                        <?php endif; ?>
                                        <?php if ($booking['transport_type']): ?>
                                        <div class="detail-item">
                                            <span class="detail-label">Transport:</span>
                                            <span class="detail-value"><?php echo ucfirst($booking['transport_type']); ?></span>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="booking-message">
                                    <?php if ($booking['booking_status'] === 'confirmed'): ?>
                                        <?php if (strtotime($booking['travel_date']) > time()): ?>
                                            <p><i class="fas fa-star"></i> <strong>Get Ready!</strong> Your amazing adventure is confirmed. Start planning your itinerary and get excited for the memories you'll create!</p>
                                        <?php else: ?>
                                            <p><i class="fas fa-heart"></i> <strong>Memory Made!</strong> We hope your trip was absolutely wonderful. Thank you for choosing us for your adventure!</p>
                                        <?php endif; ?>
                                    <?php elseif ($booking['booking_status'] === 'pending'): ?>
                                        <p><i class="fas fa-clock"></i> <strong>Almost There!</strong> We're processing your booking. You'll receive confirmation soon. The adventure is just around the corner!</p>
                                    <?php else: ?>
                                        <p><i class="fas fa-info-circle"></i> <strong>Booking Cancelled.</strong> While this adventure didn't happen, there are countless other destinations waiting for you. Your next journey is just a booking away!</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <footer style="background: rgba(255, 255, 255, 0.1); backdrop-filter: blur(10px); margin-top: 50px;">
        <div class="container">
            <div class="footer-grid">
                <div class="footer-about">
                    <h3 style="color: white;">EXPLORE AND MORE</h3>
                    <p style="color: rgba(255, 255, 255, 0.8);">We are dedicated to providing exceptional travel experiences that create lasting memories for our customers. Every journey with us is a story worth telling.</p>
                </div>
                <div class="footer-links">
                    <h3 style="color: white;">Quick Links</h3>
                    <ul>
                        <li><a href="index.php#home" style="color: rgba(255, 255, 255, 0.8);">Home</a></li>
                        <li><a href="index.php#destinations" style="color: rgba(255, 255, 255, 0.8);">Destinations</a></li>
                        <li><a href="index.php#packages" style="color: rgba(255, 255, 255, 0.8);">Tour Packages</a></li>
                        <li><a href="booking-form.php" style="color: rgba(255, 255, 255, 0.8);">Book Now</a></li>
                    </ul>
                </div>
            </div>
            <div class="footer-bottom">
                <p style="color: rgba(255, 255, 255, 0.8);">&copy; 2025 EXPLORE AND MORE. All rights reserved. | Creating memories, one journey at a time.</p>
            </div>
        </div>
    </footer>
</body>
</html>