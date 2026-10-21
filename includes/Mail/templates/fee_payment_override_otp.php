<?php
return [
    'subject' => 'Exceptional payment authorization code - {{institution_name}}',
    'title' => 'Confirm exceptional payment amount',
    'intro' => 'A permitted user requested authorization to collect more than the selected voucher balance.',
    'rows' => [
        'Student' => '{{student_name}}',
        'Roll number' => '{{roll_no}}',
        'Voucher' => '{{voucher_reference}}',
        'Verification code' => '{{otp}}',
        'Valid for' => '{{expires_in}}',
    ],
    'note' => 'Use this code only if you authorized the exceptional payment. Any excess is allocated to this student’s other outstanding vouchers in the same session.',
];
