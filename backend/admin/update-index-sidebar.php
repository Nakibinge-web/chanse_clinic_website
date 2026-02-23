<?php
/**
 * Script to update index.php with sidebar
 */

// Read the current index.php file
$content = file_get_contents('index.php');

// Add sidebar styles to the head section
$sidebarStyles = '
    <style>
        .sidebar-link {
            transition: all 0.3s ease;
        }
        .sidebar-link:hover {
            transform: translateX(5px);
        }
        .sidebar-link.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
        }
        .stat-card {
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            border: 1px solid #e2e8f0;
            transition: all 0.3s ease;
        }
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            transition: all 0.3s ease;
        }
        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
        }
    </style>';

// Replace the closing head tag
$content = str_replace('</head>', $sidebarStyles . "\n</head>", $content);

// Change body class
$content = str_replace('class="bg-gray-100"', 'class="bg-gray-50"', $content);

// Replace the main container structure
$oldContainer = '<div class="min-h-screen">
        <!-- Header -->
        <header class="bg-white shadow-sm border-b">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex justify-between items-center py-4">
                    <div>
                        <h1 class="text-2xl font-bold text-gray-900">CHANSE CLINIC Admin</h1>
                        <p class="text-gray-600">Contact Form Management</p>
                    </div>
                    <div class="flex items-center space-x-4">
                        <span class="text-gray-600">
                            <i class="fas fa-envelope mr-2"></i>
                            <?php echo $unreadCount; ?> unread messages
                        </span>
                        <a href="spam-dashboard.php" class="bg-orange-600 text-white px-4 py-2 rounded-md hover:bg-orange-700 transition duration-300">
                            <i class="fas fa-shield-alt mr-2"></i>Spam Protection
                        </a>
                        <a href="?logout=1" class="bg-red-600 text-white px-4 py-2 rounded-md hover:bg-red-700 transition duration-300">
                            <i class="fas fa-sign-out-alt mr-2"></i>Logout
                        </a>
                    </div>
                </div>
            </div>
        </header>

        <!-- Main Content -->
        <main class="max-w-7xl mx-auto py-6 sm:px-6 lg:px-8">';

$newContainer = '<div class="min-h-screen flex">
        <!-- Sidebar -->
        <div id="sidebar" class="bg-white shadow-xl w-64 min-h-screen fixed lg:relative transform -translate-x-full lg:translate-x-0 transition-transform duration-300 z-30">
            <div class="p-6 border-b border-gray-200 bg-gradient-to-r from-blue-600 to-indigo-600">
                <div class="flex items-center">
                    <div class="w-12 h-12 bg-white rounded-xl flex items-center justify-center mr-3 shadow-lg">
                        <i class="fas fa-user-md text-blue-600 text-xl"></i>
                    </div>
                    <div>
                        <h1 class="text-xl font-bold text-white">CHANSE CLINIC</h1>
                        <p class="text-sm text-blue-100">Admin Panel</p>
                    </div>
                </div>
            </div>
            
            <nav class="p-4">
                <div class="space-y-2">
                    <!-- Dashboard -->
                    <a href="dashboard.php" class="sidebar-link flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                        <i class="fas fa-tachometer-alt mr-3 w-5"></i>
                        <span class="font-medium">Dashboard</span>
                    </a>
                    
                    <div class="mt-8">
                        <h3 class="text-xs font-semibold text-gray-500 uppercase tracking-wider mb-4 px-4">Management</h3>
                        
                        <!-- Contact Forms -->
                        <a href="index.php" class="sidebar-link flex items-center px-4 py-3 text-gray-700 bg-blue-50 rounded-xl border-l-4 border-blue-500">
                            <i class="fas fa-envelope mr-3 w-5"></i>
                            <span>Contact Forms</span>
                            <span class="ml-auto bg-red-100 text-red-600 text-xs px-2 py-1 rounded-full">New</span>
                        </a>
                        
                        <!-- Appointments -->
                        <a href="appointment-dashboard.php" class="sidebar-link flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                            <i class="fas fa-calendar-check mr-3 w-5"></i>
                            <span>Appointments</span>
                        </a>
                        
                        <!-- Newsletter -->
                        <a href="newsletter-dashboard.php" class="sidebar-link flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                            <i class="fas fa-newspaper mr-3 w-5"></i>
                            <span>Newsletter</span>
                        </a>
                        
                        <!-- Spam Protection -->
                        <a href="spam-dashboard.php" class="sidebar-link flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                            <i class="fas fa-shield-alt mr-3 w-5"></i>
                            <span>Spam Protection</span>
                        </a>
                    </div>
                    
                    <div class="mt-8">
                        <h3 class="text-xs font-semibold text-gray-500 uppercase tracking-wider mb-4 px-4">System</h3>
                        
                        <!-- Change Password -->
                        <button onclick="showPasswordModal()" class="sidebar-link w-full flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                            <i class="fas fa-key mr-3 w-5"></i>
                            <span>Change Password</span>
                        </button>
                        
                        <!-- Settings -->
                        <a href="settings-enhanced.php" class="sidebar-link flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
                            <i class="fas fa-cog mr-3 w-5"></i>
                            <span>Settings</span>
                        </a>
                        
                        <!-- Logout -->
                        <a href="logout.php" class="sidebar-link flex items-center px-4 py-3 text-red-600 rounded-xl hover:bg-red-50">
                            <i class="fas fa-sign-out-alt mr-3 w-5"></i>
                            <span>Logout</span>
                        </a>
                    </div>
                </div>
            </nav>
        </div>

        <!-- Main Content -->
        <div class="flex-1 lg:ml-0">
            <!-- Mobile Header -->
            <header class="bg-white shadow-sm border-b lg:hidden">
                <div class="flex items-center justify-between px-4 py-3">
                    <button onclick="toggleSidebar()" class="text-gray-600 hover:text-gray-900">
                        <i class="fas fa-bars text-xl"></i>
                    </button>
                    <div class="flex items-center">
                        <span class="text-sm text-gray-600 mr-4">
                            <i class="fas fa-clock mr-1"></i>
                            <?php echo date("M j, Y g:i A"); ?>
                        </span>
                    </div>
                </div>
            </header>

            <!-- Desktop Header -->
            <header class="bg-white shadow-sm border-b hidden lg:block">
                <div class="flex justify-between items-center px-6 py-4">
                    <div>
                        <h2 class="text-2xl font-bold text-gray-900">Contact Forms</h2>
                        <p class="text-gray-600">Welcome back, Administrator</p>
                    </div>
                    <div class="flex items-center space-x-4">
                        <span class="text-gray-600">
                            <i class="fas fa-envelope mr-2"></i>
                            <?php echo $unreadCount; ?> unread messages
                        </span>
                        <span class="text-gray-600">
                            <i class="fas fa-clock mr-2"></i>
                            <?php echo date("M j, Y g:i A"); ?>
                        </span>
                        <button onclick="showPasswordModal()" class="btn-primary text-white px-4 py-2 rounded-lg">
                            <i class="fas fa-key mr-2"></i>Change Password
                        </button>
                    </div>
                </div>
            </header>

            <!-- Main Content Area -->
            <main class="p-6">';

