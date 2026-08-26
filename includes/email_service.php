<?php

require_once __DIR__ . '/Mail/MailService.php';

/**
 * Backward-compatible name for the centralized mail module.
 * New code should prefer MailService directly.
 */
class EmailService extends MailService
{
}
