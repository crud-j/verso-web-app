<?php
session_start();
require_once __DIR__ . '/backend/config.php';
require_once __DIR__ . '/backend/csrf.php';

$token = $_GET['token'] ?? '';
$error_message = '';
$success_message = '';
$is_token_valid = false;
$email = '';

if (empty($token)) {
    $error_message = "No reset token provided. Please use the link from your email.";
} else {
    try {
        $conn = getDbConnection();
        $token_hash = hash('sha256', $token);

        $stmt = $conn->prepare("SELECT email, expiry, used FROM password_resets WHERE token_hash = ? ORDER BY id DESC LIMIT 1");
        $stmt->bind_param('s', $token_hash);
        $stmt->execute();
        $result = $stmt->get_result();
        $reset_request = $result->fetch_assoc();
        $stmt->close();

        if (!$reset_request) {
            $error_message = "Invalid or expired reset token. Please request a new one.";
        } elseif ($reset_request['used']) {
            $error_message = "This reset link has already been used.";
        } elseif (new DateTime() > new DateTime($reset_request['expiry'])) {
            $error_message = "This reset link has expired. Please request a new one.";
        } else {
            $is_token_valid = true;
            $email = $reset_request['email'];
        }
    } catch (Exception $e) {
        error_log("Reset Password Page Error: " . $e->getMessage());
        $error_message = "An error occurred. Please try again later.";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $is_token_valid) {
    if (!csrf_validate($_POST['csrf_token'] ?? '')) {
        $error_message = 'Invalid request. Please try again.';
    } elseif (empty($_POST['password']) || empty($_POST['confirm_password'])) {
        $error_message = 'Please enter and confirm your new password.';
    } elseif ($_POST['password'] !== $_POST['confirm_password']) {
        $error_message = 'Passwords do not match.';
    } elseif (strlen($_POST['password']) < 8) {
        $error_message = 'Password must be at least 8 characters long.';
    } else {
        try {
            $conn = getDbConnection();
            $conn->begin_transaction();

            // Hash new password
            $new_password_hash = password_hash($_POST['password'], PASSWORD_DEFAULT);

            // Update user's password
            $stmt_update = $conn->prepare("UPDATE users SET password = ? WHERE email = ?");
            $stmt_update->bind_param('ss', $new_password_hash, $email);
            $stmt_update->execute();

            // Mark token as used
            $token_hash = hash('sha256', $token);
            $stmt_invalidate = $conn->prepare("UPDATE password_resets SET used = 1 WHERE token_hash = ?");
            $stmt_invalidate->bind_param('s', $token_hash);
            $stmt_invalidate->execute();

            $conn->commit();
            $stmt_update->close();
            $stmt_invalidate->close();
            $conn->close();

            $success_message = "Your password has been successfully reset! You can now log in with your new password.";
            $is_token_valid = false; // Hide form after success

        } catch (Exception $e) {
            if (isset($conn) && $conn->thread_id) $conn->rollback();
            error_log("Password Update Error: " . $e->getMessage());
            $error_message = "Failed to update password. Please try again.";
        }
    }
}

$csrf_token = csrf_generate();

function e($str) {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Your Password - Verso Gym</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <style>
        body { font-family: 'Inter', sans-serif; }
        .glassmorphism {
            background: rgba(23, 23, 23, 0.6);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        .orange-gradient-bg {
            background: linear-gradient(to right, #fb923c, #f97316);
        }
    </style>
</head>
<body class="bg-stone-900 text-white flex items-center justify-center min-h-screen p-4">

    <div class="w-full max-w-md">
        <div class="glassmorphism rounded-2xl p-8">
            <div class="text-center mb-8">
                <img src="img/logo.png" alt="Verso Gym Logo" class="w-16 h-16 mx-auto mb-4">
                <h1 class="text-3xl font-bold text-white">Reset Your Password</h1>
            </div>

            <?php if ($error_message): ?>
                <div class="bg-red-500/20 text-red-300 p-4 rounded-lg mb-6 text-center">
                    <?= e($error_message) ?>
                </div>
            <?php endif; ?>

            <?php if ($success_message): ?>
                <div class="bg-green-500/20 text-green-300 p-4 rounded-lg mb-6 text-center">
                    <?= e($success_message) ?>
                </div>
                <div class="text-center">
                    <a href="login.php" class="w-full block orange-gradient-bg text-white font-semibold py-3 px-6 rounded-lg hover:opacity-90 transition-opacity">
                        Proceed to Login
                    </a>
                </div>
            <?php endif; ?>

            <?php if ($is_token_valid): ?>
                <p class="text-stone-400 text-center mb-6">Enter your new password for the account associated with <?= e($email) ?>.</p>
                <form method="POST" action="reset_password.php?token=<?= e($token) ?>" class="space-y-6">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
                    <div>
                        <label for="password" class="block text-sm font-medium text-stone-400 mb-2">New Password</label>
                        <input id="password" name="password" type="password" required minlength="8"
                               class="w-full bg-stone-800/50 border border-stone-700 rounded-lg p-3 text-white placeholder-stone-500 focus:ring-2 focus:ring-orange-500 focus:border-orange-500 transition-all duration-300"
                               placeholder="Enter at least 8 characters">
                    </div>
                    <div>
                        <label for="confirm_password" class="block text-sm font-medium text-stone-400 mb-2">Confirm New Password</label>
                        <input id="confirm_password" name="confirm_password" type="password" required
                               class="w-full bg-stone-800/50 border border-stone-700 rounded-lg p-3 text-white placeholder-stone-500 focus:ring-2 focus:ring-orange-500 focus:border-orange-500 transition-all duration-300"
                               placeholder="Confirm your new password">
                    </div>
                    <div class="pt-2">
                        <button type="submit" class="w-full orange-gradient-bg text-white font-semibold py-3 px-6 rounded-lg hover:opacity-90 transition-opacity">
                            Reset Password
                        </button>
                    </div>
                </form>
            <?php endif; ?>

            <?php if (!$is_token_valid && !$success_message): ?>
                 <div class="text-center mt-6">
                    <a href="login.php" class="text-sm text-orange-500 hover:text-orange-400 transition-colors">
                        Back to Login
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>

</body>
</html>