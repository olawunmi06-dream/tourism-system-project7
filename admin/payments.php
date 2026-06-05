<?php
session_start();
require_once '../connect.php';

// Add sanitizeInput function if it doesn't exist
if (!function_exists('sanitizeInput')) {
    function sanitizeInput($data) {
        $data = trim($data);
        $data = stripslashes($data);
        $data = htmlspecialchars($data);
        return $data;
    }
}

// Check if admin is logged in
if (!isset($_SESSION['admin_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

// Handle payment actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'update_status':
                $paymentId = (int)$_POST['payment_id'];
                $newStatus = sanitizeInput($_POST['status']);
                try {
                    $stmt = $conn->prepare("UPDATE payments SET payment_status = :status WHERE payment_id = :payment_id");
                    $stmt->bindParam(':status', $newStatus);
                    $stmt->bindParam(':payment_id', $paymentId);
                    $stmt->execute();
                    $success = "Payment status updated successfully";
                } catch(PDOException $e) {
                    $error = "Error updating payment status: " . $e->getMessage();
                }
                break;
                
            case 'process_refund':
                $paymentId = (int)$_POST['payment_id'];
                $refundAmount = (float)$_POST['refund_amount'];
                $refundReason = sanitizeInput($_POST['refund_reason']);
                try {
                    $stmt = $conn->prepare("UPDATE payments SET payment_status = 'refunded', refund_amount = :refund_amount, refund_date = NOW(), refund_reason = :refund_reason WHERE payment_id = :payment_id");
                    $stmt->bindParam(':refund_amount', $refundAmount);
                    $stmt->bindParam(':refund_reason', $refundReason);
                    $stmt->bindParam(':payment_id', $paymentId);
                    $stmt->execute();
                    $success = "Refund processed successfully";
                } catch(PDOException $e) {
                    $error = "Error processing refund: " . $e->getMessage();
                }
                break;
        }
    }
}

// Get payments with pagination
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 20;
$offset = ($page - 1) * $perPage;

// Search functionality
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$searchCondition = '';
$searchParams = [];

if (!empty($search)) {
    $searchCondition = "WHERE (p.payment_id LIKE :search OR u.first_name LIKE :search OR u.last_name LIKE :search OR tp.tour_package_name LIKE :search OR p.payment_method LIKE :search)";
    $searchParams[':search'] = "%$search%";
}

