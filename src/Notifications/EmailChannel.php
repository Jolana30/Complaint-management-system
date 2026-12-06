<?php

declare(strict_types=1);

namespace AmboCMS\Notifications;

use AmboCMS\Config\Env;
use AmboCMS\Http\HttpClientInterface;

/**
 * Transactional Email delivery via Brevo Free HTTP REST API (300 emails/day free,
 * no custom domain purchase required when sender address is verified).
 */
final class EmailChannel
{
    public function __construct(private readonly HttpClientInterface $http)
    {
    }

    /**
     * @return array{ok: bool, status: string, message_id: ?string, error: ?string}
     */
    public function send(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody = ''): array
    {
        $apiKey = Env::get('BREVO_API_KEY');
        if ($apiKey === '') {
            return [
                'ok' => true,
                'status' => 'simulated',
                'message_id' => 'mail-sim-' . bin2hex(random_bytes(4)),
                'error' => null,
            ];
        }

        $fromEmail = Env::get('MAIL_FROM_EMAIL', 'noreply@ambo-cms.example.com');
        $fromName = Env::get('MAIL_FROM_NAME', 'Ambo University CMS');

        $payload = [
            'sender' => ['name' => $fromName, 'email' => $fromEmail],
            'to' => [['email' => $toEmail, 'name' => $toName]],
            'subject' => $subject,
            'htmlContent' => $htmlBody,
            'textContent' => $textBody !== '' ? $textBody : strip_tags($htmlBody),
        ];

        $res = $this->http->request('POST', 'https://api.brevo.com/v3/smtp/email', [
            'api-key' => $apiKey,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ], json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 5);

        $decoded = json_decode($res['body'], true);
        if ($res['status'] >= 200 && $res['status'] < 300) {
            return [
                'ok' => true,
                'status' => 'sent',
                'message_id' => is_array($decoded) ? (string) ($decoded['messageId'] ?? '') : '',
                'error' => null,
            ];
        }

        return [
            'ok' => false,
            'status' => 'failed',
            'message_id' => null,
            'error' => $res['error'] ?: (is_array($decoded) ? (string) ($decoded['message'] ?? $res['body']) : $res['body']),
        ];
    }

    public static function renderInstitutionalTemplate(string $heading, string $caseId, string $bodyHtml, ?string $ctaUrl): string
    {
        $safeHeading = htmlspecialchars($heading, ENT_QUOTES, 'UTF-8');
        $safeId = htmlspecialchars($caseId, ENT_QUOTES, 'UTF-8');
        // No button when the recipient cannot open the case (e.g. a teacher told a disciplinary outcome).
        $cta = $ctaUrl === null ? '' : '<p style="margin:24px 0 8px;">
        <a href="' . htmlspecialchars($ctaUrl, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#1e3a8a;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:6px;font-weight:bold;">Open Live Case Tracker</a>
      </p>';

        return <<<HTML
<!DOCTYPE html>
<html>
<body style="font-family:Arial,sans-serif;background:#f1f5f9;padding:24px;color:#0f172a;">
  <div style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:10px;border:1px solid #cbd5e1;overflow:hidden;">
    <div style="background:#1e3a8a;color:#ffffff;padding:18px 24px;">
      <div style="font-size:12px;letter-spacing:1px;text-transform:uppercase;opacity:0.85;">Ambo University CMS</div>
      <h2 style="margin:6px 0 0;font-size:18px;">{$safeHeading}</h2>
    </div>
    <div style="padding:24px;line-height:1.6;font-size:14px;">
      <p style="margin-top:0;">Reference ID: <strong style="color:#1e3a8a;">{$safeId}</strong></p>
      {$bodyHtml}
      {$cta}
    </div>
    <div style="background:#f8fafc;padding:14px 24px;font-size:12px;color:#64748b;border-top:1px solid #e2e8f0;">
      Ambo University Academic Quality &amp; Statutory Grievance Portal. Do not reply directly to automated notices.
    </div>
  </div>
</body>
</html>
HTML;
    }
}
