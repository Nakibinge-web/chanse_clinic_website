<?php
session_start();
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login.php');
    exit();
}

require_once __DIR__ . '/../config/database.php';

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    die('Database connection failed: ' . $e->getMessage());
}

// Get recent campaigns
$campaigns = [];
try {
    $stmt = $pdo->query("SELECT * FROM newsletter_campaigns ORDER BY created_at DESC LIMIT 10");
    $campaigns = $stmt->fetchAll();
} catch (Exception $e) {
    $campaigns = [];
}

// Get recent email logs
$emailLogs = [];
try {
    $stmt = $pdo->query("SELECT * FROM newsletter_email_logs ORDER BY sent_at DESC LIMIT 20");
    $emailLogs = $stmt->fetchAll();
} catch (Exception $e) {
    $emailLogs = [];
}

// Get failed emails
$failedEmails = [];
try {
    $stmt = $pdo->query("SELECT * FROM newsletter_email_logs WHERE status = 'failed' ORDER BY sent_at DESC LIMIT 10");
    $failedEmails = $stmt->fetchAll();
} catch (Exception $e) {
    $failedEmails = [];
}

// Check SendGrid configuration
$sendgridConfig = null;
try {
    if (file_exists(__DIR__ . '/../config/email-sendgrid.php')) {
        require_once __DIR__ . '/../config/email-sendgrid.php';
        $sendgridConfig = [
            'api_key' => defined('SENDGRID_API_KEY') ? (strlen(SENDGRID_API_KEY) > 0 ? 'Set' : 'Empty') : 'Not defined',
            'from_email' => defined('SENDGRID_FROM_EMAIL') ? SENDGRID_FROM_EMAIL : 'Not defined',
            'from_name' => defined('SENDGRID_FROM_NAME') ? SENDGRID_FROM_NAME : 'Not defined'
        ];
    }
} catch (Exception $e) {
    $sendgridConfig = ['error' => $e->getMessage()];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Newsletter Diagnostic - CHANSE CLINIC</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body class="bg-gray-50">
    <div class="min-h-screen p-6">
        <div class="max-w-7xl mx-auto">
            <!-- Header -->
            <div class="bg-white rounded-xl shadow-sm p-6 mb-6">
                <div class="flex items-center justify-between">
                    <div>
                        <h1 class="text-3xl font-bold text-gray-900">📊 Newsletter Diagnostic</h1>
                        <p class="text-gray-600">Diagnosing newsletter campaign issues</p>
                    </div>
                    <div class="flex space-x-4">
                        <a href="newsletter-dashboard.php" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700">
                            <i class="fas fa-arrow-left mr-2"></i>Back to Dashboard
                        </a>
                    </div>
                </div>
            </div>

            <!-- SendGrid Configuration -->
            <div class="bg-white rounded-xl shadow-sm p-6 mb-6">
                <h2 class="text-2xl font-bold text-gray-900 mb-4">🔧 SendGrid Configuration</h2>
                <?php if ($sendgridConfig): ?>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div class="p-4 border rounded-lg">
                            <div class="font-semibold text-gray-700">API Key</div>
                            <div class="text-sm <?php echo $sendgridConfig['api_key'] === 'Set' ? 'text-green-600' : 'text-red-600'; ?>">
                                <?php echo $sendgridConfig['api_key']; ?>
                            </div>
                        </div>
                        <div class="p-4 border rounded-lg">
                            <div class="font-semibold text-gray-700">From Email</div>
                            <div class="text-sm <?php echo $sendgridConfig['from_email'] !== 'Not defined' ? 'text-green-600' : 'text-red-600'; ?>">
                                <?php echo htmlspecialchars($sendgridConfig['from_email']); ?>
                            </div>
                        </div>
                        <div class="p-4 border rounded-lg">
                            <div class="font-semibold text-gray-700">From Name</div>
                            <div class="text-sm <?php echo $sendgridConfig['from_name'] !== 'Not defined' ? 'text-green-600' : 'text-red-600'; ?>">
                                <?php echo htmlspecialchars($sendgridConfig['from_name']); ?>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="p-4 bg-red-50 border border-red-200 rounded-lg">
                        <div class="text-red-800">
                            <i class="fas fa-exclamation-triangle mr-2"></i>
                            SendGrid configuration file not found or has errors.
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Recent Campaigns -->
            <div class="bg-white rounded-xl shadow-sm p-6 mb-6">
                <h2 class="text-2xl font-bold text-gray-900 mb-4">📨 Recent Campaigns</h2>
                <?php if (empty($campaigns)): ?>
                    <p class="text-gray-600">No campaigns found.</p>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Title</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Sent</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Failed</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Created</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($campaigns as $campaign): ?>
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                            <?php echo htmlspecialchars($campaign['title']); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full 
                                                <?php 
                                                switch($campaign['status']) {
                                                    case 'sent': echo 'bg-green-100 text-green-800'; break;
                                                    case 'sending': echo 'bg-yellow-100 text-yellow-800'; break;
                                                    case 'failed': echo 'bg-red-100 text-red-800'; break;
                                                    default: echo 'bg-gray-100 text-gray-800';
                                                }
                                                ?>">
                                                <?php echo ucfirst($campaign['status']); ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            <?php echo $campaign['sent_count'] ?? 0; ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            <?php echo $campaign['failed_count'] ?? 0; ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?php echo date('M j, Y g:i A', strtotime($campaign['created_at'])); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Failed Emails -->
            <div class="bg-white rounded-xl shadow-sm p-6 mb-6">
                <h2 class="text-2xl font-bold text-gray-900 mb-4">❌ Failed Emails</h2>
                <?php if (empty($failedEmails)): ?>
                    <p class="text-gray-600">No failed emails found.</p>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Email</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Campaign ID</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Error Message</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Sent At</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($failedEmails as $email): ?>
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                            <?php echo htmlspecialchars($email['email']); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            <?php echo $email['campaign_id']; ?>
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-900">
                                            <div class="max-w-md">
                                                <?php echo htmlspecialchars($email['error_message'] ?? 'No error message'); ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?php echo date('M j, Y g:i A', strtotime($email['sent_at'])); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Recent Email Logs -->
            <div class="bg-white rounded-xl shadow-sm p-6">
                <h2 class="text-2xl font-bold text-gray-900 mb-4">📋 Recent Email Logs</h2>
                <?php if (empty($emailLogs)): ?>
                    <p class="text-gray-600">No email logs found.</p>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Email</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Campaign ID</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Sent At</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($emailLogs as $log): ?>
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                            <?php echo htmlspecialchars($log['email']); ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full 
                                                <?php echo $log['status'] === 'sent' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                                <?php echo ucfirst($log['status']); ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            <?php echo $log['campaign_id']; ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?php echo date('M j, Y g:i A', strtotime($log['sent_at'])); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html> 