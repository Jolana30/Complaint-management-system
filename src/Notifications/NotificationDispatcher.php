<?php

declare(strict_types=1);

namespace AmboCMS\Notifications;

use AmboCMS\Security\AccessPolicy;
use AmboCMS\Config\Env;
use AmboCMS\Http\HttpClientInterface;
use AmboCMS\Workflow\ComplaintStateMachine;
use PDO;

/**
 * Coordinates multi-channel notifications (Telegram, Email, SMS) with outbox logging
 * and strict Sealed Identity / Safe Harbor privacy redaction.
 */
final class NotificationDispatcher
{
    private TelegramChannel $telegram;
    private EmailChannel $email;
    private SmsChannel $sms;

    public function __construct(
        private readonly ?PDO $pdo,
        HttpClientInterface $http,
        ?SmsProviderInterface $smsOverride = null
    ) {
        $this->telegram = new TelegramChannel($http, $pdo);
        $this->email = new EmailChannel($http);
        $this->sms = new SmsChannel($http, $smsOverride);
    }

    /**
     * Build a privacy-safe notification message for a given recipient role.
     * Guarantees sealed complainant details never leak to faculty across any channel.
     *
     * @param array<string, mixed> $complaint
     * @return array{subject: string, telegram_html: string, email_html: string, sms_text: string}
     */
    public static function buildSafeContent(array $complaint, string $recipientRole, string $eventLabel): array
    {
        $id = (string) ($complaint['id'] ?? 'CMP-000');
        $track = (string) ($complaint['track'] ?? 'academic');
        $status = (string) ($complaint['status'] ?? 'pending');
        // People see words, never internal keys like "dc_intake" (see StatusText).
        $statusText = htmlspecialchars(StatusText::status($status, $recipientRole), ENT_QUOTES, 'UTF-8');
        $course = (string) ($complaint['course'] ?? 'General');
        $isSealed = !empty($complaint['is_identity_sealed']) || ($complaint['severity'] ?? '') === 'serious';
        $appUrl = rtrim(Env::get('APP_URL', 'https://ambo-cms.vercel.app'), '/');
        $trackUrl = "{$appUrl}/track_complaint.html?id={$id}";
        $dossierUrl = "{$appUrl}/complaint_details.html?id={$id}";

        // Lock-screen safe wording for misconduct/Safe Harbor cases
        if ($track === 'disciplinary') {
            $subject = "Ambo CMS Safe Harbor Update: {$id}";
            $telegramHtml = "🛡️ <b>Confidential Safe Harbor Notice ({$id})</b>\n"
                . "Event: <b>{$eventLabel}</b>\n"
                . "Status: <b>{$statusText}</b>\n"
                . "Open the secure portal to view details.";
            $emailBody = "<p>A confidential Safe Harbor update (<strong>{$eventLabel}</strong>) has been logged for case <strong>{$id}</strong>.</p>"
                . "<p>Current status: <strong>{$statusText}</strong>. Please sign in to the Ambo CMS portal to inspect details.</p>";
            $smsText = "Ambo CMS: Confidential Safe Harbor update on {$id} ({$eventLabel}). Open portal to view.";
        } else {
            $identityNote = ($recipientRole === 'teacher' && $isSealed)
                ? 'Verified Enrolled Student (Sealed Identity)'
                : (string) ($complaint['student_name'] ?? 'Student');

            $subject = "Ambo CMS [{$id}]: {$eventLabel}";
            $telegramHtml = "📘 <b>{$id} — {$eventLabel}</b>\n"
                . "Course: <code>{$course}</code> | Status: <b>{$statusText}</b>\n"
                . ($recipientRole === 'teacher' && $isSealed ? "Complainant: 🔒 <i>Sealed Identity (Blind Review)</i>\n" : '')
                . "Track anytime: {$trackUrl}";
            $emailBody = "<p><strong>{$eventLabel}</strong> for course <strong>{$course}</strong>.</p>"
                . "<p>Complainant: <strong>" . htmlspecialchars($identityNote, ENT_QUOTES, 'UTF-8') . "</strong><br>"
                . "Current status: <strong>{$statusText}</strong></p>";
            $smsText = "Ambo CMS {$id}: {$eventLabel}. Status: " . StatusText::status($status, $recipientRole) . ". Track: {$trackUrl}";
        }

        return [
            'subject' => $subject,
            'telegram_html' => $telegramHtml,
            'email_html' => EmailChannel::renderInstitutionalTemplate($eventLabel, $id, $emailBody, $dossierUrl),
            'sms_text' => $smsText,
        ];
    }

