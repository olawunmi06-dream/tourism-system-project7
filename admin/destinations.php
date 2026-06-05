<?php
session_start();
require_once '../connect.php';

// Check if admin is logged in
if (!isset($_SESSION['admin_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

// Handle destination actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'delete':
                $destinationId = (int)$_POST['destination_id'];
                try {
                    $stmt = $conn->prepare("DELETE FROM destinations WHERE destination_id = :destination_id");
                    $stmt->bindParam(':destination_id', $destinationId);
                    $stmt->execute();
                    $success = "Destination deleted successfully";
                } catch(PDOException $e) {
                    $error = "Error deleting destination: " . $e->getMessage();
                }
                break;
                
            case 'add_destination':
                $destinationName = sanitizeInput($_POST['destination_name']);
                $city = sanitizeInput($_POST['city']);
                $description = sanitizeInput($_POST['description']);
                $imageUrl = sanitizeInput($_POST['image_url']);
                
                try {
                    $stmt = $conn->prepare("INSERT INTO destinations (destination_name, city, description, image_url) VALUES (:destination_name, :city, :description, :image_url)");
                    $stmt->bindParam(':destination_name', $destinationName);
                    $stmt->bindParam(':city', $city);
                    $stmt->bindParam(':description', $description);
                    $stmt->bindParam(':image_url', $imageUrl);
                    $stmt->execute();
                    $success = "Destination added successfully";
                } catch(PDOException $e) {
                    $error = "Error adding destination: " . $e->getMessage();
                }
                break;
                
            case 'edit_destination':
                $destinationId = (int)$_POST['destination_id'];
                $destinationName = sanitizeInput($_POST['destination_name']);
                $city = sanitizeInput($_POST['city']);
                $description = sanitizeInput($_POST['description']);
                $imageUrl = sanitizeInput($_POST['image_url']);
                
                try {
                    $stmt = $conn->prepare("UPDATE destinations SET destination_name = :destination_name, city = :city, description = :description, image_url = :image_url WHERE destination_id = :destination_id");
                    $stmt->bindParam(':destination_name', $destinationName);
                    $stmt->bindParam(':city', $city);
                    $stmt->bindParam(':description', $description);
                    $stmt->bindParam(':image_url', $imageUrl);
                    $stmt->bindParam(':destination_id', $destinationId);
                    $stmt->execute();
                    $success = "Destination updated successfully";
                } catch(PDOException $e) {
                    $error = "Error updating destination: " . $e->getMessage();
                }
                break;
        }
    }
}

// Get destinations with pagination
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 20;
$offset = ($page - 1) * $perPage;

// Search functionality
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$searchCondition = '';
$searchParams = [];

if (!empty($search)) {
    $searchCondition = "WHERE (destination_name LIKE :search OR city LIKE :search OR description LIKE :search)";
    $searchParams[':search'] = "%$search%";
}

