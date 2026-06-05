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

// Check if booking ID is provided
if (!isset($_POST['booking_id'])) {
    header('Location: my-bookings.php');
    exit();
}

$booking_id = $_POST['booking_id'];
$user_id = $_SESSION['user_id'];

// Get complete booking details
$sql = "SELECT b.*, tp.tour_package_name, tp.duration, d.destination_name, d.city,
               a.name as accommodation_name, a.address as accommodation_address,
               t.type as transport_type, t.departure_location, t.arrival_location,
               p.payment_method, p.payment_status, p.payment_date,
               u.first_name, u.last_name, u.email, u.phone
        FROM bookings b
        LEFT JOIN tour_packages tp ON b.tour_id = tp.tour_package_id
        LEFT JOIN destinations d ON tp.destination_id = d.destination_id
        LEFT JOIN accommodations a ON b.accommodation_id = a.accommodation_id
        LEFT JOIN transport t ON b.transport_id = t.transport_id
        LEFT JOIN payments p ON b.booking_id = p.booking_id
        LEFT JOIN users u ON b.user_id = u.user_id
        WHERE b.booking_id = :booking_id AND b.user_id = :user_id";

$stmt = $conn->prepare($sql);
$stmt->bindParam(':booking_id', $booking_id);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();

$booking = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$booking) {
    header('Location: my-bookings.php');
    exit();
}

