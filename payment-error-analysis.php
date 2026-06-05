<?php
// POTENTIAL CAUSES OF "Payment amount does not match booking total" ERROR:

// 1. SESSION VS DATABASE MISMATCH
// Problem: The payment form uses session data for display but validates against database
// In payment-form.php line ~75:
$sql = "SELECT total_price FROM bookings WHERE booking_id = :booking_id AND user_id = :user_id";
// But the amount comes from session: $_SESSION['current_booking']['pricing']['grand_total']

// 2. BOOKING TOTAL UPDATE TIMING ISSUE
// In accommodation-transport-form.php, the booking total is updated:
$sql = "UPDATE bookings SET 
        accommodation_id = :accommodation_id,
        transport_id = :transport_id,
        total_price = total_price + :additional_cost  // <-- POTENTIAL ISSUE
    WHERE booking_id = :booking_id AND user_id = :user_id";

// Problem: This adds to existing total_price, but session might have different calculation

// 3. FLOATING POINT PRECISION ISSUES
// The comparison uses: abs($booking['total_price'] - $amount) > 0.01
// But floating point calculations can introduce tiny discrepancies

// SOLUTIONS:

// Solution 1: Synchronize session and database before payment
function synchronizeBookingTotal($conn, $booking_id, $user_id) {
    // Get current session pricing
    $sessionPricing = $_SESSION['current_booking']['pricing'];
    $correctTotal = $sessionPricing['grand_total'];
    
    // Update database to match session
    $sql = "UPDATE bookings SET total_price = :total_price 
            WHERE booking_id = :booking_id AND user_id = :user_id";
    $stmt = $conn->prepare($sql);
    $stmt->bindParam(':total_price', $correctTotal);
    $stmt->bindParam(':booking_id', $booking_id);
    $stmt->bindParam(':user_id', $user_id);
    $stmt->execute();
    
    return $correctTotal;
}

// Solution 2: Fix the accommodation-transport update logic
// Instead of adding to existing total, calculate complete total:
function updateBookingWithCorrectTotal($conn, $booking_id, $user_id, $sessionData) {
    $tourTotal = $sessionData['tour_price'];
    $accommodationTotal = $sessionData['pricing']['accommodation_total'];
    $transportTotal = $sessionData['pricing']['transport_total'];
    $taxes = $sessionData['pricing']['taxes'];
    $grandTotal = $tourTotal + $accommodationTotal + $transportTotal + $taxes;
    
    $sql = "UPDATE bookings SET 
            accommodation_id = :accommodation_id,
            transport_id = :transport_id,
            total_price = :grand_total  -- Use calculated total, not addition
        WHERE booking_id = :booking_id AND user_id = :user_id";
    
    // ... bind parameters and execute
}

// Solution 3: Enhanced validation with better error reporting
function validatePaymentAmount($bookingTotal, $paymentAmount, $tolerance = 0.01) {
    $difference = abs($bookingTotal - $paymentAmount);
    
    if ($difference > $tolerance) {
        error_log("Payment validation failed: Booking total: $bookingTotal, Payment amount: $paymentAmount, Difference: $difference");
        
        // Provide more detailed error message
        throw new Exception(
            "Payment amount ($" . number_format($paymentAmount, 2) . 
            ") does not match booking total ($" . number_format($bookingTotal, 2) . 
            "). Difference: $" . number_format($difference, 2)
        );
    }
    
    return true;
}

// Solution 4: Debug the pricing calculation
function debugPricingCalculation($sessionData) {
    error_log("=== PRICING DEBUG ===");
    error_log("Tour price: " . ($sessionData['tour_price'] ?? 'NOT SET'));
    error_log("Accommodation total: " . ($sessionData['pricing']['accommodation_total'] ?? 'NOT SET'));
    error_log("Transport total: " . ($sessionData['pricing']['transport_total'] ?? 'NOT SET'));
    error_log("Taxes: " . ($sessionData['pricing']['taxes'] ?? 'NOT SET'));
    error_log("Grand total: " . ($sessionData['pricing']['grand_total'] ?? 'NOT SET'));
    error_log("===================");
}

// RECOMMENDED FIX FOR payment-form.php:
// Add this before the payment validation:

// Debug current state
debugPricingCalculation($_SESSION['current_booking']);

// Synchronize database with session before validation
$correctTotal = synchronizeBookingTotal($conn, $booking_id, $user_id);

// Use the synchronized total for validation
if (abs($correctTotal - $amount) > 0.01) {
    throw new Exception(
        "Payment amount ($" . number_format($amount, 2) . 
        ") does not match booking total ($" . number_format($correctTotal, 2) . ")"
    );
}

// ADDITIONAL CHECKS TO ADD:

// 1. Verify session data integrity
if (!isset($_SESSION['current_booking']['pricing']['grand_total'])) {
    throw new Exception('Booking pricing data is incomplete. Please restart the booking process.');
}

// 2. Check for currency formatting issues
// Ensure the amount from the form is properly formatted
$amount = round((float)$_POST['amount'], 2);

// 3. Add logging for debugging
error_log("Payment validation - Booking ID: $booking_id, DB Total: {$booking['total_price']}, Payment Amount: $amount");

?>