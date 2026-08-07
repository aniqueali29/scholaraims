<?php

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

    private function getResponse() {
        $response = '';
        while (@!feof($this->socket) && $line = @fgets($this->socket, 515)) {
            $response .= $line;
            if (substr($line, 3, 1) == ' ') break;
        }
        return $response;
    }

    private function sendCommand($command, $expectedCode = null) {
        @fputs($this->socket, $command . "\r\n");
        $response = $this->getResponse();
        
        if ($expectedCode !== null && substr($response, 0, 3) != $expectedCode) {
            throw new Exception("SMTP Error for command [$command]: $response");
        }
        return $response;
    }

    public function send($to, $subject, $message, $isHtml = true) {
        if (isset($_ENV['SMTP_ENABLED']) && $_ENV['SMTP_ENABLED'] === 'false') {
            return ['success' => true, 'message' => 'Sys override: SMTP globally disabled.'];
        }

        $host = $this->host;
        // Handle SSL/TLS prefix
        if ($this->port == 465) {
            $host = 'ssl://' . $host;
        }

        $this->socket = @fsockopen($host, $this->port, $errno, $errstr, $this->timeout);
        if (!$this->socket) {
            throw new Exception("SMTP Connection failed: $errstr ($errno)");
        }

        $this->getResponse(); // Read greeting

        // HELO/EHLO
        $this->sendCommand("EHLO " . ($_SERVER['HTTP_HOST'] ?? 'localhost'), '250');

        // STARTTLS for port 587
        if ($this->port == 587 || $this->port == 2525) {
            $this->sendCommand("STARTTLS", '220');
            if (!@stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new Exception("TLS encryption failed");
            }
            $this->sendCommand("EHLO " . ($_SERVER['HTTP_HOST'] ?? 'localhost'), '250');
        }

        // Authentication
        $this->sendCommand("AUTH LOGIN", '334');
        $this->sendCommand(base64_encode($this->user), '334');
        $this->sendCommand(base64_encode($this->pass), '235');

        // MAIL FROM
        $this->sendCommand("MAIL FROM: <{$this->fromEmail}>", '250');

        // RCPT TO
        $this->sendCommand("RCPT TO: <$to>", '250');

        // DATA
        $this->sendCommand("DATA", '354');

        // Headers & Content
        $headers = "To: $to\r\n";
        $headers .= "From: " . ($this->fromName ? "{$this->fromName} <{$this->fromEmail}>" : $this->fromEmail) . "\r\n";
        $headers .= "Subject: $subject\r\n";
        $headers .= "MIME-Version: 1.0\r\n";
        if ($isHtml) {
            $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
        } else {
            $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
        }
        $headers .= "X-Mailer: PHP/" . phpversion() . "\r\n";
        $headers .= "\r\n";

        $this->sendCommand($headers . $message . "\r\n.", '250');
        
        // QUIT
        $this->sendCommand("QUIT");
        @fclose($this->socket);

        return ["success" => true];
    }
}

