<?php
declare(strict_types=1); // This must be the very first statement

// config.php - Project-wide configuration and helper functions.

// Load Composer's autoloader
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/backend/status_helper.php';

// Load environment variables from .env file
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();

// Validate essential environment variables
$dotenv->required([
    'BASE_URL',
    'PAYMONGO_SECRET_KEY',
    'WEBHOOKS_SECRET_KEY',
    'PAYMONGO_RETURN_URL',
    'PAYMONGO_PUBLIC_KEY',
    'GOOGLE_CLIENT_ID',
    'GOOGLE_CLIENT_SECRET'
])->notEmpty();

// --- Site Configuration ---
define('BASE_URL', $_ENV['BASE_URL'] ?? 'http://localhost');
define('APP_ENV', strtolower((string)($_ENV['APP_ENV'] ?? 'production')));
define('APP_DEBUG', filter_var($_ENV['APP_DEBUG'] ?? (APP_ENV === 'local' ? 'true' : 'false'), FILTER_VALIDATE_BOOLEAN));

// --- Google OAuth Configuration ---
define('GOOGLE_CLIENT_ID', $_ENV['GOOGLE_CLIENT_ID'] ?? '');
define('GOOGLE_CLIENT_SECRET', $_ENV['GOOGLE_CLIENT_SECRET'] ?? '');
if (!function_exists('buildGoogleRedirectUriFromRequest')) {
    function buildGoogleRedirectUriFromRequest(): string
    {
        $isHttps = (
            (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
        );

        $scheme = $isHttps ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? (parse_url(BASE_URL, PHP_URL_HOST) ?: 'localhost');

        $scriptName = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
        $basePath = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
        $basePath = ($basePath === '.' || $basePath === '/') ? '' : $basePath;

        return $scheme . '://' . $host . $basePath . '/google_callback.php';
    }
}

$googleRedirectMode = strtolower(trim((string)($_ENV['GOOGLE_REDIRECT_MODE'] ?? 'auto')));
$googleRedirectFixed = trim((string)($_ENV['GOOGLE_REDIRECT_URI'] ?? ''));

if ($googleRedirectMode === 'fixed' && $googleRedirectFixed !== '') {
    define('GOOGLE_REDIRECT_URI', $googleRedirectFixed);
} elseif ($googleRedirectMode === 'auto') {
    define('GOOGLE_REDIRECT_URI', buildGoogleRedirectUriFromRequest());
} else {
    define('GOOGLE_REDIRECT_URI', rtrim(BASE_URL, '/') . '/google_callback.php');
}

// --- SMTP Configuration ---
if (!defined('SMTP_HOST')) define('SMTP_HOST', $_ENV['SMTP_HOST'] ?? '');
if (!defined('SMTP_PORT')) define('SMTP_PORT', (int)$_ENV['SMTP_PORT'] ?? 465);
if (!defined('SMTP_USERNAME')) define('SMTP_USERNAME', $_ENV['SMTP_USERNAME'] ?? '');
if (!defined('SMTP_PASSWORD')) define('SMTP_PASSWORD', $_ENV['SMTP_PASSWORD'] ?? '');
if (!defined('SMTP_FROM_EMAIL')) define('SMTP_FROM_EMAIL', $_ENV['SMTP_FROM_EMAIL'] ?? '');
if (!defined('SMTP_FROM_NAME')) define('SMTP_FROM_NAME', $_ENV['SMTP_FROM_NAME'] ?? '');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Database Credentials --- (For local XAMPP setup)
if (!defined('DB_HOST')) define('DB_HOST', $_ENV['DB_HOST'] ?? 'localhost');
if (!defined('DB_PORT')) define('DB_PORT', (int)($_ENV['DB_PORT'] ?? 3306));
if (!defined('DB_USERNAME')) define('DB_USERNAME', $_ENV['DB_USERNAME'] ?? 'root');
if (!defined('DB_PASSWORD')) define('DB_PASSWORD', $_ENV['DB_PASSWORD'] ?? '');
if (!defined('DB_NAME')) define('DB_NAME', $_ENV['DB_NAME'] ?? 'versogym');

// --- PayMongo Configuration ---
if (!defined('PAYMONGO_RETURN_URL')) {
    define('PAYMONGO_RETURN_URL', $_ENV['PAYMONGO_RETURN_URL'] ?? (rtrim(BASE_URL, '/') . '/backend/paymongo/paymongo_success.php'));
}
if (!defined('PAYMONGO_PUBLIC_KEY')) define('PAYMONGO_PUBLIC_KEY', $_ENV['PAYMONGO_PUBLIC_KEY'] ?? '');
if (!defined('WEBHOOKS_SECRET_KEY')) define('WEBHOOKS_SECRET_KEY', $_ENV['WEBHOOKS_SECRET_KEY'] ?? '');

// Uploads config (avatars)
if (!defined('AVATARS_DIR')) define('AVATARS_DIR', __DIR__ . '/uploads/avatars'); // server filesystem path
// Compute a web-accessible base path from the current script name (handles subfolder deployments)
if (!defined('AVATAR_URL_PATH')) {
    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
    $basePath = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
    $basePath = ($basePath === '.' || $basePath === '/') ? '' : $basePath;
    define('AVATAR_URL_PATH', $basePath . '/uploads/avatars'); // web-accessible path
}
// NEW: Student Proofs Uploads
if (!defined('STUDENT_PROOF_DIR')) define('STUDENT_PROOF_DIR', __DIR__ . '/uploads/student_proofs');
if (!defined('STUDENT_PROOF_URL_PATH')) {
    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
    $basePath = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
    $basePath = ($basePath === '.' || $basePath === '/') ? '' : $basePath;
    define('STUDENT_PROOF_URL_PATH', $basePath . '/uploads/student_proofs');
}
if (!defined('STUDENT_DISCOUNT_PERCENTAGE')) define('STUDENT_DISCOUNT_PERCENTAGE', 0.15); // 15% discount
if (!defined('GEMINI_API_KEY')) define('GEMINI_API_KEY', $_ENV['GEMINI_API_KEY'] ?? ''); 
// Error reporting (development)
error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

/**
 * Returns a mysqli connection. Uses exceptions for errors.
 * Supports SSL for external hosts like Aiven.
 *
 * @return mysqli
 * @throws Exception
 */
if (!function_exists('getDbConnection')) {
    function getDbConnection(): mysqli
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

        try {
            $conn = new mysqli(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_NAME, DB_PORT);
            $conn->set_charset('utf8mb4');
            return $conn;
        } catch (mysqli_sql_exception $e) {
            error_log('DB Connection Error: ' . $e->getMessage());
            // Throw a generic exception so calling code can handle display-friendly messages
            throw new Exception('Database connection failed.');
        }
    }
}

