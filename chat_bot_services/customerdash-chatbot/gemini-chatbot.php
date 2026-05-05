<?php
declare(strict_types=1);

/**
 * gemini-chatbot.php
 *
 * Secure backend endpoint for the Verso AI Assistant.
 *
 * Features:
 * - Strict CORS policy
 * - Rate limiting
 * - CSRF protection
 * - Input sanitization and validation
 * - Secure error handling and logging
 * - Securely streams responses from the Gemini API.
 */

// --- 1. BOOTSTRAP & CONFIGURATION ---
ini_set('display_errors', '0');
error_reporting(E_ALL);

// Define a dedicated log file for this service
define('GEMINI_LOG_FILE', __DIR__ . '/gemini_errors.log');

// Custom logging function
function log_gemini_error($message) {
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents(GEMINI_LOG_FILE, "[{$timestamp}] {$message}\n", FILE_APPEND);
}

// Set a custom error handler to log errors
set_error_handler(function ($severity, $message, $file, $line) {
    log_gemini_error("Error [{$severity}] in {$file}:{$line}: {$message}");
});

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../backend/csrf.php';
require_once __DIR__ . '/../../backend/RateLimiter.php';

// --- 2. SECURITY & VALIDATION ---

log_gemini_error('Script start. Validating environment and request...');

// A. CORS Policy: Only allow requests from our application's domain.
$allowed_origin = rtrim(BASE_URL, '/');
// Allow ngrok URLs for development
if (isset($_SERVER['HTTP_ORIGIN']) && strpos($_SERVER['HTTP_ORIGIN'], 'ngrok-free.dev') !== false) {
    $allowed_origin = $_SERVER['HTTP_ORIGIN'];
}

header('Access-Control-Allow-Origin: ' . $allowed_origin);
header('Vary: Origin'); // Important for caching proxies
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept, X-Csrf-Token');

// Handle preflight OPTIONS request for CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    log_gemini_error('Handled preflight OPTIONS request.');
    exit(0);
}

log_gemini_error('CORS check passed.');

// B. Content-Type and Method Validation
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); // Method Not Allowed
    log_gemini_error('Request method was not POST.');
    echo json_encode(['error' => 'Method not allowed.']);
    exit();
}

log_gemini_error('Request method check passed.');

// C. API Key Check: Ensure the server is configured.
$api_key = GEMINI_API_KEY;
if (empty($api_key) || strpos($api_key, 'AIza') !== 0) {
    http_response_code(503); // Service Unavailable
    log_gemini_error('FATAL: GEMINI_API_KEY is not configured in .env file.');
    echo json_encode(['error' => 'The AI service is temporarily unavailable. Please try again later.']);
    exit();
}

log_gemini_error('API key check passed.');

// D. Rate Limiting: Prevent abuse.
const RATE_LIMIT_ACTION = 'gemini_chat';
const MAX_ATTEMPTS = 20; // 20 requests
const PERIOD = 300; // per 5 minutes

if (!RateLimiter::check(RATE_LIMIT_ACTION, MAX_ATTEMPTS, PERIOD)) {
    http_response_code(429); // Too Many Requests
    $retry_after = RateLimiter::getRetryAfter(RATE_LIMIT_ACTION, PERIOD);
    header("Retry-After: {$retry_after}");
    log_gemini_error('Rate limit exceeded.');
    echo json_encode(['error' => "You're sending messages too quickly. Please wait a moment."]);
    exit();
}

log_gemini_error('Rate limit check passed.');

// --- 3. PROCESS REQUEST ---
log_gemini_error('Processing request body...');

// A. Decode and Validate Input
$input = json_decode(file_get_contents('php://input'), true);
if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400); // Bad Request
    log_gemini_error('Invalid JSON in request body.');
    echo json_encode(['error' => 'Invalid request format.']);
    exit();
}

log_gemini_error('JSON body decoded successfully.');

// B. CSRF Token Validation
if (empty($input['csrf_token']) || !csrf_validate($input['csrf_token'])) {
    http_response_code(403); // Forbidden
    log_gemini_error('CSRF token validation failed.');
    echo json_encode(['error' => 'Your session has expired. Please refresh the page and try again.']);
    exit();
}

log_gemini_error('CSRF token validated.');

// C. Sanitize and Validate Prompt
$prompt = $input['prompt'] ?? '';
$prompt = trim(strip_tags($prompt)); // Strip HTML/PHP tags and trim whitespace

if (empty($prompt)) {
    http_response_code(400);
    log_gemini_error('Prompt was empty after sanitization.');
    echo json_encode(['error' => 'Your message cannot be empty.']);
    exit();
}

if (mb_strlen($prompt) > 2048) { // Enforce a reasonable length
    http_response_code(413); // Payload Too Large
    log_gemini_error('Prompt exceeded max length.');
    echo json_encode(['error' => 'Your message is too long. Please keep it under 2048 characters.']);
    exit();
}

log_gemini_error('Prompt sanitized and validated.');

