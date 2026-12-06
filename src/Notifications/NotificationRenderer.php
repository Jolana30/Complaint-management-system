<?php

declare(strict_types=1);

namespace AmboCMS\Notifications;

/**
 * Turns a message from NotificationMessages into what each channel sends:
 * an email (HTML and plain text), a Telegram message and an SMS.
 *
 * Email layout follows DESIGN.md: warm paper ground, Ambo navy for structure, a serif
 * heading, and gold only as a rule under the header when an authority signed something
 * (an endorsement, a decree, a final decision). Email clients ignore web fonts and most
 * CSS, so it is built from tables with inline styles and system fonts.
 *
 * Discreet (disciplinary) messages: the subject, the inbox preview, Telegram and SMS
 * carry only the short, general line, because all four show on a lock screen.
 */
final class NotificationRenderer
{
    private const NAVY = '#0B427A';
    private const NAVY_TINT = '#E9EFF6';
    private const GOLD = '#F7BE68';
    private const PAPER = '#FAF8F3';
    private const RULE = '#E4DED1';
    private const INK = '#1A1F2B';
    private const MUTED = '#5C6270';
    private const WARNING = '#9A4D07';
    private const WARNING_TINT = '#FBEEDD';

    private const SERIF = "Georgia, 'Noto Serif', 'Times New Roman', serif";
    private const SANS = "-apple-system, 'Segoe UI', Roboto, Helvetica, Arial, 'Noto Sans Ethiopic', sans-serif";
    private const MONO = "'SFMono-Regular', Consolas, 'Liberation Mono', monospace";

    /**
     * @param array<string, mixed> $m
     * @return array{subject: string, email_html: string, email_text: string, telegram_html: string, sms_text: string, button: ?array{label: string, url: string}, track_button: bool}
     */
    public static function render(array $m, string $ref): array
    {
        $button = isset($m['action']) && is_array($m['action']) ? $m['action'] : null;
        return [
            'subject' => (string) $m['subject'],
            'email_html' => self::emailHtml($m),
            'email_text' => self::emailText($m),
            'telegram_html' => self::telegram($m, $ref),
            'sms_text' => self::sms($m, $ref),
            'button' => $button,
            'track_button' => $button !== null,
        ];
    }

    /**
     * @param array<string, mixed> $m
     */
    public static function emailHtml(array $m): string
    {
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $p = static fn (string $s): string => nl2br($e($s), false);
        $discreet = !empty($m['discreet']);
        $preheader = $discreet ? (string) ($m['short'] ?? '') : (string) ($m['lead'] ?? '');

        $rows = '';
        $rows .= '<tr><td style="padding:28px 32px 0;">'
            . '<h1 style="margin:0 0 12px;font-family:' . self::SERIF . ';font-size:22px;line-height:1.3;font-weight:normal;color:' . self::INK . ';">' . $e((string) $m['heading']) . '</h1>'
            . '<p style="margin:0 0 16px;font-size:16px;line-height:1.55;color:' . self::INK . ';">' . $p((string) $m['lead']) . '</p>';
        foreach ((array) ($m['body'] ?? []) as $para) {
            $rows .= '<p style="margin:0 0 16px;font-size:15px;line-height:1.55;color:' . self::INK . ';">' . $p((string) $para) . '</p>';
        }
        $rows .= '</td></tr>';

        $notice = $m['notice'] ?? null;
        if (is_array($notice) && trim((string) ($notice['text'] ?? '')) !== '') {
            $warn = ($notice['tone'] ?? '') === 'warning';
            $rows .= '<tr><td style="padding:0 32px 16px;">'
                . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">'
                . '<tr><td style="background:' . ($warn ? self::WARNING_TINT : self::NAVY_TINT) . ';border-left:3px solid ' . ($warn ? self::WARNING : self::NAVY) . ';padding:14px 16px;">'
                . '<p style="margin:0 0 6px;font-size:13px;font-weight:bold;color:' . ($warn ? self::WARNING : self::NAVY) . ';">' . $e((string) ($notice['title'] ?? '')) . '</p>'
                . '<p style="margin:0;font-size:15px;line-height:1.55;color:' . self::INK . ';">' . $p((string) $notice['text']) . '</p>'
                . '</td></tr></table></td></tr>';
        }

        $details = (array) ($m['details'] ?? []);
        if ($details !== []) {
            $rows .= '<tr><td style="padding:0 32px 8px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;border-top:1px solid ' . self::RULE . ';">';
            foreach ($details as $label => $value) {
                $isRef = $label === 'Case reference' || $label === 'Case';
                $rows .= '<tr>'
                    . '<td style="padding:10px 12px 10px 0;border-bottom:1px solid ' . self::RULE . ';font-size:13px;color:' . self::MUTED . ';width:38%;vertical-align:top;">' . $e((string) $label) . '</td>'
                    . '<td style="padding:10px 0;border-bottom:1px solid ' . self::RULE . ';font-size:15px;color:' . self::INK . ';vertical-align:top;'
                    . ($isRef ? 'font-family:' . self::MONO . ';letter-spacing:0.5px;' : '') . '">' . $e((string) $value) . '</td>'
                    . '</tr>';
            }
            $rows .= '</table></td></tr>';
        }

        $next = trim((string) ($m['next'] ?? ''));
        if ($next !== '') {
            $rows .= '<tr><td style="padding:16px 32px 0;">'
                . '<p style="margin:0 0 4px;font-size:13px;font-weight:bold;color:' . self::NAVY . ';">What happens next</p>'
                . '<p style="margin:0 0 8px;font-size:15px;line-height:1.55;color:' . self::INK . ';">' . $p($next) . '</p>'
                . '</td></tr>';
        }

        $action = $m['action'] ?? null;
        if (is_array($action)) {
            $url = $e((string) $action['url']);
            $rows .= '<tr><td style="padding:16px 32px 0;">'
                . '<table role="presentation" cellpadding="0" cellspacing="0" style="border-collapse:separate;"><tr>'
                . '<td style="background:' . self::NAVY . ';border-radius:6px;">'
                . '<a href="' . $url . '" style="display:inline-block;padding:13px 22px;font-size:16px;font-weight:bold;color:#FFFFFF;text-decoration:none;border-radius:6px;">' . $e((string) $action['label']) . '</a>'
                . '</td></tr></table>'
                . '<p style="margin:10px 0 0;font-size:12px;line-height:1.5;color:' . self::MUTED . ';word-break:break-all;">If the button does not open, copy this link: <a href="' . $url . '" style="color:' . self::NAVY . ';">' . $url . '</a></p>'
                . '</td></tr>';
        }

        $goldRule = !empty($m['authority'])
            ? '<tr><td style="height:4px;line-height:4px;font-size:0;background:' . self::GOLD . ';">&nbsp;</td></tr>'
            : '';

        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="color-scheme" content="light"><title>' . $e((string) $m['subject']) . '</title></head>'
            . '<body style="margin:0;padding:0;background:' . self::PAPER . ';font-family:' . self::SANS . ';color:' . self::INK . ';">'
            // Inbox preview text. Padding keeps the rest of the email out of the preview.
            . '<div style="display:none;max-height:0;overflow:hidden;opacity:0;">' . $e($preheader) . str_repeat('&#847;&zwnj;&nbsp;', 60) . '</div>'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . self::PAPER . ';"><tr><td align="center" style="padding:24px 12px;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#FFFFFF;border:1px solid ' . self::RULE . ';border-radius:8px;overflow:hidden;border-collapse:separate;">'
            . '<tr><td style="background:' . self::NAVY . ';padding:18px 32px;">'
            . '<p style="margin:0;font-size:12px;letter-spacing:1.5px;text-transform:uppercase;color:#FFFFFF;opacity:0.85;">Ambo University</p>'
            . '<p style="margin:4px 0 0;font-family:' . self::SERIF . ';font-size:18px;color:#FFFFFF;">Complaint Management System</p>'
            . '</td></tr>'
            . $goldRule
            . $rows
            . '<tr><td style="padding:24px 32px 28px;"></td></tr>'
            . '</table>'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;"><tr><td style="padding:16px 32px;font-size:12px;line-height:1.6;color:' . self::MUTED . ';">'
            . 'This is an automatic message from the Ambo University Complaint Management System. Replies to this address are not read.<br>'
            . (isset($m['footer']) ? $e((string) $m['footer'])
                : 'You get these emails because email updates are on in your profile. To turn them off, sign in and open your profile card (your name, top right).')
            . '</td></tr></table>'
            . '</td></tr></table></body></html>';
    }

