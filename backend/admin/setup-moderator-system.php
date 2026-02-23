<?php
/**
 * Moderator Management System Setup
 * Updates database structure for professional moderator management
 */

// Include database configuration
require_once __DIR__ . '/../config/database.php';

try {
    echo "<h2>🔧 Setting up Moderator Management System</h2>\n";
    
    // 1. Update admin_users table structure
    echo "<h3>📊 Updating admin_users table...</h3>\n";
    
    // Update role enum to include 'moderator'
    try {
        $pdo->exec("ALTER TABLE admin_users MODIFY COLUMN role ENUM('admin', 'moderator') DEFAULT 'moderator'");
        echo "✅ Updated role enum to support 'moderator' role\n";
    } catch (Exception $e) {
        echo "ℹ️ Role enum already updated or error: " . $e->getMessage() . "\n";
    }
    
    // Add additional fields for professional user management
    $columns = [
        'phone' => 'VARCHAR(20) NULL',
        'department' => 'VARCHAR(100) NULL',
        'created_by' => 'INT NULL',
        'notes' => 'TEXT NULL',
        'login_attempts' => 'INT DEFAULT 0',
        'locked_until' => 'TIMESTAMP NULL',
        'password_changed_at' => 'TIMESTAMP NULL',
        'force_password_change' => 'BOOLEAN DEFAULT FALSE'
    ];
    
    foreach ($columns as $column => $definition) {
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM admin_users LIKE '$column'");
            if ($stmt->rowCount() == 0) {
                $pdo->exec("ALTER TABLE admin_users ADD COLUMN $column $definition");
                echo "✅ Added $column column\n";
            } else {
                echo "ℹ️ Column $column already exists\n";
            }
        } catch (Exception $e) {
            echo "⚠️ Error adding $column: " . $e->getMessage() . "\n";
        }
    }
    
    // Add indexes for better performance
    $indexes = [
        'idx_role' => 'role',
        'idx_is_active' => 'is_active',
        'idx_created_by' => 'created_by',
        'idx_last_login' => 'last_login'
    ];
    
    foreach ($indexes as $indexName => $column) {
        try {
            $pdo->exec("CREATE INDEX $indexName ON admin_users ($column)");
            echo "✅ Created index $indexName\n";
        } catch (Exception $e) {
            echo "ℹ️ Index $indexName already exists\n";
        }
    }
    
    // 2. Create user management logs table
    echo "<h3>📝 Creating user management logs table...</h3>\n";
    
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_management_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            action VARCHAR(50) NOT NULL,
            user_id INT NULL,
            username VARCHAR(50) NULL,
            performed_by VARCHAR(50) NOT NULL,
            ip_address VARCHAR(45) NULL,
            timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_action (action),
            INDEX idx_user_id (user_id),
            INDEX idx_performed_by (performed_by),
            INDEX idx_timestamp (timestamp)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "✅ Created user_management_logs table\n";
    
    // 3. Update existing users to have proper roles
    echo "<h3>👥 Updating existing users...</h3>\n";
    
    $pdo->exec("UPDATE admin_users SET role = 'admin' WHERE username = 'admin'");
    echo "✅ Updated existing admin user role\n";
    
    // 4. Create email_logs table if it doesn't exist (for notification emails)
    echo "<h3>📧 Setting up email logging...</h3>\n";
    
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS email_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            appointment_id INT NULL,
            recipient_email VARCHAR(255) NOT NULL,
            subject VARCHAR(255) NOT NULL,
            status ENUM('sent', 'failed') DEFAULT 'sent',
            error_message TEXT,
            sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_appointment_id (appointment_id),
            INDEX idx_status (status),
            INDEX idx_sent_at (sent_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "✅ Created email_logs table\n";
    
    // 5. Create sample moderator for testing (if none exist)
    echo "<h3>🧪 Creating sample moderator...</h3>\n";
    
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM admin_users WHERE role = 'moderator'");
    $stmt->execute();
    $moderatorCount = $stmt->fetchColumn();
    
    if ($moderatorCount == 0) {
        $samplePassword = 'moderator123';
        $passwordHash = password_hash($samplePassword, PASSWORD_DEFAULT);
        
        $stmt = $pdo->prepare("
            INSERT INTO admin_users (
                username, email, password_hash, full_name, role, 
                phone, department, notes, created_by, is_active
            ) VALUES (?, ?, ?, ?, 'moderator', ?, ?, ?, ?, 1)
        ");
        $stmt->execute([
            'moderator',
            'moderator@chanseclinic.com',
            $passwordHash,
            'Sample Moderator',
            '+256 123 456 789',
            'Patient Care',
            'Sample moderator account for testing',
            1
        ]);
        
        echo "✅ Created sample moderator account\n";
        echo "Username: moderator\n";
        echo "Password: moderator123\n";
        echo "Email: moderator@chanseclinic.com\n";
    } else {
        echo "ℹ️ Moderator accounts already exist\n";
    }
    
    // 6. Create logs directory if it doesn't exist
    echo "<h3>📁 Setting up logs directory...</h3>\n";
    
    $logsDir = __DIR__ . '/../logs';
    if (!is_dir($logsDir)) {
        mkdir($logsDir, 0755, true);
        echo "✅ Created logs directory\n";
    } else {
        echo "ℹ️ Logs directory already exists\n";
    }
    
    // 7. Display system information
    echo "<h3>📈 System Statistics</h3>\n";
    
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM admin_users WHERE role = 'admin'");
    $stmt->execute();
    $adminCount = $stmt->fetchColumn();
    
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM admin_users WHERE role = 'moderator'");
    $stmt->execute();
    $moderatorCount = $stmt->fetchColumn();
    
    echo "👑 Admin users: $adminCount\n";
    echo "👥 Moderator users: $moderatorCount\n";
    echo "📊 Total users: " . ($adminCount + $moderatorCount) . "\n";
    
    // 8. Display table structure
    echo "<h3>🗄️ Database Structure</h3>\n";
    
    $tables = ['admin_users', 'user_management_logs', 'email_logs'];
    foreach ($tables as $table) {
        try {
            $stmt = $pdo->query("SHOW TABLES LIKE '$table'");
            if ($stmt->rowCount() > 0) {
                echo "✅ $table table exists\n";
            } else {
                echo "❌ $table table missing\n";
            }
        } catch (Exception $e) {
            echo "❌ Error checking $table: " . $e->getMessage() . "\n";
        }
    }
    
    echo "\n🎉 <strong>Moderator Management System Setup Complete!</strong>\n";
    echo "<p>The system is now ready for professional moderator management.</p>\n";
    echo "<p><strong>Next Steps:</strong></p>\n";
    echo "<ul>\n";
    echo "<li>Access the <a href='moderator-management.php'>Moderator Management Dashboard</a></li>\n";
    echo "<li>Create additional moderator accounts as needed</li>\n";
    echo "<li>Configure email settings for notifications</li>\n";
    echo "<li>Test the system with the sample moderator account</li>\n";
    echo "</ul>\n";
    
} catch (Exception $e) {
    echo "❌ <strong>Setup Error:</strong> " . $e->getMessage() . "\n";
    echo "<p>Please check your database configuration and try again.</p>\n";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Moderator System Setup - CHANSE CLINIC</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 800px;
            margin: 0 auto;
            padding: 20px;
            background-color: #f8f9fa;
        }
        h2, h3 {
            color: #333;
            border-bottom: 2px solid #667eea;
            padding-bottom: 10px;
        }
        .success {
            color: #28a745;
            font-weight: bold;
        }
        .info {
            color: #17a2b8;
        }
        .warning {
            color: #ffc107;
        }
        .error {
            color: #dc3545;
            font-weight: bold;
        }
        ul {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        a {
            color: #667eea;
            text-decoration: none;
        }
        a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div style="background: white; padding: 30px; border-radius: 15px; box-shadow: 0 4px 6px rgba(0,0,0,0.1);">
        <h1 style="color: #667eea; text-align: center; margin-bottom: 30px;">
            🏥 CHANSE CLINIC - Moderator Management Setup
        </h1>
        
        <pre style="background: #f8f9fa; padding: 20px; border-radius: 8px; overflow-x: auto; white-space: pre-wrap; font-family: 'Courier New', monospace; font-size: 14px; line-height: 1.5;">
<?php
// The PHP code above will output here
?>
        </pre>
        
        <div style="text-align: center; margin-top: 30px;">
            <a href="index.php" style="background: #667eea; color: white; padding: 12px 24px; border-radius: 8px; text-decoration: none; display: inline-block; margin: 10px;">
                🏠 Back to Dashboard
            </a>
            <a href="moderator-management.php" style="background: #28a745; color: white; padding: 12px 24px; border-radius: 8px; text-decoration: none; display: inline-block; margin: 10px;">
                👥 Manage Moderators
            </a>
        </div>
    </div>
</body>
</html>
