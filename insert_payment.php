<?php

require_once 'connect.php';


$stmt = $conn->query("SELECT booking_id, total_price FROM bookings WHERE booking_status = 'confirmed' OR booking_status = 'completed'");
$bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);


$paymentMethods = ['credit_card', 'paypal', 'bank_transfer'];


$paymentStatuses = ['completed', 'pending', 'failed', 'refunded'];


$payments = [];

foreach ($bookings as $booking) {
    
    $paymentMethod = $paymentMethods[array_rand($paymentMethods)];
    
    
    $statusRand = rand(1, 10);
    if ($statusRand <= 7) {
        $paymentStatus = 'completed';
    } else {
        $paymentStatus = $paymentStatuses[array_rand($paymentStatuses)];
    }
    
    
    $paymentDate = date('Y-m-d H:i:s', strtotime('-' . rand(0, 24) . ' hours'));
    
    
    $cardHolder = null;
    $cardNumber = null;
    $expiryDate = null;
    
    if ($paymentMethod == 'credit_card') {
        $cardHolder = 'Card Holder ' . rand(1, 100);
        $cardNumber = 'XXXX XXXX XXXX ' . rand(1000, 9999);
        $expiryDate = sprintf('%02d/%02d', rand(1, 12), rand(23, 30));
    }
    

    $countries = ['US', 'UK', 'CA', 'AU', 'DE', 'FR', 'JP', 'IT', 'ES', 'BR'];
    $billingCountry = $countries[array_rand($countries)];
    $billingState = 'State ' . rand(1, 50);
    $billingAddress = rand(100, 999) . ' Street Name';
    $billingCity = 'City ' . rand(1, 100);
    $billingZip = rand(10000, 99999);

    $refundAmount = null;
    $refundDate = null;
    $refundReason = null;
    
    if ($paymentStatus == 'refunded') {
        $refundAmount = $booking['total_price'] * (rand(50, 100) / 100); // 50-100% refund
        $refundDate = date('Y-m-d H:i:s', strtotime($paymentDate . ' +' . rand(1, 14) . ' days'));
        $refundReason = 'Refund reason ' . rand(1, 5);
    }
    
    $payments[] = [
        'booking_id' => $booking['booking_id'],
        'payment_date' => $paymentDate,
        'amount' => $booking['total_price'],
        'payment_method' => $paymentMethod,
        'payment_status' => $paymentStatus,
        'card_holder' => $cardHolder,
        'card_number' => $cardNumber,
        'expiry_date' => $expiryDate,
        'billing_country' => $billingCountry,
        'billing_state' => $billingState,
        'billing_address' => $billingAddress,
        'billing_city' => $billingCity,
        'billing_zip' => $billingZip,
        'refund_amount' => $refundAmount,
        'refund_date' => $refundDate,
        'refund_reason' => $refundReason
    ];
}

try {
    
    $conn->beginTransaction();
    

    $stmt = $conn->prepare("INSERT INTO payments (booking_id, payment_date, amount, payment_method, payment_status, card_holder, card_number, expiry_date, billing_country, billing_state, billing_address, billing_city, billing_zip, refund_amount, refund_date, refund_reason) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    foreach ($payments as $payment) {
        $stmt->execute([
            $payment['booking_id'],
            $payment['payment_date'],
            $payment['amount'],
            $payment['payment_method'],
            $payment['payment_status'],
            $payment['card_holder'],
            $payment['card_number'],
            $payment['expiry_date'],
            $payment['billing_country'],
            $payment['billing_state'],
            $payment['billing_address'],
            $payment['billing_city'],
            $payment['billing_zip'],
            $payment['refund_amount'],
            $payment['refund_date'],
            $payment['refund_reason']
        ]);
        echo "Inserted payment for booking ID: {$payment['booking_id']}, amount: {$payment['amount']}<br>";
    }
    
    
    $conn->commit();
    
    echo "<p>Successfully inserted " . count($payments) . " payments.</p>";
} catch(PDOException $e) {
    
    $conn->rollBack();
    echo "Error: " . $e->getMessage();
}
?>