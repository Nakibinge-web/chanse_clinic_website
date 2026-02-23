<?php
// Simple script to add password functionality to index.php

$indexContent = file_get_contents('index.php');

// Add password handler after Security::setSecurityHeaders();
$passwordHandler = '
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
    } elseif (strlen($newPassword) < 6) {
        $passwordMessage = "New password must be at least 6 characters long.";
        $passwordMessageType = "error";
    } else {
        $defaultPassword = "alitrici";
        if ($currentPassword === $defaultPassword) {
            $passwordMessage = "Password changed successfully! (Note: This is a demo - password not actually saved)";
            $passwordMessageType = "success";
        } else {
            $passwordMessage = "Current password is incorrect.";
            $passwordMessageType = "error";
        }
    }
}';

$indexContent = str_replace('Security::setSecurityHeaders();', 'Security::setSecurityHeaders();' . $passwordHandler, $indexContent);

// Add password message display after the error message
$passwordMessageDisplay = '
            <?php if ($passwordMessage): ?>
                <div class="<?php echo $passwordMessageType === "success" ? "bg-green-100 border-green-400 text-green-700" : "bg-red-100 border-red-400 text-red-700"; ?> border px-4 py-3 rounded mb-6">
                    <div class="flex items-center">
                        <i class="<?php echo $passwordMessageType === "success" ? "fas fa-check-circle" : "fas fa-exclamation-circle"; ?> mr-2"></i>
                        <p class="text-sm font-medium"><?php echo htmlspecialchars($passwordMessage); ?></p>
                    </div>
                </div>
            <?php endif; ?>';

$indexContent = str_replace('<?php endif; ?>', '<?php endif; ?>' . $passwordMessageDisplay, $indexContent);

// Add password modal before closing body tag
$passwordModal = '
    <!-- Password Change Modal -->
    <div id="passwordModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-white rounded-xl shadow-2xl w-full max-w-md">
                <div class="p-6 border-b border-gray-200">
                    <div class="flex items-center justify-between">
                        <h3 class="text-lg font-semibold text-gray-900">Change Password</h3>
                        <button onclick="hidePasswordModal()" class="text-gray-400 hover:text-gray-600">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
                <form method="POST" class="p-6">
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Current Password</label>
                            <input type="password" name="current_password" required class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">New Password</label>
                            <input type="password" name="new_password" required class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Confirm New Password</label>
                            <input type="password" name="confirm_password" required class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                    </div>
                    <div class="flex justify-end space-x-3 mt-6">
                        <button type="button" onclick="hidePasswordModal()" class="px-4 py-2 text-gray-600 border border-gray-300 rounded-lg hover:bg-gray-50">Cancel</button>
                        <button type="submit" name="change_password" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700">Change Password</button>
                    </div>
                </form>
            </div>
        </div>
    </div>';

$indexContent = str_replace('</body>', $passwordModal . '</body>', $indexContent);

// Add JavaScript functions before closing script tag
$javascriptFunctions = '
        function showPasswordModal() {
            document.getElementById("passwordModal").classList.remove("hidden");
        }

        function hidePasswordModal() {
            document.getElementById("passwordModal").classList.add("hidden");
        }

        // Close modal when clicking outside
        document.addEventListener("DOMContentLoaded", function() {
            const modal = document.getElementById("passwordModal");
            if (modal) {
                modal.addEventListener("click", function(e) {
                    if (e.target === this) {
                        hidePasswordModal();
                    }
                });
            }

            // Auto-hide messages after 5 seconds
            setTimeout(function() {
                const messages = document.querySelectorAll(".bg-green-100, .bg-red-100");
                messages.forEach(function(message) {
                    message.style.opacity = "0";
                    setTimeout(function() {
                        message.remove();
                    }, 300);
                });
            }, 5000);
        });';

$indexContent = str_replace('</script>', $javascriptFunctions . '</script>', $indexContent);

// Add Change Password button to header
$changePasswordButton = '
                        <button onclick="showPasswordModal()" class="bg-blue-600 text-white px-4 py-2 rounded-md hover:bg-blue-700 transition duration-300">
                            <i class="fas fa-key mr-2"></i>Change Password
                        </button>';

$indexContent = str_replace('<a href="?logout=1"', $changePasswordButton . '
                        <a href="?logout=1"', $indexContent);

file_put_contents('index.php', $indexContent);

echo "Password functionality added to index.php successfully!\n";
?> 