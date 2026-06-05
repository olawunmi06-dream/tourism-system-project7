<?php
// Include database connection
require_once 'connect.php';

/**
 * Function to get all accommodation options from database
 */
function getAccommodationOptions($conn) {
    try {
        $sql = "SELECT 
                    accommodation_id,
                    accommodation_type,
                    accommodation_name,
                    description,
                    price_per_night,
                    amenities,
                    image_url,
                    max_occupancy,
                    available_rooms,
                    rating,
                    location,
                    created_at
                FROM accommodations 
                WHERE status = 'active' 
                ORDER BY accommodation_type, price_per_night ASC";
        
        $stmt = $conn->prepare($sql);
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching accommodation options: " . $e->getMessage(), 0);
        return [];
    }
}

/**
 * Function to get accommodation options by type
 */
function getAccommodationByType($conn, $type) {
    try {
        $sql = "SELECT 
                    accommodation_id,
                    accommodation_type,
                    accommodation_name,
                    description,
                    price_per_night,
                    amenities,
                    image_url,
                    max_occupancy,
                    available_rooms,
                    rating,
                    location
                FROM accommodations 
                WHERE accommodation_type = :type AND status = 'active'
                ORDER BY price_per_night ASC";
        
        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':type', $type);
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching accommodation by type: " . $e->getMessage(), 0);
        return [];
    }
}

/**
 * Function to get accommodation options by destination
 */
function getAccommodationByDestination($conn, $destination_id) {
    try {
        $sql = "SELECT 
                    a.accommodation_id,
                    a.accommodation_type,
                    a.accommodation_name,
                    a.description,
                    a.price_per_night,
                    a.amenities,
                    a.image_url,
                    a.max_occupancy,
                    a.available_rooms,
                    a.rating,
                    a.location,
                    d.destination_name,
                    d.city,
                    d.country
                FROM accommodations a
                JOIN destinations d ON a.destination_id = d.destination_id
                WHERE a.destination_id = :destination_id AND a.status = 'active'
                ORDER BY a.accommodation_type, a.price_per_night ASC";
        
        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':destination_id', $destination_id);
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching accommodation by destination: " . $e->getMessage(), 0);
        return [];
    }
}

/**
 * Function to get available amenities
 */
function getAvailableAmenities($conn) {
    try {
        $sql = "SELECT DISTINCT amenity_name, amenity_icon, amenity_description 
                FROM amenities 
                WHERE status = 'active' 
                ORDER BY amenity_name ASC";
        
        $stmt = $conn->prepare($sql);
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching amenities: " . $e->getMessage(), 0);
        return [];
    }
}

/**
 * Function to get room types for a specific accommodation
 */
function getRoomTypes($conn, $accommodation_id) {
    try {
        $sql = "SELECT 
                    room_type_id,
                    room_type_name,
                    room_description,
                    max_occupancy,
                    price_modifier,
                    available_rooms
                FROM room_types 
                WHERE accommodation_id = :accommodation_id AND status = 'active'
                ORDER BY price_modifier ASC";
        
        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':accommodation_id', $accommodation_id);
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching room types: " . $e->getMessage(), 0);
        return [];
    }
}

// If this file is called directly via AJAX
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Content-Type: application/json');
    
    if (isset($_GET['action'])) {
        switch ($_GET['action']) {
            case 'get_all':
                $accommodations = getAccommodationOptions($conn);
                echo json_encode(['success' => true, 'data' => $accommodations]);
                break;
                
            case 'get_by_type':
                if (isset($_GET['type'])) {
                    $accommodations = getAccommodationByType($conn, $_GET['type']);
                    echo json_encode(['success' => true, 'data' => $accommodations]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Type parameter required']);
                }
                break;
                
            case 'get_by_destination':
                if (isset($_GET['destination_id'])) {
                    $accommodations = getAccommodationByDestination($conn, $_GET['destination_id']);
                    echo json_encode(['success' => true, 'data' => $accommodations]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Destination ID required']);
                }
                break;
                
            case 'get_amenities':
                $amenities = getAvailableAmenities($conn);
                echo json_encode(['success' => true, 'data' => $amenities]);
                break;
                
            case 'get_room_types':
                if (isset($_GET['accommodation_id'])) {
                    $roomTypes = getRoomTypes($conn, $_GET['accommodation_id']);
                    echo json_encode(['success' => true, 'data' => $roomTypes]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Accommodation ID required']);
                }
                break;
                
            default:
                echo json_encode(['success' => false, 'message' => 'Invalid action']);
                break;
        }
    } else {
        // Default: return all accommodations
        $accommodations = getAccommodationOptions($conn);
        echo json_encode(['success' => true, 'data' => $accommodations]);
    }
    exit;
}
?>