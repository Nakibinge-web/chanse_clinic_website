<?php
/**
 * Admin Database Setup Script
 * Creates the admin_users table and sets up the password system
 */

// Include database configuration
require_once __DIR__ . '/config/database.php';

try {
    // Create admin_users table if it doesn't exist
    $sql = "
    CREATE TABLE IF NOT EXISTS admin_users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) UNIQUE NOT NULL,
        email VARCHAR(100) UNIQUE NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        full_name VARCHAR(100) NOT NULL,
        role ENUM('admin', 'manager', 'user') DEFAULT 'admin',
        is_active BOOLEAN DEFAULT TRUE,
        reset_token VARCHAR(255) NULL,
        reset_expiry TIMESTAMP NULL,
        last_login TIMESTAMP NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";
    
    $pdo->exec($sql);
    echo "✅ Admin users table created successfully!\n";
    
    // Check if reset_token column exists, if not add it
    $stmt = $pdo->query("SHOW COLUMNS FROM admin_users LIKE 'reset_token'");
    if ($stmt->rowCount() == 0) {
        $pdo->exec("ALTER TABLE admin_users ADD COLUMN reset_token VARCHAR(255) NULL AFTER is_active");
        echo "✅ Added reset_token column\n";
    }
    
    // Check if reset_expiry column exists, if not add it
    $stmt = $pdo->query("SHOW COLUMNS FROM admin_users LIKE 'reset_expiry'");
    if ($stmt->rowCount() == 0) {
        $pdo->exec("ALTER TABLE admin_users ADD COLUMN reset_expiry TIMESTAMP NULL AFTER reset_token");
        echo "✅ Added reset_expiry column\n";
    }
    
    // Check if admin user exists
    $stmt = $pdo->prepare("SELECT id FROM admin_users WHERE username = 'admin'");
    $stmt->execute();
    
    if ($stmt->rowCount() == 0) {
        // Create default admin user
        $defaultPassword = 'alitrici';
        $passwordHash = password_hash($defaultPassword, PASSWORD_DEFAULT);
        
        $stmt = $pdo->prepare("
            INSERT INTO admin_users (username, email, password_hash, full_name, role, is_active) 
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            'admin',
            'admin@chanseclinic.com',
            $passwordHash,
            'System Administrator',
            'admin',
            1
        ]);
        
        echo "✅ Default admin user created successfully!\n";
        echo "Username: admin\n";
        echo "Password: alitrici\n";
    } else {
        echo "✅ Admin user already exists!\n";
    }
    
    // Create logs directory if it doesn't exist
    $logsDir = __DIR__ . '/logs';
    if (!is_dir($logsDir)) {
        mkdir($logsDir, 0755, true);
        echo "✅ Logs directory created successfully!\n";
    }
    
    echo "\n🎉 Database setup completed successfully!\n";
    echo "You can now access the admin dashboards and use forgot password functionality.\n";
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
    echo "Please check your database configuration in config/database.php\n";
}
?> 