<?php
// Start session
session_start();

// Include database connection
require_once 'connect.php';

// Check if user is logged in and has payment confirmation
if (!isset($_SESSION['user_id']) || !isset($_SESSION['payment_confirmation'])) {
    header('Location: booking-form.php');
    exit();
}

$payment_data = $_SESSION['payment_confirmation'];
$booking_data = $_SESSION['current_booking'];

// Get complete booking details from database
$sql = "SELECT b.*, tp.tour_package_name, tp.duration, d.destination_name, d.city,
               a.name as accommodation_name, a.address as accommodation_address,
               t.type as transport_type, t.departure_location, t.arrival_location,
               p.payment_method, p.payment_status, p.payment_date
        FROM bookings b
        LEFT JOIN tour_packages tp ON b.tour_id = tp.tour_package_id
        LEFT JOIN destinations d ON tp.destination_id = d.destination_id
        LEFT JOIN accommodations a ON b.accommodation_id = a.accommodation_id
        LEFT JOIN transport t ON b.transport_id = t.transport_id
        LEFT JOIN payments p ON b.booking_id = p.booking_id
        WHERE b.booking_id = :booking_id AND b.user_id = :user_id";

$stmt = $conn->prepare($sql);
$stmt->bindParam(':booking_id', $payment_data['booking_id']);
$stmt->bindParam(':user_id', $_SESSION['user_id']);
$stmt->execute();

$booking_details = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$booking_details) {
    header('Location: booking-form.php');
    exit();
}

