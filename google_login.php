<?php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/backend/config.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
	session_start();
}

$client = new Google_Client();
$client->setClientId(GOOGLE_CLIENT_ID);
$client->setClientSecret(GOOGLE_CLIENT_SECRET);
$client->setRedirectUri(GOOGLE_REDIRECT_URI);
$client->addScope('email');
$client->addScope('profile');
$client->setPrompt('select_account');
$client->setAccessType('online');

$oauthState = bin2hex(random_bytes(16));
$_SESSION['google_oauth_state'] = $oauthState;
$_SESSION['google_oauth_action'] = 'login';
$_SESSION['google_oauth_redirect_uri'] = GOOGLE_REDIRECT_URI;
$client->setState($oauthState);

$authUrl = $client->createAuthUrl();
header('Location: ' . filter_var($authUrl, FILTER_SANITIZE_URL));
exit();
?>