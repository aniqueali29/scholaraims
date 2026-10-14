<?php

require_once __DIR__ . '/SecurityHelper.php';
require_once __DIR__ . '/AddonLicenseService.php';

/**
 * Central policy and persistence boundary for SMS and WhatsApp outbox entries.
 */
class MessagingQueueService {
    private static array $settingsCache = [];
    private const ALLOWED_SOURCES = ['attendance', 'announcement', 'fee', 'custom', 'diagnostic', 'general'];

    public static function enqueue(
        mysqli $conn,
        int $institutionId,
        ?int $studentId,
        string $phone,
        string $message,
        string $mode = 'sms',
        string $source = 'general',
        array $context = []
    ): array {
        if ($institutionId <= 0) {
            return self::failure('INVALID_TENANT', 'A valid institution is required.');
        }
        if (!in_array($mode, ['sms', 'whatsapp'], true)) {
            return self::failure('INVALID_CHANNEL', 'Only SMS or WhatsApp may enter the messaging queue.');
        }
        if (!in_array($source, self::ALLOWED_SOURCES, true)) {
            return self::failure('INVALID_SOURCE', 'Invalid messaging source.');
        }

        $message = trim($message);
        if ($message === '') {
            return self::failure('EMPTY_MESSAGE', 'Message content is required.');
        }
        if (mb_strlen($message) > 1600) {
            return self::failure('MESSAGE_TOO_LONG', 'Message is too long. Maximum length is 1600 characters.');
        }

        $settings = self::settings($conn, $institutionId);
        if ($settings === null || empty($settings['enable_sms'])) {
            return self::failure('MESSAGING_DISABLED', 'SMS and WhatsApp messaging is disabled.');
        }
        $normalizedPhone = self::normalizePhone($phone, (string)($settings['sms_default_country_calling_code'] ?? '92'));
        if ($normalizedPhone === '') {
            return self::failure('INVALID_PHONE', 'Enter a valid phone number with 7 to 15 digits.');
        }
        $configuredMode = ($settings['messaging_mode'] ?? 'sms') === 'whatsapp' ? 'whatsapp' : 'sms';
        if ($mode !== $configuredMode) {
            return self::failure('CHANNEL_DISABLED', 'The selected messaging channel is not active.');
        }
        $providerTemplateId = '';
        if ($mode === 'whatsapp') {
            $providerTemplateId = trim((string)($settings['twilio_whatsapp_content_sid'] ?? ''));
            if (!preg_match('/^HX[0-9a-f]{32}$/i', $providerTemplateId)) {
                return self::failure('WHATSAPP_TEMPLATE_REQUIRED', 'Configure an approved Twilio WhatsApp Content Template SID before queueing WhatsApp messages.');
            }
        }
        $snapshotResult = self::createProviderSnapshot($settings, $mode);
        if (empty($snapshotResult['success'])) {
            return self::failure('PROVIDER_CONFIG_SNAPSHOT_FAILED', 'The active messaging gateway configuration could not be secured for delivery.');
        }
        $provider = (string)$snapshotResult['provider'];
        $providerConfigCiphertext = (string)$snapshotResult['ciphertext'];
        $providerConfigFingerprint = (string)$snapshotResult['fingerprint'];

        $eventKey = (string)($context['event_key'] ?? '');
        $toggleMap = [
            'checkin' => 'enable_sms_checkin',
            'checkout' => 'enable_sms_checkout',
            'absence' => 'enable_sms_absent',
            'announcement' => 'enable_sms_announcement',
            'fees' => 'enable_sms_fees',
        ];
        if (isset($toggleMap[$eventKey]) && empty($settings[$toggleMap[$eventKey]])) {
            return self::failure('EVENT_DISABLED', 'This messaging event is disabled.');
        }

        $segmentInfo = self::calculateSegments($message, $mode);
        $maxSegments = max(1, min(20, (int)($settings['sms_max_segments_per_message'] ?? 6)));
        if ($segmentInfo['segments'] > $maxSegments) {
            return self::failure('SEGMENT_LIMIT_EXCEEDED', "Message requires {$segmentInfo['segments']} segments; the allowed maximum is {$maxSegments}.");
        }

        $recipientPolicy = self::recipientPolicy($conn, $institutionId, $normalizedPhone, $mode);
        if (!empty($recipientPolicy['suppressed'])) {
            return self::failure('RECIPIENT_SUPPRESSED', 'This recipient is suppressed for the selected channel.');
        }
        $legalBasis = self::cleanContext((string)($context['legal_basis'] ?? ''), 32);
        if ($legalBasis === '' && in_array($eventKey, ['checkin', 'checkout', 'absence', 'fees'], true)) {
            $legalBasis = 'legitimate_interest';
        }
        $allowedBases = ['consent', 'contract', 'legal_obligation', 'vital_interest', 'legitimate_interest'];
        if ($legalBasis !== '' && !in_array($legalBasis, $allowedBases, true)) {
            return self::failure('INVALID_CONSENT_BASIS', 'Invalid messaging consent basis.');
        }
        if (!empty($settings['sms_require_consent']) && $legalBasis === '') {
            if (($recipientPolicy['consent_status'] ?? '') !== 'granted') {
                return self::failure('CONSENT_REQUIRED', 'Recipient consent is required for this message.');
            }
            $legalBasis = 'consent';
        }

        $recipientName = '';
        if ($studentId !== null) {
            if ($studentId <= 0) {
                return self::failure('INVALID_RECIPIENT', 'Invalid student recipient.');
            }
            $student = $conn->prepare('SELECT name FROM students WHERE id = ? AND institution_id = ? LIMIT 1');
            if (!$student) return self::failure('DATABASE_ERROR', 'Unable to validate the message recipient.');
            $student->bind_param('ii', $studentId, $institutionId);
            $student->execute();
            $studentRow = $student->get_result()->fetch_assoc();
            $student->close();
            if (!$studentRow) {
                return self::failure('RECIPIENT_TENANT_MISMATCH', 'The selected student does not belong to this institution.');
            }
            $recipientName = self::cleanContext((string)($studentRow['name'] ?? ''), 150);
        }

        $recipientUserId = isset($context['recipient_user_id']) ? (int)$context['recipient_user_id'] : null;
        if ($recipientUserId !== null) {
            if ($recipientUserId <= 0 || $studentId !== null) {
                return self::failure('INVALID_RECIPIENT', 'Invalid staff recipient.');
            }
            $user = $conn->prepare("SELECT name FROM users WHERE id = ? AND institution_id = ? AND role != 'student' LIMIT 1");
            if (!$user) return self::failure('DATABASE_ERROR', 'Unable to validate the message recipient.');
            $user->bind_param('ii', $recipientUserId, $institutionId);
            $user->execute();
            $userRow = $user->get_result()->fetch_assoc();
            $user->close();
            if (!$userRow) {
                return self::failure('RECIPIENT_TENANT_MISMATCH', 'The selected staff member does not belong to this institution.');
            }
            $recipientName = self::cleanContext((string)($userRow['name'] ?? ''), 150);
        }

        $messageUuid = self::uuidV4();
        $businessType = self::cleanContext((string)($context['business_type'] ?? ''), 50);
        $businessId = self::cleanContext((string)($context['business_id'] ?? ''), 100);
        $templateKey = self::cleanContext((string)($context['template_key'] ?? ''), 100);
        $templateVersion = self::cleanContext((string)($context['template_version'] ?? ''), 32);
        $idempotencyKey = null;
        if (!empty($context['idempotency_key'])) {
            $idempotencyKey = hash('sha256', $institutionId . '|' . $mode . '|' . $normalizedPhone . '|' . (string)$context['idempotency_key']);
        } elseif ($businessType !== '' && $businessId !== '') {
            $idempotencyKey = hash('sha256', $institutionId . '|' . $mode . '|' . $normalizedPhone . '|' . $businessType . '|' . $businessId . '|' . $templateKey . '|' . $templateVersion);
        }

        $segments = (int)$segmentInfo['segments'];
        $dailyLimit = max(1, min(1000000, (int)($settings['sms_daily_segment_limit'] ?? 10000)));
        if (!self::reserveDailyQuota($conn, $institutionId, $mode, $segments, $dailyLimit)) {
            return self::failure('DAILY_QUOTA_EXCEEDED', 'The daily messaging segment limit has been reached.');
        }

        $studentValue = $studentId;
        $recipientUserValue = $recipientUserId;
        $priority = max(1, min(9, (int)($context['priority'] ?? 5)));
        $scheduledAt = self::resolveSchedule($settings, $context, $priority);
        if ($scheduledAt === null) {
            self::releaseDailyQuota($conn, $institutionId, $mode, $segments);
            return self::failure('INVALID_SCHEDULE', 'The requested message schedule is invalid.');
        }
        $stmt = $conn->prepare(
            "INSERT INTO sms_queue
             (message_uuid, idempotency_key, institution_id, student_id, recipient_user_id, recipient_name_snapshot, source,
              business_type, business_id, template_key, template_version, provider_template_id,
              provider, provider_config_ciphertext, provider_config_fingerprint,
              phone_number, message, segment_count, consent_basis, messaging_mode, status, priority, scheduled_at)
             VALUES (?, ?, ?, ?, ?, NULLIF(?, ''), ?, NULLIF(?, ''), NULLIF(?, ''), NULLIF(?, ''),
                     NULLIF(?, ''), NULLIF(?, ''), ?, ?, ?, ?, ?, ?, NULLIF(?, ''), ?, 'pending', ?, ?)"
        );
        if (!$stmt) {
            self::releaseDailyQuota($conn, $institutionId, $mode, $segments);
            return self::failure('DATABASE_ERROR', 'Unable to prepare the messaging queue entry.');
        }
        $stmt->bind_param(
            'ssiiissssssssssssissis',
            $messageUuid,
            $idempotencyKey,
            $institutionId,
            $studentValue,
            $recipientUserValue,
            $recipientName,
            $source,
            $businessType,
            $businessId,
            $templateKey,
            $templateVersion,
            $providerTemplateId,
            $provider,
            $providerConfigCiphertext,
            $providerConfigFingerprint,
            $normalizedPhone,
            $message,
            $segments,
            $legalBasis,
            $mode,
            $priority,
            $scheduledAt
        );
        $ok = $stmt->execute();
        $errno = $stmt->errno;
        $stmt->close();

        if (!$ok && $errno === 1062 && $idempotencyKey !== null) {
            self::releaseDailyQuota($conn, $institutionId, $mode, $segments);
            return ['success' => true, 'queued' => false, 'duplicate' => true, 'message_uuid' => null, 'phone' => $normalizedPhone];
        }
        if (!$ok) {
            self::releaseDailyQuota($conn, $institutionId, $mode, $segments);
            return self::failure('DATABASE_ERROR', 'Unable to queue the message.');
        }

        return ['success' => true, 'queued' => true, 'duplicate' => false, 'message_uuid' => $messageUuid, 'phone' => $normalizedPhone, 'segments' => $segments, 'encoding' => $segmentInfo['encoding']];
    }

