<?php
// google_callback.php
require_once __DIR__ . '/backend/config.php'; // Use the backend config for Google credentials
require_once __DIR__ . '/backend/notification_helper.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!function_exists('send_email')) {
    require_once __DIR__ . '/mailer.php';
}

error_log("--- Google Callback Start ---");
error_log("GET params: " . print_r($_GET, true));

$oauthAction = (string)($_SESSION['google_oauth_action'] ?? 'login');
$returnPage = $oauthAction === 'register' ? 'register.php' : 'login.php';

if (isset($_GET['error'])) {
    $googleError = (string)($_GET['error_description'] ?? $_GET['error']);
    header('Location: ' . $returnPage . '?error=google_oauth&msg=' . urlencode($googleError));
    exit();
}

if (!isset($_GET['code'])) {
    error_log("Google Callback Error: No 'code' parameter found in GET request.");
    header('Location: ' . $returnPage . '?error=google_oauth&msg=' . urlencode('Authorization code not found.'));
    exit();
}
error_log("Google Callback: Authorization code received: " . $_GET['code']);

if (isset($_SESSION['google_oauth_state']) && isset($_GET['state'])) {
    if (!hash_equals((string)$_SESSION['google_oauth_state'], (string)$_GET['state'])) {
        error_log('Google Callback Error: Invalid OAuth state.');
        header('Location: ' . $returnPage . '?error=google_oauth&msg=' . urlencode('Invalid OAuth state. Please try again.'));
        exit();
    }
}

$client = new Google_Client();
$client->setClientId(GOOGLE_CLIENT_ID);
$client->setClientSecret(GOOGLE_CLIENT_SECRET);
$client->setRedirectUri((string)($_SESSION['google_oauth_redirect_uri'] ?? GOOGLE_REDIRECT_URI));

