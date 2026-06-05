<?php
// Include database connection
require_once 'connect.php';

/**
 * Function to get all transport options from database
 */
function getTransportOptions($conn) {
    try {
        $sql = "SELECT 
                    transport_id,
                    transport_type,
                    transport_name,
                    description,
                    base_price,
                    price_per_km,
                    max_passengers,
                    available_units,
                    features,
                    image_url,
                    rating,
                    operator_name,
                    contact_info,
                    created_at
                FROM transport_options 
                WHERE status = 'active' 
                ORDER BY transport_type, base_price ASC";
        
        $stmt = $conn->prepare($sql);
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching transport options: " . $e->getMessage(), 0);
        return [];
    }
}

/**
 * Function to get transport options by type
 */
function getTransportByType($conn, $type) {
    try {
        $sql = "SELECT 
                    transport_id,
                    transport_type,
                    transport_name,
                    description,
                    base_price,
                    price_per_km,
                    max_passengers,
                    available_units,
                    features,
                    image_url,
                    rating,
                    operator_name,
                    contact_info
                FROM transport_options 
                WHERE transport_type = :type AND status = 'active'
                ORDER BY base_price ASC";
        
        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':type', $type);
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching transport by type: " . $e->getMessage(), 0);
        return [];
    }
}

/**
 * Function to get transport routes
 */
function getTransportRoutes($conn, $departure_location = null, $arrival_location = null) {
    try {
        $sql = "SELECT 
                    route_id,
                    departure_location,
                    arrival_location,
                    distance_km,
                    estimated_duration,
                    route_description,
                    available_transport_types
                FROM transport_routes 
                WHERE status = 'active'";
        
        $params = [];
        
        if ($departure_location) {
            $sql .= " AND departure_location LIKE :departure";
            $params[':departure'] = "%$departure_location%";
        }
        
        if ($arrival_location) {
            $sql .= " AND arrival_location LIKE :arrival";
            $params[':arrival'] = "%$arrival_location%";
        }
        
        $sql .= " ORDER BY departure_location, arrival_location ASC";
        
        $stmt = $conn->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching transport routes: " . $e->getMessage(), 0);
        return [];
    }
}

/**
 * Function to get travel classes for a specific transport type
 */
function getTravelClasses($conn, $transport_type) {
    try {
        $sql = "SELECT 
                    class_id,
                    class_name,
                    class_description,
                    price_multiplier,
                    features,
                    max_baggage_kg
                FROM travel_classes 
                WHERE transport_type = :transport_type AND status = 'active'
                ORDER BY price_multiplier ASC";
        
        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':transport_type', $transport_type);
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching travel classes: " . $e->getMessage(), 0);
        return [];
    }
}

/**
 * Function to get additional services
 */
function getAdditionalServices($conn, $transport_type = null) {
    try {
        $sql = "SELECT 
                    service_id,
                    service_name,
                    service_description,
                    service_price,
                    applicable_transport_types,
                    service_icon
                FROM additional_services 
                WHERE status = 'active'";
        
        if ($transport_type) {
            $sql .= " AND (applicable_transport_types LIKE :transport_type OR applicable_transport_types = 'all')";
        }
        
        $sql .= " ORDER BY service_name ASC";
        
        $stmt = $conn->prepare($sql);
        if ($transport_type) {
            $stmt->bindValue(':transport_type', "%$transport_type%");
        }
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching additional services: " . $e->getMessage(), 0);
        return [];
    }
}

/**
 * Function to calculate transport price
 */
