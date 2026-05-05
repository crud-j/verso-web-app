<?php
// chat_bot_services/public-homepage-chatbot/vance-chatbot.php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../backend/csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') exit(json_encode(['error' => 'Invalid']));

$input = json_decode(file_get_contents('php://input'), true);
$prompt = trim(strip_tags($input['prompt'] ?? ''));
$persona = in_array($input['persona'] ?? '', ['vance', 'aly']) ? $input['persona'] : 'vance';

// Quick exit for empty prompt
if (empty($prompt)) exit(json_encode(['text' => "Hey! Ready to level up?"]));

// --- 1. SYSTEM KNOWLEDGE BASE (Extracted from your index.php & database structure) ---
$gym_data = "
**BASIC INFO:**
- **Gym Name:** Verso Gym (VersoGym)
- **Hours:** 8:00 AM to 9:00 PM, Monday to Saturday. (Closed Sundays).
- **Address:** Blk 14 Lot 1 Villa Zaragosa, Turo, Bocaue, Philippines.
- **Contact:** 0928-438-2365 | villaversogym@gmail.com
- **Google Map URL:** https://www.google.com/maps/search/?api=1&query=Verso+Gym+Villa+Zaragosa+Bocaue

**PRICING (Non-Members / Walk-ins):**
- Walk-in (Gym Use): ₱60
- Treadmill Only: ₱30
- Gym + Treadmill: ₱80
- 1 Week Access: ₱250
- 2 Weeks Access: ₱500 (+1 free visit)
- 1 Month Access: ₱1,000 (+4 free visits)

**COACHING PACKAGES (Requires Booking):**
- Single Session: ₱150
- 1 Week Coaching: ₱600
- 2 Weeks Coaching: ₱1,200
- 1 Month Coaching: ₱2,500

**MEMBERSHIP (Best Value):**
- **Yearly Membership:** ₱850 / year.
- **Perks:** Free T-Shirt, Free Treadmill use, Member dashboard access, Community feed access.

**TRAINERS:**
1. **Allynah Mendoza**: Strength & Conditioning.
2. **Shin Jiro Tenebro**: High-Intensity Training.

**POLICIES:**
- **Student Discount:** 15% OFF for verified students (Requires ID upload in dashboard).
- **Payment:** GCash only.
- **Refunds:** 100% refund if the trainer is unavailable.
";

// --- 2. SPECIFIC INSTRUCTION FOR LOCATION & HOURS ---
$trigger_instruction = "
IMPORTANT RULE: If the user asks about 'Location', 'Address', 'Where are you', 'Opening Hours', 'Time', or 'When are you open', you MUST ignore your persona slightly and output EXACTLY this message format:

\"We're ready to welcome you in here, visit now! Our gym is at Blk 14 Lot 1 Villa Zaragosa, Turo, Bocaue. Open Mon-Sat, 8AM-9PM.
<br><br>
Here's the exact location: <a href='https://www.google.com/maps/search/?api=1&query=Verso+Gym+Villa+Zaragosa+Bocaue' target='_blank' style='color:#ff4500; text-decoration:underline;'>View on Google Maps</a>\"
";

// --- 3. PERSONA DEFINITIONS ---
$base_instruction = "You are an AI assistant for VersoGym. Use the data provided below. Do not make up prices. If the user asks to book or join, use the markdown `button:Book Now` or `button:Join Membership`.
Output valid HTML for links if needed.
";

if ($persona === 'vance') {
    $system_role = "You are **Vance**, the Head Coach AI. You are energetic, direct, and focused on gains and efficiency. Keep answers short and punchy. " . $base_instruction;
} else {
    $system_role = "You are **Aly**, the Member Success AI. You are warm, encouraging, and empathetic. You use emojis occasionally. " . $base_instruction;
}

// Combine all context
$full_system_prompt = $system_role . "\n\n" . $trigger_instruction . "\n\n--- GYM DATA ---\n" . $gym_data;

// --- 4. CALL GEMINI API ---
$messages = [
    ["role" => "system", "parts" => [["text" => $full_system_prompt]]],
    ["role" => "user", "parts" => [["text" => $prompt]]]
];

$ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent?key=" . GEMINI_API_KEY);
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POSTFIELDS => json_encode(["contents" => $messages]),
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_TIMEOUT => 15
]);

$response = curl_exec($ch);
curl_close($ch);

$data = json_decode($response, true);
$raw_text = $data['candidates'][0]['content']['parts'][0]['text'] ?? "I'm having trouble lifting that request. Try again?";

// --- 5. POST-PROCESSING FOR QUICK REPLIES ---
// (Gemini creates the text, we manually attach relevant quick replies based on keywords to ensure consistency)
$quick_replies = [];

// Determine smart quick replies based on the response content
if (stripos($raw_text, 'price') !== false || stripos($raw_text, '₱') !== false) {
    $quick_replies = ["Student Discount?", "Book a Coach", "Join Membership"];
} elseif (stripos($raw_text, 'location') !== false || stripos($raw_text, 'map') !== false) {
    $quick_replies = ["Opening Hours", "Pricing", "Book a Session"];
} elseif (stripos($raw_text, 'coach') !== false || stripos($raw_text, 'train') !== false) {
    $quick_replies = ["Trainer Profiles", "Pricing", "Book Now"];
} else {
    $quick_replies = ["Pricing", "Location", "Coaching"];
}

echo json_encode(['text' => $raw_text, 'quick_replies' => $quick_replies]);
?>