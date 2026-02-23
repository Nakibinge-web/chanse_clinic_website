<?php
/**
 * Update Admin Table Structure
 * Updates the admin_users table to support proper moderator management
 */

// Include database configuration
require_once __DIR__ . '/../config/database.php';

try {
    // Update role enum to include 'moderator'
    $pdo->exec("ALTER TABLE admin_users MODIFY COLUMN role ENUM('admin', 'moderator') DEFAULT 'moderator'");
    echo "✅ Updated role enum to support 'moderator' role\n";
    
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
        $stmt = $pdo->query("SHOW COLUMNS FROM admin_users LIKE '$column'");
        if ($stmt->rowCount() == 0) {
            $pdo->exec("ALTER TABLE admin_users ADD COLUMN $column $definition");
            echo "✅ Added $column column\n";
        } else {
            echo "✅ Column $column already exists\n";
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
    
    // Update existing users to have proper roles
    $pdo->exec("UPDATE admin_users SET role = 'admin' WHERE username = 'admin'");
    echo "✅ Updated existing admin user role\n";
    
    echo "\n🎉 Admin table structure updated successfully!\n";
    echo "The table now supports professional moderator management.\n";
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}
?> 