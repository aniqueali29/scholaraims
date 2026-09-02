<?php
return [
    'subject' => 'Overdue library book - {{institution_name}}',
    'title' => 'Library book overdue',
    'intro' => 'Hello {{patron_name}}, our records show that this library book is now overdue.',
    'rows' => [
        'Book' => '{{book_title}}',
        'Due date' => '{{due_date}}',
    ],
    'button_url' => '{{library_url}}',
    'button_text' => 'Open library portal',
    'note' => 'Please return this book to the library desk as soon as possible to avoid further penalties.',
];
