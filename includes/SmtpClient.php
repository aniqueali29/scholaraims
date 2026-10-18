<?php

class SmtpDeliveryUncertainException extends RuntimeException {}
class SmtpCommandException extends RuntimeException
{
    private ?string $responseCode;

    public function __construct(string $message, ?string $responseCode = null)
    {
        parent::__construct($message);
        $this->responseCode = preg_match('/^[245][0-9]{2}$/', (string)$responseCode)
            ? (string)$responseCode
            : null;
    }

    public function responseCode(): ?string
    {
        return $this->responseCode;
    }
}

/**
 * Lightweight Standalone SMTP Client for PHP
 * Handles SMTP Authentication, TLS/SSL, and HTML Emails
 * No external dependencies required (PHPMailer-free)
 */
class SmtpClient {
    private $host;
    private $port;
    private $user;
    private $pass;
    private $timeout;
    private $socket;
    private $fromEmail;
    private $fromName;
    private bool $persistent = false;

    public function __construct($host, $port, $user, $pass, $timeout = 30) {
        $this->host = $host;
        $this->port = $port;
        $this->user = $user;
        $this->pass = $pass;
        $this->timeout = $timeout;
    }

    public function setFrom($email, $name = '') {
        $this->fromEmail = $email;
        $this->fromName = $name;
    }

    public function setPersistent(bool $persistent): void {
        $this->persistent = $persistent;
    }

    public function disconnect(bool $sendQuit = true): void {
        if (!is_resource($this->socket)) {
            $this->socket = null;
            return;
        }
        if ($sendQuit) {
            @fputs($this->socket, "QUIT\r\n");
        }
        @fclose($this->socket);
        $this->socket = null;
    }

    public function __destruct() {
        $this->disconnect(false);
    }

    private function getResponse() {
        $response = '';
        while (@!feof($this->socket) && $line = @fgets($this->socket, 515)) {
            $response .= $line;
            if (substr($line, 3, 1) == ' ') break;
        }
        return $response;
    }

    private static function safeResponse($response) {
        $response = preg_replace('/[\r\n]+/', ' ', (string)$response);
        return trim(substr((string)$response, 0, 500));
    }

    public static function capabilitiesFromEhlo(string $response): array {
        $capabilities = [];
        foreach (preg_split('/\r\n|\r|\n/', $response) ?: [] as $line) {
            if (!preg_match('/^250[ -]([A-Z0-9][A-Z0-9-]*)(?:[ =](.*))?$/i', trim($line), $matches)) {
                continue;
            }
            $name = strtoupper($matches[1]);
            $value = strtoupper(trim($matches[2] ?? ''));
            $capabilities[$name] = $value;
        }
        return $capabilities;
    }

