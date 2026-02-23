<?php
/**
 * Enhanced Contact Forms Admin Panel
 * Professional admin interface to view and manage contact submissions
 */

session_start();
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login.php');
    exit();
}

// Include required files
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Contact.php';
require_once __DIR__ . '/../middleware/Security.php';
require_once __DIR__ . '/includes/password-handler.php';

// Set security headers
Security::setSecurityHeaders();

// Initialize password handler
$passwordHandler = new PasswordHandler($pdo);

// Create default admin user if not exists
$passwordHandler->createDefaultAdmin();

// Handle password change
$passwordMessage = "";
$passwordMessageType = "";
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["change_password"])) {
    $currentPassword = $_POST["current_password"] ?? "";
    $newPassword = $_POST["new_password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";
    
    if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
        $passwordMessage = "All fields are required.";
        $passwordMessageType = "error";
    } elseif ($newPassword !== $confirmPassword) {
        $passwordMessage = "New passwords do not match.";
        $passwordMessageType = "error";
    } else {
        // Validate password strength
        $strengthErrors = $passwordHandler->validatePasswordStrength($newPassword);
        if (!empty($strengthErrors)) {
            $passwordMessage = "Password requirements not met:<br>" . implode("<br>", $strengthErrors);
            $passwordMessageType = "error";
        } else {
            // Verify current password
            $adminUsername = $_SESSION['admin_username'] ?? 'admin';
            if ($passwordHandler->verifyCurrentPassword($adminUsername, $currentPassword)) {
                // Change password
                if ($passwordHandler->changePassword($adminUsername, $newPassword)) {
                    $passwordMessage = "Password changed successfully! Your new password is now active.";
                    $passwordMessageType = "success";
                } else {
                    $passwordMessage = "Failed to update password. Please try again.";
                    $passwordMessageType = "error";
                }
            } else {
                $passwordMessage = "Current password is incorrect.";
                $passwordMessageType = "error";
            }
        }
    }
}

// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: login.php');
    exit;
}

// Handle actions
$message = '';
$messageType = 'success';

if (isset($_GET['action'])) {
    $contactModel = new Contact($pdo);
    
    switch ($_GET['action']) {
        case 'mark_read':
            if (isset($_GET['id'])) {
                $contactModel->markAsRead($_GET['id']);
                $message = 'Contact marked as read';
            }
            break;
            
        case 'delete':
            if (isset($_GET['id'])) {
                $contactModel->deleteContact($_GET['id']);
                $message = 'Contact deleted successfully';
            }
            break;
    }
}

// Get contacts
$contactModel = new Contact($pdo);
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15;
$offset = ($page - 1) * $limit;

// Search and filter parameters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status = isset($_GET['status']) ? $_GET['status'] : '';