    /**
     * @param array<string, mixed> $m
     */
    public static function emailText(array $m): string
    {
        $out = [(string) $m['heading'], str_repeat('=', min(60, max(10, mb_strlen((string) $m['heading'])))), '', (string) $m['lead']];
        foreach ((array) ($m['body'] ?? []) as $para) {
            $out[] = '';
            $out[] = (string) $para;
        }
        $notice = $m['notice'] ?? null;
        if (is_array($notice) && trim((string) ($notice['text'] ?? '')) !== '') {
            $out[] = '';
            $out[] = (string) ($notice['title'] ?? '') . ':';
            $out[] = (string) $notice['text'];
        }
        $details = (array) ($m['details'] ?? []);
        if ($details !== []) {
            $out[] = '';
            foreach ($details as $label => $value) {
                $out[] = "{$label}: {$value}";
            }
        }
        if (trim((string) ($m['next'] ?? '')) !== '') {
            $out[] = '';
            $out[] = 'What happens next: ' . $m['next'];
        }
        if (is_array($m['action'] ?? null)) {
            $out[] = '';
            $out[] = $m['action']['label'] . ': ' . $m['action']['url'];
        }
        $out[] = '';
        $out[] = '--';
        $out[] = 'Ambo University Complaint Management System. This is an automatic message; replies are not read.';
        return implode("\n", $out);
    }

    /**
     * @param array<string, mixed> $m
     */
    public static function telegram(array $m, string $ref): string
    {
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        if (!empty($m['discreet'])) {
            return "🔒 <b>Ambo University</b>\n"
                . $e((string) ($m['short'] ?? 'There is an update.')) . "\n"
                . ($ref !== '' ? "Case <code>{$e($ref)}</code>." : '')
                // Not for someone who cannot open the case (the teacher in a disciplinary case).
                . (empty($m['no_sign_in']) ? ' Check your email or sign in to see the details.' : '');
        }
        $text = '<b>' . $e((string) $m['heading']) . "</b>\n" . $e((string) $m['lead']);
        if (trim((string) ($m['next'] ?? '')) !== '') {
            $text .= "\n\n" . $e((string) $m['next']);
        }
        return $text . ($ref !== '' ? "\n\nCase <code>{$e($ref)}</code>" : '');
    }

    /**
     * Short enough for one SMS where possible. A link is added only if it still fits.
     *
     * @param array<string, mixed> $m
     */
    public static function sms(array $m, string $ref): string
    {
        $text = 'Ambo University: ' . trim((string) ($m['short'] ?? $m['heading'])) . ($ref !== '' ? " Case {$ref}." : '');
        $action = $m['action'] ?? null;
        if (empty($m['discreet']) && is_array($action)) {
            $withLink = $text . ' ' . $action['url'];
            if (strlen($withLink) <= 160) {
                return $withLink;
            }
        }
        return $text;
    }
}
