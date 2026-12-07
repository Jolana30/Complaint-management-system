<?php

declare(strict_types=1);

/**
 * Builds the Supabase Auth email templates (invitation, password reset, ...) in the same
 * layout as the case notification emails, into docs/email-templates/.
 *
 * Run: php scripts/build_auth_email_templates.php
 * Then paste each file into Supabase: Authentication -> Emails -> Templates.
 * Supabase fills in the {{ .ConfirmationURL }}-style placeholders when it sends.
 */

require_once dirname(__DIR__) . '/src/autoload.php';

use AmboCMS\Notifications\NotificationRenderer;

$footer = 'You get this email because of a request for your Ambo University account. If you did not expect it, you can ignore it.';
$link = '{{ .ConfirmationURL }}';

$templates = [
    'invite' => [
        'subject' => 'Your Ambo University Complaint Management System account',
        'heading' => 'You have an account',
        'lead' => 'The System Administrator has created an account for you on the Ambo University Complaint Management System. Students use it to file and follow complaints; staff use it to review and decide them.',
        'next' => 'Set your password to start using your account. The link works once and expires soon. If it has expired, ask the System Administrator (University ICT) to send a new invitation.',
        'action' => ['label' => 'Set your password', 'url' => $link],
    ],
    'reset_password' => [
        'subject' => 'Reset your Ambo CMS password',
        'heading' => 'Reset your password',
        'lead' => 'Someone asked to reset the password for your Ambo University Complaint Management System account.',
        'next' => 'If it was you, choose a new password with the button below. The link works once and expires soon. If it was not you, ignore this email: your password stays the same.',
        'action' => ['label' => 'Choose a new password', 'url' => $link],
    ],
    'confirm_signup' => [
        'subject' => 'Confirm your email for Ambo CMS',
        'heading' => 'Confirm your email address',
        'lead' => 'Please confirm that this is your email address, so case updates can reach you here.',
        'next' => 'The link works once and expires soon. If you did not ask for this, ignore this email.',
        'action' => ['label' => 'Confirm my email', 'url' => $link],
    ],
    'magic_link' => [
        'subject' => 'Your Ambo CMS sign-in link',
        'heading' => 'Sign in to Ambo CMS',
        'lead' => 'Use the button below to sign in to the Ambo University Complaint Management System.',
        'next' => 'The link works once and expires soon. If you did not ask to sign in, ignore this email.',
        'action' => ['label' => 'Sign in', 'url' => $link],
    ],
    'change_email' => [
        'subject' => 'Confirm your new email for Ambo CMS',
        'heading' => 'Confirm your new email address',
        'lead' => 'You asked to change the email address on your Ambo CMS account from {{ .Email }} to {{ .NewEmail }}.',
        'next' => 'Confirm the change with the button below. If you did not ask for this, ignore this email and tell the System Administrator (University ICT).',
        'action' => ['label' => 'Confirm the new address', 'url' => $link],
    ],
    'reauthentication' => [
        'subject' => 'Your Ambo CMS confirmation code',
        'heading' => 'Confirm it is you',
        'lead' => 'Enter this code to confirm a change to your account: {{ .Token }}',
        'next' => 'If you did not ask for a code, ignore this email and tell the System Administrator (University ICT).',
        'action' => null,
    ],
];

$dir = dirname(__DIR__) . '/docs/email-templates';
if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
}
$index = [];
foreach ($templates as $name => $t) {
    $t['footer'] = $footer;
    file_put_contents("{$dir}/{$name}.html", NotificationRenderer::emailHtml($t) . "\n");
    $index[] = "{$name}.html  subject: {$t['subject']}";
}
echo implode("\n", $index), "\n";
