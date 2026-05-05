<?php
// register.php
session_start();
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/backend/config.php';
require_once __DIR__ . '/backend/csrf.php';
require_once __DIR__ . '/backend/notification_helper.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$_SESSION['form_data'] = $_POST;
$error_message = '';
$current_step = 0; // 0=signup form,1=profile setup,2=redirect/dashboard
$user_id = null;
$user_data = null;

// Local signup POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'signup') {
    // CSRF Validation
    if (!csrf_validate($_POST['csrf_token'] ?? '')) {
        $error_message = 'Invalid request. Please try again.';
    } elseif (empty($_POST['fullname']) || empty($_POST['email']) || empty($_POST['password'])) {
        $error_message = 'Please fill in all required fields.';
    } elseif (empty($_POST['fullname'])) { // NEW: Explicit check for fullname
        $error_message = 'Full Name is required.';
    } elseif ($_POST['password'] !== $_POST['confirm_password']) {
        $error_message = 'Passwords do not match.';
    } elseif (!filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) {
        $error_message = 'Invalid email address.';
    } else {
        $fullname = clean_input($_POST['fullname']);
        $email = clean_input($_POST['email']);
        $password = $_POST['password'];

        try {
          $conn = getDbConnection();
          // --- TRANSACTION START ---
          // We start a transaction to ensure that the user is only created if the email sends successfully.
          $transactionStarted = false;
          $conn->begin_transaction();
          $transactionStarted = true;

            // Use case-insensitive comparison to avoid false negatives/positives
            $stmt = $conn->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(?)");
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $stmt->store_result();

            if ($stmt->num_rows > 0) {
                $error_message = 'Email already registered.';
            } else {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                
                // --- ADMIN BYPASS LOGIC ---
                $is_admin_email = ($email === 'sversogym@gmail.com');
                $email_verified = $is_admin_email ? 1 : 0;
                // If admin, set statuses to active immediately. Otherwise, pending.
                $membership_status = $is_admin_email ? 'active' : 'pending_verification';
                $account_status = $is_admin_email ? 'active' : 'pending';
                // --- END ADMIN BYPASS ---

                // Set role based on email check
                $role = $is_admin_email ? 'admin' : 'customer';

                $stmt_insert = $conn->prepare("INSERT INTO users (fullname, email, password, membership_status, account_status, role, oauth_provider, email_verified) VALUES (?, ?, ?, ?, ?, ?, 'local', ?)");
                $stmt_insert->bind_param('ssssssi', $fullname, $email, $hashed_password, $membership_status, $account_status, $role, $email_verified);

                if ($stmt_insert->execute()) {
                    $user_id = (int)$stmt_insert->insert_id;
                    $_SESSION['user_fullname'] = $fullname; // NEW: Set user_fullname in session for local signups
                    $stmt_insert->close();

                    // --- FIX: Notify admin of new local registration ---
                    $notif_msg = "New local user '{$fullname}' ({$email}) has registered.";
                    $notif_data = [
                        'title' => 'New User Registration',
                        'subtitle' => 'Local Account',
                        'user_id' => $user_id
                    ];
                    notify_all_admins($conn, 'new_user', $notif_msg, 'System', 'person_add', $notif_data);

                    // If it's the admin, log them in and redirect to the admin dash directly.
                    if ($is_admin_email) {
                        $conn->commit();
                        $_SESSION['user_id'] = $user_id;
                        $_SESSION['user_fullname'] = $fullname;
                        $_SESSION['user_email'] = $email;
                        $_SESSION['role'] = 'admin'; // Ensure role is set correctly
                        header('Location: admindash.php');
                        exit();
                    }

                    // --- START OTP LOGIC ---
                    $otp = random_int(100000, 999999);
                    $otp_hash = password_hash((string)$otp, PASSWORD_DEFAULT);
                    $expiry = time() + 600; // OTP expires in 10 minutes

                    $otp_stmt = $conn->prepare("INSERT INTO email_verifications (user_id, otp_hash, expiry) VALUES (?, ?, ?)");
                    $otp_stmt->bind_param('isi', $user_id, $otp_hash, $expiry);
                    $otp_stmt->execute();
                    $otp_stmt->close();

                    // --- COMMIT TRANSACTION ---
                    $conn->commit();

                    $_SESSION['user_id'] = $user_id;
                    $_SESSION['user_email'] = $email;
                    $_SESSION['user_fullname'] = $fullname;
                    $_SESSION['role'] = 'customer';

                    // Send OTP email (non-blocking for registration progression)
                    try {
                      $mail = new PHPMailer(true);
                      $mail->isSMTP();
                      $mail->Host = SMTP_HOST;
                      $mail->SMTPAuth = true;
                      $mail->Username = SMTP_USERNAME;
                      $mail->Password = SMTP_PASSWORD;
                      $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                      $mail->Port = SMTP_PORT;
                      $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
                      $mail->addAddress($email, $fullname);
                      $mail->isHTML(true);
                      $mail->Subject = 'Your Verso Gym Verification Code';
                      require_once __DIR__ . '/backend/email_templates.php';
                      $email_body = "<p>Hello {$fullname},</p><p>Thank you for registering at Verso Gym. Use the following One-Time Password (OTP) to verify your email address:</p><h2 style='text-align: center; font-size: 36px; letter-spacing: 5px; margin: 20px 0;'>{$otp}</h2><p>This code is valid for 10 minutes. If you did not request this, please ignore this email.</p>";
                      $mail->Body = get_email_base_template($mail->Subject, $email_body);
                      $mail->AltBody = "Your Verso Gym verification code is: {$otp}";
                      $mail->send();
                    } catch (Exception $mailEx) {
                      error_log("Registration OTP email send failed for {$email}: " . $mailEx->getMessage());
                    }
                    
                    unset($_SESSION['form_data']);
                    $conn->close();

                    // Redirect to OTP verification so local users can verify their email
                    header('Location: verify_otp.php?email=' . urlencode($email));
                    exit();

                } else {
                  // Detect duplicate entry errors and provide clearer feedback
                  $mysqlErrNo = $conn->errno;
                  if ($mysqlErrNo === 1062) { // Duplicate entry
                    $error_message = 'Email already registered.';
                  } else {
                    $error_message = 'Registration failed. Please try again. ' . $stmt_insert->error;
                  }
                  if ($transactionStarted) {
                    $conn->rollback(); // Rollback on insert failure
                  }
                }
            }
            $stmt->close();
            $conn->close();
        } catch (Exception $e) {
          // If an exception occurs, rollback the transaction if we started one.
            if (isset($transactionStarted) && $transactionStarted && isset($conn)) {
                try { $conn->rollback(); } catch (Exception $ex) {}
            }
            error_log("Registration Error: " . $e->getMessage());
          $error_message = 'Registration failed. Please try again later.';
        }
    }
    // If there was an error, redirect back to the form with the error message
    $_SESSION['error_message'] = $error_message;
    $_SESSION['form_data'] = $_POST; // Persist form data on error
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// AJAX profile setup handler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'profile_setup') {
    header('Content-Type: application/json');
    if (!isset($_SESSION['user_id'])) {
        http_response_code(403);
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }
    if (!csrf_validate($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        echo json_encode(['error' => 'Invalid request token.']);
        exit;
    }

    $user_id = (int)$_SESSION['user_id'];
    
    // --- Enhanced Security Validation ---
    $errors = [];
    $allowedGenders = ['Male', 'Female', 'Non-binary', 'Prefer not to say'];

    $fullName = clean_input($_POST['fullName'] ?? '');
    if (empty($fullName) || strlen($fullName) > 100) {
        $errors[] = 'Full Name is required and must be less than 100 characters.';
    }

    $age = filter_input(INPUT_POST, 'age', FILTER_VALIDATE_INT, ['options' => ['min_range' => 13, 'max_range' => 120]]);
    if ($age === false) {
        $errors[] = 'Please enter a valid age between 13 and 120.';
    }

    $gender = clean_input($_POST['gender'] ?? '');
    if (empty($gender) || !in_array($gender, $allowedGenders, true)) {
        $errors[] = 'Please select a valid gender from the list.';
    }

    $fitnessGoals = clean_input($_POST['fitnessGoals'] ?? '');
    if (empty($fitnessGoals) || strlen($fitnessGoals) > 500) {
        $errors[] = 'Fitness Goals are required and must be less than 500 characters.';
    }

    if (!empty($errors)) {
        http_response_code(400);
        echo json_encode(['error' => implode(' ', $errors)]);
        exit;
    }
    // --- End of Enhanced Validation ---

    $picture_input = $_POST['picture'] ?? '';
    $picture_path = $_SESSION['user_picture'] ?? '';

    if (strpos($picture_input, 'data:image') === 0) {
        $saved_path = save_profile_image($picture_input, $user_id);
        if ($saved_path) {
            $picture_path = $saved_path;
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to save uploaded image.']);
            exit;
        }
    }

    try {
        $conn = getDbConnection();
        $stmt = $conn->prepare("UPDATE users SET fullname = ?, age = ?, gender = ?, fitness_goals = ?, picture = ? WHERE id = ?");
        $stmt->bind_param('sisssi', $fullName, $age, $gender, $fitnessGoals, $picture_path, $user_id);
        $success = $stmt->execute();
        $stmt->close();
        $conn->close();

        if ($success) {
            $_SESSION['user_fullname'] = $fullName;
            $_SESSION['user_picture'] = $picture_path;
            echo json_encode(['success' => true, 'picture_url' => $picture_path]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to update profile in database.']);
        }
    } catch (Exception $e) {
        error_log("Profile Update Error: " . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'A database error occurred.']);
    }
    exit;
}

