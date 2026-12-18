<?php

declare(strict_types=1);

namespace AmboCMS\Notifications;

use AmboCMS\Config\Env;
use AmboCMS\Database\SupabaseDb;
use AmboCMS\Http\HttpClientInterface;
use AmboCMS\Workflow\ComplaintStateMachine;
use PDO;

/**
 * Tells the right people when something happens to a case, on every channel each person
 * has switched on (Telegram, email), and logs every send in notification_outbox.
 *
 * Who is told: NotificationMessages decides which audiences hear about an event and what
 * they read. This class finds the actual people:
 *   student    the complainant's own account, and nobody else
 *   teacher    the teacher the case names, by account (never by name, never a fallback)
 *   handler    the Head of Department of the complaint's department, or every VPAA account
 *              when the complaint names that HoD
 *   dc, vpaa, president, gender   every active account with that role
 * Students are emailed on submission (created) and for decisions (the case is resolved or
 * declined), because a decision starts the 7-day appeal window; every other step reaches
 * them on Telegram and in the portal. Staff get every notice by email.
 * Deactivated accounts and the person who took the action are never told. On a
 * disciplinary case the teacher concerned is notified only when a hearing is scheduled
 * (redacted in-person defense notice) and when the final decision is issued, even if
 * they also hold a staff role.
 *
 * The complaint is always re-read from the database here, unredacted. Endpoints pass the
 * copy redacted for the person who acted; a teacher's copy of a sealed complaint has no
 * student account, and the notice would otherwise not reach the student.
 */
final class NotificationDispatcher
{
    private TelegramChannel $telegram;
    private EmailChannel $email;

    public function __construct(
        private readonly ?PDO $pdo,
        HttpClientInterface $http,
        ?EmailChannel $emailOverride = null
    ) {
        $this->telegram = new TelegramChannel($http, $pdo);
        $this->email = $emailOverride ?? new EmailChannel($http);
    }

    /**
     * @param array<string, mixed> $complaint
     * @return array<int, array<string, mixed>>
     */
    public function dispatchComplaintCreated(array $complaint): array
    {
        return $this->dispatchEvent('created', $complaint, ['actor_id' => null]);
    }

    /**
     * @param array<string, mixed> $complaint
     * @param array<string, mixed> $actor
     * @return array<int, array<string, mixed>>
     */
    public function dispatchWorkflowTransition(array $complaint, string $action, array $actor): array
    {
        $fresh = $this->reload($complaint);
        $ctx = [
            'actor_role' => (string) ($actor['role'] ?? ''),
            'actor_id' => (string) ($actor['id'] ?? ''),
            'teacher_was_sent' => $this->wasSentToTeacher((string) ($fresh['id'] ?? '')),
        ];
        if ($action === 'vpaa_determination') {
            $ctx['warning_status'] = $this->warningStatus((string) ($fresh['id'] ?? ''));
        }

        $results = $this->dispatchEvent($action, $fresh, $ctx);

        // The VPAA's decision on an appeal may confirm a second false-complaint warning.
        if ($action === 'vpaa_determination' && $this->pdo instanceof PDO && !empty($fresh['student_uuid'])) {
            try {
                $open = $this->pdo->prepare("SELECT 1 FROM student_conduct_cases WHERE student_uuid = :s AND status = 'open' LIMIT 1");
                $open->execute(['s' => $fresh['student_uuid']]);
                if ($open->fetch()) {
                    $results = array_merge($results, $this->dispatchConductCaseOpened((string) $fresh['student_uuid']));
                }
            } catch (\PDOException) {
                // No conduct-case table yet: nothing to tell.
            }
        }

        return $results;
    }