/**
 * Clean input for safe output/DB usage (not a replacement for prepared statements).
 *
 * @param string|null $value
 * @return string
 */
if (!function_exists('clean_input')) {
    function clean_input($data)
    {
        // sanitize a string for DB usage (we also use prepared statements)
        return htmlspecialchars(trim((string)$data), ENT_QUOTES, 'UTF-8');
    }
}
/**
 * Generate a CSRF token and store in session.
 *
 * @return string
 */


/**
 * Is user logged in?
 *
 * @return bool
 */
if (!function_exists('is_logged_in')) {
    function is_logged_in(): bool
    {
        return !empty($_SESSION['user_id']);
    }
}

/**
 * Require login helper (redirects to login.php if not logged in).
 *
 * @return void
 */
if (!function_exists('require_login')) {
    function require_login(): void
    {
        if (!is_logged_in()) {
            header('Location: login.php');
            exit();
        }
    }
}

/**
 * Save a data URL (base64) image to the avatars directory and return the web path.
 * Returns null on failure.
 *
 * Usage: $path = save_profile_image($dataUrl, $userId);
 *
 * @param string $dataUrl
 * @param int|null $userId
 * @return string|null
 */
if (!function_exists('save_profile_image')) {
    function save_profile_image(string $dataUrl, ?int $userId = null): ?string
    {
        // Validate data url
        if (strpos($dataUrl, 'data:') !== 0) return null;
        if (!preg_match('#^data:image/([a-zA-Z0-9+]+);base64,#', $dataUrl, $m)) return null;
        $ext = strtolower($m[1]);
        // normalize common types
        if ($ext === 'jpeg') $ext = 'jpg';
        if (!in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'], true)) return null;

        // Decode base64 payload
        $parts = explode(',', $dataUrl, 2);
        if (count($parts) !== 2) return null;
        $data = base64_decode($parts[1]);
        if ($data === false) return null;

        // Ensure target directory exists
        $dir = AVATARS_DIR;
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
                error_log('Failed to create avatars directory: ' . $dir);
                return null;
            }
        }

        // Build a safe filename
        $timestamp = time();
        $uid = $userId ? intval($userId) : rand(1000, 9999);
        $filename = sprintf('avatar_%d_%d.%s', $uid, $timestamp, $ext);
        $filePath = rtrim($dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $filename;

        // Write file
        $written = @file_put_contents($filePath, $data);
        if ($written === false) {
            error_log('Failed to write avatar file: ' . $filePath);
            return null;
        }

        // Return a web-accessible path (consistent with other code expecting /uploads/avatars/...)
        $webPath = rtrim(AVATAR_URL_PATH, '/') . '/' . $filename;
        return $webPath;
    }
}

/**
 * Returns a configured PayMongo client instance.
 *
 * @return \Paymongo\PaymongoClient|null
 */
if (!function_exists('get_paymongo_client')) {
    function get_paymongo_client(): ?\Paymongo\PaymongoClient
    {
        $secretKey = $_ENV['PAYMONGO_SECRET_KEY'] ?? null;
        if (empty($secretKey)) {
            error_log('PayMongo secret key is not configured.');
            return null;
        }

        return new \Paymongo\PaymongoClient($secretKey);
    }
}