// Clear session data after successful booking
unset($_SESSION['current_booking']);
unset($_SESSION['payment_confirmation']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking Confirmed! - TravelEase</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        /* Floating particles background */
        .particles {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: 1;
        }

        .particle {
            position: absolute;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            animation: float 6s ease-in-out infinite;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0px) rotate(0deg); }
            50% { transform: translateY(-20px) rotate(180deg); }
        }

        .confirmation-container {
            max-width: 900px;
            margin: 40px auto;
            padding: 0;
            position: relative;
            z-index: 2;
        }

        /* Countdown Timer */
        .countdown-banner {
            background: linear-gradient(45deg, #ff6b6b, #ee5a24);
            color: white;
            text-align: center;
            padding: 15px;
            border-radius: 15px 15px 0 0;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.02); }
            100% { transform: scale(1); }
        }

        .countdown-timer {
            font-size: 24px;
            font-weight: bold;
            margin: 10px 0;
        }

        .countdown-text {
            font-size: 14px;
            opacity: 0.9;
        }

        /* Success Header */
        .confirmation-header {
            background: linear-gradient(135deg, #00b894, #00cec9);
            color: white;
            text-align: center;
            padding: 40px 30px;
            border-radius: 0 0 25px 25px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
            position: relative;
            overflow: hidden;
        }

        .confirmation-header::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: shimmer 3s ease-in-out infinite;
        }

        @keyframes shimmer {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .success-icon {
            font-size: 80px;
            margin-bottom: 20px;
            animation: bounceIn 1s ease-out;
            text-shadow: 0 4px 8px rgba(0, 0, 0, 0.3);
        }

        @keyframes bounceIn {
            0% { transform: scale(0); opacity: 0; }
            50% { transform: scale(1.2); opacity: 0.8; }
            100% { transform: scale(1); opacity: 1; }
        }

        .confirmation-header h1 {
            font-size: 2.5rem;
            margin-bottom: 15px;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
            animation: slideInDown 1s ease-out 0.3s both;
        }

        .booking-id {
            background: rgba(255, 255, 255, 0.2);
            padding: 10px 20px;
            border-radius: 25px;
            display: inline-block;
            margin-top: 10px;
            backdrop-filter: blur(10px);
            animation: slideInUp 1s ease-out 0.6s both;
        }

        @keyframes slideInDown {
            from { transform: translateY(-30px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        @keyframes slideInUp {
            from { transform: translateY(30px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        /* Content Cards */
        .content-wrapper {
            background: white;
            border-radius: 0 0 25px 25px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
            overflow: hidden;
        }

        .booking-details {
            background: white;
            margin: 0;
            padding: 30px;
            border-bottom: 1px solid #f1f3f4;
            transition: all 0.3s ease;
            animation: fadeInUp 0.8s ease-out forwards;
            opacity: 0;
        }

        .booking-details:nth-child(1) { animation-delay: 0.1s; }
        .booking-details:nth-child(2) { animation-delay: 0.2s; }
        .booking-details:nth-child(3) { animation-delay: 0.3s; }
        .booking-details:nth-child(4) { animation-delay: 0.4s; }
        .booking-details:nth-child(5) { animation-delay: 0.5s; }

        @keyframes fadeInUp {
            from { transform: translateY(20px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        .booking-details:hover {
            background: linear-gradient(135deg, #f8f9ff, #ffffff);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }

        .booking-details:last-child {
            border-bottom: none;
        }

        .booking-details h3 {
            color: #2d3436;
            margin-bottom: 20px;
            font-size: 1.4rem;
            position: relative;
            padding-left: 15px;
        }

        .booking-details h3::before {
            content: '';
            position: absolute;
            left: 0;
            top: 50%;
            transform: translateY(-50%);
            width: 4px;
            height: 20px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            border-radius: 2px;
        }

        .detail-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding: 12px 0;
            border-bottom: 1px solid #f1f3f4;
            transition: all 0.3s ease;
        }

        .detail-item:hover {
            background: rgba(102, 126, 234, 0.05);
            padding-left: 10px;
            border-radius: 8px;
        }

        .detail-item:last-child {
            border-bottom: none;
            margin-bottom: 0;
        }

        .detail-label {
            font-weight: 600;
            color: #636e72;
            font-size: 0.95rem;
        }

        .detail-value {
            color: #2d3436;
            font-weight: 500;
            text-align: right;
        }

        .status-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-confirmed {
            background: linear-gradient(135deg, #00b894, #00cec9);
            color: white;
            box-shadow: 0 2px 8px rgba(0, 184, 148, 0.3);
        }

        .status-pending {
            background: linear-gradient(135deg, #fdcb6e, #e17055);
            color: white;
            box-shadow: 0 2px 8px rgba(253, 203, 110, 0.3);
        }

        /* Next Steps */
        .next-steps {
            background: linear-gradient(135deg, #74b9ff, #0984e3);
            color: white;
            padding: 30px;
            margin: 0;
            position: relative;
            overflow: hidden;
        }

        .next-steps::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.1), transparent);
            animation: shine 3s infinite;
        }

        @keyframes shine {
            0% { left: -100%; }
            100% { left: 100%; }
        }

        .next-steps h3 {
            color: white;
            margin-bottom: 20px;
            font-size: 1.4rem;
        }

        .next-steps ul {
            margin: 0;
            padding-left: 20px;
        }

        .next-steps li {
            margin-bottom: 12px;
            color: rgba(255, 255, 255, 0.95);
            line-height: 1.6;
        }

        .next-steps li::marker {
            color: rgba(255, 255, 255, 0.7);
        }

        /* Action Buttons */
        .action-buttons {
            text-align: center;
            padding: 40px 30px;
            background: white;
        }

        .btn {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 15px 30px;
            border: none;
            border-radius: 25px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            margin: 0 10px 10px 10px;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
        }

        .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.4);
        }

        .btn-secondary {
            background: linear-gradient(135deg, #636e72, #2d3436);
            box-shadow: 0 4px 15px rgba(99, 110, 114, 0.3);
        }

        .btn-secondary:hover {
            box-shadow: 0 8px 25px rgba(99, 110, 114, 0.4);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .confirmation-container {
                margin: 20px;
            }
            
            .confirmation-header h1 {
                font-size: 2rem;
            }
            
            .success-icon {
                font-size: 60px;
            }
            
            .countdown-timer {
                font-size: 20px;
            }
            
            .detail-item {
                flex-direction: column;
                align-items: flex-start;
                gap: 5px;
            }
            
            .detail-value {
                text-align: left;
            }
        }
    </style>
</head>
<body>
    <!-- Floating Particles -->
    <div class="particles" id="particles"></div>

    <!-- Include header -->
    <header>
        <div class="container">
            <div class="logo">
                <h1 style="color: white; font-style: italic;">EXPLORE AND MORE</h1>
            </div>
            <nav>
                <ul>
                    <li><a href="index.php#home" style="color: white;">Home</a></li>
                    <li><a href="index.php#destinations" style="color: white;">Destinations</a></li>
                    <li><a href="index.php#packages" style="color: white;">Tour Packages</a></li>
                    <li><a href="index.php#ola" style="color: white;">About Us</a></li>
                    <li><a href="index.php#contact" style="color: white;">Contact</a></li>
                </ul>
            </nav>
            <div class="auth-buttons">
                <a href="logout.php" class="btn btn-primary">Logout</a>
            </div>
            <div class="hamburger">
                <span></span>
                <span></span>
                <span></span>
            </div>
        </div> 
    </header>

    <div class="confirmation-container">
        <!-- Countdown Banner -->
        <div class="countdown-banner">
            <div class="countdown-text">🏠 Automatically redirecting to home page in:</div>
            <div class="countdown-timer" id="countdown">01:00</div>
            <div class="countdown-text">Click anywhere to stay on this page</div>
        </div>

        <!-- Success Header -->
        <div class="confirmation-header">
            <div class="success-icon">🎉</div>
            <h1>Booking Confirmed!</h1>
            <p style="font-size: 1.1rem; margin-bottom: 0;">Your amazing journey awaits!</p>
            <div class="booking-id">
                <i class="fas fa-ticket-alt"></i> Booking ID: <strong>#<?php echo $booking_details['booking_id']; ?></strong>
            </div>
        </div>

        <div class="content-wrapper">
            <!-- Booking Details -->
            <div class="booking-details">
                <h3><i class="fas fa-map-marked-alt"></i> Tour Package Details</h3>
                <div class="detail-item">
                    <span class="detail-label">Tour Package:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($booking_details['tour_package_name']); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Destination:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($booking_details['destination_name'] . ', ' . $booking_details['city']); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Duration:</span>
                    <span class="detail-value"><?php echo $booking_details['duration']; ?> days</span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Travel Date:</span>
                    <span class="detail-value"><?php echo date('F j, Y', strtotime($booking_details['travel_date'])); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Number of Travelers:</span>
                    <span class="detail-value"><?php echo $booking_details['number_of_travelers']; ?> people</span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Booking Status:</span>
                    <span class="detail-value">
                        <span class="status-badge status-<?php echo $booking_details['booking_status']; ?>">
                            <?php echo ucfirst($booking_details['booking_status']); ?>
                        </span>
                    </span>
                </div>
            </div>

            <?php if ($booking_details['accommodation_name']): ?>
            <!-- Accommodation Details -->
            <div class="booking-details">
                <h3><i class="fas fa-bed"></i> Accommodation Details</h3>
                <div class="detail-item">
                    <span class="detail-label">Hotel:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($booking_details['accommodation_name']); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Address:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($booking_details['accommodation_address']); ?></span>
                </div>
                <?php if (isset($booking_data['accommodation'])): ?>
                <div class="detail-item">
                    <span class="detail-label">Check-in:</span>
                    <span class="detail-value"><?php echo date('F j, Y', strtotime($booking_data['accommodation']['check_in'])); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Check-out:</span>
                    <span class="detail-value"><?php echo date('F j, Y', strtotime($booking_data['accommodation']['check_out'])); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Duration:</span>
                    <span class="detail-value"><?php echo $booking_data['accommodation']['nights']; ?> nights</span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Rooms:</span>
                    <span class="detail-value"><?php echo $booking_data['accommodation']['rooms']; ?> × <?php echo ucfirst($booking_data['accommodation']['room_type']); ?></span>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if ($booking_details['transport_type']): ?>
            <!-- Transport Details -->
            <div class="booking-details">
                <h3><i class="fas fa-plane"></i> Transport Details</h3>
                <div class="detail-item">
                    <span class="detail-label">Transport Type:</span>
                    <span class="detail-value"><?php echo ucfirst($booking_details['transport_type']); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Route:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($booking_details['departure_location'] . ' → ' . $booking_details['arrival_location']); ?></span>
                </div>
                <?php if (isset($booking_data['transport'])): ?>
                <div class="detail-item">
                    <span class="detail-label">Passengers:</span>
                    <span class="detail-value"><?php echo $booking_data['transport']['passengers']; ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Travel Class:</span>
                    <span class="detail-value"><?php echo ucfirst($booking_data['transport']['travel_class']); ?></span>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Payment Details -->
            <div class="booking-details">
                <h3><i class="fas fa-credit-card"></i> Payment Details</h3>
                <div class="detail-item">
                    <span class="detail-label">Payment Method:</span>
                    <span class="detail-value"><?php echo ucfirst(str_replace('_', ' ', $booking_details['payment_method'])); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Payment Status:</span>
                    <span class="detail-value">
                        <span class="status-badge status-<?php echo $booking_details['payment_status']; ?>">
                            <?php echo ucfirst($booking_details['payment_status']); ?>
                        </span>
                    </span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Payment Date:</span>
                    <span class="detail-value"><?php echo date('F j, Y g:i A', strtotime($booking_details['payment_date'])); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Total Amount:</span>
                    <span class="detail-value"><strong style="color: #00b894; font-size: 1.2rem;">$<?php echo number_format($booking_details['total_price'], 2); ?></strong></span>
                </div>
            </div>

            <!-- Emergency Contact -->
            <div class="booking-details">
                <h3><i class="fas fa-phone-alt"></i> Emergency Contact</h3>
                <div class="detail-item">
                    <span class="detail-label">Name:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($booking_details['emergency_contact_name']); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Phone:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($booking_details['emergency_contact_phone']); ?></span>
                </div>
            </div>

            <?php if ($booking_details['special_request']): ?>
            <!-- Special Requests -->
            <div class="booking-details">
                <h3><i class="fas fa-star"></i> Special Requests</h3>
                <p style="color: #636e72; line-height: 1.6; margin: 0;"><?php echo htmlspecialchars($booking_details['special_request']); ?></p>
            </div>
            <?php endif; ?>

            <!-- Next Steps -->
            <div class="next-steps">
                <h3><i class="fas fa-route"></i> What's Next?</h3>
                <ul>
                    <?php if ($booking_details['payment_status'] === 'completed'): ?>
                    <li>🎯 Your booking is confirmed and payment has been processed successfully.</li>
                    <li>📧 You will receive a confirmation email with detailed itinerary within 24 hours.</li>
                    <li>📞 Our travel coordinator will contact you 7 days before your travel date.</li>
                    <?php else: ?>
                    <li>⏳ Your booking is pending payment confirmation.</li>
                    <li>💳 If you chose bank transfer, please complete the payment using the provided details.</li>
                    <li>✅ Your booking will be confirmed once payment is received.</li>
                    <?php endif; ?>
                    <li>🎫 Keep your booking ID (#<?php echo $booking_details['booking_id']; ?>) for future reference.</li>
                    <li>📬 Check your email for important updates and travel documents.</li>
                    <li>💬 Contact us if you have any questions or need to make changes.</li>
                </ul>
            </div>

            <div class="action-buttons">
                <a href="index.php" class="btn btn-secondary"><i class="fas fa-home"></i> Back to Home</a>
                <a href="my-bookings.php" class="btn"><i class="fas fa-list"></i> My Bookings</a>
                <a href="javascript:window.print()" class="btn"><i class="fas fa-print"></i> Print</a>
            </div>
        </div>
    </div>

    <!-- Include footer -->
    <footer style="background: rgba(255, 255, 255, 0.1); backdrop-filter: blur(10px);">
        <div class="container">
            <div class="footer-grid">
                <div class="footer-about">
                    <h3 style="color: white;">TravelEase</h3>
                    <p style="color: rgba(255, 255, 255, 0.8);">We are dedicated to providing exceptional travel experiences that create lasting memories for our customers.</p>
                    <div class="social-links">
                        <a href="#"><i class="fab fa-facebook-f"></i></a>
                        <a href="#"><i class="fab fa-twitter"></i></a>
                        <a href="#"><i class="fab fa-instagram"></i></a>
                        <a href="#"><i class="fab fa-linkedin-in"></i></a>
                    </div>
                </div>
                <div class="footer-links">
                    <h3 style="color: white;">Quick Links</h3>
                    <ul>
                        <li><a href="index.php#home" style="color: rgba(255, 255, 255, 0.8);">Home</a></li>
                        <li><a href="index.php#destinations" style="color: rgba(255, 255, 255, 0.8);">Destinations</a></li>
                        <li><a href="index.php#packages" style="color: rgba(255, 255, 255, 0.8);">Tour Packages</a></li>
                        <li><a href="index.php#about" style="color: rgba(255, 255, 255, 0.8);">About Us</a></li>
                        <li><a href="index.php#contact" style="color: rgba(255, 255, 255, 0.8);">Contact</a></li>
                    </ul>
                </div>
                <div class="footer-links">
                    <h3 style="color: white;">Support</h3>
                    <ul>
                        <li><a href="#" style="color: rgba(255, 255, 255, 0.8);">FAQ</a></li>
                        <li><a href="#" style="color: rgba(255, 255, 255, 0.8);">Terms & Conditions</a></li>
                        <li><a href="#" style="color: rgba(255, 255, 255, 0.8);">Privacy Policy</a></li>
                        <li><a href="#" style="color: rgba(255, 255, 255, 0.8);">Booking Policy</a></li>
                        <li><a href="#" style="color: rgba(255, 255, 255, 0.8);">Help Center</a></li>
                    </ul>
                </div>
                <div class="footer-contact">
                    <h3 style="color: white;">Contact Us</h3>
                    <p style="color: rgba(255, 255, 255, 0.8);"><i class="fas fa-map-marker-alt"></i> 123 Travel Street, City, Country</p>
                    <p style="color: rgba(255, 255, 255, 0.8);"><i class="fas fa-phone-alt"></i> +1 234 567 890</p>
                    <p style="color: rgba(255, 255, 255, 0.8);"><i class="fas fa-envelope"></i> info@travelease.com</p>
                </div>
            </div>
            <div class="footer-bottom">
                <p style="color: rgba(255, 255, 255, 0.8);">&copy; 2025 TravelEase. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <script>
        // Countdown Timer
        let timeLeft = 60; // 1 minute in seconds
        let countdownActive = true;
        
        function updateCountdown() {
            if (!countdownActive) return;
            
            const minutes = Math.floor(timeLeft / 60);
            const seconds = timeLeft % 60;
            const display = `${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
            
            document.getElementById('countdown').textContent = display;
            
            if (timeLeft <= 0) {
                window.location.href = 'index.php';
                return;
            }
            
            timeLeft--;
        }
        
        // Update countdown every second
        const countdownInterval = setInterval(updateCountdown, 1000);
        
        // Stop countdown when user interacts with page
        document.addEventListener('click', function() {
            countdownActive = false;
            document.querySelector('.countdown-banner').style.display = 'none';
            clearInterval(countdownInterval);
        });
        
        document.addEventListener('scroll', function() {
            countdownActive = false;
            document.querySelector('.countdown-banner').style.display = 'none';
            clearInterval(countdownInterval);
        });
        
        // Create floating particles
        function createParticles() {
            const particlesContainer = document.getElementById('particles');
            const particleCount = 20;
            
            for (let i = 0; i < particleCount; i++) {
                const particle = document.createElement('div');
                particle.className = 'particle';
                
                // Random size between 4px and 12px
                const size = Math.random() * 8 + 4;
                particle.style.width = size + 'px';
                particle.style.height = size + 'px';
                
                // Random position
                particle.style.left = Math.random() * 100 + '%';
                particle.style.top = Math.random() * 100 + '%';
                
                // Random animation delay
                particle.style.animationDelay = Math.random() * 6 + 's';
                
                // Random animation duration
                particle.style.animationDuration = (Math.random() * 3 + 4) + 's';
                
                particlesContainer.appendChild(particle);
            }
        }
        
        // Initialize particles when page loads
        document.addEventListener('DOMContentLoaded', createParticles);
        
        // Add celebration effect on load
        document.addEventListener('DOMContentLoaded', function() {
            // Create confetti effect
            setTimeout(function() {
                for (let i = 0; i < 50; i++) {
                    createConfetti();
                }
            }, 500);
        });
        
        function createConfetti() {
            const confetti = document.createElement('div');
            confetti.style.position = 'fixed';
            confetti.style.left = Math.random() * 100 + 'vw';
            confetti.style.top = '-10px';
            confetti.style.width = '10px';
            confetti.style.height = '10px';
            confetti.style.backgroundColor = ['#ff6b6b', '#4ecdc4', '#45b7d1', '#96ceb4', '#feca57'][Math.floor(Math.random() * 5)];
            confetti.style.pointerEvents = 'none';
            confetti.style.zIndex = '9999';
            confetti.style.borderRadius = '50%';
            
            document.body.appendChild(confetti);
            
            const animation = confetti.animate([
                { transform: 'translateY(-10px) rotate(0deg)', opacity: 1 },
                { transform: `translateY(100vh) rotate(720deg)`, opacity: 0 }
            ], {
                duration: Math.random() * 2000 + 3000,
                easing: 'cubic-bezier(0.25, 0.46, 0.45, 0.94)'
            });
            
            animation.onfinish = () => confetti.remove();
        }
    </script>
</body>
</html>
