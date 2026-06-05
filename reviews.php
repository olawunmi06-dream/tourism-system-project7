<?php
// Start session if not already started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Include database connection
require_once 'connect.php';

// Check if user is logged in
$isLoggedIn = isset($_SESSION['user_id']);

/**
 * Function to fetch reviews from the database
 */
function getReviews($conn, $limit = 0, $offset = 0, $filters = []) {
    try {
        // Base SQL query
        $sql = "SELECT r.*, u.first_name, u.last_name, tp.tour_package_name, d.destination_name, d.city 
                FROM reviews r
                JOIN users u ON r.user_id = u.user_id
                JOIN tour_packages tp ON r.tour_package_id = tp.tour_package_id
                JOIN destinations d ON tp.destination_id = d.destination_id
                WHERE 1=1";
        
        $params = [];
        
        // Apply filters if provided
        if (!empty($filters)) {
            if (isset($filters['destination_id']) && $filters['destination_id'] > 0) {
                $sql .= " AND d.destination_id = :destination_id";
                $params[':destination_id'] = $filters['destination_id'];
            }
            
            if (isset($filters['tour_package_id']) && $filters['tour_package_id'] > 0) {
                $sql .= " AND tp.tour_package_id = :tour_package_id";
                $params[':tour_package_id'] = $filters['tour_package_id'];
            }
            
            if (isset($filters['rating']) && $filters['rating'] > 0) {
                $sql .= " AND r.overall_rating >= :rating";
                $params[':rating'] = $filters['rating'];
            }
            
            if (isset($filters['trip_type']) && !empty($filters['trip_type'])) {
                $sql .= " AND r.trip_type = :trip_type";
                $params[':trip_type'] = $filters['trip_type'];
            }
        }
        
        // Order by
        $sql .= " ORDER BY r.created_at DESC";
        
        // Apply limit and offset if provided
        if ($limit > 0) {
            $sql .= " LIMIT :offset, :limit";
            $params[':limit'] = $limit;
            $params[':offset'] = $offset;
        }
        
        $stmt = $conn->prepare($sql);
        
        // Bind parameters
        foreach ($params as $key => $value) {
            if ($key == ':limit' || $key == ':offset' || $key == ':destination_id' || $key == ':tour_package_id' || $key == ':rating') {
                $stmt->bindValue($key, $value, PDO::PARAM_INT);
            } else {
                $stmt->bindValue($key, $value, PDO::PARAM_STR);
            }
        }
        
        $stmt->execute();
        
        // Fetch all reviews as an associative array
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        // Log error and return empty array
        error_log("Error fetching reviews: " . $e->getMessage(), 0);
        return [];
    }
}

/**
 * Function to count total reviews
 */
function countReviews($conn, $filters = []) {
    try {
        // Base SQL query
        $sql = "SELECT COUNT(*) as total 
                FROM reviews r
                JOIN users u ON r.user_id = u.user_id
                JOIN tour_packages tp ON r.tour_package_id = tp.tour_package_id
                JOIN destinations d ON tp.destination_id = d.destination_id
                WHERE 1=1";
        
        $params = [];
        
        // Apply filters if provided
        if (!empty($filters)) {
            if (isset($filters['destination_id']) && $filters['destination_id'] > 0) {
                $sql .= " AND d.destination_id = :destination_id";
                $params[':destination_id'] = $filters['destination_id'];
            }
            
            if (isset($filters['tour_package_id']) && $filters['tour_package_id'] > 0) {
                $sql .= " AND tp.tour_package_id = :tour_package_id";
                $params[':tour_package_id'] = $filters['tour_package_id'];
            }
            
            if (isset($filters['rating']) && $filters['rating'] > 0) {
                $sql .= " AND r.overall_rating >= :rating";
                $params[':rating'] = $filters['rating'];
            }
            
            if (isset($filters['trip_type']) && !empty($filters['trip_type'])) {
                $sql .= " AND r.trip_type = :trip_type";
                $params[':trip_type'] = $filters['trip_type'];
            }
        }
        
        $stmt = $conn->prepare($sql);
        
        // Bind parameters
        foreach ($params as $key => $value) {
            if ($key == ':destination_id' || $key == ':tour_package_id' || $key == ':rating') {
                $stmt->bindValue($key, $value, PDO::PARAM_INT);
            } else {
                $stmt->bindValue($key, $value, PDO::PARAM_STR);
            }
        }
        
        $stmt->execute();
        
        // Fetch the count
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result['total'];
    } catch(PDOException $e) {
        // Log error and return 0
        error_log("Error counting reviews: " . $e->getMessage(), 0);
        return 0;
    }
}

