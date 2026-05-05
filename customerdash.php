<?php
// customerdash.php
require_once __DIR__ . '/config.php';

require_once __DIR__ . '/backend/csrf.php'; // CSRF functions need the session from config.php
require_once('vendor/autoload.php');

header_remove('X-Powered-By'); // reduce information leakage

// Authentication check
if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
    // Not logged in -> redirect to login (registration link available on login page)
    header('Location: login.php');
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$csrf_token = csrf_generate(); // Generate CSRF token for the frontend

// Ensure CSRF token exists
if (empty($_SESSION['csrf_token'])) {
    csrf_generate();
}

function get_completed_sessions_for_rating($user_id) {
    try {
        $conn = getDbConnection();
        $stmt = $conn->prepare("
            SELECT b.id, b.title, b.date, b.trainer_id, t.name as trainer_name
            FROM bookings b
            JOIN trainers t ON b.trainer_id = t.id
            WHERE b.user_id = ? AND b.status = 'Completed' 
            AND b.id NOT IN (SELECT booking_id FROM trainer_ratings WHERE user_id = ?)
            ORDER BY b.date DESC
        ");
        $stmt->bind_param('ii', $user_id, $user_id);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $conn->close();
        return $rows;
    } catch (Throwable $e) {
        error_log('get_completed_sessions_for_rating failed: ' . $e->getMessage());
        return [];
    }
}
$sessions_to_rate = get_completed_sessions_for_rating($user_id);
$csrf_token = $_SESSION['csrf_token'];
$user_id = $_SESSION['user_id'];

// Pass PHP constants to JavaScript
echo "<script>\n";
echo "    window.STUDENT_DISCOUNT_PERCENTAGE = " . (defined('STUDENT_DISCOUNT_PERCENTAGE') ? STUDENT_DISCOUNT_PERCENTAGE : 0) . ";\n";
echo "    window.PAYMONGO_PUBLIC_KEY = '" . htmlspecialchars($_ENV['PAYMONGO_PUBLIC_KEY'] ?? '', ENT_QUOTES, 'UTF-8') . "';\n";
echo "</script>\n";

?>
<!DOCTYPE html> 
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1.0" />
    <title>Verso Gym - Customer Dashboard</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200" rel="stylesheet" />
    <link href="assets/style.css" rel="stylesheet" />
    <link href="assets/css/customerdash-mobile.css" rel="stylesheet" />
    <link href="chat_bot_services/customerdash-chatbot/gemini-chatbot.style.css" rel="stylesheet" /> <!-- ADD THIS LINE -->
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js"></script>    <script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.6.0/dist/confetti.browser.min.js"></script>
    <script src="https://unpkg.com/@lottiefiles/lottie-player@latest/dist/lottie-player.js"></script>
    <!-- Alpine Plugins (must come BEFORE Alpine Core) -->
    <script defer src="https://cdn.jsdelivr.net/npm/@alpinejs/intersect@3.x.x/dist/cdn.min.js"></script>
    <!-- ADD THIS LINE: Alpine Collapse Plugin -->
    <script defer src="https://cdn.jsdelivr.net/npm/@alpinejs/collapse@3.x.x/dist/cdn.min.js"></script>
    <!-- Alpine Core -->
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <!-- App Script -->
    <script src="assets/js/script.js"></script>
    <script src="https://js.paymongo.com/v1/paymongo.js"></script>
    <script>
        // Request permission for notifications
        function requestNotificationPermission() {
            if (!("Notification" in window)) {
                console.log("This browser does not support notifications.");
                return;
            }

            // Only ask for permission if it has not been granted or denied yet.
            if (Notification.permission === 'default') {
                Notification.requestPermission().then((permission) => {
                    if (permission === "granted") {
                        console.log("Notification permission granted.");
                    } else {
                        console.log("Notification permission was not granted.");
                    }
                });
            }
        }

        // Function to display a notification
        function showNotification(title, message, icon) {
            if (Notification.permission === "granted") {
                new Notification(title, {
                    body: message,
                    icon: icon || 'img/logo.png', // Default icon if none provided
                });
            }
        }
    </script>

    <style>
        /* Custom Scrollbar for Webkit browsers (Chrome, Safari, Edge) */
        #customer-sidebar::-webkit-scrollbar,
        #main-content::-webkit-scrollbar {
            width: 8px;
            /* width of the entire scrollbar */
        }

        #customer-sidebar::-webkit-scrollbar-track,
        #main-content::-webkit-scrollbar-track {
            background: rgba(28, 25, 23, 0.1);
            /* a very transparent track */
            border-radius: 10px;
        }

        #customer-sidebar::-webkit-scrollbar-thumb,
        #main-content::-webkit-scrollbar-thumb {
            background-color: rgba(249, 115, 22, 0.5);
            /* semi-transparent orange */
            border-radius: 10px;
            border: 2px solid transparent;
            background-clip: content-box;
        }

        #customer-sidebar::-webkit-scrollbar-thumb:hover,
        #main-content::-webkit-scrollbar-thumb:hover {
            background-color: rgba(249, 115, 22, 0.8);
        }

       /* Custom micro-animations & utilities */
    @keyframes floaty {
      0% { transform: translateY(0px); }
      50% { transform: translateY(-6px); }
      100% { transform: translateY(0px); }
    }
    .animate-floaty { animation: floaty 4s ease-in-out infinite; }

    @keyframes soft-pulse {
      0% { box-shadow: 0 0 0 rgba(0,0,0,0); }
      50% { box-shadow: 0 10px 30px rgba(255,165,90,0.06); }
      100% { box-shadow: 0 0 0 rgba(0,0,0,0); }
    }
    .soft-pulse { animation: soft-pulse 3.4s ease-in-out infinite; }

    /* small shake used for invalid inputs */
    @keyframes shake {
      0%,100%{ transform: translateX(0) }
      20%,80%{ transform: translateX(-6px) }
      40%,60%{ transform: translateX(6px) }
    }
    .animate-shake { animation: shake .36s ease-in-out; }

    /* luxury gradient */
    .luxury-gradient {
      background: linear-gradient(90deg, rgba(255,248,240,0.02) 0%, rgba(255,236,210,0.03) 50%, rgba(255,245,238,0.01) 100%);
    }

    /* subtle glass border */
    .glass-border {
      border: 1px solid rgba(255,245,235,0.04);
      backdrop-filter: blur(8px) saturate(120%);
      -webkit-backdrop-filter: blur(8px) saturate(120%);
    }

        [x-cloak] {
            display: none !important;
        }

    </style>

