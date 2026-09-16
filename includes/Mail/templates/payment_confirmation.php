<?php
return [
    'subject' => 'Payment received - Invoice #{{invoice_id}}',
    'title' => 'Payment received',
    'intro' => 'A payment has been recorded for {{student_name}}.',
    'rows' => [
        'Student' => '{{student_name}}',
        'Invoice' => '#{{invoice_id}}',
        'Description' => '{{invoice_title}}',
        'Amount paid' => '{{amount_paid}}',
        'Status' => '{{status}}',
        'Date' => '{{payment_date}}',
    ],
    'button_url' => '{{login_url}}',
    'button_text' => 'View invoice',
    'note' => 'Please keep this email as a payment confirmation for your records.',
];
