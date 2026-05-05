<?php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/backend/config.php';

require_once __DIR__ . '/backend/RateLimiter.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$email = $_GET['email'] ?? '';
$error_message = '';
$success_message = '';

if (empty($email)) {
    header('Location: login.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // This block now handles async fetch requests
    header('Content-Type: application/json');

    // --- RATE LIMITING: 5 attempts per 15 minutes ---
    $verifyAttemptsLimit = 5;
    $verifyPeriod = 900; // 15 minutes
    if (!RateLimiter::check('otp_verify', $verifyAttemptsLimit, $verifyPeriod)) {
        $retryAfter = RateLimiter::getRetryAfter('otp_verify', $verifyPeriod);
        http_response_code(429); // Too Many Requests
        echo json_encode(['success' => false, 'message' => 'Too many verification attempts. Please try again in ' . ceil($retryAfter / 60) . ' minutes.']);
        exit();
    }
    
    // Simulate a small delay to prevent brute-forcing
    sleep(1);

    // Sanitize OTP: strip non-digits so pasted values with spaces/formatting still work
    $otp = preg_replace('/\D/', '', $_POST['otp'] ?? '');

    if (empty($otp) || strlen($otp) !== 6) {
        $error_message = 'Please enter a valid 6-digit OTP.';
    } else {
        try {
            $conn = getDbConnection();

            // 1. Get user ID from email
            $user_stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
            $user_stmt->bind_param('s', $email);
            $user_stmt->execute();
            $user_result = $user_stmt->get_result();
            $user = $user_result->fetch_assoc();
            $user_stmt->close();

            if (!$user) {
                throw new Exception("User not found.");
            }
            $user_id = $user['id'];

            // 2. Get OTP record
            $otp_stmt = $conn->prepare("SELECT otp_hash, expiry FROM email_verifications WHERE user_id = ? ORDER BY id DESC LIMIT 1");
            $otp_stmt->bind_param('i', $user_id);
            $otp_stmt->execute();
            $otp_result = $otp_stmt->get_result();
            $verification = $otp_result->fetch_assoc();
            $otp_stmt->close();

            if (!$verification) {
                $error_message = 'No OTP found for this account. Please register again.';
            } elseif (time() > $verification['expiry']) {
                $error_message = 'This OTP has expired. Please request a new one.';
            } elseif (password_verify($otp, $verification['otp_hash'])) {
                // --- SUCCESS ---
                // 3. Update user status
                // Set email_verified to 1, account_status to active, and membership_status to 'pending_profile' to force profile setup
                $update_stmt = $conn->prepare("UPDATE users SET email_verified = 1, account_status = 'active', membership_status = 'pending_profile' WHERE id = ?");
                $update_stmt->bind_param('i', $user_id); // No change here, just the query
                $update_stmt->execute();
                $update_stmt->close();

                // 4. Clean up verification table
                $del_stmt = $conn->prepare("DELETE FROM email_verifications WHERE user_id = ?");
                $del_stmt->bind_param('i', $user_id);
                $del_stmt->execute();
                $del_stmt->close();

                // 5. Log the user in
                $user_login_stmt = $conn->prepare("SELECT id, fullname, email, picture, role, oauth_provider FROM users WHERE id = ?");
                $user_login_stmt->bind_param('i', $user_id);
                $user_login_stmt->execute();
                $user_data = $user_login_stmt->get_result()->fetch_assoc();
                $user_login_stmt->close();

                $_SESSION['user_id'] = $user_data['id'];
                $_SESSION['user_email'] = $user_data['email'];
                $_SESSION['user_fullname'] = $user_data['fullname'];
                $_SESSION['user_picture'] = $user_data['picture'];
                $_SESSION['role'] = $user_data['role'];
                $_SESSION['oauth_provider'] = $user_data['oauth_provider'];

                // Redirect to the registration page, which will now show the profile setup step.
                echo json_encode(['success' => true, 'redirect_url' => 'register.php']);
                exit();

            } else {
                $error_message = 'The OTP you entered is incorrect. Please try again.';
            }
        } catch (Exception $e) {
            error_log('OTP Verification Error: ' . $e->getMessage());
            $error_message = 'An unexpected error occurred. Please try again.';
        }
    }
}

if (!empty($error_message)) {
    echo json_encode(['success' => false, 'message' => $error_message]);
    exit();
}

function e($str) {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html class="dark" lang="en"><head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Verso Gym - OTP Verification</title>
<script src="https://cdn.tailwindcss.com?plugins=forms,typography"></script>
<link href="assets/style.css" rel="stylesheet"/> <!-- Link to main stylesheet for Swal styles -->
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined" rel="stylesheet"/>
<script>
    tailwind.config = {
        darkMode: "class",
        theme: {
            extend: {
                colors: {
                    primary: {
                        light: "#FF4D00",
                        dark: "#FF7733"
                    },
                    "background-light": "#F0F0F0",
                    "background-dark": "#121212",
                    "surface-light": "#FFFFFF",
                    "surface-dark": "#1E1E1E",
                    "text-light": "#121212",
                    "text-dark": "#E0E0E0",
                    "secondary-text-light": "#6B7280",
                    "secondary-text-dark": "#9CA3AF"
                },
                fontFamily: {
                    display: ["Poppins", "sans-serif"],
                },
                borderRadius: {
                    'DEFAULT': '12px',
                    'lg': '16px',
                    'xl': '20px'
                },
                boxShadow: {
                    'glass': '0 8px 32px 0 rgba( 31, 38, 135, 0.37 )',
                }
            },
        },
    };
</script>
<style>
    @keyframes glowing-border {
        0% { border-color: #FF7733; }
        50% { border-color: #ff4d00; }
        100% { border-color: #FF7733; }
    }
    .otp-input {
        width: 48px;
        height: 56px;
        text-align: center;
        font-size: 1.5rem;
        border-radius: 8px;
        border: 1px solid rgba(75, 85, 99, 0.5);
        background-color: rgba(30, 30, 30, 0.7);
        color: #E0E0E0;
        transition: border-color 0.3s, box-shadow 0.3s;
        -webkit-appearance: textfield;
        -moz-appearance: textfield;
        appearance: textfield;
        backdrop-filter: blur(5px);
        -webkit-backdrop-filter: blur(5px);
    }
    .otp-input::-webkit-outer-spin-button,
    .otp-input::-webkit-inner-spin-button {
        -webkit-appearance: none;
        margin: 0;
    }
    .otp-input:focus {
        outline: none;
        border-color: #FF7733;
        box-shadow: 0 0 8px 0 rgba(255, 119, 51, 0.5);
    }
    .otp-input:disabled {
        background-color: rgba(43, 50, 61, 0.5);
        cursor: not-allowed;
        opacity: 0.5;
    }
    .highlight-corners {
        position: relative;
    }
    .highlight-corners::before,
    .highlight-corners::after {
        content: '';
        position: absolute;
        width: 30px;
        height: 30px;
        border-style: solid;
        border-width: 0;
        animation: glowing-border 3s infinite;
    }
    .highlight-corners::before {
        top: -2px;
        left: -2px;
        border-top-width: 2px;
        border-left-width: 2px;
        border-top-left-radius: 20px;
    }
    .highlight-corners::after {
        bottom: -2px;
        right: -2px;
        border-bottom-width: 2px;
        border-right-width: 2px;
        border-bottom-right-radius: 20px;
    }
</style>
</head>
<body class="font-display bg-background-dark">
<div class="relative min-h-screen flex items-center justify-center p-4">
<div class="absolute inset-0 z-0">
<div class="absolute -top-40 -left-40 w-96 h-96 bg-gradient-to-br from-primary-light to-yellow-400 rounded-full opacity-30 dark:opacity-20 blur-3xl animate-blob"></div>
<div class="absolute -bottom-40 -right-40 w-96 h-96 bg-gradient-to-br from-primary-dark to-red-500 rounded-full opacity-30 dark:opacity-20 blur-3xl animate-blob animation-delay-2000"></div>
</div>
<div class="relative z-10 w-full max-w-md p-8 space-y-8 rounded-xl bg-black/70 backdrop-blur-sm highlight-corners">
<div class="text-center">
<img alt="Verso Gym Logo" class="mx-auto h-12 w-auto mb-4" src="img/logo.png"/>
<h1 class="text-3xl font-bold text-text-dark tracking-tight">OTP Verification</h1>
<p class="mt-2 text-secondary-text-dark">Enter the 6-digit code sent to <strong class="text-primary-dark"><?= e($email) ?></strong></p>
</div>
<form id="otp-form" class="space-y-6">
    <div class="flex justify-center gap-3 md:gap-4" id="otp-container">
    <!-- 6 identical inputs – only the first one is editable on load -->
    <input
      autocomplete="one-time-code"
      class="otp-input w-12 h-14 md:w-14 md:h-16 text-center text-2xl font-medium
             bg-surface-dark/70 border border-gray-600 rounded-lg
             focus:outline-none focus:ring-2 focus:ring-primary-dark focus:border-primary-dark
             transition-all placeholder-gray-500"
      id="otp1"
      maxlength="1"
      type="text"
      inputmode="numeric"
      pattern="\d*"
      placeholder="0"
    />
    <input
      class="otp-input w-12 h-14 md:w-14 md:h-16 text-center text-2xl font-medium
             bg-surface-dark/70 border border-gray-600 rounded-lg
             focus:outline-none focus:ring-2 focus:ring-primary-dark focus:border-primary-dark
             transition-all placeholder-gray-500 opacity-50 cursor-not-allowed"
    id="otp2"
      maxlength="1"
      type="text"
      inputmode="numeric"
      pattern="\d*"
    placeholder="0"
    />
    <input
      class="otp-input w-12 h-14 md:w-14 md:h-16 text-center text-2xl font-medium
             bg-surface-dark/70 border border-gray-600 rounded-lg
             focus:outline-none focus:ring-2 focus:ring-primary-dark focus:border-primary-dark
             transition-all placeholder-gray-500 opacity-50 cursor-not-allowed"
    id="otp3"
      maxlength="1"
      type="text"
      inputmode="numeric"
      pattern="\d*"
    placeholder="0"
    />
    <input
      class="otp-input w-12 h-14 md:w-14 md:h-16 text-center text-2xl font-medium
             bg-surface-dark/70 border border-gray-600 rounded-lg
             focus:outline-none focus:ring-2 focus:ring-primary-dark focus:border-primary-dark
             transition-all placeholder-gray-500 opacity-50 cursor-not-allowed"
    id="otp4"
      maxlength="1"
      type="text"
      inputmode="numeric"
      pattern="\d*"
    placeholder="0"
    />
    <input
      class="otp-input w-12 h-14 md:w-14 md:h-16 text-center text-2xl font-medium
             bg-surface-dark/70 border border-gray-600 rounded-lg
             focus:outline-none focus:ring-2 focus:ring-primary-dark focus:border-primary-dark
             transition-all placeholder-gray-500 opacity-50 cursor-not-allowed"
    id="otp5"
      maxlength="1"
      type="text"
      inputmode="numeric"
      pattern="\d*"
    placeholder="0"
    />
    <input
      class="otp-input w-12 h-14 md:w-14 md:h-16 text-center text-2xl font-medium
             bg-surface-dark/70 border border-gray-600 rounded-lg
             focus:outline-none focus:ring-2 focus:ring-primary-dark focus:border-primary-dark
             transition-all placeholder-gray-500 opacity-50 cursor-not-allowed"
    id="otp6"
      maxlength="1"
      type="text"
      inputmode="numeric"
      pattern="\d*"
    placeholder="0"
    />
  </div>

  <button
    id="verify-btn"
    type="submit"
    class="w-full py-3 px-4 bg-gradient-to-r from-primary-light to-orange-500
           hover:from-primary-dark hover:to-orange-600 text-white font-semibold
           rounded-md shadow-lg hover:shadow-orange-500/40 focus:outline-none
           focus:ring-2 focus:ring-offset-2 focus:ring-orange-500
           dark:focus:ring-offset-background-dark transition-all duration-300
           transform hover:scale-105"
  >
    Verify Code
  </button>
</form>
<div class="text-center space-y-4">
<p class="text-sm text-secondary-text-dark" id="timer-container">
                    Resend OTP in <span class="font-medium text-primary-dark" id="timer">00:59</span>
</p>
<div class="hidden" id="resend-container">
<button class="w-full py-3 px-4 bg-transparent border border-primary-dark text-primary-dark font-semibold rounded-md hover:bg-primary-dark hover:text-white focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-dark dark:focus:ring-offset-background-dark transition-all duration-300" id="resend-btn">
                        Resend OTP
                    </button>
</div>
</div>
</div>
</div>

    <div id="loading-overlay" class="fixed inset-0 bg-black/70 backdrop-blur-sm z-50 flex-col items-center justify-center p-4 text-center" style="display: none;">
        <div class="w-16 h-16 border-4 border-orange-500 border-t-transparent rounded-full animate-spin mb-4"></div>
        <h2 class="text-2xl font-bold text-white">Verification Successful!</h2>
        <p class="text-gray-300">Redirecting you to complete your profile...</p>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        const emailToCheck = '<?= e($email) ?>';
        const otpForm = document.getElementById('otp-form');
        const verifyBtn = document.getElementById('verify-btn');
        const resendBtn = document.getElementById('resend-btn');
        let pollingInterval;

        // --- New OTP input handling ---
        const inputs = document.querySelectorAll('#otp-container > input');
        // Simple, resilient input handling: always allow typing/pasting into any box,
        // move focus forward on entry and backward on backspace.
        inputs.forEach((input, index) => {
            input.addEventListener('input', (e) => {
                const v = e.target.value.replace(/\D/g, '');
                e.target.value = v;
                if (v.length === 1 && index < inputs.length - 1) {
                    inputs[index + 1].focus();
                }
            });
            input.addEventListener('keydown', (e) => {
                if (e.key === 'Backspace' && !e.target.value && index > 0) {
                    inputs[index - 1].focus();
                }
                // Allow navigation with arrow keys
                if (e.key === 'ArrowLeft' && index > 0) inputs[index - 1].focus();
                if (e.key === 'ArrowRight' && index < inputs.length - 1) inputs[index + 1].focus();
            });
            // Handle paste of full code
            input.addEventListener('paste', (e) => {
                e.preventDefault();
                const pasteData = (e.clipboardData || window.clipboardData).getData('text').trim();
                const digits = pasteData.replace(/\D/g, '');
                if (/^\d{6}$/.test(digits)) {
                    for (let i = 0; i < digits.length; i++) {
                        if (inputs[i]) inputs[i].value = digits[i];
                    }
                    inputs[digits.length - 1].focus();
                }
            });
        });

        // --- 1. Form Submission Logic ---
        otpForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const originalBtnText = verifyBtn.innerHTML;
            verifyBtn.innerHTML = `<div class="w-5 h-5 border-2 border-white border-t-transparent rounded-full animate-spin mr-2"></div> Verifying...`;
            verifyBtn.disabled = true;

            // Combine OTP inputs into a single value
            let otpValue = '';
            inputs.forEach(input => { otpValue += input.value; });

            const formData = new FormData();
            formData.append('otp', otpValue);

            fetch('verify_otp.php?email=<?= urlencode($email) ?>', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    clearInterval(pollingInterval);
                    document.getElementById('loading-overlay').style.display = 'flex';
                    setTimeout(() => {
                        window.location.href = data.redirect_url;
                    }, 2000);
                } else {
                    throw new Error(data.message || 'Incorrect OTP.');
                }
            })
            .catch(error => {
                Swal.fire({ title: 'Error', text: error.message, icon: 'error', background: '#1f2937', color: '#e5e7eb' });
            })
            .finally(() => {
                verifyBtn.innerHTML = originalBtnText;
                verifyBtn.disabled = false;
            });
        });
        // Helper function to apply glassy dark theme to Swal.fire
        function fireGlassySwal(options) {
            Swal.fire({
                ...options,
                customClass: {
                    popup: 'swal-glassy-dark',
                    title: 'swal2-title',
                    htmlContainer: 'swal2-html-container',
                    confirmButton: 'swal2-confirm',
                    cancelButton: 'swal2-cancel'
                },
                background: 'transparent',
                color: '#ffffff',
                confirmButtonColor: '#E67E22',
                buttonsStyling: false
            });
        }
        // --- New Timer and Resend Logic ---
        const timerEl = document.getElementById('timer');
        const timerContainer = document.getElementById('timer-container');
        const resendContainer = document.getElementById('resend-container');
        let timeLeft = 59;
        let timerInterval;

        function startTimer() {
            timerContainer.classList.remove('hidden');
            resendContainer.classList.add('hidden');
            timeLeft = 59;
            timerEl.textContent = `00:${timeLeft < 10 ? '0' : ''}${timeLeft}`;
            clearInterval(timerInterval);
            timerInterval = setInterval(() => {
                timeLeft--;
                timerEl.textContent = `00:${timeLeft < 10 ? '0' : ''}${timeLeft}`;
                if (timeLeft <= 0) {
                    clearInterval(timerInterval);
                    timerContainer.classList.add('hidden');
                    resendContainer.classList.remove('hidden');
                }
            }, 1000);
        }

        resendBtn.addEventListener('click', function(e) {
            e.preventDefault();
            this.disabled = true; // Disable button immediately
            this.textContent = 'Sending...';

            fetch('backend/resend_otp.php?email=<?= urlencode($email) ?>')
            .then(response => {
                if (response.status === 429) { // Too Many Requests
                    // Don't restart the timer, just show the error
                    resendContainer.classList.remove('hidden');
                    timerContainer.classList.add('hidden');
                } else {
                    startTimer(); // Restart the visual timer on success
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    fireGlassySwal({ title: 'Success!', text: data.message, icon: 'success' });
                } else {
                    throw new Error(data.message || 'An unknown error occurred.');
                }
            })
            .catch(error => {
                fireGlassySwal({ title: 'Error', text: error.message, icon: 'error' });
            });
        });

        // --- 3. Verification Polling Logic ---
        function checkVerificationStatus() {
            fetch('backend/check_verification_status.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({ email: emailToCheck })
            })
            .then(response => response.json())
            .then(data => {
                if (data.verified) {
                    clearInterval(pollingInterval);
                    document.getElementById('loading-overlay').style.display = 'flex';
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

        // Start the resend timer on page load
        startTimer();

        // Focus the input on page load
        document.getElementById('otp1').focus();
    </script>
</body>
</html>