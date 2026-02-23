<?php
/**
 * Appointment API Route - Clean Version
 * Handles appointment form submissions and management
 */

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Start output buffering immediately
ob_start();

// Set JSON headers
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Log the request for debugging
error_log("Appointment request - Method: " . $_SERVER['REQUEST_METHOD']);
error_log("Appointment request - Action: " . ($_GET['action'] ?? 'none'));

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    ob_clean();
    http_response_code(200);
    exit();
}

// Function to send clean JSON response
function sendJsonResponse($data, $statusCode = 200) {
    ob_clean();
    http_response_code($statusCode);
    echo json_encode($data);
    ob_end_flush();
    exit();
}

try {
    // Include required files
    require_once __DIR__ . '/../config/database.php';
    require_once __DIR__ . '/../models/Appointment.php';

    // Create PDO connection
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    // Get request method and action
    $method = $_SERVER['REQUEST_METHOD'];
    $action = $_GET['action'] ?? '';

    // Log the action
    error_log("Appointment action: " . $action);

    // Debug: Log the raw input
    error_log("Raw input: " . file_get_contents('php://input'));

    // Handle different actions
    switch ($action) {
        case 'book':
            if ($method !== 'POST') {
                error_log("Appointment error: Method not allowed - " . $method);
                sendJsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
            }
            
            // Get JSON input
            $rawInput = file_get_contents('php://input');
            error_log("Appointment raw input: " . $rawInput);
            
            $input = json_decode($rawInput, true);
            if (!$input) {
                error_log("Appointment error: Invalid JSON input");
                sendJsonResponse(['success' => false, 'message' => 'Invalid JSON input'], 400);
            }

            error_log("Appointment decoded input: " . print_r($input, true));

            // Get client information
            $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';
            $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';

            // Validate required fields
            $required = ['name', 'email', 'phone', 'date', 'time'];
            foreach ($required as $field) {
                if (empty($input[$field])) {
                    error_log("Appointment error: Missing required field - " . $field);
                    sendJsonResponse(['success' => false, 'message' => "Missing required field: $field"], 400);
                }
            }

            // Basic validation
            if (!filter_var($input['email'], FILTER_VALIDATE_EMAIL)) {
                error_log("Appointment error: Invalid email - " . $input['email']);
                sendJsonResponse(['success' => false, 'message' => 'Invalid email address'], 400);
            }

            // Check if date is in the future
            $appointmentDate = new DateTime($input['date']);
            $today = new DateTime();
            $today->setTime(0, 0, 0);
            
            if ($appointmentDate < $today) {
                error_log("Appointment error: Date in past - " . $input['date']);
                sendJsonResponse(['success' => false, 'message' => 'Appointment date must be in the future'], 400);
            }

            // Generate appointment ID
            $appointmentId = 'APT-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid()), 0, 8));

            // Check for duplicate appointments
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as count 
                FROM appointments 
                WHERE email = ? AND preferred_date = ? AND preferred_time = ? 
                AND status IN ('pending', 'confirmed')
            ");
            $stmt->execute([$input['email'], $input['date'], $input['time']]);
            $result = $stmt->fetch();
            
            if ($result['count'] > 0) {
                error_log("Appointment error: Duplicate appointment");
                sendJsonResponse(['success' => false, 'message' => 'You already have an appointment scheduled for this date and time'], 400);
            }

            // Insert appointment
            $stmt = $pdo->prepare("
                INSERT INTO appointments (
                    appointment_id, name, email, phone, preferred_date, preferred_time,
                    service_type, notes, status, ip_address, user_agent, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, NOW())
            ");

            $stmt->execute([
                $appointmentId,
                $input['name'],
                $input['email'],
                $input['phone'],
                $input['date'],
                $input['time'],
                $input['service_type'] ?? 'General Consultation',
                $input['notes'] ?? '',
                $ipAddress,
                $userAgent
            ]);

            $appointmentId = $pdo->lastInsertId();
            error_log("Appointment success: ID " . $appointmentId);

            sendJsonResponse([
                'success' => true,
                'message' => 'Appointment booked successfully! We will contact you shortly to confirm.',
                'appointment_id' => $appointmentId
            ]);

        case 'get_statistics':
            if ($method !== 'GET') {
                sendJsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
            }
            
            // Get basic statistics
            $stmt = $pdo->query("SELECT COUNT(*) as total FROM appointments");
            $total = $stmt->fetch()['total'];
            
            $stmt = $pdo->query("SELECT COUNT(*) as pending FROM appointments WHERE status = 'pending'");
            $pending = $stmt->fetch()['pending'];
            
            $stmt = $pdo->query("SELECT COUNT(*) as today FROM appointments WHERE DATE(created_at) = CURDATE()");
            $today = $stmt->fetch()['today'];
            
            sendJsonResponse([
                'success' => true, 
                'data' => [
                    'total' => $total,
                    'pending' => $pending,
                    'today' => $today
                ]
            ]);

        case 'get_appointments':
            if ($method !== 'GET') {
                sendJsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
            }
            
            $page = (int)($_GET['page'] ?? 1);
            $limit = (int)($_GET['limit'] ?? 20);
            $offset = ($page - 1) * $limit;
            
            $stmt = $pdo->prepare("
                SELECT id, appointment_id, name, email, phone, preferred_date, preferred_time, 
                       service_type, status, created_at 
                FROM appointments 
                ORDER BY created_at DESC 
                LIMIT ? OFFSET ?
            ");
            $stmt->execute([$limit, $offset]);
            $appointments = $stmt->fetchAll();
            
            sendJsonResponse(['success' => true, 'data' => $appointments]);

        default:
            error_log("Appointment error: Invalid action - " . $action);
            sendJsonResponse(['success' => false, 'message' => 'Invalid action'], 400);
    }

} catch (Exception $e) {
    // Log error
    error_log("Appointment API error: " . $e->getMessage());
    
    // Send error response
    sendJsonResponse([
        'success' => false,
        'message' => 'An error occurred. Please try again.'
    ], 500);
}

// Fallback - should never reach here
sendJsonResponse(['success' => false, 'message' => 'Unexpected error'], 500);
?> 