<?php
session_start();
require_once '../connect.php';

// Check if admin is logged in
if (!isset($_SESSION['admin_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

// Handle transport actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'delete':
                $transportId = (int)$_POST['transport_id'];
                try {
                    $stmt = $conn->prepare("DELETE FROM transport WHERE transport_id = :transport_id");
                    $stmt->bindParam(':transport_id', $transportId);
                    $stmt->execute();
                    $success = "Transport deleted successfully";
                } catch(PDOException $e) {
                    $error = "Error deleting transport: " . $e->getMessage();
                }
                break;
                
            case 'add_transport':
                $type = sanitizeInput($_POST['type']);
                $departureLocation = sanitizeInput($_POST['departure_location']);
                $arrivalLocation = sanitizeInput($_POST['arrival_location']);
                $departureTime = sanitizeInput($_POST['departure_time']);
                $arrivalTime = sanitizeInput($_POST['arrival_time']);
                $price = (float)$_POST['price'];
                
                try {
                    $stmt = $conn->prepare("INSERT INTO transport (type, departure_location, arrival_location, departure_time, arrival_time, price) VALUES (:type, :departure_location, :arrival_location, :departure_time, :arrival_time, :price)");
                    $stmt->bindParam(':type', $type);
                    $stmt->bindParam(':departure_location', $departureLocation);
                    $stmt->bindParam(':arrival_location', $arrivalLocation);
                    $stmt->bindParam(':departure_time', $departureTime);
                    $stmt->bindParam(':arrival_time', $arrivalTime);
                    $stmt->bindParam(':price', $price);
                    $stmt->execute();
                    $success = "Transport added successfully";
                } catch(PDOException $e) {
                    $error = "Error adding transport: " . $e->getMessage();
                }
                break;
                
            case 'edit_transport':
                $transportId = (int)$_POST['transport_id'];
                $type = sanitizeInput($_POST['type']);
                $departureLocation = sanitizeInput($_POST['departure_location']);
                $arrivalLocation = sanitizeInput($_POST['arrival_location']);
                $departureTime = sanitizeInput($_POST['departure_time']);
                $arrivalTime = sanitizeInput($_POST['arrival_time']);
                $price = (float)$_POST['price'];
                
                try {
                    $stmt = $conn->prepare("UPDATE transport SET type = :type, departure_location = :departure_location, arrival_location = :arrival_location, departure_time = :departure_time, arrival_time = :arrival_time, price = :price WHERE transport_id = :transport_id");
                    $stmt->bindParam(':type', $type);
                    $stmt->bindParam(':departure_location', $departureLocation);
                    $stmt->bindParam(':arrival_location', $arrivalLocation);
                    $stmt->bindParam(':departure_time', $departureTime);
                    $stmt->bindParam(':arrival_time', $arrivalTime);
                    $stmt->bindParam(':price', $price);
                    $stmt->bindParam(':transport_id', $transportId);
                    $stmt->execute();
                    $success = "Transport updated successfully";
                } catch(PDOException $e) {
                    $error = "Error updating transport: " . $e->getMessage();
                }
                break;
        }
    }
}

// Get transport with pagination
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 20;
$offset = ($page - 1) * $perPage;

// Search functionality
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$searchCondition = '';
$searchParams = [];

if (!empty($search)) {
    $searchCondition = "WHERE (type LIKE :search OR departure_location LIKE :search OR arrival_location LIKE :search)";
    $searchParams[':search'] = "%$search%";
}

