<?php
return [
    'subject' => 'Seat reserved - {{provisional_reference}}',
    'title' => 'Your seat is reserved',
    'intro' => 'Hello {{name}}, your provisional admission seat has been reserved. Complete the required payments before the deadline below.',
    'rows' => [
        'Reference' => '{{provisional_reference}}',
        'Program' => '{{program_title}}',
        'Reservation expires' => '{{reservation_expires}}',
    ],
    'button_url' => '{{challan_url}}',
    'button_text' => 'View admission challans',
    'note' => 'This link contains the admission fee and first tuition challan that are due now.',
];