$content = str_replace($oldContainer, $newContainer, $content);

// Add statistics section before the contacts table
$statsSection = '
                <!-- Statistics -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                    <div class="stat-card p-6 rounded-xl">
                        <div class="flex items-center">
                            <div class="w-12 h-12 bg-blue-100 rounded-lg flex items-center justify-center mr-4">
                                <i class="fas fa-envelope text-blue-600 text-xl"></i>
                            </div>
                            <div>
                                <p class="text-sm font-medium text-gray-600">Total Contacts</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo count($contacts); ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stat-card p-6 rounded-xl">
                        <div class="flex items-center">
                            <div class="w-12 h-12 bg-red-100 rounded-lg flex items-center justify-center mr-4">
                                <i class="fas fa-envelope-open text-red-600 text-xl"></i>
                            </div>
                            <div>
                                <p class="text-sm font-medium text-gray-600">Unread Messages</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo $unreadCount; ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stat-card p-6 rounded-xl">
                        <div class="flex items-center">
                            <div class="w-12 h-12 bg-green-100 rounded-lg flex items-center justify-center mr-4">
                                <i class="fas fa-check-circle text-green-600 text-xl"></i>
                            </div>
                            <div>
                                <p class="text-sm font-medium text-gray-600">Read Messages</p>
                                <p class="text-2xl font-bold text-gray-900"><?php echo count($contacts) - $unreadCount; ?></p>
                            </div>
                        </div>
                    </div>
                </div>';

// Insert stats section before the contacts table
$contactsTableStart = '<!-- Contacts Table -->';
$content = str_replace($contactsTableStart, $statsSection . "\n\n                " . $contactsTableStart, $content);

// Close the main content and add sidebar end
$content = str_replace('        </main>
    </div>', '            </main>
        </div>
    </div>
    
    <script>
        function toggleSidebar() {
            const sidebar = document.getElementById("sidebar");
            sidebar.classList.toggle("-translate-x-full");
        }
        
        function showPasswordModal() {
            alert("Password change functionality - implement modal here");
        }
    </script>', $content);

// Write the updated content back to the file
file_put_contents('index.php', $content);

echo "Index.php has been updated with the sidebar successfully!\n";
?> 