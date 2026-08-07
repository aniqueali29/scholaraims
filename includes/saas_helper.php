<?php
/**
 * SaaS Helper Functions
 * Handles plan limits and subscription logic.
 */

function checkStudentLimit($conn, $institution_id) {
    // Ported to Standalone: All limitations removed.
    return [
        'allowed' => true,
        'limit' => 999999, 
        'current' => 0, // Current count doesn't matter if allowed is true
        'plan' => 'unlimited'
    ];
}
?>
