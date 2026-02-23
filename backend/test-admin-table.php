<?php
/**
 * Test Admin Users Table Structure
 * Check if the table exists and has required columns for forgot password
 */

require_once 'config/database.php';

echo "<h2>Admin Users Table Structure Test</h2>";

try {
    // Check if table exists
    $stmt = $pdo->query("SHOW TABLES LIKE 'admin_users'");
    $tableExists = $stmt->rowCount() > 0;
    
    if ($tableExists) {
        echo "<p style='color: green;'>✅ admin_users table exists</p>";
        
        // Check table structure
        $stmt = $pdo->query("DESCRIBE admin_users");
        $columns = $stmt->fetchAll();
        
        echo "<h3>Table Columns:</h3>";
        echo "<ul>";
        foreach ($columns as $column) {
            echo "<li><strong>{$column['Field']}</strong> - {$column['Type']} " . 
                 ($column['Null'] === 'NO' ? '(NOT NULL)' : '(NULL)') . 
                 ($column['Key'] ? " - {$column['Key']}" : "") . "</li>";
        }
        echo "</ul>";
        
        // Check required columns for forgot password
        $requiredColumns = ['id', 'username', 'email', 'password_hash', 'reset_token', 'reset_expiry'];
        $existingColumns = array_column($columns, 'Field');
        
        echo "<h3>Required Columns Check:</h3>";
        foreach ($requiredColumns as $required) {
            if (in_array($required, $existingColumns)) {
                echo "<p style='color: green;'>✅ {$required}</p>";
            } else {
                echo "<p style='color: red;'>❌ {$required} - MISSING</p>";
            }
        }
        
        // Check if admin user exists
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM admin_users");
        $count = $stmt->fetch()['count'];
        echo "<h3>Admin Users Count: {$count}</h3>";
        
        if ($count > 0) {
            $stmt = $pdo->query("SELECT username, email, is_active FROM admin_users LIMIT 5");
            $users = $stmt->fetchAll();
            echo "<h3>Admin Users:</h3>";
            echo "<ul>";
            foreach ($users as $user) {
                echo "<li><strong>{$user['username']}</strong> - {$user['email']} " . 
                     ($user['is_active'] ? "(Active)" : "(Inactive)") . "</li>";
            }
            echo "</ul>";
        }
        
    } else {
        echo "<p style='color: red;'>❌ admin_users table does not exist</p>";
        echo "<p>You need to run the database setup script.</p>";
    }
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Error: " . $e->getMessage() . "</p>";
}

echo "<hr>";
echo "<p><a href='admin/login.php'>Go to Login Page</a></p>";
echo "<p><a href='admin/forgot-password.php'>Go to Forgot Password Page</a></p>";
?> 