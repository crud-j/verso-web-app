<?php
// index.php (updated header/auth area)
// Start session and optionally fetch user info for the header dropdown
session_start();
require_once __DIR__ . '/backend/csrf.php';
require_once __DIR__ . '/config.php';

// Fetch testimonials for the scroller
$testimonials = [];
try {
    $conn_testimonials = getDbConnection();
    // Fetch approved testimonials, joining with users table to get names and pictures
    $stmt_testimonials = $conn_testimonials->prepare("
        SELECT tr.rating, tr.feedback, u.fullname, u.picture 
        FROM trainer_ratings tr
        JOIN users u ON tr.user_id = u.id
        WHERE tr.status = 'approved'
        ORDER BY tr.created_at DESC LIMIT 10
    ");
    $stmt_testimonials->execute();
    $testimonials = $stmt_testimonials->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_testimonials->close();
    $conn_testimonials->close();
} catch (Exception $e) { /* Ignore DB errors on the public page */ }

// NEW: If no dynamic testimonials are found, use a default set.
if (empty($testimonials)) {
    $testimonials = [
        [
            'fullname' => 'Diego S.',
            'picture' => 'img/profile-placeholder-1.jpg',
            'rating' => 5,
            'feedback' => 'Allynah transformed my deadlift from 80 kg to 120 kg in 3 months!'
        ],
        [
            'fullname' => 'Lara M.',
            'picture' => 'img/profile-placeholder-2.jpg',
            'rating' => 5,
            'feedback' => 'Shin’s rugby drills are brutal but incredibly effective.'
        ],
        [
            'fullname' => 'Paolo G.',
            'picture' => 'img/profile-placeholder-3.jpg',
            'rating' => 5,
            'feedback' => 'Best decision I made for my fitness journey.'
        ]
    ];
}
// Fetch trainers for both the booking dropdown and the "Meet Our Trainers" section
$trainers_for_dropdown = [];
$all_trainers_for_display = [];
try {
  $conn = getDbConnection();
  // Fetch all trainer data for the display section, joining with users for more details if needed in the future.
  $stmt = $conn->prepare("SELECT id, name, specialty, bio, picture FROM trainers ORDER BY name ASC");
  $stmt->execute();
  $result = $stmt->get_result();
  while ($row = $result->fetch_assoc()) {
    $all_trainers_for_display[] = $row;
  }
  $stmt->close();
  $conn->close();
} catch (Exception $e) {
  // Ignore errors; dropdown will be empty
}

$logged_in = false;
$user_name = '';
$user_avatar = 'https://ui-avatars.com/api/?name=Guest&background=f97316&color=fff';

if (isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] > 0) {
  $logged_in = true;
  $user_name = $_SESSION['user_fullname'] ?? '';
  $user_id = (int)$_SESSION['user_id'];

  // Try to get picture/email from DB (best-effort)
  try {
    $conn = getDbConnection();
    $stmt = $conn->prepare("SELECT picture, email FROM users WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if ($row) {
      if (!empty($row['picture'])) $user_avatar = $row['picture'];
      if (empty($user_name) && !empty($row['email'])) $user_name = explode('@', $row['email'])[0];
    }
    $stmt->close();
    $conn->close();
  } catch (Throwable $e) {
    // ignore DB errors; default avatar/name will be used
  }
}

