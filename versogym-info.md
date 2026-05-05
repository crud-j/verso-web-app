# VersoGym — Site & Product Information

This file consolidates the full site copy, pricing, location, services, booking flow, and dashboard feature specs extracted from `index.php` for use during the VIBE rebuild.

---

## Homepage (Hero + Key Copy)
- Tagline: Challenge Yourself — Achieve More.
- Short description: Join the community transforming their bodies with precision training, data-driven coaching, and an environment built for the dedicated.
- Primary CTAs: Start Journey (membership), View Programs (services), Book Now (booking).
- Hero stats: Success Rate 98%, Access 24/7, Elite Members 200+.
- Testimonials: Rotating scroller with example entries (Diego S., Lara M., Paolo G.).
- Visual tone: Cyber-industrial, glassmorphism, dark theme with orange accents (#ff4500).

---

## About Us
- Headline: MORE THAN JUST A GYM.
- Core message: Verso Gym is a performance laboratory where aesthetics meet high performance — biomechanically precise equipment, data-driven coaching, and an environment optimized for growth.
- Key features: Extended hours (Mon–Sat 08:00–21:00), Pro equipment (Hammer Strength / Rogue), Main performance floor, community-driven coaching.
- Trust signals: Established 2023/2024, trainer profiles, testimonials.

---

## Location & Contact
- Address: Verso Gym, Blk 14 Lot 1 Villa Zaragosa, Turo, Bocaue, Philippines.
- Email: villaversogym@gmail.com
- Phone: +63 928-438-2365
- Social: Facebook page link included in site.
- Map: Embedded Google Maps pointing to coordinates 14.7994259,120.9341724.

---

## Services (Canonical list & short descriptions)
- Strength Training — Build muscle density and increase raw power with comprehensive programming and pro equipment.
- Personal Training — One-on-one personalized plans tailored to the member's goals and tracking.
- Cardio Fitness — Improve cardiovascular health and endurance with structured cardio workouts and machines.
- Facilities — Free weights area, cardio machines, changing rooms & showers.

---

## Pricing & Membership (As shown in `index.php`)
### Coaching (Per session)
- ₱150 / Session
  - 1 Week: ₱600
  - 2 Weeks: ₱1,200
  - 1 Month: ₱2,500

### Yearly Membership (Featured — Elite Access)
- ₱850 / Year
- Benefits: Unlimited treadmill access, exclusive member protocols, Verso gear (T-shirt), full dashboard analytics.

### Gym Fees / Walk-in
- ₱60 per Walk-in
  - 1 Week: ₱250
  - 2 Weeks: ₱500 (+1 Visit)
  - 1 Month: ₱1,000 (+4 Visits)
  - Treadmill: ₱30
  - Full Access single: ₱80

### Coaching Packages (Integrated)
- 1 Week Protocol: ₱850 (Full gym access + personalized coaching sessions)
- 2 Weeks Protocol: ₱1,700 (Recommended)
- 1 Month Protocol: ₱3,500

### Discounts & Policies
- Student discount: 15% (requires verified student ID upload via dashboard).
- Refund policy: 100% refund for booked & paid session if the scheduled trainer becomes unavailable and no suitable replacement is arranged.

---

## Booking Process — End-to-End Flow (for VIBE implementation)
Entry points: Homepage Book Now CTA, Trainer cards, Membership CTA, Customer Dashboard.

Steps:
1. Create Account — signup (name, email, password, phone, optional avatar). Require email verification or OTP.
2. Choose Service / Plan — select membership or coaching package.
3. Select Trainer / Class — dropdown of trainers or class schedule (GET trainers API).
4. Pick Date & Time — calendar UI with available slots (prevent double-booking).
5. Confirm Session — show summary (trainer, date/time, price, cancellation policy).
6. Pay / Reserve — payment via PayMongo and/or GCash. Support payment creation and webhook handling.
7. Booking Confirmation — success screen with booking_details; user + trainer + admin receive notifications; booking added to user dashboard.

Required backend fields (booking record):
- user_id, trainer_id, service_id, start_iso (ISO8601), duration_minutes, price, payment_status, transaction_id, booking_status (pending/confirmed/cancelled), created_at

Notifications: email + dashboard notification; SMS optional.
Edge cases: prevent double-booking; handle reschedules; refunds when trainer unavailable.

---

## Customer Dashboard (Features & Data)
Primary views:
- Upcoming Sessions
- Booking History
- Payments
- Profile
- Notifications
- Membership Status
- Analytics (basic attendance/progress summaries)

Components:
- Quick actions: Book Session, Cancel/Reschedule, Buy Package.
- Upcoming Sessions widget: trainer photo, date/time, status, join/cancel buttons.
- Payments: transaction list (id, amount, method, status, date), upload proof for manual payments.
- Profile: personal info, avatar, student ID upload.
- Settings: change password, notification toggles.
- Analytics: attendance count, sessions completed, trend charts (optional).

APIs suggested:
- GET /api/user/bookings
- POST /api/bookings
- GET /api/user/payments
- POST /api/payments/verify
- PUT /api/user/profile

Role: customer (can only manage own bookings).

---

## Admin Dashboard (Features & Responsibilities)
Primary views:
- Overview (KPIs: revenue, bookings, active members)
- Bookings (manage/confirm/cancel)
- Payments (verify/refund)
- Trainers (CRUD + availability)
- Users (manage accounts)
- Reports (attendance, revenue export)
- Notifications & Settings

Admin capabilities:
- Approve/deny bookings; reassign trainers.
- Mark payments as paid/failed/refunded (PayMongo helper exists in repo).
- Create trainer accounts; manage bios/pictures/availability.
- Manage membership plans and pricing.
- Run reconciliation (scripts exist in repo: `register_reconcile_task.ps1`).
- Export CSV reports.

Security: admin-only endpoints; CSRF protection (backend/csrf.php present); rate-limiting (RateLimiter.php present).

---

## Trainer Dashboard (Features)
Primary views:
- Schedule (calendar)
- Client List
- Session Requests
- Earnings
- Notifications
- Profile & Availability

Capabilities:
- Accept/decline booking requests.
- Block times & set availability.
- View client history and notes.
- Mark session completed; submit session notes.
- View payouts/earnings summary.

APIs suggested:
- GET /api/trainer/schedule
- POST /api/trainer/availability
- GET /api/trainer/bookings
- POST /api/trainer/sessionComplete

---

## Data & API Contracts (Minimal)
Models:
- User: id, fullname, email, phone, role, picture, verified, student_verified
- Trainer: id, name, specialty, bio, picture, availability
- Service/Plan: id, title, description, price, billing_interval
- Booking: id, user_id, trainer_id, service_id, start_iso, end_iso, duration_min, price, payment_status, booking_status, created_at
- Payment: id, booking_id, user_id, amount, method, provider_transaction_id, status, created_at
- Rating: id, trainer_id, user_id, rating, feedback, status

Endpoints examples:
- GET /api/trainers
- GET /api/trainers/{id}/availability?date=YYYY-MM-DD
- POST /api/bookings
- GET /api/user/bookings
- POST /api/payments/create
- POST /api/payments/webhook

---

## UX & Visual Guidelines for VIBE rebuild
- Theme: Dark with strong accent orange (#ff4500).
- Style: Glassmorphism cards, soft blurs, large hero typography, cyber-industrial aesthetic.
- Mobile-first responsive layout; header compresses into hamburger.
- Booking & trainer flows: minimal steps (<= 6) with inline validation and clear error states.
- Accessibility: labeled forms, adequate color contrast, keyboard navigation for the calendar.

---

## Ready Content Snippets (Copy)
**About (short):**
Verso Gym is a performance laboratory where design meets discipline. We combine pro-grade equipment, expert coaching, and data-driven programs to help you reach peak performance.

**Mission (one-liner):**
To empower dedicated athletes and everyday people with expert coaching and a premium training environment.

**FAQ Samples:**
- Can I change my plan later?
  - Yes — upgrade anytime through your dashboard; downgrades require contacting support.
- Is there a free trial?
  - No; we offer flexible walk-in rates to experience the facility before committing.
- What payment methods do you accept?
  - GCash and PayMongo (online). Manual proof upload supported for bank/GCash transfers.
- Do you offer a student discount?
  - Yes — 15% with a verified student ID upload.

---

## Repo Files & Mapping (useful for migration / reuse)
- `customerdash.php` — customer dashboard entry point.
- `admindash.php` — admin dashboard entry point.
- `trainerdash/` — trainer dashboard backend and helpers.
- `backend/PayMongoHelper.php` — payment helper and integration logic.
- `backend/csrf.php` — CSRF protection for forms.
- `backend/RateLimiter.php` — rate-limiting utilities.
- `register_reconcile_task.ps1` — reconciliation task script.

Reuse these server-side modules where applicable when migrating business logic into VIBE's backend (or API layer).

---

## Implementation Notes / Next Steps
- Convert pricing and services into a CMS or JSON config for VIBE.
- Implement APIs above and wire to VIBE pages: `Home`, `Booking`, `Dashboard` (customer/admin/trainer).
- Implement payment flows (PayMongo + optional GCash) and webhooks.
- Build calendar availability & booking conflict checks server-side.

---

_File created from extracted content in `index.php`. Use this file as the single source-of-truth when rebuilding the Verso Gym application with VIBE._

---

## Registration & Authentication (from `register.php` and related logic)

- Primary signup flow:
  - POST `/register.php?action=signup` collects `fullname`, `email`, `password`, `confirm_password` and optional profile data.
  - Server-side validations: required fields, password == confirm, email format, fullname length.
  - CSRF protection: `csrf_validate()` required for POST requests; `csrf_generate()` used to create tokens.
  - Duplicate email check: query `users` table with prepared statements before creating account.
  - Password storage: use `password_hash()` (bcrypt) when inserting users.
  - Transactional create: user insert is wrapped in a DB transaction so that account creation and sending verification email can be coordinated.
  - Email verification: registration triggers an email (PHPMailer present) with verification link / OTP; `email_verified` flag must be set for local logins.
  - Session handling after signup: user may be placed into profile-setup step (`current_step = 1`) and `$_SESSION['user_id']` used to track progress.

- Profile setup (AJAX):
  - POST `/register.php?action=profile_setup` expects `csrf_token` and logged-in `$_SESSION['user_id']`.
  - Validations include `fullName` length, `age` between 13 and 120, gender in allowed set, `fitnessGoals` length <= 500.
  - Picture upload: accepts base64 `data:image/...` and saves via `save_profile_image()` helper; returns JSON with `picture_url`.
  - Successful profile updates update `users` table and session values: `user_fullname`, `user_picture`.

- Security & robustness notes (from code):
  - Use prepared statements everywhere (existing code does this).
  - Rollback DB transaction on any exception before returning an error.
  - Persist `$_SESSION['form_data']` on validation error to repopulate forms.
  - Rate-limit signup endpoints to avoid abuse (use `RateLimiter.php`).

---

## Login & Session Management (from `login.php` and related logic)

- Primary login flow:
  - POST `/login.php` accepts `email` and `password`.
  - Lookup user by email: retrieve `id, fullname, email, password, role, picture, account_status, oauth_provider, email_verified`.
  - Account status checks: reject if `account_status` is `banned` or `suspended`.
  - OAuth handling: if `oauth_provider` is `google` and no local password exists, redirect with `error=google_account` to instruct using Google Sign-in.
  - Admin restriction: admin accounts must be local accounts with a password hash (no Google OAuth-only admins allowed to login locally).
  - Email verification: local accounts must have `email_verified == 1` to allow login (redirect to verification flow otherwise).
  - Password verification: use `password_verify()` against stored hash.
  - On success: call `session_regenerate_id(true)`; set session keys: `user_id`, `user_email`, `user_fullname`, `role`, `user_picture`.
  - Log successful login to `login_history` with `ip_address` and `user_agent`.
  - Role-based redirect: `admin` → `admindash.php`, `trainer` → `trainerdash/trainerdashboard.php`, default → `customerdash.php`.

- Error handling & UX:
  - Redirect back to `login.php?error=...` with these codes: `invalid`, `banned`, `suspended`, `google_account`, `not_verified` (includes `email` param), `google_oauth` (with optional `msg`).
  - UI displays friendly messages and links (e.g., verify OTP link when `not_verified`).

- Forgot-password & reset flows (UI present):
  - Modal-based forgot-password form submits `action=forgot_password` with CSRF token via AJAX.
  - Backend should send reset link or OTP; implement secure single-use tokens with expiry in `password_resets` table.
  - Reset endpoint validates token, allows user to set new password (hashed), and invalidates the token.

- Security & best practices (from code hints):
  - Protect login and reset forms with CSRF tokens.
  - Use `session_regenerate_id(true)` after login to prevent session fixation.
  - Implement failed-login throttling / lockouts with `RateLimiter.php` to prevent brute-force.
  - Log both successful and failed login attempts for audit purposes.
  - Ensure all redirects and messages do not leak sensitive internal reasons (but give actionable UX hints like verification required).

---

## Notes for VIBE Migration (auth-specific)

- Keep `oauth_provider` column to support multi-provider accounts (e.g., `local`, `google`). When a user signs up via Google, populate `oauth_provider = 'google'` and set `email_verified` appropriately based on provider claims.
- Preserve email verification requirement for `local` provider logins. Consider allowing federated logins to bypass local verification if provider verifies email.
- Reuse existing helpers: `csrf_generate()`, `csrf_validate()`, `save_profile_image()`, `RateLimiter` logic, and `backend/notification_helper.php` for admin/customer notifications.
- Maintain transactional account creation when sending verification emails; if email fails to queue/send, rollback to avoid orphan accounts.

---

_File updated to include registration and login details extracted from `register.php` and `login.php`. Use these sections to implement secure auth flows in the VIBE backend._