    /**
     * The final decision for the teacher a disciplinary case names. It carries the case
     * number, the decision and how to appeal, and nothing else: no complainant, course,
     * statement or portal link (the teacher cannot open a disciplinary case).
     *
     * @param array<string, mixed> $complaint
     * @return array{subject: string, telegram_html: string, email_html: string, sms_text: string, track_button: bool}
     */
    public static function buildTeacherDecisionContent(array $complaint): array
    {
        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $id = (string) ($complaint['id'] ?? 'CMP-000');
        $penalty = trim((string) ($complaint['final_penalty'] ?? $complaint['council_final_penalty'] ?? ''));
        $penalty = $penalty === '' ? 'See the formal decree letter' : $penalty;
        $ref = trim((string) ($complaint['council_resolution_ref'] ?? ''));
        $date = gmdate('j M Y');
        $label = 'Final Decision Issued';

        $telegramHtml = "🏛️ <b>Ambo University — Final Decision ({$esc($id)})</b>\n"
            . "The President has issued the final decision on a disciplinary case concerning you.\n"
            . "Decision: <b>{$esc($penalty)}</b>\n"
            . ($ref !== '' ? "University Council resolution: <code>{$esc($ref)}</code>\n" : '')
            . "To appeal, go in person to the Office of the President within 7 days; that office records your appeal. The formal decree letter follows from that office.";
        $emailBody = "<p>On {$date}, the President of Ambo University issued the final decision on disciplinary case <strong>{$esc($id)}</strong>, which concerns you.</p>"
            . "<p>Decision: <strong>{$esc($penalty)}</strong>"
            . ($ref !== '' ? "<br>University Council resolution: <strong>{$esc($ref)}</strong>" : '')
            . '</p><p>The formal decree letter will be sent to you by the Office of the President. '
            . 'To appeal, go in person to the Office of the President within 7 days of this notice. That office records your appeal in the system.</p>';

        return [
            'subject' => "Ambo University: Final decision on case {$id}",
            'telegram_html' => $telegramHtml,
            'email_html' => EmailChannel::renderInstitutionalTemplate($label, $id, $emailBody, null),
            // A lock screen shows SMS text, so it names no penalty.
            'sms_text' => "Ambo University: an official decision concerning you ({$id}) has been issued. Check your university email or contact the Office of the President.",
            'track_button' => false,
        ];
    }

    /**
     * @param array<string, mixed> $complaint
     * @return array<int, array<string, mixed>>
     */
    public function dispatchComplaintCreated(array $complaint): array
    {
        $track = (string) ($complaint['track'] ?? 'academic');
        $events = [];

        $student = $this->findProfile((string) ($complaint['student_uuid'] ?? ''), 'student');
        if ($student !== null) {
            // The student has the reference code in front of them on the page that
            // files the complaint, so the submission receipt goes to Telegram, not
            // the mailbox they rarely open.
            $events[] = $this->notifyProfile($student, $complaint, 'Complaint Submitted', sendSms: $track === 'disciplinary', sendEmail: false);
        }

        // Disciplinary complaints go straight to Disciplinary Committee (decided 2 Dec 2026).
        $triageRole = $track === 'disciplinary' ? 'dc' : AccessPolicy::handlerRole($complaint);
        $triageOfficial = $this->findFirstByRole($triageRole);
        if ($triageOfficial !== null) {
            $label = $track === 'disciplinary' ? 'New Disciplinary Complaint for Disciplinary Committee' : 'New Academic Complaint Pending Triage';
            $events[] = $this->notifyProfile($triageOfficial, $complaint, $label, sendSms: $track === 'disciplinary');
        }

        return $events;
    }