try {
    // Get total count
    $countSql = "SELECT COUNT(*) as total FROM destinations $searchCondition";
    $countStmt = $conn->prepare($countSql);
    foreach ($searchParams as $key => $value) {
        $countStmt->bindValue($key, $value);
    }
    $countStmt->execute();
    $totalDestinations = $countStmt->fetch()['total'];
    $totalPages = ceil($totalDestinations / $perPage);
    
    // Get destinations with tour package count
    $sql = "SELECT d.*, COUNT(tp.tour_package_id) as package_count 
            FROM destinations d 
            LEFT JOIN tour_packages tp ON d.destination_id = tp.destination_id 
            $searchCondition 
            GROUP BY d.destination_id 
            ORDER BY d.created_at DESC 
            LIMIT :offset, :limit";
    
    $stmt = $conn->prepare($sql);
    foreach ($searchParams as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->execute();
    $destinations = $stmt->fetchAll();
    
} catch(PDOException $e) {
    error_log("Destinations page error: " . $e->getMessage());
    $destinations = [];
    $totalDestinations = 0;
    $totalPages = 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Destinations Management - Admin Panel</title>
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

        .destination-image {
            width: 60px;
            height: 40px;
            object-fit: cover;
            border-radius: 4px;
        }

        .description-text {
            max-width: 200px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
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
            margin: 5% auto;
            border-radius: 8px;
            width: 90%;
            max-width: 600px;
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
                    <li class="active"><a href="destinations.php"><i class="fas fa-map-marker-alt"></i><span>Destinations</span></a></li>
                    <li><a href="tour-packages.php"><i class="fas fa-suitcase"></i><span>Tour Packages</span></a></li>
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
                    <h1>Destinations Management</h1>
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
                        <h3>All Destinations (<?php echo number_format($totalDestinations); ?>)</h3>
                        <div class="header-actions">
                            <button class="btn btn-primary" onclick="openAddDestinationModal()">
                                <i class="fas fa-plus"></i> Add Destination
                            </button>
                            <form method="GET" class="search-form">
                                <div class="search-group">
                                    <input type="text" name="search" placeholder="Search destinations..." value="<?php echo htmlspecialchars($search); ?>">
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
                                        <th>Image</th>
                                        <th>Destination</th>
                                        <th>City</th>
                                        <th>Description</th>
                                        <th>Tour Packages</th>
                                        <th>Created</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($destinations)): ?>
                                        <tr>
                                            <td colspan="8" class="no-data">No destinations found</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($destinations as $destination): ?>
                                            <tr>
                                                <td><?php echo $destination['destination_id']; ?></td>
                                                <td>
                                                    <?php if (!empty($destination['image_url'])): ?>
                                                        <img src="<?php echo htmlspecialchars($destination['image_url']); ?>" alt="<?php echo htmlspecialchars($destination['destination_name']); ?>" class="destination-image">
                                                    <?php else: ?>
                                                        <img src="/placeholder.svg?height=40&width=60&text=No+Image" alt="No Image" class="destination-image">
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo htmlspecialchars($destination['destination_name']); ?></td>
                                                <td><?php echo htmlspecialchars($destination['city']); ?></td>
                                                <td>
                                                    <div class="description-text" title="<?php echo htmlspecialchars($destination['description']); ?>">
                                                        <?php echo htmlspecialchars(substr($destination['description'], 0, 50)); ?>...
                                                    </div>
                                                </td>
                                                <td><?php echo $destination['package_count']; ?> packages</td>
                                                <td><?php echo date('M j, Y', strtotime($destination['created_at'])); ?></td>
                                                <td>
                                                    <div class="action-buttons">
                                                        <button class="btn btn-warning btn-sm" onclick="openEditDestinationModal(<?php echo htmlspecialchars(json_encode($destination)); ?>)" title="Edit Destination">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        
                                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this destination?')">
                                                            <input type="hidden" name="action" value="delete">
                                                            <input type="hidden" name="destination_id" value="<?php echo $destination['destination_id']; ?>">
                                                            <button type="submit" class="btn btn-danger btn-sm" title="Delete Destination">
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
    
    <!-- Add Destination Modal -->
    <div id="addDestinationModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Add New Destination</h3>
                <span class="close" onclick="closeAddDestinationModal()">&times;</span>
            </div>
            <form method="POST" id="addDestinationForm">
                <input type="hidden" name="action" value="add_destination">
                <div class="modal-body">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="destination_name">Destination Name</label>
                            <input type="text" id="destination_name" name="destination_name" required>
                        </div>
                        <div class="form-group">
                            <label for="city">City</label>
                            <input type="text" id="city" name="city" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="image_url">Image URL</label>
                        <input type="url" id="image_url" name="image_url" placeholder="https://example.com/image.jpg">
                    </div>
                    <div class="form-group">
                        <label for="description">Description</label>
                        <textarea id="description" name="description" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeAddDestinationModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Destination</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Edit Destination Modal -->
    <div id="editDestinationModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Edit Destination</h3>
                <span class="close" onclick="closeEditDestinationModal()">&times;</span>
            </div>
            <form method="POST" id="editDestinationForm">
                <input type="hidden" name="action" value="edit_destination">
                <input type="hidden" name="destination_id" id="edit_destination_id">
                <div class="modal-body">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="edit_destination_name">Destination Name</label>
                            <input type="text" id="edit_destination_name" name="destination_name" required>
                        </div>
                        <div class="form-group">
                            <label for="edit_city">City</label>
                            <input type="text" id="edit_city" name="city" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="edit_image_url">Image URL</label>
                        <input type="url" id="edit_image_url" name="image_url" placeholder="https://example.com/image.jpg">
                    </div>
                    <div class="form-group">
                        <label for="edit_description">Description</label>
                        <textarea id="edit_description" name="description" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeEditDestinationModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Destination</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        document.querySelector('.sidebar-toggle').addEventListener('click', function() {
            document.querySelector('.admin-container').classList.toggle('sidebar-collapsed');
        });
        
        function openAddDestinationModal() {
            document.getElementById('addDestinationModal').style.display = 'block';
        }
        
        function closeAddDestinationModal() {
            document.getElementById('addDestinationModal').style.display = 'none';
        }
        
        function openEditDestinationModal(destination) {
            document.getElementById('edit_destination_id').value = destination.destination_id;
            document.getElementById('edit_destination_name').value = destination.destination_name;
            document.getElementById('edit_city').value = destination.city;
            document.getElementById('edit_image_url').value = destination.image_url || '';
            document.getElementById('edit_description').value = destination.description;
            document.getElementById('editDestinationModal').style.display = 'block';
        }
        
        function closeEditDestinationModal() {
            document.getElementById('editDestinationModal').style.display = 'none';
        }
        
        window.onclick = function(event) {
            const addModal = document.getElementById('addDestinationModal');
            const editModal = document.getElementById('editDestinationModal');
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
