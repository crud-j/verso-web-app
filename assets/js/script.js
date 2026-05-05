window.versoGymApp = function() {
    return {
        init() {
            if (this.isBootstrapping) return;
            this.isBootstrapping = true;

            // Ensure modals are hidden on load
            this.showNotificationDetailModal = false;
            this.showConfirmClearModal = false;
            // Initialize theme
            this.initTheme();
            this.syncMobileViewport();
            window.addEventListener('resize', () => this.syncMobileViewport());
            // Handle payment redirects if any
            this.handlePaymentRedirect();

            this.$watch('sidebarCollapsed', val => localStorage.setItem('customerSidebarCollapsed', val));

            this.$watch('paymentForm.gcashReference', () => {
                this.watchGcashReference();
            });

            this.$watch('paymentForm.gcashName', () => {
                if (this.errors?.gcashName) {
                    this.validateField('gcashName');
                }
            });

            this._hydrateDashboardFromCache();
            this.loadDashboardData();
        },
        csrfToken: '', // This will be initialized via x-init
        currentUserId: null, // This will be initialized via x-init
        isAppReady: false,
        isBootstrapping: false,
        dashboardCacheKey: 'verso_dashboard_cache_v1',
        dashboardCacheTtlMs: 45000,

        // Theme
        isDark: false,
        initTheme() {
            const savedTheme = localStorage.getItem('theme');
            if (savedTheme) {

                this.isDark = savedTheme === 'dark';
            } else {
                const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
                this.isDark = prefersDark || true;
            }
            document.documentElement.classList.remove('dark', 'light');
            document.documentElement.classList.add(this.isDark ? 'dark' : 'light');
            localStorage.setItem('theme', this.isDark ? 'dark' : 'light');
        },
        handlePaymentRedirect() {
            const urlParams = new URLSearchParams(window.location.search);
            const paymentStatus = urlParams.get('payment_status');

            if (paymentStatus) {
                let title, text, icon;

                if (paymentStatus === 'success') {
                    title = 'Payment Successful!';
                    text = 'Your payment has been received and is being processed. Your dashboard will update shortly.';
                    icon = 'success';

                    // Trigger confetti for success
                    if (typeof confetti === 'function') {
                        confetti({
                            particleCount: 200,
                            spread: 120,
                            origin: { y: 0.6 }
                        });
                    }
                } else if (paymentStatus === 'failed') {
                    title = 'Payment Failed';
                    text = 'Your payment was not completed. Please try again or contact support if the issue persists.';
icon = 'error';
                }

                if (title) {
                    Swal.fire({
                        title: title,
                        text: text,
                        icon: icon,
                        confirmButtonColor: '#F97316'
                    });
                }

                // Clean the URL to prevent the message from showing on refresh
                window.history.replaceState({}, document.title, window.location.pathname);
            }
        },
        toggleTheme() {
            this.isDark = !this.isDark;
            const theme = this.isDark ? 'dark' : 'light';
            document.documentElement.classList.remove('dark', 'light');
            document.documentElement.classList.add(theme);
            localStorage.setItem('theme', theme);
        },

        // Navigation & UI
        sidebarCollapsed: localStorage.getItem('customerSidebarCollapsed') === 'true',
        isMobileViewport: false,
        isMobileSidebarOpen: false,
        showBookingModal: false, // NEW: For the booking modal
        currentView: 'dashboard',
        headerTitle: 'Welcome!',
        profileCompletionBannerDismissed: false, // For the new banner
        infoBannerDismissed: false, // FIX: Add missing property for AI banner
        studentDiscountBannerDismissed: localStorage.getItem('studentDiscountBannerDismissed') === 'true',
        dismissStudentDiscountBanner() {
            this.studentDiscountBannerDismissed = true;
            localStorage.setItem('studentDiscountBannerDismissed', 'true');
        },
        dismissProfileCompletionBanner() {
            this.profileCompletionBannerDismissed = true;
            localStorage.setItem('profileCompletionBannerDismissed', 'true');
        },
        // For the new profile modal
        showUserProfileModal: false,
        viewedUser: { id: null, name: '', username: '', avatar: '', bio: '', tags: [], mutuals: [] }, // Sidebar Notification Badges
        unreadNotificationsCount: 0,
        totalUnreadMessages: 0,
        newFeedPostsCount: 0,
        lastFeedPostTimestamp: null,


        settingsTab: 1,
        syncMobileViewport() {
            this.isMobileViewport = window.innerWidth <= 1024;
            if (!this.isMobileViewport) {
                this.isMobileSidebarOpen = false;
            }
        },
        toggleSidebar() {
            if (this.isMobileViewport) {
                this.isMobileSidebarOpen = !this.isMobileSidebarOpen;
                return;
            }
            this.sidebarCollapsed = !this.sidebarCollapsed;
        },
        closeMobileSidebar() {
            if (this.isMobileViewport) {
                this.isMobileSidebarOpen = false;
            }
        },
        async setView(view) {
            this.currentView = view;
            this.closeMobileSidebar();
            const viewTitles = {
                'dashboard': `Welcome, ${this.profile.fullName.split(' ')[0] || 'Member'}!`,
                'schedule': 'My Schedule',
                'membership': 'Membership & Plans',
                'chat': 'Chat',
                'last_transaction': 'Transactions History',
                'notifications': 'All Notifications',
                'profile': 'Profile',
                'feeds': 'Feeds',
                'booking': 'Book a Session',
                'buddies': 'Buddies',
                'settings': 'Settings'
            };
            this.headerTitle = viewTitles[view] || 'Dashboard';
            if (view === 'membership') {
                if (this.payments.length === 0) await this.loadPayments();
            }

            // --- Data Loading on Demand ---
            switch (view) {
                case 'schedule':
                    if (this.workouts.length === 0) await this.loadWorkouts();
                    await this.loadWorkoutProgressHistory();
                    break;
                case 'feeds':
                    this.newFeedPostsCount = 0; // Reset badge on view
                    if (this.feedPosts.length === 0) await this.loadFeedPosts();
                    break;
                case 'last_transaction':
                    if (this.payments.length === 0) await this.loadPayments();
                    break;
                case 'buddies':
                case 'chat':
                    if (this.chatUsers.length === 0) await this.loadChatUsers();
                    // Reset badge counts on view
                    if (view === 'buddies') {
                        // The badge shows incoming requests, which are handled on the buddies page.
                        // No reset needed here as the list itself is the notification.
                    }
                    if (view === 'chat') {
                        this.totalUnreadMessages = 0;
                    }
                    if (view === 'notifications') {
                        this.unreadNotificationsCount = 0;
                    }

                    if (this.potentialBuddies.length === 0) await this.loadPotentialBuddies();
                    if (view === 'chat' && this.profile.membershipStatus !== 'active') {
                        Swal.fire({
                            title: 'Membership Required',
                            text: 'Chat is a member-only feature. Please purchase a membership to connect with buddies and trainers.',
                            icon: 'info',
                            confirmButtonText: 'View Memberships'
                        }).then((result) => {
                            if (result.isConfirmed) {
                                this.setView('membership');
                            }
                        });
                        // Revert view if chat is not accessible
                        this.currentView = 'dashboard'; 
                        return;
                    }
                    break;
                case 'bmi_calculator':
                    if (this.bmiHistory.length === 0) await this.loadBmiHistory();
                    break;
                case 'notifications':
                    await this.loadNotifications(); // FIXED: Call the corrected customer notification function
                    break;
                case 'profile':
                    if (!this.trainerReviewsLoaded) await this.loadTrainerReviews();
                    break;
            }

            // reset some UI states
            this.clearSelectedChat();
            if (view === 'profile') this.isEditingProfile = false;
        },

        showMembershipPrompt(featureName) {
            Swal.fire({
                title: 'Membership Required',
                html: `The <strong>${featureName}</strong> feature is for members only. <br>Would you like to view our membership plans?`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Yes, show me!',
                cancelButtonText: 'No, thanks',
                confirmButtonColor: '#f97316',
                background: '#1f2937', // For dark theme consistency
                color: '#e5e7eb'
            }).then((result) => {
                if (result.isConfirmed) {
                    this.setView('membership');
                }
            });
        },
        /* ---------- Profile & data containers ---------- */
        isEditingProfile: false,
        isSavingProfile: false, // For the profile save loading spinner
        profile: {
            avatar: 'https://ui-avatars.com/api/?name=User&background=f97316&color=fff',
            fullName: 'Member',
            username: '',
            bio: '',
            buddiesCount: 0,
            postsCount: 0,
            posts: [],
            age: null,
            gender: '',
            tags: [],
            email: '',
            phone: '',
            firstName: '',
            lastName: '',
            monthlyWorkoutGoal: 20,
            membershipStatus: 'none'
        },
        
        role: 'customer', // Will be updated on load
        trainers: [],
        trainerReviews: [],
        isLoadingTrainerReviews: false,
        trainerReviewsLoaded: false,
        
        // --- NEW: Added Student Discount Logic ---
        isStudentDiscountActive: false, // Set to true if the user is a student
        studentDiscountPercent: 0.15, // 15% discount
        // --- END NEW ---

         /* ---------- Data arrays (initialized as empty) ---------- */
        workouts: [],
        memberships: [],
        payments: [],
        lastTransaction: null,
        notifications: [], // Customer notifications
        adminNotifications: [], // Admin notifications
        filteredAdminNotifications: [], // Filtered admin notifications
        feedPosts: [],
        chatUsers: [],
        buddies: [],
        incomingBuddyRequests: [],
        outgoingBuddyRequests: [],
        activeBuddies: [],
        potentialBuddies: [],
        buddySearchQuery: '',
        buddySearchResults: [],
        chatMessages: {},
        blockedUserIds: [],
        bmiHistory: [],

        // UI states for schedule, chat, feed, notifications
        dashboardSearch: '',
        dashboardSchedule: [],
        dashboardUpcomingClasses: [],
        dashboardStats: {
            monthlyWorkouts: 0,
            monthlyGoal: 20,
            monthlyProgress: 0,
            goalsAchieved: 0,
            activityLevel: 0,
            streak: 0,
            activityText: 'N/A',
            weeklyWorkouts: 0,
            weeklyGoal: 5,
            weeklyProgress: 0,
            weeklyGoalText: 'Set a goal and get started!',
            dailyWorkouts: 0,
            dailyGoal: 1,
            dailyProgress: 0,
            dailyGoalText: 'Complete 1 workout today!',
        },
        dailyWorkouts: 0,
        dailyGoal: 1,
        dailyProgress: 0,
        dailyGoalText: 'Complete 1 workout today!',
        scheduleView: 'schedule', // This was already set in a previous step, but we confirm it's correct.
        currentDate: new Date(),
        showAddWorkoutModal: false,
        showDayWorkoutsModal: false, // For the new day-specific modal
        selectedDateForModal: null, // To store the clicked date
        draggedWorkoutId: null, // For drag-and-drop
        draggedOverDate: null, // For drag-and-drop UI feedback
        buddiesTab: 'find', // 'find', 'my_buddies', 'requests'
        recurring: { type: 'weekly', days: [] }, // This seems unused, but we'll keep it for now.
        dataRefreshInterval: null,
        goalView: 'daily', // 'daily' or 'weekly'
        goalDate: new Date(), // NEW: Date for tracking goal navigation
        lastProgressClear: null,
        progressClearHistory: [],
        isLoadingProgressHistory: false,
        showResetHistoryPanel: false,
        minDate: new Date().toLocaleDateString('en-CA'), // Sets today's date as YYYY-MM-DD
        newWorkout: { 
            title: '', 
            date: new Date().toLocaleDateString('en-CA'), // Use 'en-CA' format (YYYY-MM-DD) to avoid timezone issues
            time: '09:00', 
            type: 'Cardio', 
            recurrence: 'none',
            timezone: Intl.DateTimeFormat().resolvedOptions().timeZone // Capture user's timezone
        },

        // BMI Calculator state
        bmiUnit: 'metric',
        bmiHeightCm: null,
        bmiWeightKg: null,
        bmiHeightFt: null,
        bmiHeightIn: null,
        bmiWeightLbs: null,
        bmiResult: {},
        forgotEmailQuery: '',
        packages: [
            { id: 'single', name: 'Single Session', price: 150, duration: '' },
            { id: '1-week', name: '1 Week Package', price: 600, duration: '1 Week' },
            { id: '2-weeks', name: '2 Weeks Package', price: 1200, duration: '2 Weeks' },
            { id: '1-month', name: '1 Month Package', price: 2500, duration: '1 Month' }
        ],

        forgotPasswordQuery: '',

        // New Booking state
        booking: {
            service_type: 'Coaching Session',
            trainer_id: '',
            date: '',
            time: '',
            notes: '',
            package: 'single',
            price: 150,
            // User details for this booking
            firstName: '',
            lastName: '',
            email: '',
            phone: '',
            // GCash details
            gcash_name: '',
            gcash_reference: ''
        },
        rebookingOptions: [],
        waitlistEntries: [],
        personalReminders: [],
        reminderPreferences: {
            remind_upcoming_sessions: 1,
            remind_expiring_membership: 1,
            remind_missed_workouts: 1,
            channel_in_app: 1,
            channel_email: 0,
            channel_sms: 0,
        },
        trainerPhase2: {
            isLoading: false,
            templates: [],
            progressNotes: [],
            followupTasks: [],
            workloadView: [],
            earningsSnapshot: {
                weekly: { gross: 0, commission_rate: 0.4, estimated_payout: 0 },
                monthly: { gross: 0, commission_rate: 0.4, estimated_payout: 0 },
            }
        },
        showBookingCheckoutForm: false,

        // feed UI additions
        newFeedPost: '',        
        newPostVisibility: 'community', // NEW: For post visibility dropdown
        openAddWorkoutModal(date = null) {
            // If a date is passed (like from the calendar), use it. Otherwise, get today's local date.
            const localDate = date ? new Date(date + 'T00:00:00') : new Date();
            this.newWorkout.title = '';
            this.newWorkout.date = localDate.toLocaleDateString('en-CA'); // YYYY-MM-DD format
            this.newWorkout.time = '09:00';
            this.newWorkout.type = 'Cardio';
            this.newWorkout.recurrence = 'none';
            this.newWorkout.timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
            this.showAddWorkoutModal = true;
        },
        openDayWorkoutsModal(dateISO) {
            if (!dateISO) return;
            this.selectedDateForModal = dateISO;
            this.showDayWorkoutsModal = true;
            // Close the add workout modal if it's open, to prevent overlap
            this.showAddWorkoutModal = false;
        },
        
         MAX_IMAGE_BYTES: 3 * 1024 * 1024, // 3MB limit for feed images
    isUploadingImage: false,
    selectedImageFile: null,       // File|Blob ready to be appended to FormData
    selectedImagePreview: '',  
    linkUrl: '',    // dataURL for preview
    newTag: '', // For adding tags in profile edit
    showLinkInput: false,
    feedOffset: 0,
    isLoadingFeed: false,
    noMorePosts: false, // NEW: State to track if all posts are loaded
        
        // NEW: For rating modal
        rating: {
            stars: 0,
            hover: 0,
        },

        // chat UI
        filteredChatUsers: [],
        chatSearchQuery: '',
        unreadMessagesCount: {},

        selectedChatUser: null,
        userDropdownOpen: null,
        chatMoreDropdownOpen: false,
        newMessageText: '',
        isTyping: false,
        typingUser: null,
        typingTimer: null,
        lastTypingEventTime: 0,
        chatRefreshInterval: null,
        eventSource: null, // To hold the singleton SSE connection
        sseReconnectTimer: null,
        sseConnectionState: 'disconnected',
        lastMessageId: 0,

        // notifications UI
        isCheckingNotifications: false,
        isCheckingChat: false,


        lastNotificationCheck: null,
        notificationInterval: null,
        notificationCheckIntervalMs: 10000, // Check for new notifications every 10 seconds
        lastNotificationSoundAt: 0,
        notificationSoundCooldownMs: 3000,

        notificationSearch: '',
        activeNotificationFilter: 'All',
        showConfirmClearModal: false,

        // membership/payment UI
        showGoalConfirmModal: false,
        workoutToComplete: {},
        
        showGymFeesModal: false,
        showPaymentModal: false,
        showPaymentConfirmModal: false,
        showPaymentSuccessModal: false,
        errors: {}, // For new form validation
        currentPaymentStep: 1,
        showBookingConfirmModal: false, // NEW: For booking confirmation
        showGcashReferenceModal: false,
        showNotificationDetailModal: false, // NEW: For notification modal
        selectedNotification: null, // NEW: To hold the clicked notification's data
        
        isSubmittingPayment: false, // For the payment submission spinner
        selectedGymFeeTier: '',
        selectedGymFeePrice: '',
        // --- NEW: Proof of Payment Validation State ---
        // Add these state variables at the top of your return { }
        isValidatingProof: false,
        isProofValidated: false,
        isProofDragOver: false,
        validationProgress: 0,
        validationMessage: '',
        // --- NEW: Student ID Validation State ---
        studentIdFile: null,
        studentIdPreview: '',
        isValidatingStudentId: false, // State for the loading spinner/progress
        isStudentIdValidated: false, // True if OCR validation was successful
        studentIdValidationProgress: 0, // For the progress bar (0-100)
        studentValidatedSchool: '', // Holds the name of the validated school
        studentDetectedSchoolGuess: '', // Best OCR school guess even if not accredited
        studentDetectedSchoolConfidence: 0, // Confidence for OCR school guess
        manualVerificationRequested: false, // NEW: For manual verification flow
        isRequestingManualVerification: false, // NEW: Loading state for the manual request
        paymentForm: {
            studentIdFile: null, // Add studentIdFile to paymentForm
            studentProofFile: null,
            studentProofPreview: '',
            applyStudentDiscount: false,
        },
        errors: {
        gcashReference: '',
        proofOfPayment: ''
        },
        // --- END NEW ---
        tesseractWorker: null, // For reusing the Tesseract worker
        paymentForm: {
        gcashName: '',
        gcashReference: '',
        proofOfPaymentFile: null,
        proofOfPaymentPreview: '',
        amount: 0,
        planName: '',
        firstName: '',
        lastName: '',
    },
        // --- END NEW ---
        paymentReference: '',
        paymentForm: {
            firstName: '',
            lastName: '',
            email: '',
            phone: '',
            pm: 'GCash',
            cardNumber: '',
            expiry: '',
            cvc: '',
            gcashName: '',
            gcashReference: '',
            proofOfPaymentFile: null, // NEW: For the file object
            proofOfPaymentPreview: '', // NEW: For the data URL preview
            studentProofFile: null, // NEW: For student discount proof
            // NEW: Unified payment form state
            planId: '',
            planName: '',
            amount: 0,
            originalAmount: 0, // NEW: To store price before discount
            fullName: '',
            isBooking: false, // NEW
            trainer_id: '',   // NEW
            date: '',         // NEW
            time: ''          // NEW
        },
        gymFeeTiers: [
            { id: 'gym_1_week', name: '1 Week Gym Access', price: '₱850', raw_price: 850, note: 'Gym access for one week.' },
            { id: 'gym_2_weeks', name: '2 Weeks Gym Access', price: '₱1700', raw_price: 1700, note: 'Gym access for two weeks, plus one free visit.' },
            { id: 'gym_1_month', name: '1 Month Gym Access', price: '₱3500', raw_price: 3500, note: 'Gym access for one month, plus four free visits.' }
        ],

        /* ---------- Misc ---------- */
        passwordVisible: false,

        // --- NEW: Added Student Discount Logic ---
        getDiscountedPrice(originalPrice) {
            if (this.isStudentDiscountActive) {
                return originalPrice * (1 - this.studentDiscountPercent);
            }
            return originalPrice;
        },
        // --- END NEW ---

        hasPendingPaymentForPlan(planIdString) {
            const pendingStatuses = ['pending', 'pending confirmation', 'processing'];
            return this.payments.some(p => 
                (p.plan_id_string === planIdString || p.plan_id === planIdString || p.planId === planIdString) &&
                pendingStatuses.includes((p.payment_status || '').toLowerCase())
            );
        },
        // --- NEW: Logic from the luxury checkout modal ---
        nextStep() {
            if (this.currentPaymentStep === 1) {
                let fieldsToValidate = ['firstName', 'lastName', 'email', 'phone'];
                if (this.paymentForm.applyStudentDiscount) {
                    fieldsToValidate.push('studentProof');
                }

                const ok = this.validateAll(fieldsToValidate);
                if (!ok) return;
                this.currentPaymentStep = 2;
            } else if (this.currentPaymentStep === 2) {
                // Validate payment fields before proceeding
                const fieldsToValidate = ['gcashReference'];
                const ok = this.validateAll(fieldsToValidate);
                if (!ok) return;
                this.currentPaymentStep = 3;
            }
        },

        prevStep() {
            this.currentPaymentStep = Math.max(1, this.currentPaymentStep - 1);
        },

        validateField(field) {
            this.errors[field] = '';
            const v = this.paymentForm[field];
            if (field === 'email') {
                const ok = /.+@.+\..+/.test(v || '');
                if (!ok) this.errors.email = 'Enter a valid email';
            }
            if ((field === 'firstName' || field === 'lastName') && (!v || v.trim().length < 1)) {
                this.errors[field] = 'This field is required';
                return false;
            }
            if (field === 'phone') {
                const ok = /^\+?\d{7,13}$/.test((v || '').replace(/\s+/g, ''));
                if (!ok) this.errors.phone = 'Enter a valid phone number';
            }
            // NEW: GCash Reference Number Validation
            if (field === 'gcashReference') {
                const ok = /^\d{13}$/.test((v || '').replace(/\s+/g, ''));
                if (!ok) this.errors.gcashReference = 'Enter a valid 13-digit GCash reference number';
            }
            if (field === 'studentProof') {
                                if (this.paymentForm.applyStudentDiscount && !this.paymentForm.studentIdFile) {
                    this.errors.studentProof = 'Student ID is required for the discount.';
                }
            }
            return !this.errors[field];
        },

        validateAll(fields) {
            let ok = true;
            fields.forEach(f => {
                if (!this.validateField(f)) ok = false;
            });
            if (!ok) {
                const el = document.querySelector('.peer.border-rose-400, .\\!ring-rose-500\\/50, .ring-rose-500\\/50'); // Find first invalid field
                if (el) {
                    el.classList.add('animate-shake');
                    setTimeout(() => el.classList.remove('animate-shake'), 380);
                }
            }
            return ok;
        },

        async autoValidateProofIfPossible() {
    if (
        this.paymentForm.gcashReference &&
        this.paymentForm.gcashReference.trim().length >= 13 &&
        this.paymentForm.proofOfPaymentFile
    ) {
        const cleanRef = this.paymentForm.gcashReference.replace(/\D/g, '');
        if (cleanRef.length === 13) {
            await this.validateReferenceInProof(this.paymentForm.proofOfPaymentFile, cleanRef);
        }
    }
},

        

        formatGcashReference() {
            // This function is now only for formatting. Validation is on blur.
            const value = this.paymentForm.gcashReference.replace(/\s+/g, '').replace(/[^0-9]/gi, '');
            // Format as XXXX XXXX XXXXX for 13 digits
            const formatted = value.substring(0, 13).replace(/(\d{4})(\d{4})(\d{5})/, '$1 $2 $3').trim();
            this.paymentForm.gcashReference = formatted;
        },

        inputClass(name) { return `w-full px-5 py-4 rounded-xl bg-white/5 outline-none text-white placeholder-transparent transition-all ${this.errors[name] ? 'border border-rose-400 ring-4 ring-rose-400/10' : 'border border-white/10 focus:ring-4 focus:ring-amber-200/10 focus:border-amber-300'}`; },

        /* ---------- Data loading ---------- */
        async fetchApi(url, options = {}) {
            // Resolve relative API URLs to the app root so pages in subfolders don't hit 404s
            const resolveApiUrl = (u) => {
                if (!u || typeof u !== 'string') return u;
                if (u.startsWith('http://') || u.startsWith('https://') || u.startsWith('/')) return u;
                const parts = window.location.pathname.split('/');
                const appRoot = parts.length > 1 ? '/' + parts[1] : '';
                return `${appRoot}/${u.replace(/^\/+/, '')}`;
            };

            try {
                const resolvedUrl = resolveApiUrl(url);
                const fetchOptions = { credentials: 'same-origin', ...options };
                const response = await fetch(resolvedUrl, fetchOptions);
                // FIXED: Improved error handling for non-JSON responses
                if (!response.ok) {
                    // The server responded with an error status (4xx or 5xx)
                    let errorBody = `The server returned an unexpected response (Status: ${response.status}).`;
                    try {
                        // Clone then parse JSON if possible without consuming the original stream used below
                        const jsonErr = await response.clone().json();
                        errorBody = jsonErr.error || jsonErr.message || errorBody;
                    } catch (e) {
                        // Not JSON — log the HTML/text body for debugging but don't crash parsing
                        const text = await response.clone().text().catch(() => 'Could not read response body.');
                        console.error('Non-JSON server response (error status):', text);
                    }
                    throw new Error(errorBody);
                }

                const contentType = (response.headers.get('content-type') || '').toLowerCase();
                if (!contentType.includes('application/json')) {
                    // Not JSON — read raw text for logging and return a structured error
                    const rawBody = await response.text().catch(() => '');
                    console.error('Expected JSON but received:', rawBody);
                    throw new Error('Server returned an invalid response format. Please check the console for details.');
                }

                const data = await response.json();
                if (data && data.csrf_token) {
                    this.csrfToken = data.csrf_token;
                }
                return data;
            } catch (networkError) {
                // This catches network failures or errors thrown from the block above
                console.error('Fetch API Error:', networkError);
                // Show a user-friendly error
                Swal.fire('Network Error', networkError.message || 'Could not connect to the server. Please check your internet connection.', 'error');
                return Promise.reject(networkError); // Reject the promise so calling functions can stop
            }
        },
        async loadDashboardData() {
            try {
                const data = await this.fetchApi('api.php?action=get_dashboard_essentials');
                if (data.error) {
                    Swal.fire('Error', data.error, 'error').then(()=> window.location.href='login.php');
                    return;
                }

                this._applyDashboardPayload(data);

                try {
                    sessionStorage.setItem(this.dashboardCacheKey, JSON.stringify({
                        ts: Date.now(),
                        payload: data
                    }));
                } catch (e) {
                    console.warn('Failed to persist dashboard cache:', e);
                }
            } catch (err) {
                if (this.dataRefreshInterval) clearInterval(this.dataRefreshInterval);
                // The fetchApi function already handled the session expiry redirect.
                // We just need to show a generic error for other failures.
                Swal.fire('Error', 'Could not load dashboard data. Please check your connection or try again later.', 'error');
            } finally {
                this.isAppReady = true;
                this.isBootstrapping = false;
            }
        },

        _applyDashboardPayload(data) {
            this._processUserData(data);
            this._processNotifications(data);
            this._processInitialAppData(data);
            this._prefillForms();
            this.initSseNotifications();
            this.loadPhase1BookingTools();
            if ((data.role || '').toLowerCase() === 'trainer') {
                this.loadTrainerPhase2Data();
            }
            this.headerTitle = `Welcome, ${this.profile.fullName.split(' ')[0] || 'Member'}!`;
            this.isAppReady = true;
        },

        _hydrateDashboardFromCache() {
            try {
                const raw = sessionStorage.getItem(this.dashboardCacheKey);
                if (!raw) return;

                const parsed = JSON.parse(raw);
                if (!parsed || !parsed.ts || !parsed.payload) return;

                if (Date.now() - parsed.ts > this.dashboardCacheTtlMs) {
                    sessionStorage.removeItem(this.dashboardCacheKey);
                    return;
                }

                this._applyDashboardPayload(parsed.payload);
            } catch (e) {
                sessionStorage.removeItem(this.dashboardCacheKey);
            }
        },

        _processUserData(data) {
            const u = data.user || {};
            this.profile.fullName = u.fullname || this.profile.fullName;
            this.profile.email = u.email || this.profile.email;
            let avatarPath = this.resolveAvatarPath(
                u.picture,
                'https://ui-avatars.com/api/?name=' + encodeURIComponent(u.fullname || u.email || 'User') + '&background=f97316&color=fff'
            );
            this.profile.avatar = avatarPath;
            this.profile.age = u.age || null;
            this.profile.gender = u.gender || '';
            this.profile.tags = (u.fitness_goals && u.fitness_goals !== '') ? u.fitness_goals.split(',').map(t => t.trim()).filter(Boolean) : [];
            this.profile.firstName = (u.fullname || '').split(' ')[0] || '';
            this.profile.lastName = (u.fullname || '').split(' ').slice(1).join(' ') || '';
            this.profile.username = ((u.email || '').split('@')[0] || (u.fullname || 'user')).toLowerCase().replace(/[^a-z0-9]/g, '');
            this.profile.phone = u.phone || this.profile.phone || '';
            this.profile.monthlyWorkoutGoal = u.monthly_workout_goal || 20;
            this.profile.postsCount = data.post_count || 0;
            this.profile.buddiesCount = data.buddy_count || 0;
            this.profile.posts = data.posts || [];
            this.role = data.role || 'customer';
            this.profile.membershipStatus = u.membership_status || 'none';
            if (data.membership && data.membership.status === 'pending') {
                this.profile.membershipStatus = 'pending';
            }

            const isProfileComplete = this.profile.age && this.profile.gender && this.profile.tags && this.profile.tags.length > 0;
            this.profileCompletionBannerDismissed = isProfileComplete ? true : (localStorage.getItem('profileCompletionBannerDismissed') === 'true');
            if (isProfileComplete) {
                localStorage.setItem('profileCompletionBannerDismissed', 'true');
            }
        },

        _processNotifications(data) {
            this.notifications = (data.notifications || []).map(n => ({
                id: n.id,
                type: n.type,
                message: n.message,
                data: n.data ? (typeof n.data === 'string' ? JSON.parse(n.data) : n.data) : null,
                icon: n.icon || 'notifications',
                read: !!n.is_read,
                category: n.category || 'General',
                time: n.created_at
            }));
            this.unreadNotificationsCount = this.notifications.filter(n => !n.read).length;
        },

        _processInitialAppData(data) {
            this.lastTransaction = data.last_payment || null;
            this.workouts = data.workouts || [];
            this.trainers = data.trainers || [];
            this.dashboardStats.streak = data.streak || 0;
            this.activeBuddies = data.active_buddies || [];
            this.rebookingOptions = data.rebooking_options || [];
            this.waitlistEntries = data.waitlist_entries || [];
            this.reminderPreferences = {
                ...this.reminderPreferences,
                ...(data.reminder_preferences || {})
            };
            this.updateDashboardStats();
        },

        async loadPhase1BookingTools() {
            try {
                const [rebookingData, waitlistData, reminderData, prefsData] = await Promise.all([
                    this.fetchApi('api.php?action=get_rebooking_options'),
                    this.fetchApi('api.php?action=get_waitlist_entries'),
                    this.fetchApi('api.php?action=get_personal_reminders'),
                    this.fetchApi('api.php?action=get_reminder_preferences'),
                ]);

                this.rebookingOptions = rebookingData.rebooking_options || [];
                this.waitlistEntries = waitlistData.waitlist_entries || [];
                this.personalReminders = reminderData.reminders || [];
                this.reminderPreferences = {
                    ...this.reminderPreferences,
                    ...(prefsData.reminder_preferences || {})
                };
            } catch (err) {
                console.error('Failed to load Phase 1 booking tools:', err);
            }
        },

        async rebookFromHistory(sourceBookingId, repeatWeeks = 0) {
            try {
                const form = new FormData();
                form.append('action', 'rebook_session');
                form.append('csrf_token', this.csrfToken);
                form.append('source_booking_id', sourceBookingId);
                form.append('repeat_weeks', repeatWeeks);

                const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                if (!data.success) {
                    Swal.fire('Rebooking Failed', data.error || 'Could not rebook this session.', 'error');
                    return;
                }

                await this.loadPhase1BookingTools();
                Swal.fire('Rebooking Submitted', `Created: ${data.created_count || 0}, Waitlisted: ${data.waitlisted_count || 0}, Skipped: ${data.skipped_count || 0}.`, 'success');
            } catch (err) {
                Swal.fire('Rebooking Failed', err.message || 'Unable to process rebooking.', 'error');
            }
        },

        async joinWaitlistFromPayload(payload = {}) {
            try {
                const form = new FormData();
                form.append('action', 'join_booking_waitlist');
                form.append('csrf_token', this.csrfToken);
                form.append('trainer_id', payload.trainer_id || this.booking.trainer_id || '');
                form.append('date', payload.date || this.booking.date || '');
                form.append('time', payload.time || this.booking.time || '');
                form.append('notes', payload.notes || this.booking.notes || '');

                const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                if (!data.success) {
                    Swal.fire('Waitlist Failed', data.error || 'Could not join the waitlist.', 'error');
                    return;
                }

                await this.loadPhase1BookingTools();
                if (data.auto_enrolled) {
                    Swal.fire('Auto-Enrolled', 'A slot was available and your request was auto-enrolled as pending booking.', 'success');
                } else {
                    Swal.fire('Waitlist Joined', 'You were added to the waitlist and will be auto-enrolled once a slot opens.', 'success');
                }
            } catch (err) {
                Swal.fire('Waitlist Failed', err.message || 'Unable to join waitlist.', 'error');
            }
        },

        async saveReminderPreferences() {
            try {
                const form = new FormData();
                form.append('action', 'update_reminder_preferences');
                form.append('csrf_token', this.csrfToken);
                form.append('remind_upcoming_sessions', this.reminderPreferences.remind_upcoming_sessions ? '1' : '0');
                form.append('remind_expiring_membership', this.reminderPreferences.remind_expiring_membership ? '1' : '0');
                form.append('remind_missed_workouts', this.reminderPreferences.remind_missed_workouts ? '1' : '0');
                form.append('channel_in_app', this.reminderPreferences.channel_in_app ? '1' : '0');
                form.append('channel_email', this.reminderPreferences.channel_email ? '1' : '0');
                form.append('channel_sms', this.reminderPreferences.channel_sms ? '1' : '0');

                const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                if (!data.success) {
                    Swal.fire('Save Failed', data.error || 'Could not update reminder preferences.', 'error');
                    return;
                }

                this.reminderPreferences = {
                    ...this.reminderPreferences,
                    ...(data.reminder_preferences || {})
                };

                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: 'success',
                    title: 'Reminder preferences saved',
                    showConfirmButton: false,
                    timer: 1800,
                });
            } catch (err) {
                Swal.fire('Save Failed', err.message || 'Unable to save reminder preferences.', 'error');
            }
        },

        async loadTrainerPhase2Data() {
            if (this.trainerPhase2.isLoading) return;
            this.trainerPhase2.isLoading = true;
            try {
                const data = await this.fetchApi('api.php?action=get_trainer_phase2_data');
                this.trainerPhase2.templates = data.templates || [];
                this.trainerPhase2.progressNotes = data.progress_notes || [];
                this.trainerPhase2.followupTasks = data.followup_tasks || [];
                this.trainerPhase2.workloadView = data.workload_view || [];
                this.trainerPhase2.earningsSnapshot = data.earnings_snapshot || this.trainerPhase2.earningsSnapshot;
            } catch (err) {
                console.error('Failed to load trainer Phase 2 data:', err);
            } finally {
                this.trainerPhase2.isLoading = false;
            }
        },

        async saveTrainerTemplate(payload = {}) {
            try {
                const form = new FormData();
                form.append('action', 'trainer_save_session_template');
                form.append('csrf_token', this.csrfToken);
                if (payload.template_id) form.append('template_id', payload.template_id);
                form.append('template_name', payload.template_name || 'Untitled Template');
                form.append('category', payload.category || 'custom');
                form.append('workout_plan_json', JSON.stringify(payload.workout_plan_json || {}));
                form.append('is_active', payload.is_active ? '1' : '0');

                const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                if (!data.success) {
                    Swal.fire('Template Save Failed', data.error || 'Could not save template.', 'error');
                    return;
                }
                await this.loadTrainerPhase2Data();
            } catch (err) {
                Swal.fire('Template Save Failed', err.message || 'Could not save template.', 'error');
            }
        },

        async deleteTrainerTemplate(templateId) {
            try {
                const form = new FormData();
                form.append('action', 'trainer_delete_session_template');
                form.append('csrf_token', this.csrfToken);
                form.append('template_id', templateId);

                const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                if (!data.success) {
                    Swal.fire('Delete Failed', data.error || 'Could not delete template.', 'error');
                    return;
                }
                await this.loadTrainerPhase2Data();
            } catch (err) {
                Swal.fire('Delete Failed', err.message || 'Could not delete template.', 'error');
            }
        },

        async saveTrainerProgressNote(payload = {}) {
            try {
                const form = new FormData();
                form.append('action', 'trainer_save_client_progress_note');
                form.append('csrf_token', this.csrfToken);
                if (payload.note_id) form.append('note_id', payload.note_id);
                form.append('client_user_id', payload.client_user_id || '');
                form.append('booking_id', payload.booking_id || '0');
                form.append('session_date', payload.session_date || new Date().toLocaleDateString('en-CA'));
                form.append('attendance_status', payload.attendance_status || 'Attended');
                form.append('progress_notes', payload.progress_notes || '');
                form.append('before_metrics_json', JSON.stringify(payload.before_metrics_json || {}));
                form.append('after_metrics_json', JSON.stringify(payload.after_metrics_json || {}));

                const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                if (!data.success) {
                    Swal.fire('Save Failed', data.error || 'Could not save progress note.', 'error');
                    return;
                }
                await this.loadTrainerPhase2Data();
            } catch (err) {
                Swal.fire('Save Failed', err.message || 'Could not save progress note.', 'error');
            }
        },

        async markTrainerAttendance(payload = {}) {
            try {
                const form = new FormData();
                form.append('action', 'trainer_mark_attendance');
                form.append('csrf_token', this.csrfToken);
                form.append('booking_id', payload.booking_id || '');
                form.append('attendance_status', payload.attendance_status || 'Attended');
                form.append('progress_notes', payload.progress_notes || '');

                const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                if (!data.success) {
                    Swal.fire('Attendance Update Failed', data.error || 'Could not update attendance.', 'error');
                    return;
                }
                await this.loadTrainerPhase2Data();
            } catch (err) {
                Swal.fire('Attendance Update Failed', err.message || 'Could not update attendance.', 'error');
            }
        },

        async saveTrainerFollowupTask(payload = {}) {
            try {
                const form = new FormData();
                form.append('action', 'trainer_save_followup_task');
                form.append('csrf_token', this.csrfToken);
                if (payload.task_id) form.append('task_id', payload.task_id);
                form.append('client_user_id', payload.client_user_id || '0');
                form.append('booking_id', payload.booking_id || '0');
                form.append('title', payload.title || 'Follow-up');
                form.append('description', payload.description || '');
                form.append('due_date', payload.due_date || '');
                form.append('status', payload.status || 'Open');

                const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                if (!data.success) {
                    Swal.fire('Task Save Failed', data.error || 'Could not save follow-up task.', 'error');
                    return;
                }
                await this.loadTrainerPhase2Data();
            } catch (err) {
                Swal.fire('Task Save Failed', err.message || 'Could not save follow-up task.', 'error');
            }
        },

        _prefillForms() {
            this.paymentForm.firstName = this.profile.firstName;
            this.paymentForm.lastName = this.profile.lastName;
            this.paymentForm.email = this.profile.email;
            this.paymentForm.phone = this.profile.phone;
        },

        async loadPayments(force = false) {
            // Don't reload if already populated, unless a force refresh is requested
            if (this.payments.length > 0 && !force) return;
            try {
                const data = await this.fetchApi('api.php?action=get_transactions'); // This endpoint should return all payments
                if (data.payments) {
                    this.payments = data.payments;
                }
            } catch (err) {
                console.error("Error loading payments:", err);
                // Silently fail, the dashboard will just show no transactions.
            }
        },

        async loadWorkouts(force = false) {
            if (this.workouts.length > 0 && this.currentView === 'dashboard' && !force) return; // Already have dashboard data
            try {
                const data = await this.fetchApi('api.php?action=get_workouts');
                if (data.error) {
                    console.error("Error loading workouts:", data.error);
                    return;
                }
                this.workouts = data.workouts || [];
                this.updateDashboardStats(); // Re-calculate stats with full workout list
            } catch (err) {
                console.error("Error loading workouts:", err);
            }
        },

        normalizeWorkoutStatus(status) {
            return String(status || '').trim().toLowerCase();
        },

        isCompletedWorkoutStatus(status) {
            return ['completed', 'done'].includes(this.normalizeWorkoutStatus(status));
        },

        isUpcomingWorkoutStatus(status) {
            return ['scheduled', 'confirmed', 'pending', 'pending confirmation', 'paid'].includes(this.normalizeWorkoutStatus(status));
        },

        getWorkoutStatusLabel(status) {
            const normalized = this.normalizeWorkoutStatus(status);
            if (normalized === 'pending confirmation') return 'Pending';
            if (normalized === 'confirmed') return 'Confirmed';
            if (normalized === 'scheduled') return 'Scheduled';
            if (normalized === 'completed' || normalized === 'done') return 'Completed';
            if (normalized === 'paid') return 'Paid';
            if (normalized === 'pending') return 'Pending';
            return status || 'Unknown';
        },

        async loadBmiHistory() {
            try {
                const data = await this.fetchApi('api.php?action=get_bmi_history');
                if (data.bmi_history) {
                    this.bmiHistory = data.bmi_history;
                }
            } catch (err) {
                console.error("Error loading BMI history:", err);
            }
        },

        async loadTrainerReviews(forceRefresh = false) {
            if (this.isLoadingTrainerReviews) return;
            if (this.trainerReviewsLoaded && !forceRefresh) return;

            this.isLoadingTrainerReviews = true;
            try {
                const data = await this.fetchApi('api.php?action=get_trainers_with_reviews');
                this.trainerReviews = Array.isArray(data.trainers) ? data.trainers : [];
                this.trainerReviewsLoaded = true;
            } catch (err) {
                console.error('Error loading trainer reviews:', err);
                this.trainerReviews = [];
                this.trainerReviewsLoaded = false;
            } finally {
                this.isLoadingTrainerReviews = false;
            }
        },

        async loadChatUsers() {
            // This function can be called to lazy-load chat users and buddies
            try {
                const data = await this.fetchApi('api.php?action=get_chat_buddies_data');
                if (data.error) {
                    console.error("Error loading chat users:", data.error);
                    return;
                }
                const allUsers = (data.chat_users || []).map(u => ({
                    ...u, // Spread all properties from the API response
                    id: u.id,
                    isBlocked: (data.blocked_user_ids || []).includes(u.id),
                    bio: u.fitness_goals || '',
                    name: u.fullname,
                    username: u.email ? u.email.split('@')[0] : (u.fullname || '').toLowerCase().replace(/\s+/g, '.'),
                    avatar: this.resolveAvatarPath(
                        u.picture,
                        (u.role === 'admin'
                            ? 'img/logo.png'
                            : ('https://ui-avatars.com/api/?name=' + encodeURIComponent(u.fullname) + '&background=f97316&color=fff'))
                    )
                }));

                // Separate admins, trainers, and buddies
                const admins = allUsers.filter(u => u.role === 'admin');
                const trainers = allUsers.filter(u => u.role === 'trainer');
                const buddies = allUsers.filter(u => u.buddy_status === 'accepted' && u.role === 'customer');

                this.incomingBuddyRequests = allUsers.filter(u => u.buddy_status === 'pending' && u.action_user_id != this.currentUserId && u.role === 'customer');
                this.outgoingBuddyRequests = allUsers.filter(u => u.buddy_status === 'pending' && u.action_user_id == this.currentUserId && u.role === 'customer');

                // Combine admins, trainers, and accepted buddies for the main chat list,
                // then sort by most recent conversation activity.
                this.chatUsers = [...admins, ...trainers, ...buddies];
                this.sortChatUsersByRecent();
                this.buddies = buddies; // Keep separate for the "My Buddies" tab

                this.blockedUserIds = data.blocked_user_ids || [];
                this.filteredChatUsers = this.chatUsers;

                // Calculate initial total unread messages
                this.calculateUnreadMessages();
            } catch (err) {
                console.error("Error loading chat/buddy data:", err);
            }
        },

        getChatTimestampValue(timestamp) {
            if (!timestamp) return 0;
            const parsed = new Date(timestamp).getTime();
            return Number.isNaN(parsed) ? 0 : parsed;
        },

        sortChatUsersByRecent() {
            if (!Array.isArray(this.chatUsers)) return;
            this.chatUsers.sort((a, b) => this.getChatTimestampValue(b.last_message_time) - this.getChatTimestampValue(a.last_message_time));
        },

        bumpChatUserOnNewMessage(otherId, messageText, createdAt) {
            if (!Array.isArray(this.chatUsers) || !otherId) return;

            const idNum = parseInt(otherId, 10);
            const index = this.chatUsers.findIndex((u) => parseInt(u.id, 10) === idNum);
            if (index === -1) return;

            const user = this.chatUsers[index];
            user.last_message = messageText || user.last_message || '';
            user.last_message_time = createdAt || user.last_message_time || new Date().toISOString();

            this.chatUsers.splice(index, 1);
            this.chatUsers.unshift(user);
            this.filterChatUsers();

            if (this.selectedChatUser && parseInt(this.selectedChatUser.id, 10) === idNum) {
                this.selectedChatUser = user;
            }
        },

        isOnline(lastSeen) {
            if (!lastSeen) return false;
            // Check if last seen was within the last 5 minutes (300,000 milliseconds)
            return (new Date() - new Date(lastSeen)) < 300000;
        },

        /* ---------- Dashboard Calculations ---------- */
       /* ---------- Dashboard Calculations (Updated) ---------- */
        updateDashboardStats() {
               const isCompleted = (workout) => this.isCompletedWorkoutStatus(workout?.status);

            const calculateWorkoutStreak = (workouts) => {
                const completedDates = new Set(
                    (workouts || [])
                        .filter(isCompleted)
                        .map(w => w.date)
                        .filter(Boolean)
                );

                if (completedDates.size === 0) return 0;

                let streak = 0;
                const cursor = new Date();
                cursor.setHours(0, 0, 0, 0);

                while (true) {
                    const dateKey = cursor.toLocaleDateString('en-CA');
                    if (!completedDates.has(dateKey)) break;
                    streak++;
                    cursor.setDate(cursor.getDate() - 1);
                }

                return streak;
            };

            const now = new Date();
            const startOfDay = new Date(now.getFullYear(), now.getMonth(), now.getDate()); // Today at 00:00
            const startOfMonth = new Date(now.getFullYear(), now.getMonth(), 1); // 1st of current month

            // Create a new date for week calculation to avoid modifying 'now'
            const weekStartNow = new Date();
            const dayOfWeek = weekStartNow.getDay(); // Sunday = 0, Monday = 1, ...
            const diff = weekStartNow.getDate() - dayOfWeek + (dayOfWeek === 0 ? -6 : 1); // Adjust to Monday
            const startOfWeek = new Date(weekStartNow.setDate(diff));
            startOfWeek.setHours(0, 0, 0, 0); // Start of Monday

            // Filter completed workouts
            const currentMonthWorkouts = (this.workouts || []).filter(w => {
                const wDate = new Date(w.date + 'T00:00:00');
                return isCompleted(w) && wDate >= startOfMonth;
            });

            const currentWeekWorkouts = (this.workouts || []).filter(w => {
                 const wDate = new Date(w.date + 'T00:00:00');
                return isCompleted(w) && wDate >= startOfWeek;
            });

            const currentDayWorkouts = (this.workouts || []).filter(w => {
                 // Use string comparison for YYYY-MM-DD format to avoid timezone issues
                 return isCompleted(w) && w.date === startOfDay.toLocaleDateString('en-CA');
            });

            // --- Logic for Monthly Ring (Looping) ---
            this.dashboardStats.monthlyWorkouts = currentMonthWorkouts.length;
            this.dashboardStats.monthlyGoal = this.profile.monthlyWorkoutGoal || 20; // Use dynamic goal
            this.dashboardStats.monthlyCycles = Math.floor(this.dashboardStats.monthlyWorkouts / this.dashboardStats.monthlyGoal);
            const monthlyRemainder = this.dashboardStats.monthlyWorkouts % this.dashboardStats.monthlyGoal;
            this.dashboardStats.monthlyProgress = this.dashboardStats.monthlyWorkouts === 0 ? 0 : (monthlyRemainder === 0 && this.dashboardStats.monthlyCycles > 0 ? 1 : monthlyRemainder / this.dashboardStats.monthlyGoal);

            // --- Logic for Weekly Goal ---
            this.dashboardStats.goalsAchieved = currentWeekWorkouts.length; // This is the weekly count
            this.dashboardStats.weeklyWorkouts = currentWeekWorkouts.length;
            this.dashboardStats.weeklyGoal = 5;
            this.dashboardStats.weeklyCycles = Math.floor(this.dashboardStats.goalsAchieved / this.dashboardStats.weeklyGoal);
            const weeklyRemainder = this.dashboardStats.goalsAchieved % this.dashboardStats.weeklyGoal;
            this.dashboardStats.weeklyProgress = this.dashboardStats.goalsAchieved === 0 ? 0 : (weeklyRemainder === 0 && this.dashboardStats.weeklyCycles > 0 ? 1 : weeklyRemainder / this.dashboardStats.weeklyGoal);
            this.dashboardStats.weeklyGoalText = `You've completed ${this.dashboardStats.weeklyWorkouts} of ${this.dashboardStats.weeklyGoal} workouts this week.`;

            // --- Logic for Efficiency (Daily) ---
            this.dashboardStats.dailyWorkouts = currentDayWorkouts.length;
            this.dashboardStats.dailyGoal = 1;
            this.dashboardStats.dailyProgress = Math.min(1, this.dashboardStats.dailyWorkouts / this.dashboardStats.dailyGoal);
            this.dashboardStats.dailyGoalText = this.dashboardStats.dailyWorkouts > 0 ? 'Great job today!' : 'Complete 1 workout today!';
            this.dashboardStats.activityLevel = this.dashboardStats.dailyWorkouts > 0 ? 100 : 0;
            
            // Text Updates
            this.dashboardStats.streak = calculateWorkoutStreak(this.workouts);
            
            // Schedule Lists
            const upcomingWorkouts = (this.workouts || [])
                .filter(w => {
                    const workoutDate = new Date(w.date + 'T00:00:00');
                    return workoutDate >= startOfDay;
                })
                .sort((a, b) => new Date(a.date + 'T' + a.time) - new Date(b.date + 'T' + b.time))
                .filter(w => this.isUpcomingWorkoutStatus(w.status))
                .slice(0, 3)
                .map(w => ({
                    id: w.id,
                    title: w.title,
                    datetime: `On ${new Date(w.date).toLocaleDateString('en-US', { month: 'short', day: 'numeric' })} at ${w.time.slice(0,5)}`,
                    icon: 'fitness_center',
                    status: this.getWorkoutStatusLabel(w.status),
                    statusKey: this.normalizeWorkoutStatus(w.status),
                    colorBg: 'bg-orange-100 dark:bg-orange-900/30',
                    colorText: 'text-orange-500 dark:text-orange-400'
                }));
            this.dashboardSchedule = upcomingWorkouts;
        },

        // Helper for Schedule Page to show all monthly items (Completed + Scheduled)
        getMonthlyWorkouts() {
            const currentMonth = this.currentDate.getMonth();
            const currentYear = this.currentDate.getFullYear();
            return (this.workouts || [])
                .filter(w => {
                    const recurrence = String(w.recurrence || w.recurring || 'none').toLowerCase();
                    if (recurrence !== 'monthly' && recurrence !== 'none') return false;
                    const workoutDate = new Date(`${w.date}T00:00:00`);
                    if (Number.isNaN(workoutDate.getTime())) return false;
                    return workoutDate.getMonth() === currentMonth && workoutDate.getFullYear() === currentYear;
                })
                .sort((a, b) => {
                    return new Date(b.date + 'T' + b.time) - new Date(a.date + 'T' + a.time);
                });
        },

        get completedWorkouts() {
            return (this.workouts || [])
                .slice() // Create a shallow copy before sorting to prevent Alpine mutation errors
                .filter(w => this.isCompletedWorkoutStatus(w.status))
                .sort((a, b) => new Date(b.date + 'T' + (b.time || '00:00:00')) - new Date(a.date + 'T' + (a.time || '00:00:00'))) // Show most recent first
                .slice(0, 5); // Limit to last 5 for the dashboard
        },

        // NEW: Function to toggle between daily and weekly goal views
        toggleGoalView() {
            this.goalView = this.goalView === 'daily' ? 'weekly' : 'daily';
        },




        /* ---------- Feed helpers: image & link (no changes here) ---------- */
         async handleImageChange(event) {
        const f = event.target && event.target.files ? event.target.files[0] : null;
        if (!f) return;
        if (!f.type.startsWith('image/')) {
            Swal.fire('Error', 'Please select an image file.', 'error');
            if (event.target) event.target.value = '';
            return;
        }

        this.isUploadingImage = true;
        this.selectedImagePreview = '';
        this.selectedImageFile = null;

        try {
            let finalDataURL;
            if (typeof resizeImageFile === 'function') {
                finalDataURL = await resizeImageFile(f, 1024, 0.85);
            } else {
                finalDataURL = await new Promise((resolve, reject) => {
                    const img = new Image();
                    const url = URL.createObjectURL(f);
                    img.onload = () => {
                        try {
                            const maxDim = 1024;
                            const scale = Math.min(1, maxDim / Math.max(img.width, img.height));
                            const cw = Math.round(img.width * scale);
                            const ch = Math.round(img.height * scale);
                            const canvas = document.createElement('canvas');
                            canvas.width = cw;
                            canvas.height = ch;
                            const ctx = canvas.getContext('2d');
                            ctx.imageSmoothingEnabled = true;
                            ctx.imageSmoothingQuality = 'high';
                            ctx.drawImage(img, 0, 0, cw, ch);
                            const dataURL = canvas.toDataURL('image/jpeg', 0.85);
                            URL.revokeObjectURL(url);
                            resolve(dataURL);
                        } catch (err) {
                            URL.revokeObjectURL(url);
                            reject(err);
                        }
                    };
                    img.onerror = () => {
                        URL.revokeObjectURL(url);
                        reject(new Error('Failed to load image for resizing.'));
                    };
                    img.src = url;
                });
            }

            let blob;
            if (typeof dataURLToBlob === 'function') {
                blob = dataURLToBlob(finalDataURL);
            } else {
                const parts = finalDataURL.split(',');
                const mime = parts[0].match(/:(.*?);/)[1];
                const bstr = atob(parts[1]);
                let n = bstr.length;
                const u8arr = new Uint8Array(n);
                while (n--) u8arr[n] = bstr.charCodeAt(n);
                blob = new Blob([u8arr], { type: mime });
            }

            if (blob.size > this.MAX_IMAGE_BYTES) {
                if (typeof resizeImageFile === 'function') {
                    finalDataURL = await resizeImageFile(f, 1024, 0.7);
                    blob = dataURLToBlob(finalDataURL);
                }
            }

            if (blob.size > this.MAX_IMAGE_BYTES) {
                Swal.fire('Error', 'Image is too large even after resizing. Please choose a smaller image (max 3MB).', 'error');
                this.selectedImagePreview = '';
                this.selectedImageFile = null;
                if (event.target) event.target.value = '';
                return;
            }

            const filename = 'feed_' + Date.now() + '.jpg';
            const fileForUpload = new File([blob], filename, { type: blob.type || 'image/jpeg' });

            this.selectedImageFile = fileForUpload;
            this.selectedImagePreview = finalDataURL;
        } catch (err) {
            console.error('Feed image processing error', err);
            Swal.fire('Error', 'Failed to process image. Please try another image.', 'error');
            this.selectedImageFile = null;
            this.selectedImagePreview = '';
        } finally {
            this.isUploadingImage = false;
            if (event.target) event.target.value = '';
        }
    },

    removeSelectedImage() {
        this.selectedImageFile = null;
        this.selectedImagePreview = '';
    },

        toggleLinkInput() {
            this.showLinkInput = !this.showLinkInput;
            if (!this.showLinkInput) this.linkUrl = '';
        },
        formatPostContent(s) {
            if (!s) return '';
            const urlRegex = /(https?:\/\/[^\s]+)/g;
            const withAnchors = s.replace(urlRegex, '<a href="$1" target="_blank" rel="noopener noreferrer" class="underline text-orange-400">$1</a>');
            return withAnchors.replace(/\n/g, '<br/>');
        },

        /* ---------- Chat Auto-refresh ---------- */


        async loadChatMessages() {
            if (!this.selectedChatUser) return;
            try {
                const data = await this.fetchApi(`api.php?action=get_chat_messages_for_user&user_id=${this.selectedChatUser.id}`);
                if (data.error) {
                    console.error(data.error);
                    return;
                }
                if (data.messages) {
                    this.chatMessages[this.selectedChatUser.id] = data.messages;
                    this.lastMessageId = data.messages.reduce((maxId, msg) => Math.max(maxId, msg.id), this.lastMessageId);
                    this.$nextTick(() => {
                        const container = this.$refs.chatMessages;
                        if (container) container.scrollTop = container.scrollHeight;
                    });
                }
            } catch (error) {
                console.error("Error loading chat messages:", error);
            }
        },

        /* ---------- Notification Auto-refresh ---------- */

        initSseNotifications() {
            // STEP 4: Singleton Guard - Prevent creating multiple EventSource instances.
            if (this.eventSource && this.eventSource.readyState !== EventSource.CLOSED) {
                return;
            }

            if (this.sseReconnectTimer) {
                clearTimeout(this.sseReconnectTimer);
                this.sseReconnectTimer = null;
            }

            this.sseConnectionState = 'connecting';
            
            const lastChatId = Object.values(this.chatMessages).flat().reduce((max, msg) => Math.max(max, msg.id), 0);
            const lastNotifId = (this.notifications || []).reduce((max, n) => Math.max(max, n.id), 0);
            this.eventSource = new EventSource(`api.php?action=sse_stream&last_chat_id=${lastChatId}&last_notif_id=${lastNotifId}`);

            this.eventSource.onopen = () => {
                this.sseConnectionState = 'connected';
                if (this.sseReconnectTimer) {
                    clearTimeout(this.sseReconnectTimer);
                    this.sseReconnectTimer = null;
                }
            };

            const handleIncomingNotification = (rawEvent) => {
                let newNotif = null;
                try {
                    newNotif = JSON.parse(rawEvent.data);
                } catch (error) {
                    console.error('Failed to parse notification payload:', error);
                    return;
                }

                if (!newNotif || !newNotif.id || this.notifications.some(n => n.id === newNotif.id)) {
                    return;
                }

                let parsedData = newNotif.data ?? null;
                if (typeof parsedData === 'string') {
                    try {
                        parsedData = JSON.parse(parsedData);
                    } catch (error) {
                        parsedData = null;
                    }
                }

                this.notifications.unshift({
                    id: newNotif.id,
                    data: parsedData,
                    type: newNotif.type,
                    message: newNotif.message,
                    icon: newNotif.icon || 'notifications',
                    read: !!newNotif.is_read,
                    category: newNotif.category || 'General',
                    time: newNotif.created_at
                });
                this.unreadNotificationsCount = this.notifications.filter(n => !n.read).length;

                showNotification(`New Notification: ${newNotif.type}`, newNotif.message, newNotif.icon);

                if (newNotif.type === 'booking_confirmed') {
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'success',
                        title: 'Booking Confirmed!',
                        text: 'Your appointment has been confirmed by the admin.',
                        showConfirmButton: true,
                        confirmButtonText: 'View Schedule',
                        timer: 10000,
                        timerProgressBar: true
                    }).then((result) => {
                        if (result.isConfirmed) this.setView('schedule');
                    });
                    this.loadDashboardData();
                }

                if (newNotif.type === 'booking_received') {
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'info',
                        title: 'Booking Request Received!',
                        text: 'Your session request has been sent to the trainer and is awaiting confirmation.',
                        showConfirmButton: false,
                        timer: 5000,
                        timerProgressBar: true
                    });
                    this.loadDashboardData();
                }

                if (newNotif.type === 'payment_submitted') {
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'info',
                        title: 'Payment Submitted!',
                        text: 'Your payment is awaiting admin confirmation.',
                        showConfirmButton: false,
                        timer: 5000,
                        timerProgressBar: true
                    });
                    this.loadDashboardData();
                }

                if (newNotif.type === 'membership_activated') {
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'success',
                        title: 'Membership Activated!',
                        text: 'Your new features are now unlocked.',
                        showConfirmButton: false,
                        timer: 5000
                    });
                    this.loadDashboardData();
                }
            };

            const handleIncomingChatMessage = (rawEvent) => {
                let newMsg = null;
                try {
                    newMsg = JSON.parse(rawEvent.data);
                } catch (error) {
                    console.error('Failed to parse chat payload:', error);
                    return;
                }

                if (!newMsg || !newMsg.id) {
                    return;
                }

                const otherId = (newMsg.from_user_id == this.currentUserId) ? newMsg.to_user_id : newMsg.from_user_id;
                if (!this.chatMessages[otherId]) this.chatMessages[otherId] = [];
                if (!this.chatMessages[otherId].some(m => m.id === newMsg.id)) {
                    this.chatMessages[otherId].push(newMsg);
                    this.lastMessageId = Math.max(this.lastMessageId, newMsg.id);
                    this.bumpChatUserOnNewMessage(otherId, newMsg.message, newMsg.created_at);
                    this.calculateUnreadMessages();
                }
            };

            ['new_notification', 'notification'].forEach((eventName) => {
                this.eventSource.addEventListener(eventName, handleIncomingNotification);
            });

            ['new_chat_message', 'chat_message'].forEach((eventName) => {
                this.eventSource.addEventListener(eventName, handleIncomingChatMessage);
            });

            this.eventSource.addEventListener('typing_status', (event) => {
                const data = JSON.parse(event.data);
                if (this.selectedChatUser && data.from_user_id === this.selectedChatUser.id) {
                    this.handleTypingIndicator(data.is_typing);
                }
            });

            this.eventSource.onerror = (err) => {
                this.sseConnectionState = 'reconnecting';

                if (this.eventSource && this.eventSource.readyState === EventSource.CONNECTING) {
                    return;
                }

                if (this.eventSource && this.eventSource.readyState === EventSource.CLOSED) {
                    if (this.sseReconnectTimer) clearTimeout(this.sseReconnectTimer);
                    this.sseReconnectTimer = setTimeout(() => {
                        this.eventSource = null;
                        this.initSseNotifications();
                    }, 1500);
                }
            };
        },


        /* ---------- Payment / membership helpers ---------- */
        openGymFeesModal() {
            this.showGymFeesModal = true;
            this.selectedGymFeeTier = '';
            this.selectedGymFeePrice = '';
        },
        playNotificationSound() {
            const now = Date.now();
            if (now - this.lastNotificationSoundAt < this.notificationSoundCooldownMs) {
                return;
            }

            try {
                const audio = new Audio('assets/sounds/notification.mp3');
                audio.volume = 0.7;
                audio.play().then(() => {
                    this.lastNotificationSoundAt = now;
                }).catch(() => {
                    // Browser autoplay policies may block sound until user interaction.
                });
            } catch (err) {
                console.error('Notification sound failed:', err);
            }
        },
        selectTier(tier) {
            this.selectedGymFeeTier = tier.name;
            this.selectedGymFeePrice = tier.price;
        },
        openPaymentModal(planId, planName, amount) {
            if (!planId || !planName || amount === undefined) return;
            if (this.isSubmittingPayment) return;

            if (this.hasPendingPaymentForPlan(planId)) {
                Swal.fire('Payment In Progress', 'You already have a pending payment for this plan. Please wait for verification before submitting another one.', 'info');
                return;
            }

            // Populate the unified payment form state
            this.paymentForm.planId = planId;
            this.paymentForm.planName = planName;
            this.paymentForm.originalAmount = parseFloat(amount).toFixed(2);
            this.paymentForm.amount = this.paymentForm.applyStudentDiscount 
                ? (parseFloat(amount) * (1 - this.studentDiscountPercent)).toFixed(2) 
                : parseFloat(amount).toFixed(2);
            
            this.$watch('paymentForm.applyStudentDiscount', (apply) => {
                this.paymentForm.amount = apply ? (this.paymentForm.originalAmount * (1 - this.studentDiscountPercent)).toFixed(2) : this.paymentForm.originalAmount;
            });
            
            // Pre-fill user info
            this.paymentForm.firstName = this.profile.firstName || this.paymentForm.firstName;
            this.paymentForm.lastName = this.profile.lastName || this.paymentForm.lastName;
            this.paymentForm.email = this.profile.email || this.paymentForm.email;
            this.paymentForm.phone = this.profile.phone || this.paymentForm.phone;

            // Reset validation state
            this.currentPaymentStep = 1;
            this.errors = {};
            this.isValidatingProof = false;
            this.isProofValidated = false;
            this.validationMessage = '';
            this.validationProgress = 0;

            this.showPaymentModal = true;
        },
        updateBookingPackage(pkg) {
            this.booking.package = pkg.id;
            this.booking.price = this.getDiscountedPrice(pkg.price); // Apply discount immediately
        },

        // NEW: Helper to construct payload for booking payments
        getBookingPayload() {
            return {
                ...this.booking, // Spread existing booking data

                // User details from profile, overridden by payment form if present
                firstName: this.profile.firstName,
                lastName: this.profile.lastName,
                email: this.profile.email,
                phone: this.paymentForm.phone || this.profile.phone,

                // Payment and type details
                planId: this.booking.package,
                planName: this.packages.find(p => p.id === this.booking.package)?.name || 'Coaching Session',
                amount: this.booking.price,
                gcashName: this.paymentForm.gcashName,
                gcashReference: this.paymentForm.gcashReference,
                proofOfPaymentFile: this.paymentForm.proofOfPaymentFile,
                studentProofFile: this.paymentForm.studentProofFile,
                isBooking: true, // Explicitly mark as a booking payload
            };
        },

        async initiateGcashPayment(payload) {
            if (this.isSubmittingPayment) return;

            // Validate form fields from payload
            const { firstName, lastName, email, phone } = payload;
            if (!firstName || !lastName || !email || !phone) {
                if (payload.isBooking) {
                    // Specific error for booking flow
                    Swal.fire({
                        title: 'Incomplete Profile',
                        text: 'Your name, email, or phone number is missing. Please complete your profile to continue with the booking.',
                        icon: 'warning',
                        confirmButtonText: 'Go to Profile',
                        showCancelButton: true,
                        cancelButtonText: 'Cancel'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            this.showBookingConfirmModal = false; // Close booking confirm modal
                            this.setView('profile'); // Go to profile page
                        }
                    });
                } else {
                    // Original error for membership payment flow
                    Swal.fire({
                        title: 'Incomplete Information',
                        text: 'It looks like some of your details are missing. Please complete your information to proceed.',
                        icon: 'warning',
                        confirmButtonText: 'Go Back to Form'
                    }).then(() => {
                        this.showPaymentConfirmModal = false; // Close payment confirm modal
                        this.showPaymentModal = true; // Re-open the main payment form
                    });
                }
                return;
            }

            const resolvedGcashName = (
                payload?.gcashName ||
                this.paymentForm.gcashName ||
                `${this.paymentForm.firstName || ''} ${this.paymentForm.lastName || ''}`
            ).trim();
            const resolvedReference = (payload?.gcashReference || this.paymentForm.gcashReference || '').trim();
            const resolvedProofFile = payload?.proofOfPaymentFile || this.paymentForm.proofOfPaymentFile || null;

            this.errors.gcashName = '';
            this.errors.gcashReference = '';

            if (!resolvedReference) {
                this.errors.gcashReference = 'GCash reference number is required.';
                Swal.fire('Missing Reference Number', 'Please enter your GCash reference number.', 'warning');
                return;
            }

            if (resolvedProofFile) {
                const refOk = await this.validateReferenceInProof(resolvedProofFile, resolvedReference);
                if (!refOk) {
                    Swal.fire('Reference Not Verified', this.errors.proofOfPayment || 'Reference number could not be verified from the uploaded receipt.', 'warning');
                    return;
                }
            }

            this.isSubmittingPayment = true;
            try {
                const form = new FormData();
                form.append('action', 'create_gcash_payment');
                form.append('csrf_token', this.csrfToken);
                form.append('amount', payload.amount);
                form.append('name', resolvedGcashName);
                form.append('email', email);
                form.append('phone', phone);
                form.append('planId', payload.planId);
                form.append('planName', payload.planName);
                form.append('payment_method', 'GCash');
                form.append('gcash_reference', resolvedReference);
                // NEW: Append proof of payment file if it exists
                if (resolvedProofFile) form.append('proof_of_payment', resolvedProofFile);
                // FIX: Use the correct property name 'studentIdFile' from the paymentForm
                if (payload.studentProofFile) form.append('student_proof', payload.studentProofFile);
                // Use isBooking flag from paymentForm, which is more explicit
                form.append('type', payload.isBooking ? 'booking' : 'membership');

                if (payload.isBooking) {
                    form.append('trainer_id', payload.trainer_id);
                    form.append('date', payload.date);
                    form.append('time', payload.time);
                }

                // Append student proof if discount is applied
                if (this.paymentForm.applyStudentDiscount && this.paymentForm.studentIdFile) {
                    form.append('student_proof', this.paymentForm.studentIdFile);
                }

                const response = await fetch('api.php', { method: 'POST', body: form });
                
                if (!response.ok) {
                    const errorData = await response.json().catch(() => ({ error: "The server returned an invalid or non-JSON response." }));
                    const errorMessage = errorData?.error || `The server responded with an error (Status: ${response.status}). Please try again.`;
                    // --- NEW: Check for specific reference number error ---
                    if (errorMessage.includes('reference number has already been used')) {
                        this.errors.gcashReference = errorMessage; // Set error for the payment modal
                        this.currentPaymentStep = 2; // Go back to the payment step
                        throw new Error('SKIP_SWAL'); // Special error to prevent generic Swal alert
                    }

                    if (payload.isBooking && (errorData?.slot_full || errorMessage.toLowerCase().includes('currently full'))) {
                        const waitlistChoice = await Swal.fire({
                            title: 'Schedule is Full',
                            text: 'This trainer date is full. Would you like to join the waitlist for auto-enrollment when a slot opens?',
                            icon: 'info',
                            showCancelButton: true,
                            confirmButtonText: 'Join Waitlist',
                            cancelButtonText: 'Cancel'
                        });

                        if (waitlistChoice.isConfirmed) {
                            await this.joinWaitlistFromPayload(payload);
                            throw new Error('SKIP_SWAL');
                        }
                    }

                    throw new Error(errorMessage);
                }

                const data = await response.json();
                if (data.success && data.checkout_url) {
                    // Redirect to PayMongo
                    window.location.href = data.checkout_url;
                } else {
                    throw new Error(data.error || 'Failed to get payment URL from the server.');
                }
            } catch (err) {
                if (err.message !== 'SKIP_SWAL') {
                Swal.fire('Payment Error', err.message, 'error');
                }
            } finally {
                this.isSubmittingPayment = false; // Ensure button is re-enabled on error or if redirect fails
            }
        },

        async submitPaymentFromModal() {
            if (this.isSubmittingPayment) return;

            // Validate form fields
            if (!this.paymentForm.firstName || !this.paymentForm.lastName || !this.paymentForm.email || !this.paymentForm.phone) {
                Swal.fire('Incomplete Information', 'Please fill in all your details (First Name, Last Name, Email, Phone).', 'warning');
                return;
            }

            if (!this.paymentForm.gcashReference.trim()) {
                Swal.fire('Missing Reference Number', 'Please enter your GCash reference number.', 'warning');
                return;
            }

            this.showGcashReferenceModal = false;
            this.showPaymentConfirmModal = true;
        },




        async validateReferenceInProof(imageFile, userReferenceNumber) {
            if (!imageFile || !userReferenceNumber) {
                this.isProofValidated = false;
                return false;
            }
        
            const cleanRef = userReferenceNumber.replace(/\D/g, '').trim();
            if (cleanRef.length < 10 || cleanRef.length > 20) {
                this.errors.proofOfPayment = 'Invalid reference number';
                this.isProofValidated = false;
                return false;
            }
        
            this.isValidatingProof = true;
            this.validationMessage = 'Scanning proof...';
            this.validationProgress = 0;
            this.isProofValidated = false;
            this.errors.proofOfPayment = '';
        
            try {
                const ocrTexts = await this._runPaymentProofOcrPasses(imageFile, {
                    digitOnly: true,
                    stageLabel: 'Verifying reference',
                });
                const mergedText = ocrTexts.join(' ').replace(/\s/g, '');
                const hasMatch = mergedText.includes(cleanRef);
        
                if (hasMatch) {
                    this.validationMessage = 'Reference number match, You can now proceed';
                    this.isProofValidated = true;
                    this.errors.proofOfPayment = ''; // Clear any previous error
                    return true;
                } else {
                    this.errors.proofOfPayment = `Reference "${cleanRef}" not found in image. Please upload a clearer screenshot.`;
                    this.isProofValidated = false;
                    return false;
                }
        
            } catch (err) {
                console.error('OCR Error:', err);
                this.errors.proofOfPayment = 'Failed to scan image. Try a clearer screenshot.';
                this.isProofValidated = false;
                return false;
            } finally {
                this.isValidatingProof = false;
            }
        },

        async extractGcashReferenceFromProof(file) {
            this.isValidatingProof = true;
            this.isProofValidated = false;
            this.errors.gcashReference = '';
            this.validationMessage = 'Reading receipt...';
            this.validationProgress = 0;

            try {
                const ocrTexts = await this._runPaymentProofOcrPasses(file, {
                    digitOnly: false,
                    stageLabel: 'Extracting reference',
                });

                const mergedText = ocrTexts.join('\n');
                const foundRef = this._extractLikelyGcashReference(mergedText);

                if (foundRef) {
                    this.paymentForm.gcashReference = foundRef;
                    this.formatGcashReference(); // Apply formatting
                    this.isProofValidated = true;
                    this.errors.gcashReference = '';
                } else {
                    this.errors.gcashReference = 'Could not automatically extract reference number. Please enter it manually.';
                }
            } catch (err) {
                console.error('GCash OCR Error:', err);
                this.errors.gcashReference = 'Failed to scan receipt. Please enter the reference number manually.';
            } finally {
                this.isValidatingProof = false;
            }
        },

        // UPDATED: Handle proof of payment file selection
        async handleProofOfPaymentChange(e) {
            const file = e.target.files[0];
            await this.processProofOfPaymentFile(file);
            e.target.value = '';
        },

        async processProofOfPaymentFile(file) {
            if (!file) return;

            if (!file.type.startsWith('image/')) {
                this.errors.proofOfPayment = 'Please upload an image';
                return;
            }

            if (file.size > 5 * 1024 * 1024) {
                this.errors.proofOfPayment = 'Proof of payment must be 5MB or less.';
                return;
            }

            this.isProofDragOver = false;

            const reader = new FileReader();
            reader.onload = async (ev) => {
                this.paymentForm.proofOfPaymentPreview = ev.target.result;
                this.paymentForm.proofOfPaymentFile = file;
                this.errors.proofOfPayment = '';

                // NEW: Automatically try to extract the reference number
                await this.extractGcashReferenceFromProof(file);
            };
            reader.readAsDataURL(file);
        },

        handleProofDragOver() {
            this.isProofDragOver = true;
        },

        handleProofDragLeave() {
            this.isProofDragOver = false;
        },

        async handleProofDrop(event) {
            this.isProofDragOver = false;
            const droppedFile = event?.dataTransfer?.files?.[0] || null;
            await this.processProofOfPaymentFile(droppedFile);
        },

