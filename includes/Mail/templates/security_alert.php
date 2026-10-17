<?php
return [
    'subject' => '[{{severity}}] Security alert - {{alert_type}}',
    'eyebrow' => 'ScholarAIMS Security Center',
    'title' => '{{alert_type}}',
    'intro' => 'ScholarAIMS detected activity that may require a Super Administrator review.',
    'rows' => [
        'Severity' => '{{severity}}',
        'Account' => '{{account}}',
        'IP address' => '{{ip_address}}',
        'Approximate location' => '{{location}}',
        'Device' => '{{device}}',
        'Occurrences' => '{{occurrences}}',
        'Last detected' => '{{detected_at}}',
    ],
    'button_text' => 'Review Security Center',
    'button_url' => '{{button_url}}',
    'note' => 'IP-based location is approximate. Review the evidence before revoking access or taking account action.',
];
