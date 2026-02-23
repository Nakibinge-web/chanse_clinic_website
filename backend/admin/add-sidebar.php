<?php
/**
 * Script to add sidebar to all dashboard files
 */

$dashboardFiles = [
    'newsletter-dashboard.php',
    'spam-dashboard.php',
    'settings-enhanced.php',
    'contact-forms-enhanced.php'
];

$sidebarCode = '
    <div class="min-h-screen flex">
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
                        <a href="index.php" class="sidebar-link flex items-center px-4 py-3 text-gray-600 rounded-xl hover:bg-gray-50">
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
                        <h2 class="text-2xl font-bold text-gray-900">Dashboard</h2>
                        <p class="text-gray-600">Welcome back, Administrator</p>
                    </div>
                    <div class="flex items-center space-x-4">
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

$sidebarEnd = '
            </main>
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
    </script>';

foreach ($dashboardFiles as $file) {
    if (file_exists($file)) {
        echo "Processing: $file\n";
        
        // Read the file
        $content = file_get_contents($file);
        
        // Check if sidebar already exists
        if (strpos($content, 'min-h-screen flex') !== false) {
            echo "  - Sidebar already exists, skipping...\n";
            continue;
        }
        
        // Replace body tag
        $content = preg_replace('/<body[^>]*>/', '<body class="bg-gray-50">', $content);
        
        // Find the main content area and wrap it
        if (strpos($content, '<div class="container">') !== false) {
            $content = str_replace('<div class="container">', $sidebarCode, $content);
            $content = str_replace('</div>', '</div>' . $sidebarEnd, $content);
        } elseif (strpos($content, '<div class="min-h-screen">') !== false) {
            $content = str_replace('<div class="min-h-screen">', $sidebarCode, $content);
            $content = str_replace('</div>', '</div>' . $sidebarEnd, $content);
        }
        
        // Add sidebar styles if not present
        if (strpos($content, '.sidebar-link') === false) {
            $sidebarStyles = '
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
        }';
            
            $content = str_replace('</style>', $sidebarStyles . "\n    </style>", $content);
        }
        
        // Write back to file
        file_put_contents($file, $content);
        echo "  - Updated successfully!\n";
    } else {
        echo "File not found: $file\n";
    }
}

echo "\nSidebar addition completed!\n";
?> 