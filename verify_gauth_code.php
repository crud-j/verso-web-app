<?php
session_start();

$code = $_SESSION['gauth_verification_code'] ?? null;
$email = $_SESSION['gauth_verification_email'] ?? null;
$token = $_SESSION['gauth_verification_token'] ?? null;

if (!$code || !$email) {
    // If the session variables are not set, redirect to login.
    // This prevents direct access to this page.
    header('Location: login.php');
    exit();
}


function e($str) {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Your Account - Verso Gym</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #0c0a09;
            color: #e5e7eb;
        }
        .spotlight-bg::before {
            content: '';
            position: absolute;
            top: 0;
            left: 50%;
            width: 100%;
            height: 100%;
            background: radial-gradient(ellipse at center top, rgba(249, 115, 22, 0.15) 0%, rgba(249, 115, 22, 0) 70%);
            transform: translateX(-50%);
            pointer-events: none;
            z-index: -1;
        }
        .glass-card {
            background: rgba(23, 23, 23, 0.6);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        .code-box {
            font-size: 3rem; /* Adjusted for multiple numbers */
            font-weight: 600;
            letter-spacing: 0.1em;
            text-shadow: 0 0 10px rgba(249, 115, 22, 0.3);
            color: #fb923c;
            padding-left: 0.5em; /* Adjust for letter-spacing */
        }
        .resend-link {
            color: #fb923c;
            cursor: pointer;
            transition: color 0.2s;
        }
        .resend-link:hover {
            color: #f97316;
        }
        .number-button {
            background-color: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: #fb923c;
            font-size: 2.5rem;
            font-weight: 700;
            padding: 1rem 2rem;
            border-radius: 0.75rem;
            transition: all 0.2s ease-in-out;
        }
        .number-button:hover { background-color: rgba(255, 255, 255, 0.1); transform: translateY(-2px); box-shadow: 0 4px 15px rgba(249, 115, 22, 0.2); }
    </style>
</head>
<body class="spotlight-bg flex items-center justify-center min-h-screen">

    <div class="glass-card rounded-2xl p-8 md:p-12 shadow-2xl max-w-md w-full text-center">
        <img src="img/logo.png" class="w-16 h-16 mx-auto mb-4" alt="Verso Logo">
        <h1 class="text-3xl font-bold text-white mb-2">Check your inbox</h1>
        <p class="text-gray-400 mb-8">We've sent a verification email to <strong class="text-gray-300"><?= e($email) ?></strong>.</p>

        <div class="bg-gray-900/50 rounded-lg p-8 my-8 text-center">
            <p class="text-gray-400 mb-4">Click the matching number in the email we sent you to verify your account.</p>
            <div class="code-box" style="font-size: 4rem; letter-spacing: 0.2em; padding-left: 0.2em;"><?= e($code) ?></div>
            <p class="text-gray-500 text-sm mt-4">This code expires in one hour.</p>
        </div>

        <p class="text-sm text-gray-500">
            Didn't get an email? Check your spam folder or 
            <a id="resend-link" class="resend-link font-medium">resend the email</a>.
        </p>
    </div>
    <div id="loading-overlay" class="fixed inset-0 bg-black/70 backdrop-blur-sm z-50 flex-col items-center justify-center p-4 text-center" style="display: none;">
        <div class="w-16 h-16 border-4 border-orange-500 border-t-transparent rounded-full animate-spin mb-4"></div>
        <h2 class="text-2xl font-bold text-white">Verification Successful!</h2>
        <p class="text-gray-300">Redirecting you to the profile...</p>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        const actualCode = '<?= e($code) ?>';
        const emailToCheck = '<?= e($email) ?>';
        // The verificationToken and number selection logic is no longer needed here.

        document.getElementById('resend-link').addEventListener('click', function(e) {
            e.preventDefault();
            const email = '<?= e($email) ?>';
            this.textContent = 'Sending...';
            this.style.pointerEvents = 'none';

            fetch('backend/resend_verification.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ email: email })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        title: 'Success!',
                        text: data.message,
                        icon: 'success',
                        background: '#1f2937',
                        color: '#e5e7eb'
                    });
                } else {
                    throw new Error(data.message || 'An unknown error occurred.');
                }
            })
            .catch(error => {
                Swal.fire({ title: 'Error', text: error.message, icon: 'error', background: '#1f2937', color: '#e5e7eb' });
            })
            .finally(() => {
                this.textContent = 'resend the email';
                this.style.pointerEvents = 'auto';
            });
        });

        let pollingInterval;

        function checkVerificationStatus() {
            fetch('backend/check_verification_status.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ email: emailToCheck })
            })
            .then(response => response.json())
            .then(data => {
                if (data.verified) {
                    clearInterval(pollingInterval); // Stop polling
                    document.getElementById('loading-overlay').style.display = 'flex';
                    // Redirect to the dashboard after a short delay
                    setTimeout(() => {
                        window.location.href = data.redirect_url;
                    }, 2000);
                }
            })
            .catch(error => {
                console.error('Polling error:', error);
            });
        }

        // Start polling every 3 seconds
        pollingInterval = setInterval(checkVerificationStatus, 3000);
    </script>

</body>
</html>