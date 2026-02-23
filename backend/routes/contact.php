<?php
/**
 * Contact Form Processing Route
 * Handles contact form submissions
 */

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 0); // Disable HTML error output
ini_set('log_errors', 1); // Keep logging errors to file

// Start output buffering to catch any unexpected output
ob_start();

// Include required files
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../utils/Mailer.php';

// Set content type to JSON
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

try {
    // Get form data
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (!$data) {
        throw new Exception('Invalid JSON data');
    }
    
    // Extract form fields
    $name = trim($data['name'] ?? '');
    $email = trim($data['email'] ?? '');
    $phone = trim($data['phone'] ?? '');
    $subject = trim($data['subject'] ?? '');
    $message = trim($data['message'] ?? '');
    
    // Split name into first and last name
    $nameParts = explode(' ', $name, 2);
    $firstName = trim($nameParts[0] ?? '');
    $lastName = trim($nameParts[1] ?? '');
    
    // If no last name provided, use first name as last name
    if (empty($lastName)) {
        $lastName = $firstName;
    }
    
    // Validate required fields
    $errors = [];
    
    if (empty($firstName)) {
        $errors[] = 'Name is required';
    } elseif (strlen($firstName) < 2) {
        $errors[] = 'Name must be at least 2 characters long';
    }
    
    if (empty($email)) {
        $errors[] = 'Email is required';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address';
    }
    
    if (empty($phone)) {
        $errors[] = 'Phone number is required';
    }
    
    if (empty($subject)) {
        $errors[] = 'Subject is required';
    } elseif (strlen($subject) < 5) {
        $errors[] = 'Subject must be at least 5 characters long';
    }
    
    if (empty($message)) {
        $errors[] = 'Message is required';
    } elseif (strlen($message) < 10) {
        $errors[] = 'Message must be at least 10 characters long';
    }
    
    if (!empty($errors)) {
        throw new Exception(implode(', ', $errors));
    }
    
    // Prepare contact data for database (contacts table)
    $contactData = [
        'firstName' => htmlspecialchars($firstName),
        'lastName' => htmlspecialchars($lastName),
        'email' => $email,
        'phone' => htmlspecialchars($phone),
        'message' => htmlspecialchars($subject . "\n\n" . $message), // Combine subject and message
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'Unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown'
    ];
    
    // Save to contacts table (used by admin dashboard)
    $stmt = $pdo->prepare("
        INSERT INTO contacts 
        (first_name, last_name, email, phone, message, ip_address, user_agent, created_at) 
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    
    $result = $stmt->execute([
        $contactData['firstName'],
        $contactData['lastName'],
        $contactData['email'],
        $contactData['phone'],
        $contactData['message'],
        $contactData['ip_address'],
        $contactData['user_agent']
    ]);
    
    if (!$result) {
        throw new Exception('Failed to save contact submission');
    }
    
    // Prepare contact data for email (with full name)
    $emailContactData = [
        'name' => $firstName . ' ' . $lastName,
        'email' => $email,
        'phone' => $phone,
        'subject' => $subject,
        'message' => $message,
        'ip_address' => $contactData['ip_address'],
        'user_agent' => $contactData['user_agent']
    ];
    
    // Send email notifications using SendGrid
    $emailSent = false;
    $emailError = null;
    
    try {
        // Initialize mailer with database connection
        $mailer = new Mailer($pdo);
        
        // Send admin notification
        $adminResult = $mailer->sendAdminNotification($emailContactData);
        
        if ($adminResult['success']) {
            $emailSent = true;
            
            // Also send confirmation to user
            $userResult = $mailer->sendUserConfirmation($emailContactData);
            
            if (!$userResult['success']) {
                error_log("User confirmation email failed: " . $userResult['message']);
            }
        } else {
            $emailError = $adminResult['message'];
            error_log("Admin notification email failed: " . $emailError);
        }
        
    } catch (Exception $e) {
        $emailError = $e->getMessage();
        error_log("Email sending failed: " . $emailError);
    }
    
    // Return success response
    echo json_encode([
        'success' => true,
        'message' => 'Thank you for your message! We will get back to you soon.',
        'email_sent' => $emailSent,
        'email_error' => $emailError
    ]);
    
} catch (Exception $e) {
    error_log("Contact form error: " . $e->getMessage());
    
    // Clear any unexpected output
    ob_clean();
    
    http_response_code(500);
    echo json_encode([
        'success' => false, 
        'message' => $e->getMessage()
    ]);
}
?> 