try {
    // Get total count - FIXED: Changed b.tour_id to b.tour_package_id
    $countSql = "SELECT COUNT(*) as total FROM payments p 
                 JOIN bookings b ON p.booking_id = b.booking_id 
                 JOIN users u ON b.user_id = u.user_id 
                 JOIN tour_packages tp ON b.tour_package_id = tp.tour_package_id 
                 $searchCondition";
    $countStmt = $conn->prepare($countSql);
    foreach ($searchParams as $key => $value) {
        $countStmt->bindValue($key, $value);
    }
    $countStmt->execute();
    $totalPayments = $countStmt->fetch()['total'];
    $totalPages = ceil($totalPayments / $perPage);
    
    // Get payments - FIXED: Changed b.tour_id to b.tour_package_id
    $sql = "SELECT p.*, b.booking_id, u.first_name, u.last_name, tp.tour_package_name, b.total_price as booking_amount 
            FROM payments p 
            JOIN bookings b ON p.booking_id = b.booking_id 
            JOIN users u ON b.user_id = u.user_id 
            JOIN tour_packages tp ON b.tour_package_id = tp.tour_package_id 
            $searchCondition 
            ORDER BY p.payment_date DESC 
            LIMIT :offset, :limit";
    
    $stmt = $conn->prepare($sql);
    foreach ($searchParams as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->execute();
    $payments = $stmt->fetchAll();
    
} catch(PDOException $e) {
    error_log("Payments page error: " . $e->getMessage());
    $payments = [];
    $totalPayments = 0;
    $totalPages = 0;
    $error = "Database error: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payments Management - Admin Panel</title>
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
        
        .status-badge.completed {
            background-color: rgba(40, 167, 69, 0.2);
            color: #155724;
        }
        
        .status-badge.failed {
            background-color: rgba(220, 53, 69, 0.2);
            color: #721c24;
        }
        
        .status-badge.refunded {
            background-color: rgba(108, 117, 125, 0.2);
            color: #495057;
        }

        .payment-method {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .payment-method.credit_card {
            background-color: rgba(0, 102, 204, 0.2);
            color: #0066cc;
        }
        
        .payment-method.paypal {
            background-color: rgba(23, 162, 184, 0.2);
            color: #0c5460;
        }
        
        .payment-method.bank_transfer {
            background-color: rgba(40, 167, 69, 0.2);
            color: #155724;
        }

        .debug-info {
            background-color: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
            font-family: monospace;
            font-size: 0.9rem;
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
            max-width: 500px;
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
            height: 80px;
            resize: vertical;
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
                    <li><a href="transport.php"><i class="fas fa-bus"></i><span>Transport</span></a></li>
                    <li><a href="reviews.php"><i class="fas fa-star"></i><span>Reviews</span></a></li>
                    <li class="active"><a href="payments.php"><i class="fas fa-credit-card"></i><span>Payments</span></a></li>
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
                    <h1>Payments Management</h1>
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

                <!-- Debug Information -->
                <div class="debug-info">
                    <strong>Debug Info:</strong><br>
                    Total Payments Found: <?php echo $totalPayments; ?><br>
                    Current Page: <?php echo $page; ?><br>
                    Records per Page: <?php echo $perPage; ?><br>
                    Search Term: "<?php echo htmlspecialchars($search); ?>"<br>
                    <?php if (isset($error)): ?>
                        <span style="color: red;">Database Error: <?php echo htmlspecialchars($error); ?></span>
                    <?php endif; ?>
                </div>
                
                <div class="dashboard-card">
                    <div class="card-header">
                        <h3>All Payments (<?php echo number_format($totalPayments); ?>)</h3>
                        <div class="header-actions">
                            <form method="GET" class="search-form">
                                <div class="search-group">
                                    <input type="text" name="search" placeholder="Search payments..." value="<?php echo htmlspecialchars($search); ?>">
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
                                        <th>Payment ID</th>
                                        <th>Booking ID</th>
                                        <th>Customer</th>
                                        <th>Tour Package</th>
                                        <th>Amount</th>
                                        <th>Method</th>
                                        <th>Status</th>
                                        <th>Date</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($payments)): ?>
                                        <tr>
                                            <td colspan="9" class="no-data">
                                                <?php if ($totalPayments == 0): ?>
                                                    No payments found in the database
                                                <?php else: ?>
                                                    No payments match your search criteria
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($payments as $payment): ?>
                                            <tr>
                                                <td>#<?php echo $payment['payment_id']; ?></td>
                                                <td>#<?php echo $payment['booking_id']; ?></td>
                                                <td><?php echo htmlspecialchars($payment['first_name'] . ' ' . $payment['last_name']); ?></td>
                                                <td><?php echo htmlspecialchars($payment['tour_package_name']); ?></td>
                                                <td>$<?php echo number_format($payment['amount'], 2); ?></td>
                                                <td>
                                                    <span class="payment-method <?php echo $payment['payment_method']; ?>">
                                                        <?php echo ucfirst(str_replace('_', ' ', $payment['payment_method'])); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="status-badge <?php echo $payment['payment_status']; ?>">
                                                        <?php echo ucfirst($payment['payment_status']); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo date('M j, Y H:i', strtotime($payment['payment_date'])); ?></td>
                                                <td>
                                                    <div class="action-buttons">
                                                        <button class="btn btn-warning btn-sm" onclick="openStatusModal(<?php echo $payment['payment_id']; ?>, '<?php echo $payment['payment_status']; ?>')" title="Update Status">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        
                                                        <?php if ($payment['payment_status'] === 'completed'): ?>
                                                            <button class="btn btn-danger btn-sm" onclick="openRefundModal(<?php echo $payment['payment_id']; ?>, <?php echo $payment['amount']; ?>)" title="Process Refund">
                                                                <i class="fas fa-undo"></i>
                                                            </button>
                                                        <?php endif; ?>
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
    
    <!-- Status Update Modal -->
    <div id="statusModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Update Payment Status</h3>
                <span class="close" onclick="closeStatusModal()">&times;</span>
            </div>
            <form method="POST" id="statusForm">
                <input type="hidden" name="action" value="update_status">
                <input type="hidden" name="payment_id" id="statusPaymentId">
                <div class="modal-body">
                    <div class="form-group">
                        <label for="status">Payment Status</label>
                        <select id="status" name="status" required>
                            <option value="pending">Pending</option>
                            <option value="completed">Completed</option>
                            <option value="failed">Failed</option>
                            <option value="refunded">Refunded</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeStatusModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Status</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Refund Modal -->
    <div id="refundModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Process Refund</h3>
                <span class="close" onclick="closeRefundModal()">&times;</span>
            </div>
            <form method="POST" id="refundForm">
                <input type="hidden" name="action" value="process_refund">
                <input type="hidden" name="payment_id" id="refundPaymentId">
                <div class="modal-body">
                    <div class="form-group">
                        <label for="refund_amount">Refund Amount ($)</label>
                        <input type="number" id="refund_amount" name="refund_amount" step="0.01" min="0" required>
                    </div>
                    <div class="form-group">
                        <label for="refund_reason">Refund Reason</label>
                        <textarea id="refund_reason" name="refund_reason" required placeholder="Enter reason for refund..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeRefundModal()">Cancel</button>
                    <button type="submit" class="btn btn-danger">Process Refund</button>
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
        function openStatusModal(paymentId, currentStatus) {
            document.getElementById('statusPaymentId').value = paymentId;
            document.getElementById('status').value = currentStatus;
            document.getElementById('statusModal').style.display = 'block';
        }
        
        function closeStatusModal() {
            document.getElementById('statusModal').style.display = 'none';
        }
        
        function openRefundModal(paymentId, amount) {
            document.getElementById('refundPaymentId').value = paymentId;
            document.getElementById('refund_amount').value = amount;
            document.getElementById('refundModal').style.display = 'block';
        }
        
        function closeRefundModal() {
            document.getElementById('refundModal').style.display = 'none';
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const statusModal = document.getElementById('statusModal');
            const refundModal = document.getElementById('refundModal');
            if (event.target == statusModal) {
                statusModal.style.display = 'none';
            }
            if (event.target == refundModal) {
                refundModal.style.display = 'none';
            }
        }
    </script>
</body>
</html>