    /**
     * Daily reminder for a case past its deadline, sent to whoever has to act next.
     *
     * @param array<string, mixed> $complaint
     * @return array<int, array<string, mixed>>
     */
    public function dispatchOverdue(array $complaint): array
    {
        $status = (string) ($complaint['status'] ?? '');
        $audiences = match (true) {
            in_array($status, ['assigned', 'in_progress'], true) => ['teacher', 'handler'],
            in_array($status, ['pending', 'needs_confirmation'], true) => ['handler'],
            $status === 'academic_appeal' => [in_array((string) ($complaint['handler_role'] ?? 'hod'), ['vpaa', 'president'], true) ? 'president' : 'vpaa'],
            in_array($status, ['council_decided', 'president_review'], true) => ['president'],
            default => ['dc'],
        };
        // A pending disciplinary report is with the Committee, not the HoD.
        if ($status === 'pending' && in_array((string) ($complaint['track'] ?? ''), ['disciplinary', 'misconduct'], true)) {
            $audiences = ['dc'];
        }
        return $this->dispatchEvent('overdue', $complaint, ['actor_id' => null], $audiences);
    }

    /**
     * Two confirmed false-complaint warnings: the Disciplinary Committee decides the penalty.
     * The notice names no student and no complaint; the details are in the portal.
     *
     * @return array<int, array<string, mixed>>
     */
    public function dispatchConductCaseOpened(string $studentUuid): array
    {
        return $this->notifyConductProfiles(
            $this->profilesWithRole('dc'),
            'conduct_case_opened',
            [
                'subject' => 'Ambo University: a student conduct case needs a decision',
                'heading' => 'A student conduct case needs a decision',
                'lead' => 'A student now has two confirmed warnings for false complaints, so a student conduct case has opened.',
                'next' => 'The Disciplinary Committee decides the penalty under the university\'s rules and the Higher Education Proclamation, naming the rule it applies. Sign in to see the case.',
                'action' => $this->conductButton('Open Conduct Cases'),
                'discreet' => true,
                'short' => 'A student conduct case needs the Disciplinary Committee.',
            ],
            excludeId: $studentUuid
        );
    }

    /**
     * @param array<string, mixed> $case
     * @return array<int, array<string, mixed>>
     */
    public function dispatchConductPenaltyRecorded(array $case): array
    {
        $studentUuid = (string) ($case['student_uuid'] ?? '');
        if ($studentUuid === '') {
            return [];
        }
        $deadline = StatusText::deadline((string) ($case['appeal_deadline_at'] ?? ''));
        $next = 'If you disagree, you can appeal to the President'
            . ($deadline !== null ? " until {$deadline}" : ' within 7 days')
            . '. Sign in and open Conduct & Warnings to read the decision or file an appeal.';
        return $this->notifyConductProfiles(
            $this->profileById($studentUuid, ['student']),
            'conduct_penalty_recorded',
            [
                'subject' => 'Ambo University: update on your student conduct record',
                'heading' => 'A student conduct decision has been recorded',
                'lead' => 'The Disciplinary Committee has recorded a decision following two confirmed false-complaint warnings.',
                'details' => array_filter([
                    'Penalty' => (string) ($case['penalty'] ?? ''),
                    'Legal basis' => (string) ($case['legal_basis'] ?? ''),
                    'Appeal deadline' => $deadline ?? '',
                ]),
                'next' => $next,
                'action' => $this->conductButton('View Conduct & Warnings'),
                'authority' => true,
                'discreet' => true,
                'short' => 'There is an update on your student conduct record.',
            ]
        );
    }

    /**
     * @param array<string, mixed> $case
     * @return array<int, array<string, mixed>>
     */
    public function dispatchConductAppealFiled(array $case): array
    {
        return $this->notifyConductProfiles(
            $this->profilesWithRole('president'),
            'conduct_appeal_filed',
            [
                'subject' => 'Ambo University: a student conduct appeal needs your decision',
                'heading' => 'A student conduct appeal needs the President\'s decision',
                'lead' => 'A student has appealed a Disciplinary Committee penalty on a student conduct case.',
                'next' => 'Sign in to review the underlying warnings, the Committee\'s penalty, and the student\'s grounds of appeal.',
                'action' => $this->conductButton('Open Conduct Appeals'),
                'discreet' => true,
                'short' => 'A student conduct appeal needs the President\'s decision.',
            ],
            excludeId: (string) ($case['student_uuid'] ?? '')
        );
    }

