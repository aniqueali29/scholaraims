<?php
return [
    'subject' => 'Application approved - {{institution_name}}',
    'title' => 'Application approved',
    'intro' => 'Congratulations, {{name}}. Your application has been approved and your student account is ready. Set your password using the secure link below.',
    'rows' => [
        'Student' => '{{name}}',
        'Username' => '{{username}}',
        'Link expires' => '{{expires_in}}',
    ],
    'button_url' => '{{setup_url}}',
    'button_text' => 'Set password',
    'note' => 'For security, passwords are not sent by email. If this link expires, ask the institute office to send a new one.',
];
