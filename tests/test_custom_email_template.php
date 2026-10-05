<?php

require_once __DIR__ . '/../includes/Mail/MailTemplate.php';

function custom_email_template_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$data = [
    'institution_name' => 'Jinnah Polytechnic Institute',
    'subject' => 'New Notification from ScholarAIMS',
    'message_html' => "Anique Ali\n1st Year B\n26-AI-28 <script>alert('x')</script>",
];

$override = [
    'subject' => '{{subject}}',
    'intro' => '{{message_html}}',
    'note' => 'This message was sent by {{institution_name}}.',
    'button_text' => '',
    'button_url' => '',
];

foreach ([null, $override] as $templateOverride) {
    $rendered = MailTemplate::render('custom_notification', $data, $templateOverride);
    $html = $rendered['html'];

    custom_email_template_assert(
        str_contains($html, "Anique Ali<br />\n1st Year B<br />\n26-AI-28"),
        'Custom notification line breaks were not rendered as HTML breaks.'
    );
    custom_email_template_assert(
        !str_contains($html, '&lt;br /&gt;'),
        'Custom notification exposed literal escaped break tags.'
    );
    custom_email_template_assert(
        str_contains($html, '&lt;script&gt;alert(&#039;x&#039;)&lt;/script&gt;'),
        'Custom notification content was not safely escaped.'
    );
    custom_email_template_assert(
        !str_contains($html, "<script>alert('x')</script>"),
        'Custom notification allowed executable message HTML.'
    );
    custom_email_template_assert(
        $rendered['subject'] === 'New Notification from ScholarAIMS',
        'Custom notification subject was not rendered correctly.'
    );
}

echo "Custom email template tests passed.\n";