</head>

<body class="font-sans spotlight-bg">
        <div class="flex w-full min-h-screen relative"
            x-data="versoGymApp()"
            x-init="csrfToken = '<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>'; currentUserId = <?php echo json_encode($user_id); ?>; init()"
            @open-booking-modal.window="showBookingModal = true"
            x-cloak
            x-show="isAppReady">

        <!-- NEW: Canvas for Confetti Animation -->
        <canvas id="confetti-canvas" class="fixed top-0 left-0 w-full h-full pointer-events-none z-[200]"></canvas>

        <div x-show="isMobileSidebarOpen && isMobileViewport"
             x-transition.opacity
             @click="closeMobileSidebar()"
             class="fixed inset-0 bg-black/70 z-40 lg:hidden"
             x-cloak>
        </div>

        <?php
        if (isset($_SESSION['booking_after_register']) && $_SESSION['booking_after_register']) {
            echo "<script>
        document.addEventListener('DOMContentLoaded', function() { // Use customClass for Swal.fire
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    title: 'Registration & Booking Successful!',
                    text: 'Your account is created and your booking has been submitted.',
                    icon: 'success',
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
        });
    </script>";
            // Unset the session variable so it doesn't show again on refresh
            unset($_SESSION['booking_after_register']);
        }
        ?>

      <!-- Sidebar -->