    /**
     * @param array<string, mixed> $case
     * @return array<int, array<string, mixed>>
     */
    public function dispatchConductAppealDecided(array $case, string $actorId = ''): array
    {
        $outcomeLabel = match ((string) ($case['status'] ?? '')) {
            'upheld' => 'Penalty upheld',
            'changed' => 'Penalty changed',
            'overturned' => 'Penalty overturned',
            default => 'Appeal decided',
        };
        $msg = [
            'subject' => 'Ambo University: decision on student conduct appeal',
            'heading' => 'Final decision on a student conduct appeal',
            'lead' => "The President has decided the student conduct appeal ({$outcomeLabel}).",
            'details' => array_filter([
                'Outcome' => $outcomeLabel,
                'Final penalty' => (string) ($case['penalty'] ?? ''),
                'Legal basis' => (string) ($case['legal_basis'] ?? ''),
            ]),
            'next' => 'Sign in to read the full reasons recorded on the conduct case.',
            'action' => $this->conductButton('View Conduct Decision'),
            'authority' => true,
            'discreet' => true,
            'short' => 'A student conduct appeal has been decided.',
        ];
        $studentUuid = (string) ($case['student_uuid'] ?? '');
        $results = $this->notifyConductProfiles(
            $this->profileById($studentUuid, ['student']),
            'conduct_appeal_decided',
            $msg,
            excludeId: $actorId
        );
        return array_merge(
            $results,
            $this->notifyConductProfiles(
                $this->profilesWithRole('dc'),
                'conduct_appeal_decided',
                $msg,
                excludeId: $actorId
            )
        );
    }

    /**
     * @param array<int, array<string, mixed>> $profiles
     * @param array<string, mixed> $msg
     * @return array<int, array<string, mixed>>
     */
    private function notifyConductProfiles(array $profiles, string $eventType, array $msg, string $excludeId = ''): array
    {
        $content = NotificationRenderer::render($msg, '');
        $results = [];
        foreach ($profiles as $profile) {
            $pid = (string) ($profile['id'] ?? '');
            if ($pid === '' || ($excludeId !== '' && hash_equals($excludeId, $pid))) {
                continue;
            }
            $results[] = $this->notifyWithContent($profile, '', $eventType, $content);
        }
        return $results;
    }

    /** @return array{label: string, url: string} */
    private function conductButton(string $label): array
    {
        $appUrl = rtrim(Env::get('APP_URL', 'https://ambo-cms.vercel.app'), '/');
        return ['label' => $label, 'url' => "{$appUrl}/student_conduct.html"];
    }

    /**
     * @param array<string, mixed> $complaint
     * @param array<string, mixed> $ctx
     * @param string[]|null $only limit to these audiences
     * @return array<int, array<string, mixed>>
     */
    private function dispatchEvent(string $event, array $complaint, array $ctx, ?array $only = null): array
    {
        $complaint = $this->reload($complaint);
        $ref = (string) ($complaint['id'] ?? '');
        $actorId = (string) ($ctx['actor_id'] ?? '');
        $namedTeacher = (string) ($complaint['assigned_teacher_uuid'] ?? '');

        $told = [];
        $results = [];
        foreach ($only ?? NotificationMessages::AUDIENCES as $audience) {
            $msg = NotificationMessages::build($event, $audience, $complaint, $ctx);
            if ($msg === null) {
                continue;
            }
            $content = NotificationRenderer::render($msg, $ref);
            foreach ($this->recipients($audience, $complaint) as $profile) {
                $id = (string) ($profile['id'] ?? '');
                if ($id === '' || isset($told[$id]) || $id === $actorId) {
                    continue;
                }
                // The teacher a case names never hears about it in a staff role.
                if ($audience !== 'teacher' && $namedTeacher !== '' && hash_equals($namedTeacher, $id)) {
                    continue;
                }
                $told[$id] = true;
                $email = $audience !== 'student' || $event === 'created' || ComplaintStateMachine::isDecisionAction($event);
                $results[] = $this->notifyWithContent($profile, $ref, $event, $content, sendEmail: $email) + ['audience' => $audience];
            }
        }
        return $results;
    }