// Auto validate when reference is typed
watchGcashReference() {
    if (this.paymentForm.gcashReference && this.paymentForm.proofOfPaymentFile) {
        const clean = this.paymentForm.gcashReference.replace(/\D/g, '');
        if (clean.length >= 10) {
            this.validateReferenceInProof(this.paymentForm.proofOfPaymentFile, clean);
        }
    }
},

        removeProofOfPayment() {
            this.paymentForm.proofOfPaymentFile = null;
            this.paymentForm.proofOfPaymentPreview = '';
            this.isProofValidated = false;
            this.validationProgress = 0;
            this.validationMessage = '';
            this.errors.proofOfPayment = '';
        },

        /**
         * Pre-processes an image file for better OCR results using a canvas.
         * @param {File} file - The image file to process.
         * @returns {Promise<string>} A promise that resolves with a data URL of the processed image.
         */
        _preprocessImageForOCR(file, options = {}) {
            return new Promise((resolve, reject) => { // Add a guard clause to reject images that are too small.
                const image = new Image();
                const fileUrl = URL.createObjectURL(file);

                image.onload = () => {
                    // This prevents Tesseract from throwing an "Image too small" error. // Add a guard clause to reject images that are too small.

                    if (image.width < 50 || image.height < 50) {
                        reject(new Error('Image is too small to be a valid ID. Please upload a clearer, larger image.'));
                        return;
                    }
                    const canvas = document.createElement('canvas');
                    const ctx = canvas.getContext('2d');

                    const {
                        scaleFactor = 2,
                        threshold = 128,
                        contrast = 150,
                        brightness = 100,
                        invert = false,
                        applyThreshold = true
                    } = options;

                    // 1. Upscaling: Tesseract works best on images at ~300 DPI. Scaling up helps.
                    canvas.width = image.width * scaleFactor;
                    canvas.height = image.height * scaleFactor;

                    // 2. Grayscaling and increasing contrast for better text definition.
                    ctx.filter = `grayscale(1) contrast(${contrast}%) brightness(${brightness}%)`;
                    ctx.drawImage(image, 0, 0, canvas.width, canvas.height);

                    if (applyThreshold) {
                        // 3. Binarization (Thresholding): Convert to pure black and white.
                        const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
                        const data = imageData.data;
                        for (let i = 0; i < data.length; i += 4) {
                            // The grayscale filter already makes R, G, and B values the same.
                            const luminance = data[i];
                            let color = luminance > threshold ? 255 : 0;
                            if (invert) color = 255 - color;
                            data[i] = data[i + 1] = data[i + 2] = color;
                        }
                        ctx.putImageData(imageData, 0, 0);
                    }

                    URL.revokeObjectURL(fileUrl); // Clean up the object URL.
                    resolve(canvas.toDataURL('image/png')); // Return as a high-quality PNG data URL.
                };

                image.onerror = () => {
                    URL.revokeObjectURL(fileUrl);
                    reject(new Error('Failed to load image for preprocessing.'));
                };
                image.src = fileUrl;
            });
        },

        async _buildPaymentProofOcrVariants(file) {
            const variants = await Promise.all([
                this._preprocessImageForOCR(file, { scaleFactor: 2, threshold: 120, contrast: 175, brightness: 112, applyThreshold: true }),
                this._preprocessImageForOCR(file, { scaleFactor: 2.5, threshold: 135, contrast: 165, brightness: 108, applyThreshold: true }),
                this._preprocessImageForOCR(file, { scaleFactor: 2, contrast: 190, brightness: 112, applyThreshold: false })
            ]);

            return [file, ...new Set(variants.filter(Boolean))];
        },

        async _runPaymentProofOcrPasses(file, { digitOnly = false, stageLabel = 'Scanning' } = {}) {
            const variants = await this._buildPaymentProofOcrVariants(file);

            if (!this.tesseractWorker) {
                this.tesseractWorker = await Tesseract.createWorker('eng', 1, {
                    logger: (m) => {
                        if (m.status === 'recognizing text') {
                            requestAnimationFrame(() => {
                                this.validationProgress = Math.round(m.progress * 100);
                            });
                        }
                    },
                    langPath: 'https://tessdata.projectnaptha.com/4.0.0_best',
                });
            }

            await this.tesseractWorker.setParameters({
                tessedit_pageseg_mode: '6',
                preserve_interword_spaces: '1',
                tessedit_char_whitelist: digitOnly ? '0123456789' : 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-:/.()* '
            });

            const results = [];
            for (let i = 0; i < variants.length; i++) {
                this.validationMessage = `${stageLabel} (${i + 1}/${variants.length})...`;
                const { data: { text } } = await this.tesseractWorker.recognize(variants[i]);
                results.push(text || '');
            }

            return results;
        },

        _extractLikelyGcashReference(rawText = '') {
            const source = String(rawText || '').replace(/\r/g, '\n');
            const keywordPattern = /(ref(?:erence)?(?:\s*no\.?|\s*number)?|rrn|trace\s*no\.?)[^\d]{0,24}((?:\d[\s-]?){13,16})/ig;

            let keywordMatch;
            while ((keywordMatch = keywordPattern.exec(source)) !== null) {
                const digits = (keywordMatch[2] || '').replace(/\D/g, '');
                if (digits.length === 13) {
                    return digits;
                }
            }

            const genericCandidates = source.match(/(?:\d[\s-]?){13,16}/g) || [];
            for (const candidate of genericCandidates) {
                const digits = candidate.replace(/\D/g, '');
                if (digits.length === 13) {
                    return digits;
                }
            }

            return null;
        },

        async _buildStudentIdOcrVariants(file) {
            const variants = await Promise.all([
                this._preprocessImageForOCR(file, { scaleFactor: 2, threshold: 122, contrast: 170, brightness: 108, applyThreshold: true }),
                this._preprocessImageForOCR(file, { scaleFactor: 2, threshold: 138, contrast: 155, brightness: 102, applyThreshold: true }),
                this._preprocessImageForOCR(file, { scaleFactor: 2, contrast: 185, brightness: 110, applyThreshold: false })
            ]);

            return [...new Set(variants.filter(Boolean))];
        },

        normalizeOcrText(value = '') {
            return String(value || '')
                .toLowerCase()
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .replace(/[’'`]/g, '')
                .replace(/[^a-z0-9\s]/g, ' ')
                .replace(/\s+/g, ' ')
                .trim();
        },

        normalizeForNameMatch(value = '') {
            return this.normalizeOcrText(value)
                .replace(/0/g, 'o')
                .replace(/1/g, 'l')
                .replace(/5/g, 's')
                .replace(/8/g, 'b');
        },

        levenshteinDistance(a = '', b = '') {
            const n = a.length;
            const m = b.length;
            if (!n) return m;
            if (!m) return n;

            const matrix = Array.from({ length: n + 1 }, () => new Array(m + 1).fill(0));
            for (let i = 0; i <= n; i++) matrix[i][0] = i;
            for (let j = 0; j <= m; j++) matrix[0][j] = j;

            for (let i = 1; i <= n; i++) {
                for (let j = 1; j <= m; j++) {
                    const cost = a[i - 1] === b[j - 1] ? 0 : 1;
                    matrix[i][j] = Math.min(
                        matrix[i - 1][j] + 1,
                        matrix[i][j - 1] + 1,
                        matrix[i - 1][j - 1] + cost
                    );
                }
            }
            return matrix[n][m];
        },

        similarityScore(a = '', b = '') {
            const left = this.normalizeForNameMatch(a);
            const right = this.normalizeForNameMatch(b);
            if (!left || !right) return 0;
            if (left === right) return 1;

            const maxLen = Math.max(left.length, right.length);
            if (!maxLen) return 0;
            const dist = this.levenshteinDistance(left, right);
            return Math.max(0, 1 - dist / maxLen);
        },

        tokenOverlapScore(needle = '', haystack = '') {
            const leftTokens = this.normalizeForNameMatch(needle).split(' ').filter(Boolean);
            const rightTokenSet = new Set(this.normalizeForNameMatch(haystack).split(' ').filter(Boolean));
            if (!leftTokens.length || !rightTokenSet.size) return 0;
            const overlap = leftTokens.reduce((count, token) => count + (rightTokenSet.has(token) ? 1 : 0), 0);
            return overlap / leftTokens.length;
        },

        getAccreditedSchoolsCatalog() {
            const runtimeCatalog = Array.isArray(window.ACCREDITED_SCHOOLS) ? window.ACCREDITED_SCHOOLS : null;
            if (runtimeCatalog && runtimeCatalog.length) {
                return runtimeCatalog;
            }

            return [
                {
                    name: "Dr. Yanga's Colleges, Inc.",
                    aliases: ["dr yangas colleges", "dyci", "dr yanga college", "dr yangas"],
                    keywords: ["bocaue", "bulacan"]
                },
                {
                    name: "Jesus is Lord Colleges Foundation, Inc.",
                    aliases: ["jesus is lord colleges foundation", "jilcf", "jesus is lord colleges"],
                    keywords: ["bunlo", "bocaue", "bulacan"]
                },
                {
                    name: "Golden Minds Colleges",
                    aliases: ["golden minds colleges", "golden minds", "gmc"],
                    keywords: ["balagtas", "bulacan"]
                },
                {
                    name: "Sto. Niño Academy",
                    aliases: ["sto nino academy", "santo nino academy", "st nino academy"],
                    keywords: ["bocaue", "bulacan"]
                },
                {
                    name: "Academia de Santa Cruz",
                    aliases: ["academia de santa cruz", "academia santa cruz", "asc"],
                    keywords: ["santa cruz", "sta cruz", "davao"]
                },
                {
                    name: "College of Saint Lawrence",
                    aliases: ["college of saint lawrence", "saint lawrence", "st lawrence", "csl"],
                    keywords: ["balagtas", "bulacan"]
                }
            ];
        },

        isValidStudentIdFromAccreditedSchool(ocrText = '') {
            if (!ocrText || ocrText.length < 15) return { valid: false, confidence: 0 };

            const normalizedText = this.normalizeOcrText(ocrText);
            if (!normalizedText) return { valid: false, confidence: 0 };

            const rawLines = String(ocrText || '')
                .split(/\r?\n+/)
                .map(line => this.normalizeOcrText(line))
                .filter(Boolean);

            const candidates = [normalizedText, ...rawLines];
            const tokens = normalizedText.split(' ').filter(Boolean);

            const contextHints = ['student', 'id', 'college', 'university', 'academy', 'school'];
            const contextHitCount = contextHints.reduce((count, hint) => count + (normalizedText.includes(hint) ? 1 : 0), 0);
            const contextBoost = Math.min(0.08, contextHitCount * 0.02);
            const hasInstitutionHint = ['college', 'university', 'academy', 'school', 'institute', 'foundation']
                .some(term => normalizedText.includes(term));

            let bestMatch = { valid: false, confidence: 0, school: null, matchedAlias: null };
            const schools = this.getAccreditedSchoolsCatalog();

            for (const school of schools) {
                const aliases = [school.name, ...(Array.isArray(school.aliases) ? school.aliases : []), ...(Array.isArray(school.keys) ? school.keys : [])]
                    .map(alias => this.normalizeOcrText(alias))
                    .filter(Boolean);
                const keywords = (Array.isArray(school.keywords) ? school.keywords : [])
                    .map(keyword => this.normalizeOcrText(keyword))
                    .filter(Boolean);

                let aliasConfidence = 0;
                let tokenConfidence = 0;
                let matchedAlias = null;

                for (const alias of aliases) {
                    for (const candidate of candidates) {
                        if (!candidate) continue;

                        let score = this.similarityScore(alias, candidate);
                        if (candidate.includes(alias) || alias.includes(candidate)) {
                            score = Math.max(score, 0.96);
                        }

                        if (score > aliasConfidence) {
                            aliasConfidence = score;
                            matchedAlias = alias;
                        }

                        const overlap = this.tokenOverlapScore(alias, candidate);
                        if (overlap > tokenConfidence) {
                            tokenConfidence = overlap;
                        }
                    }

                    // Sliding phrase windows for OCR fragments
                    const aliasTokenCount = alias.split(' ').length;
                    if (aliasTokenCount > 1 && tokens.length >= aliasTokenCount) {
                        for (let i = 0; i <= tokens.length - aliasTokenCount; i++) {
                            const fragment = tokens.slice(i, i + aliasTokenCount).join(' ');
                            const fragmentScore = this.similarityScore(alias, fragment);
                            if (fragmentScore > aliasConfidence) {
                                aliasConfidence = fragmentScore;
                                matchedAlias = alias;
                            }

                            const fragmentOverlap = this.tokenOverlapScore(alias, fragment);
                            if (fragmentOverlap > tokenConfidence) {
                                tokenConfidence = fragmentOverlap;
                            }
                        }
                    }
                }

                const keywordHitCount = keywords.reduce((count, keyword) => count + (normalizedText.includes(keyword) ? 1 : 0), 0);
                const keywordConfidence = keywords.length ? (keywordHitCount / keywords.length) : 0;

                const totalConfidence = Math.min(1, aliasConfidence * 0.7 + tokenConfidence * 0.2 + keywordConfidence * 0.1 + contextBoost);
                const accepted = (
                    totalConfidence >= 0.8 && (keywordHitCount > 0 || hasInstitutionHint)
                ) || aliasConfidence >= 0.93;

                if (accepted && totalConfidence > bestMatch.confidence) {
                    bestMatch = {
                        valid: true,
                        school: school.name,
                        confidence: totalConfidence,
                        matchedAlias
                    };
                }
            }

            if (!bestMatch.valid) {
                return { valid: false, confidence: 0, school: null, matchedAlias: null };
            }

            return bestMatch;
        },

        toTitleCaseWords(text = '') {
            return String(text || '')
                .split(' ')
                .filter(Boolean)
                .map(word => word.charAt(0).toUpperCase() + word.slice(1).toLowerCase())
                .join(' ');
        },

        extractInstitutionNameFromOcr(ocrText = '') {
            if (!ocrText) return { name: '', confidence: 0 };

            const institutionHints = ['college', 'university', 'academy', 'institute', 'school', 'foundation', 'polytechnic'];
            const noiseWords = new Set(['student', 'id', 'number', 'no', 'valid', 'issued', 'address', 'name', 'course', 'year', 'semester']);

            const lines = String(ocrText)
                .split(/\r?\n+/)
                .map(line => this.normalizeForNameMatch(line))
                .filter(Boolean);

            let best = { name: '', confidence: 0 };

            for (const line of lines) {
                const tokens = line.split(' ').filter(Boolean);
                if (tokens.length < 2 || tokens.length > 12) continue;

                const hintCount = institutionHints.reduce((count, hint) => count + (line.includes(hint) ? 1 : 0), 0);
                if (hintCount === 0) continue;

                const cleanTokens = tokens.filter(token => !noiseWords.has(token));
                if (cleanTokens.length < 2) continue;

                const tokenLenScore = Math.min(1, cleanTokens.length / 8);
                const hintScore = Math.min(1, hintCount / 2);
                const confidence = Math.min(0.92, hintScore * 0.6 + tokenLenScore * 0.4);

                if (confidence > best.confidence) {
                    best = {
                        name: this.toTitleCaseWords(cleanTokens.join(' ')),
                        confidence
                    };
                }
            }

            return best;
        },

        async validateStudentIdWithOCR(event) {
            const file = event.target.files[0];
            if (!file) return;

            this.isStudentIdValidated = false;
            this.isValidatingStudentId = true;
            this.studentIdValidationProgress = 0;
            this.studentValidatedSchool = '';
            this.studentDetectedSchoolGuess = '';
            this.studentDetectedSchoolConfidence = 0;
            this.paymentForm.studentIdFile = file;
            this.errors.studentProof = '';

            const reader = new FileReader();
            reader.onload = (e) => { this.paymentForm.studentIdPreview = e.target.result; };
            reader.readAsDataURL(file);

            try {
                const imageVariants = await this._buildStudentIdOcrVariants(file);

                if (!this.tesseractWorker) {
                    this.tesseractWorker = await Tesseract.createWorker('eng', 1, {
                        logger: (m) => {
                            if (m.status === 'recognizing text') {
                                this.studentIdValidationProgress = Math.round(m.progress * 100);
                            }
                        }
                    });
                }

                const passResults = [];
                for (let i = 0; i < imageVariants.length; i++) {
                    this.studentIdValidationProgress = Math.round((i / Math.max(1, imageVariants.length)) * 100);
                    const { data: { text } } = await this.tesseractWorker.recognize(imageVariants[i]);
                    passResults.push({
                        text,
                        result: this.isValidStudentIdFromAccreditedSchool(text)
                    });
                }

                const mergedText = passResults.map(r => r.text || '').join('\n');
                passResults.push({
                    text: mergedText,
                    result: this.isValidStudentIdFromAccreditedSchool(mergedText)
                });

                const validResults = passResults.filter(r => r.result && r.result.valid);
                const validationResult = validResults.length
                    ? validResults.sort((a, b) => (b.result.confidence || 0) - (a.result.confidence || 0))[0].result
                    : { valid: false, confidence: 0 };

                const institutionGuess = this.extractInstitutionNameFromOcr(mergedText);
                this.studentDetectedSchoolGuess = institutionGuess.name;
                this.studentDetectedSchoolConfidence = institutionGuess.confidence || 0;

                this.studentIdValidationProgress = 100;

                if (validationResult.valid) {
                    this.isStudentIdValidated = true;
                    this.studentValidatedSchool = validationResult.school;
                    this.studentDetectedSchoolGuess = validationResult.school;
                    this.studentDetectedSchoolConfidence = validationResult.confidence || institutionGuess.confidence || 0;
                    this.paymentForm.applyStudentDiscount = true;
                    const confidenceText = Math.round((validationResult.confidence || 0) * 100);
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'success',
                        title: 'Student ID Verified!',
                        text: `Discount applied for ${validationResult.school} (${confidenceText}% confidence).`,
                        showConfirmButton: false,
                        timer: 3500
                    });
                } else {
                    const guessHint = this.studentDetectedSchoolGuess
                        ? ` OCR detected: ${this.studentDetectedSchoolGuess}.`
                        : '';
                    this.errors.studentProof = `School name could not be verified from OCR.${guessHint} Upload a clearer ID photo or request manual verification.`;
                    this.isStudentIdValidated = false;
                    this.paymentForm.applyStudentDiscount = false;
                    Swal.fire({
                        title: 'Verification Failed',
                        text: 'We could not confidently detect the school name. Please upload a clearer image (full ID, no glare) or request manual verification.',
                        icon: 'error',
                        allowOutsideClick: false // This prevents the main modal from closing.
                    });
                }
            } catch (err) {
                console.error('Student ID OCR Error:', err);
                this.errors.studentProof = 'Failed to scan image. Please upload a clearer one.';
                this.isStudentIdValidated = false;
            } finally {
                this.isValidatingStudentId = false;
                this.studentIdValidationProgress = 0;
            }
        },

        async requestManualVerification() {
            if (!this.paymentForm.studentIdFile || this.isRequestingManualVerification) {
                return;
            }

            this.isRequestingManualVerification = true;
            this.errors.studentProof = ''; // Clear previous OCR errors

            try {
                const formData = new FormData();
                formData.append('action', 'request_manual_verification');
                formData.append('student_id_proof', this.paymentForm.studentIdFile);
                formData.append('csrf_token', this.csrfToken);
                formData.append('detected_school_name', this.studentDetectedSchoolGuess || '');
                formData.append('detected_school_confidence', String(this.studentDetectedSchoolConfidence || 0));

                const response = await this.fetchApi('api.php', {
                    method: 'POST',
                    body: formData,
                });

                if (response.success) {
                    this.manualVerificationRequested = true;
                    this.paymentForm.applyStudentDiscount = false; // Ensure discount is off for now
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'info',
                        title: 'Request Sent!',
                        text: 'Your ID has been submitted for manual review. We will notify you upon approval.',
                        showConfirmButton: false,
                        timer: 4000
                    });
                } else {
                    this.errors.studentProof = response.error || 'Could not submit request. Please try again.';
                }
            } catch (err) {
                console.error('Manual Verification Request Error:', err);
                this.errors.studentProof = 'An error occurred. Please try again.';
            } finally {
                this.isRequestingManualVerification = false;
            }
        },

        updateBookingPackage(pkg) {
            this.booking.package = pkg.id;
            this.booking.price = this.getDiscountedPrice(pkg.price); // Apply discount immediately
        },
        calculateBmi() {
            let heightCm = 0;
            let weightKg = 0;

            if (this.bmiUnit === 'metric') {
                heightCm = parseFloat(this.bmiHeightCm);
                weightKg = parseFloat(this.bmiWeightKg);
            } else {
                const ft = parseFloat(this.bmiHeightFt) || 0;
                const inch = parseFloat(this.bmiHeightIn) || 0;
                const lbs = parseFloat(this.bmiWeightLbs) || 0;
                heightCm = (ft * 30.48) + (inch * 2.54);
                weightKg = lbs * 0.453592;
            }

            if (heightCm <= 0 || weightKg <= 0) {
                Swal.fire('Error', 'Please enter valid height and weight.', 'error');
                return;
            }

            const heightM = heightCm / 100;
            const bmi = weightKg / (heightM * heightM);

            let category = '';
            let suggestions = [];
            let color = 'text-white';

            if (bmi < 18.5) {
                category = 'Underweight';
                color = 'text-blue-400';
                suggestions = [
                    "Focus on building muscle mass with strength training 3-4 times a week.",
                    "Incorporate compound exercises like squats, deadlifts, and bench presses.",
                    "Ensure a calorie surplus with nutrient-dense foods, including plenty of protein."
                ];
            } else if (bmi >= 18.5 && bmi < 25) {
                category = 'Normal weight';
                color = 'text-green-400';
                suggestions = [
                    "Maintain a balanced routine with a mix of cardio and strength training (2-3 times each per week).",
                    "Focus on progressive overload to continue making strength gains.",
                    "Explore different classes like Yoga or HIIT to keep your routine exciting."
                ];
            } else if (bmi >= 25 && bmi < 30) {
                category = 'Overweight';
                color = 'text-yellow-400';
                suggestions = [
                    "Prioritize cardiovascular exercise (3-5 times a week) to promote fat loss.",
                    "Incorporate High-Intensity Interval Training (HIIT) to boost metabolism.",
                    "Combine with a balanced diet and a moderate calorie deficit."
                ];
            } else {
                category = 'Obese';
                color = 'text-red-400';
                suggestions = [
                    "Start with low-impact activities like swimming, cycling, or walking.",
                    "Focus on consistency and gradually increase duration and intensity.",
                    "Consult with a trainer to create a safe and effective workout plan.",
                    "Consider nutritional guidance to support your weight loss journey."
                ];
            }

            this.bmiResult = { value: bmi.toFixed(2), category, suggestions, color, height_cm: heightCm, weight_kg: weightKg };
        },
        async saveBmiResult() {
            // Strengthened guard clause to prevent the error and provide user feedback.
            if (!this.bmiResult || !this.bmiResult.value) {
                Swal.fire('No Result', 'Please calculate your BMI before saving.', 'info');
                return;
            }

            const form = new FormData();
            form.append('action', 'save_bmi');
            form.append('csrf_token', this.csrfToken);
            form.append('bmi_value', this.bmiResult.value);
            form.append('category', this.bmiResult.category);
            form.append('height_cm', this.bmiResult.height_cm);
            form.append('weight_kg', this.bmiResult.weight_kg);
            form.append('units', this.bmiUnit);

            try {                
                const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                if (data.success && data.entry) {
                    this.bmiHistory.unshift(data.entry);
                    Swal.fire('Saved!', 'Your BMI result has been saved to your history.', 'success');
                } else {
                    Swal.fire('Error', data.error || 'Failed to save result.', 'error');
                }
            } catch (err) {
                console.error(err);
                Swal.fire('Error', 'An error occurred while saving.', 'error');
            }
        },
        getBmiCategoryColor(category) {
            switch (category) {
                case 'Underweight': return 'text-blue-400';
                case 'Normal weight': return 'text-green-400';
                case 'Overweight': return 'text-yellow-400';
                case 'Obese': return 'text-red-400';
                default: return 'text-white';
            }
        },
        closePaymentModal() {
            this.showPaymentModal = false;
            this.paymentForm.cardNumber = '';
            this.paymentForm.expiry = '';
            this.paymentForm.cvc = '';
        },
        openGcashReferenceModal() {
            // Validate form fields before showing any modal
            if (!this.paymentForm.firstName || !this.paymentForm.lastName || !this.paymentForm.email || !this.paymentForm.phone) {
                Swal.fire('Incomplete Information', 'Please fill in all your details (First Name, Last Name, Email, Phone).', 'warning');
                return;
            }

            // Instead of showing the reference modal, show the confirmation modal
            this.showPaymentModal = false; // This will hide the checkout form
            this.showGcashReferenceModal = true;
        },
        closeGcashReferenceModal() {
            this.showGcashReferenceModal = false;
        },
        copyNumber(num) {
            navigator.clipboard.writeText(num).then(()=> {
                Swal.fire('Copied', `Copied: ${num}`, 'success');
            }).catch(()=> Swal.fire('Error', 'Copy failed', 'error'));
        },
        maskName(full) {
            const parts = (full || '').split(' ').filter(Boolean);
            if (parts.length === 0) return '';
            return parts.map(p => p.charAt(0) + p.slice(1).replace(/./g, '*')).join(' ');
        },
        maskEmail(email) {
            const at = (email || '').indexOf('@');
            if (at === -1) return email;
            const user = email.slice(0, at);
            const domain = email.slice(at + 1);
            return user.charAt(0) + '***@' + domain;
        },
        maskPhone(phone) {
            const digits = (phone || '').replace(/\D/g, '');
            if (digits.length <= 6) return phone;
            return digits.slice(0, 4) + ' **** ' + digits.slice(-3);
        },
        // NEW: Masking function for GCash Name
        maskGcashName(name) {
            if (!name || name.length <= 4) return name;
            const firstTwo = name.substring(0, 2);
            const lastTwo = name.substring(name.length - 2);
            return `${firstTwo}***${lastTwo}`;
        },
        backToDashboard() {
            this.showPaymentSuccessModal = false;
            this.setView('dashboard'); // Go to the dashboard view
        },

       async markWorkoutAsCompleted(workoutId) {
    try {
        const form = new FormData();
        form.append('action', 'update_workout_status');
        form.append('csrf_token', this.csrfToken);
        form.append('workout_id', workoutId);
        form.append('status', 'completed');

        const data = await this.fetchApi('api.php', { method: 'POST', body: form });

        if (data.success) {
            const targetWorkoutId = Number(workoutId);
            const index = this.workouts.findIndex(w => Number(w.id) === targetWorkoutId);
            if (index > -1) {
                this.workouts[index].status = 'completed';
            }

            await this.loadWorkouts(true);
            this.updateDashboardStats();
            if (typeof data.streak === 'number' && data.streak > this.dashboardStats.streak) {
                this.dashboardStats.streak = data.streak;
            }
            
            Swal.fire('Goal Achieved!', 'Your workout is complete and stats updated.', 'success');
        } else {
            Swal.fire('Error', data.error || 'Failed to update workout.', 'error');
        }
    } catch (err) {
        console.error(err);
        Swal.fire('Error', 'An error occurred while updating the workout.', 'error');
    }
},
        openBookingConfirmation() {
            // Validate booking details first
            if (!this.booking.service_type || !this.booking.trainer_id || !this.booking.date || !this.booking.time) {
                Swal.fire('Incomplete Information', 'Please select a service, trainer, date, and time.', 'warning');
                return;
            }
            // Now check for user details from the profile
            if (!this.profile.firstName || !this.profile.lastName || !this.profile.email || !this.profile.phone) {
                // If user details are missing in the profile, show the checkout form to collect them.
                // Also pre-fill the booking form with whatever profile data is available
                this.booking.firstName = this.profile.firstName || '';
                this.booking.lastName = this.profile.lastName || '';
                this.booking.email = this.profile.email || '';
                this.booking.phone = this.profile.phone || '';
                this.showBookingCheckoutForm = true;
            } else {
                // If all profile details are present, ensure booking object is updated and proceed to confirmation.
                this.booking.firstName = this.profile.firstName;
                this.booking.lastName = this.profile.lastName;
                this.booking.email = this.profile.email;
                this.booking.phone = this.profile.phone;
                this.showBookingConfirmModal = true;
            }
        },

        async saveBookingDetailsAndContinue() {
            // Validate the checkout form
            if (!this.booking.firstName || !this.booking.lastName || !this.booking.email || !this.booking.phone) {
                Swal.fire('Incomplete Information', 'Please fill in all your details.', 'warning');
                return;
            }

            this.isSavingProfile = true; // Use existing loading state for consistency

            try {
                const form = new FormData();
                form.append('action', 'update_profile'); // Use the existing profile update action
                form.append('csrf_token', this.csrfToken);
                // Combine first and last name for the 'fullName' field the backend expects
                form.append('fullName', `${this.booking.firstName} ${this.booking.lastName}`);
                form.append('phone', this.booking.phone);
                // We don't update email here as it's a primary identifier, but we send the booking email.
                // The backend `update_profile` should handle what it can update.
                
                const data = await this.fetchApi('api.php', { method: 'POST', body: form });

                if (data.success) {
                    // Update local profile to match
                    this.profile.firstName = this.booking.firstName;
                    this.profile.lastName = this.booking.lastName;
                    this.profile.fullName = `${this.booking.firstName} ${this.booking.lastName}`;
                    this.profile.phone = this.booking.phone;
                    this.profile.email = this.booking.email; // Assuming email is consistent

                    // Close checkout form and open confirmation modal
                    this.showBookingCheckoutForm = false;
                    this.showBookingConfirmModal = true;
                    
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'success',
                        title: 'Information Saved',
                        showConfirmButton: false,
                        timer: 3000
                    });

                } else {
                    Swal.fire('Error', data.error || 'Failed to save your details. Please try again.', 'error');
                }
            } catch (err) {
                console.error(err);
                Swal.fire('Error', 'An error occurred while saving your details.', 'error');
            } finally {
                this.isSavingProfile = false; // Stop loading
            }
        },

        async cancelWorkout(workoutId) {
            const result = await Swal.fire({
                title: 'Are you sure?',
                text: "You won't be able to revert this!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#3085d6',
                confirmButtonText: 'Yes, cancel it!'
            });

            if (result.isConfirmed) {
                try {
                    const form = new FormData();
                    form.append('action', 'cancel_workout');
                    form.append('csrf_token', this.csrfToken);
                    form.append('workout_id', workoutId);
                    const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                    if (data.success) {
                        const targetWorkoutId = Number(workoutId);
                        this.workouts = this.workouts.filter(w => Number(w.id) !== targetWorkoutId);
                        await this.loadWorkouts(true);
                        this.updateDashboardStats();
                        Swal.fire('Cancelled!', 'Your workout has been cancelled.', 'success');
                    } else { Swal.fire('Error', data.error || 'Failed to cancel workout.', 'error'); }
                } catch (err) { Swal.fire('Error', 'An error occurred.', 'error'); }
            }
        },

        async loadWorkoutProgressHistory() {
            if (this.isLoadingProgressHistory) return;
            this.isLoadingProgressHistory = true;
            try {
                const data = await this.fetchApi('api.php?action=get_workout_progress_clears');
                this.progressClearHistory = Array.isArray(data.clears) ? data.clears : [];
                this.lastProgressClear = this.progressClearHistory.length > 0 ? this.progressClearHistory[0] : this.lastProgressClear;
            } catch (error) {
                console.error('Failed to load workout progress history:', error);
            } finally {
                this.isLoadingProgressHistory = false;
            }
        },

        async clearWorkoutProgress() {
            const result = await Swal.fire({
                title: 'Clear Progress?',
                text: 'This will reset completed workouts back to scheduled and start tracking from zero.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#ea580c',
                cancelButtonColor: '#6b7280',
                confirmButtonText: 'Yes, clear progress'
            });

            if (!result.isConfirmed) return;

            try {
                const form = new FormData();
                form.append('action', 'clear_workout_progress');
                form.append('csrf_token', this.csrfToken);

                const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                if (data.success) {
                    await this.loadWorkouts(true);
                    this.updateDashboardStats();
                    this.lastProgressClear = {
                        completed_count: Number(data.completed_count || 0),
                        streak_before: Number(data.streak_before || 0),
                        cleared_at: data.cleared_at || new Date().toISOString()
                    };
                    await this.loadWorkoutProgressHistory();
                    Swal.fire('Progress Cleared', `Reset ${this.lastProgressClear.completed_count} completed workout(s). Previous streak: ${this.lastProgressClear.streak_before}.`, 'success');
                } else {
                    Swal.fire('Error', data.error || 'Failed to clear progress.', 'error');
                }
            } catch (error) {
                console.error('Clear progress failed:', error);
                Swal.fire('Error', 'An error occurred while clearing progress.', 'error');
            }
        },

        toDateISO(dateValue) {
            const date = dateValue instanceof Date ? dateValue : new Date(dateValue);
            if (Number.isNaN(date.getTime())) return null;
            return date.toISOString().slice(0, 10);
        },

        getWorkoutIdsForDate(dateISO) {
            if (!dateISO) return [];
            const ids = this.getWorkoutsForDay(dateISO).map(w => Number(w.id)).filter(Number.isFinite);
            return [...new Set(ids)];
        },

        getWorkoutIdsForWeek(baseDate = null) {
            const anchor = baseDate ? new Date(baseDate) : new Date(this.currentDate);
            if (Number.isNaN(anchor.getTime())) return [];
            const start = new Date(anchor);
            start.setDate(anchor.getDate() - anchor.getDay());

            const ids = [];
            for (let i = 0; i < 7; i++) {
                const day = new Date(start);
                day.setDate(start.getDate() + i);
                const dateISO = this.toDateISO(day);
                if (dateISO) ids.push(...this.getWorkoutIdsForDate(dateISO));
            }
            return [...new Set(ids)];
        },

        getWorkoutIdsForMonth(baseDate = null) {
            const anchor = baseDate ? new Date(baseDate) : new Date(this.currentDate);
            if (Number.isNaN(anchor.getTime())) return [];
            const year = anchor.getFullYear();
            const month = anchor.getMonth();
            const daysInMonth = new Date(year, month + 1, 0).getDate();

            const ids = [];
            for (let dayNum = 1; dayNum <= daysInMonth; dayNum++) {
                const dateISO = this.toDateISO(new Date(year, month, dayNum));
                if (dateISO) ids.push(...this.getWorkoutIdsForDate(dateISO));
            }
            return [...new Set(ids)];
        },

        async clearWorkoutsByScope(scope, dateISO = null) {
            let workoutIds = [];
            let label = 'selected scope';

            if (scope === 'day') {
                workoutIds = this.getWorkoutIdsForDate(dateISO || this.toDateISO(this.currentDate));
                label = 'day';
            } else if (scope === 'week') {
                workoutIds = this.getWorkoutIdsForWeek(this.currentDate);
                label = 'week';
            } else if (scope === 'month') {
                workoutIds = this.getWorkoutIdsForMonth(this.currentDate);
                label = 'month';
            } else if (scope === 'all') {
                workoutIds = [...new Set((this.workouts || []).map(w => Number(w.id)).filter(Number.isFinite))];
                label = 'calendar';
            }

            if (workoutIds.length === 0) {
                Swal.fire('Nothing to clear', `No workouts found for this ${label}.`, 'info');
                return;
            }

            const result = await Swal.fire({
                title: `Clear ${label}?`,
                text: `This will permanently remove ${workoutIds.length} workout(s).`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#6b7280',
                confirmButtonText: 'Yes, clear'
            });

            if (!result.isConfirmed) return;

            try {
                const form = new FormData();
                form.append('action', 'clear_workouts_bulk');
                form.append('csrf_token', this.csrfToken);
                form.append('workout_ids', JSON.stringify(workoutIds));

                const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                if (data.success) {
                    await this.loadWorkouts(true);
                    this.updateDashboardStats();
                    Swal.fire('Cleared', `${Number(data.deleted_count || 0)} workout(s) removed.`, 'success');
                } else {
                    Swal.fire('Error', data.error || 'Failed to clear workouts.', 'error');
                }
            } catch (error) {
                console.error('Clear workouts failed:', error);
                Swal.fire('Error', 'An error occurred while clearing workouts.', 'error');
            }
        },

        openGoalConfirmModal(workout) {
            if (!workout || !workout.id) return;
            this.workoutToComplete = workout;
            this.showGoalConfirmModal = true;
        },
        confirmGoalAchieved() {
            if (this.workoutToComplete && this.workoutToComplete.id) {
                this.markWorkoutAsCompleted(this.workoutToComplete.id); // This is now an async call
            }
            this.showGoalConfirmModal = false;
            this.workoutToComplete = {};
        },

        // NEW: Function to get trainer name by ID
        getTrainerName(trainerId) {
            const trainer = this.trainers.find(t => t.id == trainerId);
            return trainer ? trainer.name : 'Unknown Trainer';
        },

        // FIXED: Renamed from loadAdminNotifications to loadNotifications for clarity
        async loadNotifications() {
            try {
                const data = await this.fetchApi('api.php?action=get_notifications'); // This now correctly calls the customer endpoint
                if (data.notifications) {
                    this.notifications = data.notifications.map(n => ({
                        id: n.id,
                        type: n.type,
                        message: n.message,
                        data: n.data ? (typeof n.data === 'string' ? JSON.parse(n.data) : n.data) : null,
                        icon: n.icon || 'notifications',
                        read: !!parseInt(n.is_read),
                        category: n.category || 'General',
                        time: n.created_at
                    }));
                    this.unreadNotificationsCount = this.notifications.filter(n => !n.read).length;
                }
            } catch (err) {
                    this.playNotificationSound();
                console.error("Error loading notifications:", err);
                // The fetchApi function now handles showing the Swal error, so we just log it.
            }
        },

        filterAdminNotifications() {
            let filtered = this.adminNotifications;

            // Apply search filter
            if (this.notificationSearch) {
                const query = this.notificationSearch.toLowerCase();
                filtered = filtered.filter(n =>
                    n.message.toLowerCase().includes(query) ||
                    n.type.toLowerCase().includes(query) ||
                    (n.data && JSON.stringify(n.data).toLowerCase().includes(query))
                );
            }

            // Apply category filter
            if (this.activeNotificationFilter !== 'All') {
                filtered = filtered.filter(n => n.category === this.activeNotificationFilter);
            }

            this.filteredAdminNotifications = filtered;
        },

        async submitBooking() {
            if (this.isSubmittingPayment) return;

            // Basic validation
            if (!this.booking.trainer_id || !this.booking.date || !this.booking.time || !this.booking.package || !this.booking.price) {
                Swal.fire('Incomplete Information', 'Please ensure all booking details are selected.', 'warning');
                return;
            }
            if (!this.booking.gcash_name || !this.booking.gcash_reference) {
                Swal.fire('Missing GCash Details', 'Please enter your GCash account name and reference number.', 'warning');
                return;
            }

            this.isSubmittingPayment = true;

            try {
                // FIX: Pre-fill user details from the profile before sending.
                // This ensures that even if the user doesn't edit them, they are included in the request.
                this.booking.firstName = this.profile.firstName;
                this.booking.lastName = this.profile.lastName;
                this.booking.email = this.profile.email;
                this.booking.phone = this.profile.phone;

                const form = new FormData();
                form.append('action', 'create_booking_payment'); // This action will handle both booking and payment
                form.append('csrf_token', this.csrfToken);
                form.append('trainer_id', this.booking.trainer_id);
                form.append('date', this.booking.date);
                form.append('time', this.booking.time);
                form.append('notes', this.booking.notes);
                form.append('package_id', this.booking.package);
                form.append('amount', this.booking.price);
                form.append('gcash_name', this.booking.gcash_name);
                form.append('gcash_reference', this.booking.gcash_reference);
                if (this.paymentForm.proofOfPaymentFile) form.append('proof_of_payment', this.paymentForm.proofOfPaymentFile);
                form.append('service_type', this.booking.service_type);

                // User details from profile (or pre-filled booking form)
                form.append('first_name', this.booking.firstName);
                form.append('last_name', this.booking.lastName);
                form.append('email', this.booking.email);
                form.append('phone', this.booking.phone);

                const response = await fetch('api.php', { method: 'POST', body: form });
                
                if (!response.ok) {
                    const errorData = await response.json().catch(() => ({ error: "The server returned an invalid or non-JSON response." }));
                    const errorMessage = errorData?.error || `The server responded with an error (Status: ${response.status}). Please try again.`;
                    // --- NEW: Check for specific reference number error ---
                    if (errorMessage.includes('reference number has already been used')) {
                        this.booking.errors.payment_reference = errorMessage; // Set error for the booking modal
                        this.showBookingConfirmModal = false; // Close confirmation modal
                        throw new Error('SKIP_SWAL'); // Special error to prevent generic Swal alert
                    }
                    throw new Error(errorMessage);
                }

                const data = await response.json();

                if (data.success) {
                    Swal.fire('Booking Submitted!', 'Your booking request has been sent and payment details recorded. Please wait for trainer confirmation.', 'success');
                    this.showBookingConfirmModal = false;
                    this.showBookingModal = false; // Close the initial booking modal if it's still open
                    this.loadDashboardData(); // Refresh dashboard to show pending booking
                    // Reset booking form
                    this.booking = {
                        service_type: 'Coaching Session',
                        trainer_id: '',
                        date: '',
                        time: '',
                        notes: '',
                        package: 'single',
                        price: 150,
                        firstName: this.profile.firstName || '',
                        lastName: this.profile.lastName || '',
                        email: this.profile.email || '',
                        phone: this.profile.phone || '',
                        gcash_name: '',
                        gcash_reference: ''
                    };
                } else {
                    Swal.fire('Booking Error', data.error || 'Failed to submit booking.', 'error');
                }
            } catch (err) {
                console.error('Booking submission error:', err);
                if (err.message !== 'SKIP_SWAL') {
                Swal.fire('Booking Error', err.message || 'An unexpected error occurred during booking.', 'error');
                }
            } finally {
                this.isSubmittingPayment = false;
            }
        },

        async addWorkout() {
            if (!this.newWorkout.title.trim() || !this.newWorkout.date || !this.newWorkout.time) {
                Swal.fire('Incomplete', 'Please fill all required fields.', 'warning');
                return;
            }

            const form = new FormData();
            form.append('action', 'add_workout');
            form.append('csrf_token', this.csrfToken);
            form.append('title', this.newWorkout.title);
            form.append('date', this.newWorkout.date);
            form.append('time', this.newWorkout.time);
            form.append('type', this.newWorkout.type);
            form.append('recurring', this.newWorkout.recurrence);

            try {
                const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                if (data.success && data.workout) {
                    this.workouts.push(data.workout);
                    this.showAddWorkoutModal = false;
                    this.newWorkout.title = '';
                    this.newWorkout.time = '09:00';
                    this.newWorkout.type = 'Cardio';
                    this.newWorkout.recurrence = 'none';
                    await this.loadWorkouts(true);
                    this.updateDashboardStats(); // Recalculate stats
                    Swal.fire('Success', 'Workout added to your schedule!', 'success');
                } else {
                    Swal.fire('Error', data.error || 'Failed to add workout.', 'error');
                }
            } catch (err) { Swal.fire('Error', 'An error occurred.', 'error'); }
        },
        openGoalConfirmModal(workout) {
            if (!workout || !workout.id) return;
            this.workoutToComplete = workout;
            this.showGoalConfirmModal = true;
        },
        confirmGoalAchieved() {
            if (this.workoutToComplete && this.workoutToComplete.id) {
                this.markWorkoutAsCompleted(this.workoutToComplete.id); // Correctly call the async function
            }
            this.showGoalConfirmModal = false;
            this.workoutToComplete = {};
        },

        async postFeed() {
            const content = (this.newFeedPost || '').trim();
            if (!content && !this.selectedImageFile && !this.linkUrl.trim()) {
                Swal.fire('Error', 'Please add text, an image, or a link to post.', 'error');
                return;
            }

            try {
                const form = new FormData();
                form.append('action', 'post_feed');
                form.append('csrf_token', this.csrfToken);
                form.append('content', content);
                if (this.linkUrl && this.linkUrl.trim()) form.append('link', this.linkUrl.trim());
                if (this.selectedImageFile) form.append('image_file', this.selectedImageFile);
                form.append('visibility', this.newPostVisibility); // <-- ADDED: Send visibility to backend

                const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                if (data.success && data.post) {
                    const p = data.post;
                    this.feedPosts.unshift({
                        id: p.id,
                        author_name: p.author_name,
                        author_id: p.author_id || this.currentUserId,
                        author_avatar: p.author_avatar || this.profile.avatar,
                        content: p.content,
                        visibility: p.visibility, // <-- ADDED: Ensure new post object has visibility
                        image: p.image || null,
                        created_at: p.created_at,
                        timeAgo: this.formatLastSeen(p.created_at),
                        like_count: 0,
                        is_liked_by_user: false,
                        liked: false,
                        comments: [],
                        showComments: false,
                        newComment: ''
                    });
                    this.newFeedPost = '';
                    this.selectedImageFile = null;
                    this.selectedImagePreview = '';
                    this.linkUrl = '';
                    this.showLinkInput = false;
                    Swal.fire('Posted', 'Your post has been shared.', 'success');
                } else {
                    Swal.fire('Error', data.error || 'Failed to post', 'error');
                }
            } catch (err) {
                console.error(err);
                Swal.fire('Error', 'Failed to post.', 'error');
            } finally {
                this.isSavingProfile = false; // Stop loading
            }
        },
        async deletePost(postId) {
            const result = await Swal.fire({
                title: 'Are you sure?',
                text: "You won't be able to revert this!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#3085d6',
                confirmButtonText: 'Yes, delete it!',
                background: '#1f2937',
                color: '#e5e7eb'
            });

            if (result.isConfirmed) {
                try {
                    const form = new FormData();
                    form.append('action', 'delete_feed_post');
                    form.append('csrf_token', this.csrfToken);
                    form.append('post_id', postId);

                    const data = await this.fetchApi('api.php', { method: 'POST', body: form });

                    if (data.success) {
                        // Remove from both feed and profile posts arrays
                        this.feedPosts = this.feedPosts.filter(p => p.id !== postId);
                        this.profile.posts = this.profile.posts.filter(p => p.id !== postId);
                        this.profile.postsCount--; // Decrement post count
                        Swal.fire('Deleted!', 'Your post has been removed.', 'success');
                    } else {
                        Swal.fire('Error', data.error || 'Failed to delete post.', 'error');
                    }
                } catch (err) {
                    Swal.fire('Error', 'An error occurred while deleting the post.', 'error');
                }
            }
        },
        async loadPotentialBuddies() {
            try {
                const data = await this.fetchApi(`api.php?action=get_potential_buddies`);
                if (data.users) {
                    this.potentialBuddies = data.users;
                    this.buddySearchResults = data.users; // Initially show all
                }
            } catch (err) {
                console.error("Potential buddies load failed:", err);
            }
        },
        searchUsers() {
            const query = this.buddySearchQuery.toLowerCase();
            if (!query) {
                this.buddySearchResults = this.potentialBuddies;
                return;
            }
            this.buddySearchResults = this.potentialBuddies.filter(u => 
                u.fullname.toLowerCase().includes(query) || 
                (u.email && u.email.toLowerCase().includes(query))
            );
        },
        async manageBuddy(otherUserId, buddyAction) {
            const form = new FormData();
            form.append('action', 'manage_buddy');
            form.append('csrf_token', this.csrfToken);
            form.append('other_user_id', otherUserId);
            form.append('buddy_action', buddyAction);

            const data = await this.fetchApi('api.php', { method: 'POST', body: form });
            if (data.success) {
                Swal.fire('Success', `Buddy request ${data.status}.`, 'success');
                // Refresh both lists
                await this.loadChatUsers(); 
                await this.loadPotentialBuddies();
            } else Swal.fire('Error', data.error || 'Action failed.', 'error');
        },
        async adminDeletePost(post) {
            const result = await Swal.fire({
                title: 'Admin Action: Delete Post?',
                text: "This will permanently delete the user's post. This action cannot be undone.",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#3085d6',
                confirmButtonText: 'Yes, delete it!'
            });

            if (result.isConfirmed) {
                const form = new FormData();
                form.append('action', 'admin_delete_feed_post');
                form.append('csrf_token', this.csrfToken);
                form.append('post_id', post.id);

                const data = await this.fetchApi('api.php', { method: 'POST', body: form });

                if (data.success) {
                    this.feedPosts = this.feedPosts.filter(p => p.id !== post.id);
                    Swal.fire('Deleted!', 'The post has been removed.', 'success');
                } else {
                    Swal.fire('Error', data.error || 'Failed to delete post.', 'error');
                }
            }
        },
        async adminEditPost(post) {
            const { value: newContent } = await Swal.fire({
                title: 'Admin Action: Edit Post',
                input: 'textarea',
                inputValue: post.content,
                inputPlaceholder: 'Enter the new post content...',
                showCancelButton: true,
                confirmButtonText: 'Save Changes'
            });

            if (newContent !== undefined && newContent !== post.content) {
                const form = new FormData();
                form.append('action', 'admin_edit_feed_post');
                form.append('csrf_token', this.csrfToken);
                form.append('post_id', post.id);
                form.append('content', newContent);

                const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                if (data.success) post.content = data.content;
            }
        },
        async loadFeedPosts() {
            // NEW: Prevent loading if already loading or if all posts are loaded
            if (this.isLoadingFeed || this.noMorePosts) return;

            this.isLoadingFeed = true;
            try {
                // NEW: Use feedPosts.length as the offset to get the next page
                const offset = this.feedPosts.length;
                const data = await this.fetchApi(`api.php?action=get_feed_posts&offset=${offset}&limit=10`);

                if (data.feed_posts && data.feed_posts.length > 0) {
                    const newPosts = data.feed_posts.map(p => ({
                        id: p.id,
                        author_name: p.author_name,
                        author_id: p.author_id,
                        author_avatar: p.author_avatar || 'https://via.placeholder.com/40',
                        content: p.content,
                        visibility: p.visibility,
                        image: p.image || null,
                        created_at: p.created_at,
                        timeAgo: this.formatLastSeen(p.created_at),
                        like_count: p.like_count || 0,
                        is_liked_by_user: !!p.is_liked_by_user,
                        comments: [], showComments: false, newComment: ''
                    }));
                    this.feedPosts.push(...newPosts);
                } else {
                    // NEW: If no posts are returned, we've reached the end
                    this.noMorePosts = true;
                }
            } catch (err) {
                console.error("Failed to load feed posts", err);
            } finally {
                this.isLoadingFeed = false;
            }
        },
        async sendMessage() {
            if (!this.newMessageText.trim() || !this.selectedChatUser) return;
            try {
                const form = new FormData();
                form.append('action', 'send_message');
                form.append('csrf_token', this.csrfToken);
                form.append('to_user_id', this.selectedChatUser.id);
                form.append('message', this.newMessageText.trim());
                const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                if (data.success && data.message) {
                    const msg = data.message;
                    const otherId = (msg.from_user_id == this.currentUserId) ? msg.to_user_id : msg.from_user_id;
                    if (!this.chatMessages[otherId]) this.chatMessages[otherId] = [];
                    this.chatMessages[otherId].push(msg);
                    this.lastMessageId = Math.max(this.lastMessageId, msg.id);
                    this.bumpChatUserOnNewMessage(otherId, msg.message, msg.created_at);
                    this.newMessageText = '';
                    this.$nextTick(() => {
                        const container = this.$refs.chatMessages;
                        if (container) container.scrollTop = container.scrollHeight;
                    });
                } else {
                    Swal.fire('Error', data.error || 'Failed to send message', 'error');
                }
            } catch (err) {
                console.error(err);
                Swal.fire('Error', 'Failed to send message.', 'error');
            }
        },
        async saveProfileChanges() {
            if (!this.profile.fullName.trim()) {
                Swal.fire('Error', 'Full name is required.', 'error');
                return;
            }
            this.isSavingProfile = true; // Start loading

            try {
                const form = new FormData();
                form.append('action', 'update_profile');
                form.append('csrf_token', this.csrfToken);
                form.append('fullName', this.profile.fullName);
                form.append('age', this.profile.age || '');
                form.append('gender', this.profile.gender || '');
            form.append('fitnessGoals', (this.profile.tags && this.profile.tags.join(', ')) || '');
                form.append('monthly_workout_goal', this.profile.monthlyWorkoutGoal || 20);
                form.append('phone', this.profile.phone || '');
                // Avoid sending large data URIs to the server (DB 'picture' column may be too small)
                const picValue = this.profile.avatar || '';
                if (picValue.startsWith && picValue.startsWith('data:')) {
                    // Client is using a data URL preview. Skip sending it here — upload should be handled separately.
                    form.append('picture', '');
                } else {
                    form.append('picture', picValue);
                }
                const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                if (data.success) {
                    this.isEditingProfile = false;
                    Swal.fire('Saved', 'Profile updated successfully', 'success');

                    // --- SMART BANNER LOGIC: On Profile Save ---
                    const isProfileNowComplete = this.profile.age && this.profile.gender && this.profile.tags.length > 0;
                    if (isProfileNowComplete) {
                        // If the profile is now complete, the banner will be hidden anyway, so we don't need the dismissal flag.
                        localStorage.removeItem('profileCompletionBannerDismissed');
                    } else {
                        // If the profile is now INCOMPLETE, we must remove the dismissal flag to force the banner to reappear.
                        localStorage.removeItem('profileCompletionBannerDismissed');
                    }

                    await this.loadDashboardData(); // Refresh essential data
                } else {
                    Swal.fire('Error', data.error || 'Failed to save profile', 'error');
                }
            } catch (err) {
                console.error(err);
                Swal.fire('Error', 'Failed to save profile', 'error');
            } finally {
                this.isSavingProfile = false; // Stop loading
            }
        },
        
        // Typing indicator logic
        userTyping() {
            // Throttle the event to prevent spamming the server
            if (Date.now() - this.lastTypingEventTime < 2000) return;

            if (this.selectedChatUser) {
                this.lastTypingEventTime = Date.now();
                const form = new FormData();
                form.append('action', 'user_typing');
                form.append('csrf_token', this.csrfToken);
                form.append('to_user_id', this.selectedChatUser.id); // No need to await this
                fetch('api.php', { method: 'POST', body: form });
            }
        },

        handleTypingIndicator(isTyping) {
            this.isTyping = isTyping;
            if (this.typingTimer) clearTimeout(this.typingTimer);
            // Hide indicator after 3 seconds of inactivity
            this.typingTimer = setTimeout(() => { this.isTyping = false; }, 3000);
        },

        async markAllAdminNotificationsRead() {
            const result = await Swal.fire({
                title: 'Mark all as read?',
                text: "This will mark all your notifications as read.",
                icon: 'info',
                showCancelButton: true,
                confirmButtonColor: '#f97316',
                cancelButtonColor: '#6b7280',
                confirmButtonText: 'Yes, mark all read!'
            });

            if (result.isConfirmed) {
                try {
                    const form = new FormData();
                    form.append('action', 'mark_all_read');
                    form.append('csrf_token', this.csrfToken);
                    const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                    if (data.success) {
                        this.adminNotifications.forEach(n => n.is_read = 1);
                        this.filterAdminNotifications(); // Re-apply filters to update UI
                        Swal.fire('Success', 'All notifications marked as read.', 'success');
                    } else {
                        Swal.fire('Error', data.error || 'Failed to mark all notifications as read.', 'error');
                    }
                } catch (err) {
                    console.error(err);
                    Swal.fire('Error', 'An error occurred while marking all notifications as read.', 'error');
                }
            }
        },
        async toggleAdminNotificationRead(notification) {
            try {
                const newStatus = notification.is_read ? 0 : 1; // Toggle status
                const form = new FormData();
                form.append('action', 'mark_notification_read');
                form.append('csrf_token', this.csrfToken);
                form.append('id', notification.id);
                form.append('is_read', newStatus);

                const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                if (data.success) {
                    notification.is_read = newStatus; // Update local state
                    this.filterAdminNotifications(); // Re-apply filters to update UI
                    // Optionally show a toast notification
                    // Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Notification status updated!', showConfirmButton: false, timer: 1500 });
                } else {
                    Swal.fire('Error', data.error || 'Failed to update notification status.', 'error');
                }
            } catch (err) {
                console.error(err);
                Swal.fire('Error', 'An error occurred while updating notification status.', 'error');
            }
        },
        async clearAllNotifications() {
            const result = await Swal.fire({
                title: 'Clear all notifications?',
                text: "This action cannot be undone.",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#6b7280',
                confirmButtonText: 'Yes, clear all!'
            });

            if (result.isConfirmed) {
                try {
                    const form = new FormData();
                    form.append('action', 'clear_notifications');
                    form.append('csrf_token', this.csrfToken);
                    const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                    if (data.success) {
                        this.adminNotifications = [];
                        this.filteredAdminNotifications = [];
                        Swal.fire('Success', 'All notifications cleared.', 'success');
                    } else {
                        Swal.fire('Error', data.error || 'Failed to clear notifications.', 'error');
                    }
                } catch (err) {
                    console.error(err);
                    Swal.fire('Error', 'An error occurred while clearing notifications.', 'error');
                }
            }
        },

        openAdminNotificationDetailModal(notification) {
            this.selectedNotification = notification;
            this.showNotificationDetailModal = true;
            if (notification.is_read === 0) {
                this.toggleAdminNotificationRead(notification); // Mark as read when opened
            }
        },

        async sendBroadcastNotification() {
            if (!this.broadcastMessage.trim()) {
                Swal.fire('Error', 'Broadcast message cannot be empty.', 'error');
                return;
            }

            try {
                const form = new FormData();
                form.append('action', 'broadcast_notification');
                form.append('csrf_token', this.csrfToken);
                form.append('message', this.broadcastMessage);
                form.append('icon', this.broadcastIcon);
                form.append('category', this.broadcastCategory);

                const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                if (data.success) {
                    Swal.fire('Success', data.message || 'Broadcast sent successfully!', 'success');
                    this.showBroadcastModal = false;
                    this.broadcastMessage = '';
                    this.broadcastIcon = 'campaign';
                    this.broadcastCategory = 'System Alerts';
                } else {
                    Swal.fire('Error', data.error || 'Failed to send broadcast.', 'error');
                }
            } catch (err) {
                console.error(err);
                Swal.fire('Error', 'An error occurred while sending broadcast.', 'error');
            }
        },

        /* Manual confirm flow for payments that use a reference (used by some flows) */
        async confirmPayment() {
            if (!this.paymentReference.trim()) {
                Swal.fire('Error', 'Please enter a reference number.', 'error');
                return;
            }
            try {
                const form = new FormData();
                form.append('action', 'purchase_membership');
                form.append('csrf_token', this.csrfToken);
                form.append('plan', this.selectedGymFeeTier || 'Membership');
                const amt = parseFloat((this.selectedGymFeePrice || '').replace(/[^\d.]/g, '')) || 0;
                form.append('amount', amt);
                form.append('first_name', (this.profile.fullName||'').split(' ')[0] || '');
                form.append('last_name', (this.profile.fullName||'').split(' ').slice(1).join(' ') || '');
                form.append('email', this.profile.email || '');
                form.append('payment_method', 'Manual:' + this.paymentReference);
                const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                if (data.success) {
                    this.showPaymentModal = false;
                    this.paymentReference = '';
                    Swal.fire('Success', 'Membership purchased.', 'success');
                    await this.loadDashboardData();
                } else {
                    Swal.fire('Error', data.error || 'Payment failed', 'error');
                }
            } catch (err) {
                console.error(err);
                Swal.fire('Error', 'Payment request failed', 'error');
            }
        },

        /* ---------- Chat & UI helpers ---------- */
        filterChatUsers() {
            const q = (this.chatSearchQuery || '').trim().toLowerCase();
            if (!q) this.filteredChatUsers = this.chatUsers;
            else this.filteredChatUsers = this.chatUsers.filter(u => (u.name||'').toLowerCase().includes(q) || (u.username||'').toLowerCase().includes(q));
        },
        // Render the list of chat users (e.g., in a sidebar or user panel)
        renderChatUsers(users) {
          const chatUsersList = document.getElementById('chat-users-list'); // Replace with your actual element ID
          if (!chatUsersList) {
            console.warn('Chat users list element not found');
            return;
          }
          chatUsersList.innerHTML = ''; // Clear existing content
          users.forEach(user => {
            const userItem = document.createElement('div');
            userItem.className = 'chat-user-item p-3 rounded-lg cursor-pointer transition-colors hover:bg-gray-100/50 dark:hover:bg-gray-800/50';
            userItem.innerHTML = `
      <div class="flex items-center gap-4">
        <img src="${escapeHtml(user.picture || 'img/logo.png')}" alt="${escapeHtml(user.fullname)}" class="w-12 h-12 rounded-full object-cover">
        <div>
          <p class="font-semibold truncate">${escapeHtml(user.fullname || 'Unknown User')} 
            <span class="text-xs font-medium px-2 py-0.5 rounded-full ${user.role === 'trainer' ? 'bg-blue-500/20 text-blue-400' : 'bg-green-500/20 text-green-400'}">
              ${escapeHtml(user.role === 'trainer' ? 'Trainer' : 'Customer')}
            </span>
          </p>
          <p class="text-sm text-gray-500 truncate">${user.last_message || 'No messages yet'}</p>
        </div>
      </div>
    `;
            userItem.addEventListener('click', () => {
              // Load chat for this user (you may need to implement loadChatForUser)
              activeChatUserId = user.id;
              selectChatUser(user.id); // FIX: Use the correct function name
            });
            chatUsersList.appendChild(userItem);
          });
        },
