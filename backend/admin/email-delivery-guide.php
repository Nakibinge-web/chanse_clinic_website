<?php
session_start();
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login.php');
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Delivery Guide - CHANSE CLINIC</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body class="bg-gray-50">
    <div class="min-h-screen p-6">
        <div class="max-w-4xl mx-auto">
            <div class="bg-white rounded-xl shadow-sm p-6">
                <h1 class="text-2xl font-bold text-gray-900 mb-6">⏱️ Email Delivery Times Guide</h1>
                
                <div class="mb-6 p-4 bg-blue-50 border border-blue-200 rounded-lg">
                    <h2 class="font-semibold text-blue-900 mb-2">📧 Why Emails Take Time to Deliver</h2>
                    <p class="text-sm text-blue-800">Understanding email delivery delays and how to optimize them.</p>
                </div>
                
                <div class="space-y-6">
                    <!-- Delivery Timeline -->
                    <div class="border border-gray-200 rounded-lg p-6">
                        <h3 class="text-lg font-semibold text-gray-900 mb-4">🕐 Typical Delivery Timeline</h3>
                        <div class="space-y-3">
                            <div class="flex items-center space-x-4">
                                <div class="w-8 h-8 bg-green-500 rounded-full flex items-center justify-center text-white text-sm font-bold">1</div>
                                <div class="flex-1">
                                    <p class="font-medium text-gray-900">SendGrid Processing</p>
                                    <p class="text-sm text-gray-600">1-3 minutes</p>
                                </div>
                            </div>
                            <div class="flex items-center space-x-4">
                                <div class="w-8 h-8 bg-blue-500 rounded-full flex items-center justify-center text-white text-sm font-bold">2</div>
                                <div class="flex-1">
                                    <p class="font-medium text-gray-900">Recipient Server Processing</p>
                                    <p class="text-sm text-gray-600">1-5 minutes</p>
                                </div>
                            </div>
                            <div class="flex items-center space-x-4">
                                <div class="w-8 h-8 bg-purple-500 rounded-full flex items-center justify-center text-white text-sm font-bold">3</div>
                                <div class="flex-1">
                                    <p class="font-medium text-gray-900">Email App Delivery</p>
                                    <p class="text-sm text-gray-600">1-2 minutes</p>
                                </div>
                            </div>
                        </div>
                        <div class="mt-4 p-3 bg-yellow-50 rounded-lg">
                            <p class="text-sm text-yellow-800"><strong>Total Time:</strong> 3-10 minutes (normal)</p>
                        </div>
                    </div>
                    
                    <!-- Factors Affecting Delivery -->
                    <div class="border border-gray-200 rounded-lg p-6">
                        <h3 class="text-lg font-semibold text-gray-900 mb-4">🔍 Factors Affecting Delivery Speed</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="bg-red-50 p-4 rounded-lg">
                                <h4 class="font-semibold text-red-900 mb-2">Slower Delivery</h4>
                                <ul class="text-sm text-red-800 space-y-1">
                                    <li>• New sender domain</li>
                                    <li>• High spam score</li>
                                    <li>• Recipient server busy</li>
                                    <li>• Network congestion</li>
                                    <li>• Email provider filtering</li>
                                </ul>
                            </div>
                            <div class="bg-green-50 p-4 rounded-lg">
                                <h4 class="font-semibold text-green-900 mb-2">Faster Delivery</h4>
                                <ul class="text-sm text-green-800 space-y-1">
                                    <li>• Verified sender domain</li>
                                    <li>• Low spam score</li>
                                    <li>• Good sender reputation</li>
                                    <li>• Clean email content</li>
                                    <li>• Established relationship</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Optimization Tips -->
                    <div class="border border-gray-200 rounded-lg p-6">
                        <h3 class="text-lg font-semibold text-gray-900 mb-4">🚀 Optimization Tips</h3>
                        <div class="space-y-4">
                            <div class="bg-blue-50 p-4 rounded-lg">
                                <h4 class="font-semibold text-blue-900 mb-2">✅ What We've Done</h4>
                                <ul class="text-sm text-blue-800 space-y-1">
                                    <li>• Added high priority headers</li>
                                    <li>• Optimized SendGrid settings</li>
                                    <li>• Enabled tracking for better delivery</li>
                                    <li>• Configured proper email structure</li>
                                </ul>
                            </div>
                            <div class="bg-green-50 p-4 rounded-lg">
                                <h4 class="font-semibold text-green-900 mb-2">📈 Future Improvements</h4>
                                <ul class="text-sm text-green-800 space-y-1">
                                    <li>• Build sender reputation over time</li>
                                    <li>• Use consistent sending patterns</li>
                                    <li>• Monitor delivery rates</li>
                                    <li>• Keep email content clean</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Monitoring -->
                    <div class="border border-gray-200 rounded-lg p-6">
                        <h3 class="text-lg font-semibold text-gray-900 mb-4">📊 Monitor Delivery Status</h3>
                        <div class="space-y-3">
                            <div class="bg-gray-50 p-4 rounded-lg">
                                <h4 class="font-semibold text-gray-900 mb-2">SendGrid Activity Dashboard</h4>
                                <p class="text-sm text-gray-700 mb-2">Track your email delivery in real-time:</p>
                                <a href="https://app.sendgrid.com/email_activity" target="_blank" class="text-blue-600 underline text-sm">
                                    https://app.sendgrid.com/email_activity
                                </a>
                            </div>
                            <div class="bg-gray-50 p-4 rounded-lg">
                                <h4 class="font-semibold text-gray-900 mb-2">Delivery Status Meanings</h4>
                                <ul class="text-sm text-gray-700 space-y-1">
                                    <li><strong>Processing:</strong> Email is being sent (1-3 min)</li>
                                    <li><strong>Delivered:</strong> Email reached recipient server</li>
                                    <li><strong>Bounced:</strong> Email address is invalid</li>
                                    <li><strong>Dropped:</strong> Email was blocked by filters</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Best Practices -->
                    <div class="border border-gray-200 rounded-lg p-6">
                        <h3 class="text-lg font-semibold text-gray-900 mb-4">💡 Best Practices</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <h4 class="font-semibold text-gray-900 mb-2">Do's</h4>
                                <ul class="text-sm text-gray-700 space-y-1">
                                    <li>✅ Send at consistent times</li>
                                    <li>✅ Use clear subject lines</li>
                                    <li>✅ Include unsubscribe links</li>
                                    <li>✅ Keep content relevant</li>
                                    <li>✅ Monitor delivery rates</li>
                                </ul>
                            </div>
                            <div>
                                <h4 class="font-semibold text-gray-900 mb-2">Don'ts</h4>
                                <ul class="text-sm text-gray-700 space-y-1">
                                    <li>❌ Use spam trigger words</li>
                                    <li>❌ Send too frequently</li>
                                    <li>❌ Use all caps subject lines</li>
                                    <li>❌ Send to invalid addresses</li>
                                    <li>❌ Ignore bounce reports</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="mt-6 flex space-x-4">
                    <a href="sendgrid-setup-guide.php" class="bg-orange-600 text-white px-6 py-2 rounded-lg hover:bg-orange-700">
                        <i class="fas fa-cog mr-2"></i>Setup Guide
                    </a>
                    <a href="dashboard.php" class="bg-gray-600 text-white px-6 py-2 rounded-lg hover:bg-gray-700">
                        <i class="fas fa-tachometer-alt mr-2"></i>Dashboard
                    </a>
                </div>
            </div>
        </div>
    </div>
</body>
</html> 