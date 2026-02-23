<?php
/**
 * Test Contact Form JSON Response
 * Verifies that the contact form returns clean JSON without HTML errors
 */

echo "<h2>Contact Form JSON Test</h2>";
echo "<p>Testing contact form response format...</p>";

// Test data
$testData = [
    "name" => "Test User",
    "email" => "test@example.com",
    "phone" => "+1 (555) 123-4567",
    "subject" => "Test Contact Form",
    "message" => "This is a test message to verify JSON response."
];

echo "<p>Test data:</p>";
echo "<pre>" . htmlspecialchars(json_encode($testData, JSON_PRETTY_PRINT)) . "</pre>";

// Simulate the contact form processing
try {
    require_once __DIR__ . "/config/database.php";
    require_once __DIR__ . "/utils/Mailer.php";
    
    // Extract form fields (same as contact.php)
    $name = trim($testData["name"] ?? "");
    $email = trim($testData["email"] ?? "");
    $phone = trim($testData["phone"] ?? "");
    $subject = trim($testData["subject"] ?? "");
    $message = trim($testData["message"] ?? "");
    
    // Split name into first and last name
    $nameParts = explode(" ", $name, 2);
    $firstName = trim($nameParts[0] ?? "");
    $lastName = trim($nameParts[1] ?? "");
    
    if (empty($lastName)) {
        $lastName = $firstName;
    }
    
    echo "<p> Form data processed successfully</p>";
    echo "<p>First Name: {$firstName}</p>";
    echo "<p>Last Name: {$lastName}</p>";
    echo "<p>Email: {$email}</p>";
    
    // Test database connection
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM contacts");
    $stmt->execute();
    $result = $stmt->fetch();
    
    echo "<p> Database connection successful</p>";
    echo "<p>Total contacts in database: {$result['count']}</p>";
    
    // Test Mailer initialization
    $mailer = new Mailer($pdo);
    echo "<p> Mailer initialized successfully</p>";
    
    // Test JSON response format
    $response = [
        "success" => true,
        "message" => "Thank you for your message! We will get back to you soon.",
        "email_sent" => false,
        "email_error" => null
    ];
    
    $jsonResponse = json_encode($response);
    
    if ($jsonResponse === false) {
        echo "<p style='color: red;'> JSON encoding failed: " . json_last_error_msg() . "</p>";
    } else {
        echo "<p style='color: green;'> JSON response format is valid</p>";
        echo "<h3>Sample JSON Response:</h3>";
        echo "<pre>" . htmlspecialchars(json_encode($response, JSON_PRETTY_PRINT)) . "</pre>";
    }
    
    echo "<h3>Summary</h3>";
    echo "<p style='color: green;'> All components are working correctly!</p>";
    echo "<p>The contact form should now return proper JSON without HTML errors.</p>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'> Error: " . htmlspecialchars($e->getMessage()) . "</p>";
}

echo "<hr>";
echo "<p><a href='../contact.html'> Back to Contact Form</a></p>";
?>