function calculateTransportPrice($conn, $transport_id, $distance_km, $passengers, $travel_class = 'economy', $additional_services = []) {
    try {
        // Get base transport info
        $sql = "SELECT base_price, price_per_km FROM transport_options WHERE transport_id = :transport_id";
        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':transport_id', $transport_id);
        $stmt->execute();
        $transport = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$transport) {
            return ['success' => false, 'message' => 'Transport not found'];
        }
        
        $basePrice = $transport['base_price'];
        $pricePerKm = $transport['price_per_km'];
        
        // Calculate base cost
        $totalPrice = $basePrice + ($pricePerKm * $distance_km);
        
        // Apply passenger multiplier
        $totalPrice *= $passengers;
        
        // Apply travel class multiplier
        if ($travel_class !== 'economy') {
            $classSQL = "SELECT price_multiplier FROM travel_classes WHERE class_name = :class_name";
            $classStmt = $conn->prepare($classSQL);
            $classStmt->bindParam(':class_name', $travel_class);
            $classStmt->execute();
            $classInfo = $classStmt->fetch(PDO::FETCH_ASSOC);
            
            if ($classInfo) {
                $totalPrice *= $classInfo['price_multiplier'];
            }
        }
        
        // Add additional services
        $servicesCost = 0;
        if (!empty($additional_services)) {
            $serviceIds = implode(',', array_map('intval', $additional_services));
            $servicesSQL = "SELECT SUM(service_price) as total_services FROM additional_services WHERE service_id IN ($serviceIds)";
            $servicesStmt = $conn->prepare($servicesSQL);
            $servicesStmt->execute();
            $servicesResult = $servicesStmt->fetch(PDO::FETCH_ASSOC);
            $servicesCost = $servicesResult['total_services'] ?? 0;
        }
        
        $totalPrice += $servicesCost;
        
        return [
            'success' => true,
            'base_price' => $basePrice,
            'distance_cost' => $pricePerKm * $distance_km,
            'passenger_multiplier' => $passengers,
            'services_cost' => $servicesCost,
            'total_price' => $totalPrice
        ];
        
    } catch(PDOException $e) {
        error_log("Error calculating transport price: " . $e->getMessage(), 0);
        return ['success' => false, 'message' => 'Error calculating price'];
    }
}

// If this file is called directly via AJAX
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Content-Type: application/json');
    
    if (isset($_GET['action'])) {
        switch ($_GET['action']) {
            case 'get_all':
                $transports = getTransportOptions($conn);
                echo json_encode(['success' => true, 'data' => $transports]);
                break;
                
            case 'get_by_type':
                if (isset($_GET['type'])) {
                    $transports = getTransportByType($conn, $_GET['type']);
                    echo json_encode(['success' => true, 'data' => $transports]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Type parameter required']);
                }
                break;
                
            case 'get_routes':
                $departure = $_GET['departure'] ?? null;
                $arrival = $_GET['arrival'] ?? null;
                $routes = getTransportRoutes($conn, $departure, $arrival);
                echo json_encode(['success' => true, 'data' => $routes]);
                break;
                
            case 'get_travel_classes':
                if (isset($_GET['transport_type'])) {
                    $classes = getTravelClasses($conn, $_GET['transport_type']);
                    echo json_encode(['success' => true, 'data' => $classes]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Transport type required']);
                }
                break;
                
            case 'get_services':
                $transport_type = $_GET['transport_type'] ?? null;
                $services = getAdditionalServices($conn, $transport_type);
                echo json_encode(['success' => true, 'data' => $services]);
                break;
                
            case 'calculate_price':
                if (isset($_GET['transport_id'], $_GET['distance'], $_GET['passengers'])) {
                    $transport_id = $_GET['transport_id'];
                    $distance = $_GET['distance'];
                    $passengers = $_GET['passengers'];
                    $travel_class = $_GET['travel_class'] ?? 'economy';
                    $services = isset($_GET['services']) ? explode(',', $_GET['services']) : [];
                    
                    $price = calculateTransportPrice($conn, $transport_id, $distance, $passengers, $travel_class, $services);
                    echo json_encode($price);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Required parameters missing']);
                }
                break;
                
            default:
                echo json_encode(['success' => false, 'message' => 'Invalid action']);
                break;
        }
    } else {
        // Default: return all transport options
        $transports = getTransportOptions($conn);
        echo json_encode(['success' => true, 'data' => $transports]);
    }
    exit;
}
?>