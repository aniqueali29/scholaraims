<?php
return [
    'subject' => 'Session deletion code - {{institution_name}}',
    'title' => 'Confirm session deletion',
    'intro' => 'A request was made to permanently delete an academic session. Use this code only if you started that action.',
    'rows' => [
        'Verification code' => '{{otp}}',
        'Valid for' => '{{expires_in}}',
    ],
    'note' => 'Deleting a session can remove related academic data. Do not share this code with anyone.',
];