/**
 * Function to get all destinations for filter
 */
function getAllDestinations($conn) {
    try {
        $stmt = $conn->prepare("SELECT destination_id, destination_name, city FROM destinations ORDER BY destination_name ASC");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching destinations: " . $e->getMessage(), 0);
        return [];
    }
}

/**
 * Function to get all tour packages for filter
 */
function getAllTourPackages($conn) {
    try {
        $stmt = $conn->prepare("SELECT tour_package_id, tour_package_name FROM tour_packages ORDER BY tour_package_name ASC");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching tour packages: " . $e->getMessage(), 0);
        return [];
    }
}

// Get filter parameters
$filters = [];
if (isset($_GET['destination_id'])) {
    $filters['destination_id'] = intval($_GET['destination_id']);
}
if (isset($_GET['tour_package_id'])) {
    $filters['tour_package_id'] = intval($_GET['tour_package_id']);
}
if (isset($_GET['rating'])) {
    $filters['rating'] = intval($_GET['rating']);
}
if (isset($_GET['trip_type'])) {
    $filters['trip_type'] = $_GET['trip_type'];
}

// Pagination
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = 10;
$offset = ($page - 1) * $perPage;

// Get reviews with pagination
$reviews = getReviews($conn, $perPage, $offset, $filters);
$totalReviews = countReviews($conn, $filters);
$totalPages = ceil($totalReviews / $perPage);

// Get all destinations and tour packages for filters
$destinations = getAllDestinations($conn);
$tourPackages = getAllTourPackages($conn);

