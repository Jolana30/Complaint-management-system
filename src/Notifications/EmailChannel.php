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
        $cta = $ctaUrl === null ? '' : '<p style="margin:24px 0 4px;">
        <a href="' . htmlspecialchars($ctaUrl, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#0B427A;color:#FFFFFF;text-decoration:none;padding:12px 20px;border-radius:4px;font-weight:600;font-size:15px;">Track this case</a>
      </p>';

        // Mail clients won't load webfonts, so this uses the fallback chains from
        // DESIGN.md: Georgia for the institutional serif, a system sans for the body.
        // Colours are the Ambo tokens, not a second palette. Gold is left out on
        // purpose: by the gold rule it would read as "an authority signed this",
        // and this same shell carries routine notices too.
        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{$safeHeading}</title></head>
<body style="margin:0;padding:24px 12px;background:#FAF8F3;color:#1A1F2B;-webkit-font-smoothing:antialiased;">
  <div style="max-width:600px;margin:0 auto;background:#FFFFFF;border:1px solid #E4DED1;border-radius:6px;overflow:hidden;">
    <div style="background:#0B427A;color:#FFFFFF;padding:20px 24px;">
      <div style="font-size:11px;letter-spacing:1.5px;text-transform:uppercase;color:#C8D8E8;font-family:'Inter',system-ui,-apple-system,'Segoe UI',sans-serif;">Ambo University</div>
      <h1 style="margin:8px 0 0;font-size:20px;line-height:1.3;font-weight:600;font-family:Georgia,'Times New Roman',serif;">{$safeHeading}</h1>
    </div>
    <div style="padding:24px;line-height:1.6;font-size:15px;font-family:'Inter',system-ui,-apple-system,'Segoe UI',sans-serif;">
      <p style="margin:0 0 16px;font-size:13px;color:#5C6270;">Case reference<br><strong style="font-size:17px;color:#0B427A;letter-spacing:0.5px;">{$safeId}</strong></p>
      {$bodyHtml}
      {$cta}
    </div>
    <div style="background:#E9EFF6;padding:16px 24px;font-size:12px;line-height:1.5;color:#5C6270;border-top:1px solid #E4DED1;font-family:'Inter',system-ui,-apple-system,'Segoe UI',sans-serif;">
      Complaint Management System, Ambo University. This notice is automatic &mdash; replies to it are not read. Sign in to the portal to respond to the case.
    </div>
  </div>
</body>
</html>
HTML;
    }
}
