<?php
/**
 * Admin Setup Script
 * Sets up and tests admin access for CHANSE CLINIC
 */

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h2>CHANSE CLINIC Admin Setup</h2>";

// CONFIGURE YOUR MYSQL PASSWORD HERE
$mysql_password = 'alitrici'; // CHANGE THIS TO YOUR ACTUAL MYSQL PASSWORD

try {
    // Connect to the database
    $pdo = new PDO(
        "mysql:host=localhost;dbname=chanse_clinic;charset=utf8mb4",
        "root",
        $mysql_password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
        ]
    );
    
    echo "<p style='color: green;'>✅ Connected to database successfully!</p>";
    
    // Test 1: Check if admin tables exist
    echo "<h3>Test 1: Check Admin Tables</h3>";
    $tables = ['contacts', 'appointments', 'newsletter_subscriptions', 'rate_limit'];
    
    foreach ($tables as $table) {
        try {
            $stmt = $pdo->query("SHOW TABLES LIKE '$table'");
            if ($stmt->rowCount() > 0) {
                echo "<p style='color: green;'>✓ Table '$table' exists</p>";
            } else {
                echo "<p style='color: red;'>✗ Table '$table' missing</p>";
            }
        } catch (PDOException $e) {
            echo "<p style='color: red;'>✗ Error checking table '$table': " . $e->getMessage() . "</p>";
        }
    }
    
    // Test 2: Check admin files
    echo "<h3>Test 2: Check Admin Files</h3>";
    $adminFiles = [
        'admin/dashboard.php',
        'admin/index.php',
        'admin/appointment-dashboard.php',
        'admin/newsletter-dashboard.php',
        'admin/spam-dashboard.php'
    ];
    
    foreach ($adminFiles as $file) {
        if (file_exists($file)) {
            echo "<p style='color: green;'>✓ File '$file' exists</p>";
        } else {
            echo "<p style='color: red;'>✗ File '$file' missing</p>";
        }
    }
    
    // Test 3: Check admin credentials
    echo "<h3>Test 3: Admin Credentials</h3>";
    echo "<p><strong>Dashboard Login:</strong></p>";
    echo "<ul>";
    echo "<li><strong>Username:</strong> admin</li>";
    echo "<li><strong>Password:</strong> chanse2024</li>";
    echo "</ul>";
    
    echo "<p><strong>Contact Admin Login:</strong></p>";
    echo "<ul>";
    echo "<li><strong>Username:</strong> Admin</li>";
    echo "<li><strong>Password:</strong> alitrici</li>";
    echo "</ul>";
    
    // Test 4: Check data counts
    echo "<h3>Test 4: Data Statistics</h3>";
    try {
        // Contact forms
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM contacts");
        $contactCount = $stmt->fetch()['count'];
        echo "<p>📧 Contact Forms: <strong>$contactCount</strong></p>";
        
        // Appointments
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM appointments");
        $appointmentCount = $stmt->fetch()['count'];
        echo "<p>📅 Appointments: <strong>$appointmentCount</strong></p>";
        
        // Newsletter subscribers
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM newsletter_subscriptions");
        $newsletterCount = $stmt->fetch()['count'];
        echo "<p>📬 Newsletter Subscribers: <strong>$newsletterCount</strong></p>";
        
    } catch (PDOException $e) {
        echo "<p style='color: red;'>✗ Error getting statistics: " . $e->getMessage() . "</p>";
    }
    
    echo "<h3 style='color: green;'>✅ Admin setup completed!</h3>";
    
} catch (Exception $e) {
    echo "<h3 style='color: red;'>Setup Failed</h3>";
    echo "<p>Error: " . $e->getMessage() . "</p>";
}

echo "<hr>";
echo "<h3>🚀 How to Access Admin Panel</h3>";
echo "<ol>";
echo "<li><strong>Start your server:</strong> <code>php -S localhost:8000</code></li>";
echo "<li><strong>Main Dashboard:</strong> <a href='http://localhost:8000/backend/admin/dashboard.php' target='_blank'>http://localhost:8000/backend/admin/dashboard.php</a></li>";
echo "<li><strong>Contact Management:</strong> <a href='http://localhost:8000/backend/admin/index.php' target='_blank'>http://localhost:8000/backend/admin/index.php</a></li>";
echo "<li><strong>Appointment Management:</strong> <a href='http://localhost:8000/backend/admin/appointment-dashboard.php' target='_blank'>http://localhost:8000/backend/admin/appointment-dashboard.php</a></li>";
echo "<li><strong>Newsletter Management:</strong> <a href='http://localhost:8000/backend/admin/newsletter-dashboard.php' target='_blank'>http://localhost:8000/backend/admin/newsletter-dashboard.php</a></li>";
echo "<li><strong>Spam Protection:</strong> <a href='http://localhost:8000/backend/admin/spam-dashboard.php' target='_blank'>http://localhost:8000/backend/admin/spam-dashboard.php</a></li>";
echo "</ol>";

echo "<h3>🔐 Login Credentials</h3>";
echo "<div style='background: #f0f0f0; padding: 15px; border-radius: 5px; margin: 10px 0;'>";
echo "<p><strong>Main Dashboard:</strong></p>";
echo "<ul>";
echo "<li>Username: <code>admin</code></li>";
echo "<li>Password: <code>chanse2024</code></li>";
echo "</ul>";
echo "<p><strong>Contact Admin:</strong></p>";
echo "<ul>";
echo "<li>Username: <code>Admin</code></li>";
echo "<li>Password: <code>alitrici</code></li>";
echo "</ul>";
echo "</div>";

echo "<h3>⚠️ Security Reminder</h3>";
echo "<p style='color: red;'>Remember to change these default passwords in production!</p>";

echo "<hr>";
echo "<p><a href='../index.html'>← Back to Website</a></p>";
?> 