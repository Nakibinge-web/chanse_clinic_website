<?php
session_start();
session_destroy();

// Clear session cookies
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time() - 3600, '/');
}

echo "<h2>Sessions Cleared!</h2>";
echo "<p>All admin sessions have been cleared. You can now login fresh.</p>";
echo "<a href='login.php' style='background: #667eea; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Go to Login</a>";
?> 