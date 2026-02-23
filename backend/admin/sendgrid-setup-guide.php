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
    <title>SendGrid Setup Guide - CHANSE CLINIC</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body class="bg-gray-50">
    <div class="min-h-screen p-6">
        <div class="max-w-4xl mx-auto">
            <div class="bg-white rounded-xl shadow-sm p-6">
                <h1 class="text-2xl font-bold text-gray-900 mb-6">📧 SendGrid Setup Guide</h1>
                
                <div class="mb-6 p-4 bg-yellow-50 border border-yellow-200 rounded-lg">
                    <h2 class="font-semibold text-yellow-900 mb-2">⚠️ Email Not Received?</h2>
                    <p class="text-sm text-yellow-800">If you're not receiving emails, follow these steps to fix the issue.</p>
                </div>
                
                <div class="space-y-6">
                    <!-- Step 1 -->
                    <div class="border border-gray-200 rounded-lg p-6">
                        <h3 class="text-lg font-semibold text-gray-900 mb-4">Step 1: Check Spam/Junk Folder</h3>
                        <p class="text-gray-600 mb-4">SendGrid emails often go to spam initially. Check your spam/junk folder on your phone.</p>
                        <div class="bg-blue-50 p-4 rounded-lg">
                            <p class="text-sm text-blue-800"><strong>Tip:</strong> If you find the email in spam, mark it as "Not Spam" to help future emails reach your inbox.</p>
                        </div>
                    </div>
                    
                    <!-- Step 2 -->
                    <div class="border border-gray-200 rounded-lg p-6">
                        <h3 class="text-lg font-semibold text-gray-900 mb-4">Step 2: Verify Your Sender Email</h3>
                        <p class="text-gray-600 mb-4">You must verify your sender email in SendGrid for emails to be delivered properly.</p>
                        
                        <div class="bg-green-50 p-4 rounded-lg mb-4">
                            <h4 class="font-semibold text-green-900 mb-2">How to Verify Your Sender:</h4>
                            <ol class="text-sm text-green-800 space-y-2">
                                <li>1. Go to <a href="https://app.sendgrid.com" target="_blank" class="text-blue-600 underline">SendGrid Dashboard</a></li>
                                <li>2. Click <strong>Settings</strong> → <strong>Sender Authentication</strong></li>
                                <li>3. Click <strong>"Verify a Single Sender"</strong></li>
                                <li>4. Fill in the form with your details:</li>
                                <ul class="ml-4 mt-2 space-y-1">
                                    <li>• <strong>From Name:</strong> CHANSE CLINIC</li>
                                    <li>• <strong>From Email Address:</strong> donalihimself@gmail.com</li>
                                    <li>• <strong>Reply To:</strong> alidonalihimself2003@gmail.com</li>
                                    <li>• <strong>Company Name:</strong> CHANSE PHYSICIAN & CHILDREN'S CLINIC</li>
                                    <li>• <strong>Address:</strong> 123 Medical Center Dr, Healthcare City, HC 12345</li>
                                    <li>• <strong>City:</strong> Healthcare City</li>
                                    <li>• <strong>Country:</strong> Your Country</li>
                                </ul>
                                <li>5. Click <strong>"Create"</strong></li>
                                <li>6. Check your email (donalihimself@gmail.com) for verification link</li>
                                <li>7. Click the verification link in the email</li>
                            </ol>
                        </div>
                    </div>
                    
                    <!-- Step 3 -->
                    <div class="border border-gray-200 rounded-lg p-6">
                        <h3 class="text-lg font-semibold text-gray-900 mb-4">Step 3: Test Again</h3>
                        <p class="text-gray-600 mb-4">After verifying your sender, test the email system again.</p>
                        <div class="flex space-x-4">
                            <a href="newsletter-dashboard.php" class="bg-green-600 text-white px-6 py-2 rounded-lg hover:bg-green-700">
                                <i class="fas fa-newspaper mr-2"></i>Newsletter Dashboard
                            </a>
                        </div>
                    </div>
                    
                    <!-- Troubleshooting -->
                    <div class="border border-gray-200 rounded-lg p-6">
                        <h3 class="text-lg font-semibold text-gray-900 mb-4">Troubleshooting</h3>
                        <div class="space-y-3">
                            <div class="bg-red-50 p-4 rounded-lg">
                                <h4 class="font-semibold text-red-900 mb-2">Still Not Receiving Emails?</h4>
                                <ul class="text-sm text-red-800 space-y-1">
                                    <li>• Check if your email address is correct</li>
                                    <li>• Try sending to a different email address</li>
                                    <li>• Wait 5-10 minutes (email delivery can be delayed)</li>
                                    <li>• Check SendGrid dashboard for delivery status</li>
                                </ul>
                            </div>
                            
                            <div class="bg-blue-50 p-4 rounded-lg">
                                <h4 class="font-semibold text-blue-900 mb-2">SendGrid Dashboard</h4>
                                <p class="text-sm text-blue-800 mb-2">Check your SendGrid dashboard for email delivery status:</p>
                                <a href="https://app.sendgrid.com/email_activity" target="_blank" class="text-blue-600 underline text-sm">
                                    https://app.sendgrid.com/email_activity
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="mt-6 flex space-x-4">
                    <a href="dashboard.php" class="bg-gray-600 text-white px-6 py-2 rounded-lg hover:bg-gray-700">
                        <i class="fas fa-tachometer-alt mr-2"></i>Dashboard
                    </a>
                </div>
            </div>
        </div>
    </div>
</body>
</html> 