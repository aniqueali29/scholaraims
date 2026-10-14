<?php
return [
    'subject' => 'Permanent student removal code - {{institution_name}}',
    'title' => 'Confirm permanent student removal',
    'intro' => 'A permitted user requested permanent removal of a student and all associated operational records.',
    'rows' => [
        'Student' => '{{student_name}}',
        'Roll number' => '{{roll_no}}',
        'Verification code' => '{{otp}}',
        'Valid for' => '{{expires_in}}',
    ],
    'note' => 'Use this code only if you authorized this irreversible action. The code cannot be reused.',
];
