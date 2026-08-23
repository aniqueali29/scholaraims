<?php
return [
    'subject' => 'Your staff account - {{institution_name}}',
    'title' => 'Staff account created',
    'intro' => 'An administrator created a staff account for you. Use the details below to sign in.',
    'rows' => [
        'Name' => '{{name}}',
        'Role' => '{{role}}',
        'Username' => '{{username}}',
        'Email' => '{{email}}',
        'Temporary password' => '{{temporary_password}}',
    ],
    'button_url' => '{{login_url}}',
    'button_text' => 'Sign in',
    'note' => 'Please change your temporary password after your first login.',
];