    public static function plainTextFromHtml(string $html): string {
        if (!class_exists('DOMDocument')) {
            $text = preg_replace('/<br\s*\/?\s*>/i', "\n", $html);
            $text = preg_replace('/<\/(p|div|li|tr|h[1-6])>/i', "\n", (string)$text);
            return self::normalizePlainText(html_entity_decode(strip_tags((string)$text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML(
            '<?xml encoding="UTF-8"><body>' . $html . '</body>',
            LIBXML_NONET | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded) {
            return self::normalizePlainText(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        $body = $document->getElementsByTagName('body')->item(0) ?: $document;
        return self::normalizePlainText(self::nodePlainText($body));
    }

    public static function buildMimeEntity(string $message, bool $isHtml, string $boundary): array {
        if (!$isHtml) {
            return [
                'content_type' => 'text/plain; charset=UTF-8',
                'body' => quoted_printable_encode($message),
            ];
        }
        if (!preg_match('/^[A-Za-z0-9_=-]{16,70}$/', $boundary)) {
            throw new InvalidArgumentException('Invalid MIME boundary.');
        }

        $plain = quoted_printable_encode(self::plainTextFromHtml($message));
        $html = quoted_printable_encode($message);
        $body = '--' . $boundary . "\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
            . $plain . "\r\n"
            . '--' . $boundary . "\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
            . $html . "\r\n"
            . '--' . $boundary . '--';

        return [
            'content_type' => 'multipart/alternative; boundary="' . $boundary . '"',
            'body' => $body,
        ];
    }

    private static function nodePlainText(DOMNode $node): string {
        if ($node instanceof DOMText) {
            return $node->nodeValue ?? '';
        }

        $tag = strtolower($node->nodeName);
        if ($tag === 'br') {
            return "\n";
        }
        $text = '';
        foreach ($node->childNodes as $child) {
            $text .= self::nodePlainText($child);
        }
        if ($node instanceof DOMElement && $tag === 'a') {
            $href = trim($node->getAttribute('href'));
            $label = trim($text);
            if ($href !== '' && $href !== $label) {
                $text = $label . ' (' . $href . ')';
            }
        }
        if (in_array($tag, ['p', 'div', 'li', 'tr', 'table', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true)) {
            $text .= "\n";
        }
        return $text;
    }

    private static function normalizePlainText(string $text): string {
        $text = str_replace(["\r\n", "\r", "\xc2\xa0"], ["\n", "\n", ' '], $text);
        $lines = array_map(static function (string $line): string {
            return trim((string)preg_replace('/[\t ]+/', ' ', $line));
        }, explode("\n", $text));
        $text = implode("\n", $lines);
        $text = preg_replace('/\n{3,}/', "\n\n", $text);
        return trim((string)$text);
    }

    private static function supportsAuthLogin(array $capabilities): bool {
        return isset($capabilities['AUTH'])
            && in_array('LOGIN', preg_split('/\s+/', $capabilities['AUTH']) ?: [], true);
    }

    private function sendCommand($command, $expectedCode = null, $label = 'SMTP command', bool $uncertainIfNoResponse = false) {
        if (@fputs($this->socket, $command . "\r\n") === false) {
            if ($uncertainIfNoResponse) {
                throw new SmtpDeliveryUncertainException($label . ' write failed after delivery began.');
            }
            throw new RuntimeException($label . ' could not be written to the SMTP connection.');
        }
        $response = $this->getResponse();
        if ($uncertainIfNoResponse && $response === '') {
            throw new SmtpDeliveryUncertainException($label . ' outcome is unknown because the provider returned no response.');
        }
        
        if ($expectedCode !== null && substr($response, 0, 3) != $expectedCode) {
            throw new SmtpCommandException(
                $label . ' failed: ' . self::safeResponse($response),
                substr($response, 0, 3)
            );
        }
        return $response;
    }

    private function connectAndAuthenticate(string $hostName): void {
        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'peer_name' => $hostName,
                'allow_self_signed' => false,
            ],
        ]);
        $transport = ((int)$this->port === 465 ? 'ssl://' : 'tcp://') . $hostName . ':' . (int)$this->port;
        $this->socket = @stream_socket_client($transport, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $context);
        if (!$this->socket) {
            throw new RuntimeException('SMTP connection failed: ' . self::safeResponse($errstr) . " ($errno)");
        }
        stream_set_timeout($this->socket, $this->timeout);

        $greeting = $this->getResponse();
        if (substr($greeting, 0, 3) !== '220') {
            throw new SmtpCommandException('SMTP greeting failed: ' . self::safeResponse($greeting), substr($greeting, 0, 3));
        }

        $clientName = gethostname() ?: 'localhost';
        $clientName = preg_replace('/[^a-zA-Z0-9.-]/', '', $clientName) ?: 'localhost';
        $ehlo = $this->sendCommand('EHLO ' . $clientName, '250', 'SMTP EHLO');
        $capabilities = self::capabilitiesFromEhlo($ehlo);

        if ((int)$this->port === 587 || (int)$this->port === 2525) {
            if (!isset($capabilities['STARTTLS'])) {
                throw new RuntimeException('SMTP server does not advertise required STARTTLS support.');
            }
            $this->sendCommand('STARTTLS', '220', 'SMTP STARTTLS');
            if (!@stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('SMTP TLS negotiation failed.');
            }
            $ehlo = $this->sendCommand('EHLO ' . $clientName, '250', 'SMTP EHLO after TLS');
            $capabilities = self::capabilitiesFromEhlo($ehlo);
        }

        if (!self::supportsAuthLogin($capabilities)) {
            throw new RuntimeException('SMTP server does not advertise the required AUTH LOGIN mechanism.');
        }

        $this->sendCommand('AUTH LOGIN', '334', 'SMTP authentication');
        $this->sendCommand(base64_encode($this->user), '334', 'SMTP username authentication');
        $this->sendCommand(base64_encode($this->pass), '235', 'SMTP password authentication');
    }

    public function send($to, $subject, $message, $isHtml = true, ?string $messageId = null) {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'status' => 'invalid', 'message' => 'Invalid recipient email address.'];
        }
        if (!filter_var($this->fromEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'status' => 'invalid', 'message' => 'Invalid sender email address.'];
        }
        foreach ([$to, $this->fromEmail, $this->fromName, $subject] as $headerValue) {
            if (preg_match('/[\r\n]/', (string)$headerValue)) {
                return ['success' => false, 'status' => 'invalid', 'message' => 'Mail headers contain prohibited control characters.'];
            }
        }
        if (!in_array((int)$this->port, [465, 587, 2525], true)) {
            return ['success' => false, 'status' => 'invalid', 'message' => 'SMTP authentication requires a supported TLS port (465, 587, or 2525).'];
        }

        $hostName = trim((string)$this->host);
        if ($hostName === '' || !preg_match('/^[a-zA-Z0-9.-]+$/', $hostName)) {
            return ['success' => false, 'status' => 'invalid', 'message' => 'Invalid SMTP host.'];
        }

        try {
            if (!is_resource($this->socket)) {
                $this->connectAndAuthenticate($hostName);
            }

            $this->sendCommand("MAIL FROM: <{$this->fromEmail}>", '250', 'SMTP sender');
            $this->sendCommand("RCPT TO: <$to>", '250', 'SMTP recipient');
            $this->sendCommand('DATA', '354', 'SMTP DATA');

            $encodedSubject = function_exists('mb_encode_mimeheader')
                ? mb_encode_mimeheader((string)$subject, 'UTF-8', 'B', "\r\n")
                : (string)$subject;
            $encodedFromName = $this->fromName && function_exists('mb_encode_mimeheader')
                ? mb_encode_mimeheader((string)$this->fromName, 'UTF-8', 'B', "\r\n")
                : (string)$this->fromName;
            $messageIdHost = preg_replace('/[^a-zA-Z0-9.-]/', '', $hostName) ?: 'localhost';
            $messageId = preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', (string)$messageId)
                ? strtolower((string)$messageId)
                : bin2hex(random_bytes(16));
            $headers = "Date: " . date(DATE_RFC2822) . "\r\n";
            $headers .= 'Message-ID: <' . $messageId . '@' . $messageIdHost . ">\r\n";
            $headers .= 'X-Mailin-custom: scholaraims_message_id:' . $messageId . "\r\n";
            $headers .= "To: $to\r\n";
            $headers .= 'From: ' . ($encodedFromName ? "$encodedFromName <{$this->fromEmail}>" : $this->fromEmail) . "\r\n";
            $headers .= "Subject: $encodedSubject\r\n";
            $headers .= "MIME-Version: 1.0\r\n";
            $boundary = '=_ScholarAIMS_' . bin2hex(random_bytes(12));
            $mime = self::buildMimeEntity((string)$message, (bool)$isHtml, $boundary);
            $headers .= 'Content-Type: ' . $mime['content_type'] . "\r\n";
            if (!$isHtml) {
                $headers .= "Content-Transfer-Encoding: quoted-printable\r\n";
            }
            $headers .= 'X-Mailer: ScholarAIMS/' . phpversion() . "\r\n\r\n";

            $payload = preg_replace('/(?m)^\./', '..', $headers . $mime['body']);
            $dataResponse = $this->sendCommand($payload . "\r\n.", '250', 'SMTP message body', true);
            if (!$this->persistent) {
                $this->disconnect(true);
            }

            $providerMessageId = null;
            if (preg_match('/\bqueued\s+as\s+<?([^>\s]+)>?/i', $dataResponse, $matches)
                || preg_match('/\b(?:message[-_ ]?id|id)\s*[=:]\s*<?([^>\s]+)>?/i', $dataResponse, $matches)) {
                $providerMessageId = substr($matches[1], 0, 255);
            }
            return [
                'success' => true,
                'status' => 'provider_accepted',
                'message_id' => $messageId,
                'response_code' => substr($dataResponse, 0, 3),
                'provider_message_id' => $providerMessageId,
            ];
        } catch (Throwable $e) {
            $this->disconnect(false);
            throw $e;
        } finally {
            if (!$this->persistent) {
                $this->disconnect(false);
            }
        }
    }
}