try {
    $contacts = $contactModel->getAllContacts($limit, $offset, $search, $status);
    $unreadCount = $contactModel->getUnreadCount();
    $totalCount = $contactModel->getTotalCount($search, $status);
    $totalPages = ceil($totalCount / $limit);
} catch (Exception $e) {
    $contacts = [];
    $unreadCount = 0;
    $totalCount = 0;
    $totalPages = 0;
    $error = 'Failed to load contacts: ' . $e->getMessage();
    $messageType = 'error';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Forms - Admin Panel | CHANSE CLINIC</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <style>
        .fade-in { animation: fadeIn 0.3s ease-in; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }
        .contact-row:hover { background-color: #f8fafc; }
        .status-badge { transition: all 0.2s ease; }
        .status-badge:hover { transform: scale(1.05); }
    </style>
</head>
<body class="bg-gray-50">
    <div class="min-h-screen">
        <!-- Header -->
        <header class="bg-white shadow-sm border-b border-gray-200">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex justify-between items-center py-4">
                    <div class="flex items-center space-x-4">
                        <div class="w-10 h-10 bg-blue-600 rounded-lg flex items-center justify-center">
                            <i class="fas fa-clinic-medical text-white"></i>
                        </div>
                        <div>
                            <h1 class="text-2xl font-bold text-gray-900">CHANSE CLINIC</h1>
                            <p class="text-gray-600 text-sm">Contact Form Management</p>
                        </div>
                    </div>
                    <div class="flex items-center space-x-4">
                        <div class="flex items-center space-x-2 bg-blue-50 px-3 py-2 rounded-lg">
                            <i class="fas fa-envelope text-blue-600"></i>
                            <span class="text-blue-800 font-semibold"><?php echo $unreadCount; ?> unread</span>
                        </div>
                        <a href="dashboard.php" class="bg-gray-600 text-white px-4 py-2 rounded-lg hover:bg-gray-700 transition duration-300 flex items-center">
                            <i class="fas fa-tachometer-alt mr-2"></i>Dashboard
                        </a>
                        <a href="spam-dashboard.php" class="bg-orange-600 text-white px-4 py-2 rounded-lg hover:bg-orange-700 transition duration-300 flex items-center">
                            <i class="fas fa-shield-alt mr-2"></i>Spam Protection
                        </a>
                        <a href="?logout=1" class="bg-red-600 text-white px-4 py-2 rounded-lg hover:bg-red-700 transition duration-300 flex items-center">
                            <i class="fas fa-sign-out-alt mr-2"></i>Logout
                        </a>
                    </div>
                </div>
            </div>
        </header>

        <!-- Main Content -->
        <main class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
            <!-- Messages -->
            <?php if ($message): ?>
                <div class="fade-in mb-6 p-4 rounded-lg border <?php echo $messageType === 'error' ? 'bg-red-50 border-red-200 text-red-700' : 'bg-green-50 border-green-200 text-green-700'; ?>">
                    <div class="flex items-center">
                        <i class="fas <?php echo $messageType === 'error' ? 'fa-exclamation-circle' : 'fa-check-circle'; ?> mr-2"></i>
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (isset($error)): ?>
                <div class="fade-in mb-6 p-4 rounded-lg border bg-red-50 border-red-200 text-red-700">
                    <div class="flex items-center">
                        <i class="fas fa-exclamation-circle mr-2"></i>
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Stats Cards -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-6">
                <div class="bg-white p-6 rounded-lg shadow-sm border border-gray-200">
                    <div class="flex items-center">
                        <div class="w-12 h-12 bg-blue-100 rounded-lg flex items-center justify-center">
                            <i class="fas fa-envelope text-blue-600 text-xl"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm font-medium text-gray-600">Total Contacts</p>
                            <p class="text-2xl font-bold text-gray-900"><?php echo $totalCount; ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white p-6 rounded-lg shadow-sm border border-gray-200">
                    <div class="flex items-center">
                        <div class="w-12 h-12 bg-red-100 rounded-lg flex items-center justify-center">
                            <i class="fas fa-envelope-open text-red-600 text-xl"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm font-medium text-gray-600">Unread</p>
                            <p class="text-2xl font-bold text-gray-900"><?php echo $unreadCount; ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white p-6 rounded-lg shadow-sm border border-gray-200">
                    <div class="flex items-center">
                        <div class="w-12 h-12 bg-green-100 rounded-lg flex items-center justify-center">
                            <i class="fas fa-check text-green-600 text-xl"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm font-medium text-gray-600">Read</p>
                            <p class="text-2xl font-bold text-gray-900"><?php echo $totalCount - $unreadCount; ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white p-6 rounded-lg shadow-sm border border-gray-200">
                    <div class="flex items-center">
                        <div class="w-12 h-12 bg-purple-100 rounded-lg flex items-center justify-center">
                            <i class="fas fa-calendar text-purple-600 text-xl"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm font-medium text-gray-600">Today</p>
                            <p class="text-2xl font-bold text-gray-900"><?php echo $contactModel->getTodayCount(); ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Search and Filters -->
            <div class="bg-white p-6 rounded-lg shadow-sm border border-gray-200 mb-6">
                <form method="GET" class="space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Search</label>
                            <div class="relative">
                                <i class="fas fa-search absolute left-3 top-3 text-gray-400"></i>
                                <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                                       placeholder="Search by name, email, or message..."
                                       class="w-full pl-10 pr-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                            </div>
                        </div>
                        
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                            <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="">All Status</option>
                                <option value="unread" <?php echo $status === 'unread' ? 'selected' : ''; ?>>Unread</option>
                                <option value="read" <?php echo $status === 'read' ? 'selected' : ''; ?>>Read</option>
                            </select>
                        </div>
                        
                        <div class="flex items-end">
                            <button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700 transition duration-300 flex items-center">
                                <i class="fas fa-search mr-2"></i>Search
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Contacts Table -->
            <div class="bg-white shadow-sm rounded-lg border border-gray-200 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-200">
                    <div class="flex justify-between items-center">
                        <div>
                            <h3 class="text-lg font-semibold text-gray-900">Contact Form Submissions</h3>
                            <p class="text-sm text-gray-600">Showing <?php echo count($contacts); ?> of <?php echo $totalCount; ?> contacts</p>
                        </div>
                    </div>
                </div>
                
                <?php if (empty($contacts)): ?>
                    <div class="text-center py-12">
                        <i class="fas fa-inbox text-4xl text-gray-400 mb-4"></i>
                        <p class="text-gray-500 text-lg">No contact submissions found.</p>
                        <?php if ($search || $status): ?>
                            <p class="text-gray-400 text-sm mt-2">Try adjusting your search criteria.</p>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Contact</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Message</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($contacts as $contact): ?>
                                    <tr class="contact-row <?php echo $contact['is_read'] ? '' : 'bg-blue-50'; ?>">
                                        <td class="px-6 py-4">
                                            <div class="flex items-center">
                                                <div class="flex-shrink-0 h-10 w-10">
                                                    <div class="h-10 w-10 rounded-full bg-blue-100 flex items-center justify-center">
                                                        <i class="fas fa-user text-blue-600"></i>
                                                    </div>
                                                </div>
                                                <div class="ml-4">
                                                    <div class="text-sm font-medium text-gray-900">
                                                        <?php echo htmlspecialchars($contact['first_name'] . ' ' . $contact['last_name']); ?>
                                                    </div>
                                                    <div class="text-sm text-gray-500">
                                                        <a href="mailto:<?php echo htmlspecialchars($contact['email']); ?>" class="text-blue-600 hover:text-blue-900">
                                                            <?php echo htmlspecialchars($contact['email']); ?>
                                                        </a>
                                                    </div>
                                                    <div class="text-sm text-gray-500">
                                                        <a href="tel:<?php echo htmlspecialchars($contact['phone']); ?>" class="text-blue-600 hover:text-blue-900">
                                                            <i class="fas fa-phone mr-1"></i><?php echo htmlspecialchars($contact['phone']); ?>
                                                        </a>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="text-sm text-gray-900 max-w-xs">
                                                <div class="font-medium mb-1">Message:</div>
                                                <div class="text-gray-600 line-clamp-3" title="<?php echo htmlspecialchars($contact['message']); ?>">
                                                    <?php echo htmlspecialchars(substr($contact['message'], 0, 150)); ?>
                                                    <?php if (strlen($contact['message']) > 150): ?>...<?php endif; ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="text-sm text-gray-900">
                                                <div class="font-medium"><?php echo date('M j, Y', strtotime($contact['created_at'])); ?></div>
                                                <div class="text-gray-500"><?php echo date('g:i A', strtotime($contact['created_at'])); ?></div>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <?php if ($contact['is_read']): ?>
                                                <span class="status-badge inline-flex items-center px-3 py-1 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                                    <i class="fas fa-check mr-1"></i>Read
                                                </span>
                                            <?php else: ?>
                                                <span class="status-badge inline-flex items-center px-3 py-1 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                                    <i class="fas fa-envelope mr-1"></i>Unread
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                            <div class="flex space-x-2">
                                                <?php if (!$contact['is_read']): ?>
                                                    <a href="?action=mark_read&id=<?php echo $contact['id']; ?>" 
                                                       class="text-blue-600 hover:text-blue-900 p-1 rounded hover:bg-blue-50" 
                                                       title="Mark as read">
                                                        <i class="fas fa-check"></i>
                                                    </a>
                                                <?php endif; ?>
                                                
                                                <a href="mailto:<?php echo htmlspecialchars($contact['email']); ?>" 
                                                   class="text-green-600 hover:text-green-900 p-1 rounded hover:bg-green-50" 
                                                   title="Reply via email">
                                                    <i class="fas fa-reply"></i>
                                                </a>
                                                
                                                <a href="?action=delete&id=<?php echo $contact['id']; ?>" 
                                                   class="text-red-600 hover:text-red-900 p-1 rounded hover:bg-red-50" 
                                                   onclick="return confirm('Are you sure you want to delete this contact?')" 
                                                   title="Delete">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Pagination -->
                    <?php if ($totalPages > 1): ?>
                        <div class="bg-white px-6 py-3 border-t border-gray-200">
                            <div class="flex items-center justify-between">
                                <div class="text-sm text-gray-700">
                                    Showing page <?php echo $page; ?> of <?php echo $totalPages; ?>
                                </div>
                                <div class="flex space-x-2">
                                    <?php if ($page > 1): ?>
                                        <a href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status); ?>" 
                                           class="px-3 py-2 text-sm text-gray-500 bg-white border border-gray-300 rounded-md hover:bg-gray-50">
                                            Previous
                                        </a>
                                    <?php endif; ?>
                                    
                                    <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                        <a href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status); ?>" 
                                           class="px-3 py-2 text-sm <?php echo $i === $page ? 'bg-blue-600 text-white' : 'text-gray-500 bg-white border border-gray-300 hover:bg-gray-50'; ?> rounded-md">
                                            <?php echo $i; ?>
                                        </a>
                                    <?php endfor; ?>
                                    
                                    <?php if ($page < $totalPages): ?>
                                        <a href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status); ?>" 
                                           class="px-3 py-2 text-sm text-gray-500 bg-white border border-gray-300 rounded-md hover:bg-gray-50">
                                            Next
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script>
        // Auto-hide messages after 5 seconds
        setTimeout(function() {
            const messages = document.querySelectorAll('.fade-in');
            messages.forEach(message => {
                message.style.opacity = '0';
                message.style.transform = 'translateY(-10px)';
                setTimeout(() => message.remove(), 300);
            });
        }, 5000);
    </script>
</body>
</html> 