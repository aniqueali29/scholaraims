<?php
return [
    'subject' => 'Admission confirmed - {{roll_no}}',
    'title' => 'Admission confirmed',
    'intro' => 'Congratulations, {{name}}. Your admission is confirmed and your student account is ready.',
    'rows' => [
        'Student' => '{{name}}',
        'Roll number' => '{{roll_no}}',
        'Username' => '{{username}}',
        'Link expires' => '{{expires_in}}',
    ],
    'button_url' => '{{setup_url}}',
    'button_text' => 'Set portal password',
    'note' => 'For security, no password is included in this email. Ask the admission office for a fresh link if this one expires.',
];
