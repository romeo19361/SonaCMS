<?php
// /SonaCMS/app/mail.php
// SonaCMS — https://www.sonacms.com
// Copyright (c) 2026 Peter Bishop / Tecky
// SPDX-License-Identifier: MIT
//
// Core email sending (3.7), used for login codes. Same config keys and rules
// as the contact form handler: if 'smtp_host' is set to anything other than
// the placeholder 'mail.example.com', send through SMTP with PHPMailer
// (e.g. SMTP2GO); otherwise fall back to PHP's mail().
//
// SELF-GUARDING: safe to include more than once.

require_once __DIR__ . '/paths.php';
require_once __DIR__ . '/users.php';

if (!function_exists('sonaSendMail')) {
    /**
     * Send a plain-text email. Returns [true, ''] or [false, 'reason'].
     * The reason is for the activity log only; never show SMTP errors to visitors.
     */
    function sonaSendMail(string $to, string $subject, string $body): array
    {
        $to = trim($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return [false, 'invalid recipient'];
        }
        $cfg = sonaConfig();
        $subject = str_replace(["\r", "\n"], ' ', $subject);
        $fromAddress = (string) ($cfg['smtp_from'] ?? ($cfg['admin_email'] ?? 'noreply@localhost'));
        $fromName    = (string) ($cfg['smtp_from_name'] ?? 'Website');

        $smtp = !empty($cfg['smtp_host']) && $cfg['smtp_host'] !== 'mail.example.com';

        if ($smtp) {
            require_once VENDOR_DIR . '/PHPMailer/src/Exception.php';
            require_once VENDOR_DIR . '/PHPMailer/src/PHPMailer.php';
            require_once VENDOR_DIR . '/PHPMailer/src/SMTP.php';

            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            try {
                $port = (int) ($cfg['smtp_port'] ?? 587);
                $mail->isSMTP();
                $mail->Host       = (string) $cfg['smtp_host'];
                $mail->SMTPAuth   = true;
                $mail->Username   = (string) ($cfg['smtp_user'] ?? '');
                $mail->Password   = (string) ($cfg['smtp_pass'] ?? '');
                $mail->Port       = $port;
                $mail->SMTPSecure = $port === 465
                    ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                    : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Timeout    = 15;
                $mail->CharSet    = 'UTF-8';
                $mail->Encoding   = 'base64';
                $mail->setFrom($fromAddress, $fromName);
                $mail->addAddress($to);
                $mail->Subject = $subject;
                $mail->Body    = $body;
                $mail->send();
                return [true, ''];
            } catch (\Throwable $e) {
                return [false, 'SMTP: ' . substr((string) $mail->ErrorInfo, 0, 200)];
            }
        }

        $headers = [
            'Content-Type: text/plain; charset=UTF-8',
            'From: ' . str_replace(["\r", "\n"], '', $fromName . ' <' . $fromAddress . '>'),
        ];
        $ok = @mail($to, $subject, $body, implode("\r\n", $headers));
        return $ok ? [true, ''] : [false, 'mail() failed'];
    }
}