    /**
     * @param array<string, mixed> $complaint
     * @param array<string, mixed> $actor
     * @return array<int, array<string, mixed>>
     */
    public function dispatchWorkflowTransition(array $complaint, string $action, array $actor): array
    {
        $results = [];
        $label = ucwords(str_replace('_', ' ', $action));

        $student = $this->findProfile((string) ($complaint['student_uuid'] ?? ''), 'student');
        if ($student !== null && $actor['role'] !== 'student') {
            $urgentSms = in_array($action, ['endorse_grade', 'promulgate_decree', 'issue_protective_order', 'vpaa_determination'], true);
            // A decision starts the 7-day appeal window, so it is the one thing the
            // student must have in writing. Intermediate steps stay on Telegram.
            $results[] = $this->notifyProfile(
                $student,
                $complaint,
                $label,
                sendSms: $urgentSms,
                sendEmail: ComplaintStateMachine::isDecisionAction($action)
            );
        }

        // Never tell a teacher about a disciplinary case: the notification alone would tip off the accused.
        if ($action === 'assign_teacher' && !empty($complaint['assigned_teacher']) && !AccessPolicy::isDisciplinary($complaint)) {
            $teacher = $this->findTeacherByName((string) $complaint['assigned_teacher']);
            if ($teacher !== null) {
                $results[] = $this->notifyProfile($teacher, $complaint, 'Assigned for Academic Review', sendSms: false);
            }
        }

        // A withdrawn academic complaint closes the HoD's file on it.
        if ($action === 'withdraw') {
            $hod = $this->findFirstByRole('hod');
            if ($hod !== null) {
                $results[] = $this->notifyProfile($hod, $complaint, 'Complaint Withdrawn by Student', sendSms: false);
            }
        }

        if ($action === 'joint_referral') {
            $dc = $this->findFirstByRole('dc');
            if ($dc !== null) {
                $results[] = $this->notifyProfile($dc, $complaint, 'Joint Referral to Disciplinary Committee Docket', sendSms: true);
            }
        }

        // The VPAA's decision on an appeal may confirm a second false-complaint warning.
        if ($action === 'vpaa_determination' && $this->pdo instanceof PDO && !empty($complaint['student_uuid'])) {
            $open = $this->pdo->prepare("SELECT 1 FROM student_conduct_cases WHERE student_uuid = :s AND status = 'open' LIMIT 1");
            $open->execute(['s' => $complaint['student_uuid']]);
            if ($open->fetch()) {
                $results = array_merge($results, $this->dispatchConductCaseOpened((string) $complaint['student_uuid']));
            }
        }

        // The Disciplinary Committee is told what the Council did with its recommendation.
        if ($action === 'record_council_resolution') {
            $dc = $this->findFirstByRole('dc');
            if ($dc !== null) {
                $results[] = $this->notifyProfile($dc, $complaint, 'University Council Decision Recorded', sendSms: false);
            }
        }

        // The teacher concerned is told the final decision, and only that (decided 5 Dec 2026).
        // They still never see the case file, the complainant or the statements.
        if ($action === 'promulgate_decree' && AccessPolicy::isDisciplinary($complaint)) {
            $teacher = $this->findNamedTeacher($complaint);
            if ($teacher !== null) {
                $results[] = $this->notifyWithContent(
                    $teacher,
                    (string) $complaint['id'],
                    'Final Decision Issued to Teacher',
                    self::buildTeacherDecisionContent($complaint),
                    sendSms: true
                );
            }
        }

        if ($action === 'submit_dc_recommendation' || $action === 'file_appeal') {
            $exec = $this->findFirstByRole('president');
            if ($exec !== null) {
                $results[] = $this->notifyProfile($exec, $complaint, $label, sendSms: true);
            }
        }

        return $results;
    }

