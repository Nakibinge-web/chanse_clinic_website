<?php
header('Content-Type: application/json');

require_once 'config/database.php';
require_once 'models/Appointment.php';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    $appointment = new Appointment($pdo);
    
    // Test data
    $testData = [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'phone' => '1234567890',
        'date' => '2024-01-20',
        'time' => '10:00',
        'service_type' => 'cardiology',
        'notes' => 'Test appointment'
    ];
    
    $result = $appointment->bookAppointment($testData);
    
    if ($result) {
        echo json_encode(['success' => true, 'message' => 'Test appointment booked successfully!']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to book test appointment']);
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?> 