-- versogym_schema.sql
-- Updated schema for VersoGym with Google account verification support
-- Run this on your MySQL/MariaDB server. Adjust DEFAULT CHARSET/collation if necessary.

CREATE DATABASE IF NOT EXISTS versogym CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE versogym;

-- Users Table: added phone, ensure email unique, added email_verified
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    oauth_provider VARCHAR(32) NOT NULL DEFAULT 'local',
    oauth_uid VARCHAR(255) DEFAULT NULL,
    fullname VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL,
    password VARCHAR(255) DEFAULT NULL,
    picture VARCHAR(512) DEFAULT NULL,
    phone VARCHAR(32) DEFAULT NULL,
    age SMALLINT UNSIGNED DEFAULT NULL,
    gender VARCHAR(32) DEFAULT NULL,
    fitness_goals TEXT DEFAULT NULL,
    membership_status VARCHAR(32) DEFAULT 'none',
    account_status VARCHAR(32) NOT NULL DEFAULT 'active', -- NEW: For admin control (active, suspended, banned)
    role VARCHAR(32) DEFAULT 'customer',
    email_verified TINYINT(1) DEFAULT 0, -- Added for Google verification
    student_status ENUM('none', 'pending', 'approved', 'rejected') NOT NULL DEFAULT 'none',
    student_proof_path VARCHAR(512) DEFAULT NULL,
    student_discount_expiry DATE DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    last_seen DATETIME DEFAULT NULL,
    updated_at DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY ux_users_email (email),
    INDEX idx_oauth (oauth_provider, oauth_uid),
    INDEX idx_role (role),
    INDEX idx_last_seen (last_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Google Verifications Table: stores verification codes and tokens for Google sign-up
CREATE TABLE IF NOT EXISTS google_verifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    code INT NOT NULL, -- 2-digit code, e.g., 75
    token VARCHAR(255) NOT NULL, -- Secure token
    expiry INT NOT NULL, -- Unix timestamp
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_token (token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- NEW: Email Verifications Table for local registration OTPs
CREATE TABLE IF NOT EXISTS email_verifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    otp_hash VARCHAR(255) NOT NULL,
    expiry INT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY user_id_unique (user_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Trainers Table: To store coach information
CREATE TABLE IF NOT EXISTS trainers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL DEFAULT NULL,
    name VARCHAR(255) NOT NULL,
    specialty VARCHAR(255) DEFAULT NULL,
    bio TEXT DEFAULT NULL,
    picture VARCHAR(512) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_id (user_id),
    CONSTRAINT fk_trainer_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Payments
CREATE TABLE IF NOT EXISTS payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL, -- Allow NULL for walk-ins
    fullname VARCHAR(255) DEFAULT NULL, -- For walk-ins or registered users 
    plan_id_string VARCHAR(128) DEFAULT NULL, -- NEW: To store the unique plan ID like 'yearly_membership'
    plan VARCHAR(128) NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_method VARCHAR(64) DEFAULT NULL,
    payment_status VARCHAR(64) DEFAULT 'Pending',
    gcash_name VARCHAR(255) DEFAULT NULL, -- NEW: Added for GCash account name
    reference_no VARCHAR(255) DEFAULT NULL, -- For manual payments
    student_proof_path VARCHAR(512) DEFAULT NULL, -- NEW: For student discount proof per transaction
    detected_school_name VARCHAR(255) DEFAULT NULL, -- OCR-detected school name for manual verification
    detected_school_confidence DECIMAL(5,4) DEFAULT NULL, -- OCR confidence score (0-1)
    gcash_reference VARCHAR(255) DEFAULT NULL, -- For GCash reference number
    paymongo_intent_id VARCHAR(255) DEFAULT NULL, -- FIX: For PayMongo PaymentIntents
    paymongo_payment_id VARCHAR(255) DEFAULT NULL,
    paymongo_source_id VARCHAR(255) DEFAULT NULL, -- NEW: For PayMongo Source object (idempotency)
    booking_id INT NULL DEFAULT NULL, -- NEW: Link payment to a specific booking
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_status (user_id, payment_status),
    INDEX idx_paymongo_intent (paymongo_intent_id), -- FIX: Index the intent ID
    INDEX idx_paymongo_payment (paymongo_payment_id),
    INDEX idx_paymongo_source (paymongo_source_id) -- NEW: Index for idempotency checks
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Bookings table: for appointments with trainers that require admin approval.
-- Renamed from 'workouts' to be more specific.
CREATE TABLE IF NOT EXISTS bookings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    trainer_id INT DEFAULT NULL,
    title VARCHAR(255) NOT NULL,
    date DATE NOT NULL, 
    time TIME NOT NULL, 
    status ENUM('Pending', 'Confirmed', 'Declined', 'Completed', 'Cancelled') DEFAULT 'Pending', -- FIX: Standardize with ENUM
    notes TEXT DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    payment_id INT NULL DEFAULT NULL,
    FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE SET NULL,
    FOREIGN KEY (trainer_id) REFERENCES trainers(id) ON DELETE SET NULL, 
    INDEX idx_user_date (user_id, date),
    INDEX idx_payment_id (payment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- NEW: Workouts table for personal, self-scheduled activities.
CREATE TABLE IF NOT EXISTS workouts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    date DATE NOT NULL,
    time TIME NOT NULL,
    type VARCHAR(64) DEFAULT 'Other',
    recurring VARCHAR(32) DEFAULT 'none', -- NEW: Added for recurring workouts
    status VARCHAR(32) DEFAULT 'Scheduled', -- e.g., Scheduled, Completed
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_date (user_id, date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Memberships
CREATE TABLE IF NOT EXISTS memberships (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    plan VARCHAR(128) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'active',
    lifecycle_status VARCHAR(32) NOT NULL DEFAULT 'active',
    paused_from DATE DEFAULT NULL,
    paused_until DATE DEFAULT NULL,
    grace_days_used INT NOT NULL DEFAULT 0,
    upgraded_to_plan VARCHAR(128) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    payment_id INT NULL DEFAULT NULL,
    FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE SET NULL,
    INDEX idx_user_status (user_id, status),
    INDEX idx_membership_lifecycle_status (lifecycle_status),
    INDEX idx_payment_id (payment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Phase 1 Feature Pack: Booking Waitlist
CREATE TABLE IF NOT EXISTS booking_waitlist (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    trainer_id INT NOT NULL,
    booking_date DATE NOT NULL,
    booking_time TIME NOT NULL,
    source_booking_id INT NULL DEFAULT NULL,
    notes TEXT DEFAULT NULL,
    status ENUM('Active', 'AutoEnrolled', 'Cancelled') NOT NULL DEFAULT 'Active',
    auto_enrolled_booking_id INT NULL DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (trainer_id) REFERENCES trainers(id) ON DELETE CASCADE,
    FOREIGN KEY (source_booking_id) REFERENCES bookings(id) ON DELETE SET NULL,
    FOREIGN KEY (auto_enrolled_booking_id) REFERENCES bookings(id) ON DELETE SET NULL,
    UNIQUE KEY ux_waitlist_active_slot (user_id, trainer_id, booking_date, booking_time, status),
    INDEX idx_waitlist_slot (trainer_id, booking_date, booking_time, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Phase 1 Feature Pack: Reminder Preferences
CREATE TABLE IF NOT EXISTS user_reminder_preferences (
    user_id INT PRIMARY KEY,
    remind_upcoming_sessions TINYINT(1) NOT NULL DEFAULT 1,
    remind_expiring_membership TINYINT(1) NOT NULL DEFAULT 1,
    remind_missed_workouts TINYINT(1) NOT NULL DEFAULT 1,
    channel_in_app TINYINT(1) NOT NULL DEFAULT 1,
    channel_email TINYINT(1) NOT NULL DEFAULT 0,
    channel_sms TINYINT(1) NOT NULL DEFAULT 0,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Phase 2 Feature Pack: Trainer Session Templates
CREATE TABLE IF NOT EXISTS trainer_session_templates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trainer_id INT NOT NULL,
    template_name VARCHAR(150) NOT NULL,
    category ENUM('strength', 'cardio', 'rehab', 'custom') NOT NULL DEFAULT 'custom',
    workout_plan_json JSON NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (trainer_id) REFERENCES trainers(id) ON DELETE CASCADE,
    INDEX idx_trainer_templates_trainer (trainer_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Phase 2 Feature Pack: Trainer Progress Notes and Before/After Metrics
CREATE TABLE IF NOT EXISTS trainer_client_progress_notes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trainer_id INT NOT NULL,
    client_user_id INT NOT NULL,
    booking_id INT NULL DEFAULT NULL,
    session_date DATE NOT NULL,
    attendance_status ENUM('Attended', 'NoShow', 'Rescheduled') NOT NULL DEFAULT 'Attended',
    progress_notes TEXT DEFAULT NULL,
    before_metrics_json JSON DEFAULT NULL,
    after_metrics_json JSON DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (trainer_id) REFERENCES trainers(id) ON DELETE CASCADE,
    FOREIGN KEY (client_user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL,
    INDEX idx_progress_notes_lookup (trainer_id, client_user_id, session_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Phase 2 Feature Pack: Trainer Follow-up Tasks
CREATE TABLE IF NOT EXISTS trainer_followup_tasks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trainer_id INT NOT NULL,
    client_user_id INT NOT NULL,
    booking_id INT NULL DEFAULT NULL,
    title VARCHAR(180) NOT NULL,
    description TEXT DEFAULT NULL,
    due_date DATE DEFAULT NULL,
    status ENUM('Open', 'Done', 'Cancelled') NOT NULL DEFAULT 'Open',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (trainer_id) REFERENCES trainers(id) ON DELETE CASCADE,
    FOREIGN KEY (client_user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL,
    INDEX idx_followup_tasks_lookup (trainer_id, status, due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Phase 3 Feature Pack: Admin Role Permissions
CREATE TABLE IF NOT EXISTS admin_role_permissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_user_id INT NOT NULL,
    permission_key VARCHAR(120) NOT NULL,
    is_allowed TINYINT(1) NOT NULL DEFAULT 1,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY ux_admin_permission (admin_user_id, permission_key),
    FOREIGN KEY (admin_user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_admin_permission_lookup (admin_user_id, is_allowed)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Phase 3 Feature Pack: Admin Audit Logs
CREATE TABLE IF NOT EXISTS admin_audit_logs (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    admin_user_id INT NOT NULL,
    action_key VARCHAR(120) NOT NULL,
    target_type VARCHAR(80) DEFAULT NULL,
    target_id INT DEFAULT NULL,
    details_json JSON DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_admin_audit_user_time (admin_user_id, created_at),
    INDEX idx_admin_audit_action (action_key, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Phase 3 Feature Pack: Membership Lifecycle Events
CREATE TABLE IF NOT EXISTS membership_lifecycle_events (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    membership_id INT NOT NULL,
    user_id INT NOT NULL,
    admin_user_id INT NOT NULL,
    event_type ENUM('freeze', 'pause', 'resume', 'grace', 'prorated_upgrade') NOT NULL,
    old_status VARCHAR(32) DEFAULT NULL,
    new_status VARCHAR(32) DEFAULT NULL,
    old_end_date DATE DEFAULT NULL,
    new_end_date DATE DEFAULT NULL,
    notes TEXT DEFAULT NULL,
    amount_delta DECIMAL(10,2) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (membership_id) REFERENCES memberships(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (admin_user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_membership_events_user (user_id, created_at),
    INDEX idx_membership_events_admin (admin_user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Phase 3 Feature Pack: Support Tickets
CREATE TABLE IF NOT EXISTS support_tickets (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    requester_user_id INT NOT NULL,
    linked_trainer_id INT DEFAULT NULL,
    subject VARCHAR(180) NOT NULL,
    description TEXT DEFAULT NULL,
    priority ENUM('Low', 'Medium', 'High', 'Urgent') NOT NULL DEFAULT 'Medium',
    status ENUM('Open', 'InProgress', 'Resolved', 'Closed') NOT NULL DEFAULT 'Open',
    assigned_admin_id INT DEFAULT NULL,
    resolution_notes TEXT DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (requester_user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (linked_trainer_id) REFERENCES trainers(id) ON DELETE SET NULL,
    FOREIGN KEY (assigned_admin_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_support_ticket_status (status, priority, created_at),
    INDEX idx_support_ticket_requester (requester_user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;



-- Notifications
CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    type VARCHAR(128) NOT NULL,
    message TEXT NOT NULL,
    data JSON DEFAULT NULL, -- NEW: For storing structured notification data
    icon VARCHAR(64) DEFAULT NULL,
    is_read TINYINT(1) DEFAULT 0,
    category VARCHAR(64) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_read (user_id, is_read),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Feed posts
CREATE TABLE IF NOT EXISTS feed_posts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    content TEXT NOT NULL,
    image VARCHAR(512) DEFAULT NULL, 
    visibility ENUM('community', 'buddies', 'me') NOT NULL DEFAULT 'community', -- NEW: Post visibility
    link VARCHAR(2048) DEFAULT NULL, -- FIX: Add link column for feed posts
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, 
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE feed_comments (
  id int(11) NOT NULL AUTO_INCREMENT,
  post_id int(11) NOT NULL,
  user_id int(11) NOT NULL,
  comment text NOT NULL,
  created_at timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `post_id` (`post_id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- NEW: Table to store likes on feed posts
CREATE TABLE IF NOT EXISTS feed_post_likes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    post_id INT NOT NULL,
    user_id INT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_post_like (user_id, post_id),
    FOREIGN KEY (post_id) REFERENCES feed_posts(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Chat messages
CREATE TABLE IF NOT EXISTS chat_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    from_user_id INT NOT NULL,
    to_user_id INT NOT NULL,
    message TEXT NOT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (from_user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (to_user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_conversation (from_user_id, to_user_id),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Login History Table
CREATE TABLE IF NOT EXISTS login_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    login_time DATETIME DEFAULT CURRENT_TIMESTAMP,
    ip_address VARCHAR(45) DEFAULT NULL,
    user_agent TEXT DEFAULT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_login_time (login_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Contact Messages Table
CREATE TABLE IF NOT EXISTS contact_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_is_read (is_read),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Chat Blocks Table
CREATE TABLE IF NOT EXISTS chat_blocks (
    blocker_id INT NOT NULL,
    blocked_id INT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (blocker_id, blocked_id),
    FOREIGN KEY (blocker_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (blocked_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- BMI History Table
CREATE TABLE IF NOT EXISTS bmi_history (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    bmi_value DECIMAL(5,2) NOT NULL,
    category VARCHAR(32) NOT NULL,
    height_cm DECIMAL(7,2) NULL,
    weight_kg DECIMAL(7,2) NULL,
    units ENUM('metric','imperial') NOT NULL DEFAULT 'metric',
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_user (user_id),
    CONSTRAINT fk_bmi_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Buddies Table for user connections
CREATE TABLE IF NOT EXISTS buddies (
    id INT AUTO_INCREMENT PRIMARY KEY, -- NEW: Added a primary key for easier joins and references
    user_one_id INT NOT NULL,
    user_two_id INT NOT NULL,
    status ENUM('pending', 'accepted', 'declined', 'blocked') NOT NULL,
    action_user_id INT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_buddies_pair (user_one_id, user_two_id), -- Ensure each pair is unique
    FOREIGN KEY (user_one_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (user_two_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (action_user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- NEW: Check-ins Table to log daily attendance
CREATE TABLE IF NOT EXISTS check_ins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL, -- Null for walk-ins
    payment_id INT NULL, -- Link to the walk-in payment
    customer_name VARCHAR(255) NOT NULL, -- Member name or walk-in name
    check_in_time DATETIME DEFAULT CURRENT_TIMESTAMP,
    type ENUM('member', 'walk-in') NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE SET NULL,
    INDEX idx_check_in_time (check_in_time),
    INDEX idx_type (type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- NEW: Password Resets Table
CREATE TABLE IF NOT EXISTS password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL,
    token_hash VARCHAR(255) NOT NULL,
    expiry DATETIME NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    used TINYINT(1) DEFAULT 0,
    INDEX idx_email (email),
    INDEX idx_token (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Sample Trainers
INSERT INTO trainers (id, name, specialty) VALUES
(1, 'Allynah Mendoza', 'Strength Training'),
(2, 'Shin Jiro Tenebro', 'Rugby Athletic Training')
ON DUPLICATE KEY UPDATE name=VALUES(name), specialty=VALUES(specialty);

-- Allow user_id in payments to be NULL for walk-in payments
ALTER TABLE payments MODIFY COLUMN user_id INT NULL DEFAULT NULL;

-- Add missing indexes for performance
ALTER TABLE workouts ADD INDEX  idx_user_id (user_id);
ALTER TABLE bmi_history ADD INDEX  idx_user_id (user_id);
ALTER TABLE payments ADD INDEX  idx_user_id (user_id);
ALTER TABLE memberships ADD INDEX  idx_user_id (user_id);
ALTER TABLE feed_posts ADD INDEX  idx_user_id (user_id);
ALTER TABLE chat_messages ADD INDEX  idx_from_user_id (from_user_id);
ALTER TABLE chat_messages ADD INDEX  idx_to_user_id (to_user_id);
ALTER TABLE buddies ADD INDEX  idx_user_one_id (user_one_id);
ALTER TABLE buddies ADD INDEX  idx_user_two_id (user_two_id);

-- Link a customer to a primary trainer
ALTER TABLE users ADD COLUMN trainer_id INT NULL DEFAULT NULL AFTER role, ADD INDEX idx_trainer_id (trainer_id), ADD CONSTRAINT fk_user_trainer FOREIGN KEY (trainer_id) REFERENCES trainers (id) ON DELETE SET NULL;

-- Create default trainer user accounts
-- The default password for both is: Trainer123!
-- FIX: The previous hashes were static placeholders and incorrect. 
-- This now uses a valid bcrypt hash for the password 'Trainer123!'.
-- The create_trainer.php script also correctly generates hashes for new trainers.
INSERT INTO users (fullname, email, password, role, email_verified, account_status) VALUES
('Allynah Mendoza', 'allynah.m@versogym.com', '$2y$10$a5Mis1f.k.GpMLViQr4C3OxJWhfpSHZ4ZmxN5i/0blaY.Pg10n7UG', 'trainer', 1, 'active'),
('Shin Jiro Tenebro', 'shinjiro.t@versogym.com', '$2y$10$a5Mis1f.k.GpMLViQr4C3OxJWhfpSHZ4ZmxN5i/0blaY.Pg10n7UG', 'trainer', 1, 'active')
ON DUPLICATE KEY UPDATE password=VALUES(password), role = VALUES(role);

-- Link the new user accounts to the existing trainer profiles
-- This assumes Allynah is trainer ID 1 and Shin Jiro is trainer ID 2
UPDATE trainers SET user_id = (SELECT id FROM users WHERE email = 'allynah.m@versogym.com') WHERE id = 1;
UPDATE trainers SET user_id = (SELECT id FROM users WHERE email = 'shinjiro.t@versogym.com') WHERE id = 2;

-- NEW: Set the profile pictures for the default trainers to make them visible on the frontend.
UPDATE users SET picture = 'img/trainer-1.jpg' WHERE email = 'allynah.m@versogym.com';
UPDATE trainers SET picture = 'img/trainer-1.jpg' WHERE id = 1;
-- For the second trainer, we can use the generic avatar as their default picture.
UPDATE users SET picture = 'img/trainer-2.jpg' WHERE email = 'shinjiro.t@versogym.com';
UPDATE trainers SET picture = 'img/trainer-2.jpg' WHERE id = 2;

-- NEW: Create the default admin user with a local password
-- The password for this account is '@l03e1t3'.
-- The hash was generated using PHP's password_hash() function.
INSERT INTO users (fullname, email, password, role, email_verified, account_status, oauth_provider) VALUES
('VERSOGYM Admin', 'sversogym@gmail.com', '$2y$10$x0XRoasivf/5t5z2XWggDeUGXobd05/eqN28ZBWA2BWvbZvPJFArq', 'admin', 1, 'active', 'local')
ON DUPLICATE KEY UPDATE
    password = VALUES(password),
    oauth_provider = VALUES(oauth_provider);

-- FIX: Add the missing 'plans' table required by the payment API.
CREATE TABLE IF NOT EXISTS plans (
    id INT AUTO_INCREMENT PRIMARY KEY,
    plan_id_string VARCHAR(128) NOT NULL,
    plan_name VARCHAR(255) NOT NULL,
    price DECIMAL(10, 2) NOT NULL,
    duration_interval VARCHAR(32) NOT NULL COMMENT 'ISO 8601 duration format, e.g., P1Y, P1M, P2W',
    description TEXT DEFAULT NULL,
    is_active TINYINT NOT NULL DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_plan_id_string (plan_id_string)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- 2. Populate the table with your existing plans
INSERT INTO plans (plan_id_string, plan_name, price, duration_interval, description)
VALUES
    ('yearly_membership', 'Yearly Membership', 850.00, 'P1Y', 'Exclusive gym membership perks for one year.'),
    ('1_week_package', '1 Week Package', 850.00, 'P1W', 'Includes personalized coaching sessions and full gym access for one week.'),
    ('2_weeks_package', '2 Weeks Package', 1700.00, 'P2W', 'Twice the time, twice the results — full coaching support for two weeks.'),
    ('1_month_package', '1 Month Package', 3500.00, 'P1M', 'A complete month of coaching guidance and gym training.'),
    ('gym_1_week', '1 Week Gym Access', 850.00, 'P1W', 'Gym access for one week.'),
    ('gym_2_weeks', '2 Weeks Gym Access', 1700.00, 'P2W', 'Gym access for two weeks, plus one free visit.'),
    ('gym_1_month', '1 Month Gym Access', 3500.00, 'P1M', 'Gym access for one month, plus four free visits.'),
    -- FIX: Add coaching session packages to the plans table for consistency
    ('single_session', 'Single Session', 150.00, 'P0D', 'A single coaching session.'),
    ('coaching_1_week', '1 Week Coaching Package', 600.00, 'P1W', 'One week of coaching sessions.'),
    ('coaching_2_weeks', '2 Weeks Coaching Package', 1200.00, 'P2W', 'Two weeks of coaching sessions.'),
    ('coaching_1_month', '1 Month Coaching Package', 2500.00, 'P1M', 'One month of coaching sessions.')
ON DUPLICATE KEY UPDATE
    plan_name = VALUES(plan_name),
    price = VALUES(price),
    duration_interval = VALUES(duration_interval),
    description = VALUES(description);

-- NEW: Refunds Table to log all refund transactions
-- NEW: Table for trainer ratings
CREATE TABLE IF NOT EXISTS trainer_ratings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    trainer_id INT NOT NULL,
    user_id INT NOT NULL,
    rating INT NOT NULL CHECK (rating >= 1 AND rating <= 5),
    feedback TEXT,
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    is_featured TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_booking_rating (booking_id),
    FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
    FOREIGN KEY (trainer_id) REFERENCES trainers(id) ON DELETE CASCADE,
FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS refunds (
    id INT AUTO_INCREMENT PRIMARY KEY,
    payment_id INT NOT NULL,
    paymongo_refund_id VARCHAR(255) NOT NULL,
    amount DECIMAL(10, 2) NOT NULL,
    reason VARCHAR(255) NOT NULL,
    notes TEXT,
    admin_user_id INT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE CASCADE,
    FOREIGN KEY (admin_user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_paymongo_refund_id (paymongo_refund_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
    
ALTER TABLE payments
ADD COLUMN refunded_amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER amount;


ALTER TABLE payments
ADD COLUMN proof_of_payment_path VARCHAR(255) NULL DEFAULT NULL AFTER reference_no;

CREATE TABLE IF NOT EXISTS student_proofs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    proof_type ENUM('payment', 'student') NOT NULL,
    proof_path VARCHAR(512) NOT NULL,
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- Done.