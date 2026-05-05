<?php

if (!function_exists('e')) {
    function e($str)
    {
        return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('get_email_base_template')) {
    /**
     * Wraps content in a consistent, branded HTML email template.
     */
    function get_email_base_template(string $subject, string $body_content): string
    {
        $subject_esc = e($subject);
        $base_url = defined('BASE_URL') ? BASE_URL : 'http://localhost';

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{$subject_esc}</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; line-height: 1.6; color: #333; background-color: #f4f4f7; margin: 0; padding: 20px; }
        .container { max-width: 600px; margin: 0 auto; background-color: #ffffff; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .header { background-color: #FF4500; color: #ffffff; padding: 20px; text-align: center; }
        .header h1 { margin: 0; font-size: 24px; }
        .content { padding: 30px; }
        .content p { margin: 0 0 15px; }
        .footer { background-color: #f9f9f9; color: #888; padding: 20px; text-align: center; font-size: 12px; }
        .button { display: inline-block; background-color: #FF4500; color: #ffffff; padding: 12px 25px; border-radius: 5px; text-decoration: none; font-weight: bold; }
        .code-box { background-color: #f0f0f0; border: 1px solid #ddd; border-radius: 8px; padding: 20px; text-align: center; margin: 20px 0; }
        .code { font-size: 48px; font-weight: bold; letter-spacing: 10px; color: #FF4500; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header"><h1>{$subject_esc}</h1></div>
        <div class="content">
            {$body_content}
        </div>
        <div class="footer">
            <p>&copy; 2024 Verso Gym. All rights reserved.</p>
            <p><a href="{$base_url}">Visit our website</a></p>
        </div>
    </div>
</body>
</html>
HTML;
    }
}

if (!function_exists('get_google_verification_template')) {
    /**
     * Generates the HTML content for the Google verification email.
     */
    function get_google_verification_template(string $fullname, int $code, string $verify_url): string
    {
        $name_esc = e($fullname);
        $url_esc = e($verify_url);

        // Generate 3 other random 2-digit numbers
        $numbers = [$code];
        while (count($numbers) < 4) {
            $randomNum = rand(10, 99);
            if (!in_array($randomNum, $numbers)) {
                $numbers[] = $randomNum;
            }
        }
        shuffle($numbers);

        $number_buttons_html = '';
        foreach ($numbers as $num) {
            if ($num === $code) {
                // This is the correct code, make it a link
                $number_buttons_html .= "<a href=\"{$url_esc}\" style=\"display: inline-block; background-color: #2d3748; color: #fb923c; font-size: 2.5rem; font-weight: 700; padding: 1rem 2rem; border-radius: 0.75rem; text-decoration: none; margin: 5px;\">{$num}</a>";
            } else {
                // These are decoy numbers, not links
                $number_buttons_html .= "<div style=\"display: inline-block; background-color: #2d3748; color: #fb923c; font-size: 2.5rem; font-weight: 700; padding: 1rem 2rem; border-radius: 0.75rem; margin: 5px;\">{$num}</div>";
            }
        }

        return <<<HTML
<p>Hello {$name_esc},</p>
<p>We noticed a sign-up attempt with your Google account at Verso Gym. To confirm your account, please click the number below that matches the one we're showing you on the verification page:</p>
<div class="code-box" style="padding: 20px 0;">
    {$number_buttons_html}
</div>
<p>This confirmation link expires in 1 hour. If it wasn't you, you can safely ignore this email.</p>
<p>Thank you,<br>The Verso Gym Team</p>
HTML;
    }
}

if (!function_exists('get_membership_confirmation_template')) {
    /**
     * Generates the HTML content for a membership confirmation email.
     */
    function get_membership_confirmation_template(string $fullname, string $plan): string
    {
        $name_esc = e($fullname);
        $plan_esc = e($plan);
        $start_date = date('F j, Y');

        return <<<HTML
<p>Hi {$name_esc},</p>
<p>Thank you for your payment. Your <strong>{$plan_esc}</strong> membership is now active starting <strong>{$start_date}</strong>.</p>
<p>You can now access all member features, including the community feed and buddy chat. Explore your dashboard to get started!</p>
<p>If you have any questions, reply to this email or contact our support team.</p>
<p>Welcome to the Verso Gym community!</p>
<p>— The Verso Gym Team</p>
HTML;
    }
}

if (!function_exists('get_membership_pending_template')) {
    /**
     * Generates the HTML content for a membership pending confirmation email.
     */
    function get_membership_pending_template(string $fullname, string $plan, float $amount): string
    {
        $name_esc = e($fullname);
        $plan_esc = e($plan);
        $amount_esc = e(number_format($amount, 2));

        return <<<HTML
<p>Hi {$name_esc},</p>
<p>Thank you for your payment for the <strong>{$plan_esc}</strong> membership (Amount: ₱{$amount_esc}).</p>
<p>Your payment is currently being processed and is awaiting confirmation from our administration team.</p>
<p>We will notify you as soon as your membership is activated. You can check the status of your payment in your dashboard.</p>
<p>If you have any questions, please don't hesitate to contact us.</p>
<p>Thank you,<br>The Verso Gym Team</p>
HTML;
    }
}

if (!function_exists('get_booking_confirmation_template')) {
    /**
     * Generates the HTML content for a booking request confirmation email.
     */
    function get_booking_confirmation_template(string $fullname, string $service_type, string $trainer_name, string $date, string $time): string
    {
        $name_esc = e($fullname);
        $service_esc = e($service_type);
        $trainer_esc = e($trainer_name);
        // Format date and time for readability
        $date_formatted = date('F j, Y', strtotime($date));
        $time_formatted = date('g:i A', strtotime($time));

        return <<<HTML
<p>Hi {$name_esc},</p>
<p>Thank you for your booking request. We have received it and it is now pending confirmation from our team.</p>
<p><strong>Booking Details:</strong></p>
<ul style="list-style-type: none; padding-left: 0;">
    <li><strong>Service:</strong> {$service_esc}</li>
    <li><strong>Trainer:</strong> {$trainer_esc}</li>
    <li><strong>Date:</strong> {$date_formatted}</li>
    <li><strong>Time:</strong> {$time_formatted}</li>
</ul>
<p>You will receive another notification once your booking is confirmed. If you have any questions, please don't hesitate to contact us.</p>
<p>Thank you,<br>The Verso Gym Team</p>
HTML;
    }
}

if (!function_exists('get_booking_status_update_template')) {
    /**
     * Returns the HTML content for a booking status update email.
     *
     * @param string $userName The name of the user.
     * @param string $bookingTitle The title of the booking.
     * @param string $bookingDate The date of the booking.
     * @param string $bookingTime The time of the booking.
     * @param string $status The new status ('Confirmed', 'Declined', 'Cancelled').
     * @param string $trainerName The name of the trainer.
     * @param string|null $notes Additional notes from the admin.
     * @return string The HTML email body.
     */
    function get_booking_status_update_template($userName, $bookingTitle, $bookingDate, $bookingTime, $status, $trainerName, $notes = null) {
        $statusMessage = '';
        $statusColor = '#3498db'; // Default blue

        switch ($status) {
            case 'Confirmed':
                $statusMessage = "We're excited to confirm your upcoming session!";
                $statusColor = '#2ecc71'; // Green
                break;
            case 'Declined':
                $statusMessage = "We're sorry, but we were unable to confirm your booking request at this time.";
                $statusColor = '#e74c3c'; // Red
                break;
            case 'Cancelled':
                $statusMessage = "Your booking has been successfully cancelled as per your request.";
                $statusColor = '#f39c12'; // Orange
                break;
        }

        $notesHtml = '';
        if ($notes) {
            $notesHtml = "<p style='margin-top: 15px; padding-top: 15px; border-top: 1px solid #dddddd;'><strong>Notes from the team:</strong><br>" . nl2br(htmlspecialchars($notes)) . "</p>";
        }

        return "<p>Hi " . e($userName) . ",</p>
            <p>{$statusMessage}</p>
            <div style='background-color: #f9f9f9; border-left: 5px solid {$statusColor}; padding: 15px; margin: 20px 0;'><h3 style='margin-top: 0; color: #333;'>Booking Details</h3><p><strong>Session:</strong> " . e($bookingTitle) . "</p><p><strong>Trainer:</strong> " . e($trainerName) . "</p><p><strong>Date:</strong> " . e($bookingDate) . "</p><p><strong>Time:</strong> " . e($bookingTime) . "</p><p><strong>Status:</strong> <strong style='color: {$statusColor};'>" . e($status) . "</strong></p></div>
            {$notesHtml}
            <p>If you have any questions, feel free to contact us.</p>
            <p>See you at the gym!<br>The Verso Gym Team</p>";
    }
}

function get_forgot_email_template($fullname, $email)
{
    return "
        <p>Hello {$fullname},</p>
        <p>A request was made to recover the email associated with your Verso Gym account.</p>
        <p>The email address for your account is: <strong>{$email}</strong></p>
        <p>If you did not make this request, you can safely ignore this email.</p>
        <p>Thank you,<br>The Verso Gym Team</p>
    ";
}

function get_forgot_password_template($fullname, $reset_link)
{
    return "
        <p>Hello {$fullname},</p>
        <p>We received a request to reset your password for your Verso Gym account. Please click the link below to set a new password:</p>
        <p style='text-align: center; margin: 20px 0;'>
            <a href='{$reset_link}' style='background-color: #f97316; color: white; padding: 12px 24px; text-decoration: none; border-radius: 8px; font-weight: bold;'>Reset Your Password</a>
        </p>
        <p>This link is valid for 1 hour. If you did not request a password reset, please ignore this email or contact support if you have concerns.</p>
        <p>If you're having trouble with the button, you can copy and paste this URL into your browser:</p>
        <p><a href='{$reset_link}'>{$reset_link}</a></p>
        <p>Thank you,<br>The Verso Gym Team</p>
    ";
}

function get_email_base_template_old($subject, $body_content)
{
    return "
        <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; border: 1px solid #ddd; border-radius: 8px; overflow: hidden;'>
            <div style='background-color: #f97316; color: white; padding: 20px; text-align: center;'>
                <h1 style='margin: 0; font-size: 24px;'>Verso Gym</h1>
            </div>
            <div style='padding: 20px;'>
                <h2 style='color: #f97316;'>{$subject}</h2>
                {$body_content}
            </div>
            <div style='background-color: #f2f2f2; color: #888; padding: 15px; text-align: center; font-size: 12px;'>
                <p>&copy; " . date('Y') . " Verso Gym. All rights reserved.</p>
            </div>
        </div>
    ";
}
