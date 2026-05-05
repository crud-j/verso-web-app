<?php
// login.php

session_start();
require_once __DIR__ . '/backend/config.php';
require_once __DIR__ . '/backend/notification_helper.php';

require_once __DIR__ . '/backend/csrf.php'; // For CSRF token
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $email = trim($_POST['email'] ?? '');
  $password = $_POST['password'] ?? '';

  if (empty($email) || empty($password)) {
    header('Location: login.php?error=empty');
    exit();
  }

  try {
    $conn = getDbConnection();

    // --- SECURITY: Fetch oauth_provider to handle Google accounts ---
    $stmt = $conn->prepare("SELECT id, fullname, email, password, role, picture, account_status, oauth_provider, email_verified FROM users WHERE email = ? LIMIT 1");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows === 1) {
      $stmt->bind_result($id, $fullname, $email_db, $hashed_password, $role, $picture, $account_status, $oauth_provider, $email_verified);
      $stmt->fetch();

      // --- SECURITY: Check account status first ---
      if ($account_status === 'banned') {
        header('Location: login.php?error=banned');
        exit();
      }
      if ($account_status === 'suspended') {
        header('Location: login.php?error=suspended');
        exit();
      }

      // --- SECURITY: Handle different account types ---
      if ($oauth_provider === 'google' && empty($hashed_password) && $role !== 'admin') {
        $stmt->close();
        $conn->close();
        // Redirect with an error indicating this is a Google account
        header('Location: login.php?error=google_account');
        exit();
      }

      // --- SECURITY: Admin must use local account with a password hash for manual login ---
      if ($role === 'admin' && ($oauth_provider !== 'local' || empty($hashed_password))) {
        $stmt->close();
        $conn->close();
        header('Location: login.php?error=invalid');
        exit();
      }

      // --- FIX: Check if the local account's email is verified. This is the single source of truth for verification. ---
      if ($oauth_provider === 'local' && $email_verified != 1) {
        $stmt->close();
        $conn->close();
        // Redirect with a new error for unverified accounts
        header('Location: login.php?error=not_verified&email=' . urlencode($email));
        exit();
      }

      if (password_verify($password, (string)$hashed_password)) {
        // Regenerate session id to prevent fixation
        session_regenerate_id(true);

        // Set session keys used across the app
        $_SESSION['user_id'] = (int)$id;
        $_SESSION['user_email'] = $email_db;
        $_SESSION['user_fullname'] = $fullname;
        $_SESSION['role'] = $role;
        $_SESSION['user_picture'] = $picture;

        // Log the successful login for admin tracking
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
        $log_stmt = $conn->prepare("INSERT INTO login_history (user_id, ip_address, user_agent) VALUES (?, ?, ?)");
        $log_stmt->bind_param('iss', $id, $ip, $user_agent);
        $log_stmt->execute();
        $log_stmt->close();

        // Notify admin on customer login for real-time tracking
        if ($role === 'customer') {
          $admin_user_id = 1; // Define the admin ID
          $notif_msg = "User '{$fullname}' has just logged in.";
          $notif_admin_stmt = $conn->prepare("INSERT INTO notifications (user_id, type, message, icon, category, is_read) VALUES (?, 'login', ?, 'login', 'System', 0)");
          $notif_admin_stmt->bind_param('is', $admin_user_id, $notif_msg);
          $notif_admin_stmt->execute();
          $notif_admin_stmt->close();
        }

        $stmt->close();
        $conn->close();

        // Role-based redirection
        if ($role === 'admin') {
          header('Location: admindash.php');
        } elseif ($role === 'trainer') {
          header('Location: trainerdash/trainerdashboard.php');
        } else {
          header('Location: customerdash.php');
        }
        exit();
      } else {
        $stmt->close();
        $conn->close();
        header('Location: login.php?error=invalid');
        exit();
      }
    } else {
      $stmt->close();
      $conn->close();
      header('Location: login.php?error=invalid');
      exit();
    }
  } catch (Exception $e) {
    error_log('Login error: ' . $e->getMessage());
    header('Location: login.php?error=1');
    exit();
  }
} else {
  // Show login form or handle GET request (existing HTML below)
}
?>
<?php
// --- UI: Handle error messages from the URL ---
$error_message = '';
if (isset($_GET['error'])) {
  switch ($_GET['error']) {
    case 'invalid':
      $error_message = 'Invalid email or password. Please try again.';
      break;
    case 'banned':
      $error_message = 'This account has been banned.';
      break;
    case 'suspended':
      $error_message = 'This account is temporarily suspended.';
      break;
    case 'google_account':
      $error_message = 'This email is linked to a Google account. Please use the "Continue with Google" button.';
      break;
    case 'not_verified':
      $email = htmlspecialchars($_GET['email'] ?? '');
      $error_message = "Your account is not verified. <a href='verify_otp.php?email={$email}' class='font-bold underline hover:text-white'>Click here to verify.</a>";
      break;
    case 'google_oauth':
      $oauth_msg = trim((string)($_GET['msg'] ?? ''));
      $error_message = !empty($oauth_msg)
        ? 'Google sign-in failed: ' . $oauth_msg
        : 'Google sign-in failed. Please try again.';
      break;
  }
}

