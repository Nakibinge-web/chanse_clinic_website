<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

/**
 * Setup Appointments Table
 * Creates the appointments table if it doesn't exist
 */

require_once __DIR__ . '/config/database.php';

echo "<h2>Setting up Appointments Table</h2>";

try {
    // Check if appointments table exists
    $stmt = $pdo->query("SHOW TABLES LIKE 'appointments'");
    $tableExists = $stmt->rowCount() > 0;
    
    if (!$tableExists) {
        echo "<p>Creating appointments table...</p>";
        
        // Create appointments table
        $createTable = "
        CREATE TABLE IF NOT EXISTS `appointments` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `appointment_id` varchar(50) NOT NULL,
            `name` varchar(100) NOT NULL,
            `email` varchar(255) NOT NULL,
            `phone` varchar(50) NOT NULL,
            `preferred_date` date NOT NULL,
            `preferred_time` time NOT NULL,
            `service_type` varchar(100) DEFAULT 'General Consultation',
            `notes` text,
            `status` enum('pending','confirmed','cancelled','completed') DEFAULT 'pending',
            `ip_address` varchar(45) DEFAULT NULL,
            `user_agent` text DEFAULT NULL,
            `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `appointment_id` (`appointment_id`),
            KEY `idx_email` (`email`),
            KEY `idx_date` (`preferred_date`),
            KEY `idx_status` (`status`),
            KEY `idx_created_at` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ";
        
        $pdo->exec($createTable);
        echo "<p style='color: green;'>Appointments table created successfully!</p>";
    } else {
        echo "<p style='color: green;'>Appointments table already exists!</p>";
    }
    
    // Show table structure
    echo "<h3>Table Structure</h3>";
    $stmt = $pdo->query("DESCRIBE appointments");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
    foreach ($columns as $column) {
        echo "<tr>";
        echo "<td>{$column['Field']}</td>";
        echo "<td>{$column['Type']}</td>";
        echo "<td>{$column['Null']}</td>";
        echo "<td>{$column['Key']}</td>";
        echo "<td>{$column['Default']}</td>";
        echo "<td>{$column['Extra']}</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    // Show recent appointments
    echo "<h3>Recent Appointments</h3>";
    $stmt = $pdo->query("SELECT id, name, email, preferred_date, preferred_time, service_type, status, created_at FROM appointments ORDER BY created_at DESC LIMIT 10");
    $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($appointments)) {
        echo "<p style='color: orange;'>No appointments found in the database.</p>";
        echo "<p>Book an appointment to see data here.</p>";
    } else {
        echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
        echo "<tr><th>ID</th><th>Name</th><th>Email</th><th>Date</th><th>Time</th><th>Service</th><th>Status</th><th>Created</th></tr>";
        foreach ($appointments as $appointment) {
            echo "<tr>";
            echo "<td>{$appointment['id']}</td>";
            echo "<td>{$appointment['name']}</td>";
            echo "<td>{$appointment['email']}</td>";
            echo "<td>{$appointment['preferred_date']}</td>";
            echo "<td>{$appointment['preferred_time']}</td>";
            echo "<td>{$appointment['service_type']}</td>";
            echo "<td>{$appointment['status']}</td>";
            echo "<td>{$appointment['created_at']}</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    
    echo "<h3>Summary</h3>";
    if ($tableExists) {
        echo "<p style='color: green;'>Appointments table is properly configured!</p>";
        echo "<p>Appointment bookings will now be saved to the database.</p>";
        echo "<p>You can view and manage appointments at: <a href='admin/index.php'>Admin Dashboard</a></p>";
    } else {
        echo "<p style='color: orange;'>Appointments table was just created. Test the appointment form to verify it's working.</p>";
    }
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . htmlspecialchars($e->getMessage()) . "</p>";
}

echo "<hr>";
echo "<p><a href='../contact.html'>Back to Contact Form</a></p>";
echo "<p><a href='admin/index.php'>Go to Admin Dashboard</a></p>";
?> 