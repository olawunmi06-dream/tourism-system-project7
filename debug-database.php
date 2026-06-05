<?php
// This script helps debug the database schema to understand the foreign key relationships

// Simulate database connection
echo "Database Schema Analysis\n";
echo "=======================\n\n";

echo "Table: tour_packages\n";
echo "Primary Key: tour_package_id\n";
echo "Fields: tour_package_id, tour_package_name, description, duration, price, start_date, end_date, capacity, tour_status, tour_language, destination_id\n\n";

echo "Table: bookings\n";
echo "Foreign Key: tour_package_id references tour_packages(tour_package_id)\n";
echo "Fields: booking_id, user_id, tour_package_id, travel_date, number_of_travelers, total_price, emergency_contact_name, emergency_contact_phone, special_request, booking_status\n\n";

echo "Issue: The process-booking.php file was using 'tour_id' instead of 'tour_package_id' in the SQL queries and form data handling.\n";
echo "Solution: Renamed all instances of 'tour_id' to 'tour_package_id' to match the database schema.\n";
?>
