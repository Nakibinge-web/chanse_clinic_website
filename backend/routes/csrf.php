<?php
/**
 * CSRF Token Endpoint
 * Generates and returns CSRF tokens for frontend forms
 */

// Include required files
require_once __DIR__ . '/../middleware/Security.php';

// Initialize security
Security::initSecuritySession();
Security::setSecurityHeaders();

// Set content type to JSON
header('Content-Type: application/json');

// Only allow GET requests
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

try {
    // Get parameters
    $formId = $_GET['form_id'] ?? 'contact_form';
    $expiryMinutes = intval($_GET['expiry'] ?? 30);
    
    // Validate expiry time (between 5 minutes and 2 hours)
    if ($expiryMinutes < 5 || $expiryMinutes > 120) {
        $expiryMinutes = 30;
    }
    
    // Generate CSRF token
    $token = Security::generateCSRFToken($formId, $expiryMinutes);
    
    // Get token info for debugging
    $tokenInfo = Security::getTokenInfo($formId);
    
    // Debug: Check if token was stored
    $storedToken = $_SESSION['csrf_tokens'][$formId]['token'] ?? 'NOT_STORED';
    
    // Return token with metadata
    echo json_encode([
        'success' => true,
        'token' => $token,
        'form_id' => $formId,
        'expires_in' => $expiryMinutes * 60, // seconds
        'expires_at' => $tokenInfo['expires'],
        'created_at' => $tokenInfo['created'],
        'debug' => [
            'stored_token' => $storedToken,
            'token_matches' => $token === $storedToken,
            'session_id' => session_id()
        ]
    ]);
    
} catch (Exception $e) {
    error_log("CSRF token generation error: " . $e->getMessage());
    
    http_response_code(500);
    echo json_encode([
        'success' => false, 
        'message' => 'Failed to generate security token',
        'error' => $e->getMessage()
    ]);
}
?> 