    public static function normalizePhone(string $phone, string $defaultCountryCallingCode = '92'): string {
        $phone = trim($phone);
        if ($phone === '') return '';
        if (str_starts_with($phone, '00')) $phone = '+' . substr($phone, 2);
        $hasPlus = str_starts_with($phone, '+');
        $digits = preg_replace('/\D/', '', $phone);
        if ($digits === null || $digits === '') return '';

        $defaultCountryCallingCode = preg_replace('/\D/', '', $defaultCountryCallingCode) ?? '';
        if ($defaultCountryCallingCode === '' || strlen($defaultCountryCallingCode) > 4 || str_starts_with($defaultCountryCallingCode, '0')) {
            return '';
        }
        if (!$hasPlus) {
            if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
                $digits = $defaultCountryCallingCode . substr($digits, 1);
            } elseif (!str_starts_with($digits, $defaultCountryCallingCode)) {
                $digits = $defaultCountryCallingCode . $digits;
            }
        }
        if (strlen($digits) < 7 || strlen($digits) > 15 || str_starts_with($digits, '0')) return '';
        return '+' . $digits;
    }

    public static function clearSettingsCache(): void {
        self::$settingsCache = [];
    }

    public static function normalizePhoneForInstitution(mysqli $conn, int $institutionId, string $phone): string {
        $settings = self::settings($conn, $institutionId);
        return self::normalizePhone($phone, (string)($settings['sms_default_country_calling_code'] ?? '92'));
    }

    public static function isAllowedSource(string $source): bool {
        return in_array($source, self::ALLOWED_SOURCES, true);
    }

    public static function createProviderSnapshot(array $settings, string $mode): array {
        $channel = $mode === 'whatsapp' ? 'whatsapp' : 'sms';
        $service = $channel === 'whatsapp' ? 'twilio' : (string)($settings['messaging_service'] ?? 'twilio');
        if (!in_array($service, ['twilio', 'smsgate_cloud', 'smsgate_local'], true)) {
            return ['success' => false];
        }

        if ($service === 'twilio') {
            $isWhatsApp = $channel === 'whatsapp';
            $snapshot = [
                'version' => 1,
                'provider' => 'twilio',
                'service' => 'twilio',
                'channel' => $channel,
                'account_sid' => (string)($isWhatsApp && !empty($settings['twilio_whatsapp_sid']) ? $settings['twilio_whatsapp_sid'] : ($settings['twilio_sid'] ?? '')),
                'token_ciphertext' => (string)($isWhatsApp && !empty($settings['twilio_whatsapp_token']) ? $settings['twilio_whatsapp_token'] : ($settings['twilio_token'] ?? '')),
                'sender' => (string)($isWhatsApp && !empty($settings['twilio_whatsapp_phone']) ? $settings['twilio_whatsapp_phone'] : ($settings['twilio_phone'] ?? '')),
                'content_sid' => $isWhatsApp ? (string)($settings['twilio_whatsapp_content_sid'] ?? '') : '',
            ];
        } else {
            $endpoint = $service === 'smsgate_local'
                ? ((string)($settings['smsgate_local_ip'] ?? '') . ':' . (string)($settings['smsgate_local_port'] ?? '8080'))
                : (string)($settings['smsgate_cloud_url'] ?? 'api.sms-gate.app:443');
            $snapshot = [
                'version' => 1,
                'provider' => 'smsgate',
                'service' => $service,
                'channel' => $channel,
                'endpoint' => $endpoint,
                'username' => (string)($settings['smsgate_username'] ?? ''),
                'password_ciphertext' => (string)($settings['smsgate_password'] ?? ''),
                'device_id' => (string)($settings['smsgate_device_id'] ?? ''),
                'allow_insecure_lan' => !empty($settings['smsgate_allow_insecure_lan']),
            ];
        }

        $json = json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return [
            'success' => true,
            'provider' => $snapshot['provider'],
            'fingerprint' => hash('sha256', $json),
            'ciphertext' => SecurityHelper::encrypt($json),
            'snapshot' => $snapshot,
        ];
    }

    public static function decodeProviderSnapshot(?string $ciphertext, ?string $expectedFingerprint = null): ?array {
        if ($ciphertext === null || trim($ciphertext) === '') return null;
        try {
            $plain = SecurityHelper::decrypt($ciphertext);
            if ($plain === '') return null;
            if ($expectedFingerprint !== null && $expectedFingerprint !== ''
                && !hash_equals($expectedFingerprint, hash('sha256', $plain))) {
                return null;
            }
            $snapshot = json_decode($plain, true, 16, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            return null;
        }
        if (!is_array($snapshot) || (int)($snapshot['version'] ?? 0) !== 1) return null;
        if (!in_array($snapshot['provider'] ?? '', ['twilio', 'smsgate'], true)) return null;
        if (!in_array($snapshot['channel'] ?? '', ['sms', 'whatsapp'], true)) return null;
        return $snapshot;
    }

    public static function calculateSegments(string $message, string $mode = 'sms'): array {
        if ($mode === 'whatsapp') {
            return ['encoding' => 'whatsapp', 'units' => mb_strlen($message), 'segments' => 1];
        }
        $basic = "@ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789 !\"#%&'()*+,-./:;<=>?\n\r_";
        $extended = "^{}\\[~]|";
        $units = 0;
        $gsm = true;
        foreach (mb_str_split($message) as $char) {
            if (str_contains($basic, $char)) {
                $units++;
            } elseif (str_contains($extended, $char) || $char === "\u{20AC}") {
                $units += 2;
            } else {
                $gsm = false;
                break;
            }
        }
        if ($gsm) {
            $size = $units <= 160 ? 160 : 153;
            return ['encoding' => 'gsm7', 'units' => $units, 'segments' => max(1, (int)ceil($units / $size))];
        }
        $units = mb_strlen($message, 'UTF-8');
        $size = $units <= 70 ? 70 : 67;
        return ['encoding' => 'ucs2', 'units' => $units, 'segments' => max(1, (int)ceil($units / $size))];
    }

    public static function setConsent(mysqli $conn, int $institutionId, string $phone, string $channel, string $status, string $source = 'manual', ?string $actorEmail = null): array {
        $phone = self::normalizePhoneForInstitution($conn, $institutionId, $phone);
        if ($institutionId <= 0 || $phone === '' || !in_array($channel, ['sms', 'whatsapp'], true) || !in_array($status, ['granted', 'denied', 'revoked'], true)) {
            return self::failure('CONSENT_INVALID', 'Invalid consent record.');
        }
        $stmt = $conn->prepare(
            "INSERT INTO messaging_consents
             (institution_id, phone_number, channel, status, legal_basis, source, actor_email, granted_at, revoked_at)
             VALUES (?, ?, ?, ?, 'consent', ?, NULLIF(?, ''), IF(? = 'granted', NOW(), NULL), IF(? IN ('denied','revoked'), NOW(), NULL))
             ON DUPLICATE KEY UPDATE status = VALUES(status), source = VALUES(source), actor_email = VALUES(actor_email),
                 granted_at = VALUES(granted_at), revoked_at = VALUES(revoked_at)"
        );
        if (!$stmt) return self::failure('DATABASE_ERROR', 'Unable to save consent.');
        $actorEmail = trim((string)$actorEmail);
        $stmt->bind_param('isssssss', $institutionId, $phone, $channel, $status, $source, $actorEmail, $status, $status);
        $ok = $stmt->execute();
        $stmt->close();
        if ($ok) {
            require_once __DIR__ . '/AuditEventService.php';
            $maskedPhone = (strlen($phone) > 6) ? substr($phone, 0, 3) . '***' . substr($phone, -4) : '***';
            (new AuditEventService($conn))->record([
                'institution_id' => $institutionId,
                'actor_email' => $actorEmail,
                'action_code' => 'MESSAGING_CONSENT_UPDATED',
                'module' => 'communication',
                'target_type' => 'messaging_consent',
                'target_id' => $phone,
                'target_label' => $maskedPhone,
                'outcome' => 'success',
                'severity' => 'notice',
                'retention_class' => 'operational',
                'summary' => "Updated {$channel} consent to '{$status}' for {$maskedPhone}",
                'details' => "Messaging consent for {$channel} updated to status '{$status}'. Source: {$source}.",
                'metadata' => [
                    'channel' => $channel,
                    'status' => $status,
                    'source' => $source,
                    'masked_phone' => $maskedPhone,
                ],
            ]);
            return ['success' => true];
        }
        return self::failure('DATABASE_ERROR', 'Unable to save consent.');
    }

    public static function suppressRecipient(mysqli $conn, int $institutionId, string $phone, string $channel, string $reason, string $source = 'manual', ?string $actorEmail = null): array {
        $phone = self::normalizePhoneForInstitution($conn, $institutionId, $phone);
        $reason = self::cleanContext($reason, 100);
        if ($institutionId <= 0 || $phone === '' || $reason === '' || !in_array($channel, ['sms', 'whatsapp'], true)) {
            return self::failure('SUPPRESSION_INVALID', 'Invalid suppression record.');
        }
        $stmt = $conn->prepare(
            "INSERT INTO messaging_suppressions (institution_id, phone_number, channel, reason, source, actor_email)
             VALUES (?, ?, ?, ?, ?, NULLIF(?, ''))
             ON DUPLICATE KEY UPDATE reason = VALUES(reason), source = VALUES(source), actor_email = VALUES(actor_email), expires_at = NULL"
        );
        if (!$stmt) return self::failure('DATABASE_ERROR', 'Unable to suppress recipient.');
        $actorEmail = trim((string)$actorEmail);
        $stmt->bind_param('isssss', $institutionId, $phone, $channel, $reason, $source, $actorEmail);
        $ok = $stmt->execute();
        $stmt->close();
        if ($ok) {
            require_once __DIR__ . '/AuditEventService.php';
            $maskedPhone = (strlen($phone) > 6) ? substr($phone, 0, 3) . '***' . substr($phone, -4) : '***';
            (new AuditEventService($conn))->record([
                'institution_id' => $institutionId,
                'actor_email' => $actorEmail,
                'action_code' => 'MESSAGING_RECIPIENT_SUPPRESSED',
                'module' => 'communication',
                'target_type' => 'messaging_suppression',
                'target_id' => $phone,
                'target_label' => $maskedPhone,
                'outcome' => 'success',
                'severity' => 'notice',
                'retention_class' => 'operational',
                'summary' => "Suppressed {$channel} recipient {$maskedPhone} ({$reason})",
                'details' => "Recipient suppressed for {$channel}. Reason: {$reason}, Source: {$source}.",
                'metadata' => [
                    'channel' => $channel,
                    'reason' => $reason,
                    'source' => $source,
                    'masked_phone' => $maskedPhone,
                ],
            ]);
            return ['success' => true];
        }
        return self::failure('DATABASE_ERROR', 'Unable to suppress recipient.');
    }

    public static function clearSuppression(mysqli $conn, int $institutionId, string $phone, string $channel, ?string $actorEmail = null): array {
        $phone = self::normalizePhoneForInstitution($conn, $institutionId, $phone);
        if ($institutionId <= 0 || $phone === '' || !in_array($channel, ['sms', 'whatsapp'], true)) {
            return self::failure('SUPPRESSION_INVALID', 'Invalid suppression record.');
        }
        $stmt = $conn->prepare('DELETE FROM messaging_suppressions WHERE institution_id = ? AND phone_number = ? AND channel = ?');
        if (!$stmt) return self::failure('DATABASE_ERROR', 'Unable to clear suppression.');
        $stmt->bind_param('iss', $institutionId, $phone, $channel);
        $ok = $stmt->execute();
        $stmt->close();
        if ($ok) {
            require_once __DIR__ . '/AuditEventService.php';
            $maskedPhone = (strlen($phone) > 6) ? substr($phone, 0, 3) . '***' . substr($phone, -4) : '***';
            (new AuditEventService($conn))->record([
                'institution_id' => $institutionId,
                'actor_email' => $actorEmail,
                'action_code' => 'MESSAGING_SUPPRESSION_CLEARED',
                'module' => 'communication',
                'target_type' => 'messaging_suppression',
                'target_id' => $phone,
                'target_label' => $maskedPhone,
                'outcome' => 'success',
                'severity' => 'notice',
                'retention_class' => 'operational',
                'summary' => "Cleared {$channel} suppression for {$maskedPhone}",
                'details' => "Recipient suppression for {$channel} cleared.",
                'metadata' => [
                    'channel' => $channel,
                    'masked_phone' => $maskedPhone,
                ],
            ]);
            return ['success' => true];
        }
        return self::failure('DATABASE_ERROR', 'Unable to clear suppression.');
    }

    public static function listRecipientPolicies(mysqli $conn, int $institutionId, int $limit = 100): array {
        $limit = max(1, min(250, $limit));
        $stmt = $conn->prepare(
            "SELECT c.phone_number, c.channel, c.status AS consent_status, c.source AS consent_source,
                    c.actor_email, c.updated_at,
                    s.reason AS suppression_reason, s.source AS suppression_source, s.created_at AS suppressed_at
             FROM messaging_consents c
             LEFT JOIN messaging_suppressions s
               ON s.institution_id = c.institution_id AND s.phone_number = c.phone_number AND s.channel = c.channel
              AND (s.expires_at IS NULL OR s.expires_at > NOW())
             WHERE c.institution_id = ?
             UNION ALL
             SELECT s.phone_number, s.channel, NULL, NULL, s.actor_email, s.created_at,
                    s.reason, s.source, s.created_at
             FROM messaging_suppressions s
             LEFT JOIN messaging_consents c
               ON c.institution_id = s.institution_id AND c.phone_number = s.phone_number AND c.channel = s.channel
             WHERE s.institution_id = ? AND c.id IS NULL
               AND (s.expires_at IS NULL OR s.expires_at > NOW())
             ORDER BY updated_at DESC LIMIT ?"
        );
        if (!$stmt) return [];
        $stmt->bind_param('iii', $institutionId, $institutionId, $limit);
        if (!$stmt->execute()) {
            $stmt->close();
            return [];
        }
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    public static function canDispatch(mysqli $conn, int $institutionId, string $phone, string $channel, ?string $consentBasis): array {
        $policy = self::recipientPolicy($conn, $institutionId, self::normalizePhoneForInstitution($conn, $institutionId, $phone), $channel);
        if (!empty($policy['suppressed'])) return self::failure('RECIPIENT_SUPPRESSED', 'Recipient is suppressed.');
        if ($consentBasis === 'consent' && ($policy['consent_status'] ?? '') !== 'granted') {
            return self::failure('CONSENT_REVOKED', 'Recipient consent is no longer active.');
        }
        return ['success' => true];
    }

    private static function settings(mysqli $conn, int $institutionId): ?array {
        if (array_key_exists($institutionId, self::$settingsCache)) {
            return self::$settingsCache[$institutionId];
        }
        $stmt = $conn->prepare(
            'SELECT enable_sms, messaging_service, messaging_mode, enable_sms_checkin, enable_sms_checkout,
                    enable_sms_absent, enable_sms_announcement, enable_sms_fees,
                    sms_require_consent, sms_daily_segment_limit, sms_max_segments_per_message,
                    sms_default_country_calling_code, sms_timezone, sms_quiet_hours_enabled,
                    sms_quiet_start, sms_quiet_end,
                    smsgate_cloud_url, smsgate_local_ip, smsgate_local_port,
                    smsgate_username, smsgate_password, smsgate_device_id, smsgate_allow_insecure_lan,
                    twilio_sid, twilio_token, twilio_phone,
                    twilio_whatsapp_sid, twilio_whatsapp_token, twilio_whatsapp_phone,
                    twilio_whatsapp_content_sid
             FROM global_attendance_settings WHERE institution_id = ? LIMIT 1'
        );
        if (!$stmt) return self::$settingsCache[$institutionId] = null;
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $settings = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        if ($settings !== null
            && in_array((string)($settings['messaging_service'] ?? ''), ['smsgate_cloud', 'smsgate_local'], true)
            && !AddonLicenseService::hasValidSmsProEntitlement($conn, $institutionId)) {
            $settings['messaging_service'] = 'twilio';
        }
        self::$settingsCache[$institutionId] = $settings;
        return $settings;
    }

    private static function recipientPolicy(mysqli $conn, int $institutionId, string $phone, string $channel): array {
        if ($phone === '') return ['suppressed' => true, 'consent_status' => null];
        $stmt = $conn->prepare(
            "SELECT
                EXISTS(SELECT 1 FROM messaging_suppressions s
                       WHERE s.institution_id = ? AND s.phone_number = ? AND s.channel = ?
                         AND (s.expires_at IS NULL OR s.expires_at > NOW())) AS suppressed,
                (SELECT c.status FROM messaging_consents c
                 WHERE c.institution_id = ? AND c.phone_number = ? AND c.channel = ? LIMIT 1) AS consent_status"
        );
        if (!$stmt) return ['suppressed' => true, 'consent_status' => null];
        $stmt->bind_param('ississ', $institutionId, $phone, $channel, $institutionId, $phone, $channel);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        return ['suppressed' => !empty($row['suppressed']), 'consent_status' => $row['consent_status'] ?? null];
    }

    private static function reserveDailyQuota(mysqli $conn, int $institutionId, string $channel, int $segments, int $limit): bool {
        $init = $conn->prepare("INSERT IGNORE INTO messaging_daily_usage (institution_id, usage_date, channel, segments_used) VALUES (?, CURDATE(), ?, 0)");
        if (!$init) return false;
        $init->bind_param('is', $institutionId, $channel);
        $ok = $init->execute();
        $init->close();
        if (!$ok) return false;
        $stmt = $conn->prepare(
            "UPDATE messaging_daily_usage SET segments_used = segments_used + ?
             WHERE institution_id = ? AND usage_date = CURDATE() AND channel = ?
               AND segments_used + ? <= ?"
        );
        if (!$stmt) return false;
        $stmt->bind_param('iisii', $segments, $institutionId, $channel, $segments, $limit);
        $ok = $stmt->execute() && $stmt->affected_rows === 1;
        $stmt->close();
        return $ok;
    }

    public static function releaseDailyQuota(mysqli $conn, int $institutionId, string $channel, int $segments): void {
        if ($institutionId <= 0 || !in_array($channel, ['sms', 'whatsapp'], true) || $segments <= 0) return;
        $stmt = $conn->prepare(
            "UPDATE messaging_daily_usage SET segments_used = GREATEST(0, segments_used - ?)
             WHERE institution_id = ? AND usage_date = CURDATE() AND channel = ?"
        );
        if (!$stmt) return;
        $stmt->bind_param('iis', $segments, $institutionId, $channel);
        $stmt->execute();
        $stmt->close();
    }

    private static function resolveSchedule(array $settings, array $context, int $priority): ?string {
        $timezoneName = trim((string)($settings['sms_timezone'] ?? 'Asia/Karachi'));
        try {
            $timezone = new DateTimeZone($timezoneName);
        } catch (Throwable $e) {
            return null;
        }
        $now = new DateTimeImmutable('now', $timezone);
        $scheduled = $now;
        if (!empty($context['scheduled_at'])) {
            try {
                $requested = new DateTimeImmutable((string)$context['scheduled_at'], $timezone);
            } catch (Throwable $e) {
                return null;
            }
            if ($requested > $scheduled) $scheduled = $requested;
        }
        if ($priority < 9 && !empty($settings['sms_quiet_hours_enabled'])) {
            $scheduled = self::moveOutsideQuietHours(
                $scheduled,
                (string)($settings['sms_quiet_start'] ?? '21:00:00'),
                (string)($settings['sms_quiet_end'] ?? '07:00:00')
            );
        }
        return $scheduled->format('Y-m-d H:i:s');
    }

    public static function isQuietHours(array $settings, ?DateTimeImmutable $at = null): bool {
        if (empty($settings['sms_quiet_hours_enabled'])) return false;
        $timezoneName = trim((string)($settings['sms_timezone'] ?? 'Asia/Karachi'));
        try {
            $timezone = new DateTimeZone($timezoneName);
        } catch (Throwable $e) {
            return true;
        }
        $at = $at ? $at->setTimezone($timezone) : new DateTimeImmutable('now', $timezone);
        $start = self::timeMinutes((string)($settings['sms_quiet_start'] ?? '21:00:00'));
        $end = self::timeMinutes((string)($settings['sms_quiet_end'] ?? '07:00:00'));
        if ($start === null || $end === null || $start === $end) return true;
        $current = ((int)$at->format('H') * 60) + (int)$at->format('i');
        return $start < $end ? ($current >= $start && $current < $end) : ($current >= $start || $current < $end);
    }

    private static function moveOutsideQuietHours(DateTimeImmutable $at, string $startValue, string $endValue): DateTimeImmutable {
        $start = self::timeMinutes($startValue);
        $end = self::timeMinutes($endValue);
        if ($start === null || $end === null || $start === $end) return $at;
        $current = ((int)$at->format('H') * 60) + (int)$at->format('i');
        $quiet = $start < $end ? ($current >= $start && $current < $end) : ($current >= $start || $current < $end);
        if (!$quiet) return $at;
        $endHour = intdiv($end, 60);
        $endMinute = $end % 60;
        $target = $at->setTime($endHour, $endMinute, 0);
        if ($start >= $end && $current >= $start) $target = $target->modify('+1 day');
        return $target;
    }

    private static function timeMinutes(string $value): ?int {
        if (!preg_match('/^(\d{2}):(\d{2})(?::\d{2})?$/', trim($value), $match)) return null;
        $hour = (int)$match[1];
        $minute = (int)$match[2];
        return $hour <= 23 && $minute <= 59 ? ($hour * 60) + $minute : null;
    }

    private static function uuidV4(): string {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }

    private static function cleanContext(string $value, int $limit): string {
        $value = trim($value);
        return mb_substr($value, 0, $limit);
    }

    private static function failure(string $code, string $message): array {
        return ['success' => false, 'queued' => false, 'error_code' => $code, 'message' => $message];
    }
}