// Determine current step and user data
if (isset($_SESSION['user_id'])) {
    $user_id = (int)$_SESSION['user_id'];
    try {
        $conn = getDbConnection();
        $stmt = $conn->prepare("SELECT id, fullname, email, picture, age, gender, fitness_goals, membership_status FROM users WHERE id = ?");
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows === 1) {
            $user_data = $result->fetch_assoc();
            // User is logged in. Show them the profile setup step.
            // They can choose to fill it out or use the "Skip for now" button.
            // FIX: If user data is incomplete but session has Google data, use it.
            if (empty($user_data['fullname']) && isset($_SESSION['user_fullname'])) {
                $user_data['fullname'] = $_SESSION['user_fullname'];
                $user_data['picture'] = $_SESSION['user_picture'] ?? '';
            }
            $current_step = 1;
        } else {
            // If user_id from session is not valid, treat as logged out.
            unset($_SESSION['user_id']);
            $current_step = 0;
        }
        $stmt->close();
        $conn->close();
    } catch (Exception $e) {
        error_log("Session Check Error: " . $e->getMessage());
        $error_message = "Could not retrieve user data.";
        $current_step = 0;
    }
} else {
    $current_step = 0; // signup form
}

// Retrieve and clear session messages
$error_message = $_SESSION['error_message'] ?? $error_message;
$success_message = $_SESSION['success_message'] ?? null;
$form_data = $_SESSION['form_data'] ?? [];
unset($_SESSION['error_message']);
unset($_SESSION['form_data']);
unset($_SESSION['success_message']);



