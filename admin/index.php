<?php
session_start();
require_once '../connect.php';

// Check if admin is logged in
if (!isset($_SESSION['admin_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

// Get dashboard statistics
try {
    // Total users
    $stmt = $conn->query("SELECT COUNT(*) as total FROM users WHERE role = 'user'");
    $totalUsers = $stmt->fetch()['total'];
    
    // Total bookings
    $stmt = $conn->query("SELECT COUNT(*) as total FROM bookings");
    $totalBookings = $stmt->fetch()['total'];
    
    // Total revenue
    $stmt = $conn->query("SELECT SUM(total_price) as total FROM bookings WHERE booking_status = 'confirmed'");
    $totalRevenue = $stmt->fetch()['total'] ?? 0;
    
    // Total destinations
    $stmt = $conn->query("SELECT COUNT(*) as total FROM destinations");
    $totalDestinations = $stmt->fetch()['total'];
    
    // Total tour packages
    $stmt = $conn->query("SELECT COUNT(*) as total FROM tour_packages");
    $totalTourPackages = $stmt->fetch()['total'];
    
    // Total reviews
    $stmt = $conn->query("SELECT COUNT(*) as total FROM reviews");
    $totalReviews = $stmt->fetch()['total'];
    
    // Recent bookings
    $stmt = $conn->query("SELECT b.*, u.first_name, u.last_name, tp.tour_package_name 
                         FROM bookings b 
                         JOIN users u ON b.user_id = u.user_id 
                         JOIN tour_packages tp ON b.tour_id = tp.tour_package_id 
                         ORDER BY b.booking_date DESC LIMIT 5");
    $recentBookings = $stmt->fetchAll();
    
    // Monthly revenue data for chart
    $stmt = $conn->query("SELECT DATE_FORMAT(booking_date, '%Y-%m') as month, 
                         SUM(total_price) as revenue 
                         FROM bookings 
                         WHERE booking_status = 'confirmed' 
                         AND booking_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
                         GROUP BY month 
                         ORDER BY month");
    $monthlyRevenue = $stmt->fetchAll();
    
    // Booking status distribution
    $stmt = $conn->query("SELECT booking_status, COUNT(*) as count 
                         FROM bookings 
                         GROUP BY booking_status");
    $bookingStatusData = $stmt->fetchAll();
    
    // Top destinations
    $stmt = $conn->query("SELECT d.destination_name, COUNT(b.booking_id) as booking_count
                         FROM destinations d
                         LEFT JOIN tour_packages tp ON d.destination_id = tp.destination_id
                         LEFT JOIN bookings b ON tp.tour_package_id = b.tour_id
                         GROUP BY d.destination_id, d.destination_name
                         ORDER BY booking_count DESC
                         LIMIT 5");
    $topDestinations = $stmt->fetchAll();
    
    // Recent activities
    $stmt = $conn->query("SELECT 'booking' as type, booking_id as id, booking_date as date, 
                         CONCAT(u.first_name, ' ', u.last_name) as user_name, 
                         tp.tour_package_name as item_name
                         FROM bookings b 
                         JOIN users u ON b.user_id = u.user_id 
                         JOIN tour_packages tp ON b.tour_id = tp.tour_package_id 
                         ORDER BY b.booking_date DESC LIMIT 10");
    $recentActivities = $stmt->fetchAll();
    
} catch(PDOException $e) {
    error_log("Dashboard error: " . $e->getMessage());
    $totalUsers = $totalBookings = $totalRevenue = $totalDestinations = $totalTourPackages = $totalReviews = 0;
    $recentBookings = $monthlyRevenue = $bookingStatusData = $topDestinations = $recentActivities = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - EXPLORE AND MORE</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        /* Admin Panel Styles */
        :root {
            --primary-color: #0066cc;
            --primary-dark: #0055aa;
            --secondary-color: #6c757d;
            --success-color: #28a745;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
            --info-color: #17a2b8;
            --light-color: #f8f9fa;
            --dark-color: #343a40;
            --white: #ffffff;
            --border-color: #dee2e6;
            --text-muted: #6c757d;
            --sidebar-width: 280px;
            --header-height: 70px;
            --shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 10px 30px rgba(0, 0, 0, 0.15);
            --border-radius: 8px;
            --transition: all 0.3s ease;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
            background-color: var(--light-color);
            color: var(--dark-color);
            line-height: 1.6;
        }

        /* Admin Container */
        .admin-container {
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar */
        .sidebar {
            width: var(--sidebar-width);
            background: linear-gradient(180deg, var(--dark-color) 0%, #2c3e50 100%);
            color: var(--white);
            position: fixed;
            height: 100vh;
            left: 0;
            top: 0;
            z-index: 1000;
            transition: var(--transition);
            overflow-y: auto;
            box-shadow: var(--shadow-lg);
        }

        .sidebar-header {
            padding: 25px 20px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            text-align: center;
            background: rgba(0, 0, 0, 0.2);
        }

        .sidebar-header h2 {
            font-size: 1.3rem;
            margin-bottom: 8px;
            color: var(--primary-color);
            font-weight: 700;
            font-style: italic;
        }

        .sidebar-header p {
            font-size: 0.9rem;
            color: rgba(255, 255, 255, 0.7);
            font-weight: 300;
        }

        .sidebar-nav ul {
            list-style: none;
            padding: 20px 0;
        }

        .sidebar-nav li {
            margin-bottom: 2px;
        }

        .sidebar-nav a {
            display: flex;
            align-items: center;
            padding: 15px 20px;
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            transition: var(--transition);
            border-left: 3px solid transparent;
        }

        .sidebar-nav a:hover,
        .sidebar-nav li.active a {
            background: linear-gradient(90deg, var(--primary-color), rgba(0, 102, 204, 0.8));
            color: var(--white);
            border-left-color: var(--white);
            transform: translateX(5px);
        }

        .sidebar-nav i {
            width: 20px;
            margin-right: 15px;
            text-align: center;
            font-size: 1.1rem;
        }

        .sidebar-nav span {
            font-weight: 500;
        }

        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: var(--sidebar-width);
            min-height: 100vh;
            background-color: var(--light-color);
            transition: var(--transition);
        }

        .main-header {
            background-color: var(--white);
            height: var(--header-height);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 30px;
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 100;
            border-bottom: 1px solid var(--border-color);
        }

        .header-left {
            display: flex;
            align-items: center;
        }

        .sidebar-toggle {
            background: none;
            border: none;
            font-size: 1.2rem;
            color: var(--dark-color);
            cursor: pointer;
            margin-right: 20px;
            padding: 10px;
            border-radius: var(--border-radius);
            transition: var(--transition);
        }

        .sidebar-toggle:hover {
            background-color: var(--light-color);
            color: var(--primary-color);
        }

        .header-left h1 {
            font-size: 1.6rem;
            color: var(--primary-color);
            font-weight: 600;
            font-style: italic;
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .header-actions {
            display: flex;
            gap: 10px;
        }

        .btn-icon {
            position: relative;
            background: none;
            border: none;
            color: var(--text-muted);
            cursor: pointer;
            padding: 10px;
            border-radius: var(--border-radius);
            transition: var(--transition);
            font-size: 1.1rem;
        }

        .btn-icon:hover {
            background-color: var(--light-color);
            color: var(--primary-color);
            transform: translateY(-2px);
        }

        .badge {
            position: absolute;
            top: 5px;
            right: 5px;
            background-color: var(--danger-color);
            color: var(--white);
            border-radius: 50%;
            width: 18px;
            height: 18px;
            font-size: 0.7rem;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
        }

        /* Enhanced Admin Profile with Dropdown */
        .admin-profile {
            position: relative;
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 8px 15px;
            border-radius: var(--border-radius);
            transition: var(--transition);
            cursor: pointer;
        }

        .admin-profile:hover {
            background-color: var(--light-color);
        }

        .profile-img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid var(--primary-color);
        }

        .profile-dropdown {
            position: absolute;
            top: 100%;
            right: 0;
            background: var(--white);
            border-radius: var(--border-radius);
            box-shadow: var(--shadow-lg);
            min-width: 200px;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-10px);
            transition: var(--transition);
            z-index: 1000;
            border: 1px solid var(--border-color);
        }

        .admin-profile:hover .profile-dropdown,
        .profile-dropdown:hover {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        .dropdown-header {
            padding: 15px 20px;
            border-bottom: 1px solid var(--border-color);
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: var(--white);
            border-radius: var(--border-radius) var(--border-radius) 0 0;
        }

        .dropdown-header h4 {
            margin: 0;
            font-size: 1rem;
        }

        .dropdown-header p {
            margin: 0;
            font-size: 0.85rem;
            opacity: 0.9;
        }

        .dropdown-menu {
            padding: 10px 0;
        }

        .dropdown-item {
            display: flex;
            align-items: center;
            padding: 12px 20px;
            color: var(--dark-color);
            text-decoration: none;
            transition: var(--transition);
            border: none;
            background: none;
            width: 100%;
            text-align: left;
            cursor: pointer;
        }

        .dropdown-item:hover {
            background-color: var(--light-color);
            color: var(--primary-color);
        }

        .dropdown-item i {
            width: 20px;
            margin-right: 12px;
            text-align: center;
        }

        .dropdown-item.logout {
            border-top: 1px solid var(--border-color);
            color: var(--danger-color);
        }

        .dropdown-item.logout:hover {
            background-color: rgba(220, 53, 69, 0.1);
            color: var(--danger-color);
        }

        /* Dashboard Content */
        .dashboard-content {
            padding: 30px;
            display: grid;
            gap: 30px;
        }

        /* Welcome Section */
        .welcome-section {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: var(--white);
            padding: 30px;
            border-radius: var(--border-radius);
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: var(--shadow-lg);
        }

        .welcome-content h2 {
            font-size: 2rem;
            margin-bottom: 10px;
            font-weight: 700;
        }

        .welcome-content p {
            font-size: 1.1rem;
            opacity: 0.9;
        }

        .welcome-actions {
            display: flex;
            gap: 15px;
        }

        .btn-welcome {
            padding: 12px 24px;
            background: rgba(255, 255, 255, 0.2);
            color: var(--white);
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-radius: var(--border-radius);
            text-decoration: none;
            font-weight: 600;
            transition: var(--transition);
            backdrop-filter: blur(10px);
        }

        .btn-welcome:hover {
            background: var(--white);
            color: var(--primary-color);
            transform: translateY(-2px);
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 25px;
        }

        .stat-card {
            background: linear-gradient(135deg, var(--white) 0%, #f8f9fa 100%);
            border-radius: var(--border-radius);
            padding: 25px;
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            transition: var(--transition);
            border-left: 4px solid var(--primary-color);
            position: relative;
            overflow: hidden;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 100px;
            height: 100px;
            background: linear-gradient(45deg, transparent, rgba(0, 102, 204, 0.05));
            border-radius: 50%;
            transform: translate(30px, -30px);
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
        }

        .stat-icon {
            width: 70px;
            height: 70px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 20px;
            font-size: 1.8rem;
            color: var(--white);
            position: relative;
            overflow: hidden;
        }

        .stat-icon::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(45deg, transparent 30%, rgba(255, 255, 255, 0.2) 50%, transparent 70%);
            transform: translateX(-100%);
            transition: transform 0.6s;
        }

        .stat-card:hover .stat-icon::before {
            transform: translateX(100%);
        }

        .stat-icon.users {
            background: linear-gradient(135deg, var(--primary-color), #4dabf7);
        }

        .stat-icon.bookings {
            background: linear-gradient(135deg, var(--success-color), #51cf66);
        }

        .stat-icon.revenue {
            background: linear-gradient(135deg, var(--warning-color), #ffd43b);
        }

        .stat-icon.destinations {
            background: linear-gradient(135deg, var(--info-color), #339af0);
        }

        .stat-icon.packages {
            background: linear-gradient(135deg, #e64980, #f783ac);
        }

        .stat-icon.reviews {
            background: linear-gradient(135deg, #9775fa, #b197fc);
        }

        .stat-info {
            flex: 1;
            position: relative;
            z-index: 1;
        }

        .stat-info h3 {
            font-size: 2.2rem;
            margin-bottom: 5px;
            color: var(--dark-color);
            font-weight: 700;
        }

        .stat-info p {
            color: var(--text-muted);
            font-size: 0.95rem;
            margin-bottom: 8px;
            font-weight: 500;
        }

        .stat-change {
            font-size: 0.8rem;
            font-weight: 600;
            padding: 2px 8px;
            border-radius: 12px;
        }

        .stat-change.positive {
            color: var(--success-color);
            background-color: rgba(40, 167, 69, 0.1);
        }

        .stat-change.negative {
            color: var(--danger-color);
            background-color: rgba(220, 53, 69, 0.1);
        }

        .stat-change.neutral {
            color: var(--text-muted);
            background-color: rgba(108, 117, 125, 0.1);
        }

        .stat-actions {
            position: absolute;
            top: 15px;
            right: 15px;
            opacity: 0;
            transition: var(--transition);
        }

        .stat-card:hover .stat-actions {
            opacity: 1;
        }

        .stat-action-btn {
            background: var(--primary-color);
            color: var(--white);
            border: none;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            cursor: pointer;
            transition: var(--transition);
            font-size: 0.8rem;
        }

        .stat-action-btn:hover {
            background: var(--primary-dark);
            transform: scale(1.1);
        }

        /* Main Dashboard Grid */
        .dashboard-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 30px;
        }

        /* Left Column */
        .left-column {
            display: grid;
            gap: 30px;
        }

        /* Right Column */
        .right-column {
            display: grid;
            gap: 30px;
        }

        /* Dashboard Cards */
        .dashboard-card {
            background-color: var(--white);
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            overflow: hidden;
            transition: var(--transition);
        }

        .dashboard-card:hover {
            box-shadow: var(--shadow-lg);
        }

        .card-header {
            padding: 20px 25px;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: linear-gradient(90deg, var(--white) 0%, var(--light-color) 100%);
        }

        .card-header h3 {
            font-size: 1.3rem;
            color: var(--primary-color);
            font-weight: 600;
            font-style: italic;
        }

        .card-actions {
            display: flex;
            gap: 10px;
        }

        .view-all {
            color: var(--primary-color);
            text-decoration: none;
            font-size: 0.9rem;
            font-weight: 500;
            padding: 5px 10px;
            border-radius: var(--border-radius);
            transition: var(--transition);
        }

        .view-all:hover {
            background-color: var(--primary-color);
            color: var(--white);
        }

        .chart-filter {
            padding: 5px 10px;
            border: 1px solid var(--border-color);
            border-radius: var(--border-radius);
            font-size: 0.9rem;
        }

        .card-body {
            padding: 25px;
        }

        .chart-card .card-body {
            height: 350px;
            position: relative;
        }

        /* Table Styles */
        .table-responsive {
            overflow-x: auto;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.9rem;
        }

        .data-table th,
        .data-table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid var(--border-color);
        }

        .data-table th {
            background-color: var(--light-color);
            font-weight: 600;
            color: var(--dark-color);
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .data-table td {
            color: var(--text-muted);
        }

        .data-table tr:hover {
            background-color: rgba(0, 102, 204, 0.05);
        }

        .no-data { 
            text-align: center;
            color: var(--text-muted);
            font-style: italic;
            padding: 40px;
        }

        /* Status Badges */
        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-badge.pending {
            background-color: rgba(255, 193, 7, 0.2);
            color: #856404;
        }

        .status-badge.confirmed {
            background-color: rgba(40, 167, 69, 0.2);
            color: #155724;
        }

        .status-badge.cancelled {
            background-color: rgba(220, 53, 69, 0.2);
            color: #721c24;
        }

        .status-badge.completed {
            background-color: rgba(23, 162, 184, 0.2);
            color: #0c5460;
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 5px;
        }

        .action-buttons .btn-icon {
            padding: 6px 8px;
            font-size: 0.8rem;
        }

        /* Top Destinations */
        .top-destinations-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .destination-item {
            display: flex;
            align-items: center;
            padding: 15px;
            background-color: var(--light-color);
            border-radius: var(--border-radius);
            transition: var(--transition);
        }

        .destination-item:hover {
            background-color: rgba(0, 102, 204, 0.05);
            transform: translateX(5px);
        }

        .destination-rank {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: var(--white);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            margin-right: 15px;
        }

        .destination-info {
            flex: 1;
        }

        .destination-info h4 {
            margin-bottom: 3px;
            color: var(--dark-color);
            font-size: 1rem;
        }

        .destination-info p {
            color: var(--text-muted);
            font-size: 0.85rem;
        }

        .destination-progress {
            width: 100px;
            height: 6px;
            background-color: rgba(0, 102, 204, 0.1);
            border-radius: 3px;
            overflow: hidden;
        }

        .progress-bar {
            height: 100%;
            background: linear-gradient(90deg, var(--primary-color), var(--primary-dark));
            border-radius: 3px;
            transition: width 0.3s ease;
        }

        /* Quick Actions */
        .quick-actions-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }

        .quick-action {
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 25px 20px;
            background: linear-gradient(135deg, var(--light-color) 0%, var(--white) 100%);
            border-radius: var(--border-radius);
            text-decoration: none;
            color: var(--dark-color);
            transition: var(--transition);
            border: 2px solid transparent;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .quick-action::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(0, 102, 204, 0.1), transparent);
            transition: left 0.5s;
        }

        .quick-action:hover::before {
            left: 100%;
        }

        .quick-action:hover {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: var(--white);
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-color);
        }

        .quick-action i {
            font-size: 2.5rem;
            margin-bottom: 15px;
            transition: var(--transition);
        }

        .quick-action:hover i {
            transform: scale(1.1);
        }

        .quick-action span {
            font-size: 0.95rem;
            font-weight: 600;
        }

        /* Activity Feed */
        .activity-feed {
            max-height: 400px;
            overflow-y: auto;
        }

        .activity-item {
            display: flex;
            align-items: center;
            padding: 15px 0;
            border-bottom: 1px solid var(--border-color);
        }

        .activity-item:last-child {
            border-bottom: none;
        }

        .activity-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--primary-color);
            color: var(--white);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-size: 0.9rem;
        }

        .activity-content {
            flex: 1;
        }

        .activity-content h5 {
            margin-bottom: 3px;
            color: var(--dark-color);
            font-size: 0.9rem;
        }

        .activity-content p {
            color: var(--text-muted);
            font-size: 0.8rem;
        }

        .activity-time {
            color: var(--text-muted);
            font-size: 0.8rem;
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 992px) {
            .stats-grid {
                grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            }
            
            .quick-actions-grid {
                grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            }
        }

        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }

            .admin-container.sidebar-open .sidebar {
                transform: translateX(0);
            }

            .main-content {
                margin-left: 0;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .quick-actions-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .dashboard-content {
                padding: 20px;
            }
            
            .main-header {
                padding: 0 15px;
            }
            
            .card-header {
                padding: 15px 20px;
            }
            
            .card-body {
                padding: 20px;
            }

            .welcome-section {
                flex-direction: column;
                text-align: center;
                gap: 20px;
            }
        }

        @media (max-width: 480px) {
            .quick-actions-grid {
                grid-template-columns: 1fr;
            }

            .dashboard-content {
                padding: 15px;
            }
            
            .stat-card {
                padding: 20px;
            }
            
            .stat-icon {
                width: 60px;
                height: 60px;
                font-size: 1.5rem;
            }
            
            .stat-info h3 {
                font-size: 1.8rem;
            }
        }

        /* Sidebar Collapsed State */
        .admin-container.sidebar-collapsed .sidebar {
            width: 70px;
        }

        .admin-container.sidebar-collapsed .main-content {
            margin-left: 70px;
        }

        .admin-container.sidebar-collapsed .sidebar-nav span,
        .admin-container.sidebar-collapsed .sidebar-header h2,
        .admin-container.sidebar-collapsed .sidebar-header p {
            display: none;
        }

        .admin-container.sidebar-collapsed .sidebar-nav a {
            justify-content: center;
            padding: 15px 10px;
        }

        .admin-container.sidebar-collapsed .sidebar-nav i {
            margin-right: 0;
        }

        /* Custom Scrollbar */
        .sidebar::-webkit-scrollbar,
        .activity-feed::-webkit-scrollbar {
            width: 6px;
        }

        .sidebar::-webkit-scrollbar-track,
        .activity-feed::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, 0.1);
        }

        .sidebar::-webkit-scrollbar-thumb,
        .activity-feed::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.3);
            border-radius: 3px;
        }

        .sidebar::-webkit-scrollbar-thumb:hover,
        .activity-feed::-webkit-scrollbar-thumb:hover {
            background: rgba(255, 255, 255, 0.5);
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <!-- Sidebar -->
        <aside class="sidebar">
            <div class="sidebar-header">
                <h2><i class="fas fa-plane"></i> EXPLORE & MORE</h2>
                <p>Admin Panel</p>
            </div>
            
            <nav class="sidebar-nav">
                <ul>
                    <li class="active">
                        <a href="index.php">
                            <i class="fas fa-tachometer-alt"></i>
                            <span>Dashboard</span>
                        </a>
                    </li>
                    <li>
                        <a href="users.php">
                            <i class="fas fa-users"></i>
                            <span>Users</span>
                        </a>
                    </li>
                    <li>
                        <a href="bookings.php">
                            <i class="fas fa-calendar-check"></i>
                            <span>Bookings</span>
                        </a>
                    </li>
                    <li>
                        <a href="destinations.php">
                            <i class="fas fa-map-marker-alt"></i>
                            <span>Destinations</span>
                        </a>
                    </li>
                    <li>
                        <a href="tour-packages.php">
                            <i class="fas fa-suitcase"></i>
                            <span>Tour Packages</span>
                        </a>
                    </li>
                    <li>
                        <a href="accommodations.php">
                            <i class="fas fa-bed"></i>
                            <span>Accommodations</span>
                        </a>
                    </li>
                    <li>
                        <a href="transport.php">
                            <i class="fas fa-bus"></i>
                            <span>Transport</span>
                        </a>
                    </li>
                    <li>
                        <a href="reviews.php">
                            <i class="fas fa-star"></i>
                            <span>Reviews</span>
                        </a>
                    </li>
                    <li>
                        <a href="payments.php">
                            <i class="fas fa-credit-card"></i>
                            <span>Payments</span>
                        </a>
                    </li>
                    <li>
                        <a href="reports.php">
                            <i class="fas fa-chart-bar"></i>
                            <span>Reports</span>
                        </a>
                    </li>
                    
                </ul>
            </nav>
        </aside>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Header -->
            <header class="main-header">
                <div class="header-left">
                    <button class="sidebar-toggle">
                        <i class="fas fa-bars"></i>
                    </button>
                    <h1>Dashboard</h1>
                </div>
                
                <div class="header-right">
                    <div class="header-actions">
                        <button class="btn-icon" title="Notifications">
                            <i class="fas fa-bell"></i>
                            <span class="badge">3</span>
                        </button>
                        <button class="btn-icon" title="Messages">
                            <i class="fas fa-envelope"></i>
                            <span class="badge">5</span>
                        </button>
                    </div>
                    
                    <!-- Enhanced Admin Profile with Dropdown -->
                    <div class="admin-profile">
                        <img src="/placeholder.svg?height=40&width=40&text=Admin" alt="Admin" class="profile-img">
                        <span>Welcome, <?php echo htmlspecialchars(explode(' ', $_SESSION['admin_name'] ?? 'Admin')[0]); ?></span>
                        <i class="fas fa-chevron-down" style="margin-left: 8px; font-size: 0.8rem;"></i>
                        
                        <!-- Dropdown Menu -->
                        <div class="profile-dropdown">
                            <div class="dropdown-header">
                                <h4><?php echo htmlspecialchars($_SESSION['admin_name'] ?? 'Admin'); ?></h4>
                                <p><?php echo htmlspecialchars($_SESSION['admin_email'] ?? 'admin@example.com'); ?></p>
                            </div>
                            <div class="dropdown-menu">
                                <a href="profile.php" class="dropdown-item">
                                    <i class="fas fa-user"></i>
                                    <span>My Profile</span>
                                </a>
                                <a href="settings.php" class="dropdown-item">
                                    <i class="fas fa-cog"></i>
                                    <span>Settings</span>
                                </a>
                                <a href="help.php" class="dropdown-item">
                                    <i class="fas fa-question-circle"></i>
                                    <span>Help & Support</span>
                                </a>
                                <hr style="margin: 10px 0; border: none; border-top: 1px solid var(--border-color);">
                                <a href="logout.php" class="dropdown-item logout">
                                    <i class="fas fa-sign-out-alt"></i>
                                    <span>Logout</span>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </header>
            
            <!-- Dashboard Content -->
            <div class="dashboard-content">
                <!-- Welcome Section -->
                <div class="welcome-section">
                    <div class="welcome-content">
                        <h2>Welcome back, <?php echo htmlspecialchars(explode(' ', $_SESSION['admin_name'] ?? 'Admin')[0]); ?>!</h2>
                        <p>Here's what's happening with your travel business today.</p>
                    </div>
                    <div class="welcome-actions">
                        <a href="bookings.php" class="btn-welcome">
                            <i class="fas fa-calendar-plus"></i> New Booking
                        </a>
                        <a href="reports.php" class="btn-welcome">
                            <i class="fas fa-chart-line"></i> View Reports
                        </a>
                    </div>
                </div>

                <!-- Stats Cards -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon users">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo number_format($totalUsers); ?></h3>
                            <p>Total Users</p>
                            <span class="stat-change positive">+12% from last month</span>
                        </div>
                        <div class="stat-actions">
                            <a href="users.php" class="stat-action-btn" title="Manage Users">
                                <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon bookings">
                            <i class="fas fa-calendar-check"></i>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo number_format($totalBookings); ?></h3>
                            <p>Total Bookings</p>
                            <span class="stat-change positive">+8% from last month</span>
                        </div>
                        <div class="stat-actions">
                            <a href="bookings.php" class="stat-action-btn" title="Manage Bookings">
                                <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon revenue">
                            <i class="fas fa-dollar-sign"></i>
                        </div>
                        <div class="stat-info">
                            <h3>$<?php echo number_format($totalRevenue, 2); ?></h3>
                            <p>Total Revenue</p>
                            <span class="stat-change positive">+15% from last month</span>
                        </div>
                        <div class="stat-actions">
                            <a href="payments.php" class="stat-action-btn" title="View Payments">
                                <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon destinations">
                            <i class="fas fa-map-marker-alt"></i>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo number_format($totalDestinations); ?></h3>
                            <p>Destinations</p>
                            <span class="stat-change neutral">No change</span>
                        </div>
                        <div class="stat-actions">
                            <a href="destinations.php" class="stat-action-btn" title="Manage Destinations">
                                <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon packages">
                            <i class="fas fa-suitcase"></i>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo number_format($totalTourPackages); ?></h3>
                            <p>Tour Packages</p>
                            <span class="stat-change positive">+2 new packages</span>
                        </div>
                        <div class="stat-actions">
                            <a href="tour-packages.php" class="stat-action-btn" title="Manage Packages">
                                <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon reviews">
                            <i class="fas fa-star"></i>
                        </div>
                        <div class="stat-info">
                            <h3><?php echo number_format($totalReviews); ?></h3>
                            <p>Customer Reviews</p>
                            <span class="stat-change positive">+25% from last month</span>
                        </div>
                        <div class="stat-actions">
                            <a href="reviews.php" class="stat-action-btn" title="Manage Reviews">
                                <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                </div>
                
                <!-- Main Dashboard Grid -->
                <div class="dashboard-grid">
                    <!-- Left Column -->
                    <div class="left-column">
                        <!-- Revenue Chart -->
                        <div class="dashboard-card chart-card">
                            <div class="card-header">
                                <h3>Monthly Revenue Trend</h3>
                                <div class="card-actions">
                                    <select class="chart-filter">
                                        <option value="12">Last 12 Months</option>
                                        <option value="6">Last 6 Months</option>
                                        <option value="3">Last 3 Months</option>
                                    </select>
                                </div>
                            </div>
                            <div class="card-body">
                                <canvas id="revenueChart"></canvas>
                            </div>
                        </div>
                        
                        <!-- Recent Bookings -->
                        <div class="dashboard-card">
                            <div class="card-header">
                                <h3>Recent Bookings</h3>
                                <div class="card-actions">
                                    <a href="bookings.php?action=add" class="btn-icon" title="Add Booking">
                                        <i class="fas fa-plus"></i>
                                    </a>
                                    <a href="bookings.php" class="view-all">View All</a>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="data-table">
                                        <thead>
                                            <tr>
                                                <th>ID</th>
                                                <th>Customer</th>
                                                <th>Tour Package</th>
                                                <th>Date</th>
                                                <th>Status</th>
                                                <th>Amount</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($recentBookings)): ?>
                                                <tr>
                                                    <td colspan="7" class="no-data">No recent bookings</td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($recentBookings as $booking): ?>
                                                    <tr>
                                                        <td>#<?php echo $booking['booking_id']; ?></td>
                                                        <td><?php echo htmlspecialchars($booking['first_name'] . ' ' . $booking['last_name']); ?></td>
                                                        <td><?php echo htmlspecialchars($booking['tour_package_name']); ?></td>
                                                        <td><?php echo date('M j, Y', strtotime($booking['booking_date'])); ?></td>
                                                        <td>
                                                            <span class="status-badge <?php echo $booking['booking_status']; ?>">
                                                                <?php echo ucfirst($booking['booking_status']); ?>
                                                            </span>
                                                        </td>
                                                        <td>$<?php echo number_format($booking['total_price'], 2); ?></td>
                                                        <td>
                                                            <div class="action-buttons">
                                                                <a href="bookings.php?view=<?php echo $booking['booking_id']; ?>" class="btn-icon" title="View">
                                                                    <i class="fas fa-eye"></i>
                                                                </a>
                                                                <a href="bookings.php?edit=<?php echo $booking['booking_id']; ?>" class="btn-icon" title="Edit">
                                                                    <i class="fas fa-edit"></i>
                                                                </a>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Right Column -->
                    <div class="right-column">
                        <!-- Booking Status Chart -->
                        <div class="dashboard-card">
                            <div class="card-header">
                                <h3>Booking Status</h3>
                            </div>
                            <div class="card-body">
                                <canvas id="bookingStatusChart"></canvas>
                            </div>
                        </div>
                        
                        <!-- Top Destinations -->
                        <div class="dashboard-card">
                            <div class="card-header">
                                <h3>Top Destinations</h3>
                                <div class="card-actions">
                                    <a href="destinations.php?action=add" class="btn-icon" title="Add Destination">
                                        <i class="fas fa-plus"></i>
                                    </a>
                                    <a href="destinations.php" class="view-all">View All</a>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="top-destinations-list">
                                    <?php if (empty($topDestinations)): ?>
                                        <div class="no-data">No destination data available</div>
                                    <?php else: ?>
                                        <?php foreach ($topDestinations as $index => $destination): ?>
                                            <div class="destination-item">
                                                <div class="destination-rank"><?php echo $index + 1; ?></div>
                                                <div class="destination-info">
                                                    <h4><?php echo htmlspecialchars($destination['destination_name']); ?></h4>
                                                    <p><?php echo $destination['booking_count']; ?> bookings</p>
                                                </div>
                                                <div class="destination-progress">
                                                    <div class="progress-bar" style="width: <?php echo min(100, ($destination['booking_count'] / max(1, $topDestinations[0]['booking_count'])) * 100); ?>%"></div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Recent Activity -->
                        <div class="dashboard-card">
                            <div class="card-header">
                                <h3>Recent Activity</h3>
                            </div>
                            <div class="card-body">
                                <div class="activity-feed">
                                    <?php if (empty($recentActivities)): ?>
                                        <div class="no-data">No recent activity</div>
                                    <?php else: ?>
                                        <?php foreach ($recentActivities as $activity): ?>
                                            <div class="activity-item">
                                                <div class="activity-icon">
                                                    <i class="fas fa-calendar-check"></i>
                                                </div>
                                                <div class="activity-content">
                                                    <h5>New booking by <?php echo htmlspecialchars($activity['user_name']); ?></h5>
                                                    <p><?php echo htmlspecialchars($activity['item_name']); ?></p>
                                                </div>
                                                <div class="activity-time">
                                                    <?php echo date('M j', strtotime($activity['date'])); ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Quick Actions -->
                <div class="dashboard-card">
                    <div class="card-header">
                        <h3>Quick Actions</h3>
                        <div class="card-actions">
                            <span style="color: var(--text-muted); font-size: 0.9rem;">Frequently used actions</span>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="quick-actions-grid">
                            <a href="destinations.php?action=add" class="quick-action">
                                <i class="fas fa-map-marker-alt"></i>
                                <span>Add Destination</span>
                            </a>
                            <a href="tour-packages.php?action=add" class="quick-action">
                                <i class="fas fa-suitcase"></i>
                                <span>Add Tour Package</span>
                            </a>
                            <a href="accommodations.php?action=add" class="quick-action">
                                <i class="fas fa-bed"></i>
                                <span>Add Accommodation</span>
                            </a>
                            <a href="transport.php?action=add" class="quick-action">
                                <i class="fas fa-bus"></i>
                                <span>Add Transport</span>
                            </a>
                            <a href="users.php" class="quick-action">
                                <i class="fas fa-users"></i>
                                <span>Manage Users</span>
                            </a>
                            <a href="reviews.php" class="quick-action">
                                <i class="fas fa-star"></i>
                                <span>Manage Reviews</span>
                            </a>
                            <a href="reports.php" class="quick-action">
                                <i class="fas fa-chart-line"></i>
                                <span>View Reports</span>
                            </a>
                            
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
    
    <script>
        // Revenue Chart
        const revenueCtx = document.getElementById('revenueChart').getContext('2d');
        const monthlyData = <?php echo json_encode($monthlyRevenue); ?>;
        
        const revenueLabels = monthlyData.map(item => {
            const date = new Date(item.month + '-01');
            return date.toLocaleDateString('en-US', { month: 'short', year: 'numeric' });
        });
        
        const revenueData = monthlyData.map(item => parseFloat(item.revenue));
        
        new Chart(revenueCtx, {
            type: 'line',
            data: {
                labels: revenueLabels,
                datasets: [{
                    label: 'Revenue ($)',
                    data: revenueData,
                    borderColor: '#0066cc',
                    backgroundColor: 'rgba(0, 102, 204, 0.1)',
                    borderWidth: 3,
                    fill: true,
                    tension: 0.4,
                    pointBackgroundColor: '#0066cc',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return '$' + value.toLocaleString();
                            }
                        },
                        grid: {
                            color: 'rgba(0, 0, 0, 0.1)'
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });
        
        // Booking Status Chart
        const statusCtx = document.getElementById('bookingStatusChart').getContext('2d');
        const statusData = <?php echo json_encode($bookingStatusData); ?>;
        
        const statusLabels = statusData.map(item => item.booking_status.charAt(0).toUpperCase() + item.booking_status.slice(1));
        const statusCounts = statusData.map(item => parseInt(item.count));
        
        new Chart(statusCtx, {
            type: 'doughnut',
            data: {
                labels: statusLabels,
                datasets: [{
                    data: statusCounts,
                    backgroundColor: [
                        '#28a745',
                        '#ffc107',
                        '#dc3545',
                        '#17a2b8',
                        '#6c757d'
                    ],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            padding: 20,
                            usePointStyle: true
                        }
                    }
                }
            }
        });
        
        // Sidebar toggle
        document.querySelector('.sidebar-toggle').addEventListener('click', function() {
            document.querySelector('.admin-container').classList.toggle('sidebar-collapsed');
        });
        
        // Real-time updates (simulated)
        setInterval(function() {
            // Update notification badges
            const badges = document.querySelectorAll('.badge');
            badges.forEach(badge => {
                const currentValue = parseInt(badge.textContent);
                if (Math.random() > 0.8) { // 20% chance to update
                    badge.textContent = currentValue + 1;
                }
            });
        }, 30000); // Update every 30 seconds
    </script>
</body>
</html>