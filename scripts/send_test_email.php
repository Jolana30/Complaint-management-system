<?php

declare(strict_types=1);

/**
 * Sends one test email with the settings in .env (or the environment), so you can check
 * the Gmail sender before relying on it.
 *
 * Run: php scripts/send_test_email.php you@example.com
 */

require_once dirname(__DIR__) . '/src/autoload.php';

use AmboCMS\Http\CurlHttpClient;
use AmboCMS\Notifications\EmailChannel;
use AmboCMS\Notifications\NotificationRenderer;

$to = $argv[1] ?? '';
if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php scripts/send_test_email.php you@example.com\n");
    exit(2);
}

$msg = [
    'subject' => 'Ambo CMS test email',
    'heading' => 'Email is working',
    'lead' => 'This test email was sent by the Ambo University Complaint Management System, so email notifications are set up correctly.',
    'details' => ['Sent with' => EmailChannel::driver() === 'smtp' ? 'Gmail (SMTP)' : EmailChannel::driver(), 'Sent at' => gmdate('j M Y, H:i') . ' UTC'],
    'next' => 'Check that this email arrived in the inbox, not in spam. If it went to spam, mark it "Not spam".',
    'action' => null,
    'footer' => 'You get this email because someone ran the test script.',
];
$content = NotificationRenderer::render($msg, '');
$res = (new EmailChannel(new CurlHttpClient()))->send($to, '', $content['subject'], $content['email_html'], $content['email_text']);

echo "Driver: " . EmailChannel::driver() . "\nStatus: {$res['status']}\n";
if ($res['error'] !== null) {
    echo "Error: {$res['error']}\n";
}
if ($res['status'] === 'simulated') {
    echo "Nothing was sent: the email settings are missing and APP_ENV is demo.\n";
}
exit($res['ok'] && $res['status'] === 'sent' ? 0 : 1);