// Generate CSRF token for the public chatbot
if (empty($_SESSION['csrf_token'])) {
    csrf_generate();
}
$csrf_token = $_SESSION['csrf_token'];
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>VersoGym — Home</title>
  <!-- CSS (relative paths for localhost) -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
  <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
  <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
  <script>
    AOS.init({
      duration: 1000,
      once: true
    });

    // Handle booking/contact feedback from URL parameters
    document.addEventListener('DOMContentLoaded', function() {
      const urlParams = new URLSearchParams(window.location.search);
      if (urlParams.has('booking_success')) {
        Swal.fire({
          icon: 'success',
          title: 'Booking Successful!',
          text: 'Your session has been booked. We will confirm the details shortly.',
          background: '#1a1a1a',
          color: '#fff',
          confirmButtonColor: '#ff4500'
        });
      } else if (urlParams.has('booking_error')) {
        const error = urlParams.get('booking_error') || 'An unknown error occurred.';
        Swal.fire('Booking Failed', error.replace(/_/g, ' '), 'error');
      }
    });
  </script>

  <!-- Tailwind CSS for About Us, Services, and Membership -->
  <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
  <link href="https://fonts.googleapis.com" rel="preconnect" />
  <link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect" />
  <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;500;700&display=swap" rel="stylesheet" />
  <link href="https://fonts.googleapis.com/css2?family=Lexend:wght@400;500;700;900&family=Noto+Sans:wght@400;500;700;900&display=swap" rel="stylesheet" />
  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined" rel="stylesheet" />

  <!-- SweetAlert2 for better alerts -->
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

  <!-- Alpine.js for Chatbot -->
  <script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>

  <!-- Inline Styles and Scripts -->
  <style>
    :root {
      --glow-color: #ff3300;
    }

    .parallax {
      background-image: url('https://images.unsplash.com/photo-1549060279-7e168fcee0c2?q=80&w=2670&auto=format&fit=crop&ixlib=rb-4.0.3&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D');
      background-attachment: fixed;
      background-position: center;
      background-repeat: no-repeat;
      background-size: cover;
    }

    .service-card:hover {
      box-shadow: 0 0 40px 10px var(--glow-color);
    }

    .card-content-bg {
      background: linear-gradient(90deg, rgba(26, 26, 26, 0.6) 0%, rgba(42, 42, 42, 1) 50%, rgba(26, 26, 26, 0.6) 100%);
    }

    .service-card-inner {
      background: linear-gradient(to right, rgba(26, 26, 26, 0.2), rgba(42, 42, 42, 0.9), rgba(26, 26, 26, 0.2));
      background-color: #1a1a1a99;
      backdrop-filter: blur(5px);
    }

    .trainer-card {
      background-size: cover;
      background-position: center;
    }

    .backdrop-blur-sm {
      backdrop-filter: blur(4px);
    }

    .group:hover .group-hover\:backdrop-blur-md {
      backdrop-filter: blur(16px);
    }

    .group:hover .group-hover\:scale-105 {
      transform: scale(1.05);
    }

    @keyframes fadeIn {
      0% {
        opacity: 0;
      }

      100% {
        opacity: 1;
      }
    }

    @keyframes blob {
      0% {
        transform: translateY(0) scale(1);
      }

      100% {
        transform: translateY(-20px) scale(1.1);
      }
    }

    @keyframes blob-bounce {

      0%,
      100% {
        transform: translateY(-5%) translateX(5%) scale(1);
      }

      50% {
        transform: translateY(5%) translateX(-5%) scale(1.1);
      }
    }

    .blob-1 {
      animation: blob-bounce 10s infinite ease-in-out;
    }

    .blob-2 {
      animation: blob-bounce 12s infinite ease-in-out;
      animation-delay: -3s;
    }

    .blob-3 {
      animation: blob-bounce 14s infinite ease-in-out;
      animation-delay: -6s;
    }

    .membership-parallax {
      background-image: url('https://images.unsplash.com/photo-1593079831268-3381b0db4a77?q=80&w=2670&auto=format&fit=crop&ixlib=rb-4.0.3&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D');
      background-attachment: fixed;
      background-position: center;
      background-repeat: no-repeat;
      background-size: cover;
    }

    html {
      scroll-behavior: smooth;
    }

    .tooltip-glow {
      box-shadow: 0 0 15px 3px var(--glow-color);
    }

    /* === Glassmorphism Styles from Dashboard === */
    .glassy {
      position: relative;
      background: rgba(255, 255, 255, 0.05);
      -webkit-backdrop-filter: blur(10px);
      backdrop-filter: blur(10px);
      border-radius: 12px;
      border: 1px solid rgba(255, 255, 255, 0.1);
      overflow: hidden;
      transition: transform 0.3s ease, box-shadow 0.3s ease;
    }

    .glassy::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background: radial-gradient(circle at top left, rgba(255, 69, 0, 0.15), transparent 60%),
        radial-gradient(circle at bottom right, rgba(255, 99, 71, 0.15), transparent 60%);
      opacity: 0;
      transition: opacity 0.5s ease-in-out;
      pointer-events: none;
      z-index: 0;
    }

    .glassy:hover::before {
      opacity: 1;
    }

    .glassy:hover {
      transform: translateY(-4px);
      box-shadow: 0 8px 30px rgba(0, 0, 0, 0.2);
    }

    .btn-hover:hover {
      transform: translateY(-2px);
      box-shadow: 0 4px 20px rgba(255, 69, 0, 0.3);
    }


    /* === Glassmorphism Enhancements === */
    .glassy {
      border: 1px solid transparent;
      background-clip: padding-box;
    }

    .glassy::after {
      content: '';
      position: absolute;
      inset: 0;
      border-radius: 12px;
      padding: 1px;
      background: linear-gradient(135deg, #FF4500, #FF6347);
      -webkit-mask: linear-gradient(#fff 0 0) content-box, linear-gradient(#fff 0 0);
      mask: linear-gradient(#fff 0 0) content-box, linear-gradient(#fff 0 0);
      -webkit-mask-composite: xor;
      mask-composite: exclude;
      pointer-events: none;
    }

    .glassy:hover {
      transform: translateY(-8px) scale(1.02);
      box-shadow: 0 12px 40px rgba(0, 0, 0, 0.3);
    }

    /* Button glow */
    .btn-hover:hover {
      box-shadow: 0 0 15px rgba(255, 69, 0, 0.6),
        0 0 30px rgba(255, 99, 71, 0.4);
    }

    /* Section title underline */
    .section-title {
      display: inline-block;
      position: relative;
      font-weight: 800;
    }

    .section-title::after {
      content: '';
      position: absolute;
      left: 0;
      bottom: -6px;
      width: 100%;
      height: 3px;
      border-radius: 2px;
      background: linear-gradient(90deg, #FF4500, #FF6347, #FF4500);
      background-size: 200% 100%;
      animation: gradient-move 3s linear infinite;
    }

    @keyframes gradient-move {
      0% {
        background-position: 0% 50%;
      }

      100% {
        background-position: 200% 50%;
      }
    }

    #coaching {
      box-shadow: 0 0 100px rgba(0, 0, 0, 0.5);
    }



    #pricing,
    #booking,
    #contact {
      background: #000;
      padding: 8rem 1rem;
      border-radius: 1px;
      margin-bottom: 1rem;
      position: relative;
      z-index: 1;
    }

    /* Back to Top button with gradient pulse */
    #backToTop {
      background: linear-gradient(135deg, #FF4500, #FF6347);
      animation: pulseGradient 2s infinite;
    }

    @keyframes pulseGradient {
      0% {
        box-shadow: 0 0 10px rgba(255, 69, 0, 0.4);
      }

      50% {
        box-shadow: 0 0 25px rgba(255, 99, 71, 0.7);
      }

      100% {
        box-shadow: 0 0 10px rgba(255, 69, 0, 0.4);
      }
    }

    /* Nav Link Underline */
    .nav-link-underline {
      position: relative;
      transition: color 0.3s, letter-spacing 0.3s;
    }

    .nav-link-underline::after {
      content: '';
      position: absolute;
      left: 50%;
      bottom: -0.5rem;
      height: 3px;
      width: 0;
      transform: translateX(-50%);
      border-radius: 0.375rem;
      background-image: linear-gradient(to right, #ef3b1b, #ff6b3a);
      opacity: 0;
      transition: all 0.3s;
    }

    .nav-link-underline:hover::after,
    .nav-link.active::after {
      width: 100%;
      opacity: 1;
    }

    .nav-link-underline:hover {
      letter-spacing: 0.05em;
    }

    .nav-link.active {
      color: #ff4500;
      /* text-orange-400 */
      font-weight: 700;
      /* font-bold */
    }

    /* FAQ Accordion */
    .faq-item.active {
      background: rgba(255, 100, 0, 0.1);
      border-color: rgba(255, 100, 0, 0.4);
    }

    .faq-answer {
      max-height: 0;
      overflow: hidden;
      transition: max-height 0.4s ease-out, padding 0.4s ease-out;
      padding: 0 1.5rem;
      color: #d1d5db; /* text-gray-300 */
    }

    .faq-answer.open {
      padding: 0 1.5rem 1.5rem 1.5rem;
    }

    .faq-toggle .faq-icon {
      transition: transform 0.3s ease-in-out;
    }

    .faq-toggle.active .faq-icon {
      transform: rotate(180deg);
    }

    /* Calendar Day Styles */
    .calendar-day {
      transition: all 0.2s ease-in-out;
    }
    .calendar-day:hover:not(.day-selected):not(.day-disabled) {
      background-color: rgba(249, 115, 22, 0.2);
      transform: scale(1.1);
      color: white;
    }

    .day-selected {
      background-color: #ff4500 !important;
      color: white !important;
    }

    @keyframes pulse-slow {

      0%,
      100% {
        box-shadow: 0 0 25px rgba(249, 115, 22, 0.4), 0 0 50px rgba(249, 115, 22, 0.2);
      }

      50% {
        box-shadow: 0 0 40px rgba(249, 115, 22, 0.7), 0 0 80px rgba(249, 115, 22, 0.4);
      }
    }

    .animate-pulse-slow {
      animation: pulse-slow 3s ease-in-out infinite;
    }
  </style>
  <script>
    tailwind.config = {
      darkMode: "class",
      theme: {
        extend: {
          colors: {
            "primary": "#ff4500",
            "primary-light": "#ff6a33",
            "background-light": "#f1f5f9",
            "background-dark": "#0f172a",
            "brand-orange": "#ff4500",
            "brand-dark": "#1A1A1A",
            "brand-light-gray": "#D3D3D3",

          },
          fontFamily: {
            "display": ["Space Grotesk", "Lexend", "sans-serif"]
          },
          borderRadius: {
            "DEFAULT": "0.5rem",
            "lg": "0.75rem",
            "xl": "1rem",
            "full": "9999px"
          },
          animation: {
            'fade-in-up': 'fadeInUp 0.8s ease-out forwards',
            'fade-in': 'fadeIn 0.8s ease-out forwards'
          },
          boxShadow: {
            'glass': '0 4px 30px rgba(0, 0, 0, 0.1)',
            'glass-dark': '0 4px 30px rgba(0, 0, 0, 0.2)'
          },
          keyframes: {
            fadeInUp: {
              '0%': {
                opacity: '0',
                transform: 'translateY(20px)'
              },
              '100%': {
                opacity: '1',
                transform: 'translateY(0)'
              },
            },
            fadeIn: {
              '0%': {
                opacity: '0'
              },
              '100%': {
                opacity: '1'
              },
            },
          },
        },
      },
    }
  </script>

</head>

<body class="font-display text-gray-300 antialiased relative" style="background-color: #000; background-image: radial-gradient(at 20% 20%, hsla(0, 0%, 0%, 0.10) 0px, transparent 50%), radial-gradient(at 80% 20%, hsla(0, 0%, 0%, 0.10) 0px, transparent 50%), radial-gradient(at 80% 80%, hsla(0, 0%, 0%, 0.10) 0px, transparent 50%), radial-gradient(at 20% 80%, hsla(0, 0%, 0%, 0.10) 0px, transparent 50%);">
  <!-- ---------- HEADER ---------- -->
 <header id="site-header" class="fixed top-0 left-0 right-0 z-50 transition-all duration-500 py-4 border-b border-transparent">
    
    <div class="max-w-[1200px] mx-auto px-6 flex items-center justify-between">
        
        <a href="index.php" class="group flex items-center gap-3 text-white font-bold select-none">
            <div class="relative w-10 h-10 flex items-center justify-center">
              <img src="img\logo.png" alt="Logo" class="w-10 h-10 object-contain">
            </div>
            <div class="flex flex-col leading-none">
                <span class="font-black text-xl tracking-wide uppercase">Verso<span class="text-transparent bg-clip-text bg-gradient-to-r from-orange-400 to-red-500">Gym</span></span>
                <span class="text-[9px] text-gray-400 font-medium tracking-[0.2em] uppercase group-hover:text-white transition-colors">Est. 2024</span>
            </div>
        </a>

        <nav class="hidden md:block">
            <ul class="flex items-center gap-8">
                <?php 
                $navItems = [
                    '#home' => 'Home', 
                    '#about' => 'About', 
                    '#services' => 'Services', 
                    '#coaching' => 'Trainers', 
                    '#membership' => 'Plans'
                ];
                foreach ($navItems as $link => $label): ?>
                    <li>
                        <a href="<?= $link ?>" class="relative group py-2 text-sm font-medium text-gray-300 transition-colors hover:text-white">
                            <?= $label ?>
                            <span class="absolute bottom-0 left-0 h-[2px] w-0 bg-orange-500 transition-all duration-300 group-hover:w-full box-shadow-[0_0_8px_orange]"></span>
                        </a>
                    </li>
                <?php endforeach; ?>
                <li>
                    <a href="#booking" class="text-sm font-bold text-orange-500 hover:text-orange-400 transition-colors">Book Now</a>
                </li>
            </ul>
        </nav>

        <div class="hidden md:flex items-center gap-4">
            <?php if ($logged_in): ?>
                <div class="relative" id="user-dropdown-root">
                    <button id="user-dropdown-toggle" type="button" class="group flex items-center gap-3 rounded-full bg-white/5 border border-white/10 pl-1 pr-4 py-1 hover:bg-white/10 hover:border-orange-500/30 transition-all duration-300">
                        <img class="w-9 h-9 rounded-full object-cover ring-2 ring-transparent group-hover:ring-orange-500/50 transition-all" src="<?php echo htmlspecialchars($user_avatar ?? 'default-avatar.png'); ?>" alt="User">
                        <div class="text-left hidden lg:block">
                            <p class="text-xs font-bold text-white leading-none mb-0.5"><?php echo htmlspecialchars($user_name ?: 'Member'); ?></p>
                            <p class="text-[10px] text-gray-400 uppercase tracking-wider">Online</p>
                        </div>
                        <span class="material-symbols-outlined text-gray-400 group-hover:text-orange-500 text-lg transition-transform group-aria-expanded:rotate-180">expand_more</span>
                    </button>

                    <div id="user-dropdown-menu" class="hidden absolute right-0 mt-3 w-56 origin-top-right rounded-2xl border border-white/10 bg-[#0a0a0a]/90 backdrop-blur-xl shadow-[0_0_30px_rgba(0,0,0,0.5)] p-2 z-50 transform transition-all duration-200 opacity-0 scale-95">
                        <div class="px-3 py-2 border-b border-white/5 mb-1">
                            <p class="text-xs text-gray-500 uppercase tracking-wider">Account</p>
                        </div>
                        <a href="customerdash.php" class="flex items-center gap-3 px-3 py-2.5 text-sm text-gray-300 hover:text-white hover:bg-white/10 rounded-xl transition-colors">
                            <span class="material-symbols-outlined text-lg">dashboard</span> Dashboard
                        </a>
                        <a href="profile.php" class="flex items-center gap-3 px-3 py-2.5 text-sm text-gray-300 hover:text-white hover:bg-white/10 rounded-xl transition-colors">
                            <span class="material-symbols-outlined text-lg">settings</span> Settings
                        </a>
                        <div class="border-t border-white/5 my-1"></div>
                        <a href="customerdash.php?action=logout" class="flex items-center gap-3 px-3 py-2.5 text-sm text-red-400 hover:text-red-300 hover:bg-red-500/10 rounded-xl transition-colors">
                            <span class="material-symbols-outlined text-lg">logout</span> Logout
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <a href="login.php" class="text-sm font-bold text-white hover:text-orange-500 transition-colors">Log In</a>
                <a href="register.php" class="relative overflow-hidden rounded-full bg-white text-black px-6 py-2.5 text-xs font-black uppercase tracking-widest hover:bg-gray-200 transition-all shadow-[0_0_20px_rgba(255,255,255,0.2)] group">
                    <span class="relative z-10">Join Now</span>
                </a>
            <?php endif; ?>
        </div>

        <button id="mobile-menu-button" class="md:hidden relative z-50 p-2 text-white hover:text-orange-500 transition-colors">
            <span class="material-symbols-outlined text-3xl" id="menu-icon">menu</span>
        </button>

    </div>

    <nav id="mobile-menu" class="fixed inset-0 z-40 bg-black/95 backdrop-blur-xl flex flex-col items-center justify-center gap-6 opacity-0 pointer-events-none transition-all duration-300 md:hidden">
        
        <?php foreach ($navItems as $link => $label): ?>
            <a href="<?= $link ?>" class="mobile-link text-2xl font-bold text-gray-400 hover:text-white hover:scale-105 transition-all"><?= $label ?></a>
        <?php endforeach; ?>
        
        <div class="w-16 h-[1px] bg-white/10 my-4"></div>

        <?php if ($logged_in): ?>
            <a href="customerdash.php" class="text-lg font-medium text-white">Dashboard</a>
            <a href="customerdash.php?action=logout" class="text-lg font-medium text-red-500">Sign Out</a>
        <?php else: ?>
            <a href="login.php" class="text-lg font-medium text-white">Log In</a>
            <a href="register.php" class="px-8 py-3 bg-orange-600 rounded-full text-white font-bold uppercase tracking-widest shadow-lg shadow-orange-600/30">Sign Up</a>
        <?php endif; ?>
    </nav>

</header>

<script>
    // --- 1. Scroll Effect ---
    const header = document.getElementById('site-header');
    
    window.addEventListener('scroll', () => {
        if (window.scrollY > 50) {
            // Scrolled State: Dark background, blur, border
            header.classList.add('bg-[#020202]/80', 'backdrop-blur-md', 'border-white/5', 'shadow-lg');
            header.classList.remove('bg-transparent', 'border-transparent', 'py-4');
            header.classList.add('py-3'); // Shrink slightly
        } else {
            // Top State: Transparent
            header.classList.remove('bg-[#020202]/80', 'backdrop-blur-md', 'border-white/5', 'shadow-lg', 'py-3');
            header.classList.add('bg-transparent', 'border-transparent', 'py-4');
        }
    });

    // --- 2. Dropdown Logic ---
    const dropdownToggle = document.getElementById('user-dropdown-toggle');
    const dropdownMenu = document.getElementById('user-dropdown-menu');

    if (dropdownToggle && dropdownMenu) {
        dropdownToggle.addEventListener('click', (e) => {
            e.stopPropagation();
            const isHidden = dropdownMenu.classList.contains('hidden');
            
            if (isHidden) {
                // Open
                dropdownMenu.classList.remove('hidden');
                // Small delay to allow display:block to apply before opacity transition
                setTimeout(() => {
                    dropdownMenu.classList.remove('opacity-0', 'scale-95');
                    dropdownMenu.classList.add('opacity-100', 'scale-100');
                    dropdownToggle.setAttribute('aria-expanded', 'true');
                }, 10);
            } else {
                closeDropdown();
            }
        });

        function closeDropdown() {
            dropdownMenu.classList.remove('opacity-100', 'scale-100');
            dropdownMenu.classList.add('opacity-0', 'scale-95');
            dropdownToggle.setAttribute('aria-expanded', 'false');
            
            // Wait for transition to finish before hiding
            setTimeout(() => {
                dropdownMenu.classList.add('hidden');
            }, 200);
        }

        // Close when clicking outside
        document.addEventListener('click', (e) => {
            if (!dropdownToggle.contains(e.target) && !dropdownMenu.contains(e.target)) {
                closeDropdown();
            }
        });
    }

    // --- 3. Mobile Menu Logic ---
    const mobileBtn = document.getElementById('mobile-menu-button');
    const mobileMenu = document.getElementById('mobile-menu');
    const menuIcon = document.getElementById('menu-icon');
    const mobileLinks = document.querySelectorAll('.mobile-link');

    mobileBtn.addEventListener('click', () => {
        const isOpen = mobileMenu.classList.contains('pointer-events-none');
        
        if (isOpen) {
            // Open Menu
            mobileMenu.classList.remove('pointer-events-none', 'opacity-0');
            mobileMenu.classList.add('pointer-events-auto', 'opacity-100');
            menuIcon.textContent = 'close';
            document.body.style.overflow = 'hidden'; // Prevent scrolling
        } else {
            // Close Menu
            mobileMenu.classList.add('pointer-events-none', 'opacity-0');
            mobileMenu.classList.remove('pointer-events-auto', 'opacity-100');
            menuIcon.textContent = 'menu';
            document.body.style.overflow = '';
        }
    });

    // Close mobile menu when a link is clicked
    mobileLinks.forEach(link => {
        link.addEventListener('click', () => {
             mobileMenu.classList.add('pointer-events-none', 'opacity-0');
             menuIcon.textContent = 'menu';
             document.body.style.overflow = '';
        });
    });
</script>

<!-- ---------- HERO ---------- -->
<!-- Added pt-24 to push the content down -->
<section id="home" class="relative min-h-screen flex items-center overflow-hidden bg-[#030303] pt-24">
<!-- 1. Background Layers -->
    <div class="absolute inset-0 z-0">
        <!-- Hero Image with Tech Filter -->
        <div class="absolute inset-0 bg-[url('img/hero-1.png')] bg-cover bg-center opacity-60 grayscale-[0.3] mix-blend-overlay"></div>
        <!-- Gradient Maps for Depth -->
        <div class="absolute inset-0 bg-gradient-to-r from-[#030303] via-[#030303]/90 to-transparent"></div>
        <div class="absolute inset-0 bg-gradient-to-t from-[#030303] via-transparent to-transparent"></div>
        <!-- Cyber Grid Overlay -->
        <!-- Noise Texture -->
    </div>

    <!-- 2. Hero Content -->
    <div class="container mx-auto px-6 relative z-10 pt-20">
      <div class="max-w-5xl" data-aos="fade-right">
        
        <!-- Premium Badge -->
        <div class="inline-flex items-center gap-3 px-3 py-1.5 rounded-full border border-orange-500/20 bg-orange-500/5 backdrop-blur-md mb-8 group cursor-default transition-all hover:border-orange-500/40">
           <div class="flex gap-1.5 items-center">
              <span class="w-1.5 h-1.5 bg-orange-500 rounded-full animate-pulse"></span>
              <span class="text-[10px] font-bold tracking-[0.2em] text-orange-400 uppercase">System Online</span>
           </div>
           <div class="w-px h-3 bg-orange-500/20"></div>
           <span class="text-[10px] font-bold tracking-[0.1em] text-stone-400 uppercase group-hover:text-white transition-colors">
            Elite Training Facility
          </span>
        </div>

        <!-- Massive Title -->
        <h1 class="text-6xl md:text-8xl lg:text-[110px] font-black text-white leading-[0.85] tracking-tighter mb-8">
          CHALLENGE YOURSELF <br />
          <span class="relative inline-block text-transparent bg-clip-text bg-gradient-to-r from-orange-500 via-orange-400 to-amber-500">
              ACHIEVE MORE.
              <!-- Glitch Effect Layer -->
              <span class="absolute inset-0 bg-clip-text text-transparent bg-gradient-to-r from-orange-500 via-orange-400 to-amber-500 opacity-40 blur-sm animate-pulse" aria-hidden="true">ACHIEVE MORE.</span>
          </span>
        </h1>

        <!-- Description -->
        <p class="text-lg md:text-xl text-stone-400 max-w-xl font-light leading-relaxed mb-12 pl-6 border-l-2 border-orange-500/50">
          Join the community transforming their bodies with <span class="text-white font-medium">precision training</span>, data-driven coaching, and an environment built for the dedicated.
        </p>

        <!-- Modern Actions -->
        <div class="flex flex-wrap items-center gap-6 mb-20">
          <a href="#membership" class="relative overflow-hidden group px-10 py-5 bg-white text-black font-bold text-sm tracking-widest uppercase rounded-full transition-all duration-300 hover:shadow-[0_0_40px_-10px_rgba(255,255,255,0.5)]">
            <span class="relative z-10 group-hover:text-orange-600 transition-colors">Start Journey</span>
            <div class="absolute inset-0 bg-orange-100 transform scale-x-0 group-hover:scale-x-100 transition-transform origin-left duration-500 ease-out"></div>
          </a>
          <a href="#services" class="group px-10 py-5 bg-transparent border border-white/20 text-white font-bold text-sm tracking-widest uppercase rounded-full hover:bg-white/5 hover:border-white/40 transition-all duration-300">
            View Programs
          </a>
        </div>

        <!-- HUD Stats Strip -->
        <div class="inline-flex flex-wrap items-center gap-0 p-1 rounded-2xl bg-white/[0.02] border border-white/10 backdrop-blur-md overflow-hidden">
           <div class="px-8 py-4 border-r border-white/5 hover:bg-white/5 transition-colors group">
              <span class="block text-3xl font-black text-white tracking-tighter group-hover:text-orange-400 transition-colors">98<span class="text-sm align-top">%</span></span>
              <span class="text-[9px] uppercase tracking-widest text-stone-500 font-bold group-hover:text-stone-300">Success Rate</span>
           </div>
           <div class="px-8 py-4 border-r border-white/5 hover:bg-white/5 transition-colors group">
              <span class="block text-3xl font-black text-white tracking-tighter group-hover:text-orange-400 transition-colors">24<span class="text-sm align-top">/7</span></span>
              <span class="text-[9px] uppercase tracking-widest text-stone-500 font-bold group-hover:text-stone-300">Access</span>
           </div>
           <div class="px-8 py-4 hover:bg-white/5 transition-colors group">
              <span class="block text-3xl font-black text-white tracking-tighter group-hover:text-orange-400 transition-colors">200<span class="text-sm align-top">+</span></span>
              <span class="text-[9px] uppercase tracking-widest text-stone-500 font-bold group-hover:text-stone-300">Elite Members</span>
           </div>
        </div>

      </div>
    </div>
    
    <!-- Decorative Scroll Indicator -->
    <div class="absolute bottom-10 right-10 flex flex-col items-center gap-2 animate-bounce">
        <span class="text-[9px] uppercase tracking-widest text-stone-600 -rotate-90 origin-center translate-y-8">Scroll</span>
        <div class="w-px h-16 bg-gradient-to-b from-transparent via-stone-600 to-transparent"></div>
    </div>
  </section>

  <!-- About Us -->
  <section id="about" class="py-32 relative overflow-hidden bg-[#050505]">
    <!-- Tech Grid Background -->
    <div class="absolute inset-0 z-0">
        <div class="absolute inset-0 bg-[linear-gradient(to_right,#1a1a1a_1px,transparent_1px),linear-gradient(to_bottom,#1a1a1a_1px,transparent_1px)] bg-[size:4rem_4rem] [mask-image:radial-gradient(ellipse_60%_50%_at_50%_50%,#000_70%,transparent_100%)] opacity-20"></div>
    </div>

    <div class="container mx-auto px-6 relative z-10">
      <div class="flex flex-col lg:flex-row items-center gap-20">
        
        <!-- Text Content -->
        <div class="lg:w-1/2" data-aos="fade-right">
          <div class="inline-flex items-center gap-2 px-3 py-1 mb-8 border border-orange-500/30 rounded bg-orange-500/5 text-orange-400 text-[10px] font-mono tracking-widest uppercase">
            <span class="w-1 h-1 bg-orange-500 rounded-full"></span>
            // About The Facility
          </div>
          
          <h2 class="text-5xl md:text-7xl font-black text-white leading-[0.9] mb-8">
            MORE THAN <br />
            JUST A <span class="text-transparent bg-clip-text bg-gradient-to-r from-stone-500 to-stone-700">GYM.</span>
          </h2>

          <div class="space-y-6 text-lg text-stone-400 font-light leading-relaxed border-l border-white/10 pl-8">
            <p>
              At <span class="text-white font-medium">Verso Gym</span>, we engineered a space where aesthetics meet high performance. We aren't a typical fitness center; we are a <span class="text-orange-400">performance laboratory</span> tailored for those who demand excellence.
            </p>
            <p>
              From biomechanically precise equipment to atmospheric lighting designed to invoke focus, every square inch is optimized for your growth.
            </p>
          </div>

          <!-- Feature List -->
          <div class="mt-12 grid grid-cols-2 gap-4">
            <div class="group flex items-start gap-4 p-5 rounded-2xl bg-white/[0.02] border border-white/5 hover:border-orange-500/20 hover:bg-white/[0.04] transition-all duration-300">
               <div class="p-2 rounded-lg bg-white/5 text-orange-500 group-hover:scale-110 transition-transform">
                   <span class="material-symbols-outlined text-xl">schedule</span>
               </div>
               <div>
                 <h4 class="text-white font-bold text-xs uppercase tracking-wide mb-1 group-hover:text-orange-400 transition-colors">Extended Hours</h4>
                 <p class="text-[10px] text-stone-500 font-mono">Mon-Sat: 08:00 - 21:00</p>
               </div>
            </div>
            <div class="group flex items-start gap-4 p-5 rounded-2xl bg-white/[0.02] border border-white/5 hover:border-orange-500/20 hover:bg-white/[0.04] transition-all duration-300">
               <div class="p-2 rounded-lg bg-white/5 text-orange-500 group-hover:scale-110 transition-transform">
                   <span class="material-symbols-outlined text-xl">fitness_center</span>
               </div>
               <div>
                 <h4 class="text-white font-bold text-xs uppercase tracking-wide mb-1 group-hover:text-orange-400 transition-colors">Pro Equipment</h4>
                 <p class="text-[10px] text-stone-500 font-mono">Hammer Strength / Rogue</p>
               </div>
            </div>
          </div>

          <div class="mt-12">
            <a href="#membership" class="group inline-flex items-center gap-3 text-white font-bold text-xs tracking-[0.2em] uppercase hover:text-orange-400 transition-colors">
              <span class="border-b border-orange-500 pb-1">Join the Collective</span>
              <span class="group-hover:translate-x-1 transition-transform">→</span>
            </a>
          </div>
        </div>

        <!-- Visuals -->
        <div class="lg:w-1/2 relative perspective-1000" data-aos="fade-left">
          <!-- Main Image Frame (Viewport Style) -->
          <div class="relative rounded-[1rem] overflow-hidden border border-white/10 bg-[#0a0a0a] group">
             <!-- Tech Markings -->
             <div class="absolute top-4 left-4 w-2 h-2 border-t border-l border-orange-500 z-20"></div>
             <div class="absolute top-4 right-4 w-2 h-2 border-t border-r border-orange-500 z-20"></div>
             <div class="absolute bottom-4 left-4 w-2 h-2 border-b border-l border-orange-500 z-20"></div>
             <div class="absolute bottom-4 right-4 w-2 h-2 border-b border-r border-orange-500 z-20"></div>

             <!-- Image -->
             <img src="img/gallery-1.jpg" alt="Gym Interior" class="w-full h-auto object-cover opacity-80 group-hover:opacity-100 transition-opacity duration-700 grayscale group-hover:grayscale-0">
             
             <!-- Overlay UI Elements -->
             <div class="absolute top-6 right-6 z-20">
                <div class="w-20 h-20 rounded-full border border-white/10 flex items-center justify-center animate-[spin_10s_linear_infinite]">
                   <div class="text-[8px] text-stone-500 uppercase tracking-widest text-center">
                      Est.<br>2023
                   </div>
                </div>
             </div>
             
             <!-- Glass Caption -->
             <div class="absolute bottom-6 left-6 right-6 p-4 rounded bg-black/80 backdrop-blur-xl border-t border-white/10 flex justify-between items-center z-20">
                <div>
                   <p class="text-[9px] text-orange-500 font-mono mb-0.5">LOCATION_01 // SEC_A</p>
                   <p class="text-white font-bold text-xs tracking-widest">MAIN PERFORMANCE FLOOR</p>
                </div>
                <div class="flex gap-1">
                   <span class="w-1 h-1 rounded-full bg-orange-500 animate-pulse"></span>
                   <span class="w-1 h-1 rounded-full bg-stone-700"></span>
                   <span class="w-1 h-1 rounded-full bg-stone-700"></span>
                </div>
             </div>
             
             <!-- Scanline Overlay -->
             <div class="absolute inset-0 bg-[linear-gradient(transparent_50%,rgba(0,0,0,0.5)_50%)] bg-[size:100%_4px] opacity-10 pointer-events-none z-10"></div>
          </div>

          <!-- Decorative Glow Behind -->
          <div class="absolute -inset-10 -z-10 bg-orange-500/10 blur-[80px] opacity-40 rounded-full"></div>
        </div>

      </div>
    </div>
  </section>

  <!-- ULTRA-MODERN GYM GALLERY SECTION -->
<section class="py-32 relative overflow-hidden bg-[#030303]">
    <!-- 1. Ambient Background Layer -->
    <div class="absolute inset-0 z-0">
        <!-- Noise Texture -->
        <div class="absolute inset-0 opacity-[0.04]" style="background-image: url('https://grainy-gradients.vercel.app/noise.svg');"></div>
        
        <!-- Grid Pattern (Darker, subtler) -->
        <div class="absolute inset-0 bg-[linear-gradient(to_right,#1a1a1a_1px,transparent_1px),linear-gradient(to_bottom,#1a1a1a_1px,transparent_1px)] bg-[size:6rem_6rem] [mask-image:radial-gradient(ellipse_60%_50%_at_50%_0%,#000_70%,transparent_100%)] opacity-30"></div>
        
        <!-- Ambient Glows -->
        <div class="absolute top-0 left-1/2 -translate-x-1/2 w-full h-[600px] bg-orange-500/5 blur-[150px] rounded-full mix-blend-screen pointer-events-none"></div>
    </div>

    <div class="container mx-auto px-6 relative z-10">
        <!-- Section Header -->
        <div class="text-center mb-24 space-y-6" data-aos="fade-up">
            <div class="inline-flex items-center gap-3 px-4 py-1.5 rounded-full bg-white/5 border border-white/10 backdrop-blur-md text-orange-400 text-[10px] font-bold tracking-[0.2em] uppercase">
                <span class="relative flex h-2 w-2">
                  <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-orange-400 opacity-75"></span>
                  <span class="relative inline-flex rounded-full h-2 w-2 bg-orange-500"></span>
                </span>
                Facility Showcase
            </div>
            
            <h3 class="text-5xl md:text-7xl font-black text-white tracking-tighter leading-tight">
                PURE <span class="text-transparent bg-clip-text bg-gradient-to-b from-orange-400 to-orange-600">PERFORMANCE</span>
            </h3>
            
            <p class="text-lg text-stone-500 max-w-xl mx-auto font-medium leading-relaxed tracking-wide">
                Where design meets discipline.
            </p>
        </div>

        <!-- Gallery Grid -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            
            <!-- Card 1 -->
            <div class="group relative h-[460px] rounded-[1.5rem] overflow-hidden bg-[#0a0a0a] border border-white/5 transition-all duration-500 hover:border-orange-500/30 hover:shadow-[0_0_50px_-10px_rgba(249,115,22,0.15)] cursor-pointer" data-aos="fade-up" data-aos-delay="0">
                <!-- Image Container -->
                <div class="absolute inset-0 overflow-hidden">
                    <img src="img/gallery-1.jpg" alt="Strength" class="w-full h-full object-cover transition-all duration-700 ease-[cubic-bezier(0.25,1,0.5,1)] group-hover:scale-105 filter grayscale-[0.8] contrast-125 group-hover:grayscale-0" />
                    <div class="absolute inset-0 bg-black/30 group-hover:bg-transparent transition-colors duration-700"></div>
                </div>

                <!-- Technical Index Tag -->
                <div class="absolute top-5 right-5 z-20">
                    <div class="px-2.5 py-1 rounded border border-white/10 bg-black/40 backdrop-blur-md text-[9px] font-mono text-white/50 group-hover:text-orange-400 group-hover:border-orange-500/50 transition-colors duration-300">
                        01
                    </div>
                </div>

                <!-- Sheen Effect -->
                <div class="absolute inset-0 bg-gradient-to-tr from-transparent via-white/[0.07] to-transparent -translate-x-full group-hover:translate-x-full transition-transform duration-1000 ease-in-out pointer-events-none z-10"></div>
            </div>

            <!-- Card 2 -->
            <div class="group relative h-[460px] rounded-[1.5rem] overflow-hidden bg-[#0a0a0a] border border-white/5 transition-all duration-500 hover:border-orange-500/30 hover:shadow-[0_0_50px_-10px_rgba(249,115,22,0.15)] cursor-pointer" data-aos="fade-up" data-aos-delay="100">
                <div class="absolute inset-0 overflow-hidden">
                    <img src="img/gallery-2.jpg" alt="Yoga" class="w-full h-full object-cover transition-all duration-700 ease-[cubic-bezier(0.25,1,0.5,1)] group-hover:scale-105 filter grayscale-[0.8] contrast-125 group-hover:grayscale-0" />
                    <div class="absolute inset-0 bg-black/30 group-hover:bg-transparent transition-colors duration-700"></div>
                </div>
                <div class="absolute top-5 right-5 z-20">
                    <div class="px-2.5 py-1 rounded border border-white/10 bg-black/40 backdrop-blur-md text-[9px] font-mono text-white/50 group-hover:text-orange-400 group-hover:border-orange-500/50 transition-colors duration-300">
                        02
                    </div>
                </div>
                <div class="absolute inset-0 bg-gradient-to-tr from-transparent via-white/[0.07] to-transparent -translate-x-full group-hover:translate-x-full transition-transform duration-1000 ease-in-out pointer-events-none z-10"></div>
            </div>

            <!-- Card 3 -->
            <div class="group relative h-[460px] rounded-[1.5rem] overflow-hidden bg-[#0a0a0a] border border-white/5 transition-all duration-500 hover:border-orange-500/30 hover:shadow-[0_0_50px_-10px_rgba(249,115,22,0.15)] cursor-pointer" data-aos="fade-up" data-aos-delay="200">
                <div class="absolute inset-0 overflow-hidden">
                    <img src="img/gallery-3.jpg" alt="Cardio" class="w-full h-full object-cover transition-all duration-700 ease-[cubic-bezier(0.25,1,0.5,1)] group-hover:scale-105 filter grayscale-[0.8] contrast-125 group-hover:grayscale-0" />
                    <div class="absolute inset-0 bg-black/30 group-hover:bg-transparent transition-colors duration-700"></div>
                </div>
                <div class="absolute top-5 right-5 z-20">
                    <div class="px-2.5 py-1 rounded border border-white/10 bg-black/40 backdrop-blur-md text-[9px] font-mono text-white/50 group-hover:text-orange-400 group-hover:border-orange-500/50 transition-colors duration-300">
                        03
                    </div>
                </div>
                <div class="absolute inset-0 bg-gradient-to-tr from-transparent via-white/[0.07] to-transparent -translate-x-full group-hover:translate-x-full transition-transform duration-1000 ease-in-out pointer-events-none z-10"></div>
            </div>

            <!-- Card 4 -->
            <div class="group relative h-[460px] rounded-[1.5rem] overflow-hidden bg-[#0a0a0a] border border-white/5 transition-all duration-500 hover:border-orange-500/30 hover:shadow-[0_0_50px_-10px_rgba(249,115,22,0.15)] cursor-pointer" data-aos="fade-up" data-aos-delay="300">
                <div class="absolute inset-0 overflow-hidden">
                    <img src="img/gallery-4.jpg" alt="Group" class="w-full h-full object-cover transition-all duration-700 ease-[cubic-bezier(0.25,1,0.5,1)] group-hover:scale-105 filter grayscale-[0.8] contrast-125 group-hover:grayscale-0" />
                    <div class="absolute inset-0 bg-black/30 group-hover:bg-transparent transition-colors duration-700"></div>
                </div>
                <div class="absolute top-5 right-5 z-20">
                    <div class="px-2.5 py-1 rounded border border-white/10 bg-black/40 backdrop-blur-md text-[9px] font-mono text-white/50 group-hover:text-orange-400 group-hover:border-orange-500/50 transition-colors duration-300">
                        04
                    </div>
                </div>
                <div class="absolute inset-0 bg-gradient-to-tr from-transparent via-white/[0.07] to-transparent -translate-x-full group-hover:translate-x-full transition-transform duration-1000 ease-in-out pointer-events-none z-10"></div>
            </div>

            <!-- Card 5 -->
            <div class="group relative h-[460px] rounded-[1.5rem] overflow-hidden bg-[#0a0a0a] border border-white/5 transition-all duration-500 hover:border-orange-500/30 hover:shadow-[0_0_50px_-10px_rgba(249,115,22,0.15)] cursor-pointer" data-aos="fade-up" data-aos-delay="400">
                <div class="absolute inset-0 overflow-hidden">
                    <img src="img/gallery-5.jpg" alt="Personal" class="w-full h-full object-cover transition-all duration-700 ease-[cubic-bezier(0.25,1,0.5,1)] group-hover:scale-105 filter grayscale-[0.8] contrast-125 group-hover:grayscale-0" />
                    <div class="absolute inset-0 bg-black/30 group-hover:bg-transparent transition-colors duration-700"></div>
                </div>
                <div class="absolute top-5 right-5 z-20">
                    <div class="px-2.5 py-1 rounded border border-white/10 bg-black/40 backdrop-blur-md text-[9px] font-mono text-white/50 group-hover:text-orange-400 group-hover:border-orange-500/50 transition-colors duration-300">
                        05
                    </div>
                </div>
                <div class="absolute inset-0 bg-gradient-to-tr from-transparent via-white/[0.07] to-transparent -translate-x-full group-hover:translate-x-full transition-transform duration-1000 ease-in-out pointer-events-none z-10"></div>
            </div>

            <!-- Card 6 -->
            <div class="group relative h-[460px] rounded-[1.5rem] overflow-hidden bg-[#0a0a0a] border border-white/5 transition-all duration-500 hover:border-orange-500/30 hover:shadow-[0_0_50px_-10px_rgba(249,115,22,0.15)] cursor-pointer" data-aos="fade-up" data-aos-delay="500">
                <div class="absolute inset-0 overflow-hidden">
                    <img src="img/gallery-6.jpg" alt="Community" class="w-full h-full object-cover transition-all duration-700 ease-[cubic-bezier(0.25,1,0.5,1)] group-hover:scale-105 filter grayscale-[0.8] contrast-125 group-hover:grayscale-0" />
                    <div class="absolute inset-0 bg-black/30 group-hover:bg-transparent transition-colors duration-700"></div>
                </div>
                <div class="absolute top-5 right-5 z-20">
                    <div class="px-2.5 py-1 rounded border border-white/10 bg-black/40 backdrop-blur-md text-[9px] font-mono text-white/50 group-hover:text-orange-400 group-hover:border-orange-500/50 transition-colors duration-300">
                        06
                    </div>
                </div>
                <div class="absolute inset-0 bg-gradient-to-tr from-transparent via-white/[0.07] to-transparent -translate-x-full group-hover:translate-x-full transition-transform duration-1000 ease-in-out pointer-events-none z-10"></div>
            </div>

        </div>
    </div>
</section>

  <!-- SERVICES SECTION (Ultra-Modern) -->
<section id="services" class="py-3 relative overflow-hidden bg-[#050505]">
    <!-- 1. Background Layers -->
    <div class="absolute inset-0 z-0">
        <!-- Tech Grid -->
        <div class="absolute inset-0 bg-[linear-gradient(to_right,#1a1a1a_1px,transparent_1px),linear-gradient(to_bottom,#1a1a1a_1px,transparent_1px)] bg-[size:3rem_3rem] [mask-image:radial-gradient(ellipse_60%_50%_at_50%_50%,#000_70%,transparent_100%)] opacity-20"></div>
        <!-- Noise Texture -->
        <div class="absolute inset-0 opacity-[0.04]" style="background-image: url('https://grainy-gradients.vercel.app/noise.svg');"></div>
    </div>

    <div class="container mx-auto px-6 relative z-10">
        <!-- Header -->
        <div class="text-center mb-24" data-aos="fade-up">
            <div class="inline-flex items-center gap-2 px-3 py-1 mb-6 border border-white/10 rounded-full bg-white/5 backdrop-blur-md">
                <span class="w-1.5 h-1.5 rounded-full bg-orange-500 animate-pulse"></span>
                <span class="text-[10px] font-mono text-orange-400 uppercase tracking-widest">Training Modules</span>
            </div>
            
            <h1 class="text-5xl md:text-7xl font-black text-white leading-none tracking-tighter mb-6">
                OUR <span class="text-transparent bg-clip-text bg-gradient-to-r from-orange-400 to-amber-600">SERVICES</span>
            </h1>
            <p class="mt-4 text-lg text-stone-500 font-light tracking-wide">Transform your body and mind with precision programming.</p>
        </div>

        <!-- Services Grid -->
        <div class="grid grid-cols-1 gap-8 sm:grid-cols-2 lg:grid-cols-3">
            
            <!-- Service 1: Strength -->
            <div class="group relative rounded-[2rem] bg-[#0a0a0a] border border-white/5 overflow-hidden hover:border-orange-500/30 transition-all duration-500" data-aos="fade-up" data-aos-delay="100">
                <!-- Image Viewport -->
                <div class="h-64 relative overflow-hidden border-b border-white/5">
                    <div class="absolute inset-0 bg-orange-500/20 mix-blend-overlay z-10 opacity-0 group-hover:opacity-100 transition-opacity duration-500"></div>
                    <img alt="Strength Training" class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-110 grayscale group-hover:grayscale-0" src="img/strengthservices-1.jpg" />
                    <!-- Scanline -->
                    <div class="absolute inset-0 bg-[linear-gradient(transparent_50%,rgba(0,0,0,0.5)_50%)] bg-[size:100%_4px] opacity-20 pointer-events-none"></div>
                </div>
                
                <!-- Content -->
                <div class="p-8 relative">
                    <!-- Floating Icon Badge -->
                    <div class="absolute top-0 right-8 -translate-y-1/2 w-14 h-14 bg-[#0a0a0a] border border-white/10 rounded-2xl flex items-center justify-center group-hover:border-orange-500/50 group-hover:shadow-[0_0_20px_rgba(249,115,22,0.2)] transition-all duration-300 z-20">
                        <span class="material-symbols-outlined text-stone-500 group-hover:text-orange-500 transition-colors text-2xl">fitness_center</span>
                    </div>

                    <h3 class="text-2xl font-black text-white uppercase tracking-tight mb-3 group-hover:text-orange-400 transition-colors">Strength Training</h3>
                    <p class="text-sm text-stone-400 leading-relaxed font-light">Build muscle density and increase your raw power with our comprehensive strength training programs.</p>
                    
                    <!-- Hover Line -->
                    <div class="absolute bottom-0 left-0 h-1 bg-gradient-to-r from-orange-500 to-amber-500 w-0 group-hover:w-full transition-all duration-500 ease-out"></div>
                </div>
            </div>

            <!-- Service 2: Personal -->
            <div class="group relative rounded-[2rem] bg-[#0a0a0a] border border-white/5 overflow-hidden hover:border-orange-500/30 transition-all duration-500" data-aos="fade-up" data-aos-delay="200">
                <div class="h-64 relative overflow-hidden border-b border-white/5">
                    <div class="absolute inset-0 bg-orange-500/20 mix-blend-overlay z-10 opacity-0 group-hover:opacity-100 transition-opacity duration-500"></div>
                    <img alt="Personal Training" class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-110 grayscale group-hover:grayscale-0" src="img/personaltraining-3.jpg" />
                    <div class="absolute inset-0 bg-[linear-gradient(transparent_50%,rgba(0,0,0,0.5)_50%)] bg-[size:100%_4px] opacity-20 pointer-events-none"></div>
                </div>
                <div class="p-8 relative">
                    <div class="absolute top-0 right-8 -translate-y-1/2 w-14 h-14 bg-[#0a0a0a] border border-white/10 rounded-2xl flex items-center justify-center group-hover:border-orange-500/50 group-hover:shadow-[0_0_20px_rgba(249,115,22,0.2)] transition-all duration-300 z-20">
                        <span class="material-symbols-outlined text-stone-500 group-hover:text-orange-500 transition-colors text-2xl">person_celebrate</span>
                    </div>
                    <h3 class="text-2xl font-black text-white uppercase tracking-tight mb-3 group-hover:text-orange-400 transition-colors">Personal Training</h3>
                    <p class="text-sm text-stone-400 leading-relaxed font-light">Achieve your fitness goals faster with personalized training plans tailored to your needs.</p>
                    <div class="absolute bottom-0 left-0 h-1 bg-gradient-to-r from-orange-500 to-amber-500 w-0 group-hover:w-full transition-all duration-500 ease-out"></div>
                </div>
            </div>

            <!-- Service 3: Cardio -->
            <div class="group relative rounded-[2rem] bg-[#0a0a0a] border border-white/5 overflow-hidden hover:border-orange-500/30 transition-all duration-500" data-aos="fade-up" data-aos-delay="300">
                <div class="h-64 relative overflow-hidden border-b border-white/5">
                    <div class="absolute inset-0 bg-orange-500/20 mix-blend-overlay z-10 opacity-0 group-hover:opacity-100 transition-opacity duration-500"></div>
                    <img alt="Cardio Fitness" class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-110 grayscale group-hover:grayscale-0" src="img/cardioservice-2.jpg" />
                    <div class="absolute inset-0 bg-[linear-gradient(transparent_50%,rgba(0,0,0,0.5)_50%)] bg-[size:100%_4px] opacity-20 pointer-events-none"></div>
                </div>
                <div class="p-8 relative">
                    <div class="absolute top-0 right-8 -translate-y-1/2 w-14 h-14 bg-[#0a0a0a] border border-white/10 rounded-2xl flex items-center justify-center group-hover:border-orange-500/50 group-hover:shadow-[0_0_20px_rgba(249,115,22,0.2)] transition-all duration-300 z-20">
                        <span class="material-symbols-outlined text-stone-500 group-hover:text-orange-500 transition-colors text-2xl">monitor_heart</span>
                    </div>
                    <h3 class="text-2xl font-black text-white uppercase tracking-tight mb-3 group-hover:text-orange-400 transition-colors">Cardio Fitness</h3>
                    <p class="text-sm text-stone-400 leading-relaxed font-light">Improve your cardiovascular health and endurance with our varied cardio workouts.</p>
                    <div class="absolute bottom-0 left-0 h-1 bg-gradient-to-r from-orange-500 to-amber-500 w-0 group-hover:w-full transition-all duration-500 ease-out"></div>
                </div>
            </div>
        </div>

        <!-- Facilities Section -->
        <div class="mt-32">
            <div class="text-center mb-16" data-aos="fade-up">
                <div class="inline-block border-b border-orange-500/50 pb-2 mb-4">
                    <h2 class="text-xl font-mono text-orange-400 uppercase tracking-[0.3em]">Facilities & Equipment</h2>
                </div>
                <p class="max-w-2xl mx-auto text-stone-400 font-light">
                    Our state-of-the-art facilities are equipped with the latest fitness technology to help you achieve your goals.
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 max-w-5xl mx-auto" data-aos="fade-up">
                <!-- Spec 1 -->
                <div class="flex items-center gap-4 p-4 rounded-xl border border-white/5 bg-white/[0.02] hover:bg-white/[0.04] transition-colors group">
                     <div class="w-10 h-10 rounded-lg bg-white/5 flex items-center justify-center text-orange-500 group-hover:scale-110 transition-transform">
                         <span class="material-symbols-outlined">check_circle</span>
                     </div>
                     <span class="text-sm font-bold text-stone-300 uppercase tracking-wider">Free Weights Area</span>
                     <div class="ml-auto w-1.5 h-1.5 rounded-full bg-emerald-500 shadow-[0_0_8px_#10b981] animate-pulse"></div>
                </div>
                <!-- Spec 2 -->
                <div class="flex items-center gap-4 p-4 rounded-xl border border-white/5 bg-white/[0.02] hover:bg-white/[0.04] transition-colors group">
                     <div class="w-10 h-10 rounded-lg bg-white/5 flex items-center justify-center text-orange-500 group-hover:scale-110 transition-transform">
                         <span class="material-symbols-outlined">check_circle</span>
                     </div>
                     <span class="text-sm font-bold text-stone-300 uppercase tracking-wider">Cardio Machines</span>
                     <div class="ml-auto w-1.5 h-1.5 rounded-full bg-emerald-500 shadow-[0_0_8px_#10b981] animate-pulse"></div>
                </div>
                <!-- Spec 3 -->
                <div class="flex items-center gap-4 p-4 rounded-xl border border-white/5 bg-white/[0.02] hover:bg-white/[0.04] transition-colors group">
                     <div class="w-10 h-10 rounded-lg bg-white/5 flex items-center justify-center text-orange-500 group-hover:scale-110 transition-transform">
                         <span class="material-symbols-outlined">check_circle</span>
                     </div>
                     <span class="text-sm font-bold text-stone-300 uppercase tracking-wider">Changing Rooms & Showers</span>
                     <div class="ml-auto w-1.5 h-1.5 rounded-full bg-emerald-500 shadow-[0_0_8px_#10b981] animate-pulse"></div>
                </div>
            </div>

            <!-- CTA -->
            <div class="mt-20 text-center" data-aos="fade-up">
                <a class="group relative inline-flex items-center justify-center px-12 py-5 bg-orange-500 text-black font-black text-sm tracking-[0.2em] uppercase rounded-full overflow-hidden hover:bg-orange-400 transition-all duration-300 hover:shadow-[0_0_40px_rgba(249,115,22,0.4)]" href="#membership">
                    <span class="relative z-10 group-hover:translate-x-[-4px] transition-transform">Join Now</span>
                    <span class="relative z-10 ml-2 group-hover:translate-x-1 transition-transform">→</span>
                    <div class="absolute inset-0 bg-white/20 transform -skew-x-12 translate-x-full group-hover:translate-x-0 transition-transform duration-500"></div>
                </a>
            </div>
        </div>
    </div>
</section>

  <section id="coaching" class="relative overflow-hidden py-24 md:py-32 bg-black">
    <div class="grain-overlay pointer-events-none fixed inset-0 z-0 opacity-10"></div>
    <div class="absolute top-0 left-1/3 w-[500px] h-[800px] bg-gradient-to-b from-orange-500/20 via-transparent to-transparent blur-[160px] rotate-12 animate-beam1 -z-10"></div>
    <div class="absolute top-0 right-1/3 w-[500px] h-[800px] bg-gradient-to-b from-red-600/20 via-transparent to-transparent blur-[160px] -rotate-12 animate-beam2 -z-10"></div>

    <div class="container relative z-10 mx-auto px-6">
      <div class="mb-20 text-center" data-aos="fade-up">
        <h2 class="bg-gradient-to-r from-red-600 via-orange-500 to-red-600 bg-clip-text text-4xl font-extrabold leading-tight text-transparent md:text-5xl animate-text-gradient">
          Meet Our Trainers
        </h2>
        <p class="mx-auto mt-4 max-w-xl text-base text-gray-400">
          Expert coaches committed to your transformation journey.
        </p>
      </div>

      <div class="relative flex flex-wrap justify-center gap-12 mb-16">
        <?php foreach ($all_trainers_for_display as $index => $trainer): ?>
          <?php
          // Use the trainer's picture if available, otherwise use a placeholder.
          // You can create a generic placeholder image like `img/trainer-placeholder.jpg`.
          $trainer_image = !empty($trainer['picture']) ? htmlspecialchars($trainer['picture']) : 'img/trainer-placeholder.jpg';
          $aos_effect = $index % 2 == 0 ? 'fade-up' : 'fade-up';
          ?>
          <article class="group trainer-card relative w-[320px] md:w-[340px] h-[500px] rounded-3xl overflow-hidden border border-white/10 shadow-lg transition-all duration-500 hover:shadow-orange-500/30 hover:-translate-y-2"
            data-aos="<?php echo $aos_effect; ?>" data-aos-delay="<?php echo ($index + 1) * 100; ?>" data-trainer-id="<?php echo $trainer['id']; ?>">
            <img src="<?php echo $trainer_image; ?>" alt="Trainer <?php echo htmlspecialchars($trainer['name']); ?>"
              class="absolute inset-0 h-full w-full object-cover transition-transform duration-700 group-hover:scale-110">
            
            <!-- Bottom overlay that slides up on hover -->
            <div class="absolute bottom-0 left-0 right-0 h-3/4 bg-gradient-to-t from-black via-black/80 to-transparent p-7 flex flex-col justify-end text-white transform translate-y-full group-hover:translate-y-0 transition-transform duration-500 ease-in-out">
              <div class="transform translate-y-8 group-hover:translate-y-0 transition-transform duration-500 ease-in-out delay-100">
                <h3 class="mb-1 text-2xl font-bold"><?php echo htmlspecialchars($trainer['name']); ?></h3>
                <p class="mb-3 text-xs font-semibold uppercase tracking-widest text-orange-400"><?php echo htmlspecialchars($trainer['specialty'] ?: 'Specialist'); ?></p>
                
                <!-- Star Rating Placeholder -->
                <div class="flex items-center gap-1 mb-4 average-rating">
                  <span class="material-symbols-outlined text-base text-gray-600">star</span>
                  <span class="text-xs text-gray-500">Loading ratings...</span>
                </div>

                <p class="text-sm text-gray-300 leading-relaxed mb-6">
                  <?php echo htmlspecialchars($trainer['bio'] ?: 'A dedicated professional committed to helping you achieve your fitness goals.'); ?>
                </p>
                <div>
                  <a href="#booking" class="inline-block rounded-full bg-gradient-to-r from-orange-600 to-red-500 px-5 py-2 text-sm font-semibold text-white shadow-md shadow-orange-600/30 transition-transform duration-300 hover:scale-105">
                    Book a Session
                  </a>
                </div>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>

    </div>
    <!-- Testimonials / Motivation Section -->
    <div class="w-full relative py-12 testimonial-scroller overflow-hidden" data-aos="fade-up">
      <div class="absolute right-0 top-1/2 -translate-y-1/2 w-48 h-full bg-gradient-to-r from-transparent to-black z-10 pointer-events-none"></div>
      <div class="absolute left-0 top-1/2 -translate-y-1/2 w-48 h-full bg-gradient-to-l from-transparent to-black z-10 pointer-events-none"></div>

      <div class="flex animate-slide gap-6 w-max px-6"> 
        <?php
          // To make the loop seamless, we need to duplicate the testimonials if there are any.
          $testimonials_to_show = !empty($testimonials) ? array_merge($testimonials, $testimonials) : [];
        ?>
        <?php foreach ($testimonials_to_show as $testimonial): ?>
          <div class="testimonial-item w-[320px] sm:w-[380px] shrink-0 rounded-3xl bg-neutral-900/60 backdrop-blur-xl border border-white/10 p-8 shadow-2xl shadow-black/50 transition-all duration-300 hover:border-orange-500/30 hover:bg-neutral-800/80 group">
            <div class="flex items-center gap-4 mb-5">
              <div class="relative">
                <div class="absolute inset-0 bg-orange-500 rounded-full blur opacity-20 group-hover:opacity-60 transition-opacity"></div>
                <img src="<?php echo htmlspecialchars($testimonial['picture'] ?: 'img/profile-placeholder-1.jpg'); ?>" alt="Reviewer Profile" class="w-12 h-12 rounded-full object-cover relative z-10 border border-white/10 group-hover:border-orange-500/50 transition-colors">
              </div>
              <div>
                <p class="font-bold text-white text-sm tracking-wide"><?php echo htmlspecialchars($testimonial['fullname']); ?></p>
                <div class="flex text-orange-500 text-[10px] mt-1 gap-0.5">
                  <?php for ($i = 0; $i < 5; $i++): ?>
                    <span class="material-symbols-outlined shrink-0" style="font-size: 14px; font-variation-settings: 'FILL' <?php echo $i < $testimonial['rating'] ? '1' : '0'; ?>;">star</span>
                  <?php endfor; ?>
                </div>
              </div>
              <div class="ml-auto text-white/5 group-hover:text-orange-500/10 transition-colors">
                  <span class="material-symbols-outlined text-4xl" style="font-variation-settings: 'FILL' 1;">format_quote</span>
              </div>
            </div>
            <p class="text-gray-400 text-sm leading-relaxed font-light">"<?php echo htmlspecialchars($testimonial['feedback']); ?>"</p>
          </div>
        <?php endforeach; ?>
        <?php if (empty($testimonials_to_show)): ?>
            <p class="text-center text-gray-500 w-full font-semibold uppercase tracking-widest text-sm">No testimonials yet. Be the first to leave a review!</p>
        <?php endif; ?>
      </div>
    </div>

    <style>
      /* ----- Existing styles (unchanged) ----- */
      /* ... (All your existing CSS here) ... */


      .grain-overlay {
        background-image: url("data:image/svg+xml,%3Csvg width='100%' height='100%' xmlns='http://www.w3.org/2000/svg'%3E%3Cfilter id='grain' x='0' y='0' width='100%' height='100%'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.8' numOctaves='4' stitchTiles='stitch' result='noise' /%3E%3CfeColorMatrix in='noise' type='saturate' values='0' result='desaturatedNoise' /%3E%3CfeComponentTransfer in='desaturatedNoise' result='grain' %3E%3CfeFuncR type='linear' slope='0.1' /%3E%3CfeFuncG type='linear' slope='0.1' /%3E%3CfeFuncB type='linear' slope='0.1' /%3E%3C/feComponentTransfer%3E%3C/filter%3E%3Crect width='100%' height='100%' filter='url(%23grain)' /%3E%3C/svg%3E");
        position: fixed;
        inset: 0;
        z-index: 0;
        opacity: 0.1;
        mix-blend-mode: overlay;
        animation: grain-move 8s linear infinite;
      }

      @keyframes grain-move {
        0% {
          background-position: 0 0;
        }

        100% {
          background-position: 100% 100%;
        }
      }

      .grain-overlay {
        animation: grain-move 8s linear infinite;
      }

      @keyframes text-gradient {

        0%,
        100% {
          background-position: 0% 50%;
        }

        50% {
          background-position: 100% 50%;
        }
      }

      .animate-text-gradient {
        background-size: 200% 200%;
        animation: text-gradient 4s ease infinite;
      }

      .spotlight {
        background: radial-gradient(circle at 50% 40%, rgba(255, 165, 0, .45) 0%, transparent 70%);
        mix-blend-mode: screen;
        opacity: 0;
        transform: scale(1.3);
        transition: opacity .6s ease;
      }

      .group:hover .spotlight {
        opacity: 1;
        animation: spotlight-move 5s ease-in-out infinite;
      }

      @keyframes spotlight-move {

        0%,
        100% {
          background-position: 50% 40%
        }

        25% {
          background-position: 45% 45%
        }

        50% {
          background-position: 55% 42%
        }

        75% {
          background-position: 48% 38%
        }
      }

      @keyframes beam1 {

        0%,
        100% {
          transform: rotate(12deg) translateX(-40px);
          opacity: .4
        }

        50% {
          transform: rotate(8deg) translateX(40px);
          opacity: .7
        }
      }

      .animate-beam1 {
        animation: beam1 6s ease-in-out infinite;
      }

      @keyframes beam2 {

        0%,
        100% {
          transform: rotate(-12deg) translateX(40px);
          opacity: .4
        }

        50% {
          transform: rotate(-8deg) translateX(-40px);
          opacity: .7
        }
      }

      .animate-beam2 {
        animation: beam2 6s ease-in-out infinite;
      }

      /* Infinite horizontal slide */
      @keyframes slide {
        0% {
          transform: translateX(0);
        }

        100% {
          transform: translateX(-50%);
        }
      }

      .animate-slide {
        display: flex;
        width: max-content;
        animation: slide 30s linear infinite;
      }

      .animate-slide:hover {
        animation-play-state: paused;
      }

      /* Tooltip arrow */
      .tooltip::before {
        content: "";
        position: absolute;
        top: 12px;
        right: -8px;
        border-top: 8px solid transparent;
        border-bottom: 8px solid transparent;
        border-left: 8px solid rgba(255, 255, 255, .1);
      }

      /* ------------------------------------------- */
      /* ----- NEW STYLES FOR SLIDING RATING HOVER ----- */
      /* ------------------------------------------- */
      /* 1. Trainer Card Glow Effect (Replaces previous gradient change) */
      .trainer-card {
        /* Add transition to existing classes for smooth shadow change */
        transition: box-shadow 0.3s ease-in-out;
      }

      .group:hover .trainer-card {
        /* The glow effect: orange shadow with large blur radius */
        box-shadow: 0 0 35px rgba(255, 100, 0, 0.6);
      }

      /* 2. Adjusted Gradient Blur Effect for Sliding Testimonials */
      .testimonial-hover-blur {
        /* Increased intensity and shifted color to a subtle red-orange tint */
        background: linear-gradient(to top, rgba(255, 69, 0, 0.3) 0%, transparent 75%);
        backdrop-filter: blur(8px);
        /* Increased blur radius from 5px to 8px */
        -webkit-backdrop-filter: blur(8px);
        pointer-events: none;
      }
    </style>
    <!-- NEW STYLES FOR TESTIMONIALS -->
    <style>
      .testimonial-scroller {
        -webkit-mask-image: linear-gradient(to right, transparent, black 5%, black 95%, transparent);
        mask-image: linear-gradient(to right, transparent, black 15%, black 85%, transparent);
      }
    </style>
  </section>

<!-- MEMBERSHIP & PRICING (Cyber-Industrial) -->
<section id="membership" class="py-3 relative overflow-hidden bg-[#030303]">
    <!-- Background Layers (Consistent with previous sections) -->
    <div class="absolute inset-0 z-0">
        <div class="absolute inset-0 bg-[linear-gradient(to_right,#1a1a1a_1px,transparent_1px),linear-gradient(to_bottom,#1a1a1a_1px,transparent_1px)] bg-[size:4rem_4rem] [mask-image:radial-gradient(ellipse_60%_50%_at_50%_50%,#000_70%,transparent_100%)] opacity-20"></div>
        <div class="absolute inset-0 opacity-[0.04]" style="background-image: url('https://grainy-gradients.vercel.app/noise.svg');"></div>
        <!-- Ambient Glow -->
        <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-full max-w-3xl h-[600px] bg-orange-500/5 blur-[120px] rounded-full mix-blend-screen pointer-events-none"></div>
    </div>

    <div class="container mx-auto px-6 relative z-10">
        <!-- Header -->
        <div class="text-center mb-24" data-aos="fade-up">
            <div class="inline-flex items-center gap-3 px-4 py-1.5 rounded-full bg-white/5 border border-white/10 backdrop-blur-md text-orange-400 text-[10px] font-bold tracking-[0.2em] uppercase">
                <span class="relative flex h-2 w-2">
                  <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-orange-400 opacity-75"></span>
                  <span class="relative inline-flex rounded-full h-2 w-2 bg-orange-500"></span>
                </span>
                Access Protocols
            </div>
            
            <h1 class="text-5xl md:text-7xl font-black text-white tracking-tighter leading-tight mt-6">
                CHOOSE YOUR <span class="text-transparent bg-clip-text bg-gradient-to-r from-orange-400 to-amber-600">PATH</span>
            </h1>
            <p class="text-lg text-stone-500 max-w-2xl mx-auto font-medium leading-relaxed tracking-wide mt-4">
                Structured tiers designed for every level of commitment.
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-8 max-w-7xl mx-auto w-full">

            <!-- Card 1: Coaching Fees -->
            <div class="group relative flex flex-col h-full bg-[#0a0a0a] border border-white/5 rounded-[2rem] p-8 transition-all duration-500 hover:border-orange-500/30 hover:shadow-[0_0_40px_-10px_rgba(249,115,22,0.15)]" data-aos="fade-up" data-aos-delay="100">
                <!-- Tech Header -->
                <div class="flex justify-between items-start mb-8 border-b border-white/5 pb-6">
                    <div>
                        <span class="text-[10px] font-mono text-stone-500 uppercase tracking-widest block mb-1">Module_01</span>
                        <h2 class="text-2xl font-black text-white uppercase italic tracking-tighter">Coaching</h2>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-white/5 flex items-center justify-center text-stone-400 group-hover:text-orange-400 transition-colors">
                        <span class="material-symbols-outlined">sports_martial_arts</span>
                    </div>
                </div>

                <!-- Price -->
                <div class="mb-8">
                    <div class="flex items-baseline gap-1">
                        <span class="text-5xl font-black text-white tracking-tighter">₱150</span>
                        <span class="text-sm font-mono text-stone-500 uppercase">/ Session</span>
                    </div>
                    <p class="text-sm text-stone-400 mt-2 font-light">Precision guidance for targeted results.</p>
                </div>

                <!-- List -->
                <ul class="space-y-4 flex-grow mb-8">
                    <li class="flex items-center gap-3 text-sm text-stone-300">
                        <span class="material-symbols-outlined text-orange-500 text-lg">check_circle</span>
                        <span><strong class="text-white">1 Week:</strong> ₱600</span>
                    </li>
                    <li class="flex items-center gap-3 text-sm text-stone-300">
                        <span class="material-symbols-outlined text-orange-500 text-lg">check_circle</span>
                        <span><strong class="text-white">2 Weeks:</strong> ₱1,200</span>
                    </li>
                    <li class="flex items-center gap-3 text-sm text-stone-300">
                        <span class="material-symbols-outlined text-orange-500 text-lg">check_circle</span>
                        <span><strong class="text-white">1 Month:</strong> ₱2,500</span>
                    </li>
                </ul>

                <!-- Button -->
                <a href="#booking" class="relative overflow-hidden w-full py-4 bg-white/5 border border-white/10 hover:border-orange-500/50 hover:bg-orange-500/10 text-white text-center text-xs font-bold tracking-[0.2em] uppercase rounded-xl transition-all duration-300 group-hover:text-orange-400">
                    Initialize Booking
                </a>
            </div>

            <!-- Card 2: Yearly Membership (Featured) -->
            <div class="group relative flex flex-col h-full bg-[#0f0f0f] border border-orange-500/30 rounded-[2rem] p-8 md:-mt-8 md:mb-8 shadow-[0_0_60px_-20px_rgba(249,115,22,0.2)] transform transition-transform duration-500 hover:scale-[1.02]" data-aos="fade-up" data-aos-delay="200">
                <!-- Most Popular Badge -->
                <div class="absolute -top-5 left-1/2 -translate-x-1/2 bg-orange-500 text-black text-[10px] font-bold uppercase tracking-[0.2em] px-4 py-2 rounded-full shadow-[0_0_20px_rgba(249,115,22,0.6)]">
                    Elite Access
                </div>

                <!-- Tech Header -->
                <div class="flex justify-between items-start mb-8 border-b border-white/10 pb-6 relative">
                    <div class="absolute bottom-0 left-0 w-full h-px bg-gradient-to-r from-transparent via-orange-500 to-transparent opacity-50"></div>
                    <div>
                        <span class="text-[10px] font-mono text-orange-400 uppercase tracking-widest block mb-1">Module_02 // Full Access</span>
                        <h2 class="text-3xl font-black text-white uppercase italic tracking-tighter">Yearly<br>Membership</h2>
                    </div>
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-orange-500 to-amber-600 flex items-center justify-center text-black shadow-lg shadow-orange-500/20">
                        <span class="material-symbols-outlined text-2xl">workspace_premium</span>
                    </div>
                </div>

                <!-- Price -->
                <div class="mb-8">
                    <div class="flex items-baseline gap-1">
                        <span class="text-6xl font-black text-white tracking-tighter">₱850</span>
                        <span class="text-sm font-mono text-orange-400 uppercase">/ Year</span>
                    </div>
                    <p class="text-sm text-stone-400 mt-2 font-light">The complete performance package.</p>
                </div>

                <!-- List -->
                <ul class="space-y-5 flex-grow mb-10">
                    <li class="flex items-start gap-3 text-sm text-stone-300">
                        <span class="material-symbols-outlined text-orange-500 text-lg mt-0.5">verified</span>
                        <span>Unlimited Treadmill Access</span>
                    </li>
                    <li class="flex items-start gap-3 text-sm text-stone-300">
                        <span class="material-symbols-outlined text-orange-500 text-lg mt-0.5">verified</span>
                        <span>Exclusive Member Protocols</span>
                    </li>
                    <li class="flex items-start gap-3 text-sm text-stone-300">
                        <span class="material-symbols-outlined text-orange-500 text-lg mt-0.5">verified</span>
                        <span>Standard Issue Verso Gear (T-Shirt)</span>
                    </li>
                    <li class="flex items-start gap-3 text-sm text-stone-300">
                        <span class="material-symbols-outlined text-orange-500 text-lg mt-0.5">verified</span>
                        <span>Full Dashboard Analytics</span>
                    </li>
                </ul>

                <!-- Button (Logic preserved) -->
                <?php if ($logged_in): ?>
                  <a href="customerdash.php" class="w-full py-5 bg-white text-black text-center text-sm font-black tracking-[0.2em] uppercase rounded-xl hover:bg-stone-200 transition-all duration-300 shadow-[0_0_30px_-10px_rgba(255,255,255,0.5)]">
                    Access Dashboard
                  </a>
                <?php else: ?>
                  <a href="register.php" class="w-full py-5 bg-gradient-to-r from-orange-500 to-amber-500 text-black text-center text-sm font-black tracking-[0.2em] uppercase rounded-xl hover:shadow-[0_0_40px_-10px_rgba(249,115,22,0.6)] hover:scale-[1.02] transition-all duration-300">
                    Join The Elite
                  </a>
                <?php endif; ?>
            </div>

            <!-- Card 3: Gym Fees -->
            <div class="group relative flex flex-col h-full bg-[#0a0a0a] border border-white/5 rounded-[2rem] p-8 transition-all duration-500 hover:border-orange-500/30 hover:shadow-[0_0_40px_-10px_rgba(249,115,22,0.15)]" data-aos="fade-up" data-aos-delay="300">
                <!-- Tech Header -->
                <div class="flex justify-between items-start mb-8 border-b border-white/5 pb-6">
                    <div>
                        <span class="text-[10px] font-mono text-stone-500 uppercase tracking-widest block mb-1">Module_03</span>
                        <h2 class="text-2xl font-black text-white uppercase italic tracking-tighter">Gym Fees</h2>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-white/5 flex items-center justify-center text-stone-400 group-hover:text-orange-400 transition-colors">
                        <span class="material-symbols-outlined">fitness_center</span>
                    </div>
                </div>

                <!-- Price -->
                <div class="mb-8">
                    <div class="flex items-baseline gap-1">
                        <span class="text-5xl font-black text-white tracking-tighter">₱60</span>
                        <span class="text-sm font-mono text-stone-500 uppercase">/ Walk-in</span>
                    </div>
                    <p class="text-sm text-stone-400 mt-2 font-light">Flexible access for the transient athlete.</p>
                </div>

                <!-- List -->
                <ul class="space-y-4 flex-grow mb-8">
                    <li class="flex items-center gap-3 text-sm text-stone-300">
                        <span class="w-1.5 h-1.5 rounded-full bg-orange-500"></span>
                        <span><strong class="text-white">1 Week:</strong> ₱250</span>
                    </li>
                    <li class="flex items-center gap-3 text-sm text-stone-300">
                        <span class="w-1.5 h-1.5 rounded-full bg-orange-500"></span>
                        <span><strong class="text-white">2 Weeks:</strong> ₱500 (+1 Visit)</span>
                    </li>
                    <li class="flex items-center gap-3 text-sm text-stone-300">
                        <span class="w-1.5 h-1.5 rounded-full bg-orange-500"></span>
                        <span><strong class="text-white">1 Month:</strong> ₱1,000 (+4 Visits)</span>
                    </li>
                    <li class="flex items-center gap-3 text-sm text-stone-300">
                        <span class="w-1.5 h-1.5 rounded-full bg-stone-600"></span>
                        <span><strong class="text-stone-400">Treadmill:</strong> ₱30</span>
                    </li>
                    <li class="flex items-center gap-3 text-sm text-stone-300">
                        <span class="w-1.5 h-1.5 rounded-full bg-stone-600"></span>
                        <span><strong class="text-stone-400">Full Access:</strong> ₱80</span>
                    </li>
                </ul>

                <!-- Button -->
                <a href="register.php" class="relative overflow-hidden w-full py-4 bg-white/5 border border-white/10 hover:border-orange-500/50 hover:bg-orange-500/10 text-white text-center text-xs font-bold tracking-[0.2em] uppercase rounded-xl transition-all duration-300 group-hover:text-orange-400">
                    Get Started
                </a>
            </div>

        </div>
    </div>
</section>

<!-- INTEGRATED COACHING PACKAGES -->
<section id="coaching-packages" class="py-24 relative overflow-hidden bg-[#030303]">
    <!-- Tech Grid Background -->
    <div class="absolute inset-0 z-0">
        <div class="absolute inset-0 bg-[linear-gradient(to_right,#1a1a1a_1px,transparent_1px),linear-gradient(to_bottom,#1a1a1a_1px,transparent_1px)] bg-[size:3rem_3rem] [mask-image:radial-gradient(ellipse_60%_50%_at_50%_50%,#000_70%,transparent_100%)] opacity-20"></div>
    </div>

    <div class="container mx-auto px-6 relative z-10">
        <!-- Header -->
        <div class="text-center mb-20" data-aos="fade-up">
            <div class="inline-flex items-center gap-2 px-3 py-1 mb-6 border border-white/10 rounded-full bg-white/5 backdrop-blur-md">
                <span class="w-1.5 h-1.5 rounded-full bg-orange-500 animate-pulse"></span>
                <span class="text-[10px] font-mono text-orange-400 uppercase tracking-widest">Hybrid Protocols</span>
            </div>
            
            <h2 class="text-4xl md:text-5xl font-black text-white tracking-tighter">
                GYM + <span class="text-orange-500">COACHING</span>
            </h2>
            <p class="text-stone-500 mt-4 max-w-xl mx-auto">Accelerated results through integrated access and expert guidance.</p>
        </div>

        <!-- Package Grid -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 max-w-6xl mx-auto">

            <!-- Package 1: 1 Week -->
            <div class="group relative bg-[#0a0a0a] border border-white/5 rounded-[1.5rem] p-8 transition-all duration-300 hover:border-orange-500/30 hover:bg-white/[0.02]" data-aos="fade-up" data-aos-delay="100">
                <div class="mb-6">
                    <span class="text-[10px] font-mono text-stone-500 uppercase tracking-widest">Short Term</span>
                    <h3 class="text-2xl font-bold text-white mt-1">1 Week Protocol</h3>
                </div>
                
                <div class="mb-8 pb-8 border-b border-white/5">
                    <div class="flex items-baseline gap-1">
                        <span class="text-4xl font-black text-white tracking-tight">₱850</span>
                    </div>
                    <p class="text-xs text-stone-400 mt-2">Full gym access + Personalized coaching sessions.</p>
                </div>

                <a href="register.php" class="block w-full py-3 bg-white/5 border border-white/10 hover:bg-white/10 text-white text-center text-xs font-bold tracking-[0.1em] uppercase rounded-lg transition-all duration-300">
                    Select Plan
                </a>
            </div>

            <!-- Package 2: 2 Weeks (Best Value) -->
            <div class="group relative bg-[#0f0f0f] border border-orange-500/40 rounded-[1.5rem] p-8 transform md:-translate-y-4 shadow-[0_0_40px_-10px_rgba(249,115,22,0.15)]" data-aos="fade-up" data-aos-delay="200">
                <!-- Highlight Badge -->
                <div class="absolute top-0 left-1/2 -translate-x-1/2 -translate-y-1/2 px-4 py-1 bg-orange-500 text-black text-[10px] font-bold tracking-[0.2em] uppercase rounded-full shadow-lg shadow-orange-500/20">
                    Recommended
                </div>

                <div class="mb-6 text-center">
                    <span class="text-[10px] font-mono text-orange-400 uppercase tracking-widest">Optimal Value</span>
                    <h3 class="text-3xl font-black text-white mt-1 italic">2 Weeks Protocol</h3>
                </div>
                
                <div class="mb-8 pb-8 border-b border-white/10 text-center">
                    <div class="flex items-baseline justify-center gap-1">
                        <span class="text-5xl font-black text-white tracking-tighter">₱1,700</span>
                    </div>
                    <p class="text-xs text-stone-300 mt-2 px-4">Double the intensity. Full coaching support for maximum impact.</p>
                </div>

                <a href="register.php" class="block w-full py-4 bg-orange-500 hover:bg-orange-400 text-black text-center text-xs font-black tracking-[0.1em] uppercase rounded-lg transition-all duration-300 shadow-lg shadow-orange-500/20">
                    Select Plan
                </a>
            </div>

            <!-- Package 3: 1 Month -->
            <div class="group relative bg-[#0a0a0a] border border-white/5 rounded-[1.5rem] p-8 transition-all duration-300 hover:border-orange-500/30 hover:bg-white/[0.02]" data-aos="fade-up" data-aos-delay="300">
                <div class="mb-6">
                    <span class="text-[10px] font-mono text-stone-500 uppercase tracking-widest">Long Term</span>
                    <h3 class="text-2xl font-bold text-white mt-1">1 Month Protocol</h3>
                </div>
                
                <div class="mb-8 pb-8 border-b border-white/5">
                    <div class="flex items-baseline gap-1">
                        <span class="text-4xl font-black text-white tracking-tight">₱3,500</span>
                    </div>
                    <p class="text-xs text-stone-400 mt-2">Complete system reboot. Full month of guided training.</p>
                </div>

                <a href="#booking" class="block w-full py-3 bg-white/5 border border-white/10 hover:bg-white/10 text-white text-center text-xs font-bold tracking-[0.1em] uppercase rounded-lg transition-all duration-300">
                    Select Plan
                </a>
            </div>

        </div>
    </div>
</section>

  <!-- Smooth Scroll Script -->
  <script>
    document.querySelectorAll('a.scroll-to-booking').forEach(anchor => {
      anchor.addEventListener('click', function(e) {
        e.preventDefault();
        document.querySelector('#booking').scrollIntoView({
          behavior: 'smooth'
        });
      });
    });
  </script>


 <div class="mt-24 max-w-3xl mx-auto px-4 relative z-10" data-aos="fade-up">
    
    <div class="text-center mb-16 relative">
        <div class="absolute top-1/2 left-1/2 transform -translate-x-1/2 -translate-y-1/2 w-32 h-32 bg-orange-500/20 rounded-full blur-3xl -z-10"></div>
        <h2 class="text-3xl sm:text-4xl font-bold text-white text-center mb-4 tracking-tight">
            Frequently Asked <span class="text-transparent bg-clip-text bg-gradient-to-r from-orange-400 to-amber-300">Questions</span>
        </h2>
        <p class="text-gray-400">Everything you need to know about our services.</p>
    </div>

    <div class="space-y-4" id="faq-container">

        <div class="faq-item group relative rounded-2xl border border-white/5 bg-white/5 backdrop-blur-md transition-all duration-500">
            <div class="absolute inset-0 rounded-2xl bg-gradient-to-r from-orange-500/0 via-orange-500/0 to-orange-500/0 opacity-0 group-hover:opacity-10 transition-opacity duration-500 pointer-events-none"></div>
            
            <button class="faq-toggle w-full flex justify-between items-center p-6 text-left focus:outline-none z-10 relative">
                <span class="font-medium text-lg text-white group-hover:text-orange-100 transition-colors duration-300">Can I change my plan later?</span>
                <div class="icon-wrapper w-10 h-10 rounded-full bg-white/5 flex items-center justify-center border border-white/10 transition-all duration-300 group-hover:border-orange-500/50 group-hover:bg-orange-500/10">
                    <span class="material-symbols-outlined text-orange-400 transition-transform duration-500">expand_more</span>
                </div>
            </button>
            <div class="faq-answer overflow-hidden max-h-0 transition-all duration-500 ease-in-out">
                <div class="p-6 pt-0 text-gray-300 leading-relaxed border-t border-white/5 mt-2">
                    <p>Yes! You can upgrade your plan or add coaching sessions at any time through your customer dashboard. For downgrades or specific adjustments, please contact our support team via the gym's official Facebook page.</p>
                </div>
            </div>
        </div>

        <div class="faq-item group relative rounded-2xl border border-white/5 bg-white/5 backdrop-blur-md transition-all duration-500">
            <button class="faq-toggle w-full flex justify-between items-center p-6 text-left focus:outline-none z-10 relative">
                <span class="font-medium text-lg text-white group-hover:text-orange-100 transition-colors duration-300">Is there a free trial?</span>
                <div class="icon-wrapper w-10 h-10 rounded-full bg-white/5 flex items-center justify-center border border-white/10 transition-all duration-300 group-hover:border-orange-500/50 group-hover:bg-orange-500/10">
                    <span class="material-symbols-outlined text-orange-400 transition-transform duration-500">expand_more</span>
                </div>
            </button>
            <div class="faq-answer overflow-hidden max-h-0 transition-all duration-500 ease-in-out">
                <div class="p-6 pt-0 text-gray-300 leading-relaxed border-t border-white/5 mt-2">
                    <p>We do not offer free trials at this time. However, our flexible walk-in rates are a great way to experience our facilities and community before committing to a membership plan.</p>
                </div>
            </div>
        </div>

        <div class="faq-item group relative rounded-2xl border border-white/5 bg-white/5 backdrop-blur-md transition-all duration-500">
            <button class="faq-toggle w-full flex justify-between items-center p-6 text-left focus:outline-none z-10 relative">
                <span class="font-medium text-lg text-white group-hover:text-orange-100 transition-colors duration-300">What payment methods do you accept?</span>
                <div class="icon-wrapper w-10 h-10 rounded-full bg-white/5 flex items-center justify-center border border-white/10 transition-all duration-300 group-hover:border-orange-500/50 group-hover:bg-orange-500/10">
                    <span class="material-symbols-outlined text-orange-400 transition-transform duration-500">expand_more</span>
                </div>
            </button>
            <div class="faq-answer overflow-hidden max-h-0 transition-all duration-500 ease-in-out">
                <div class="p-6 pt-0 text-gray-300 leading-relaxed border-t border-white/5 mt-2">
                    <p>We currently accept payments exclusively through GCash for a secure and convenient transaction process. You can pay by scanning our QR code or sending payment directly to our number, both available at the gym and on the booking page.</p>
                </div>
            </div>
        </div>

        <div class="faq-item group relative rounded-2xl border border-white/5 bg-white/5 backdrop-blur-md transition-all duration-500">
            <button class="faq-toggle w-full flex justify-between items-center p-6 text-left focus:outline-none z-10 relative">
                <span class="font-medium text-lg text-white group-hover:text-orange-100 transition-colors duration-300">Do you offer a student discount?</span>
                <div class="icon-wrapper w-10 h-10 rounded-full bg-white/5 flex items-center justify-center border border-white/10 transition-all duration-300 group-hover:border-orange-500/50 group-hover:bg-orange-500/10">
                    <span class="material-symbols-outlined text-orange-400 transition-transform duration-500">expand_more</span>
                </div>
            </button>
            <div class="faq-answer overflow-hidden max-h-0 transition-all duration-500 ease-in-out">
                <div class="p-6 pt-0 text-gray-300 leading-relaxed border-t border-white/5 mt-2">
                    <p>Yes, we do! We offer a 15% discount for verified students. To avail of the discount, simply sign up for an account and upload a valid student ID through your customer dashboard.</p>
                </div>
            </div>
        </div>

        <div class="faq-item group relative rounded-2xl border border-white/5 bg-white/5 backdrop-blur-md transition-all duration-500">
            <button class="faq-toggle w-full flex justify-between items-center p-6 text-left focus:outline-none z-10 relative">
                <span class="font-medium text-lg text-white group-hover:text-orange-100 transition-colors duration-300">What is your refund policy?</span>
                <div class="icon-wrapper w-10 h-10 rounded-full bg-white/5 flex items-center justify-center border border-white/10 transition-all duration-300 group-hover:border-orange-500/50 group-hover:bg-orange-500/10">
                    <span class="material-symbols-outlined text-orange-400 transition-transform duration-500">expand_more</span>
                </div>
            </button>
            <div class="faq-answer overflow-hidden max-h-0 transition-all duration-500 ease-in-out">
                <div class="p-6 pt-0 text-gray-300 leading-relaxed border-t border-white/5 mt-2">
                    <p>We offer a 100% refund for any booked and paid session if the scheduled trainer becomes unavailable and a suitable replacement cannot be arranged.</p>
                </div>
            </div>
        </div>

    </div>
</div>

<style>
    /* Premium Hover & Active States */
    .faq-item.active {
        background: rgba(255, 255, 255, 0.08); /* Slightly lighter on open */
        border-color: rgba(251, 146, 60, 0.4); /* Orange border */
        box-shadow: 0 0 30px -10px rgba(249, 115, 22, 0.25); /* Orange Glow */
    }

    /* Icon Rotation */
    .faq-toggle.active .icon-wrapper {
        background: rgba(249, 115, 22, 0.2);
        border-color: rgba(249, 115, 22, 0.6);
        transform: rotate(180deg);
    }
    
    .faq-toggle.active .icon-wrapper span {
        color: white;
    }
    
    /* Text Highlight on Active */
    .faq-item.active .faq-toggle span.font-medium {
        color: #fb923c; /* Orange-400 */
        text-shadow: 0 0 10px rgba(251, 146, 60, 0.3);
    }
</style>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const container = document.getElementById('faq-container');
        const items = container.querySelectorAll('.faq-item');

        // 1. Helper: Close an item safely
        const closeItem = (item) => {
            const button = item.querySelector('.faq-toggle');
            const answer = item.querySelector('.faq-answer');
            
            item.classList.remove('active');
            button.classList.remove('active');
            button.setAttribute('aria-expanded', 'false');
            
            // Explicitly set to null to remove inline style
            answer.style.maxHeight = null;
        };

        // 2. Helper: Open an item dynamically
        const openItem = (item) => {
            const button = item.querySelector('.faq-toggle');
            const answer = item.querySelector('.faq-answer');
            
            item.classList.add('active');
            button.classList.add('active');
            button.setAttribute('aria-expanded', 'true');
            
            // Calculate precise height based on content
            answer.style.maxHeight = answer.scrollHeight + "px";
        };

        // 3. Click Handler (Event Delegation)
        container.addEventListener('click', function(e) {
            const button = e.target.closest('.faq-toggle');
            if (!button) return; // Ignore clicks that aren't on the toggle

            const currentItem = button.closest('.faq-item');
            const isOpen = currentItem.classList.contains('active');

            // Close all other items (Accordion behavior)
            items.forEach(item => {
                if (item !== currentItem && item.classList.contains('active')) {
                    closeItem(item);
                }
            });

            // Toggle the clicked item
            if (isOpen) {
                closeItem(currentItem);
            } else {
                openItem(currentItem);
            }
        });

        // 4. Smart Resize Handler
        // If the window resizes (e.g. phone rotation), we must recalculate
        // the height of the OPEN item, otherwise text gets cut off.
        let resizeTimer;
        window.addEventListener('resize', () => {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(() => {
                const activeItem = container.querySelector('.faq-item.active');
                if (activeItem) {
                    const answer = activeItem.querySelector('.faq-answer');
                    // Force a recalculation
                    answer.style.maxHeight = "none"; // Release constraint momentarily
                    const newHeight = answer.scrollHeight;
                    answer.style.maxHeight = newHeight + "px"; // Apply new specific height
                }
            }, 100); // Debounce delay (100ms)
        });
    });
</script>


  <!-- Booking and Contact Section -->
<!-- Booking and Contact Section -->
<section id="booking" class="relative bg-[#050505] font-sans text-gray-300 antialiased overflow-hidden selection:bg-orange-500 selection:text-white">
  
  <!-- Subtle Ambient Background -->
  <div class="absolute inset-0 bg-[url('https://www.transparenttextures.com/patterns/cubes.png')] opacity-[0.02] pointer-events-none mix-blend-overlay"></div>
  <div id="booking-spotlight1" class="pointer-events-none absolute w-[600px] h-[600px] rounded-full bg-orange-600/5 blur-[120px] -top-[200px] -left-[100px] mix-blend-screen animate-pulse-slow"></div>
  <div id="booking-spotlight2" class="pointer-events-none absolute w-[500px] h-[500px] rounded-full bg-blue-900/5 blur-[100px] bottom-0 right-0 transform translate-x-1/4 translate-y-1/4 mix-blend-screen"></div>

  <div class="container mx-auto px-4 py-16 sm:px-6 lg:px-8 relative z-10">
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-12 lg:gap-16">
      
      <!-- LEFT COLUMN: Booking Info & Contact (Span 7/12) -->
      <div class="lg:col-span-7 flex flex-col gap-12">
        
        <!-- BOOKING INFO CARD -->
        <div class="group relative py-8 lg:py-12" data-aos="fade-right">
          <div class="relative z-10 space-y-8">
            <div class="space-y-4">
              <div class="inline-flex items-center gap-2 px-3 py-1.5 text-xs font-semibold text-orange-500 uppercase tracking-widest bg-orange-500/5 rounded-md">
                <span class="material-symbols-outlined text-[14px]">calendar_month</span>
                Book a Session
              </div>
              <h2 class="text-3xl sm:text-5xl font-bold text-white tracking-tight leading-tight">
                Ready to Start Your <span class="text-transparent bg-clip-text bg-gradient-to-r from-orange-400 to-red-500">Transformation?</span>
              </h2>
              <p class="text-base text-gray-400 font-normal leading-relaxed max-w-xl">
                We've streamlined our booking process to give you the best experience. All training sessions and class bookings are integrated into our exclusive member dashboard.
              </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 pt-4">
              <div class="flex items-start gap-5">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-white/5 text-gray-300 border border-white/10 group-hover:border-white/20 transition-colors">
                  <span class="material-symbols-outlined text-xl">person_add</span>
                </div>
                <div>
                  <h4 class="text-base font-bold text-white mb-1.5">1. Create Account</h4>
                  <p class="text-sm text-gray-500 leading-relaxed font-light">Sign up in seconds to join the Verso Gym community.</p>
                </div>
              </div>
              <div class="flex items-start gap-5">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-orange-500/10 text-orange-500 border border-orange-500/20 group-hover:bg-orange-500 group-hover:text-white transition-all">
                  <span class="material-symbols-outlined text-xl">touch_app</span>
                </div>
                <div>
                  <h4 class="text-base font-bold text-white mb-1.5">2. Book Securely</h4>
                  <p class="text-sm text-gray-500 leading-relaxed font-light">Access your dashboard to schedule and manage sessions.</p>
                </div>
              </div>
            </div>

            <div class="pt-8 flex flex-wrap gap-4 border-t border-white/5">
              <a href="register.php" class="relative inline-flex items-center justify-center gap-2 px-8 py-4 text-sm font-bold text-white tracking-widest uppercase bg-orange-600 hover:bg-orange-500 transition-colors group/btn rounded-[10px]">
                Register Now 
                <span class="material-symbols-outlined text-[18px] group-hover/btn:translate-x-1 transition-transform">arrow_forward</span>
              </a>
              <a href="login.php" class="relative inline-flex items-center justify-center gap-2 px-8 py-4 text-sm font-bold text-white tracking-widest uppercase border border-white/20 hover:bg-white/5 transition-colors group/btn rounded-[10px]">
                Login To Book 
                <span class="material-symbols-outlined text-[18px] group-hover/btn:translate-x-1 transition-transform">login</span>
              </a>
            </div>
          </div>
        </div>

        <!-- CONTACT FORM -->
        <div id="contact" class="group relative py-8 lg:py-12 border-t border-white/5" data-aos="fade-right" data-aos-delay="100">
          <div class="space-y-10">
            <div class="space-y-3">
              <h2 class="text-2xl sm:text-4xl font-bold text-white tracking-tight">Get In Touch</h2>
              <p class="text-gray-400 text-base font-light">Questions? Concerns? We are here to help.</p>
            </div>
            
            <form class="space-y-8" action="backend/contact.php" method="POST">
              <?php if (isset($_GET['contact_success'])): ?>
                <div class="bg-green-500/10 border-l-2 border-green-500 p-4 text-green-400 flex items-center gap-3 text-sm">
                  <span class="material-symbols-outlined">check_circle</span>
                  <span>Message sent successfully!</span>
                </div>
              <?php endif; ?>
              <?php if (isset($_GET['contact_error'])): ?>
                <div class="bg-red-500/10 border-l-2 border-red-500 p-4 text-red-400 flex items-center gap-3 text-sm">
                  <span class="material-symbols-outlined">error</span>
                  <span><?php echo htmlspecialchars($_GET['contact_error']); ?></span>
                </div>
              <?php endif; ?>

              <div class="grid grid-cols-1 sm:grid-cols-2 gap-8">
                <div class="space-y-3">
                    <label class="text-xs font-semibold uppercase tracking-widest text-gray-500">Name</label>
                    <input class="w-full bg-white/5 border border-white/10 py-3.5 px-4 text-white placeholder-gray-500 focus:border-blue-500 transition-colors outline-none rounded-[10px]" placeholder="Your Name" required type="text" name="name" />
                </div>
                <div class="space-y-3">
                    <label class="text-xs font-semibold uppercase tracking-widest text-gray-500">Email</label>
                    <input class="w-full bg-white/5 border border-white/10 py-3.5 px-4 text-white placeholder-gray-500 focus:border-blue-500 transition-colors outline-none rounded-[10px]" placeholder="Your Email" required type="email" name="email" />
                </div>
              </div>
              <div class="space-y-3 pt-4">
                <label class="text-xs font-semibold uppercase tracking-widest text-gray-500">Message</label>
                <textarea class="w-full bg-white/5 border border-white/10 py-3.5 px-4 text-white placeholder-gray-500 focus:border-blue-500 transition-colors outline-none resize-none rounded-[10px]" placeholder="Hello..." required rows="4" name="message"></textarea>
              </div>
              
              <button class="w-full sm:w-auto px-10 py-4 bg-white text-black font-bold uppercase tracking-widest text-sm hover:bg-gray-200 transition-colors mt-4 rounded-[10px]" type="submit">Send Message</button>
            </form>
          </div>
        </div>
      </div>

      <!-- RIGHT COLUMN: Location Info (Span 5/12) -->
      <div class="lg:col-span-5 flex flex-col gap-12 lg:sticky lg:top-24 lg:self-start" data-aos="fade-left" data-aos-delay="200">
        
        <!-- Info Card -->
        <div class="space-y-10 py-8 lg:py-12">
          <div class="space-y-3 border-l-2 border-orange-500 pl-6">
            <h2 class="text-3xl font-bold text-white tracking-tight">Our Location</h2>
            <p class="text-gray-400 text-base font-light">Verso Gym, Blk 14 Lot 1 Villa Zaragosa, Turo, Bocaue, Philippines</p>
          </div>

          <div class="space-y-6 flex flex-col pl-6">
             <a href="mailto:villaversogym@gmail.com" class="group flex items-center gap-5 transition-all">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-orange-500/10 text-orange-500 group-hover:bg-orange-500 group-hover:text-white transition-colors border border-orange-500/20">
                   <span class="material-symbols-outlined text-xl">email</span>
                </div>
                <div class="min-w-0">
                   <p class="text-[11px] text-gray-500 font-bold uppercase tracking-widest mb-1 group-hover:text-orange-400 transition-colors">Email Us</p>
                   <p class="text-white text-base font-light truncate">villaversogym@gmail.com</p>
                </div>
             </a>

             <a href="tel:+1234567890" class="group flex items-center gap-5 transition-all">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-blue-500/10 text-blue-400 group-hover:bg-blue-500 group-hover:text-white transition-colors border border-blue-500/20">
                   <span class="material-symbols-outlined text-xl">call</span>
                </div>
                <div class="min-w-0">
                   <p class="text-[11px] text-gray-500 font-bold uppercase tracking-widest mb-1 group-hover:text-blue-400 transition-colors">Call Us</p>
                   <p class="text-white text-base font-light truncate">+63 928-438-2365</p>
                </div>
             </a>

             <a href="https://www.facebook.com/profile.php?id=61558188146814" target="_blank" rel="noopener noreferrer" class="group flex items-center gap-5 transition-all">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-blue-600/10 text-blue-500 group-hover:bg-blue-600 group-hover:text-white transition-colors border border-blue-600/20">
                   <svg class="w-6 h-6 fill-current" viewBox="0 0 24 24"><path d="M22 12c0-5.523-4.477-10-10-10S2 6.477 2 12c0 4.991 3.657 9.128 8.438 9.878V14.89h-2.54V12h2.54V9.797c0-2.506 1.492-3.89 3.777-3.89 1.094 0 2.238.195 2.238.195v2.46h-1.26c-1.243 0-1.63.771-1.63 1.562V12h2.773l-.443 2.89h-2.33v7.045C18.343 21.128 22 16.991 22 12z"></path></svg>
                </div>
                <div class="min-w-0">
                   <p class="text-[11px] text-gray-500 font-bold uppercase tracking-widest mb-1 group-hover:text-blue-500 transition-colors">Follow Us</p>
                   <p class="text-white text-base font-light truncate">Facebook Page</p>
                </div>
             </a>
          </div>
        </div>

        <!-- Map -->
        <div class="relative h-72 sm:h-96 w-full overflow-hidden border border-white/10 bg-gray-100 group rounded-[10px]">
            <iframe 
                src="https://maps.google.com/maps?q=14.7994259,120.9341724&z=17&output=embed" 
                width="100%" 
                height="100%" 
                style="border:0;" 
                allowfullscreen="" 
                loading="lazy" 
                referrerpolicy="no-referrer-when-downgrade"
                class="absolute inset-0 w-full h-full">
            </iframe>
        </div>
      </div>

    </div>
  </div>
</section>

<div class="relative w-full overflow-hidden mb-10 md:mb-14" style="-webkit-mask-image: linear-gradient(to right, transparent, black 10%, black 90%, transparent); mask-image: linear-gradient(to right, transparent, black 10%, black 90%, transparent);">
  <div class="relative flex w-full">
    <!-- Marquee Animation (Ensure you have the marquee keyframes in your tailwind config) -->
    <div class="flex animate-marquee whitespace-nowrap will-change-transform">
      
      <!-- Content Block -->
      <div class="flex items-center space-x-12 px-6">
        
        <!-- Phrase Item -->
        <div class="flex items-center gap-6 group cursor-default">
          <span class="text-2xl md:text-3xl font-black uppercase tracking-tighter text-transparent bg-clip-text bg-gradient-to-br from-amber-300 via-orange-400 to-orange-600 opacity-90 group-hover:opacity-100 transition-all duration-700">
            No Pain No Gain
          </span>
          <div class="h-1.5 w-1.5 rounded-full bg-amber-500/40"></div>
        </div>

        <div class="flex items-center gap-6 group cursor-default">
          <span class="text-2xl md:text-3xl font-black uppercase tracking-tighter text-transparent bg-clip-text bg-gradient-to-br from-amber-300 via-orange-400 to-orange-600 opacity-90 group-hover:opacity-100 transition-all duration-700">
            Push Your Limits
          </span>
          <div class="h-1.5 w-1.5 rounded-full bg-amber-500/40"></div>
        </div>

        <div class="flex items-center gap-6 group cursor-default">
          <span class="text-2xl md:text-3xl font-black uppercase tracking-tighter text-transparent bg-clip-text bg-gradient-to-br from-amber-300 via-orange-400 to-orange-600 opacity-90 group-hover:opacity-100 transition-all duration-700">
            Train Hard
          </span>
          <div class="h-1.5 w-1.5 rounded-full bg-amber-500/40"></div>
        </div>
        
        <div class="flex items-center gap-6 group cursor-default">
          <span class="text-2xl md:text-3xl font-black uppercase tracking-tighter text-transparent bg-clip-text bg-gradient-to-br from-amber-300 via-orange-400 to-orange-600 opacity-90 group-hover:opacity-100 transition-all duration-700">
            Consistency is Key
          </span>
          <div class="h-1.5 w-1.5 rounded-full bg-amber-500/40"></div>
        </div>

      </div>

      <!-- Duplicate for seamless looping -->
      <div class="flex items-center space-x-12 px-6">
        <div class="flex items-center gap-6 group cursor-default">
          <span class="text-2xl md:text-3xl font-black uppercase tracking-tighter text-transparent bg-clip-text bg-gradient-to-br from-amber-300 via-orange-400 to-orange-600 opacity-90 group-hover:opacity-100 transition-all duration-700">
            No Pain No Gain
          </span>
          <div class="h-1.5 w-1.5 rounded-full bg-amber-500/40"></div>
        </div>

        <div class="flex items-center gap-6 group cursor-default">
          <span class="text-2xl md:text-3xl font-black uppercase tracking-tighter text-transparent bg-clip-text bg-gradient-to-br from-amber-300 via-orange-400 to-orange-600 opacity-90 group-hover:opacity-100 transition-all duration-700">
            Push Your Limits
          </span>
          <div class="h-1.5 w-1.5 rounded-full bg-amber-500/40"></div>
        </div>

        <div class="flex items-center gap-6 group cursor-default">
          <span class="text-2xl md:text-3xl font-black uppercase tracking-tighter text-transparent bg-clip-text bg-gradient-to-br from-amber-300 via-orange-400 to-orange-600 opacity-90 group-hover:opacity-100 transition-all duration-700">
            Train Hard
          </span>
          <div class="h-1.5 w-1.5 rounded-full bg-amber-500/40"></div>
        </div>
        
        <div class="flex items-center gap-6 group cursor-default">
          <span class="text-2xl md:text-3xl font-black uppercase tracking-tighter text-transparent bg-clip-text bg-gradient-to-br from-amber-300 via-orange-400 to-orange-600 opacity-90 group-hover:opacity-100 transition-all duration-700">
            Consistency is Key
          </span>
          <div class="h-1.5 w-1.5 rounded-full bg-amber-500/40"></div>
        </div>
      </div>

    </div>
  </div>
</div>


<style>
  @keyframes marquee {
    0% { transform: translateX(0); }
    100% { transform: translateX(-50%); }
  }

  .animate-marquee {
    animation: marquee 45s linear infinite; /* Slower speed for elegance */
    width: max-content;
  }
  
  /* Pause on hover for readability */
  .animate-marquee:hover {
    animation-play-state: paused;
  }
</style>


  <footer class="relative bg-[#020202] text-gray-400 pt-24 pb-8 overflow-hidden font-sans border-t border-white/5">
  
  <div class="absolute inset-0 bg-[url('https://www.transparenttextures.com/patterns/carbon-fibre.png')] opacity-[0.03] mix-blend-overlay pointer-events-none"></div>
  
  <div class="absolute -top-40 -left-40 w-[500px] h-[500px] rounded-full bg-orange-600/10 blur-[120px] pointer-events-none mix-blend-screen"></div>
  <div class="absolute top-0 right-0 w-[400px] h-[400px] rounded-full bg-blue-900/5 blur-[100px] pointer-events-none mix-blend-screen"></div>

  <div class="max-w-7xl mx-auto px-6 relative z-10">
    
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-12 lg:gap-8 mb-20">
      
      <div class="lg:col-span-4 space-y-6" data-aos="fade-up">
        <a href="#" class="flex items-center gap-2 group w-fit">
          <div class="relative w-10 h-10 flex items-center justify-center">
            <img src="img/logo.png" alt="Verso Gym Logo" class="w-full h-full object-contain transition-transform duration-300 group-hover:scale-110">
          </div>
          <span class="text-2xl font-black text-white tracking-tight uppercase">Verso<span class="text-transparent bg-clip-text bg-gradient-to-r from-orange-400 to-red-600">Gym</span></span>
        </a>
        <p class="text-gray-500 leading-relaxed text-sm max-w-sm">
          Forge your ultimate physique with elite coaching and state-of-the-art facilities. Join a community dedicated to breaking limits.
        </p>
        
        <div class="flex gap-3 pt-2">
          <a href="https://www.facebook.com/profile.php?id=61558188146814" target="_blank" class="group flex h-10 w-10 items-center justify-center rounded-full bg-white/5 border border-white/5 text-gray-400 transition-all duration-300 hover:bg-blue-600 hover:text-white hover:border-blue-500 hover:shadow-[0_0_15px_rgba(37,99,235,0.4)]">
            <i class="fab fa-facebook-f text-sm"></i>
          </a>
          <a href="#" class="group flex h-10 w-10 items-center justify-center rounded-full bg-white/5 border border-white/5 text-gray-400 transition-all duration-300 hover:bg-pink-600 hover:text-white hover:border-pink-500 hover:shadow-[0_0_15px_rgba(219,39,119,0.4)]">
            <i class="fab fa-instagram text-sm"></i>
          </a>
          <a href="#" class="group flex h-10 w-10 items-center justify-center rounded-full bg-white/5 border border-white/5 text-gray-400 transition-all duration-300 hover:bg-sky-500 hover:text-white hover:border-sky-400 hover:shadow-[0_0_15px_rgba(14,165,233,0.4)]">
            <i class="fab fa-twitter text-sm"></i>
          </a>
        </div>
      </div>

      <div class="lg:col-span-2" data-aos="fade-up" data-aos-delay="100">
        <h4 class="text-xs font-bold uppercase tracking-[0.2em] text-white/40 mb-8">Navigation</h4>
        <ul class="space-y-4 text-sm font-medium">
          <?php 
            $links = ['Home' => '#home', 'About Us' => '#about', 'Services' => '#services', 'Trainers' => '#coaching', 'Pricing' => '#membership'];
            foreach($links as $name => $href): 
          ?>
          <li>
            <a href="<?= $href ?>" class="group flex items-center gap-2 text-gray-400 hover:text-white transition-colors duration-300">
              <span class="w-1.5 h-1.5 rounded-full bg-orange-500 opacity-0 transition-all duration-300 group-hover:opacity-100 group-hover:bg-orange-400"></span>
              <span class="transition-transform duration-300 group-hover:translate-x-1"><?= $name ?></span>
            </a>
          </li>
          <?php endforeach; ?>
        </ul>
      </div>

      <div class="lg:col-span-3" data-aos="fade-up" data-aos-delay="200">
        <h4 class="text-xs font-bold uppercase tracking-[0.2em] text-white/40 mb-8">Contact Info</h4>
        <ul class="space-y-6">
          <li class="flex items-start gap-4 group cursor-pointer">
            <div class="mt-1 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-white/5 text-orange-500 ring-1 ring-white/10 transition-colors group-hover:bg-orange-500 group-hover:text-white">
              <i class="fas fa-map-marker-alt text-xs"></i>
            </div>
            <div>
              <p class="text-[10px] uppercase tracking-wider text-gray-500 mb-1">Visit Us</p>
              <p class="text-sm text-gray-300 group-hover:text-white transition-colors">Blk 14 Lot 1 Villa Zaragosa,<br>Turo, Bocaue, Philippines</p>
            </div>
          </li>
          <li class="flex items-start gap-4 group cursor-pointer">
            <div class="mt-1 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-white/5 text-orange-500 ring-1 ring-white/10 transition-colors group-hover:bg-orange-500 group-hover:text-white">
              <i class="fas fa-envelope text-xs"></i>
            </div>
            <div>
              <p class="text-[10px] uppercase tracking-wider text-gray-500 mb-1">Email Us</p>
              <a href="mailto:villaversogym@gmail.com" class="text-sm text-gray-300 group-hover:text-white transition-colors">villaversogym@gmail.com</a>
            </div>
          </li>
        </ul>
      </div>

      <div class="lg:col-span-3" data-aos="fade-up" data-aos-delay="300">
        <h4 class="text-xs font-bold uppercase tracking-[0.2em] text-white/40 mb-8">Stay Updated</h4>
        <p class="text-xs text-gray-500 mb-4">Get the latest workout tips and exclusive offers.</p>
        
        <form class="space-y-3">
          <div class="relative group">
            <input type="email" placeholder="Enter your email" class="w-full rounded-xl bg-white/5 border border-white/10 px-4 py-3 text-sm text-white placeholder-gray-600 outline-none focus:border-orange-500/50 focus:bg-white/10 focus:ring-1 focus:ring-orange-500/50 transition-all" />
            <button type="submit" class="absolute right-1.5 top-1.5 bottom-1.5 aspect-square rounded-lg bg-white/10 text-gray-400 hover:bg-orange-500 hover:text-white transition-all">
              <i class="fas fa-arrow-right text-xs"></i>
            </button>
          </div>
          <p class="text-[10px] text-gray-600">By subscribing, you agree to our Policy.</p>
        </form>
      </div>

    </div>

    <div class="relative border-t border-white/5 pt-8 flex flex-col md:flex-row items-center justify-between gap-4" data-aos="fade-up">
      <div class="absolute top-0 left-0 right-0 h-[1px] bg-gradient-to-r from-transparent via-orange-500/50 to-transparent opacity-50"></div>

      <div class="text-xs text-gray-500 font-medium">
        &copy; <?php echo date("Y"); ?> VersoGym. All rights reserved.
      </div>

      <div class="flex items-center gap-6 text-xs font-medium text-gray-500">
        <a href="#" class="hover:text-white transition-colors">Privacy Policy</a>
        <a href="#" class="hover:text-white transition-colors">Terms of Service</a>
        <a href="#" class="hover:text-white transition-colors">Cookie Settings</a>
      </div>

      <button onclick="window.scrollTo({top: 0, behavior: 'smooth'})" class="group flex items-center gap-2 rounded-full border border-white/10 bg-white/5 px-4 py-2 text-[10px] font-bold uppercase tracking-widest text-white hover:bg-orange-600 hover:border-orange-500 transition-all">
        Top
        <span class="material-symbols-outlined text-sm group-hover:-translate-y-0.5 transition-transform">arrow_upward</span>
      </button>
    </div>

  </div>
</footer>

  <!-- Back to Top Button -->
  <div class="group fixed bottom-24 right-6 z-50">
    <button id="backToTop" class="opacity-0 pointer-events-none w-12 h-12 flex items-center justify-center rounded-full bg-gradient-to-r from-[#ef3b1b] to-[#ff6b3a] text-white shadow-lg hover:scale-110 transition-all duration-500 animate-pulse-glow relative btn-hover" aria-label="Back to top">
      <i class="fas fa-arrow-up"></i>
      <span class="absolute right-14 top-1/2 -translate-y-1/2 opacity-0 translate-x-2 group-hover:translate-x-0 group-hover:opacity-100 bg-gradient-to-r from-[#ef3b1b] to-[#ff6b3a] text-white text-xs rounded px-2 py-1 whitespace-nowrap transition-all duration-300 shadow-lg tooltip-glow">Back to Top</span>
    </button>
  </div>

  <script>
    // Consolidated Scripts
    document.addEventListener("DOMContentLoaded", () => {
      // Page load animation
        // NEW: Spotlight input effect
        document.querySelectorAll('.spotlight-input').forEach(item => {
          item.addEventListener('mousemove', e => {
            const rect = item.getBoundingClientRect();
            const x = e.clientX - rect.left;
            const y = e.clientY - rect.top;
            item.style.setProperty('--x', `${x}px`);
            item.style.setProperty('--y', `${y}px`);
          });
        });
      document.body.classList.remove('opacity-0');

      // AOS Init
      if (typeof AOS !== 'undefined') {
        AOS.init({
          duration: 800,
          once: true,
          offset: 100,
        });
      }

      // Navbar blur effect
      const header = document.getElementById("site-header");
      window.addEventListener("scroll", () => {
        if (window.scrollY > 10) {
          header.classList.add("backdrop-blur-md", "bg-black/40");
          header.classList.remove("bg-transparent");
        } else {
          header.classList.remove("backdrop-blur-md", "bg-black/40");
          header.classList.add("bg-transparent");
        }
      });

      // Stats count-up
      const statValues = document.querySelectorAll(".stat-value");
      statValues.forEach(el => {
        const target = parseInt(el.getAttribute("data-target"));
        const suffix = el.getAttribute("data-suffix") || "";
        const prefix = el.getAttribute("data-prefix") || "";
        let current = 0;
        const increment = Math.ceil(target / 80);

        const update = () => {
          current += increment;
          if (current > target) current = target;
          el.textContent = `${prefix}${current}${suffix}`;
          if (current < target) requestAnimationFrame(update);
        };
        requestAnimationFrame(update);
      });

      // Smooth scroll for navlinks
      const navLinks = document.querySelectorAll('.nav-link');
      navLinks.forEach(link => {
        link.addEventListener('click', function(e) {
          e.preventDefault();
          const targetId = this.getAttribute('href');
          if (targetId.startsWith('#')) {
            const targetElement = document.getElementById(targetId.substring(1));
            if (targetElement) {
              const headerHeight = document.getElementById('site-header').offsetHeight;
              const targetPosition = targetElement.getBoundingClientRect().top + window.pageYOffset - headerHeight;
              window.scrollTo({
                top: targetPosition,
                behavior: 'smooth'
              });
            }
          } else {
            window.location.href = targetId;
          }
        });
      });

      // Active Navlink Highlighting
      const sections = document.querySelectorAll("section[id]");
      const navLinkElements = document.querySelectorAll("nav ul li a");

      function activateNavLink() {
        let scrollY = window.pageYOffset;
        let currentSectionId = "";

        sections.forEach((section) => {
          const sectionHeight = section.offsetHeight;
          const sectionTop = section.offsetTop - 120;
          if (scrollY > sectionTop && scrollY <= sectionTop + sectionHeight) {
            currentSectionId = section.getAttribute("id");
          }
        });

        navLinkElements.forEach((link) => {
          link.classList.remove("active");
          if (link.getAttribute("href") === "#" + currentSectionId) {
            link.classList.add("active");
          }
        });
      }
      window.addEventListener("scroll", activateNavLink);
      activateNavLink();

      // FAQ Accordion
      const faqToggles = document.querySelectorAll(".faq-toggle");
      faqToggles.forEach((toggle) => {
        toggle.addEventListener("click", () => {
          const isActive = toggle.classList.contains("active");
          // Close all accordions
          faqToggles.forEach(t => {
            t.classList.remove("active");
            t.nextElementSibling.classList.remove('open');
          });
          // If the clicked one wasn't active, open it
          if (!isActive) {
            toggle.classList.add("active");
            toggle.nextElementSibling.classList.add('open');
          }
        });
      });

      // Back to Top Button
      const backToTop = document.getElementById("backToTop");
      window.addEventListener("scroll", () => {
        if (window.scrollY > 300) {
          backToTop.classList.remove("opacity-0", "pointer-events-none");
          backToTop.classList.add("opacity-100");
        } else {
          backToTop.classList.add("opacity-0", "pointer-events-none");
          backToTop.classList.remove("opacity-100");
        }
      });
      backToTop.addEventListener("click", () => {
        window.scrollTo({
          top: 0,
          behavior: "smooth"
        });
      });
    });

    // NEW: Fetch and display trainer ratings
    async function fetchTrainerRatings() {
        const trainerCards = document.querySelectorAll('article[data-trainer-id]');
        for (const card of trainerCards) {
            const trainerId = card.dataset.trainerId;
            const avgRatingEl = card.querySelector('.average-rating');
            if (!trainerId || !avgRatingEl) continue;

            try {
              const response = await fetch(`api.php?action=get_trainer_ratings&trainer_id=${trainerId}`);
              if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
              }
                const data = await response.json();
              const averageRating = Number(data.average_rating || 0);
              const reviewCount = Number(data.review_count || 0);

              if (averageRating > 0) {
                    let stars = '';
                    for (let i = 1; i <= 5; i++) {
                  stars += `<span class="material-symbols-outlined text-base ${i <= Math.round(averageRating) ? 'text-yellow-400' : 'text-gray-600'}">star</span>`;
                    }
                avgRatingEl.innerHTML = `${stars} <span class="ml-1 text-xs text-gray-400">(${averageRating.toFixed(1)} · ${reviewCount})</span>`;
                } else {
                    avgRatingEl.innerHTML = '<span class="text-xs text-gray-500">No ratings yet</span>';
                }
            } catch (error) {
                console.error(`Failed to fetch ratings for trainer ${trainerId}:`, error);
                avgRatingEl.innerHTML = '<span class="text-xs text-red-500">Error loading ratings</span>';
            }
          }
    }

    fetchTrainerRatings();

  </script>
</body>
<?php include 'chat_bot_services/customerdash-chatbot/public-homepage-chatbot/vance-chatbot-widget.php'; // This now has access to $csrf_token ?>
</html>