<?php
return [
    'subject' => 'Backup restore code - {{institution_name}}',
    'title' => 'Backup restore verification',
    'intro' => 'A system restore was requested. Use this code only if you started the restore process.',
    'rows' => [
        'Backup file' => '{{filename}}',
        'Verification code' => '{{otp}}',
        'Valid for' => '{{expires_in}}',
    ],
    'note' => 'If you did not request this restore, change your password and contact support immediately.',
];
