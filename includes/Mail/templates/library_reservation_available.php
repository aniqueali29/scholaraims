<?php
return [
    'subject' => 'Reserved book available - {{institution_name}}',
    'title' => 'Your reserved book is ready',
    'intro' => 'Hello {{patron_name}}, your reserved library book is now available for collection.',
    'rows' => [
        'Book' => '{{book_title}}',
        'Hold window' => '{{holding_hours}} hours',
        'Collect before' => '{{expires_at}}',
    ],
    'button_url' => '{{library_url}}',
    'button_text' => 'Open library portal',
    'note' => 'Please collect this book from the library desk before the holding window expires.',
];
