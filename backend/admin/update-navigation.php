<?php
// Script to update navigation in all admin dashboard files

$files = [
    'dashboard.php',
    'index.php',
    'appointment-dashboard.php',
    'newsletter-dashboard.php',
    'spam-dashboard.php'
];

$navigationTemplate = '
                    <a href="dashboard.php" class="flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                        <i class="fas fa-tachometer-alt mr-3"></i>
                        <span>Dashboard</span>
                    </a>
                    
                    <a href="index.php" class="flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                        <i class="fas fa-envelope mr-3"></i>
                        <span>Contact Forms</span>
                    </a>
                    
                    <a href="appointment-dashboard.php" class="flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                        <i class="fas fa-calendar-check mr-3"></i>
                        <span>Appointments</span>
                    </a>
                    
                    <a href="newsletter-dashboard.php" class="flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                        <i class="fas fa-newspaper mr-3"></i>
                        <span>Newsletter</span>
                    </a>
                    
                    <a href="spam-dashboard.php" class="flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                        <i class="fas fa-shield-alt mr-3"></i>
                        <span>Spam Protection</span>
                    </a>
                    
                    <a href="settings.php" class="flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                        <i class="fas fa-cog mr-3"></i>
                        <span>Settings</span>
                    </a>
                    
                    <a href="logout.php" class="flex items-center px-4 py-3 text-red-600 rounded-xl hover:bg-red-50">
                        <i class="fas fa-sign-out-alt mr-3"></i>
                        <span>Logout</span>
                    </a>';

echo "<h2>Navigation Update Script</h2>";
echo "<p>This script will help you update navigation in all dashboard files.</p>";

foreach ($files as $file) {
    if (file_exists($file)) {
        echo "<h3>File: $file</h3>";
        echo "<p>Replace the navigation section in this file with:</p>";
        echo "<pre>" . htmlspecialchars($navigationTemplate) . "</pre>";
        echo "<hr>";
    } else {
        echo "<p>File $file not found.</p>";
    }
}

echo "<h3>Instructions:</h3>";
echo "<ol>";
echo "<li>For each file above, find the navigation section (usually in a &lt;nav&gt; tag)</li>";
echo "<li>Replace the existing navigation links with the template above</li>";
echo "<li>Make sure to highlight the current page by adding 'text-blue-600 bg-blue-50 border-l-4 border-blue-500' classes</li>";
echo "<li>Add 'font-medium' class to the current page span</li>";
echo "</ol>";

echo "<h3>Current Page Highlighting:</h3>";
echo "<p>For each file, make sure the current page link has these classes:</p>";
echo "<ul>";
echo "<li><strong>dashboard.php:</strong> Dashboard link should be highlighted</li>";
echo "<li><strong>index.php:</strong> Contact Forms link should be highlighted</li>";
echo "<li><strong>appointment-dashboard.php:</strong> Appointments link should be highlighted</li>";
echo "<li><strong>newsletter-dashboard.php:</strong> Newsletter link should be highlighted</li>";
echo "<li><strong>spam-dashboard.php:</strong> Spam Protection link should be highlighted</li>";
echo "<li><strong>settings.php:</strong> Settings link should be highlighted</li>";
echo "</ul>";
?> 