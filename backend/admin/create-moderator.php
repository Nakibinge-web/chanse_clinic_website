<?php
/**
 * Create Moderator User Script
 * Adds a moderator user to test role-based access control
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/includes/password-handler.php';

// Initialize password handler
$passwordHandler = new PasswordHandler($pdo);

// Create default admin user if not exists
$passwordHandler->createDefaultAdmin();

// Moderator user details
$moderatorUsername = 'moderator';
$moderatorEmail = 'moderator@chanseclinic.com';
$moderatorPassword = 'doctor@123';
$moderatorFullName = 'Content Moderator';

try {
    // Check if moderator user already exists
    $stmt = $pdo->prepare("SELECT id FROM admin_users WHERE username = ?");
    $stmt->execute([$moderatorUsername]);
    
    if ($stmt->rowCount() > 0) {
        echo "<div style='font-family: Arial, sans-serif; max-width: 600px; margin: 50px auto; padding: 20px; background: #f8f9fa; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);'>";
        echo "<h2 style='color: #28a745; margin-bottom: 20px;'>✅ Moderator User Already Exists</h2>";
        echo "<p><strong>Username:</strong> {$moderatorUsername}</p>";
        echo "<p><strong>Email:</strong> {$moderatorEmail}</p>";
        echo "<p><strong>Role:</strong> Content Moderator</p>";
        echo "<p><strong>Status:</strong> Active</p>";
        echo "<div style='background: #e9ecef; padding: 15px; border-radius: 5px; margin-top: 20px;'>";
        echo "<h3 style='margin-top: 0; color: #495057;'>Moderator Permissions:</h3>";
        echo "<ul style='color: #6c757d;'>";
        echo "<li>✅ View Dashboard</li>";
        echo "<li>✅ Manage Contact Forms</li>";
        echo "<li>✅ Manage Appointments</li>";
        echo "<li>✅ Manage Newsletter</li>";
        echo "<li>❌ Access Spam Protection</li>";
        echo "<li>❌ Change Passwords</li>";
        echo "<li>❌ Access System Settings</li>";
        echo "</ul>";
        echo "</div>";
        echo "<div style='margin-top: 20px;'>";
        echo "<a href='index.php' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block;'>Go to Admin Panel</a>";
        echo "</div>";
        echo "</div>";
    } else {
        // Create moderator user
        $passwordHash = password_hash($moderatorPassword, PASSWORD_DEFAULT);
        
        $stmt = $pdo->prepare("
            INSERT INTO admin_users (username, email, password_hash, full_name, role, is_active) 
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        
        $result = $stmt->execute([
            $moderatorUsername,
            $moderatorEmail,
            $passwordHash,
            $moderatorFullName,
            'moderator',
            1
        ]);
        
        if ($result) {
            echo "<div style='font-family: Arial, sans-serif; max-width: 600px; margin: 50px auto; padding: 20px; background: #f8f9fa; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);'>";
            echo "<h2 style='color: #28a745; margin-bottom: 20px;'>✅ Moderator User Created Successfully</h2>";
            echo "<div style='background: #d4edda; border: 1px solid #c3e6cb; padding: 15px; border-radius: 5px; margin-bottom: 20px;'>";
            echo "<h3 style='margin-top: 0; color: #155724;'>Login Credentials:</h3>";
            echo "<p><strong>Username:</strong> {$moderatorUsername}</p>";
            echo "<p><strong>Password:</strong> {$moderatorPassword}</p>";
            echo "<p><strong>Email:</strong> {$moderatorEmail}</p>";
            echo "<p><strong>Role:</strong> Content Moderator</p>";
            echo "</div>";
            echo "<div style='background: #e9ecef; padding: 15px; border-radius: 5px; margin-bottom: 20px;'>";
            echo "<h3 style='margin-top: 0; color: #495057;'>Moderator Permissions:</h3>";
            echo "<ul style='color: #6c757d;'>";
            echo "<li>✅ View Dashboard</li>";
            echo "<li>✅ Manage Contact Forms</li>";
            echo "<li>✅ Manage Appointments</li>";
            echo "<li>✅ Manage Newsletter</li>";
            echo "<li>❌ Access Spam Protection</li>";
            echo "<li>❌ Change Passwords</li>";
            echo "<li>❌ Access System Settings</li>";
            echo "</ul>";
            echo "</div>";
            echo "<div style='background: #fff3cd; border: 1px solid #ffeaa7; padding: 15px; border-radius: 5px; margin-bottom: 20px;'>";
            echo "<h3 style='margin-top: 0; color: #856404;'>⚠️ Important Security Note:</h3>";
            echo "<p style='color: #856404; margin-bottom: 0;'>Please change the default password after first login for security purposes.</p>";
            echo "</div>";
            echo "<div style='margin-top: 20px;'>";
            echo "<a href='index.php' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block; margin-right: 10px;'>Go to Admin Panel</a>";
            echo "<a href='logout.php' style='background: #6c757d; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block;'>Logout</a>";
            echo "</div>";
            echo "</div>";
        } else {
            echo "<div style='font-family: Arial, sans-serif; max-width: 600px; margin: 50px auto; padding: 20px; background: #f8d7da; border: 1px solid #f5c6cb; border-radius: 10px;'>";
            echo "<h2 style='color: #721c24; margin-bottom: 20px;'>❌ Error Creating Moderator User</h2>";
            echo "<p style='color: #721c24;'>Failed to create moderator user. Please check the database connection and try again.</p>";
            echo "<div style='margin-top: 20px;'>";
            echo "<a href='index.php' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block;'>Go to Admin Panel</a>";
            echo "</div>";
            echo "</div>";
        }
    }
    
} catch (Exception $e) {
    echo "<div style='font-family: Arial, sans-serif; max-width: 600px; margin: 50px auto; padding: 20px; background: #f8d7da; border: 1px solid #f5c6cb; border-radius: 10px;'>";
    echo "<h2 style='color: #721c24; margin-bottom: 20px;'>❌ Database Error</h2>";
    echo "<p style='color: #721c24;'>Error: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<div style='margin-top: 20px;'>";
    echo "<a href='index.php' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block;'>Go to Admin Panel</a>";
    echo "</div>";
    echo "</div>";
}
?> 