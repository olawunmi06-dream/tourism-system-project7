<?php
// Start session
session_start();

// Check if user came from review submission
if (!isset($_SESSION['review_success']) || $_SESSION['review_success'] !== true) {
    // Redirect to review form if not coming from successful submission
    header("Location: review-form.php");
    exit();
}

// Get review details from session
$reviewId = $_SESSION['review_id'] ?? 0;
$reviewTitle = $_SESSION['review_title'] ?? '';
$tourPackageId = $_SESSION['tour_package_id'] ?? 0;
$tourPackageName = $_SESSION['tour_package_name'] ?? '';

// Clear session variables
unset($_SESSION['review_success']);
unset($_SESSION['review_id']);
unset($_SESSION['review_title']);
unset($_SESSION['tour_package_id']);
unset($_SESSION['tour_package_name']);

// Get user's first name
$firstName = '';
if (isset($_SESSION['first_name'])) {
    $firstName = $_SESSION['first_name'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Submitted - EXPLORE AND MORE</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        .success-container {
            max-width: 800px;
            margin: 40px auto;
            padding: 40px;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            text-align: center;
        }
        
        .success-icon {
            font-size: 80px;
            color: #28a745;
            margin-bottom: 20px;
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.1);
            }
            100% {
                transform: scale(1);
            }
        }
        
        .success-title {
            font-size: 2.5rem;
            color: #0066cc;
            margin-bottom: 15px;
        }
        
        .success-message {
            font-size: 1.2rem;
            color: #666;
            margin-bottom: 30px;
            line-height: 1.6;
        }
        
        .review-summary {
            background-color: #f8f9fa;
            border-radius: 8px;
            padding: 25px;
            margin: 30px 0;
            text-align: left;
            border-left: 5px solid #0066cc;
        }
        
        .review-summary h3 {
            color: #0066cc;
            margin-bottom: 15px;
            font-size: 1.5rem;
        }
        
        .review-detail {
            margin-bottom: 10px;
            font-size: 1.1rem;
        }
        
        .review-detail strong {
            color: #333;
            font-weight: 600;
        }
        
        .countdown {
            font-size: 1.2rem;
            color: #666;
            margin: 30px 0;
            font-weight: 600;
        }
        
        .countdown span {
            color: #0066cc;
            font-size: 1.5rem;
        }
        
        .action-buttons {
            margin-top: 30px;
        }
        
        .btn {
            display: inline-block;
            padding: 12px 30px;
            background-color: #0066cc;
            color: white;
            text-decoration: none;
            border-radius: 4px;
            font-weight: 600;
            margin: 0 10px;
            transition: all 0.3s;
            border: none;
            font-size: 1rem;
            cursor: pointer;
        }
        
        .btn:hover {
            background-color: #0055aa;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }
        
        .btn-secondary {
            background-color: #6c757d;
        }
        
        .btn-secondary:hover {
            background-color: #5a6268;
        }
        
        .confetti {
            position: fixed;
            width: 10px;
            height: 10px;
            background-color: #f0f;
            opacity: 0;
            top: 0;
            animation: confetti 5s ease-in-out forwards;
        }
        
        @keyframes confetti {
            0% {
                transform: translateY(0) rotate(0deg);
                opacity: 1;
            }
            100% {
                transform: translateY(100vh) rotate(720deg);
                opacity: 0;
            }
        }
    </style>
    <!-- Auto-redirect after 30 seconds -->
    <meta http-equiv="refresh" content="30;url=index.php">
</head>
<body>
    <!-- Header -->
    <header>
        <div class="container">
            <div class="logo">
                <h1 style="color: blue; font-style: italic;">EXPLORE AND MORE</h1>
            </div>
            <nav>
                <ul>
                    <li><a href="index.php">Home</a></li>
                    <li><a href="index.php#destinations">Destinations</a></li>
                    <li><a href="index.php#packages">Tour Packages</a></li>
                    <li><a href="index.php#about">About Us</a></li>
                    <li><a href="index.php#contact">Contact</a></li>
                </ul>
            </nav>
            <div class="auth-buttons">
                <?php if (isset($_SESSION['user_id'])): ?>
                    <a href="dashboard.php" class="btn btn-primary">My Account</a>
                    <a href="logout.php" class="btn btn-primary">Logout</a>
                <?php else: ?>
                    <a href="login.php" class="btn btn-primary">Login</a>
                    <a href="register.php" class="btn btn-primary">Register</a>
                <?php endif; ?>
            </div>
            <div class="hamburger">
                <span></span>
                <span></span>
                <span></span>
            </div>
        </div> 
    </header>
    
    <!-- Confetti animation elements -->
    <div id="confetti-container"></div>
    
    <div class="success-container">
        <div class="success-icon">
            <i class="fas fa-check-circle"></i>
        </div>
        
        <h1 class="success-title">Thank You for Your Review!</h1>
        
        <p class="success-message">
            <?php if (!empty($firstName)): ?>
                Hi <?php echo htmlspecialchars($firstName); ?>, thank you for sharing your experience with us!
            <?php else: ?>
                Thank you for sharing your experience with us!
            <?php endif; ?>
            <br>
            thanks for taking the time to review! your opinion matters to us.
        </p>
        
        <div class="review-summary">
            <h3>Review Summary</h3>
            
            <div class="review-detail">
                <strong>Tour Package:</strong> <?php echo htmlspecialchars($tourPackageName); ?>
            </div>
            
            <div class="review-detail">
                <strong>Review Title:</strong> <?php echo htmlspecialchars($reviewTitle); ?>
            </div>
        </div>
        
        <div class="countdown">
            You will be redirected to the homepage in <span id="countdown">30</span> seconds...
        </div>
        
        <div class="action-buttons">
            <a href="index.php" class="btn">Return to Home Now</a>
            <a href="reviews-form.php?id=<?php echo $tourPackageId; ?>" class="btn btn-secondary">back to the review page </a>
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
                        <li><a href="index.php">Home</a></li>
                        <li><a href="index.php#destinations">Destinations</a></li>
                        <li><a href="index.php#packages">Tour Packages</a></li>
                        <li><a href="index.php#about">About Us</a></li>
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
    
    <script>
        // Countdown timer
        let seconds = 30;
        const countdownElement = document.getElementById('countdown');
        
        const countdownTimer = setInterval(function() {
            seconds--;
            countdownElement.textContent = seconds;
            
            if (seconds <= 0) {
                clearInterval(countdownTimer);
                window.location.href = 'index.php';
            }
        }, 1000);
        
        // Create confetti animation
        function createConfetti() {
            const container = document.getElementById('confetti-container');
            const colors = ['#f94144', '#f3722c', '#f8961e', '#f9c74f', '#90be6d', '#43aa8b', '#577590'];
            
            for (let i = 0; i < 100; i++) {
                const confetti = document.createElement('div');
                confetti.className = 'confetti';
                
                // Random position
                const left = Math.random() * 100;
                confetti.style.left = left + 'vw';
                
                // Random color
                const colorIndex = Math.floor(Math.random() * colors.length);
                confetti.style.backgroundColor = colors[colorIndex];
                
                // Random size
                const size = Math.random() * 10 + 5;
                confetti.style.width = size + 'px';
                confetti.style.height = size + 'px';
                
                // Random delay
                const delay = Math.random() * 5;
                confetti.style.animationDelay = delay + 's';
                
                // Random duration
                const duration = Math.random() * 3 + 2;
                confetti.style.animationDuration = duration + 's';
                
                // Add to container
                container.appendChild(confetti);
            }
        }
        
        // Run confetti animation on page load
        window.onload = createConfetti;
    </script>
</body>
</html>
