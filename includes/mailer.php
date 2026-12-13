<?php
/**
 * Configurable Password Reset Mailer
 *
 * Supports:
 * - Native PHP mail() when MAIL_DRIVER=mail
 * - Custom JSON webhook (e.g. Resend/Brevo/Mailgun relay) when MAIL_DRIVER=webhook & MAIL_WEBHOOK_URL is set
 * - Disabled / local logging fallback when MAIL_DRIVER=none (default for zero-cost demo deployments)
 */

if (!function_exists('send_password_reset_email')) {
    function send_password_reset_email(string $toEmail, string $resetLink): array
    {
        $driver = strtolower(env_val('MAIL_DRIVER', 'none') ?? 'none');
        $from   = env_val('MAIL_FROM', 'noreply@scorehive.local') ?? 'noreply@scorehive.local';

        if ($driver === 'none' || $driver === '') {
            return [
                'sent' => false,
                'mode' => 'none',
                'note' => 'Email delivery is not configured (MAIL_DRIVER=none).',
            ];
        }

        $subject = 'ScoreHive Password Reset Request';
        $body    = "Hello,\n\nWe received a request to reset your ScoreHive password.\n"
                 . "Use this single-use link (valid for 15 minutes):\n\n$resetLink\n\n"
                 . "If you did not request this, please ignore this message.\n";

        if ($driver === 'webhook') {
            $webhookUrl = env_val('MAIL_WEBHOOK_URL', '');
            if (!$webhookUrl) {
                return ['sent' => false, 'mode' => 'webhook', 'note' => 'MAIL_WEBHOOK_URL not set.'];
            }
            $payload = json_encode([
                'from'    => $from,
                'to'      => $toEmail,
                'subject' => $subject,
                'text'    => $body,
            ]);
            $headers = "Content-Type: application/json\r\n";
            $bearer  = env_val('MAIL_WEBHOOK_SECRET', '');
            if ($bearer) {
                $headers .= "Authorization: Bearer $bearer\r\n";
            }
            $ctx = stream_context_create([
                'http' => [
                    'method'  => 'POST',
                    'header'  => $headers,
                    'content' => $payload,
                    'timeout' => 8,
                ],
            ]);
            $resp = @file_get_contents($webhookUrl, false, $ctx);
            return [
                'sent' => $resp !== false,
                'mode' => 'webhook',
                'note' => $resp !== false ? 'Dispatched via webhook.' : 'Webhook delivery failed.',
            ];
        }

        if ($driver === 'mail') {
            $headers = "From: ScoreHive <$from>\r\nContent-Type: text/plain; charset=UTF-8\r\n";
            $ok = @mail($toEmail, $subject, $body, $headers);
            return [
                'sent' => $ok,
                'mode' => 'mail',
                'note' => $ok ? 'Sent via PHP mail().' : 'PHP mail() failed.',
            ];
        }

        return ['sent' => false, 'mode' => $driver, 'note' => 'Unsupported MAIL_DRIVER.'];
    }
}
