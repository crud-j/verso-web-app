<?php

if (!function_exists('e')) {
    /**
     * Escape HTML special characters in a string to prevent XSS attacks.
     *
     * @param  string|null  $value
     * @return string
     */
    function e(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('get_plan_features')) {
    function get_plan_features(string $planName): array
    {
        $planName = strtolower($planName);
        switch ($planName) {
            case 'basic membership':
                return ['Access to gym facilities', 'Basic workout plans'];
            case 'premium membership':
                return ['Access to gym facilities', 'Advanced workout plans', 'Group classes', 'Personal trainer consultation (1/month)'];
            case 'vip membership':
                return ['All Premium features', 'Unlimited personal training sessions', 'Nutritional guidance', 'Exclusive workshops'];
            case 'personal training session':
                return ['One-on-one personal training session'];
            // Add other plans as needed
            default:
                return ['General gym access']; // Default features for unrecognized plans
        }
    }
}