<?php
return [
    'subject' => 'Your staff password was reset - {{institution_name}}',
    'title' => 'Password reset by administrator',
    'intro' => '{{admin_name}} reset your staff account password. Your old password has been disabled. Use the secure one-time link below to set a new password.',
    'rows' => [
        'Name' => '{{name}}',
        'Email' => '{{email}}',
        'Link expires' => '{{expires_in}}',
    ],
    'button_url' => '{{reset_url}}',
    'button_text' => 'Set new password',
    'note' => 'For security, ScholarAIMS never sends passwords by email. If this link expires, ask your administrator to send a new reset link.',
];
