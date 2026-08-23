<?php
return [
    'subject' => 'Password reset code - {{institution_name}}',
    'title' => 'Password reset code',
    'intro' => 'Use this one-time code to continue resetting your password.',
    'rows' => [
        'Verification code' => '{{otp}}',
        'Valid for' => '{{expires_in}}',
    ],
    'note' => 'Do not share this code. If you did not request a password reset, ignore this email and keep your account secure.',
];