try {
    error_log("Google Callback: Attempting to fetch access token with auth code.");
    $token = $client->fetchAccessTokenWithAuthCode(trim($_GET['code']));
    error_log("Google Callback: Token fetch response: " . print_r($token, true));

    if (isset($token['error'])) {
        throw new Exception('Error fetching access token: ' . ($token['error_description'] ?? $token['error']));
    }

    $client->setAccessToken($token);
    error_log("Google Callback: Access token set successfully.");

    $oauth2 = new Google\Service\Oauth2($client);
    error_log("Google Callback: Fetching user info from Google.");
    $userInfo = $oauth2->userinfo->get();

    error_log("Google Callback: User info received: " . print_r($userInfo, true));
    $conn = getDbConnection();

    $oauth_provider = 'google';
    $oauth_uid = $userInfo->id;
    $fullname = $userInfo->name;
    $email = $userInfo->email;
    $picture = $userInfo->picture;

    error_log("Google Callback: Checking for existing user with oauth_uid: " . $oauth_uid);
    $stmt = $conn->prepare("SELECT id, fullname, email, role, email_verified FROM users WHERE oauth_provider = ? AND oauth_uid = ?");
    $stmt->bind_param('ss', $oauth_provider, $oauth_uid);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();

    if ($user) {
        // --- USER EXISTS ---
        error_log("Google Callback: User found with ID: " . $user['id'] . ". Updating details and logging in.");
        $user_id = (int)$user['id'];
        // Update their name and picture in case it changed on Google
        $update_stmt = $conn->prepare("UPDATE users SET fullname = ?, picture = ?, email_verified = 1 WHERE id = ?");
        $update_stmt->bind_param('ssi', $fullname, $picture, $user_id);
        $update_stmt->execute();
        $update_stmt->close();

        // If admin, redirect directly to admin dashboard
        if ($user['role'] === 'admin') {
            $_SESSION['user_id'] = $user_id;
            $_SESSION['user_fullname'] = $fullname;
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_picture'] = $picture;
            $_SESSION['role'] = $user['role'];
            $_SESSION['oauth_provider'] = 'google';
            $_SESSION['login_time'] = time();
            header('Location: admindash.php');
            exit();
        }

        $_SESSION['user_id'] = $user_id;
        $_SESSION['user_fullname'] = $fullname;
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_picture'] = $picture;
        $_SESSION['role'] = $user['role'];
        $_SESSION['oauth_provider'] = 'google';
        $_SESSION['login_time'] = time();

        $redirect_url = $user['role'] === 'admin' ? 'admindash.php' : 'customerdash.php';
        header('Location: ' . $redirect_url);
        exit();

    } else {
        // --- NEW USER OR LINKING ACCOUNT ---
        error_log("Google Callback: No user found with oauth_uid. Checking by email: " . $email);
        $stmt = $conn->prepare("SELECT id, fullname, role, email_verified FROM users WHERE email = ?");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $user_by_email = $result->fetch_assoc();
        $stmt->close();

        $user_role = ($email === 'sversogym@gmail.com') ? 'admin' : 'customer';

        if ($user_by_email) {
            // --- LINK TO EXISTING ACCOUNT ---
            error_log("Google Callback: Found existing local account with email. Linking Google account to user ID: " . $user_by_email['id']);
            $is_admin_email = ($email === 'sversogym@gmail.com');
            $user_id = (int) $user_by_email['id'];
            if ($is_admin_email) {
                // For the admin, only update Google-specific fields, NEVER the password.
                $update_stmt = $conn->prepare("UPDATE users SET oauth_uid = ?, picture = ?, email_verified = 1 WHERE id = ?");
                $update_stmt->bind_param('ssi', $oauth_uid, $picture, $user_id);
            } else {
                $update_stmt = $conn->prepare("UPDATE users SET oauth_provider = 'google', oauth_uid = ?, fullname = ?, picture = ?, email_verified = 1 WHERE id = ?");
                $update_stmt->bind_param('ssssi', $oauth_uid, $fullname, $picture, $user_id);
            }
            $update_stmt->execute();
            $update_stmt->close();

            // If admin, redirect directly to admin dashboard
            if ($user_by_email['role'] === 'admin') {
                $_SESSION['user_id'] = $user_id;
                $_SESSION['user_fullname'] = $fullname;
                $_SESSION['user_email'] = $email;
                $_SESSION['user_picture'] = $picture;
                $_SESSION['role'] = $user_by_email['role'];
                $_SESSION['oauth_provider'] = 'google';
                $_SESSION['login_time'] = time();
                header('Location: admindash.php');
                exit();
            }

            $_SESSION['user_id'] = $user_id;
            $_SESSION['user_fullname'] = $fullname;
            $_SESSION['user_email'] = $email;
            $_SESSION['user_picture'] = $picture;
            $_SESSION['role'] = $user_by_email['role']; // Keep existing role
            $_SESSION['oauth_provider'] = 'google';
            $_SESSION['login_time'] = time();

            $redirect_url = $user_by_email['role'] === 'admin' ? 'admindash.php' : 'customerdash.php';
            header('Location: ' . $redirect_url);
            exit();

        } else {
            // --- CREATE NEW USER ---
            if ($user_role === 'admin') {
                // Admin account: auto-verify and log in
                error_log("Google Callback: Creating new ADMIN user with email: " . $email . ". Auto-verifying.");
                $stmt = $conn->prepare("INSERT INTO users (oauth_provider, oauth_uid, fullname, email, picture, role, email_verified, created_at, membership_status, account_status) VALUES (?, ?, ?, ?, ?, ?, 1, NOW(), 'active', 'active')");
                $stmt->bind_param('ssssss', $oauth_provider, $oauth_uid, $fullname, $email, $picture, $user_role);
                if (!$stmt->execute()) {
                    throw new Exception('Failed to create new admin user: ' . $stmt->error);
                }
                $user_id = (int)$stmt->insert_id;
                $stmt->close();

                $_SESSION['user_id'] = $user_id;
                $_SESSION['user_fullname'] = $fullname;
                $_SESSION['user_email'] = $email;
                $_SESSION['user_picture'] = $picture;
                $_SESSION['role'] = $user_role;
                $_SESSION['oauth_provider'] = 'google';
                $_SESSION['login_time'] = time();
                // create_notification($conn, 1, 'new_user', "A new ADMIN user, {$fullname}, has registered via Google.", 'admin', 'person_add', ['link' => 'customers']);
                header('Location: admindash.php');
                exit();
            } else {
                // Customer account: proceed with verification flow
                error_log("Google Callback: No existing account. Creating new CUSTOMER user with email: " . $email);
                $stmt = $conn->prepare("INSERT INTO users (oauth_provider, oauth_uid, fullname, email, picture, role, email_verified, created_at, membership_status, account_status) VALUES (?, ?, ?, ?, ?, ?, 0, NOW(), 'pending_verification', 'pending')");
                $stmt->bind_param('ssssss', $oauth_provider, $oauth_uid, $fullname, $email, $picture, $user_role);
                if (!$stmt->execute()) {
                    throw new Exception('Failed to create new user: ' . $stmt->error);
                }
                $user_id = (int)$stmt->insert_id;
                $stmt->close();
                
                $code = rand(10, 99);
                $token = bin2hex(random_bytes(16));
                $expiry = time() + 3600; // 1 hour expiry
                $v_stmt = $conn->prepare("INSERT INTO google_verifications (user_id, code, token, expiry) VALUES (?, ?, ?, ?)");
                $v_stmt->bind_param('iisi', $user_id, $code, $token, $expiry);
                $v_stmt->execute();
                $v_stmt->close();

                // Send verification email (existing logic)
                require_once __DIR__ . '/backend/email_templates.php';
                $verify_url = rtrim(BASE_URL, '/') . '/verify_google.php?token=' . $token . '&code=' . $code;
                $email_subject = 'Confirm Your Account for Verso Gym';
                $email_body = get_google_verification_template($fullname, $code, $verify_url);
                $email_html = get_email_base_template($email_subject, $email_body);
                try {
                    send_email($email, $fullname, $email_subject, $email_html, "Your Verso Gym verification code is {$code}.");
                } catch (Exception $e) {
                    error_log("Google Callback: Failed to send verification email to {$email}. Error: " . $e->getMessage());
                }

                // Set session variables for the verification page, including the token
                $_SESSION['user_id'] = $user_id;
                $_SESSION['user_fullname'] = $fullname;
                $_SESSION['user_email'] = $email;
                $_SESSION['user_picture'] = $picture;
                $_SESSION['role'] = $user_role;
                $_SESSION['gauth_verification_code'] = $code;
                $_SESSION['gauth_verification_email'] = $email;
                $_SESSION['gauth_verification_token'] = $token; // Store token for AJAX verification

                error_log("Google Callback: New user created with ID: " . $user_id . ". Redirecting to verification page.");
                notify_all_admins($conn, 'new_user', "A new user, {$fullname}, has registered via Google and is pending verification.", 'System', 'person_add', ['link' => 'customers']);
                $conn->close();
                header('Location: verify_gauth_code.php');
                exit();
            }
        }
    }

} catch (Exception $e) {
    error_log('Google Callback FATAL Error: ' . $e->getMessage() . "\nStack Trace:\n" . $e->getTraceAsString());
    header('Location: ' . $returnPage . '?error=google_oauth&msg=' . urlencode($e->getMessage()));
    exit();
}
?>