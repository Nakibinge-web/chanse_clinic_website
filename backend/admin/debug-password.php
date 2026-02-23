<?php
session_start();

// Include required files
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/includes/role-manager.php';

$roleManager = new RoleManager($pdo);

echo "<h2>Password Debug Information</h2>";
echo "<pre>";

echo "Session Data:\n";
print_r($_SESSION);

echo "\n\nUser ID from session: " . ($_SESSION['admin_id'] ?? 'NOT SET') . "\n";
echo "Username from session: " . ($_SESSION['admin_username'] ?? 'NOT SET') . "\n";

// Check if user exists in admin_users table
$userId = $_SESSION['admin_id'] ?? 0;
if ($userId > 0) {
    $stmt = $pdo->prepare("SELECT id, username, password_hash FROM admin_users WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    
    echo "\n\nUser from admin_users table:\n";
    if ($user) {
        print_r($user);
        echo "\nPassword hash exists: " . (!empty($user['password_hash']) ? 'YES' : 'NO') . "\n";
        echo "Password hash length: " . strlen($user['password_hash']) . "\n";
    } else {
        echo "User not found in admin_users table\n";
    }
} else {
    echo "\n\nNo valid user ID in session\n";
}

// Check if there are any users in the admin_users table
echo "\n\nAll users in admin_users table:\n";
$stmt = $pdo->query("SELECT id, username, role FROM admin_users");
$allUsers = $stmt->fetchAll();
if ($allUsers) {
    foreach ($allUsers as $user) {
        echo "ID: {$user['id']}, Username: {$user['username']}, Role: {$user['role']}\n";
    }
} else {
    echo "No users found in admin_users table\n";
}

echo "</pre>";
?> 