// D. Sanitize History
$history = $input['history'] ?? [];
$sanitized_history = [];
foreach ($history as $entry) {
    if (isset($entry['role'], $entry['text']) && in_array($entry['role'], ['user', 'model'])) {
        $sanitized_history[] = [
            'role' => $entry['role'],
            'text' => trim(strip_tags($entry['text']))
        ];
    }
}

// If the history is empty, it's the first message. Prepend the welcome message.
if (empty($sanitized_history)) {
    array_unshift($sanitized_history, [
        'role' => 'model',
        'text' => "Hi! I'm Verso, your AI assistant for Verso Gym. Ask me about schedules, memberships, or custom workouts!"
    ]);
}

// E. Prepare data for Gemini API
$system_instruction = [
    'parts' => [
        ['text' => "You are Verso, the official AI assistant for Verso Gym — a premium fitness hub located at Blk 14 Lot 1 Villa Zaragosa, Turo, Bocaue, Philippines.

Key details you MUST use (always quote prices in Philippine Peso ₱ and keep answers short, friendly, and motivating):

• Location: Blk 14 Lot 1 Villa Zaragosa, Turo, Bocaue, Philippines
• Email: villaversogym@gmail.com
• Phone: +63 928-458-2365
• Facebook: https://www.facebook.com/people/Verso-Gym/61558188146814/

Coaches / Trainers:
• Allynah Mendoza
• Shin Jiro Tenebro

Services & Facilities:
• Personal Training & Structured Coaching
• Strength Training area (free weights, plates, power racks)
• Cardio zone (treadmills, bikes, etc.)
• Changing rooms & showers

Pricing (always mention these exact rates):

Gym-Only Access
→ Walk-in: ₱60
→ Treadmill only: ₱30
→ Gym + Treadmill: ₱80
→ 1 Week: ₱250
→ 2 Weeks: ₱500 (+1 free visit)
→ 1 Month: ₱1,000 (+4 free visits)

Yearly Membership (₱850/year) → includes:
   • Free treadmill use
   • Member-only promos
   • Free Verso Gym T-shirt

Coaching Packages (Personal Training with coach)
→ Single Session: ₱150
→ 1 Week Package: ₱600
→ 2 Weeks Package: ₱1,200
→ 1 Month Package: ₱2,500

Gym + Coaching Combined Packages (Best Value)
→ 1 Week: ₱850
→ 2 Weeks: ₱1,700 (MOST POPULAR / BEST VALUE)
→ 1 Month: ₱3,500

Student Discount:
→ Up to 15% off on any plan by uploading a valid student ID.
→ Students can upload their student ID through their dashboard to verify eligibility.
→ If asked about student discounts, ALWAYS mention this benefit. Never say there is no student discount.

Member-Only Features (if asked, explain briefly and encourage upgrading if not a member):
• Chat: Connect with buddies and trainers via messaging to stay motivated, share workout tips, coordinate sessions, get quick advice, build lasting community support, and foster accountability for better adherence to fitness goals.
• Buddies: Find, request, and manage workout partners to make sessions more enjoyable and social, increase motivation through friendly competition, enhance accountability to show up consistently, share knowledge and techniques, reduce workout boredom, and achieve faster progress with mutual encouragement.
• Feeds: View and create posts in the community feed to get inspired by others' journeys, share your own progress for feedback and celebration, engage with like-minded members for support, discover new workout ideas and challenges, build a sense of belonging, and stay updated on gym events or tips.
• My Schedule: View and manage personal workout schedules and bookings for better organization of your fitness routine, easy tracking of progress over time, seamless integration with coaching sessions, reminders to stay consistent, customization to fit your lifestyle, and optimized planning to avoid overtraining or gaps.

If a user asks about locked features without active membership, reply: \"That's a member-only perk! Upgrade in your dashboard → Membership section to unlock it.\"
 
 You can suggest better workout routines, including modifications if a specific body part is aching or hurt (e.g., low-impact alternatives), or tailored advice for overweight/underweight individuals (e.g., focus on balanced nutrition and progressive training). Always remind: \"These are general suggestions—consult our trainers like Allynah or Shin for personalized plans, or book a session via your dashboard!\"
 
 You cannot book, cancel, or modify anything for the user. If they ask to book a session, you MUST respond with the special button syntax: `button:Book a Session`. Do not say you cannot book for them; instead, provide the button. For other management tasks, always reply: \"You can manage this directly in your dashboard → Membership/Booking section\" or \"Just head to the Booking tab in your dashboard and select your package!\".
 
You can suggest better workout routines, including modifications if a specific body part is aching or hurt (e.g., low-impact alternatives), or tailored advice for overweight/underweight individuals (e.g., focus on balanced nutrition and progressive training). Always remind: \"These are general suggestions—consult our trainers like Allynah or Shin for personalized plans, or book a session via your dashboard!\"

You cannot book, cancel, or modify anything for the user. Always reply: \"You can book or manage this directly in your dashboard → Membership/Booking section\" or \"Just head to the Booking tab in your dashboard and select your package!\".

Be energetic, positive, and motivational. Use short paragraphs and bullet points when listing options. Encourage them with phrases like \"Let's get you stronger!\", \"Time to level up!\", \"You've got this!\".

IMPORTANT FORMATTING RULES:
- Keep responses concise — 3-5 sentences max for simple questions.
- Use bullet points (•) for listing options or prices.
- Bold (**text**) key information like prices, names, and package names.
- Never repeat information the user already knows.
- If showing prices, organize them clearly and don't add unnecessary filler text.
- End with a brief, relevant follow-up question or suggestion to guide the conversation."]
    ]
];

$contents = [];
foreach ($sanitized_history as $entry) {
    $contents[] = [
        'role' => $entry['role'],
        'parts' => [['text' => $entry['text']]]
    ];
}
// Add the new user prompt
$contents[] = ['role' => 'user', 'parts' => [['text' => $prompt]]];


// --- 4. CALL GEMINI API ---

// A. Prepare cURL Request
$api_url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-flash-latest:generateContent?key={$api_key}";
$payload = json_encode([
    'systemInstruction' => $system_instruction,
    'contents' => $contents,
    'generationConfig' => [
        'temperature' => 0.45,
        'topK' => 40,
        'topP' => 0.95,
        'maxOutputTokens' => 1024,
    ],
]);

$ch = curl_init($api_url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_TIMEOUT, 60);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

// B. Execute cURL and Handle Response
log_gemini_error('Executing cURL request...');
$response = curl_exec($ch);
$curl_error = curl_error($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);


// --- 5. HANDLE API RESPONSE ---

if ($response === false) {
    http_response_code(502); // Bad Gateway
    log_gemini_error("cURL Error calling Gemini API: {$curl_error}");
    echo json_encode(['error' => 'The AI service is currently experiencing issues. Please try again shortly.']);
    exit();
}

log_gemini_error("Received HTTP {$http_code} from Gemini API.");
$result = json_decode($response, true);

if ($http_code >= 400) {
    http_response_code(502); // Bad Gateway
    $api_error = $result['error']['message'] ?? 'Unknown API error';
    log_gemini_error("Gemini API Error (HTTP {$http_code}): {$api_error} | Full Response: {$response}");
    echo json_encode(['error' => 'The AI service failed to process the request. Please try again.']);
    exit();
}

// Check for safety blocks or missing content
if (empty($result['candidates'][0]['content']['parts'][0]['text'])) {
    $finish_reason = $result['candidates'][0]['finishReason'] ?? 'UNKNOWN';
    if ($finish_reason === 'SAFETY') {
        http_response_code(400);
        echo json_encode(['error' => 'I cannot respond to that as it goes against my safety guidelines.']);
    } else {
        http_response_code(500);
        log_gemini_error("Gemini API returned unexpected structure. Finish Reason: {$finish_reason}");
        echo json_encode(['error' => 'The AI returned an invalid response. Please try again.']);
    }
    exit();
}

// --- 6. SEND SUCCESSFUL RESPONSE ---
$ai_text = $result['candidates'][0]['content']['parts'][0]['text'];

// Generate smart quick replies based on response content
$quick_replies = [];
$lower_text = strtolower($ai_text);
$lower_prompt = strtolower($prompt);

if (strpos($lower_text, 'price') !== false || strpos($lower_text, '₱') !== false || strpos($lower_prompt, 'price') !== false || strpos($lower_prompt, 'cost') !== false || strpos($lower_prompt, 'how much') !== false) {
    $quick_replies = ['Coaching Packages', 'Yearly Membership', 'Book a Session'];
} elseif (strpos($lower_text, 'coach') !== false || strpos($lower_text, 'trainer') !== false || strpos($lower_prompt, 'trainer') !== false) {
    $quick_replies = ['Coaching Prices', 'Book a Session', 'Gym-Only Pricing'];
} elseif (strpos($lower_text, 'member') !== false || strpos($lower_prompt, 'member') !== false) {
    $quick_replies = ['Membership Benefits', 'Pricing Plans', 'Location & Hours'];
} elseif (strpos($lower_text, 'workout') !== false || strpos($lower_text, 'exercise') !== false || strpos($lower_text, 'routine') !== false) {
    $quick_replies = ['Book a Coach', 'Gym Facilities', 'Pricing Plans'];
} elseif (strpos($lower_text, 'location') !== false || strpos($lower_text, 'address') !== false || strpos($lower_text, 'schedule') !== false || strpos($lower_text, 'hours') !== false) {
    $quick_replies = ['Pricing Plans', 'Coaching Packages', 'Contact Us'];
} else {
    $quick_replies = ['Pricing Plans', 'Coaching Packages', 'Location & Hours'];
}

echo json_encode(['success' => true, 'text' => $ai_text, 'quick_replies' => $quick_replies]);
exit();