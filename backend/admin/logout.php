<?php
session_start();

// Clear all session data
session_destroy();

// Log logout
$log_entry = date('Y-m-d H:i:s') . " - Admin logout\n";
file_put_contents('../logs/admin_access.log', $log_entry, FILE_APPEND | LOCK_EX);

// Redirect to login page
header('Location: login.php');
exit();
?> 