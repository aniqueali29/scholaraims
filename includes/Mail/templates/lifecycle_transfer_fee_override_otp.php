<?php
return [
    'subject' => 'Transfer fee edit code - {{institution_name}}',
    'title' => 'Confirm transfer fee change',
    'intro' => 'A permitted user requested authorization to change the fee for a student lifecycle transfer.',
    'rows' => [
        'Action' => '{{transfer_type}}',
        'Student' => '{{student_name}}',
        'Roll number' => '{{roll_no}}',
        'Verification code' => '{{otp}}',
        'Valid for' => '{{expires_in}}',
    ],
    'note' => 'Use this code only if you authorized the fee change. The code is limited to this student and transfer type.',
];
