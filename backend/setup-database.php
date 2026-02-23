<?php
// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h1>Database Setup for CHANSE CLINIC</h1>";

// CONFIGURE YOUR MYSQL PASSWORD HERE
$mysql_password = 'alitrici'; // CHANGE THIS TO YOUR ACTUAL MYSQL PASSWORD

// Step 1: Test connection without database
echo "<h2>Step 1: Testing MySQL Connection</h2>";

try {
    $pdo = new PDO(
        "mysql:host=localhost;charset=utf8mb4",
        "root",
        "alitrici",
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]
    );
    echo "✅ MySQL connection successful!<br>";
} catch (PDOException $e) {
    echo "❌ MySQL connection failed: " . $e->getMessage() . "<br>";
    echo "<br><strong>Please check:</strong><br>";
    echo "1. Make sure MySQL is running in XAMPP Control Panel<br>";
    echo "2. Update the \$mysql_password variable in this file<br>";
    echo "3. Common passwords: 'root', 'xampp', 'admin', 'password'<br>";
    exit;
}

// Step 2: Create database
echo "<h2>Step 2: Creating Database</h2>";

try {
    $pdo->exec("CREATE DATABASE IF NOT EXISTS chanse_clinic CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    echo "✅ Database 'chanse_clinic' created successfully!<br>";
} catch (PDOException $e) {
    echo "❌ Failed to create database: " . $e->getMessage() . "<br>";
    exit;
}

// Step 3: Connect to the database
echo "<h2>Step 3: Connecting to Database</h2>";

try {
    $pdo = new PDO(
        "mysql:host=localhost;dbname=chanse_clinic;charset=utf8mb4",
        "root",
        "alitrici",
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
        ]
    );
    echo "✅ Connected to database successfully!<br>";
} catch (PDOException $e) {
    echo "❌ Failed to connect to database: " . $e->getMessage() . "<br>";
    exit;
}

// Step 4: Create tables
echo "<h2>Step 4: Creating Tables</h2>";

$sql = file_get_contents(__DIR__ . '/setup/database.sql');

// Split SQL into individual statements
$statements = array_filter(array_map('trim', explode(';', $sql)));

foreach ($statements as $statement) {
    if (!empty($statement) && !preg_match('/^(--|#|\/\*)/', $statement)) {
        try {
            $pdo->exec($statement);
            echo "✅ Executed SQL statement<br>";
        } catch (PDOException $e) {
            echo "⚠️ SQL statement failed (might already exist): " . $e->getMessage() . "<br>";
        }
    }
}

// Step 5: Verify tables
echo "<h2>Step 5: Verifying Tables</h2>";

$tables = ['contacts', 'admin_users', 'system_settings'];

foreach ($tables as $table) {
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE '$table'");
        if ($stmt->rowCount() > 0) {
            echo "✅ Table '$table' exists<br>";
        } else {
            echo "❌ Table '$table' missing<br>";
        }
    } catch (PDOException $e) {
        echo "❌ Error checking table '$table': " . $e->getMessage() . "<br>";
    }
}

echo "<h2>Setup Complete!</h2>";
echo "<p>Your database is now ready. You can:</p>";
echo "<ul>";
echo "<li><a href='../test.php'>Test the backend</a></li>";
echo "<li><a href='../admin/'>Access admin panel</a></li>";
echo "<li><a href='../../contact.html'>Test contact form</a></li>";
echo "</ul>";
?> 