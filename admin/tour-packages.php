<?php
session_start();
require_once '../connect.php';

// Check if admin is logged in
if (!isset($_SESSION['admin_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

// Handle tour package actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'delete':
                $tourPackageId = (int)$_POST['tour_package_id'];
                try {
                    $stmt = $conn->prepare("DELETE FROM tour_packages WHERE tour_package_id = :tour_package_id");
                    $stmt->bindParam(':tour_package_id', $tourPackageId);
                    $stmt->execute();
                    $success = "Tour package deleted successfully";
                } catch(PDOException $e) {
                    $error = "Error deleting tour package: " . $e->getMessage();
                }
                break;
                
            case 'add_tour_package':
                $tourPackageName = sanitizeInput($_POST['tour_package_name']);
                $description = sanitizeInput($_POST['description']);
                $destinationId = (int)$_POST['destination_id'];
                $agentId = !empty($_POST['agent_id']) ? (int)$_POST['agent_id'] : null;
                $duration = (int)$_POST['duration'];
                $price = (float)$_POST['price'];
                $startDate = sanitizeInput($_POST['start_date']);
                $endDate = sanitizeInput($_POST['end_date']);
                $capacity = (int)$_POST['capacity'];
                $tourStatus = sanitizeInput($_POST['tour_status']);
                $tourLanguage = sanitizeInput($_POST['tour_language']);
                
                try {
                    $stmt = $conn->prepare("INSERT INTO tour_packages (tour_package_name, description, destination_id, agent_id, duration, price, start_date, end_date, capacity, tour_status, tour_language) VALUES (:tour_package_name, :description, :destination_id, :agent_id, :duration, :price, :start_date, :end_date, :capacity, :tour_status, :tour_language)");
                    $stmt->bindParam(':tour_package_name', $tourPackageName);
                    $stmt->bindParam(':description', $description);
                    $stmt->bindParam(':destination_id', $destinationId);
                    $stmt->bindParam(':agent_id', $agentId);
                    $stmt->bindParam(':duration', $duration);
                    $stmt->bindParam(':price', $price);
                    $stmt->bindParam(':start_date', $startDate);
                    $stmt->bindParam(':end_date', $endDate);
                    $stmt->bindParam(':capacity', $capacity);
                    $stmt->bindParam(':tour_status', $tourStatus);
                    $stmt->bindParam(':tour_language', $tourLanguage);
                    $stmt->execute();
                    $success = "Tour package added successfully";
                } catch(PDOException $e) {
                    $error = "Error adding tour package: " . $e->getMessage();
                }
                break;
                
            case 'edit_tour_package':
                $tourPackageId = (int)$_POST['tour_package_id'];
                $tourPackageName = sanitizeInput($_POST['tour_package_name']);
                $description = sanitizeInput($_POST['description']);
                $destinationId = (int)$_POST['destination_id'];
                $agentId = !empty($_POST['agent_id']) ? (int)$_POST['agent_id'] : null;
                $duration = (int)$_POST['duration'];
                $price = (float)$_POST['price'];
                $startDate = sanitizeInput($_POST['start_date']);
                $endDate = sanitizeInput($_POST['end_date']);
                $capacity = (int)$_POST['capacity'];
                $tourStatus = sanitizeInput($_POST['tour_status']);
                $tourLanguage = sanitizeInput($_POST['tour_language']);
                
                try {
                    $stmt = $conn->prepare("UPDATE tour_packages SET tour_package_name = :tour_package_name, description = :description, destination_id = :destination_id, agent_id = :agent_id, duration = :duration, price = :price, start_date = :start_date, end_date = :end_date, capacity = :capacity, tour_status = :tour_status, tour_language = :tour_language WHERE tour_package_id = :tour_package_id");
                    $stmt->bindParam(':tour_package_name', $tourPackageName);
                    $stmt->bindParam(':description', $description);
                    $stmt->bindParam(':destination_id', $destinationId);
                    $stmt->bindParam(':agent_id', $agentId);
                    $stmt->bindParam(':duration', $duration);
                    $stmt->bindParam(':price', $price);
                    $stmt->bindParam(':start_date', $startDate);
                    $stmt->bindParam(':end_date', $endDate);
                    $stmt->bindParam(':capacity', $capacity);
                    $stmt->bindParam(':tour_status', $tourStatus);
                    $stmt->bindParam(':tour_language', $tourLanguage);
                    $stmt->bindParam(':tour_package_id', $tourPackageId);
                    $stmt->execute();
                    $success = "Tour package updated successfully";
                } catch(PDOException $e) {
                    $error = "Error updating tour package: " . $e->getMessage();
                }
                break;
        }
    }
}