try {
    // Get total count
    $countSql = "SELECT COUNT(*) as total FROM transport $searchCondition";
    $countStmt = $conn->prepare($countSql);
    foreach ($searchParams as $key => $value) {
        $countStmt->bindValue($key, $value);
    }
    $countStmt->execute();
    $totalTransport = $countStmt->fetch()['total'];
    $totalPages = ceil($totalTransport / $perPage);
    
    // Get transport with booking count
    $sql = "SELECT t.*, COUNT(b.booking_id) as booking_count 
            FROM transport t 
            LEFT JOIN bookings b ON t.transport_id = b.transport_id 
            $searchCondition 
            GROUP BY t.transport_id 
            ORDER BY t.created_at DESC 
            LIMIT :offset, :limit";
    
    $stmt = $conn->prepare($sql);
    foreach ($searchParams as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->execute();
    $transports = $stmt->fetchAll();
    
} catch(PDOException $e) {
    error_log("Transport page error: " . $e->getMessage());
    $transports = [];
    $totalTransport = 0;
    $totalPages = 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transport Management - Admin Panel</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* Same CSS as previous files - keeping consistent styling */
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

        /* Dashboard Content */
        .dashboard-content {
            padding: 30px;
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

        .card-body {
            padding: 25px;
        }

        /* Alerts */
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

        /* Buttons */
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

        .transport-type {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .transport-type.flight {
            background-color: rgba(0, 102, 204, 0.2);
            color: #0066cc;
        }
        
        .transport-type.bus {
            background-color: rgba(40, 167, 69, 0.2);
            color: #155724;
        }
        
        .transport-type.train {
            background-color: rgba(255, 193, 7, 0.2);
            color: #856404;
        }
        
        .transport-type.car {
            background-color: rgba(220, 53, 69, 0.2);
            color: #721c24;
        }
        
        .transport-type.boat {
            background-color: rgba(23, 162, 184, 0.2);
            color: #0c5460;
        }

        .route-info {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .route-arrow {
            color: var(--primary-color);
            font-weight: bold;
        }

        /* Modal Styles */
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
            margin: 5% auto;
            border-radius: 8px;
            width: 90%;
            max-width: 700px;
            box-shadow: var(--shadow-lg);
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
        .form-group select {
            width: 100%;
            padding: 10px;
            border: 1px solid var(--border-color);
            border-radius: 4px;
            font-size: 14px;
        }

        /* Responsive Design */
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
            
            .main-header {
                padding: 0 15px;
            }
            
            .card-header {
                padding: 15px 20px;
            }
            
            .card-body {
                padding: 20px;
            }
        }

        @media (max-width: 480px) {
            .dashboard-content {
                padding: 15px;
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

        .admin-container.sidebar-collapsed .logout-btn span {
            display: none;
        }

        .admin-container.sidebar-collapsed .logout-btn {
            justify-content: center;
        }

        /* Custom Scrollbar */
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

        .sidebar::-webkit-scrollbar-thumb:hover {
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
                    <li><a href="index.php"><i class="fas fa-tachometer-alt"></i><span>Dashboard</span></a></li>
                    <li><a href="users.php"><i class="fas fa-users"></i><span>Users</span></a></li>
                    <li><a href="bookings.php"><i class="fas fa-calendar-check"></i><span>Bookings</span></a></li>
                    <li><a href="destinations.php"><i class="fas fa-map-marker-alt"></i><span>Destinations</span></a></li>
                    <li><a href="tour-packages.php"><i class="fas fa-suitcase"></i><span>Tour Packages</span></a></li>
                    <li><a href="accommodations.php"><i class="fas fa-bed"></i><span>Accommodations</span></a></li>
                    <li class="active"><a href="transport.php"><i class="fas fa-bus"></i><span>Transport</span></a></li>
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
        
        <!-- Main Content -->
        <main class="main-content">
            <header class="main-header">
                <div class="header-left">
                    <button class="sidebar-toggle"><i class="fas fa-bars"></i></button>
                    <h1>Transport Management</h1>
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
                        <h3>All Transport (<?php echo number_format($totalTransport); ?>)</h3>
                        <div class="header-actions">
                            <button class="btn btn-primary" onclick="openAddTransportModal()">
                                <i class="fas fa-plus"></i> Add Transport
                            </button>
                            <form method="GET" class="search-form">
                                <div class="search-group">
                                    <input type="text" name="search" placeholder="Search transport..." value="<?php echo htmlspecialchars($search); ?>">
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
                                        <th>Type</th>
                                        <th>Route</th>
                                        <th>Departure</th>
                                        <th>Arrival</th>
                                        <th>Price</th>
                                        <th>Bookings</th>
                                        <th>Created</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($transports)): ?>
                                        <tr>
                                            <td colspan="9" class="no-data">No transport found</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($transports as $transport): ?>
                                            <tr>
                                                <td><?php echo $transport['transport_id']; ?></td>
                                                <td>
                                                    <span class="transport-type <?php echo strtolower($transport['type']); ?>">
                                                        <?php echo ucfirst($transport['type']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="route-info">
                                                        <span><?php echo htmlspecialchars($transport['departure_location']); ?></span>
                                                        <span class="route-arrow">→</span>
                                                        <span><?php echo htmlspecialchars($transport['arrival_location']); ?></span>
                                                    </div>
                                                </td>
                                                <td><?php echo date('M j, Y H:i', strtotime($transport['departure_time'])); ?></td>
                                                <td><?php echo date('M j, Y H:i', strtotime($transport['arrival_time'])); ?></td>
                                                <td>$<?php echo number_format($transport['price'], 2); ?></td>
                                                <td><?php echo $transport['booking_count']; ?> bookings</td>
                                                <td><?php echo date('M j, Y', strtotime($transport['created_at'])); ?></td>
                                                <td>
                                                    <div class="action-buttons">
                                                        <button class="btn btn-warning btn-sm" onclick="openEditTransportModal(<?php echo htmlspecialchars(json_encode($transport)); ?>)" title="Edit Transport">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        
                                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this transport?')">
                                                            <input type="hidden" name="action" value="delete">
                                                            <input type="hidden" name="transport_id" value="<?php echo $transport['transport_id']; ?>">
                                                            <button type="submit" class="btn btn-danger btn-sm" title="Delete Transport">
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
    
    <!-- Add Transport Modal -->
    <div id="addTransportModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Add New Transport</h3>
                <span class="close" onclick="closeAddTransportModal()">&times;</span>
            </div>
            <form method="POST" id="addTransportForm">
                <input type="hidden" name="action" value="add_transport">
                <div class="modal-body">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="type">Transport Type</label>
                            <select id="type" name="type" required>
                                <option value="">Select Type</option>
                                <option value="flight">Flight</option>
                                <option value="bus">Bus</option>
                                <option value="train">Train</option>
                                <option value="car">Car</option>
                                <option value="boat">Boat</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="price">Price ($)</label>
                            <input type="number" id="price" name="price" step="0.01" min="0" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="departure_location">Departure Location</label>
                            <input type="text" id="departure_location" name="departure_location" required>
                        </div>
                        <div class="form-group">
                            <label for="arrival_location">Arrival Location</label>
                            <input type="text" id="arrival_location" name="arrival_location" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="departure_time">Departure Time</label>
                            <input type="datetime-local" id="departure_time" name="departure_time" required>
                        </div>
                        <div class="form-group">
                            <label for="arrival_time">Arrival Time</label>
                            <input type="datetime-local" id="arrival_time" name="arrival_time" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeAddTransportModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Transport</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Edit Transport Modal -->
    <div id="editTransportModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Edit Transport</h3>
                <span class="close" onclick="closeEditTransportModal()">&times;</span>
            </div>
            <form method="POST" id="editTransportForm">
                <input type="hidden" name="action" value="edit_transport">
                <input type="hidden" name="transport_id" id="edit_transport_id">
                <div class="modal-body">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="edit_type">Transport Type</label>
                            <select id="edit_type" name="type" required>
                                <option value="">Select Type</option>
                                <option value="flight">Flight</option>
                                <option value="bus">Bus</option>
                                <option value="train">Train</option>
                                <option value="car">Car</option>
                                <option value="boat">Boat</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="edit_price">Price ($)</label>
                            <input type="number" id="edit_price" name="price" step="0.01" min="0" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="edit_departure_location">Departure Location</label>
                            <input type="text" id="edit_departure_location" name="departure_location" required>
                        </div>
                        <div class="form-group">
                            <label for="edit_arrival_location">Arrival Location</label>
                            <input type="text" id="edit_arrival_location" name="arrival_location" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="edit_departure_time">Departure Time</label>
                            <input type="datetime-local" id="edit_departure_time" name="departure_time" required>
                        </div>
                        <div class="form-group">
                            <label for="edit_arrival_time">Arrival Time</label>
                            <input type="datetime-local" id="edit_arrival_time" name="arrival_time" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeEditTransportModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Transport</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        // Sidebar toggle
        document.querySelector('.sidebar-toggle').addEventListener('click', function() {
            document.querySelector('.admin-container').classList.toggle('sidebar-collapsed');
        });
        
        // Modal functions
        function openAddTransportModal() {
            document.getElementById('addTransportModal').style.display = 'block';
        }
        
        function closeAddTransportModal() {
            document.getElementById('addTransportModal').style.display = 'none';
        }
        
        function openEditTransportModal(transport) {
            document.getElementById('edit_transport_id').value = transport.transport_id;
            document.getElementById('edit_type').value = transport.type;
            document.getElementById('edit_departure_location').value = transport.departure_location;
            document.getElementById('edit_arrival_location').value = transport.arrival_location;
            document.getElementById('edit_departure_time').value = transport.departure_time.replace(' ', 'T');
            document.getElementById('edit_arrival_time').value = transport.arrival_time.replace(' ', 'T');
            document.getElementById('edit_price').value = transport.price;
            document.getElementById('editTransportModal').style.display = 'block';
        }
        
        function closeEditTransportModal() {
            document.getElementById('editTransportModal').style.display = 'none';
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const addModal = document.getElementById('addTransportModal');
            const editModal = document.getElementById('editTransportModal');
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