    /**
     * Two active false-complaint warnings: the Disciplinary Committee decides the penalty.
     * The notice names no student and no complaint; the details are in the portal.
     *
     * @return array<int, array<string, mixed>>
     */
    public function dispatchConductCaseOpened(string $studentUuid): array
    {
        $dc = $this->findFirstByRole('dc');
        if ($dc === null) {
            return [];
        }
        $label = 'Student Conduct Case Opened';
        $body = '<p>A student now has two confirmed warnings for false complaints. A student conduct case is waiting for the Disciplinary Committee to decide the penalty.</p>'
            . '<p>Please sign in to the Ambo CMS portal to see the case.</p>';
        $content = [
            'subject' => 'Ambo CMS: a student conduct case needs a decision',
            'telegram_html' => "⚖️ <b>Student conduct case opened</b>\nA student has two confirmed warnings for false complaints. Sign in to the portal to decide the penalty.",
            'email_html' => EmailChannel::renderInstitutionalTemplate($label, 'Conduct case', $body, null),
            'sms_text' => 'Ambo CMS: a student conduct case needs the Disciplinary Committee. Sign in to the portal.',
            'track_button' => false,
        ];
        // No complaint ID: the outbox row is logged without one.
        return [$this->notifyWithContent($dc, '', $label, $content, sendSms: false)];
    }

    /**
     * @param array<string, mixed> $profile
     * @param array<string, mixed> $complaint
     * @return array<string, mixed>
     */
    public function notifyProfile(array $profile, array $complaint, string $eventLabel, bool $sendSms = false, bool $sendEmail = true): array
    {
        $role = (string) ($profile['role'] ?? 'student');
        $content = self::buildSafeContent($complaint, $role, $eventLabel);
        return $this->notifyWithContent($profile, (string) $complaint['id'], $eventLabel, $content, $sendSms, $sendEmail);
    }

    /**
     * Send already-built content on every channel the recipient has switched on, and log each send.
     *
     * @param array<string, mixed> $profile
     * @param array{subject: string, telegram_html: string, email_html: string, sms_text: string, track_button?: bool} $content
     * @return array<string, mixed>
     */
    public function notifyWithContent(array $profile, string $complaintId, string $eventLabel, array $content, bool $sendSms = false, bool $sendEmail = true): array
    {
        $role = (string) ($profile['role'] ?? 'student');
        $appUrl = rtrim(Env::get('APP_URL', 'https://ambo-cms.vercel.app'), '/');
        $summary = ['recipient_role' => $role, 'channels' => []];

        if (!empty($profile['notify_telegram']) && !empty($profile['telegram_chat_id'])) {
            $buttons = ($content['track_button'] ?? true)
                ? [[['text' => "Track {$complaintId}", 'url' => "{$appUrl}/track_complaint.html?id={$complaintId}"]]]
                : [];
            $res = $this->telegram->sendMessage(
                (string) $profile['telegram_chat_id'],
                $content['telegram_html'],
                $buttons
            );
            $this->logOutbox($complaintId, (string) $profile['id'], 'telegram', $eventLabel, 'tg:' . substr((string) $profile['telegram_chat_id'], 0, 4) . '***', ['text' => $content['telegram_html']], $res);
            $summary['channels']['telegram'] = $res['status'];
        }

        if ($sendEmail && !empty($profile['notify_email']) && !empty($profile['email'])) {
            $res = $this->email->send((string) $profile['email'], (string) ($profile['full_name'] ?? 'User'), $content['subject'], $content['email_html']);
            $this->logOutbox($complaintId, (string) $profile['id'], 'email', $eventLabel, self::maskEmail((string) $profile['email']), ['subject' => $content['subject']], $res);
            $summary['channels']['email'] = $res['status'];
        }

        if ($sendSms && !empty($profile['notify_sms']) && !empty($profile['phone_e164'])) {
            $res = $this->sms->send((string) $profile['phone_e164'], $content['sms_text']);
            $this->logOutbox($complaintId, (string) $profile['id'], 'sms', $eventLabel, self::maskPhone((string) $profile['phone_e164']), ['message' => $content['sms_text']], $res);
            $summary['channels']['sms'] = $res['status'];
        }

        return $summary;
    }

