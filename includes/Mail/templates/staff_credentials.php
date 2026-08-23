<?php
return [
    'subject' => 'Your staff account - {{institution_name}}',
    'title' => 'Staff account created',
    'intro' => 'An administrator created a staff account for you. Set your password using the secure one-time link below.',
    'rows' => [
        'Name' => '{{name}}',
        'Role' => '{{role}}',
        'Username' => '{{username}}',
        'Email' => '{{email}}',
        'Link expires' => '{{expires_in}}',
    ],
    'button_url' => '{{setup_url}}',
    'button_text' => 'Set password',
    'note' => 'For security, ScholarAIMS never sends staff passwords by email. If this link expires, ask your administrator to send a new one.',
];