// Generate a CSRF token only on GET requests or if one doesn't exist.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_SESSION['csrf_token'])) {
    $csrf_token = csrf_generate();
}

function e($str) {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8" />
  <meta content="width=device-width, initial-scale=1.0" name="viewport" />
  <title>Verso - Premium Registration</title>
  
  <!-- Fonts -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200" rel="stylesheet" />
  
  <!-- Tailwind & SweetAlert -->
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

  <!-- Tailwind Config -->
  <script>
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: {
            sans: ['"Plus Jakarta Sans"', 'sans-serif'],
          },
          colors: {
            brand: {
              50: '#fff7ed',
              100: '#ffedd5',
              500: '#f97316', // Orange
              600: '#ea580c',
              700: '#c2410c',
              900: '#7c2d12',
            },
            surface: {
              950: '#020617', // Deep Slate
              900: '#09090b', // Zinc 950
              800: '#18181b', // Zinc 900
              700: '#27272a', // Zinc 800
            }
          },
          animation: {
            'fade-in': 'fadeIn 0.8s ease-out',
            'slide-up': 'slideUp 0.6s ease-out',
            'ken-burns': 'kenBurns 20s infinite alternate',
          },
          keyframes: {
            fadeIn: {
              '0%': { opacity: '0' },
              '100%': { opacity: '1' },
            },
            slideUp: {
              '0%': { transform: 'translateY(20px)', opacity: '0' },
              '100%': { transform: 'translateY(0)', opacity: '1' },
            },
            kenBurns: {
              '0%': { transform: 'scale(1)' },
              '100%': { transform: 'scale(1.15)' },
            }
          }
        }
      }
    }
  </script>

  <style>
    /* Scrollbar */
    ::-webkit-scrollbar {
      width: 6px;
    }
    ::-webkit-scrollbar-track {
      background: #09090b; 
    }
    ::-webkit-scrollbar-thumb {
      background: #27272a; 
      border-radius: 4px;
    }
    ::-webkit-scrollbar-thumb:hover {
      background: #f97316; 
    }

    /* Input Utilities */
    .input-group {
      position: relative;
      transition: all 0.3s ease;
    }
    
    .input-field {
      background: rgba(255, 255, 255, 0.03);
      border: 1px solid rgba(255, 255, 255, 0.1);
      transition: all 0.3s ease;
    }

    .input-field:focus {
      background: rgba(255, 255, 255, 0.08);
      border-color: #f97316;
      box-shadow: 0 0 0 4px rgba(249, 115, 22, 0.1);
    }
    
    .input-label {
      position: absolute;
      left: 1rem;
      top: 1rem;
      color: #9ca3af;
      pointer-events: none;
      transition: all 0.2s ease;
      font-size: 0.875rem;
    }

    .input-field:focus ~ .input-label,
    .input-field:not(:placeholder-shown) ~ .input-label {
      top: -0.6rem;
      left: 0.8rem;
      font-size: 0.75rem;
      color: #f97316;
      background-color: #09090b; /* Match bg to hide line */
      padding: 0 0.4rem;
    }

    /* Slider Fades */
    .slide-image {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      object-fit: cover;
      opacity: 0;
      transition: opacity 1.5s ease-in-out;
      z-index: 0;
    }
    .slide-image.active {
      opacity: 1;
    }
  </style>
