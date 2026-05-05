<?php
// backend/shared_functions.php

/**
 * Returns an array of features for a given membership plan.
 * This function is used by both customerdash.php and admindash.php
 * to display plan details consistently.
 *
 * @param string $plan_name The name of the membership plan.
 * @return array An array of strings, each representing a feature.
 */
function get_plan_features($plan_name) {
    $plan_name = strtolower($plan_name);
    $features = [];

    if (strpos($plan_name, 'yearly membership') !== false) {
        $features = [
            'Free treadmill use',
            'Access to member-only promos',
            'Free Verso Gym T-shirt',
            'Full gym access',
            'Priority booking for sessions'
        ];
    } elseif (strpos($plan_name, '1 week package') !== false) {
        $features = [
            '1 week personalized coaching',
            'Full gym access for 1 week',
            'Basic meal plan guidance'
        ];
    } elseif (strpos($plan_name, '2 weeks package') !== false) {
        $features = [
            '2 weeks personalized coaching',
            'Full gym access for 2 weeks',
            'Intermediate meal plan guidance',
            'Progress tracking'
        ];
    } elseif (strpos($plan_name, '1 month package') !== false) {
        $features = [
            '1 month personalized coaching',
            'Full gym access for 1 month',
            'Advanced meal plan guidance',
            'Detailed progress reports',
            'Priority access to new classes'
        ];
    } else {
        $features = ['Access to gym facilities', 'Basic support'];
    }
    return $features;
}