    /**
     * @param array<string, mixed> $complaint
     * @return array<int, array<string, mixed>>
     */
    private function recipients(string $audience, array $complaint): array
    {
        return match ($audience) {
            'student' => $this->profileById((string) ($complaint['student_uuid'] ?? ''), ['student']),
            'teacher' => $this->profileById((string) ($complaint['assigned_teacher_uuid'] ?? ''), ['teacher', 'hod']),
            'handler' => in_array((string) ($complaint['handler_role'] ?? 'hod'), ['vpaa', 'president'], true)
                ? $this->profilesWithRole('vpaa')
                : $this->headsOf((string) ($complaint['department'] ?? '')),
            'dc', 'vpaa', 'president', 'gender' => $this->profilesWithRole($audience),
            default => [],
        };
    }

    /**
     * @param string[] $roles
     * @return array<int, array<string, mixed>>
     */
    private function profileById(string $uuid, array $roles): array
    {
        if (!$this->pdo instanceof PDO || $uuid === '') {
            return [];
        }
        $stmt = $this->pdo->prepare('SELECT * FROM profiles WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $uuid]);
        $row = $stmt->fetch();
        if (!is_array($row) || !in_array(self::role($row), $roles, true) || !self::isActive($row)) {
            return [];
        }
        return [$row];
    }

    /** @return array<int, array<string, mixed>> */
    private function profilesWithRole(string $role): array
    {
        if (!$this->pdo instanceof PDO) {
            return [];
        }
        // Old role names are still read (TEAM_WORKFLOW_GUIDE.md §5).
        $names = match ($role) {
            'hod' => ['hod', 'admin'],
            'dc' => ['dc', 'asdc', 'committee'],
            default => [$role],
        };
        $marks = implode(', ', array_fill(0, count($names), '?'));
        $stmt = $this->pdo->prepare("SELECT * FROM profiles WHERE role IN ({$marks})");
        $stmt->execute($names);
        return array_values(array_filter($stmt->fetchAll() ?: [], [self::class, 'isActive']));
    }

    /**
     * The Head(s) of the complaint's own department. Nobody else: a notice sent to another
     * department's Head would show them a case they have no business seeing.
     *
     * @return array<int, array<string, mixed>>
     */
    private function headsOf(string $department): array
    {
        $department = trim($department);
        if ($department === '') {
            return [];
        }
        return array_values(array_filter(
            $this->profilesWithRole('hod'),
            static fn (array $p): bool => strcasecmp(trim((string) ($p['department'] ?? '')), $department) === 0
        ));
    }

    /**
     * @param array<string, mixed> $complaint
     * @return array<string, mixed>
     */
    private function reload(array $complaint): array
    {
        if (!$this->pdo instanceof PDO || empty($complaint['id'])) {
            return $complaint;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM complaints WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => (string) $complaint['id']]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : $complaint;
    }

    private function wasSentToTeacher(string $complaintId): bool
    {
        if (!$this->pdo instanceof PDO || $complaintId === '') {
            return false;
        }
        try {
            $stmt = $this->pdo->prepare("SELECT 1 FROM complaint_timeline WHERE complaint_id = :id AND title IN ('Assigned to Instructor', 'Assigned for Blind Remarking') LIMIT 1");
            $stmt->execute(['id' => $complaintId]);
            return (bool) $stmt->fetch();
        } catch (\PDOException) {
            return false;
        }
    }

    private function warningStatus(string $complaintId): ?string
    {
        if (!$this->pdo instanceof PDO || $complaintId === '') {
            return null;
        }
        try {
            $stmt = $this->pdo->prepare('SELECT status FROM student_warnings WHERE complaint_id = :id LIMIT 1');
            $stmt->execute(['id' => $complaintId]);
            $row = $stmt->fetch();
            return is_array($row) ? (string) $row['status'] : null;
        } catch (\PDOException) {
            return null;
        }
    }

    /**
     * Send already-built content on every channel the recipient has switched on, and log each send.
     *
     * @param array<string, mixed> $profile
     * @param array{subject: string, telegram_html: string, email_html: string, email_text?: string, button?: ?array{label: string, url: string}, track_button?: bool} $content
     * @return array<string, mixed>
     */
    public function notifyWithContent(array $profile, string $complaintId, string $eventLabel, array $content, bool $sendEmail = true): array
    {
        $role = self::role($profile);
        $summary = ['recipient_role' => $role, 'channels' => []];

        if (self::on($profile['notify_telegram'] ?? false) && !empty($profile['telegram_chat_id'])) {
            $button = $content['button'] ?? null;
            $buttons = is_array($button) ? [[['text' => (string) $button['label'], 'url' => (string) $button['url']]]] : [];
            $res = $this->telegram->sendMessage((string) $profile['telegram_chat_id'], $content['telegram_html'], $buttons);
            $this->logOutbox($complaintId, (string) $profile['id'], 'telegram', $eventLabel, 'tg:' . substr((string) $profile['telegram_chat_id'], 0, 4) . '***', ['text' => $content['telegram_html']], $res);
            $summary['channels']['telegram'] = $res['status'];
        }

        if ($sendEmail && self::on($profile['notify_email'] ?? false) && !empty($profile['email'])) {
            $res = $this->email->send((string) $profile['email'], (string) ($profile['full_name'] ?? ''), $content['subject'], $content['email_html'], (string) ($content['email_text'] ?? ''));
            $this->logOutbox($complaintId, (string) $profile['id'], 'email', $eventLabel, self::maskEmail((string) $profile['email']), ['subject' => $content['subject']], $res);
            $summary['channels']['email'] = $res['status'];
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

        SupabaseDb::insert($this->pdo, 'notification_outbox', [
            'complaint_id' => $complaintId === '' ? null : $complaintId,
            'recipient_uuid' => $recipientUuid,
            'channel' => $channel,
            'event_type' => $eventType,
            'recipient_target_masked' => $maskedTarget,
            'payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'status' => $result['status'],
            'provider_message_id' => $result['message_id'],
            'error_message' => $result['error'] === null ? null : mb_substr((string) $result['error'], 0, 500),
            'attempts' => 1,
            'sent_at' => in_array($result['status'], ['sent', 'simulated'], true) ? gmdate('Y-m-d\TH:i:s\Z') : null,
        ]);
    }

    /** @param array<string, mixed> $profile */
    private static function role(array $profile): string
    {
        return \AmboCMS\Security\AuthMiddleware::normalizeRole((string) ($profile['role'] ?? ''));
    }

    /** @param array<string, mixed> $profile */
    private static function isActive(array $profile): bool
    {
        return SupabaseDb::isActiveFlag($profile) && ($profile['is_active'] ?? null) !== '';
    }

    /** Postgres gives true/false, SQLite 1/0, older rows 't'/'f' or 'true'/'false'. */
    private static function on(mixed $value): bool
    {
        return !in_array($value, [false, 0, '0', 'f', 'false', '', null], true);
    }

    public static function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);
        if (count($parts) !== 2) {
            return '***';
        }
        return substr($parts[0], 0, 2) . '***@' . $parts[1];
    }
}