    /**
     * @param array<string, mixed> $payload
     * @param array{ok: bool, status: string, message_id: ?string, error: ?string} $result
     */
    private function logOutbox(
        string $complaintId,
        string $recipientUuid,
        string $channel,
        string $eventType,
        string $maskedTarget,
        array $payload,
        array $result
    ): void {
        if (!$this->pdo instanceof PDO) {
            return;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO notification_outbox (complaint_id, recipient_uuid, channel, event_type, recipient_target_masked, payload_json, status, provider_message_id, error_message, attempts, sent_at)
             VALUES (:cid, :ruid, :ch, :ev, :mask, :payload, :status, :mid, :err, 1, :sent_at)'
        );
        $stmt->execute([
            'cid' => $complaintId === '' ? null : $complaintId,
            'ruid' => $recipientUuid,
            'ch' => $channel,
            'ev' => $eventType,
            'mask' => $maskedTarget,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'status' => $result['status'],
            'mid' => $result['message_id'],
            'err' => $result['error'],
            'sent_at' => in_array($result['status'], ['sent', 'simulated'], true) ? gmdate('Y-m-d\TH:i:s\Z') : null,
        ]);
    }

    private function findProfile(string $uuid, string $fallbackRole): ?array
    {
        if (!$this->pdo instanceof PDO) {
            return null;
        }
        if ($uuid !== '') {
            $stmt = $this->pdo->prepare('SELECT * FROM profiles WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $uuid]);
            $row = $stmt->fetch();
            if (is_array($row)) {
                return $row;
            }
        }
        return $this->findFirstByRole($fallbackRole);
    }

    private function findFirstByRole(string $role): ?array
    {
        if (!$this->pdo instanceof PDO) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM profiles WHERE role = :role ORDER BY created_at ASC LIMIT 1');
        $stmt->execute(['role' => $role]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * The teacher the case names, by account first and then by exact name. Never a fallback:
     * a decision sent to the wrong teacher would disclose a disciplinary outcome.
     *
     * @param array<string, mixed> $complaint
     */
    private function findNamedTeacher(array $complaint): ?array
    {
        if (!$this->pdo instanceof PDO) {
            return null;
        }
        $uuid = (string) ($complaint['assigned_teacher_uuid'] ?? '');
        if ($uuid !== '') {
            $stmt = $this->pdo->prepare("SELECT * FROM profiles WHERE id = :id AND role = 'teacher' LIMIT 1");
            $stmt->execute(['id' => $uuid]);
            $row = $stmt->fetch();
            if (is_array($row)) {
                return $row;
            }
        }
        $name = trim((string) ($complaint['assigned_teacher'] ?? ''));
        return $name !== '' ? $this->findTeacherByName($name) : null;
    }

    private function findTeacherByName(string $name): ?array
    {
        if (!$this->pdo instanceof PDO) {
            return null;
        }
        $stmt = $this->pdo->prepare("SELECT * FROM profiles WHERE role = 'teacher' AND full_name = :name LIMIT 1");
        $stmt->execute(['name' => $name]);
        $row = $stmt->fetch();
        // No fallback: notifying "some other teacher" would send case details to the wrong person.
        return is_array($row) ? $row : null;
    }

    public static function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);
        if (count($parts) !== 2) {
            return '***';
        }
        return substr($parts[0], 0, 2) . '***@' . $parts[1];
    }

    public static function maskPhone(string $phone): string
    {
        if (strlen($phone) <= 6) {
            return '***';
        }
        return substr($phone, 0, 5) . '****' . substr($phone, -3);
    }
}