// Set headers for file download
$filename = "TravelEase_Receipt_" . $booking_id . "_" . date('Y-m-d') . ".html";
header('Content-Type: text/html');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-cache, must-revalidate');
header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Travel Receipt - Booking #<?php echo $booking_id; ?></title>
    <style>
        body {
            font-family: 'Arial', sans-serif;
            line-height: 1.6;
            color: #333;
            max-width: 800px;
            margin: 0 auto;
            padding: 20px;
            background: #f8f9fa;
        }

        .receipt-container {
            background: white;
            border-radius: 10px;
            box-shadow: 0 0 20px rgba(0,0,0,0.1);
            overflow: hidden;
        }

        .receipt-header {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 30px;
            text-align: center;
        }

        .company-logo {
            font-size: 2rem;
            font-weight: bold;
            margin-bottom: 10px;
        }

        .receipt-title {
            font-size: 1.5rem;
            margin-bottom: 5px;
        }

        .receipt-subtitle {
            opacity: 0.9;
        }

        .receipt-body {
            padding: 30px;
        }

        .booking-info {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-bottom: 30px;
        }

        .info-section h3 {
            color: #667eea;
            border-bottom: 2px solid #667eea;
            padding-bottom: 10px;
            margin-bottom: 15px;
        }

        .info-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
            padding: 5px 0;
        }

        .info-label {
            font-weight: 600;
            color: #666;
        }

        .info-value {
            color: #333;
        }

        .payment-summary {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 20px;
            margin: 30px 0;
        }

        .payment-summary h3 {
            color: #667eea;
            margin-bottom: 15px;
        }

        .total-amount {
            font-size: 1.5rem;
            font-weight: bold;
            color: #00b894;
            text-align: center;
            padding: 15px;
            background: white;
            border-radius: 8px;
            margin-top: 15px;
        }

        .receipt-footer {
            background: #f8f9fa;
            padding: 20px 30px;
            text-align: center;
            border-top: 1px solid #ddd;
        }

        .footer-note {
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 10px;
        }

        .contact-info {
            color: #667eea;
            font-weight: 600;
        }

        @media print {
            body {
                background: white;
            }
            
            .receipt-container {
                box-shadow: none;
            }
        }

        @media (max-width: 600px) {
            .booking-info {
                grid-template-columns: 1fr;
                gap: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="receipt-container">
        <div class="receipt-header">
            <div class="company-logo">🌍 EXPLORE AND MORE</div>
            <div class="receipt-title">Travel Booking Receipt</div>
            <div class="receipt-subtitle">Thank you for choosing TravelEase!</div>
        </div>

        <div class="receipt-body">
            <div class="booking-info">
                <div class="info-section">
                    <h3>📋 Booking Information</h3>
                    <div class="info-item">
                        <span class="info-label">Booking ID:</span>
                        <span class="info-value">#<?php echo $booking['booking_id']; ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Booking Date:</span>
                        <span class="info-value"><?php echo date('F j, Y', strtotime($booking['booking_date'])); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Status:</span>
                        <span class="info-value"><?php echo ucfirst($booking['booking_status']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Travel Date:</span>
                        <span class="info-value"><?php echo date('F j, Y', strtotime($booking['travel_date'])); ?></span>
                    </div>
                </div>

                <div class="info-section">
                    <h3>👤 Customer Information</h3>
                    <div class="info-item">
                        <span class="info-label">Name:</span>
                        <span class="info-value"><?php echo htmlspecialchars($booking['first_name'] . ' ' . $booking['last_name']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Email:</span>
                        <span class="info-value"><?php echo htmlspecialchars($booking['email']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Phone:</span>
                        <span class="info-value"><?php echo htmlspecialchars($booking['phone']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Travelers:</span>
                        <span class="info-value"><?php echo $booking['number_of_travelers']; ?> people</span>
                    </div>
                </div>
            </div>

            <div class="booking-info">
                <div class="info-section">
                    <h3>🗺️ Trip Details</h3>
                    <div class="info-item">
                        <span class="info-label">Package:</span>
                        <span class="info-value"><?php echo htmlspecialchars($booking['tour_package_name']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Destination:</span>
                        <span class="info-value"><?php echo htmlspecialchars($booking['destination_name'] . ', ' . $booking['city']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Duration:</span>
                        <span class="info-value"><?php echo $booking['duration']; ?> days</span>
                    </div>
                    <?php if ($booking['accommodation_name']): ?>
                    <div class="info-item">
                        <span class="info-label">Hotel:</span>
                        <span class="info-value"><?php echo htmlspecialchars($booking['accommodation_name']); ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if ($booking['transport_type']): ?>
                    <div class="info-item">
                        <span class="info-label">Transport:</span>
                        <span class="info-value"><?php echo ucfirst($booking['transport_type']); ?></span>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="info-section">
                    <h3>📞 Emergency Contact</h3>
                    <div class="info-item">
                        <span class="info-label">Name:</span>
                        <span class="info-value"><?php echo htmlspecialchars($booking['emergency_contact_name']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Phone:</span>
                        <span class="info-value"><?php echo htmlspecialchars($booking['emergency_contact_phone']); ?></span>
                    </div>
                    <?php if ($booking['special_request']): ?>
                    <div class="info-item">
                        <span class="info-label">Special Requests:</span>
                        <span class="info-value"><?php echo htmlspecialchars($booking['special_request']); ?></span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="payment-summary">
                <h3>💳 Payment Summary</h3>
                <div class="info-item">
                    <span class="info-label">Payment Method:</span>
                    <span class="info-value"><?php echo ucfirst(str_replace('_', ' ', $booking['payment_method'])); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Payment Status:</span>
                    <span class="info-value"><?php echo ucfirst($booking['payment_status']); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Payment Date:</span>
                    <span class="info-value"><?php echo date('F j, Y g:i A', strtotime($booking['payment_date'])); ?></span>
                </div>
                
                <div class="total-amount">
                    Total Amount Paid: $<?php echo number_format($booking['total_price'], 2); ?>
                </div>
            </div>
        </div>

        <div class="receipt-footer">
            <div class="footer-note">
                This is an official receipt for your travel booking. Please keep this for your records.
            </div>
            <div class="footer-note">
                Generated on <?php echo date('F j, Y g:i A'); ?>
            </div>
            <div class="contact-info">
                📧 info@travelease.com | 📞 +1 234 567 890 | 🌐 www.travelease.com
            </div>
        </div>
    </div>

    <script>
        // Auto-print when page loads (optional)
        // window.onload = function() { window.print(); }
    </script>
</body>
</html>