// Get destinations for dropdown
try {
    $destStmt = $conn->query("SELECT destination_id, destination_name FROM destinations ORDER BY destination_name");
    $destinations = $destStmt->fetchAll();
} catch(PDOException $e) {
    $destinations = [];
}

// Get agents for dropdown
try {
    $agentStmt = $conn->query("SELECT user_id, CONCAT(first_name, ' ', last_name) as agent_name FROM users WHERE role = 'agent' ORDER BY first_name");
    $agents = $agentStmt->fetchAll();
} catch(PDOException $e) {
    $agents = [];
}

// Get tour packages with pagination
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 20;
$offset = ($page - 1) * $perPage;

// Search functionality
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$searchCondition = '';
$searchParams = [];

if (!empty($search)) {
    $searchCondition = "WHERE (tp.tour_package_name LIKE :search OR d.destination_name LIKE :search OR tp.tour_status LIKE :search)";
    $searchParams[':search'] = "%$search%";
}

try {
    // Get total count
    $countSql = "SELECT COUNT(*) as total FROM tour_packages tp 
                 JOIN destinations d ON tp.destination_id = d.destination_id 
                 $searchCondition";
    $countStmt = $conn->prepare($countSql);
    foreach ($searchParams as $key => $value) {
        $countStmt->bindValue($key, $value);
    }
    $countStmt->execute();
    $totalTourPackages = $countStmt->fetch()['total'];
    $totalPages = ceil($totalTourPackages / $perPage);
    
    // Get tour packages with booking count
    $sql = "SELECT tp.*, d.destination_name, CONCAT(u.first_name, ' ', u.last_name) as agent_name, COUNT(b.booking_id) as booking_count 
            FROM tour_packages tp 
            JOIN destinations d ON tp.destination_id = d.destination_id 
            LEFT JOIN users u ON tp.agent_id = u.user_id 
            LEFT JOIN bookings b ON tp.tour_package_id = b.tour_id 
            $searchCondition 
            GROUP BY tp.tour_package_id 
            ORDER BY tp.created_at DESC 
            LIMIT :offset, :limit";
    
    $stmt = $conn->prepare($sql);
    foreach ($searchParams as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->execute();
    $tourPackages = $stmt->fetchAll();
    
} catch(PDOException $e) {
    error_log("Tour packages page error: " . $e->getMessage());
    $tourPackages = [];
    $totalTourPackages = 0;
    $totalPages = 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tour Packages Management - Admin Panel</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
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

        .admin-container {
            display: flex;
            min-height: 100vh;
        }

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

        .sidebar-footer {
            position: absolute;
            bottom: 0;
            width: 100%;
            padding: 20px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            background: rgba(0, 0, 0, 0.2);
        }

        .logout-btn {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            border-radius: var(--border-radius);
            transition: var(--transition);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .logout-btn:hover {
            background-color: var(--danger-color);
            color: var(--white);
            border-color: var(--danger-color);
            transform: translateY(-2px);
        }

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

        .admin-profile {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 8px 15px;
            border-radius: var(--border-radius);
            transition: var(--transition);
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

        .dashboard-content {
            padding: 30px;
        }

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

        .card-body {
            padding: 25px;
        }

        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 5px;
            display: flex;
            align-items: center;
        }
        
        .alert i {
            margin-right: 10px;
        }
        
        .alert-success {
            background-color: rgba(40, 167, 69, 0.1);
            color: #155724;
            border: 1px solid rgba(40, 167, 69, 0.2);
        }
        
        .alert-danger {
            background-color: rgba(220, 53, 69, 0.1);
            color: #721c24;
            border: 1px solid rgba(220, 53, 69, 0.2);
        }
        
        .header-actions {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .search-form {
            display: flex;
            align-items: center;
        }
        
        .search-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .search-group input {
            padding: 8px 12px;
            border: 1px solid var(--border-color);
            border-radius: 4px;
            font-size: 0.9rem;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: var(--border-radius);
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            font-size: 0.9rem;
            font-weight: 500;
            transition: var(--transition);
            text-align: center;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: var(--white);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow);
        }

        .btn-warning {
            background: linear-gradient(135deg, var(--warning-color), #ffd43b);
            color: var(--dark-color);
        }

        .btn-danger {
            background: linear-gradient(135deg, var(--danger-color), #f03e3e);
            color: var(--white);
        }

        .btn-secondary {
            background-color: var(--secondary-color);
            color: var(--white);
        }

        .btn-secondary:hover {
            background-color: #5a6268;
        }

        .btn-sm {
            padding: 6px 10px;
            font-size: 0.8rem;
        }
        
        .action-buttons {
            display: flex;
            gap: 5px;
        }
        
        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 15px;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid var(--border-color);
        }
        
        .pagination-info {
            color: var(--text-muted);
            font-size: 0.9rem;
        }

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

        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-badge.available {
            background-color: rgba(40, 167, 69, 0.2);
            color: #155724;
        }
        
        .status-badge.fully_booked {
            background-color: rgba(255, 193, 7, 0.2);
            color: #856404;
        }
        
        .status-badge.cancelled {
            background-color: rgba(220, 53, 69, 0.2);
            color: #721c24;
        }
        
        .status-badge.completed {
            background-color: rgba(23, 162, 184, 0.2);
            color: #0c5460;
        }

        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
        }
        
        .modal-content {
            background-color: var(--white);
            margin: 2% auto;
            border-radius: 8px;
            width: 90%;
            max-width: 800px;
            box-shadow: var(--shadow-lg);
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .modal-header {
            padding: 20px 25px;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-header h3 {
            margin: 0;
            color: var(--primary-color);
            font-style: italic;
        }
        
        .close {
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            color: var(--text-muted);
        }
        
        .close:hover {
            color: var(--dark-color);
        }
        
        .modal-body {
            padding: 25px;
        }
        
        .modal-footer {
            padding: 20px 25px;
            border-top: 1px solid var(--border-color);
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: var(--dark-color);
        }
        
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid var(--border-color);
            border-radius: 4px;
            font-size: 14px;
        }
        
        .form-group textarea {
            height: 100px;
            resize: vertical;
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

            .dashboard-content {
                padding: 20px;
            }
        }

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

        .sidebar::-webkit-scrollbar {
            width: 6px;
        }

        .sidebar::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, 0.1);
        }

        .sidebar::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.3);
            border-radius: 3px;
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <aside class="sidebar">
            <div class="sidebar-header">
                <h2><i class="fas fa-plane"></i> EXPLORE & MORE</h2>
                <p>Admin Panel</p>
            </div>
            
            <nav class="sidebar-nav">
                <ul>
                    <li><a href="index.php"><i class="fas fa-tachometer-alt"></i><span>Dashboard</span></a></li>
                    <li><a href="users.php"><i class="fas fa-users"></i><span>Users</span></a></li>
                    <li><a href="bookings.php"><i class="fas fa-calendar-check"></i><span>Bookings</span></a></li>
                    <li><a href="destinations.php"><i class="fas fa-map-marker-alt"></i><span>Destinations</span></a></li>
                    <li class="active"><a href="tour-packages.php"><i class="fas fa-suitcase"></i><span>Tour Packages</span></a></li>
                    <li><a href="accommodations.php"><i class="fas fa-bed"></i><span>Accommodations</span></a></li>
                    <li><a href="transport.php"><i class="fas fa-bus"></i><span>Transport</span></a></li>
                    <li><a href="reviews.php"><i class="fas fa-star"></i><span>Reviews</span></a></li>
                    <li><a href="payments.php"><i class="fas fa-credit-card"></i><span>Payments</span></a></li>
                    <li><a href="reports.php"><i class="fas fa-chart-bar"></i><span>Reports</span></a></li>
                    <li><a href="settings.php"><i class="fas fa-cog"></i><span>Settings</span></a></li>
                </ul>
            </nav>
            
            <div class="sidebar-footer">
                <a href="logout.php" class="logout-btn">
                    <i class="fas fa-sign-out-alt"></i><span>Logout</span>
                </a>
            </div>
        </aside>
        
        <main class="main-content">
            <header class="main-header">
                <div class="header-left">
                    <button class="sidebar-toggle"><i class="fas fa-bars"></i></button>
                    <h1>Tour Packages Management</h1>
                </div>
                <div class="header-right">
                    <div class="admin-profile">
                        <img src="/placeholder.svg?height=40&width=40&text=Admin" alt="Admin" class="profile-img">
                        <span>Welcome, <?php echo htmlspecialchars($_SESSION['admin_name'] ?? 'Admin'); ?></span>
                    </div>
                </div>
            </header>
            
            <div class="dashboard-content">
                <?php if (isset($success)): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($error)): ?>
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                    </div>
                <?php endif; ?>
                
                <div class="dashboard-card">
                    <div class="card-header">
                        <h3>All Tour Packages (<?php echo number_format($totalTourPackages); ?>)</h3>
                        <div class="header-actions">
                            <button class="btn btn-primary" onclick="openAddTourPackageModal()">
                                <i class="fas fa-plus"></i> Add Tour Package
                            </button>
                            <form method="GET" class="search-form">
                                <div class="search-group">
                                    <input type="text" name="search" placeholder="Search tour packages..." value="<?php echo htmlspecialchars($search); ?>">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-search"></i>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                    
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Package Name</th>
                                        <th>Destination</th>
                                        <th>Duration</th>
                                        <th>Price</th>
                                        <th>Capacity</th>
                                        <th>Status</th>
                                        <th>Bookings</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($tourPackages)): ?>
                                        <tr>
                                            <td colspan="9" class="no-data">No tour packages found</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($tourPackages as $package): ?>
                                            <tr>
                                                <td><?php echo $package['tour_package_id']; ?></td>
                                                <td><?php echo htmlspecialchars($package['tour_package_name']); ?></td>
                                                <td><?php echo htmlspecialchars($package['destination_name']); ?></td>
                                                <td><?php echo $package['duration']; ?> days</td>
                                                <td>$<?php echo number_format($package['price'], 2); ?></td>
                                                <td><?php echo $package['capacity']; ?> people</td>
                                                <td>
                                                    <span class="status-badge <?php echo $package['tour_status']; ?>">
                                                        <?php echo ucfirst(str_replace('_', ' ', $package['tour_status'])); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo $package['booking_count']; ?> bookings</td>
                                                <td>
                                                    <div class="action-buttons">
                                                        <button class="btn btn-warning btn-sm" onclick="openEditTourPackageModal(<?php echo htmlspecialchars(json_encode($package)); ?>)" title="Edit Package">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        
                                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this tour package?')">
                                                            <input type="hidden" name="action" value="delete">
                                                            <input type="hidden" name="tour_package_id" value="<?php echo $package['tour_package_id']; ?>">
                                                            <button type="submit" class="btn btn-danger btn-sm" title="Delete Package">
                                                                <i class="fas fa-trash"></i>
                                                            </button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <?php if ($totalPages > 1): ?>
                            <div class="pagination">
                                <?php
                                $queryParams = $_GET;
                                unset($queryParams['page']);
                                $queryString = http_build_query($queryParams);
                                $queryString = !empty($queryString) ? '&' . $queryString : '';
                                ?>
                                
                                <?php if ($page > 1): ?>
                                    <a href="?page=<?php echo ($page - 1) . $queryString; ?>" class="btn btn-primary">
                                        <i class="fas fa-chevron-left"></i> Previous
                                    </a>
                                <?php endif; ?>
                                
                                <span class="pagination-info">
                                    Page <?php echo $page; ?> of <?php echo $totalPages; ?>
                                </span>
                                
                                <?php if ($page < $totalPages): ?>
                                    <a href="?page=<?php echo ($page + 1) . $queryString; ?>" class="btn btn-primary">
                                        Next <i class="fas fa-chevron-right"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>
    
    <!-- Add Tour Package Modal -->
    <div id="addTourPackageModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Add New Tour Package</h3>
                <span class="close" onclick="closeAddTourPackageModal()">&times;</span>
            </div>
            <form method="POST" id="addTourPackageForm">
                <input type="hidden" name="action" value="add_tour_package">
                <div class="modal-body">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="tour_package_name">Package Name</label>
                            <input type="text" id="tour_package_name" name="tour_package_name" required>
                        </div>
                        <div class="form-group">
                            <label for="destination_id">Destination</label>
                            <select id="destination_id" name="destination_id" required>
                                <option value="">Select Destination</option>
                                <?php foreach ($destinations as $dest): ?>
                                    <option value="<?php echo $dest['destination_id']; ?>"><?php echo htmlspecialchars($dest['destination_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="duration">Duration (days)</label>
                            <input type="number" id="duration" name="duration" min="1" required>
                        </div>
                        <div class="form-group">
                            <label for="price">Price ($)</label>
                            <input type="number" id="price" name="price" step="0.01" min="0" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="capacity">Capacity</label>
                            <input type="number" id="capacity" name="capacity" min="1" required>
                        </div>
                        <div class="form-group">
                            <label for="agent_id">Agent (Optional)</label>
                            <select id="agent_id" name="agent_id">
                                <option value="">Select Agent</option>
                                <?php foreach ($agents as $agent): ?>
                                    <option value="<?php echo $agent['user_id']; ?>"><?php echo htmlspecialchars($agent['agent_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="start_date">Start Date</label>
                            <input type="date" id="start_date" name="start_date">
                        </div>
                        <div class="form-group">
                            <label for="end_date">End Date</label>
                            <input type="date" id="end_date" name="end_date">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="tour_status">Status</label>
                            <select id="tour_status" name="tour_status" required>
                                <option value="available">Available</option>
                                <option value="fully_booked">Fully Booked</option>
                                <option value="cancelled">Cancelled</option>
                                <option value="completed">Completed</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="tour_language">Language</label>
                            <input type="text" id="tour_language" name="tour_language" value="English">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="description">Description</label>
                        <textarea id="description" name="description" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeAddTourPackageModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Tour Package</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Edit Tour Package Modal -->
    <div id="editTourPackageModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Edit Tour Package</h3>
                <span class="close" onclick="closeEditTourPackageModal()">&times;</span>
            </div>
            <form method="POST" id="editTourPackageForm">
                <input type="hidden" name="action" value="edit_tour_package">
                <input type="hidden" name="tour_package_id" id="edit_tour_package_id">
                <div class="modal-body">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="edit_tour_package_name">Package Name</label>
                            <input type="text" id="edit_tour_package_name" name="tour_package_name" required>
                        </div>
                        <div class="form-group">
                            <label for="edit_destination_id">Destination</label>
                            <select id="edit_destination_id" name="destination_id" required>
                                <option value="">Select Destination</option>
                                <?php foreach ($destinations as $dest): ?>
                                    <option value="<?php echo $dest['destination_id']; ?>"><?php echo htmlspecialchars($dest['destination_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="edit_duration">Duration (days)</label>
                            <input type="number" id="edit_duration" name="duration" min="1" required>
                        </div>
                        <div class="form-group">
                            <label for="edit_price">Price ($)</label>
                            <input type="number" id="edit_price" name="price" step="0.01" min="0" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="edit_capacity">Capacity</label>
                            <input type="number" id="edit_capacity" name="capacity" min="1" required>
                        </div>
                        <div class="form-group">
                            <label for="edit_agent_id">Agent (Optional)</label>
                            <select id="edit_agent_id" name="agent_id">
                                <option value="">Select Agent</option>
                                <?php foreach ($agents as $agent): ?>
                                    <option value="<?php echo $agent['user_id']; ?>"><?php echo htmlspecialchars($agent['agent_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="edit_start_date">Start Date</label>
                            <input type="date" id="edit_start_date" name="start_date">
                        </div>
                        <div class="form-group">
                            <label for="edit_end_date">End Date</label>
                            <input type="date" id="edit_end_date" name="end_date">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="edit_tour_status">Status</label>
                            <select id="edit_tour_status" name="tour_status" required>
                                <option value="available">Available</option>
                                <option value="fully_booked">Fully Booked</option>
                                <option value="cancelled">Cancelled</option>
                                <option value="completed">Completed</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="edit_tour_language">Language</label>
                            <input type="text" id="edit_tour_language" name="tour_language">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="edit_description">Description</label>
                        <textarea id="edit_description" name="description" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeEditTourPackageModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Tour Package</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        document.querySelector('.sidebar-toggle').addEventListener('click', function() {
            document.querySelector('.admin-container').classList.toggle('sidebar-collapsed');
        });
        
        function openAddTourPackageModal() {
            document.getElementById('addTourPackageModal').style.display = 'block';
        }
        
        function closeAddTourPackageModal() {
            document.getElementById('addTourPackageModal').style.display = 'none';
        }
        
        function openEditTourPackageModal(tourPackage) {
            document.getElementById('edit_tour_package_id').value = tourPackage.tour_package_id;
            document.getElementById('edit_tour_package_name').value = tourPackage.tour_package_name;
            document.getElementById('edit_destination_id').value = tourPackage.destination_id;
            document.getElementById('edit_duration').value = tourPackage.duration;
            document.getElementById('edit_price').value = tourPackage.price;
            document.getElementById('edit_capacity').value = tourPackage.capacity;
            document.getElementById('edit_agent_id').value = tourPackage.agent_id || '';
            document.getElementById('edit_start_date').value = tourPackage.start_date || '';
            document.getElementById('edit_end_date').value = tourPackage.end_date || '';
            document.getElementById('edit_tour_status').value = tourPackage.tour_status;
            document.getElementById('edit_tour_language').value = tourPackage.tour_language || '';
            document.getElementById('edit_description').value = tourPackage.description;
            document.getElementById('editTourPackageModal').style.display = 'block';
        }
        
        function closeEditTourPackageModal() {
            document.getElementById('editTourPackageModal').style.display = 'none';
        }
        
        window.onclick = function(event) {
            const addModal = document.getElementById('addTourPackageModal');
            const editModal = document.getElementById('editTourPackageModal');
            if (event.target == addModal) {
                addModal.style.display = 'none';
            }
            if (event.target == editModal) {
                editModal.style.display = 'none';
            }
        }
    </script>
</body>
</html>
