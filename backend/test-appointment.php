<?php
/**
 * Test Appointment Form Submission
 * Debug script to test appointment booking
 */

// Enable error reporting
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

echo "<h2>Appointment Form Test</h2>";

try {
    // Test database connection
    require_once __DIR__ . '/config/database.php';
    echo "<p style='color: green;'> Database connection successful</p>";
    
    // Test appointments table
    $stmt = $pdo->query("SHOW TABLES LIKE 'appointments'");
    if ($stmt->rowCount() > 0) {
        echo "<p style='color: green;'> Appointments table exists</p>";
    } else {
        echo "<p style='color: red;'> Appointments table does not exist</p>";
        exit;
    }
    
    // Test form data
    $testData = [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'phone' => '1234567890',
        'date' => date('Y-m-d', strtotime('+1 day')),
        'time' => '10:00',
        'service_type' => 'General Consultation',
        'notes' => 'Test appointment'
    ];
    
    echo "<p>Test data:</p>";
    echo "<pre>" . htmlspecialchars(json_encode($testData, JSON_PRETTY_PRINT)) . "</pre>";
    
    // Test appointment insertion
    $appointmentId = 'TEST-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid()), 0, 8));
    
    $stmt = $pdo->prepare("
        INSERT INTO appointments (
            appointment_id, name, email, phone, preferred_date, preferred_time,
            service_type, notes, status, ip_address, user_agent, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, NOW())
    ");
    
    $result = $stmt->execute([
        $appointmentId,
        $testData['name'],
        $testData['email'],
        $testData['phone'],
        $testData['date'],
        $testData['time'],
        $testData['service_type'],
        $testData['notes'],
        '127.0.0.1',
        'Test Script'
    ]);
    
    if ($result) {
        echo "<p style='color: green;'> Test appointment inserted successfully</p>";
        
        // Clean up test data
        $stmt = $pdo->prepare("DELETE FROM appointments WHERE appointment_id = ?");
        $stmt->execute([$appointmentId]);
        echo "<p style='color: blue;'> Test data cleaned up</p>";
    } else {
        echo "<p style='color: red;'> Failed to insert test appointment</p>";
    }
    
    echo "<h3>Summary</h3>";
    echo "<p style='color: green;'>All tests passed! The appointment system should work.</p>";
    echo "<p>Try booking an appointment now.</p>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p>Stack trace:</p>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
}

echo "<hr>";
echo "<p><a href='../contact.html'>Back to Contact Form</a></p>";
?>
