<?php
// Start output buffering to catch any unwanted output
ob_start();

// Suppress warnings and errors that might output HTML
error_reporting(E_ERROR | E_PARSE);
ini_set('display_errors', 0);

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Newsletter.php';
require_once __DIR__ . '/../middleware/Security.php';

// Initialize session for security features
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Create PDO connection
try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
        ]
    );
} catch (PDOException $e) {
    error_log("Database connection failed: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}

// Initialize newsletter and security
$newsletter = new Newsletter($pdo);
$security = new Security();

// Function to send clean JSON response
function sendJsonResponse($data, $statusCode = 200) {
    // Clean any output buffer
    if (ob_get_length()) {
        $buffer = ob_get_contents();
        ob_clean();
        
        // Log any unwanted output for debugging
        if (!empty($buffer)) {
            error_log("Unwanted output before JSON response: " . $buffer);
        }
    }
    
    http_response_code($statusCode);
    echo json_encode($data);
    exit;
}

// Get request method and action
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

try {
    switch ($method) {
        case 'POST':
            handlePostRequest($newsletter, $security);
            break;
        case 'GET':
            handleGetRequest($newsletter, $action);
            break;
        default:
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
            break;
    }
} catch (Exception $e) {
    error_log("Newsletter API error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Internal server error']);
}

function handlePostRequest($newsletter, $security) {
    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        $input = $_POST;
    }

    $action = $input['action'] ?? 'subscribe';

    switch ($action) {
        case 'subscribe':
            handleSubscribe($newsletter, $input, $security);
            break;
        case 'unsubscribe':
            handleUnsubscribe($newsletter, $input);
            break;
        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
            break;
    }
}

function handleGetRequest($newsletter, $action) {
    switch ($action) {
        case 'verify':
            handleVerification($newsletter);
            break;
        case 'unsubscribe':
            handleUnsubscribeLink($newsletter);
            break;
        case 'statistics':
            handleStatistics($newsletter);
            break;
        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
            break;
    }
}

function handleSubscribe($newsletter, $input, $security) {
    // Validate required fields
    if (empty($input['email'])) {
        sendJsonResponse(['success' => false, 'message' => 'Email is required'], 400);
    }

    // Rate limiting check
    $ipAddress = $security->getClientIP();
    // Temporarily disabled for development - uncomment for production
    // if ($security->isRateLimited($ipAddress, 'newsletter_subscribe', 5, 3600)) {
    //     sendJsonResponse(['success' => false, 'message' => 'Too many subscription attempts. Please try again later.'], 429);
    // }

    // Spam protection
    if ($security->isSpam($input)) {
        sendJsonResponse(['success' => false, 'message' => 'Invalid request'], 400);
    }

    $email = filter_var($input['email'], FILTER_SANITIZE_EMAIL);
    $source = $input['source'] ?? 'website';
    $ipAddress = $security->getClientIP();
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';

    $result = $newsletter->subscribe($email, $source, $ipAddress, $userAgent);
    
    if ($result['success']) {
        sendJsonResponse($result, 200);
    } else {
        sendJsonResponse($result, 400);
    }
}

function handleUnsubscribe($newsletter, $input) {
    if (empty($input['email'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Email is required']);
        return;
    }

    $email = filter_var($input['email'], FILTER_SANITIZE_EMAIL);
    $result = $newsletter->unsubscribe($email);
    
    if ($result['success']) {
        http_response_code(200);
    } else {
        http_response_code(400);
    }
    
    echo json_encode($result);
}

function handleVerification($newsletter) {
    $token = $_GET['token'] ?? '';
    
    if (empty($token)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Verification token is required']);
        return;
    }

    $result = $newsletter->verifySubscription($token);
    
    if ($result['success']) {
        // Redirect to success page
        header('Location: ../../newsletter-success.html');
        exit;
    } else {
        // Redirect to error page
        header('Location: ../../newsletter-error.html?message=' . urlencode($result['message']));
        exit;
    }
}

function handleUnsubscribeLink($newsletter) {
    $email = $_GET['email'] ?? '';
    
    if (empty($email)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Email is required']);
        return;
    }

    $result = $newsletter->unsubscribe($email);
    
    if ($result['success']) {
        // Redirect to unsubscribe confirmation page
        header('Location: ../../newsletter-unsubscribed.html');
        exit;
    } else {
        // Redirect to error page
        header('Location: ../../newsletter-error.html?message=' . urlencode($result['message']));
        exit;
    }
}

function handleStatistics($newsletter) {
    // Check if admin access (you might want to add proper authentication)
    $adminKey = $_GET['admin_key'] ?? '';
    if ($adminKey !== 'your_admin_secret_key') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        return;
    }

    $statistics = $newsletter->getStatistics();
    echo json_encode(['success' => true, 'data' => $statistics]);
} 