// Trip types for filter
$tripTypes = ['family', 'couple', 'solo', 'friends', 'business'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Reviews - EXPLORE AND MORE</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        .reviews-container {
            max-width: 1200px;
            margin: 40px auto;
            padding: 0 20px;
        }
        
        .reviews-header {
            text-align: center;
            margin-bottom: 40px;
        }
        
        .reviews-header h1 {
            font-size: 2.5rem;
            color: #0066cc;
            margin-bottom: 10px;
        }
        
        .reviews-header p {
            font-size: 1.1rem;
            color: #666;
            max-width: 800px;
            margin: 0 auto;
        }
        
        .reviews-stats {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding: 20px;
            background-color: #f8f9fa;
            border-radius: 8px;
        }
        
        .stats-item {
            text-align: center;
        }
        
        .stats-number {
            font-size: 2rem;
            font-weight: bold;
            color: #0066cc;
            display: block;
        }
        
        .stats-label {
            font-size: 0.9rem;
            color: #666;
        }
        
        .filters-section {
            margin-bottom: 30px;
            padding: 20px;
            background-color: #f8f9fa;
            border-radius: 8px;
        }
        
        .filters-title {
            font-size: 1.2rem;
            margin-bottom: 15px;
            color: #333;
        }
        
        .filters-form {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 15px;
        }
        
        .filter-group {
            margin-bottom: 0;
        }
        
        .filter-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
        }
        
        .filter-group select,
        .filter-group input {
            width: 100%;
            padding: 8px 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        
        .filter-actions {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }
        
        .review-card {
            background-color: white;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .review-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 15px;
        }
        
        .review-title {
            font-size: 1.3rem;
            color: #333;
            margin-bottom: 5px;
        }
        
        .review-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 15px;
            font-size: 0.9rem;
            color: #666;
        }
        
        .review-meta span {
            display: flex;
            align-items: center;
        }
        
        .review-meta i {
            margin-right: 5px;
            color: #0066cc;
        }
        
        .review-rating {
            display: flex;
            gap: 2px;
            margin-bottom: 10px;
        }
        
        .review-rating i {
            color: #FFD700;
        }
        
        .review-text {
            margin-bottom: 20px;
            line-height: 1.6;
        }
        
        .review-details {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
            padding-top: 15px;
            border-top: 1px solid #eee;
        }
        
        .detail-item {
            text-align: center;
        }
        
        .detail-label {
            font-size: 0.8rem;
            color: #666;
            margin-bottom: 5px;
        }
        
        .detail-value {
            font-size: 1.1rem;
            font-weight: 500;
            color: #333;
        }
        
        .review-author {
            display: flex;
            align-items: center;
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid #eee;
        }
        
        .author-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            margin-right: 15px;
            object-fit: cover;
        }
        
        .author-info h4 {
            margin: 0 0 5px 0;
            color: #333;
        }
        
        .author-info span {
            font-size: 0.9rem;
            color: #666;
        }
        
        .pagination {
            display: flex;
            justify-content: center;
            margin-top: 40px;
        }
        
        .pagination a,
        .pagination span {
            display: inline-block;
            padding: 8px 16px;
            margin: 0 5px;
            border: 1px solid #ddd;
            border-radius: 4px;
            text-decoration: none;
            color: #0066cc;
            transition: background-color 0.3s;
        }
        
        .pagination a:hover {
            background-color: #f0f0f0;
        }
        
        .pagination .active {
            background-color: #0066cc;
            color: white;
            border-color: #0066cc;
        }
        
        .pagination .disabled {
            color: #aaa;
            cursor: not-allowed;
        }
        
        .no-reviews {
            text-align: center;
            padding: 50px 0;
            color: #666;
        }
        
        .no-reviews h3 {
            margin-bottom: 15px;
            color: #333;
        }
        
        .no-reviews p {
            margin-bottom: 20px;
        }
        
        .write-review-btn {
            display: inline-block;
            padding: 10px 20px;
            background-color: #0066cc;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            transition: background-color 0.3s;
        }
        
        .write-review-btn:hover {
            background-color: #0055aa;
        }
        
        @media (max-width: 768px) {
            .reviews-stats {
                flex-direction: column;
                gap: 20px;
            }
            
            .filters-form {
                grid-template-columns: 1fr;
            }
            
            .review-header {
                flex-direction: column;
            }
            
            .review-details {
                grid-template-columns: 1fr 1fr;
            }
        }
    </style>