// --- UI: Handle success messages ---
$success_message = '';
if (isset($_GET['success'])) {
  if ($_GET['success'] === 'google_signup') {
    $email = htmlspecialchars($_GET['email'] ?? '');
    $success_message = "Registration successful! We've sent a verification link to <strong>{$email}</strong>. Please check your inbox (and spam folder) to complete your sign-up.";
  }
}

// Generate a CSRF token for the forgot password form
$csrf_token = csrf_generate();
function e($str)
{
  return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8" />
  <meta content="width=device-width, initial-scale=1.0" name="viewport" />
  <title>Verso Gym - Login</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700&family=Space+Grotesk:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  
  <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet" />
  
  <script src="https://cdn.tailwindcss.com?plugins=forms"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

  <script>
    tailwind.config = {
      darkMode: "class",
      theme: {
        extend: {
          fontFamily: {
            sans: ['"Plus Jakarta Sans"', "sans-serif"],
            display: ['"Space Grotesk"', "sans-serif"],
          },
          colors: {
            primary: {
              DEFAULT: "#FF4500", // Orange Red
              glow: "#ff5e1f",
            },
            dark: {
              surface: "#121212",
              deep: "#050505",
            }
          },
          animation: {
            blob: "blob 20s infinite",
            'scroll-y': 'scrollY 40s linear infinite',
            'fade-in': 'fadeIn 0.6s ease-out forwards',
            'slide-up': 'slideUp 0.8s cubic-bezier(0.16, 1, 0.3, 1) forwards',
          },
          keyframes: {
            blob: {
              "0%": { transform: "translate(0px, 0px) scale(1)" },
              "33%": { transform: "translate(30px, -50px) scale(1.1)" },
              "66%": { transform: "translate(-20px, 20px) scale(0.9)" },
              "100%": { transform: "translate(0px, 0px) scale(1)" },
            },
            scrollY: {
              "0%": { transform: "translateY(0)" },
              "100%": { transform: "translateY(-50%)" },
            },
            fadeIn: {
              "0%": { opacity: "0" },
              "100%": { opacity: "1" },
            },
            slideUp: {
              "0%": { opacity: "0", transform: "translateY(40px)" },
              "100%": { opacity: "1", transform: "translateY(0)" },
            }
          },
        },
      },
    };
  </script>

  <style>
    /* Reset & Layout locking */
    body, html {
      margin: 0;
      padding: 0;
      height: 100vh;
      width: 100vw;
      overflow: hidden; /* No scrollbars */
      background-color: #050505;
      color: white;
    }

    /* Ambient Background Effects */
    .ambient-light {
      position: absolute;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      overflow: hidden;
      z-index: 0;
      pointer-events: none;
    }

    .orb {
      position: absolute;
      border-radius: 50%;
      filter: blur(100px);
      opacity: 0.4;
      animation: blob 20s infinite;
    }

    .orb-1 { top: -10%; left: -10%; width: 50vw; height: 50vw; background: #FF4500; animation-delay: 0s; }
    .orb-2 { bottom: -10%; right: -10%; width: 40vw; height: 40vw; background: #5b21b6; animation-delay: 2s; }
    .orb-3 { top: 40%; left: 40%; width: 30vw; height: 30vw; background: #be123c; opacity: 0.2; animation-delay: 4s; }

    /* Noise Texture */
    .noise-overlay {
      position: absolute;
      inset: 0;
      background: url("data:image/svg+xml,%3Csvg viewBox='0 0 400 400' xmlns='http://www.w3.org/2000/svg'%3E%3Cfilter id='noiseFilter'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.9' numOctaves='3' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23noiseFilter)' opacity='0.05'/%3E%3C/svg%3E");
      opacity: 0.4;
      z-index: 1;
      pointer-events: none;
    }

    /* The Glass Card */
    .glass-panel {
      background: rgba(20, 20, 20, 0.4);
      backdrop-filter: blur(20px);
      -webkit-backdrop-filter: blur(20px);
      border: 1px solid rgba(255, 255, 255, 0.05);
      border-top: 1px solid rgba(255, 255, 255, 0.1);
      box-shadow: 0 0 0 1px rgba(0,0,0,0.2), 0 20px 40px -10px rgba(0,0,0,0.6);
    }

    /* Smooth Input Handling */
    .input-wrapper {
      position: relative;
    }

    .premium-input {
      background: rgba(255, 255, 255, 0.03);
      border: 1px solid rgba(255, 255, 255, 0.08);
      color: white;
      transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .premium-input:focus {
      background: rgba(255, 255, 255, 0.08);
      border-color: #FF4500;
      box-shadow: 0 0 30px -10px rgba(255, 69, 0, 0.3);
      transform: translateY(-2px);
    }

    .input-icon {
      transition: color 0.3s ease;
    }
    
    .premium-input:focus ~ .input-icon {
      color: #FF4500;
    }

    /* Vertical Marquee (The replacement for scrollable slider) */
    .marquee-column {
      display: flex;
      flex-direction: column;
      gap: 1.5rem;
      width: 100%;
    }
    
    .marquee-image {
      width: 100%;
      height: 300px;
      object-fit: cover;
      border-radius: 16px;
      opacity: 0.6;
      filter: grayscale(100%);
      transition: all 0.5s ease;
    }
    
    .marquee-image:hover {
      opacity: 1;
      filter: grayscale(0%);
    }

    /* Glowing Button */
    .btn-glow {
      background: linear-gradient(135deg, #FF4500, #ff6b3d);
      position: relative;
      overflow: hidden;
      transition: all 0.3s ease;
    }
    
    .btn-glow:hover {
      box-shadow: 0 0 30px rgba(255, 69, 0, 0.5);
      transform: scale(1.02);
    }

    /* Custom Scrollbar for inner content if absolutely needed on tiny screens */
    ::-webkit-scrollbar { width: 4px; }
    ::-webkit-scrollbar-thumb { background: #333; border-radius: 4px; }
  </style>
</head>

<body class="antialiased">

  <div class="ambient-light">
    <div class="orb orb-1"></div>
    <div class="orb orb-2"></div>
    <div class="orb orb-3"></div>
  </div>
  <div class="noise-overlay"></div>

  <a href="index.php" class="fixed top-6 left-6 z-50 flex items-center gap-3 px-5 py-3 rounded-full bg-black/20 border border-white/10 text-sm font-medium text-white/70 hover:text-white hover:bg-black/40 hover:border-white/20 transition-all backdrop-blur-md group">
    <span class="material-icons text-lg group-hover:-translate-x-1 transition-transform">arrow_back</span>
    <span class="font-display tracking-wide">BACK</span>
  </a>

  <main class="relative z-10 w-screen h-screen grid grid-cols-1 lg:grid-cols-12 overflow-hidden">

    <div class="hidden lg:block lg:col-span-7 relative h-full overflow-hidden border-r border-white/5">
      <div class="absolute inset-0 z-20 bg-gradient-to-t from-[#050505] via-transparent to-[#050505]"></div>
      <div class="absolute inset-0 z-20 bg-gradient-to-r from-[#050505]/50 via-transparent to-[#050505]/10"></div>
      
      <div class="absolute bottom-20 left-20 z-30 max-w-2xl animate-slide-up">
        <h1 class="font-display text-7xl font-bold leading-tight mb-6 tracking-tight">
          Redefine <br>
          <span class="text-transparent bg-clip-text bg-gradient-to-r from-primary to-orange-300">Your Limits.</span>
        </h1>
        <p class="text-xl text-gray-400 font-light leading-relaxed border-l-2 border-primary pl-6">
          Experience the next evolution of fitness. Precision equipment, elite coaching, and a community that pushes you further.
        </p>
      </div>

      <div class="w-full h-[200%] animate-scroll-y opacity-40">
        <div class="grid grid-cols-2 gap-6 p-6">
          <div class="marquee-column pt-20">
            <img src="img/gallery-1.jpg" class="marquee-image">
            <img src="img/gallery-2.jpg" class="marquee-image">
            <img src="img/hero-1.png" class="marquee-image">
            <img src="img/gallery-3.jpg" class="marquee-image">
             <img src="img/gallery-1.jpg" class="marquee-image">
          </div>
          <div class="marquee-column">
            <img src="img/gallery-4.jpg" class="marquee-image">
            <img src="img/gallery-2.jpg" class="marquee-image">
            <img src="img/gallery-3.jpg" class="marquee-image">
            <img src="img/hero-1.png" class="marquee-image">
             <img src="img/gallery-4.jpg" class="marquee-image">
          </div>
        </div>
      </div>
    </div>

    <div class="col-span-1 lg:col-span-5 h-full flex items-center justify-center p-6 lg:p-12 relative">
      
      <div class="w-full max-w-md animate-slide-up" style="animation-delay: 0.2s;">
        
        <div class="text-center mb-10">
          <div class="w-20 h-20 flex items-center justify-center mx-auto mb-6 shadow-2xl">
            <img class="w-20 h-20 object-contain drop-shadow-lg" src="img/logo.png" alt="Logo">
          </div>
          <h2 class="text-3xl font-display font-bold text-white tracking-tight">Welcome Back</h2>
          <p class="text-gray-500 mt-2 font-light">Access your dashboard</p>
        </div>

        <?php if ($error_message): ?>
          <div class="mb-6 p-4 rounded-xl bg-red-500/10 border border-red-500/20 text-red-200 flex items-center gap-3 text-sm backdrop-blur-sm">
            <span class="material-icons text-base">error_outline</span>
            <?= htmlspecialchars($error_message) ?>
          </div>
        <?php endif; ?>

        <?php if ($success_message): ?>
          <div class="mb-6 p-4 rounded-xl bg-green-500/10 border border-green-500/20 text-green-200 flex items-center gap-3 text-sm backdrop-blur-sm">
            <span class="material-icons text-base">check_circle</span>
            <?= $success_message ?>
          </div>
        <?php endif; ?>

        <div class="glass-panel p-8 rounded-3xl">
          <form action="login.php" method="POST" class="space-y-5">
            
            <div class="input-wrapper group">
              <label class="block text-xs font-semibold text-gray-500 uppercase tracking-widest mb-1.5 ml-1 group-focus-within:text-primary transition-colors">Email</label>
              <div class="relative">
                <input id="email" name="email" type="email" required placeholder="Enter your Email Address" autocomplete="username"
                  class="premium-input w-full rounded-xl py-3.5 pl-11 pr-4 text-sm placeholder-gray-600 focus:outline-none" />
                <span class="material-icons input-icon absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-600 text-[20px]">alternate_email</span>
              </div>
            </div>

            <div class="input-wrapper group">
              <div class="flex justify-between items-center mb-1.5 ml-1">
                <label class="block text-xs font-semibold text-gray-500 uppercase tracking-widest group-focus-within:text-primary transition-colors">Password</label>
                <button type="button" id="forgot-password-btn" class="text-xs text-blue-400 hover:text-white transition-colors">Forgot Password?</button>
              </div>
              <div class="relative">
                <input id="password" name="password" type="password" required placeholder="••••••••" autocomplete="current-password"
                  class="premium-input w-full rounded-xl py-3.5 pl-11 pr-4 text-sm placeholder-gray-600 focus:outline-none" />
                <span class="material-icons input-icon absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-600 text-[20px]">lock_open</span>
              </div>
            </div>

            <button type="submit" class="btn-glow w-full text-white font-bold py-4 px-6 rounded-xl flex items-center justify-center gap-2 mt-4">
              <span class="tracking-wide">Sign In</span>
              <span class="material-icons text-sm">arrow_forward</span>
            </button>
          </form>

          <div class="relative my-6">
            <div class="absolute inset-0 flex items-center">
              <div class="w-full border-t border-white/10"></div>
            </div>
            <div class="relative flex justify-center text-xs">
              <span class="bg-[#1c1c1c] px-3 text-gray-500 rounded-full">Or</span>
            </div>
          </div>

          <a href="auth_google.php?action=login" class="flex items-center justify-center gap-3 w-full py-3 rounded-xl bg-white text-black font-semibold hover:bg-gray-200 transition-all active:scale-95">
            <img src="https://www.svgrepo.com/show/475656/google-color.svg" alt="Google" class="w-5 h-5" />
            <span>Continue with Google</span>
          </a>
        </div>

        <p class="text-center text-sm text-gray-500 mt-8">
          Not a member yet? <a href="register.php" class="text-white hover:text-primary transition-colors font-medium">Create an account</a>
        </p>

      </div>
    </div>

  </main>

  <div id="forgot-password-modal" class="fixed inset-0 z-[100] hidden">
    <div id="modal-backdrop" class="absolute inset-0 bg-black/80 backdrop-blur-md opacity-0 transition-opacity duration-300"></div>
    
    <div class="absolute inset-0 flex items-center justify-center p-4">
      <div id="modal-content" class="glass-panel w-full max-w-md p-10 rounded-3xl scale-90 opacity-0 transition-all duration-300 relative">
        
        <button id="close-modal-btn" class="absolute top-4 right-4 text-gray-500 hover:text-white transition-colors p-2">
          <span class="material-icons">close</span>
        </button>

        <div class="text-center mb-8">
          <div class="w-14 h-14 bg-primary/10 rounded-full flex items-center justify-center mx-auto mb-4 text-primary">
             <span class="material-icons text-2xl">vpn_key</span>
          </div>
          <h2 class="text-2xl font-display font-bold text-white">Reset Password</h2>
          <p class="text-gray-400 text-sm mt-2">Enter your email to receive recovery instructions.</p>
        </div>

        <form id="forgot-password-form" class="space-y-6">
          <div class="input-wrapper">
             <div class="relative">
              <input id="email-username" type="text" name="query" placeholder="Email address or username" required 
                class="premium-input w-full rounded-xl py-4 pl-12 pr-4 text-sm placeholder-gray-600 focus:outline-none" />
              <span class="material-icons input-icon absolute left-4 top-1/2 -translate-y-1/2 text-gray-600">person_search</span>
            </div>
          </div>
          
          <button type="submit" class="btn-glow w-full text-white font-bold py-4 px-6 rounded-xl">
            Send Reset Link
          </button>
        </form>
      </div>
    </div>
  </div>

  <script>
    // Smooth Modal Logic
    const modal = document.getElementById('forgot-password-modal');
    const backdrop = document.getElementById('modal-backdrop');
    const content = document.getElementById('modal-content');
    const openBtn = document.getElementById('forgot-password-btn');
    const closeBtn = document.getElementById('close-modal-btn');
    const form = document.getElementById('forgot-password-form');

    function openModal() {
      modal.classList.remove('hidden');
      // Force reflow
      void modal.offsetWidth; 
      backdrop.classList.remove('opacity-0');
      content.classList.remove('opacity-0', 'scale-90');
      content.classList.add('scale-100');
    }

    function closeModal() {
      backdrop.classList.add('opacity-0');
      content.classList.remove('scale-100');
      content.classList.add('opacity-0', 'scale-90');
      setTimeout(() => {
        modal.classList.add('hidden');
      }, 300);
    }

    openBtn.addEventListener('click', openModal);
    closeBtn.addEventListener('click', closeModal);
    backdrop.addEventListener('click', closeModal);

    // Form Handling (Preserving your Logic)
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const formData = new FormData(form);
      formData.append('action', 'forgot_password');
      formData.append('csrf_token', '<?= e($csrf_token) ?>'); // PHP Token

      const btn = form.querySelector('button');
      const originalText = btn.innerText;
      btn.innerText = 'Sending...';
      btn.classList.add('opacity-70', 'cursor-not-allowed');

      try {
        const response = await fetch('api.php', { method: 'POST', body: formData });
        const data = await response.json();
        
        Swal.fire({
          title: 'Check your email',
          text: data.message,
          icon: 'success',
          background: '#121212',
          color: '#fff',
          confirmButtonColor: '#FF4500'
        });
        closeModal();
      } catch (err) {
        Swal.fire({
          title: 'Error',
          text: 'Could not connect to server.',
          icon: 'error',
          background: '#121212',
          color: '#fff',
          confirmButtonColor: '#FF4500'
        });
      } finally {
        btn.innerText = originalText;
        btn.classList.remove('opacity-70', 'cursor-not-allowed');
      }
    });
  </script>
</body>
</html>