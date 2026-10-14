<?php
return [
    'subject' => 'Concession approval required - {{request_number}}',
    'title' => 'Concession approval required',
    'intro' => 'Hello {{approver_name}}, a fee concession request has been assigned to you for review.',
    'rows' => [
        'Request' => '{{request_number}}',
        'Student' => '{{student_name}}',
        'Roll number' => '{{roll_no}}',
        'Concession' => '{{concession_type}}',
    ],
    'button_url' => '{{approval_url}}',
    'button_text' => 'Open My Approvals',
    'note' => 'Any assigned approver may finalize this request. Please review the case before making a decision.',
];