async selectChatUser(user) {
            if (!user || !user.id) return;

            const selected = this.chatUsers.find(u => parseInt(u.id, 10) === parseInt(user.id, 10)) || user;
            this.selectedChatUser = selected;
            this.selectedChatUser.avatar = this.resolveAvatarPath(
                selected.avatar || selected.picture,
                selected.role === 'admin'
                    ? 'img/logo.png'
                    : ('https://ui-avatars.com/api/?name=' + encodeURIComponent(selected.name || selected.fullname || 'User') + '&background=f97316&color=fff')
            );
            this.userDropdownOpen = null;
            this.chatMoreDropdownOpen = false;
            this.newMessageText = '';
            
            // Watch for typing in the new chat window
            this.$watch('newMessageText', () => {
                this.userTyping();
            });

            // Mark messages as read when opening a chat
            const form = new FormData();
            form.append('action', 'mark_chat_read');
            form.append('csrf_token', this.csrfToken);
            form.append('from_user_id', selected.id);
            await this.fetchApi('api.php', { method: 'POST', body: form });

            // Load full history if it's not there
            if (!this.chatMessages[selected.id] || this.chatMessages[selected.id].length === 0) {
                await this.loadChatMessages();
            }

            this.$nextTick(() => {
                const container = this.$refs.chatMessages;
                if (container) container.scrollTop = container.scrollHeight;
            });
        },
        clearSelectedChat() {
            this.selectedChatUser = null;
            this.userDropdownOpen = null;
            this.chatMoreDropdownOpen = false;
            this.newMessageText = '';
        },

        toggleUserDropdown(id) { 
            this.userDropdownOpen = this.userDropdownOpen === id ? null : id;
        },
        viewUserProfile(userId) {
            this.openUserProfileModalWithId(userId); // Ensure userId is passed correctly
        },
        openUserProfileModalWithId(userId) {
            const parsedUserId = parseInt(userId, 10);
            if (isNaN(parsedUserId) || parsedUserId <= 0) return;

            this.showUserProfileModal = true;
            // Reset modal data
            this.viewedUser = { 
                id: parsedUserId, 
                name: 'Loading...', 
                username: '...', 
                avatar: 'img/logo.png', 
                bio: '', 
                tags: [], 
                mutuals: [], 
                buddy_count: 0, 
                post_count: 0, // Initialize
                posts: []      // Initialize
            };

            Promise.all([
                this.fetchApi(`api.php?action=get_user_profile&user_id=${parsedUserId}`),
                this.fetchApi(`api.php?action=get_mutual_buddies&other_user_id=${parsedUserId}`)
            ]).then(([profileData, mutualsData]) => {
                if (profileData.user) {
                    const user = profileData.user;
                    this.viewedUser.name = user.fullname;
                    this.viewedUser.username = user.email ? user.email.split('@')[0] : '';
                    let avatarPath = user.picture || 'https://ui-avatars.com/api/?name=' + encodeURIComponent(user.fullname);
                    if (avatarPath && avatarPath.startsWith('/uploads/')) {
                        avatarPath = '/VERSOGYMWEB' + avatarPath; // Ensure path is correct based on your setup
                    }
                    this.viewedUser.avatar = avatarPath;
                    this.viewedUser.bio = user.fitness_goals || 'No bio set.';
                    this.viewedUser.tags = (user.fitness_goals || '').split(',').map(t => t.trim()).filter(Boolean);
                    
                    // Map the new counts and posts
                    this.viewedUser.buddy_count = user.buddy_count || 0;
                    this.viewedUser.post_count = user.post_count || 0; 
                    this.viewedUser.posts = user.posts || []; // List of recent posts
                    this.viewedUser.isBuddy = (this.buddies.some(b => b.id === parsedUserId) || this.trainers.some(t => t.user_id === parsedUserId));
                    this.viewedUser.join_date = user.created_at ? new Date(user.created_at).toLocaleDateString('en-US', { month: 'short', year: 'numeric' }) : 'N/A';
                }
                if (mutualsData.mutual_buddies) {
                    this.viewedUser.mutuals = mutualsData.mutual_buddies;
                }
            }).catch(err => {
                console.error("Failed to fetch user profile:", err);
                this.showUserProfileModal = false;
                Swal.fire('Error', 'Could not load user profile.', 'error');
            });
        },

        blockUser(user) {
            Swal.fire('Blocked', `${user.name || 'User'} has been blocked (client-side only).`, 'success');
        },
        async reportUser(user) {
            const { value: reason } = await Swal.fire({
                title: `Report ${user.name}`,
                input: 'textarea',
                inputPlaceholder: 'Please provide a reason for reporting this user (e.g., spam, harassment)...',
                inputAttributes: { 'aria-label': 'Type your reason here' },
                showCancelButton: true,
                confirmButtonText: 'Submit Report',
                confirmButtonColor: '#d33'
            });

            if (reason) {
                const form = new FormData();
                form.append('action', 'report_content');
                form.append('csrf_token', this.csrfToken);
                form.append('reported_user_id', user.id); // The user object itself has the id
                form.append('reason', reason);

                const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                if (data.success) {
                    Swal.fire('Reported', data.message, 'success');
                } else Swal.fire('Error', data.error || 'Failed to submit report.', 'error');
            }
        },
        startConversation() {
            if (!this.selectedChatUser) return;
            this.newMessageText = '';
            this.$nextTick(() => {
                const container = this.$refs.chatMessages;
                if (container) container.scrollTop = container.scrollHeight;
            });
        },

        calculateUnreadMessages() {
            this.totalUnreadMessages = 0;
            const unreadCounts = {};
            for (const userId in this.chatMessages) {
                const messages = this.chatMessages[userId];
                const count = messages.filter(m => !m.is_read && m.to_user_id === this.currentUserId).length;
                if (count > 0) {
                    unreadCounts[userId] = count;
                    this.totalUnreadMessages += count;
                }
            }
            this.unreadMessagesCount = unreadCounts;
        },

        async toggleNotificationRead(notification) {
            if (!notification) return;

            const previousState = !!notification.read;
            notification.read = !previousState;
            this.unreadNotificationsCount = this.notifications.filter(n => !n.read).length;

            try {
                const form = new FormData();
                form.append('action', 'mark_notification_read');
                form.append('csrf_token', this.csrfToken);
                form.append('id', notification.id);
                form.append('is_read', notification.read ? '1' : '0');

                const data = await this.fetchApi('api.php', { method: 'POST', body: form });
                if (!data.success) {
                    notification.read = previousState;
                    this.unreadNotificationsCount = this.notifications.filter(n => !n.read).length;
                    Swal.fire('Error', data.error || 'Failed to update notification status.', 'error');
                }
            } catch (error) {
                notification.read = previousState;
                this.unreadNotificationsCount = this.notifications.filter(n => !n.read).length;
                Swal.fire('Error', 'An error occurred while updating notification status.', 'error');
            }
        },

        /* ---------- Notifications filtering ---------- */
        filterNotifications() {},

        /* ---------- Schedule helpers ---------- */
        navigateSchedulePrev() {
            const d = new Date(this.currentDate);
            d.setMonth(d.getMonth() - 1);
            this.currentDate = d;
        },
        navigateScheduleNext() {
            const d = new Date(this.currentDate);
            d.setMonth(d.getMonth() + 1);
            this.currentDate = d;
        },

        /* ---------- Small UI helpers ---------- */
        togglePasswordVisibility() {
            this.passwordVisible = !this.passwordVisible;
        },

        startEditProfile() { this.isEditingProfile = true; this._editProfileBackup = JSON.parse(JSON.stringify(this.profile)); },
        cancelEditProfile() { if (this._editProfileBackup) { this.profile = JSON.parse(JSON.stringify(this._editProfileBackup)); this._editProfileBackup = null; } this.isEditingProfile = false; },

        addTag() {
            if (this.newTag && !this.profile.tags.includes(this.newTag)) {
                this.profile.tags.push(this.newTag);
            }
            this.newTag = '';
        },

        removeTag(index) {
            if (!Array.isArray(this.profile.tags)) return;
            if (typeof index !== 'number') return;
            if (index < 0 || index >= this.profile.tags.length) return;
            this.profile.tags.splice(index, 1);
        },

        updateProfilePicture(event) {
            const file = event.target.files ? event.target.files[0] : null;
            if (!file) return;
            if (!file.type.startsWith('image/')) {
                Swal.fire('Error', 'Please select an image file', 'error');
                return;
            }
            const reader = new FileReader();
            reader.onload = () => {
                this.profile.avatar = reader.result;
            };
            reader.readAsDataURL(file);
            if (event.target) event.target.value = '';
        },

        /* ---------- Computed / getters ---------- */
        get monthName() { return this.currentDate.toLocaleString('default', { month: 'long' }); },
        get year() { return this.currentDate.getFullYear(); },
        get daysInMonth() { return new Date(this.year, this.currentDate.getMonth() + 1, 0).getDate(); },
        get firstDayOfMonth() { return new Date(this.year, this.currentDate.getMonth(), 1).getDay(); },
        get calendarDays() {
            const days = [];
            for (let i = 0; i < this.firstDayOfMonth; i++) days.push({date:null,isCurrentMonth:false});
            for (let i = 1; i <= this.daysInMonth; i++) {
                const dateISO = new Date(this.year, this.currentDate.getMonth(), i).toISOString().slice(0,10);
                days.push({ date: i, isCurrentMonth: true, dateISO, isToday: i === new Date().getDate() && this.currentDate.getMonth() === new Date().getMonth() && this.year === new Date().getFullYear() });
            }
            const remaining = 42 - days.length;
            for (let i = 1; i <= remaining; i++) days.push({date:null,isCurrentMonth:false});
            return days;
        },
        get weeklySchedule() {
            const today = new Date(this.currentDate);
            const startOfWeek = new Date(today.setDate(today.getDate() - today.getDay()));
            const week = [];
            for (let i=0; i<7; i++) {
                const day = new Date(startOfWeek);
                day.setDate(startOfWeek.getDate() + i);
                const dateISO = day.toISOString().slice(0, 10);
                const dayWorkouts = (this.workouts || [])
                    .filter(w => {
                        const recurrence = String(w.recurrence || w.recurring || 'none').toLowerCase();
                        return recurrence === 'weekly' || recurrence === 'none';
                    })
                    .filter(w => this.workoutOccursOnDate(w, dateISO))
                    .map(w => ({ ...w, date: dateISO }));

                week.push({
                    date: day,
                    dayName: day.toLocaleDateString('default',{ weekday: 'short' }).toUpperCase(),
                    dayNum: day.getDate(),
                    workouts: dayWorkouts
                });
            }
            return week;
        },
        get dailySchedule() {
            const today = new Date(this.currentDate);
            const dateISO = today.toISOString().slice(0, 10);
            const dailyWorkouts = (this.workouts || [])
                .filter(w => {
                    const recurrence = String(w.recurrence || w.recurring || 'none').toLowerCase();
                    return recurrence === 'daily' || recurrence === 'none';
                })
                .filter(w => this.workoutOccursOnDate(w, dateISO))
                .sort((a, b) => new Date('1970-01-01T' + (a.time || '00:00:00')) - new Date('1970-01-01T' + (b.time || '00:00:00')));
            return { date: today, workouts: dailyWorkouts };
        },
        get scheduleHeader() {
            return `${this.monthName} ${this.year}`;
        },
        getWorkout(day) { return (this.workouts || []).find(w => w.date && parseInt(w.date.split('-')[2],10) === Number(day)) ? (this.workouts.find(w => w.date && parseInt(w.date.split('-')[2],10) === Number(day)).title) : null; },

        workoutOccursOnDate(workout, dateISO) {
            if (!workout || !dateISO || !workout.date) return false;

            const recurrence = String(workout.recurrence || workout.recurring || 'none').toLowerCase();
            const baseDate = new Date(`${workout.date}T00:00:00`);
            const targetDate = new Date(`${dateISO}T00:00:00`);
            if (Number.isNaN(baseDate.getTime()) || Number.isNaN(targetDate.getTime())) return false;
            if (targetDate < baseDate) return false;

            if (recurrence === 'none') return workout.date === dateISO;
            if (recurrence === 'daily') return true;
            if (recurrence === 'weekly') return baseDate.getDay() === targetDate.getDay();
            if (recurrence === 'monthly') return baseDate.getDate() === targetDate.getDate();

            return workout.date === dateISO;
        },

        getWorkoutsForDay(dateISO) {
            if (!dateISO) return [];
            const dayItems = (this.workouts || [])
                .filter(w => this.workoutOccursOnDate(w, dateISO))
                .sort((a, b) => new Date('1970-01-01T' + (a.time || '00:00:00')) - new Date('1970-01-01T' + (b.time || '00:00:00')));

            const seen = new Set();
            return dayItems.filter((workout) => {
                const uniqueKey = `${workout.id}|${workout.title}|${workout.time || ''}|${workout.type || ''}|${dateISO}`;
                if (seen.has(uniqueKey)) return false;
                seen.add(uniqueKey);
                return true;
            });
        },
        getWorkoutColor(type) {
            if (!type) return '';
            if (type.includes('Strength')) return 'bg-orange-500/20 text-orange-400';
            if (type.includes('Flexibility')) return 'bg-blue-500/20 text-blue-400';
            if (type.includes('Cardio')) return 'bg-purple-500/20 text-purple-400';
            return 'bg-green-500/20 text-green-400';
        },

        getNotificationColor(category, type) {
            const cat = (category || '').toLowerCase();
            let colors = {
                'promotions': { bg: 'bg-green-500/20', text: 'text-green-400' },
                'system alerts': { bg: 'bg-red-500/20', text: 'text-red-400' },
                'social': { bg: 'bg-blue-500/20', text: 'text-blue-400' },
                'bookings': { bg: 'bg-purple-500/20', text: 'text-purple-400' },
                'billing': { bg: 'bg-yellow-500/20', text: 'text-yellow-400' },
                'default': { bg: 'bg-orange-500/20', text: 'text-orange-400' }
            };

            const colorSet = colors[cat] || colors['default'];
            return type === 'bg' ? colorSet.bg : colorSet.text;
        },

        get scheduledWorkouts() {
            // --- FIX: Combine workouts and bookings for a unified schedule list ---
            // The 'workouts' array now contains both self-added workouts and bookings from the API.
            // This getter ensures they are all displayed together in the "List" view, sorted correctly.
            const allItems = (this.workouts || []).slice().map(item => ({ // Use .slice() to prevent mutation
                ...item,
                // Ensure a valid datetime for sorting, defaulting to midnight if time is missing
                sort_datetime: new Date(`${item.date}T${item.time || '00:00:00'}`)
            }));
            return allItems
                // Sort by the guaranteed valid sort_datetime property
                .sort((a, b) => b.sort_datetime - a.sort_datetime);
        },

        get monthlyWorkoutsList() {
            const currentMonth = this.currentDate.getMonth();
            const currentYear = this.currentDate.getFullYear();
            return (this.workouts || []).filter(w => {
                const workoutDate = new Date(w.date + 'T00:00:00');
                return workoutDate.getMonth() === currentMonth && workoutDate.getFullYear() === currentYear;
            }).sort((a, b) => new Date(a.date + 'T' + a.time) - new Date(b.date + 'T' + b.time));
        },

        get workoutsForSelectedDate() {
            if (!this.selectedDateForModal) return [];
            return this.getWorkoutsForDay(this.selectedDateForModal);
        },

        get filteredNotifications() {
            const q = (this.notificationSearch || '').trim().toLowerCase();
            return (this.notifications || []).filter(n => {
                const matchesSearch = !q || (n.message || '').toLowerCase().includes(q) || (n.type || '').toLowerCase().includes(q) || (n.category || '').toLowerCase().includes(q);
                const matchesFilter = this.activeNotificationFilter === 'All' ||
                                      (this.activeNotificationFilter === 'Unread' && !n.read) ||
                                      (this.activeNotificationFilter === 'Promotions' && (n.category || '').toLowerCase() === 'promotions') ||
                                      (this.activeNotificationFilter === 'System Alerts' && (n.category || '').toLowerCase() === 'system alerts' || (n.category || '').toLowerCase() === 'system');
                return matchesSearch && matchesFilter;
            });
        },

        /* ---------- Messages mapping for UI ---------- */
        getMessagesForUser(userId) {
            const msgs = this.chatMessages && this.chatMessages[userId] ? this.chatMessages[userId] : [];
            return msgs.map(m => ({
                id: m.id,
                text: m.message || '',
                time: (m.created_at || '').slice(11,16) || '',
                senderName: m.from_name || '',
                isRead: !!m.is_read,
                senderAvatar: this.resolveAvatarPath(
                    m.from_avatar || (this.chatUsers.find(u=>u.id == m.from_user_id) || {}).avatar,
                    (this.chatUsers.find(u=>u.id == m.from_user_id)?.role === 'admin')
                        ? 'img/logo.png'
                        : this.profile.avatar
                ),
                isSentByCurrentUser: (m.from_user_id == this.currentUserId)
            }));
        },

        resolveAvatarPath(rawPath, fallback = 'img/logo.png') {
            const value = (rawPath || '').toString().trim();
            if (!value) return fallback;
            if (value.startsWith('http://') || value.startsWith('https://') || value.startsWith('data:')) return value;
            // Compute runtime base path for deployments in a subfolder (avoid hardcoded project folder)
            const locScriptParts = window.location.pathname.split('/');
            const runtimeBase = locScriptParts.length > 1 ? '/' + locScriptParts[1] : '';
            if (value.startsWith('/uploads/')) return runtimeBase + value;
            if (value.startsWith('uploads/')) return runtimeBase + '/' + value;
            return value;
        },

        formatLastSeen(datetime) {
            if (!datetime) return 'Never';
            const now = new Date();
            const lastSeenDate = new Date(datetime);
            const diffSeconds = Math.round((now - lastSeenDate) / 1000);

            if (diffSeconds < 60) return 'Just now';
            const diffMinutes = Math.round(diffSeconds / 60);
            if (diffMinutes < 60) return `${diffMinutes}m ago`;
            const diffHours = Math.round(diffMinutes / 60);
            if (diffHours < 24) return `${diffHours}h ago`;
            const diffDays = Math.round(diffHours / 24);
            if (diffDays < 7) return `${diffDays}d ago`;
            
            return lastSeenDate.toLocaleDateString('en-US', {
                month: 'short',
                day: 'numeric'
            });
        },

        /* ---------- Small helpers ---------- */
        async toggleLike(post) {
            if (this.profile.membershipStatus !== 'active') {
                // Silently fail or show a subtle toast notification if desired
                console.log("Liking is a member-only feature.");
                return;
            }
            // Optimistically update UI
            post.liked = !post.liked;

            const form = new FormData();
            form.append('action', 'like_post');
            form.append('csrf_token', this.csrfToken);
            form.append('post_id', post.id);
            // In a real app, you'd handle the response and revert if it failed
            await this.fetchApi('api.php', { method: 'POST', body: form });
        },
        toggleCommentSection(post) {
            post.showComments = !post.showComments;
        },
        async addComment(post) {
            if (this.profile.membershipStatus !== 'active') {
                console.log("Commenting is a member-only feature.");
                return;
            }
            const text = (post.newComment || '').trim();
            if (!text) return;

            const form = new FormData();
            form.append('action', 'comment_on_post');
            form.append('csrf_token', this.csrfToken);
            form.append('post_id', post.id);
            form.append('comment', text);
            const data = await this.fetchApi('api.php', { method: 'POST', body: form });
            if (data.success && data.comment) {
                post.comments.push(data.comment);
                post.newComment = '';
                post.showComments = true;
            }
        },

        // NEW: Notification Modal Logic
        openNotificationDetail(notification) {
            // --- NEW: Automatically mark as read on open ---
            if (!notification.read) {
                // 1. Optimistically update the UI
                notification.read = true;
                this.unreadNotificationsCount = Math.max(0, this.unreadNotificationsCount - 1);

                // 2. Send the update to the backend in the background
                const form_read = new FormData();
                form_read.append('action', 'mark_notification_read'); // Use the correct action from api.php
                form_read.append('csrf_token', this.csrfToken);
                form_read.append('id', notification.id);
                form_read.append('is_read', '1');
                this.fetchApi('api.php', { method: 'POST', body: form_read }).catch(err => {
                    // If the API call fails, revert the change and show an error
                    console.error("Failed to mark notification as read:", err);
                    notification.read = false; // Revert UI change on failure
                });
            }
            this.selectedNotification = {
                title: 'Notification Details',
                subtitle: `Category: ${notification.category}`,
                message: notification.message,
                details: null,
                time: notification.time,
                link: null // Add link property
            };

            // NEW: Add notes to the selected notification if they exist
            if (notification.data && notification.data.notes) {
                this.selectedNotification.notes = notification.data.notes;
            };
            
            // The 'data' property from the DB is often a JSON string. We need to parse it.
            let detailsData = notification.data;
            if (detailsData && typeof detailsData === 'string') {
                try {
                    detailsData = JSON.parse(detailsData);
                } catch (e) {
                    console.error("Failed to parse notification data:", e);
                    detailsData = null;
                }
            }
            this.selectedNotification.details = detailsData;
            this.showNotificationDetailModal = true;
        },

        markAllNotificationsRead() {
            const unread = (this.notifications || []).filter(n => !n.read);
            unread.forEach(n => {
                this.toggleNotificationRead(n);
            });
        }
    };
}

window.onload = function() {
    if (typeof requestNotificationPermission === 'function') {
        requestNotificationPermission();
    }
};