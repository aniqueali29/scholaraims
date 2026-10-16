<?php

return [
    'subject' => 'Verify your new student email',
    'eyebrow' => '{{institution_name}} account security',
    'title' => 'Confirm your email address',
    'intro' => 'Use this one-time code to verify your new email address.',
    'rows' => [
        'Verification code' => '{{otp}}',
        'Expires in' => '{{expires_in}}',
    ],
    'note' => 'If you did not request this change, ignore this email. Your current email will remain unchanged.',
];