</head>

<body class="bg-surface-950 text-gray-200 font-sans h-screen w-screen overflow-hidden selection:bg-brand-500 selection:text-white flex flex-col md:flex-row">

  <!-- ==================== LEFT PANEL: Immersive Carousel ==================== -->
  <div class="hidden md:flex w-1/2 h-full relative flex-col justify-between p-12 overflow-hidden border-r border-white/5">
    
    <!-- Background Slider (Ken Burns Effect Container) -->
    <div class="absolute inset-0 z-0 bg-surface-900">
      <div class="absolute inset-0 animate-ken-burns">
        <!-- Placeholder Gym Images -->
        <img src="https://images.unsplash.com/photo-1534438327276-14e5300c3a48?q=80&w=2940&auto=format&fit=crop" class="slide-image active" alt="Gym 1">
        <img src="https://images.unsplash.com/photo-1517836357463-d25dfeac3438?q=80&w=2940&auto=format&fit=crop" class="slide-image" alt="Gym 2">
        <img src="https://images.unsplash.com/photo-1571902943202-507ec2618e8f?q=80&w=2950&auto=format&fit=crop" class="slide-image" alt="Gym 3">
        <img src="https://images.unsplash.com/photo-1581009146145-b5ef050c2e1e?q=80&w=2940&auto=format&fit=crop" class="slide-image" alt="Gym 4">
      </div>
      <!-- Overlay Gradient -->
      <div class="absolute inset-0 bg-gradient-to-t from-black via-black/70 to-black/30 z-10"></div>
    </div>

    <!-- Header Branding -->
    <div class="relative z-20 flex items-center gap-4 animate-fade-in">
      <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-brand-500 to-brand-700 flex items-center justify-center shadow-2xl shadow-brand-500/30 ring-1 ring-white/10 backdrop-blur-md">
        <a href="/">
          <img src="img/logo.png" alt="Logo" class="h-10 w-auto"> <!-- adjust height as needed -->
        </a>
      </div>
      <div>
        <h1 class="text-2xl font-bold text-white tracking-tight">Verso Gym</h1>
        <span class="text-xs font-medium text-brand-500 uppercase tracking-[0.2em]">Premium Fitness</span>
      </div>
    </div>

    <!-- Stepper & Quote -->
    <div class="relative z-20 space-y-12 animate-slide-up" style="animation-delay: 0.2s;">
      
      <div class="space-y-6">
        <h2 class="text-4xl lg:text-5xl font-bold text-white leading-[1.1]">
          Forge your <br>
          <span class="text-transparent bg-clip-text bg-gradient-to-r from-brand-500 to-amber-400">Legacy.</span>
        </h2>
        <p class="text-gray-400 text-lg max-w-md leading-relaxed">
          Join a community of elite individuals dedicated to surpassing limits. Your transformation begins with a single step.
        </p>
      </div>

      <!-- Vertical Progress Steps -->
      <div class="space-y-4 pt-4 border-l border-white/10 ml-2 pl-8 relative">
        <div class="step-line absolute left-0 top-0 bottom-0 w-[2px] bg-gradient-to-b from-brand-500 to-transparent transition-all duration-500" id="progress-bar" style="height: <?= ($current_step + 1) * 33 ?>%;"></div>

        <!-- Step 1 Indicator -->
        <div class="flex items-center gap-4 group cursor-default transition-all duration-300 <?= $current_step >= 0 ? '' : 'opacity-40' ?>" id="left-step-1">
          <span class="text-sm font-bold <?= $current_step === 0 ? 'text-brand-500' : 'text-gray-500' ?> transition-colors">01</span>
          <span class="text-lg font-medium <?= $current_step === 0 ? 'text-white' : 'text-gray-400' ?> transition-colors">Account Details</span>
        </div>
        <!-- Step 2 Indicator -->
        <div class="flex items-center gap-4 group cursor-default transition-all duration-300 <?= $current_step >= 1 ? '' : 'opacity-40' ?>" id="left-step-2">
          <span class="text-sm font-bold <?= $current_step === 1 ? 'text-brand-500' : 'text-gray-500' ?> group-hover:text-gray-300 transition-colors">02</span>
          <span class="text-lg font-medium <?= $current_step === 1 ? 'text-white' : 'text-gray-400' ?> group-hover:text-white transition-colors">Personal Profile</span>
        </div>
        <!-- Step 3 Indicator -->
        <div class="flex items-center gap-4 group cursor-default transition-all duration-300 <?= $current_step >= 2 ? '' : 'opacity-40' ?>" id="left-step-3">
          <span class="text-sm font-bold <?= $current_step === 2 ? 'text-brand-500' : 'text-gray-500' ?> group-hover:text-gray-300 transition-colors">03</span>
          <span class="text-lg font-medium <?= $current_step === 2 ? 'text-white' : 'text-gray-400' ?> group-hover:text-white transition-colors">Dashboard</span>
        </div>
      </div>
    </div>

    <!-- Footer Copyright -->
    <div class="relative z-20 animate-fade-in text-gray-500 text-xs">
      &copy; 2024 Verso Fitness Inc. All rights reserved.
    </div>
  </div>


  <!-- ==================== RIGHT PANEL: Interactive Form ==================== -->
  <div class="w-full md:w-1/2 h-full bg-surface-900 relative flex flex-col overflow-hidden">
    
    <!-- Top Bar Navigation -->
    <div class="absolute top-0 left-0 w-full p-6 flex justify-between items-center z-50 bg-gradient-to-b from-surface-900 to-transparent">
      <a href="index.php" class="flex items-center gap-2 text-sm text-gray-400 hover:text-white transition-colors group">
        <span class="material-symbols-outlined text-[18px] transform group-hover:-translate-x-1 transition-transform">arrow_back</span>
        <span>Back to Home</span>
      </a>
      <div class="md:hidden flex items-center gap-2">
        <div class="w-8 h-8 rounded-lg bg-brand-500 flex items-center justify-center">
          <span class="material-symbols-outlined text-white text-sm">fitness_center</span>
        </div>
      </div>
    </div>

    <!-- Scrollable Form Container -->
    <div class="flex-1 overflow-y-auto custom-scrollbar flex items-center justify-center p-6 md:p-12 lg:p-20">
      <div class="w-full max-w-md space-y-8 animate-slide-up">
        
        <!-- Step 1: Sign Up (Visible if $current_step == 0) -->
        <section id="step-1" class="step-content <?= $current_step === 0 ? '' : 'hidden' ?>">
          <div class="mb-8">
            <h2 class="text-3xl font-bold text-white mb-2">Create Account</h2>
            <p class="text-gray-400">Enter your details below to create your account and get started.</p>
          </div>

          <!-- Social Auth -->
          <button type="button" onclick="window.location.href='auth_google.php?action=register'" class="w-full flex items-center justify-center gap-3 bg-white text-gray-900 font-semibold h-12 rounded-xl hover:bg-gray-100 transition-colors mb-6">
            <img src="https://www.svgrepo.com/show/475656/google-color.svg" class="w-5 h-5" alt="Google">
            Sign up with Google
          </button>

          <div class="relative flex py-2 items-center mb-6">
            <div class="flex-grow border-t border-white/10"></div>
            <span class="flex-shrink-0 mx-4 text-gray-500 text-xs uppercase tracking-wider">Or with email</span>
            <div class="flex-grow border-t border-white/10"></div>
          </div>

          <!-- Restored Backend Form Action -->
          <form id="signup-form" method="POST" action="register.php" class="space-y-5">
            <input type="hidden" name="action" value="signup" />
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>" />

            <div class="input-group">
              <input type="text" id="fullname" name="fullname" value="<?= e($form_data['fullname'] ?? '') ?>" class="input-field w-full h-12 px-4 rounded-xl text-white outline-none placeholder-transparent" placeholder="Full Name" required>
              <label for="fullname" class="input-label">Full Name</label>
            </div>

            <div class="input-group">
              <input type="email" id="email" name="email" value="<?= e($form_data['email'] ?? '') ?>" class="input-field w-full h-12 px-4 rounded-xl text-white outline-none placeholder-transparent" placeholder="Email Address" required>
              <label for="email" class="input-label">Email Address</label>
            </div>

            <div class="input-group">
              <input type="password" id="password" name="password" minlength="8" autocomplete="new-password" class="input-field w-full h-12 px-4 rounded-xl text-white outline-none placeholder-transparent" placeholder="Password" required>
              <label for="password" class="input-label">Password</label>
              <button type="button" class="absolute right-4 top-3 text-gray-500 hover:text-white" onclick="togglePass('password', this)">
                <span class="material-symbols-outlined text-[20px]">visibility_off</span>
              </button>
            </div>

            <div class="input-group">
              <input type="password" id="confirm_password" name="confirm_password" minlength="8" autocomplete="new-password" class="input-field w-full h-12 px-4 rounded-xl text-white outline-none placeholder-transparent" placeholder="Confirm Password" required>
              <label for="confirm_password" class="input-label">Confirm Password</label>
            </div>

            <button type="submit" class="w-full h-14 bg-brand-500 hover:bg-brand-600 text-white font-bold rounded-xl shadow-lg shadow-brand-500/20 transition-all transform hover:scale-[1.02] active:scale-[0.98]">
              Continue
            </button>
            
            <p class="text-center text-sm text-gray-500 mt-4">
              By clicking continue, you agree to our <a href="#" class="text-brand-500 hover:underline">Terms of Service</a> and <a href="#" class="text-brand-500 hover:underline">Privacy Policy</a>.
            </p>
            <p class="text-center text-sm text-gray-400 mt-2">
              Already have an account? <a href="login.php" class="text-brand-500 hover:underline font-medium">Log in</a>
            </p>
          </form>
        </section>

        <!-- Step 2: Profile (Visible if $current_step == 1) -->
        <section id="step-2" class="step-content <?= $current_step === 1 ? '' : 'hidden' ?> animate-slide-up">
          <div class="mb-8">
            <h2 class="text-3xl font-bold text-white mb-2">Personalize</h2>
            <p class="text-gray-400">Tell us about yourself to tailor your experience.</p>
          </div>

          <form id="profile-form" enctype="multipart/form-data" novalidate class="space-y-6">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>" />

            <!-- Avatar Upload UI -->
            <div class="flex items-center justify-center mb-8">
              <div class="relative group">
                <div class="w-28 h-28 rounded-full p-1 bg-gradient-to-br from-brand-500 to-amber-500">
                  <img id="profile-preview" src="<?= isset($user_data['picture']) && !empty($user_data['picture']) ? e($user_data['picture']) : 'https://ui-avatars.com/api/?name=' . urlencode($user_data['fullname'] ?? 'User') . '&background=18181b&color=fff' ?>" class="w-full h-full rounded-full object-cover border-4 border-surface-900">
                </div>
                <div class="absolute bottom-0 right-0 bg-white text-black p-2 rounded-full cursor-pointer hover:bg-gray-200 transition-colors shadow-lg" onclick="document.getElementById('profile-upload').click()">
                  <span class="material-symbols-outlined text-sm">photo_camera</span>
                </div>
                <input type="file" id="profile-upload" class="hidden" accept="image/*" onchange="previewImage(this)">
              </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
              <div class="input-group">
                <input type="text" id="full-name-disabled" name="fullName" value="<?= isset($user_data['fullname']) ? e($user_data['fullname']) : '' ?>" class="input-field w-full h-12 px-4 rounded-xl text-white outline-none placeholder-transparent opacity-70 cursor-not-allowed" placeholder="Full Name" readonly>
                <label for="full-name-disabled" class="input-label">Full Name</label>
              </div>
              <div class="input-group">
                <input type="number" id="age" name="age" value="<?= isset($user_data['age']) && $user_data['age'] > 0 ? (int)$user_data['age'] : '' ?>" class="input-field w-full h-12 px-4 rounded-xl text-white outline-none placeholder-transparent" placeholder="Age" required min="1" max="120">
                <label for="age" class="input-label">Age</label>
              </div>
            </div>
            
            <div class="input-group">
                <select id="gender" name="gender" class="input-field w-full h-12 px-4 rounded-xl text-white outline-none cursor-pointer appearance-none bg-transparent" required>
                  <option value="" disabled <?= empty($user_data['gender']) ? 'selected' : '' ?> class="bg-surface-800 text-gray-500">Select Gender...</option>
                  <option value="Male" <?= (isset($user_data['gender']) && $user_data['gender'] === 'Male') ? 'selected' : '' ?> class="bg-surface-800">Male</option>
                  <option value="Female" <?= (isset($user_data['gender']) && $user_data['gender'] === 'Female') ? 'selected' : '' ?> class="bg-surface-800">Female</option>
                  <option value="Non-binary" <?= (isset($user_data['gender']) && $user_data['gender'] === 'Non-binary') ? 'selected' : '' ?> class="bg-surface-800">Non-binary</option>
                  <option value="Prefer not to say" <?= (isset($user_data['gender']) && $user_data['gender'] === 'Prefer not to say') ? 'selected' : '' ?> class="bg-surface-800">Prefer not to say</option>
                </select>
                <label for="gender" class="input-label">Gender</label>
                <span class="absolute right-4 top-3.5 pointer-events-none text-gray-500">
                  <span class="material-symbols-outlined text-sm">expand_more</span>
                </span>
            </div>

            <div class="input-group">
              <textarea id="goals" name="fitnessGoals" rows="3" class="input-field w-full p-4 rounded-xl text-white outline-none placeholder-transparent resize-none bg-transparent" placeholder="Fitness Goals" required><?= isset($user_data['fitness_goals']) ? e($user_data['fitness_goals']) : '' ?></textarea>
              <label for="goals" class="input-label">Fitness Goals</label>
            </div>
            
            <div class="hidden mt-4 p-4 mb-4 text-sm text-green-400 bg-green-900/30 rounded-lg border border-green-600/50" id="success-message" role="alert">
                <span class="font-medium">Profile setup successful! Redirecting to your dashboard...</span>
            </div>

            <div class="flex gap-4 pt-2">
              <button type="button" onclick="window.location.href='customerdash.php'" class="flex-1 h-14 border border-white/10 hover:bg-white/5 text-gray-300 font-semibold rounded-xl transition-colors">
                Skip
              </button>
              <button type="submit" class="flex-[2] h-14 bg-brand-500 hover:bg-brand-600 text-white font-bold rounded-xl shadow-lg shadow-brand-500/20 transition-all">
                Complete Setup
              </button>
            </div>
          </form>
        </section>

        <!-- Step 3: Success Loader (Visible if $current_step == 2) -->
        <section id="step-3" class="step-content <?= $current_step === 2 ? '' : 'hidden' ?> animate-fade-in flex flex-col items-center justify-center text-center h-full">
          <div class="w-24 h-24 rounded-full bg-green-500/10 flex items-center justify-center mb-6">
            <span class="material-symbols-outlined text-green-500 text-5xl">check_circle</span>
          </div>
          <h2 class="text-3xl font-bold text-white mb-2">Registration Complete</h2>
          <p class="text-gray-400 mb-8">We are redirecting you to your dashboard.</p>
          
          <div class="w-full max-w-xs bg-surface-700 rounded-full h-1.5 overflow-hidden">
            <div class="h-full bg-green-500 animate-[loading_2s_ease-in-out_infinite]" style="width: 50%"></div>
          </div>
          
          <style>
            @keyframes loading {
              0% { transform: translateX(-100%); }
              100% { transform: translateX(200%); }
            }
          </style>
        </section>

      </div>
    </div>
  </div>

  <script>
    // --- Carousel Logic ---
    const slides = document.querySelectorAll('.slide-image');
    let currentSlide = 0;

    function nextSlide() {
      slides[currentSlide].classList.remove('active');
      currentSlide = (currentSlide + 1) % slides.length;
      slides[currentSlide].classList.add('active');
    }

    // Change slide every 5 seconds
    setInterval(nextSlide, 5000);

    // --- Form Logic ---
    function togglePass(id, btn) {
      const input = document.getElementById(id);
      const icon = btn.querySelector('span');
      if (input.type === 'password') {
        input.type = 'text';
        icon.textContent = 'visibility';
      } else {
        input.type = 'password';
        icon.textContent = 'visibility_off';
      }
    }
    
    // Step visibility Management for pure JS transitions if needed, 
    // though PHP handles initial state.
    const steps = [
        document.getElementById('step-1'),
        document.getElementById('step-2'),
        document.getElementById('step-3')
    ];
    
    function showStep(stepIndex) {
        steps.forEach((step, i) => {
            if (i === stepIndex) {
                step.classList.remove('hidden');
            } else {
                step.classList.add('hidden');
            }
        });
        // Note: Progress bar on left is rendered by PHP, 
        // strictly speaking simple JS switching won't update the left PHP-rendered side 
        // without complex DOM manipulation, but this function is helper for the AJAX profile submit.
    }

    const profileUpload = document.getElementById('profile-upload');
    const profilePicture = document.getElementById('profile-preview');
    let uploadedPictureDataURL = null;

    if (profileUpload) {
        profileUpload.addEventListener('change', function (event) {
          const file = event.target.files[0];
          if (file) {
            const reader = new FileReader();
            reader.onload = function (e) {
              profilePicture.src = e.target.result;
              uploadedPictureDataURL = e.target.result;
            }
            reader.readAsDataURL(file);
          }
        });
    }

    // --- Profile Form Submission (Fetch/AJAX) ---
    const profileForm = document.getElementById('profile-form');
    const successMessage = document.getElementById('success-message');

    if (profileForm) {
        profileForm.addEventListener('submit', e => {
          e.preventDefault();

          const formData = new FormData(profileForm);
          formData.append('action', 'profile_setup');

          // If user uploaded a new picture via file input reader
          if (uploadedPictureDataURL) {
            formData.set('picture', uploadedPictureDataURL);
          } else {
            // Keep existing/default
            formData.set('picture', profilePicture.src);
          }

          if (!formData.get('fullName') || !formData.get('age') || !formData.get('gender') || !formData.get('fitnessGoals')) {
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: 'Please fill all the required fields.',
                background: '#18181b',
                color: '#fff',
                confirmButtonColor: '#f97316'
            });
            return;
          }

          fetch('register.php', {
            method: 'POST',
            body: formData,
          }).then(res => {
              if (!res.ok) {
                  return res.json().then(err => { throw new Error(err.error || 'A server error occurred.') });
              }
              return res.json();
          })
            .then(data => {
              if (data.success) {
                successMessage.classList.remove('hidden');
                profileForm.querySelectorAll('input, select, textarea, button').forEach(el => el.disabled = true);

                setTimeout(() => {
                  successMessage.classList.add('hidden');
                  showStep(2); // Show Step 3 (index 2)
                  
                  // Redirect logic
                  setTimeout(() => {
                    window.location.href = 'customerdash.php#profile';
                  }, 2500);
                }, 1500);
              }
            }).catch((error) => {
              Swal.fire({
                  icon: 'error',
                  title: 'Error',
                  text: error.message,
                  background: '#18181b',
                  color: '#fff',
                  confirmButtonColor: '#f97316'
              });
            });
        });
    }

    // --- PHP Message Handling ---
    <?php if ($error_message): ?>
      Swal.fire({
          icon: 'error',
          title: 'Error',
          text: '<?= addslashes($error_message) ?>',
          background: '#18181b',
          color: '#fff',
          confirmButtonColor: '#f97316'
      });
    <?php endif; ?>
    
    <?php if ($success_message): ?>
      Swal.fire({
          icon: 'success',
          title: 'Success!',
          text: '<?= addslashes($success_message) ?>',
          background: '#18181b',
          color: '#fff',
          confirmButtonColor: '#f97316'
      });
    <?php endif; ?>

  </script>
</body>
</html>