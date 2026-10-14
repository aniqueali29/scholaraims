<?php
return [
    'subject' => 'Fee invoice #{{invoice_id}} - {{institution_name}}',
    'title' => 'Fee invoice generated',
    'intro' => 'A fee invoice has been generated for {{student_name}}.',
    'rows' => [
        'Student' => '{{student_name}}',
        'Roll No' => '{{roll_no}}',
        'Invoice' => '#{{invoice_id}}',
        'Description' => '{{invoice_title}}',
        'Original invoice' => '{{original_amount}}',
        'Paid to date' => '{{paid_amount}}',
        'Balance due now' => '{{balance_amount}}',
        'Due date' => '{{due_date}}',
    ],
    'button_url' => '{{login_url}}',
    'button_text' => 'View invoice',
    'note' => 'Please arrange payment before the due date to avoid late charges.',
];
