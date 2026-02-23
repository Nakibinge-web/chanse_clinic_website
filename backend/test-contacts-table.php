<?php
/**
 * Test Contacts Table Structure and Data
 * Verifies that contact form submissions are saved to the correct table
 */

require_once __DIR__ . '/config/database.php';

echo "<h2>Contacts Table Test</h2>";

try {
    // Check if contacts table exists
    $stmt = $pdo->query("SHOW TABLES LIKE 'contacts'");
    $tableExists = $stmt->rowCount() > 0;
    
    if (!$tableExists) {
        echo "<p style=\"color: red;\"> Contacts table does not exist!</p>";
        echo "<p>Creating contacts table...</p>";
        
        // Create contacts table
        $createTable = "
        CREATE TABLE IF NOT EXISTS `contacts` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `first_name` varchar(100) NOT NULL,
            `last_name` varchar(100) NOT NULL,
            `email` varchar(255) NOT NULL,
            `phone` varchar(50) NOT NULL,
            `message` text NOT NULL,
            `ip_address` varchar(45) DEFAULT NULL,
            `user_agent` text DEFAULT NULL,
            `is_read` tinyint(1) DEFAULT 0,
            `read_at` timestamp NULL DEFAULT NULL,
            `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_email` (`email`),
            KEY `idx_created_at` (`created_at`),
            KEY `idx_is_read` (`is_read`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ";
        
        $pdo->exec($createTable);
        echo "<p style=\"color: green;\"> Contacts table created successfully!</p>";
    } else {
        echo "<p style=\"color: green;\"> Contacts table exists!</p>";
    }
    
    // Show table structure
    echo "<h3>Table Structure</h3>";
    $stmt = $pdo->query("DESCRIBE contacts");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<table border=\"1\" style=\"border-collapse: collapse; width: 100%;\">";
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
    
    // Show recent contacts
    echo "<h3>Recent Contact Submissions</h3>";
    $stmt = $pdo->query("SELECT id, first_name, last_name, email, phone, LEFT(message, 50) as message_preview, created_at, is_read FROM contacts ORDER BY created_at DESC LIMIT 10");
    $contacts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($contacts)) {
        echo "<p style=\"color: orange;\">No contact submissions found in the database.</p>";
        echo "<p>Submit a contact form to see data here.</p>";
    } else {
        echo "<table border=\"1\" style=\"border-collapse: collapse; width: 100%;\">";
        echo "<tr><th>ID</th><th>Name</th><th>Email</th><th>Phone</th><th>Message Preview</th><th>Date</th><th>Read</th></tr>";
        foreach ($contacts as $contact) {
            $fullName = $contact['first_name'] . ' ' . $contact['last_name'];
            $readStatus = $contact['is_read'] ? ' Read' : ' Unread';
            echo "<tr>";
            echo "<td>{$contact['id']}</td>";
            echo "<td>{$fullName}</td>";
            echo "<td>{$contact['email']}</td>";
            echo "<td>{$contact['phone']}</td>";
            echo "<td>" . htmlspecialchars($contact['message_preview']) . "...</td>";
            echo "<td>{$contact['created_at']}</td>";
            echo "<td>{$readStatus}</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    
    // Show statistics
    echo "<h3>Statistics</h3>";
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM contacts");
    $total = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as unread FROM contacts WHERE is_read = 0");
    $unread = $stmt->fetch()['unread'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as today FROM contacts WHERE DATE(created_at) = CURDATE()");
    $today = $stmt->fetch()['today'];
    
    echo "<ul>";
    echo "<li><strong>Total Contacts:</strong> {$total}</li>";
    echo "<li><strong>Unread Contacts:</strong> {$unread}</li>";
    echo "<li><strong>Today's Submissions:</strong> {$today}</li>";
    echo "</ul>";
    
    echo "<h3>Summary</h3>";
    if ($tableExists) {
        echo "<p style=\"color: green;\"> Contacts table is properly configured!</p>";
        echo "<p>Contact form submissions will now appear in the admin dashboard.</p>";
        echo "<p>You can view and manage contacts at: <a href=\"admin/index.php\">Admin Dashboard</a></p>";
    } else {
        echo "<p style=\"color: orange;\"> Contacts table was just created. Test the contact form to verify it's working.</p>";
    }
    
} catch (Exception $e) {
    echo "<p style=\"color: red;\"> Error: " . htmlspecialchars($e->getMessage()) . "</p>";
}

echo "<hr>";
echo "<p><a href=\"../contact.html\"> Back to Contact Form</a></p>";
echo "<p><a href=\"admin/index.php\"> Go to Admin Dashboard</a></p>";
?>