</head>
<body>
    <!-- Header Section -->
    <header>
        <div class="container">
            <div class="logo">
                <h1 style="color: blue; font-style: italic;">EXPLORE AND MORE</h1>
            </div>
            <nav>
                <ul>
                    <li><a href="index.php#home">Home</a></li>
                    <li><a href="index.php#destinations">Destinations</a></li>
                    <li><a href="index.php#packages">Tour Packages</a></li>
                    <li><a href="index.php#ola">About Us</a></li> 
                    <li><a href="index.php#contact">Contact</a></li>
                </ul>
            </nav>
            <div class="auth-buttons">
                <div class="user-profile">
                    <?php if ($isLoggedIn): ?>
                        <a href="logout.php" class="btn btn-primary">Logout</a>
                    <?php else: ?>
                        <a href="login.php" class="btn btn-primary">Login</a>
                        <a href="register.php" class="btn btn-outline">Register</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <div class="reviews-container">
        <div class="reviews-header">
            <h1>Customer Reviews</h1>
            <p>Read authentic reviews from travelers who have experienced our tours firsthand</p>
        </div>
        
        <!-- Reviews Stats -->
        <div class="reviews-stats">
            <div class="stats-item">
                <span class="stats-number"><?php echo $totalReviews; ?></span>
                <span class="stats-label">Total Reviews</span>
            </div>
            <?php
            // Calculate average rating
            $avgRating = 0;
            $ratingCount = [0, 0, 0, 0, 0, 0]; // Index 0 is unused, 1-5 for ratings
            
            try {
                $stmt = $conn->prepare("SELECT AVG(overall_rating) as avg_rating, 
                                        SUM(CASE WHEN overall_rating = 5 THEN 1 ELSE 0 END) as rating_5,
                                        SUM(CASE WHEN overall_rating = 4 THEN 1 ELSE 0 END) as rating_4,
                                        SUM(CASE WHEN overall_rating = 3 THEN 1 ELSE 0 END) as rating_3,
                                        SUM(CASE WHEN overall_rating = 2 THEN 1 ELSE 0 END) as rating_2,
                                        SUM(CASE WHEN overall_rating = 1 THEN 1 ELSE 0 END) as rating_1
                                        FROM reviews");
                $stmt->execute();
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($result) {
                    $avgRating = round($result['avg_rating'], 1);
                    $ratingCount[5] = $result['rating_5'];
                    $ratingCount[4] = $result['rating_4'];
                    $ratingCount[3] = $result['rating_3'];
                    $ratingCount[2] = $result['rating_2'];
                    $ratingCount[1] = $result['rating_1'];
                }
            } catch(PDOException $e) {
                error_log("Error calculating average rating: " . $e->getMessage(), 0);
            }
            ?>
            <div class="stats-item">
                <span class="stats-number"><?php echo $avgRating; ?> <i class="fas fa-star" style="color: #FFD700; font-size: 1.5rem;"></i></span>
                <span class="stats-label">Average Rating</span>
            </div>
            <div class="stats-item">
                <span class="stats-number"><?php echo $ratingCount[5]; ?></span>
                <span class="stats-label">5-Star Reviews</span>
            </div>
            <div class="stats-item">
                <span class="stats-number"><?php 
                    try {
                        $stmt = $conn->prepare("SELECT COUNT(*) as recommend_count FROM reviews WHERE recommend = 1");
                        $stmt->execute();
                        $result = $stmt->fetch(PDO::FETCH_ASSOC);
                        echo $result ? $result['recommend_count'] : 0;
                    } catch(PDOException $e) {
                        error_log("Error counting recommendations: " . $e->getMessage(), 0);
                        echo 0;
                    }
                ?></span>
                <span class="stats-label">Would Recommend</span>
            </div>
        </div>
        
        <!-- Filters Section -->
        <div class="filters-section">
            <h3 class="filters-title">Filter Reviews</h3>
            <form class="filters-form" method="GET" action="reviews.php">
                <div class="filter-group">
                    <label for="destination_id">Destination</label>
                    <select id="destination_id" name="destination_id">
                        <option value="">All Destinations</option>
                        <?php foreach ($destinations as $destination): ?>
                            <option value="<?php echo $destination['destination_id']; ?>" <?php echo (isset($filters['destination_id']) && $filters['destination_id'] == $destination['destination_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($destination['destination_name'] . ', ' . $destination['city']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="tour_package_id">Tour Package</label>
                    <select id="tour_package_id" name="tour_package_id">
                        <option value="">All Packages</option>
                        <?php foreach ($tourPackages as $package): ?>
                            <option value="<?php echo $package['tour_package_id']; ?>" <?php echo (isset($filters['tour_package_id']) && $filters['tour_package_id'] == $package['tour_package_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($package['tour_package_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="rating">Minimum Rating</label>
                    <select id="rating" name="rating">
                        <option value="">Any Rating</option>
                        <?php for ($i = 5; $i >= 1; $i--): ?>
                            <option value="<?php echo $i; ?>" <?php echo (isset($filters['rating']) && $filters['rating'] == $i) ? 'selected' : ''; ?>>
                                <?php echo $i; ?> Stars & Up
                            </option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="trip_type">Trip Type</label>
                    <select id="trip_type" name="trip_type">
                        <option value="">All Trip Types</option>
                        <?php foreach ($tripTypes as $type): ?>
                            <option value="<?php echo $type; ?>" <?php echo (isset($filters['trip_type']) && $filters['trip_type'] == $type) ? 'selected' : ''; ?>>
                                <?php echo ucfirst($type); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary">Apply Filters</button>
                    <a href="reviews.php" class="btn btn-outline">Clear Filters</a>
                </div>
            </form>
        </div>
        
        <!-- Reviews List -->
        <?php if (empty($reviews)): ?>
            <div class="no-reviews">
                <h3>No Reviews Found</h3>
                <p>There are no reviews matching your criteria. Try adjusting your filters or be the first to write a review!</p>
                <a href="reviews-form.php" class="write-review-btn">Write a Review</a>
            </div>
        <?php else: ?>
            <?php foreach ($reviews as $review): ?>
                <div class="review-card">
                    <div class="review-header">
                        <div>
                            <h3 class="review-title"><?php echo htmlspecialchars($review['review_title']); ?></h3>
                            <div class="review-meta">
                                <span><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($review['destination_name'] . ', ' . $review['city']); ?></span>
                                <span><i class="fas fa-suitcase"></i> <?php echo htmlspecialchars($review['tour_package_name']); ?></span>
                                <span><i class="fas fa-calendar-alt"></i> <?php echo date('F Y', strtotime($review['trip_date'])); ?></span>
                                <span><i class="fas fa-users"></i> <?php echo ucfirst($review['trip_type']); ?> Trip</span>
                            </div>
                        </div>
                        <div class="review-rating">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <i class="fas fa-star" style="color: <?php echo ($i <= $review['overall_rating']) ? '#FFD700' : '#e0e0e0'; ?>;"></i>
                            <?php endfor; ?>
                        </div>
                    </div>
                    
                    <div class="review-text">
                        <?php echo nl2br(htmlspecialchars($review['review_text'])); ?>
                    </div>
                    
                    <div class="review-details">
                        <div class="detail-item">
                            <div class="detail-label">Accommodation</div>
                            <div class="detail-value">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <i class="fas fa-star" style="font-size: 0.8rem; color: <?php echo ($i <= $review['accommodation_rating']) ? '#FFD700' : '#e0e0e0'; ?>;"></i>
                                <?php endfor; ?>
                            </div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Transportation</div>
                            <div class="detail-value">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <i class="fas fa-star" style="font-size: 0.8rem; color: <?php echo ($i <= $review['transportation_rating']) ? '#FFD700' : '#e0e0e0'; ?>;"></i>
                                <?php endfor; ?>
                            </div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Value</div>
                            <div class="detail-value">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <i class="fas fa-star" style="font-size: 0.8rem; color: <?php echo ($i <= $review['value_rating']) ? '#FFD700' : '#e0e0e0'; ?>;"></i>
                                <?php endfor; ?>
                            </div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Guide</div>
                            <div class="detail-value">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <i class="fas fa-star" style="font-size: 0.8rem; color: <?php echo ($i <= $review['guide_rating']) ? '#FFD700' : '#e0e0e0'; ?>;"></i>
                                <?php endfor; ?>
                            </div>
                        </div>
                    </div>
                    
                    <div class="review-author">
                        <img class="author-avatar" src="/placeholder.svg?height=50&width=50&text=<?php echo urlencode(substr($review['first_name'], 0, 1) . substr($review['last_name'], 0, 1)); ?>" alt="<?php echo htmlspecialchars($review['first_name'] . ' ' . $review['last_name']); ?>">
                        <div class="author-info">
                            <h4><?php echo htmlspecialchars($review['first_name'] . ' ' . $review['last_name']); ?></h4>
                            <span>Reviewed on <?php echo date('F j, Y', strtotime($review['created_at'])); ?></span>
                            <span style="display: block; margin-top: 5px;">
                                <?php echo $review['recommend'] ? '<i class="fas fa-thumbs-up" style="color: #0066cc;"></i> Would recommend this tour' : '<i class="fas fa-thumbs-down" style="color: #dc3545;"></i> Would not recommend this tour'; ?>
                            </span>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
            
            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <?php
                    // Build the query string for pagination links
                    $queryParams = $_GET;
                    unset($queryParams['page']); // Remove the page parameter
                    $queryString = http_build_query($queryParams);
                    $queryString = !empty($queryString) ? '&' . $queryString : '';
                    ?>
                    
                    <?php if ($page > 1): ?>
                        <a href="?page=<?php echo ($page - 1) . $queryString; ?>">&laquo; Previous</a>
                    <?php else: ?>
                        <span class="disabled">&laquo; Previous</span>
                    <?php endif; ?>
                    
                    <?php
                    // Determine the range of page numbers to display
                    $startPage = max(1, $page - 2);
                    $endPage = min($totalPages, $page + 2);
                    
                    // Always show first page
                    if ($startPage > 1) {
                        echo '<a href="?page=1' . $queryString . '">1</a>';
                        if ($startPage > 2) {
                            echo '<span class="disabled">...</span>';
                        }
                    }
                    
                    // Display the page numbers
                    for ($i = $startPage; $i <= $endPage; $i++) {
                        if ($i == $page) {
                            echo '<span class="active">' . $i . '</span>';
                        } else {
                            echo '<a href="?page=' . $i . $queryString . '">' . $i . '</a>';
                        }
                    }
                    
                    // Always show last page
                    if ($endPage < $totalPages) {
                        if ($endPage < $totalPages - 1) {
                            echo '<span class="disabled">...</span>';
                        }
                        echo '<a href="?page=' . $totalPages . $queryString . '">' . $totalPages . '</a>';
                    }
                    ?>
                    
                    <?php if ($page < $totalPages): ?>
                        <a href="?page=<?php echo ($page + 1) . $queryString; ?>">Next &raquo;</a>
                    <?php else: ?>
                        <span class="disabled">Next &raquo;</span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        
        <!-- Write a Review Button -->
        <div style="text-align: center; margin-top: 40px;">
            <a href="reviews-form.php" class="btn btn-primary btn-lg" style="padding: 15px 30px; font-size: 18px;">
                <i class="fas fa-star"></i> Write a Review
            </a>
        </div>
    </div>

    <!-- Footer -->
    <footer>
        <div class="container">
            <div class="footer-grid">
                <div class="footer-about">
                    <h3>EXPLORE AND MORE</h3>
                    <p>We are dedicated to providing exceptional travel experiences that create lasting memories for our customers.</p>
                    <div class="social-links">
                        <a href="#"><i class="fab fa-facebook-f"></i></a>
                        <a href="#"><i class="fab fa-twitter"></i></a>
                        <a href="#"><i class="fab fa-instagram"></i></a>
                        <a href="#"><i class="fab fa-linkedin-in"></i></a>
                    </div>
                </div>
                <div class="footer-links">
                    <h3>Quick Links</h3>
                    <ul>
                        <li><a href="index.php#home">Home</a></li>
                        <li><a href="index.php#destinations">Destinations</a></li>
                        <li><a href="index.php#packages">Tour Packages</a></li>
                        <li><a href="index.php#ola">About Us</a></li>
                        <li><a href="index.php#contact">Contact</a></li>
                    </ul>
                </div>
                <div class="footer-links">
                    <h3>Support</h3>
                    <ul>
                        <li><a href="#">FAQ</a></li>
                        <li><a href="#">Terms & Conditions</a></li>
                        <li><a href="#">Privacy Policy</a></li>
                        <li><a href="#">Booking Policy</a></li>
                        <li><a href="#">Help Center</a></li>
                    </ul>
                </div>
                <div class="footer-contact">
                    <h3>Contact Us</h3>
                    <p><i class="fas fa-map-marker-alt"></i> 123 Travel Street, City, Country</p>
                    <p><i class="fas fa-phone-alt"></i> +1 234 567 890</p>
                    <p><i class="fas fa-envelope"></i> info@exploreandmore.com</p>
                </div>
            </div>
            <div class="footer-bottom">
                <p>&copy; <?php echo date('Y'); ?> EXPLORE AND MORE. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <script src="script.js"></script>
</body>
</html>