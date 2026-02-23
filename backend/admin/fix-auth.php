<?php
// Script to fix authentication in admin dashboard files

// Fix appointment dashboard
$appointmentFile = 'appointment-dashboard.php';
$appointmentContent = file_get_contents($appointmentFile);

// Remove admin_key authentication and add session-based auth
$newAuth = "<?php
session_start();
if (!isset(\$_SESSION['admin_logged_in']) || \$_SESSION['admin_logged_in'] !== true) {
    header('Location: login.php');
    exit();
}
";

// Find the first PHP tag and replace with new auth
$appointmentContent = preg_replace('/^<\?php\s*/', $newAuth, $appointmentContent);

// Remove any admin_key checks
$appointmentContent = preg_replace('/if\s*\(\s*!\s*isset\s*\(\$_GET\[\'admin_key\'\]\)\s*\)\s*\{[^}]*\}/s', '', $appointmentContent);
$appointmentContent = preg_replace('/die\s*\(\s*[\'"]Access denied[^)]*\)\s*;/', '', $appointmentContent);

file_put_contents($appointmentFile, $appointmentContent);

// Fix newsletter dashboard
$newsletterFile = 'newsletter-dashboard.php';
$newsletterContent = file_get_contents($newsletterFile);

// Remove admin_key authentication and add session-based auth
$newsletterContent = preg_replace('/^<\?php\s*/', $newAuth, $newsletterContent);

// Remove any admin_key checks
$newsletterContent = preg_replace('/if\s*\(\s*!\s*isset\s*\(\$_GET\[\'admin_key\'\]\)\s*\)\s*\{[^}]*\}/s', '', $newsletterContent);
$newsletterContent = preg_replace('/die\s*\(\s*[\'"]Unauthorized access[^)]*\)\s*;/', '', $newsletterContent);

file_put_contents($newsletterFile, $newsletterContent);

echo "Authentication fixed for appointment and newsletter dashboards!";
?> 