<aside id="customer-sidebar" 
       class="flex-shrink-0 bg-gradient-to-b from-[#3a1000]/95 via-[#150500]/95 to-black/95 backdrop-blur-3xl border-r border-orange-500/20 flex flex-col justify-between h-screen sticky top-0 overflow-y-auto scrollbar-hide transition-all duration-500 z-50 group/sidebar shadow-[10px_0_40px_-10px_rgba(234,88,12,0.15)]" 
    :class="[sidebarCollapsed ? 'w-[5.5rem]' : 'w-72', isMobileSidebarOpen ? 'mobile-sidebar-open' : 'mobile-sidebar-closed']">
    
    <div class="flex flex-col h-full relative">
        <!-- Subtle Noise Texture for Premium Feel -->
        <div class="absolute inset-0 bg-[url('data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI0MDAiIGhlaWdodD0iNDAwIj48ZmlsdGVyIGlkPSJhIj48ZmVUdXJidWxlbmNlIGJhc2VGcmVxdWVuY3k9Ii41IiBudW1PY3RhdmVzPSIxIiBzdGl0Y2hUaWxlcz0ic3RpdGNoIi8+PC9maWx0ZXI+PHJlY3Qgd2lkdGg9IjEwMCUiIGhlaWdodD0iMTAwJSIgZmlsdGVyPSJ1cmwoI2EpIiBvcGFjaXR5PSIwLjA1Ii8+PC9zdmc+')] pointer-events-none opacity-20 mix-blend-overlay"></div>

        <!-- Logo Section -->
        <div class="h-24 flex items-center px-6 mb-2 transition-all duration-300 relative z-10" 
             :class="sidebarCollapsed ? 'justify-center px-0' : 'justify-start'">
            <div class="relative flex items-center gap-3">
                <div class="relative w-10 h-10 flex-shrink-0 group cursor-pointer">
                    <div class="absolute -inset-2 bg-orange-500/30 rounded-full blur-xl opacity-0 group-hover:opacity-100 transition duration-500"></div>
                    <img src="img/logo.png" alt="Verso Gym" class="w-full h-full object-contain relative z-10 drop-shadow-[0_0_10px_rgba(249,115,22,0.5)]">
                </div>
                <h1 class="text-2xl font-black text-transparent bg-clip-text bg-gradient-to-r from-white to-orange-200 tracking-tighter whitespace-nowrap overflow-hidden transition-all duration-300 origin-left drop-shadow-md" 
                    :class="sidebarCollapsed ? 'w-0 opacity-0 scale-0' : 'w-auto opacity-100 scale-100'">
                    VERSO
                </h1>
            </div>
        </div>

        <!-- Navigation -->
        <nav class="flex-1 px-4 space-y-2 relative z-10">
            
            <!-- Dashboard -->
            <a href="#" @click.prevent="setView('dashboard')" 
               class="relative flex items-center gap-4 px-4 py-3.5 rounded-2xl transition-all duration-300 group overflow-hidden"
               :class="currentView === 'dashboard' ? 'bg-orange-500/10 text-white border border-orange-500/10 shadow-[0_0_20px_-5px_rgba(249,115,22,0.1)]' : 'text-stone-400 hover:text-white hover:bg-white/5'">
                
                <!-- Active Indicator -->
                <div class="absolute left-0 top-1/2 -translate-y-1/2 w-1 h-8 bg-orange-500 rounded-r-full transition-all duration-300 shadow-[0_0_10px_rgba(249,115,22,0.8)]"
                     :class="currentView === 'dashboard' ? 'opacity-100' : 'opacity-0 -translate-x-full'"></div>
                
                <span class="material-symbols-outlined text-2xl transition-colors duration-300"
                      :class="currentView === 'dashboard' ? 'text-orange-500 drop-shadow-[0_0_5px_rgba(249,115,22,0.5)]' : 'group-hover:text-orange-400'">dashboard</span>
                
                <span class="font-bold text-sm whitespace-nowrap transition-all duration-300 origin-left"
                      :class="sidebarCollapsed ? 'w-0 opacity-0 translate-x-10' : 'w-auto opacity-100 translate-x-0'">
                    Dashboard
                </span>
            </a>

            <!-- BMI Calculator -->
            <a href="#" @click.prevent="setView('bmi_calculator')" 
               class="relative flex items-center gap-4 px-4 py-3.5 rounded-2xl transition-all duration-300 group overflow-hidden"
               :class="currentView === 'bmi_calculator' ? 'bg-orange-500/10 text-white border border-orange-500/10 shadow-[0_0_20px_-5px_rgba(249,115,22,0.1)]' : 'text-stone-400 hover:text-white hover:bg-white/5'">
                
                <div class="absolute left-0 top-1/2 -translate-y-1/2 w-1 h-8 bg-orange-500 rounded-r-full transition-all duration-300 shadow-[0_0_10px_rgba(249,115,22,0.8)]"
                     :class="currentView === 'bmi_calculator' ? 'opacity-100' : 'opacity-0 -translate-x-full'"></div>

                <span class="material-symbols-outlined text-2xl transition-colors duration-300"
                      :class="currentView === 'bmi_calculator' ? 'text-orange-500 drop-shadow-[0_0_5px_rgba(249,115,22,0.5)]' : 'group-hover:text-orange-400'">calculate</span>
                
                <span class="font-bold text-sm whitespace-nowrap transition-all duration-300 origin-left"
                      :class="sidebarCollapsed ? 'w-0 opacity-0 translate-x-10' : 'w-auto opacity-100 translate-x-0'">
                    BMI Calculator
                </span>
            </a>

            <!-- Schedule (Locked Logic) -->
            <a href="#" @click.prevent="profile.membershipStatus === 'active' ? setView('schedule') : showMembershipPrompt('Schedule')" 
               class="relative flex items-center gap-4 px-4 py-3.5 rounded-2xl transition-all duration-300 group overflow-hidden"
               :class="[
                   currentView === 'schedule' ? 'bg-orange-500/10 text-white border border-orange-500/10 shadow-[0_0_20px_-5px_rgba(249,115,22,0.1)]' : 'text-stone-400 hover:text-white hover:bg-white/5',
                   profile.membershipStatus !== 'active' ? 'opacity-70 hover:opacity-100' : ''
               ]">
                
                <div class="absolute left-0 top-1/2 -translate-y-1/2 w-1 h-8 bg-orange-500 rounded-r-full transition-all duration-300 shadow-[0_0_10px_rgba(249,115,22,0.8)]"
                     :class="currentView === 'schedule' ? 'opacity-100' : 'opacity-0 -translate-x-full'"></div>

                <div class="relative">
                    <span class="material-symbols-outlined text-2xl transition-colors duration-300"
                          :class="currentView === 'schedule' ? 'text-orange-500 drop-shadow-[0_0_5px_rgba(249,115,22,0.5)]' : 'group-hover:text-orange-400'">event</span>
                    <template x-if="profile.membershipStatus !== 'active'">
                        <div class="absolute -top-1 -right-1 w-2.5 h-2.5 bg-[#1a0500] rounded-full flex items-center justify-center border border-orange-900">
                            <div class="w-1.5 h-1.5 bg-yellow-500 rounded-full animate-pulse shadow-[0_0_5px_rgba(234,179,8,0.8)]"></div>
                        </div>
                    </template>
                </div>
                
                <div class="flex-1 flex justify-between items-center overflow-hidden transition-all duration-300"
                     :class="sidebarCollapsed ? 'w-0 opacity-0 translate-x-10' : 'w-auto opacity-100 translate-x-0'">
                    <span class="font-bold text-sm whitespace-nowrap">My Schedule</span>
                    <template x-if="profile.membershipStatus !== 'active'">
                        <span class="material-symbols-outlined text-sm text-yellow-500 drop-shadow-md">lock</span>
                    </template>
                </div>
            </a>

            <!-- Membership -->
            <a href="#" @click.prevent="setView('membership')" 
               class="relative flex items-center gap-4 px-4 py-3.5 rounded-2xl transition-all duration-300 group overflow-hidden"
               :class="currentView === 'membership' ? 'bg-orange-500/10 text-white border border-orange-500/10 shadow-[0_0_20px_-5px_rgba(249,115,22,0.1)]' : 'text-stone-400 hover:text-white hover:bg-white/5'">
                
                <div class="absolute left-0 top-1/2 -translate-y-1/2 w-1 h-8 bg-orange-500 rounded-r-full transition-all duration-300 shadow-[0_0_10px_rgba(249,115,22,0.8)]"
                     :class="currentView === 'membership' ? 'opacity-100' : 'opacity-0 -translate-x-full'"></div>

                <span class="material-symbols-outlined text-2xl transition-colors duration-300"
                      :class="currentView === 'membership' ? 'text-orange-500 drop-shadow-[0_0_5px_rgba(249,115,22,0.5)]' : 'group-hover:text-orange-400'">credit_card</span>
                
                <span class="font-bold text-sm whitespace-nowrap transition-all duration-300 origin-left"
                      :class="sidebarCollapsed ? 'w-0 opacity-0 translate-x-10' : 'w-auto opacity-100 translate-x-0'">
                    Membership
                </span>
            </a>

            <!-- Transaction -->
            <a href="#" @click.prevent="setView('last_transaction')" 
               class="relative flex items-center gap-4 px-4 py-3.5 rounded-2xl transition-all duration-300 group overflow-hidden"
               :class="currentView === 'last_transaction' ? 'bg-orange-500/10 text-white border border-orange-500/10 shadow-[0_0_20px_-5px_rgba(249,115,22,0.1)]' : 'text-stone-400 hover:text-white hover:bg-white/5'">
                
                <div class="absolute left-0 top-1/2 -translate-y-1/2 w-1 h-8 bg-orange-500 rounded-r-full transition-all duration-300 shadow-[0_0_10px_rgba(249,115,22,0.8)]"
                     :class="currentView === 'last_transaction' ? 'opacity-100' : 'opacity-0 -translate-x-full'"></div>

                <span class="material-symbols-outlined text-2xl transition-colors duration-300"
                      :class="currentView === 'last_transaction' ? 'text-orange-500 drop-shadow-[0_0_5px_rgba(249,115,22,0.5)]' : 'group-hover:text-orange-400'">receipt_long</span>
                
                <span class="font-bold text-sm whitespace-nowrap transition-all duration-300 origin-left"
                      :class="sidebarCollapsed ? 'w-0 opacity-0 translate-x-10' : 'w-auto opacity-100 translate-x-0'">
                    Transactions
                </span>
            </a>

            <!-- Notifications -->
            <a href="#" @click.prevent="setView('notifications')" 
               class="relative flex items-center gap-4 px-4 py-3.5 rounded-2xl transition-all duration-300 group overflow-hidden"
               :class="currentView === 'notifications' ? 'bg-orange-500/10 text-white border border-orange-500/10 shadow-[0_0_20px_-5px_rgba(249,115,22,0.1)]' : 'text-stone-400 hover:text-white hover:bg-white/5'">
                
                <div class="absolute left-0 top-1/2 -translate-y-1/2 w-1 h-8 bg-orange-500 rounded-r-full transition-all duration-300 shadow-[0_0_10px_rgba(249,115,22,0.8)]"
                     :class="currentView === 'notifications' ? 'opacity-100' : 'opacity-0 -translate-x-full'"></div>

                <div class="relative">
                    <span class="material-symbols-outlined text-2xl transition-colors duration-300"
                          :class="currentView === 'notifications' ? 'text-orange-500 drop-shadow-[0_0_5px_rgba(249,115,22,0.5)]' : 'group-hover:text-orange-400'">notifications</span>
                    <div x-show="unreadNotificationsCount > 0" class="absolute -top-0.5 -right-0.5 w-2.5 h-2.5 bg-red-500 rounded-full border-2 border-[#1a0500] shadow-sm"></div>
                </div>
                
                <div class="flex-1 flex justify-between items-center overflow-hidden transition-all duration-300"
                     :class="sidebarCollapsed ? 'w-0 opacity-0 translate-x-10' : 'w-auto opacity-100 translate-x-0'">
                    <span class="font-bold text-sm whitespace-nowrap">Notifications</span>
                    <span x-show="unreadNotificationsCount > 0" x-text="unreadNotificationsCount > 9 ? '9+' : unreadNotificationsCount" class="px-2 py-0.5 bg-red-500/20 text-red-400 text-[10px] font-bold rounded-md border border-red-500/30 shadow-[0_0_10px_rgba(239,68,68,0.2)]"></span>
                </div>
            </a>

            <!-- Profile -->
            <a href="#profile" @click.prevent="setView('profile')" 
               class="relative flex items-center gap-4 px-4 py-3.5 rounded-2xl transition-all duration-300 group overflow-hidden"
               :class="currentView === 'profile' ? 'bg-orange-500/10 text-white border border-orange-500/10 shadow-[0_0_20px_-5px_rgba(249,115,22,0.1)]' : 'text-stone-400 hover:text-white hover:bg-white/5'">
                
                <div class="absolute left-0 top-1/2 -translate-y-1/2 w-1 h-8 bg-orange-500 rounded-r-full transition-all duration-300 shadow-[0_0_10px_rgba(249,115,22,0.8)]"
                     :class="currentView === 'profile' ? 'opacity-100' : 'opacity-0 -translate-x-full'"></div>

                <span class="material-symbols-outlined text-2xl transition-colors duration-300"
                      :class="currentView === 'profile' ? 'text-orange-500 drop-shadow-[0_0_5px_rgba(249,115,22,0.5)]' : 'group-hover:text-orange-400'">person</span>
                
                <span class="font-bold text-sm whitespace-nowrap transition-all duration-300 origin-left"
                      :class="sidebarCollapsed ? 'w-0 opacity-0 translate-x-10' : 'w-auto opacity-100 translate-x-0'">
                    Profile
                </span>
            </a>

            <div class="my-4 border-t border-orange-500/10 mx-2"></div>

            <!-- Community Group -->
            <p class="px-4 text-[10px] font-bold text-orange-500/70 uppercase tracking-widest mb-1 transition-all duration-300 shadow-orange-500/50" 
               :class="sidebarCollapsed ? 'opacity-0' : 'opacity-100'">Community</p>

            <!-- Feeds -->
            <a href="#" @click.prevent="profile.membershipStatus === 'active' ? setView('feeds') : showMembershipPrompt('Feeds')" 
               id="feeds-nav-link"
               class="relative flex items-center gap-4 px-4 py-3.5 rounded-2xl transition-all duration-300 group overflow-hidden"
               :class="[
                   currentView === 'feeds' ? 'bg-blue-500/10 text-white border border-blue-500/10 shadow-[0_0_20px_-5px_rgba(59,130,246,0.1)]' : 'text-stone-400 hover:text-white hover:bg-white/5',
                   profile.membershipStatus !== 'active' ? 'opacity-70 hover:opacity-100' : ''
               ]">
                
                <div class="absolute left-0 top-1/2 -translate-y-1/2 w-1 h-8 bg-blue-500 rounded-r-full transition-all duration-300 shadow-[0_0_10px_rgba(59,130,246,0.8)]"
                     :class="currentView === 'feeds' ? 'opacity-100' : 'opacity-0 -translate-x-full'"></div>

                <div class="relative">
                    <span class="material-symbols-outlined text-2xl transition-colors duration-300"
                          :class="currentView === 'feeds' ? 'text-blue-500 drop-shadow-[0_0_5px_rgba(59,130,246,0.5)]' : 'group-hover:text-blue-400'">dynamic_feed</span>
                    <div x-show="newFeedPostsCount > 0" class="absolute -top-0.5 -right-0.5 w-2.5 h-2.5 bg-blue-500 rounded-full border-2 border-[#1a0500]"></div>
                </div>
                
                <div class="flex-1 flex justify-between items-center overflow-hidden transition-all duration-300"
                     :class="sidebarCollapsed ? 'w-0 opacity-0 translate-x-10' : 'w-auto opacity-100 translate-x-0'">
                    <span class="font-bold text-sm whitespace-nowrap">Feeds</span>
                    <template x-if="profile.membershipStatus !== 'active'">
                        <span class="material-symbols-outlined text-sm text-yellow-500 drop-shadow-md">lock</span>
                    </template>
                </div>
            </a>

            <!-- Buddies -->
            <a href="#" @click.prevent="profile.membershipStatus === 'active' ? setView('buddies') : showMembershipPrompt('Buddies')" 
               id="buddies-nav-link"
               class="relative flex items-center gap-4 px-4 py-3.5 rounded-2xl transition-all duration-300 group overflow-hidden"
               :class="[
                   currentView === 'buddies' ? 'bg-green-500/10 text-white border border-green-500/10 shadow-[0_0_20px_-5px_rgba(34,197,94,0.1)]' : 'text-stone-400 hover:text-white hover:bg-white/5',
                   profile.membershipStatus !== 'active' ? 'opacity-70 hover:opacity-100' : ''
               ]">
                
                <div class="absolute left-0 top-1/2 -translate-y-1/2 w-1 h-8 bg-green-500 rounded-r-full transition-all duration-300 shadow-[0_0_10px_rgba(34,197,94,0.8)]"
                     :class="currentView === 'buddies' ? 'opacity-100' : 'opacity-0 -translate-x-full'"></div>

                <div class="relative">
                    <span class="material-symbols-outlined text-2xl transition-colors duration-300"
                          :class="currentView === 'buddies' ? 'text-green-500 drop-shadow-[0_0_5px_rgba(34,197,94,0.5)]' : 'group-hover:text-green-400'">groups</span>
                    <div x-show="incomingBuddyRequests.length > 0" class="absolute -top-0.5 -right-0.5 w-2.5 h-2.5 bg-green-500 rounded-full border-2 border-[#1a0500]"></div>
                </div>
                
                <div class="flex-1 flex justify-between items-center overflow-hidden transition-all duration-300"
                     :class="sidebarCollapsed ? 'w-0 opacity-0 translate-x-10' : 'w-auto opacity-100 translate-x-0'">
                    <span class="font-bold text-sm whitespace-nowrap">Buddies</span>
                    <template x-if="profile.membershipStatus !== 'active'">
                        <span class="material-symbols-outlined text-sm text-yellow-500 drop-shadow-md">lock</span>
                    </template>
                </div>
            </a>

            <!-- Chat -->
            <a href="#" @click.prevent="profile.membershipStatus === 'active' ? setView('chat') : showMembershipPrompt('Chat')" 
               id="chat-nav-link"
               class="relative flex items-center gap-4 px-4 py-3.5 rounded-2xl transition-all duration-300 group overflow-hidden"
               :class="[
                   currentView === 'chat' ? 'bg-purple-500/10 text-white border border-purple-500/10 shadow-[0_0_20px_-5px_rgba(168,85,247,0.1)]' : 'text-stone-400 hover:text-white hover:bg-white/5',
                   profile.membershipStatus !== 'active' ? 'opacity-70 hover:opacity-100' : ''
               ]">
                
                <div class="absolute left-0 top-1/2 -translate-y-1/2 w-1 h-8 bg-purple-500 rounded-r-full transition-all duration-300 shadow-[0_0_10px_rgba(168,85,247,0.8)]"
                     :class="currentView === 'chat' ? 'opacity-100' : 'opacity-0 -translate-x-full'"></div>

                <div class="relative">
                    <span class="material-symbols-outlined text-2xl transition-colors duration-300"
                          :class="currentView === 'chat' ? 'text-purple-500 drop-shadow-[0_0_5px_rgba(168,85,247,0.5)]' : 'group-hover:text-purple-400'">chat</span>
                    <div x-show="totalUnreadMessages > 0" class="absolute -top-0.5 -right-0.5 w-2.5 h-2.5 bg-purple-500 rounded-full border-2 border-[#1a0500]"></div>
                </div>
                
                <div class="flex-1 flex justify-between items-center overflow-hidden transition-all duration-300"
                     :class="sidebarCollapsed ? 'w-0 opacity-0 translate-x-10' : 'w-auto opacity-100 translate-x-0'">
                    <span class="font-bold text-sm whitespace-nowrap">Chat</span>
                    <span x-show="totalUnreadMessages > 0" x-text="totalUnreadMessages" class="px-2 py-0.5 bg-purple-500/20 text-purple-400 text-[10px] font-bold rounded-md border border-purple-500/30 shadow-[0_0_10px_rgba(168,85,247,0.2)]"></span>
                    <template x-if="profile.membershipStatus !== 'active'">
                        <span class="material-symbols-outlined text-sm text-yellow-500 drop-shadow-md">lock</span>
                    </template>
                </div>
            </a>

            <!-- Settings -->
            <a href="#" @click.prevent="setView('settings')" 
               class="relative flex items-center gap-4 px-4 py-3.5 rounded-2xl transition-all duration-300 group overflow-hidden mt-6"
               :class="currentView === 'settings' ? 'bg-stone-500/10 text-white border border-stone-500/10 shadow-[0_0_20px_-5px_rgba(120,113,108,0.1)]' : 'text-stone-400 hover:text-white hover:bg-white/5'">
                
                <div class="absolute left-0 top-1/2 -translate-y-1/2 w-1 h-8 bg-stone-500 rounded-r-full transition-all duration-300 shadow-[0_0_10px_rgba(120,113,108,0.8)]"
                     :class="currentView === 'settings' ? 'opacity-100' : 'opacity-0 -translate-x-full'"></div>

                <span class="material-symbols-outlined text-2xl transition-colors duration-300"
                      :class="currentView === 'settings' ? 'text-stone-300 drop-shadow-[0_0_5px_rgba(255,255,255,0.3)]' : 'group-hover:text-stone-300'">settings</span>
                
                <span class="font-bold text-sm whitespace-nowrap transition-all duration-300 origin-left"
                      :class="sidebarCollapsed ? 'w-0 opacity-0 translate-x-10' : 'w-auto opacity-100 translate-x-0'">
                    Settings
                </span>
            </a>

        </nav>

        <!-- Footer Actions -->
        <div class="p-4 space-y-2 border-t border-orange-500/10 bg-gradient-to-t from-orange-950/20 to-transparent relative z-10">
            
            <a href="index.php" class="flex items-center gap-4 px-4 py-3 rounded-2xl text-stone-400 hover:text-white hover:bg-white/5 transition-all group overflow-hidden border border-transparent hover:border-white/5">
                <span class="material-symbols-outlined text-xl">home</span>
                <span class="font-bold text-sm whitespace-nowrap transition-all duration-300"
                      :class="sidebarCollapsed ? 'w-0 opacity-0 translate-x-10' : 'w-auto opacity-100 translate-x-0'">
                    Back to Main
                </span>
            </a>

            <a href="api.php?action=logout" class="flex items-center gap-4 px-4 py-3 rounded-2xl text-red-400 hover:text-red-300 hover:bg-red-500/10 transition-all group overflow-hidden border border-transparent hover:border-red-500/20 shadow-none hover:shadow-[0_0_15px_-5px_rgba(239,68,68,0.2)]">
                <span class="material-symbols-outlined text-xl group-hover:-translate-x-1 transition-transform">logout</span>
                <span class="font-bold text-sm whitespace-nowrap transition-all duration-300"
                      :class="sidebarCollapsed ? 'w-0 opacity-0 translate-x-10' : 'w-auto opacity-100 translate-x-0'">
                    Logout
                </span>
            </a>
        </div>
    </div>
