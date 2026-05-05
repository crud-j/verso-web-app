<?php
/**
 * auth_google.php
 * Handles the entire Google OAuth2 flow.
 * 1. Initiates the authentication request to Google.
 * 2. Handles the callback from Google after user authorization.
 */

session_start();
require_once __DIR__ . '/backend/config.php';

// Ensure the Google API client is available
if (!file_exists(__DIR__ . '/vendor/autoload.php')) {
    // Redirect back with an error if the library is missing
    header('Location: register.php?error=' . urlencode('google_auth_unavailable'));
    exit;
}
require_once __DIR__ . '/vendor/autoload.php';

$client = new Google_Client();
$client->setClientId(GOOGLE_CLIENT_ID);
$client->setClientSecret(GOOGLE_CLIENT_SECRET);
$client->setRedirectUri(GOOGLE_REDIRECT_URI);
$client->addScope('email');
$client->addScope('profile');
$client->setPrompt('select_account');
$client->setAccessType('online');

// Step 1: Handle the login initiation
if (isset($_GET['action']) && in_array($_GET['action'], ['login', 'register'], true)) {
    $oauthAction = (string)$_GET['action'];
    $oauthState = bin2hex(random_bytes(16));

    $_SESSION['google_oauth_state'] = $oauthState;
    $_SESSION['google_oauth_action'] = $oauthAction;
    $_SESSION['google_oauth_redirect_uri'] = GOOGLE_REDIRECT_URI;

    $client->setState($oauthState);
    $auth_url = $client->createAuthUrl();
    header('Location: ' . filter_var($auth_url, FILTER_SANITIZE_URL));
    exit();
}

// If no action or code, redirect to login
header('Location: login.php');
exit();

?>