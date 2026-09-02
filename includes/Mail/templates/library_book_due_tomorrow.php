<?php
return [
    'subject' => 'Library book due tomorrow - {{institution_name}}',
    'title' => 'Library book due tomorrow',
    'intro' => 'Hello {{patron_name}}, this is a friendly reminder that your library book is due tomorrow.',
    'rows' => [
        'Book' => '{{book_title}}',
        'Due date' => '{{due_date}}',
    ],
    'button_url' => '{{library_url}}',
    'button_text' => 'Open library portal',
    'note' => 'Please return the book on time to avoid overdue fines.',
];