</aside>

        <!-- Main content -->
        <main id="main-content" class="flex-1 p-8 flex flex-col overflow-y-auto transition-all duration-300">
            <!-- Header -->
            <header class="flex justify-between items-center mb-8 flex-shrink-0" :class="sidebarCollapsed ? 'ml-0' : ''">
                <div class="flex items-center gap-4">
                    <button @click="toggleSidebar()" id="sidebar-toggle" class="text-subtext-light dark:text-subtext-dark hover:text-text-light"><span class="material-symbols-outlined text-3xl" x-text="isMobileViewport ? 'menu' : (sidebarCollapsed ? 'menu' : 'menu_open')"></span></button>
                    <h2 class="text-3xl font-bold text-stone-900 dark:text-white" x-text="headerTitle"></h2>
                </div>
                <div class="flex items-center gap-4">
                    <div class="theme-switch-wrapper">
                        <span class="material-symbols-outlined toggle-icon light_mode" :class="{active: !isDark}">light_mode</span>
                        <label class="theme-switch mx-2" for="theme-checkbox">
                            <input id="theme-checkbox" type="checkbox" @change="toggleTheme()" :checked="isDark" />
                            <div class="slider round"></div>
                        </label>
                        <span class="material-symbols-outlined toggle-icon dark_mode" :class="{active: isDark}">dark_mode</span>
                    </div>
                    <div x-show="currentView==='dashboard'" class="relative">
                        <div class="relative">
                            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-stone-400 dark:text-stone-500">search</span>
                            <input class="pl-10 pr-4 py-2 w-64 rounded-full bg-stone-100 dark:bg-stone-800/50 text-stone-900 dark:text-white placeholder-stone-500 dark:placeholder-stone-400 focus:outline-none focus:ring-2 focus:ring-orange-500 ring-offset-2 ring-offset-background-light dark:ring-offset-background-dark transition-all duration-300" placeholder="Search..." type="text" x-model="dashboardSearch" />
                        </div>
                    </div>
                    <div x-show="currentView==='dashboard'" class="flex items-center gap-3">
                        <div class="flex items-center gap-3">
                            <img alt="User Avatar" class="w-10 h-10 rounded-full border-2 border-orange-500" :src="profile.avatar" />
                            <div>
                                <p class="font-semibold text-stone-900 dark:text-white" x-text="profile.fullName"></p>
                                <p class="text-xs text-stone-500 dark:text-gray-400" x-text="profile.membershipStatus === 'active' ? 'Active Member' : 'Non-Member'"></p>
                            </div>
                        </div>
                    </div>
                    <div x-show="currentView==='dashboard'" class="flex items-center gap-3">
                        
                    </div>
                </div>
            </header>

            <!-- NEW: Profile Completion Banner -->
            <div x-show="(!profile.age || !profile.gender || !profile.tags || profile.tags.length === 0) && !profileCompletionBannerDismissed" x-transition class="mb-8 p-4 bg-orange-100 dark:bg-orange-900/30 border border-orange-300 dark:border-orange-700/50 rounded-lg flex items-center justify-between gap-4" x-cloak>
                <div class="flex items-center gap-3">
                    <span class="material-symbols-outlined text-orange-600 dark:text-orange-400">info</span>
                    <p class="text-sm font-medium text-orange-800 dark:text-orange-200">
                        Complete your profile to look your best and be easily recognized!
                    </p>
                </div>
                <div class="flex items-center gap-4">
                    <button @click="setView('profile')" class="px-4 py-1.5 text-sm font-semibold text-white bg-orange-600 hover:bg-orange-700 rounded-md transition-colors">Complete Profile</button>
                    <button @click="dismissProfileCompletionBanner()" title="Dismiss" class="text-orange-600 dark:text-orange-300 hover:bg-orange-200 dark:hover:bg-orange-800/50 p-1 rounded-full">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                </div>
            </div>
 <!-- NEW: Rating Modal -->
            <?php if (!empty($sessions_to_rate)): ?>
            <div id="rating-modal" class="fixed inset-0 bg-black/70 z-50 flex items-center justify-center p-4">
                <div class="glassmorphism p-8 rounded-2xl w-full max-w-md mx-auto relative text-white">
                    <h3 class="text-2xl font-bold mb-4 text-center">Rate Your Recent Session</h3>
                    <p class="text-center text-stone-400 mb-6">How was your session for "<?= htmlspecialchars($sessions_to_rate[0]['title']) ?>" with <?= htmlspecialchars($sessions_to_rate[0]['trainer_name']) ?>?</p>
                    <form id="rating-form" class="space-y-6">
                        <input type="hidden" name="booking_id" value="<?= $sessions_to_rate[0]['id'] ?>">
                        <input type="hidden" name="trainer_id" value="<?= $sessions_to_rate[0]['trainer_id'] ?>">
                        <!-- Star rating and feedback fields will be added here via JS or static HTML -->
                        <div class="flex justify-center text-4xl text-gray-400" id="star-rating">
                            <template x-for="i in 5"><span @click="rating.stars = i" @mouseover="rating.hover = i" @mouseleave="rating.hover = 0" class="cursor-pointer" :class="{'text-yellow-400': i <= (rating.hover || rating.stars)}">★</span></template>
                        </div>
                        <textarea name="feedback" placeholder="Any additional feedback? (Optional)" class="w-full edit-form-input rounded-lg p-3 resize-none"></textarea>
                        <button type="submit" class="w-full orange-gradient-bg text-white font-semibold py-3 px-8 rounded-lg">Submit Rating</button>
                    </form>
                </div>
            </div>
            <script>
                document.getElementById('rating-form').addEventListener('submit', async function(e) {
                    e.preventDefault();
                    const formData = new FormData(this);
                    formData.append('action', 'submit_trainer_rating');
                    formData.append('rating', window.versoGymApp().rating.stars);
                    formData.append('csrf_token', window.versoGymApp().csrfToken);

                    const response = await fetch('api.php', { method: 'POST', body: formData });
                    const result = await response.json();

                    if (result.success) {
                        Swal.fire('Thank You!', 'Your feedback has been submitted.', 'success');
                        document.getElementById('rating-modal').style.display = 'none';
                    } else {
                        Swal.fire('Error', result.error || 'Failed to submit rating.', 'error');
                    }
                });
            </script>
            <?php endif; ?>

             <!-- NEW: AI Assistant & Contact Info Banner -->
            <div x-show="currentView === 'dashboard' && !infoBannerDismissed" x-transition class="mb-8 p-4 bg-blue-100 dark:bg-blue-900/30 border border-blue-300 dark:border-blue-700/50 rounded-lg flex items-center justify-between gap-4" x-cloak>
                <div class="flex items-center gap-3">
                    <span class="material-symbols-outlined text-blue-600 dark:text-blue-400">support_agent</span>
                    <p class="text-sm font-medium text-blue-800 dark:text-blue-200">
                        Have questions about your membership, booking, or workout plans? Feel free to ask our new AI Assistant or contact an admin through the chat!
                    </p>
                </div>
                <div class="flex items-center gap-4">
                    <button @click="openChatbot()" class="px-4 py-1.5 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-md transition-colors">Ask AI</button>
                    <button @click="dismissInfoBanner()" title="Dismiss" class="text-blue-600 dark:text-blue-300 hover:bg-blue-200 dark:hover:bg-blue-800/50 p-1 rounded-full">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                </div>
            </div>

            <!-- NEW: Student Discount Banner -->
            <div x-show="currentView === 'membership' && !studentDiscountBannerDismissed" x-transition class="mb-8 p-4 bg-purple-100 dark:bg-purple-900/30 border border-purple-300 dark:border-purple-700/50 rounded-lg flex items-center justify-between gap-4" x-cloak>
                <div class="flex items-center gap-3">
                    <span class="material-symbols-outlined text-purple-600 dark:text-purple-400">school</span>
                    <p class="text-sm font-medium text-purple-800 dark:text-purple-200">
                        Are you a student? You may be eligible for a <strong>15% discount</strong> on memberships and packages!
                    </p>
                </div>
                <div class="flex items-center gap-4">
                    <button @click="dismissStudentDiscountBanner()" title="Dismiss" class="text-purple-600 dark:text-purple-300 hover:bg-purple-200 dark:hover:bg-purple-800/50 p-1 rounded-full">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                </div>
            </div>

            <!-- NEW: Rating Modal -->
            <?php if (!empty($sessions_to_rate)): ?>
            <div id="rating-modal" class="fixed inset-0 bg-black/70 z-50 flex items-center justify-center p-4">
                <div class="glassmorphism p-8 rounded-2xl w-full max-w-md mx-auto relative text-white border-2 border-orange-500/30 shadow-2xl shadow-orange-500/10">
                    <h3 class="text-2xl font-bold mb-4 text-center">Rate Your Recent Session</h3>
                    <p class="text-center text-stone-400 mb-6">How was your session for "<?= htmlspecialchars($sessions_to_rate[0]['title']) ?>" with <?= htmlspecialchars($sessions_to_rate[0]['trainer_name']) ?>?</p>
                    <form id="rating-form" class="space-y-6">
                        <input type="hidden" name="booking_id" value="<?= $sessions_to_rate[0]['id'] ?>">
                        <input type="hidden" name="trainer_id" value="<?= $sessions_to_rate[0]['trainer_id'] ?>">
                        
                        <div class="flex justify-center text-4xl text-gray-400" id="star-rating">
                            <template x-for="i in 5"><span @click="rating.stars = i" @mouseover="rating.hover = i" @mouseleave="rating.hover = 0" class="cursor-pointer transition-colors" :class="{'text-yellow-400': i <= (rating.hover || rating.stars)}">★</span></template>
                        </div>
                        
                        <textarea name="feedback" placeholder="Any additional feedback? (Optional)" class="w-full edit-form-input rounded-lg p-3 resize-none bg-stone-900/50 border-stone-700 focus:ring-orange-500 focus:border-orange-500"></textarea>
                        
                        <button type="submit" class="w-full orange-gradient-bg text-white font-semibold py-3 px-8 rounded-lg">Submit Rating</button>
                    </form>
                </div>
            </div>
            <script>
                document.getElementById('rating-form').addEventListener('submit', async function(e) {
                    e.preventDefault();
                    const formData = new FormData(this);
                    formData.append('action', 'submit_trainer_rating');
                    formData.append('rating', window.versoGymApp().rating.stars);
                    formData.append('csrf_token', window.versoGymApp().csrfToken);

                    const result = await window.versoGymApp().fetchApi('api.php', { method: 'POST', body: formData });

                    if (result.success) {
                        Swal.fire('Thank You!', 'Your feedback has been submitted.', 'success');
                        document.getElementById('rating-modal').style.display = 'none';
                    } else {
                        Swal.fire('Error', result.error || 'Failed to submit rating.', 'error');
                    }
                });
            </script>
            <?php endif; ?>

            <?php include 'views/dashboard.php'; ?>
            <?php include 'views/schedule.php'; ?>
            <?php include 'views/booking.php'; ?>
            <?php include 'views/buddies.php'; ?>
            <?php include 'views/last_transaction.php'; ?>
            <?php include 'views/notifications.php'; ?>
            <?php include 'views/profile.php'; ?>
            <?php include 'views/feeds.php'; ?>
            <?php include 'views/settings.php'; ?>
            <?php include 'views/bmi_calculator.php'; ?>
            <?php include 'views/chat.php'; ?>
            <?php include 'views/membership.php'; ?>
            <?php include 'modals.php'; ?>
            <?php include 'chat_bot_services/customerdash-chatbot/chatbot-widget.php'; // <!-- ADD THIS LINE --> ?>

            <!-- NEW: Preload notification sound -->
            <audio id="notification-sound" src="assets\sounds\notification.mp3" preload="auto" style="display:none;"></audio>
            
           

</body>

</html>