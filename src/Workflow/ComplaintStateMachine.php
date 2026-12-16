<?php

declare(strict_types=1);

namespace AmboCMS\Workflow;

use DomainException;

/**
 * Enforces Ambo University's statutory 6-role, dual-track complaint state machine,
 * Sealed Identity redaction, SLA timestamps, and tracking step projections.
 */
final class ComplaintStateMachine
{
    public const TRACK_ACADEMIC = 'academic';
    public const TRACK_DISCIPLINARY = 'disciplinary';

    /**
     * Case references are random, e.g. AMB-7K3Q-X9PD, and are the only thing needed to
     * track a case without signing in (decided 6 Dec 2026; the separate PIN was dropped).
     * 8 characters from Crockford's base-32 alphabet give about 1.1 trillion codes, so they
     * cannot be guessed or counted through. No I, L, O or U: nothing to misread.
     * Old references in order (CMP-101) still work, but only for people signed in.
     */
    public const REFERENCE_PREFIX = 'AMB';
    public const REFERENCE_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /**
     * Academic triage actions. The HoD takes them, except on a complaint that names the
     * department's own HoD: that one is handled by the VPAA (the 'president' account),
     * because nobody handles a complaint about themselves (decided 6 Dec 2026).
     * ComplaintRepository::transition() checks which of the two may act on a given case.
     */
    public const HOD_ACTIONS = [
        'assign_teacher', 'endorse_grade', 'decline_complaint',
        'mark_false_complaint', 'request_revision', 'refer_to_dc',
    ];

    /** Statuses in which the HoD is actively reviewing an academic complaint. */
    public const HOD_REVIEW_STATUSES = ['pending', 'assigned', 'in_progress', 'needs_confirmation'];

    /**
     * Actions that a staff handler may optionally propagate from a Primary Case
     * to its linked companion cases. False-complaint warnings and individual appeals
     * or withdrawals are excluded because they apply to a specific student.
     */
    public const LINKABLE_PROPAGATION_ACTIONS = [
        'assign_teacher', 'endorse_grade', 'decline_complaint',
        'schedule_hearing', 'submit_dc_recommendation', 'record_council_resolution',
        'promulgate_decree', 'remand_dc',
    ];

    public static function canPropagateToLinked(string $action): bool
    {
        return in_array($action, self::LINKABLE_PROPAGATION_ACTIONS, true);
    }

    /**
     * Why the President sends a case back for a new hearing (decided 6 Dec 2026).
     * 'other' needs the President's own words.
     */
    public const REMAND_REASONS = [
        'not_heard' => 'Someone was not heard (the teacher or a key witness)',
        'evidence_missed' => 'Evidence that was submitted was not considered',
        'new_evidence' => 'New evidence came up after the hearing',
        'penalty_mismatch' => 'The penalty does not match the findings',
        'procedure_breach' => 'A rule of procedure was not followed (e.g. a conflict of interest)',
        'other' => 'Other',
    ];

    /**
     * Map of workflow actions -> allowed roles, required source statuses, and resulting status.
     *
     * @var array<string, array{roles: string[], from: string[], to: string}>
     */
    private const TRANSITIONS = [
        'assign_teacher' => [
            'roles' => ['hod', 'vpaa'],
            'from' => ['pending'],
            'to' => 'assigned',
        ],
        'endorse_grade' => [
            'roles' => ['hod', 'vpaa'],
            'from' => ['needs_confirmation'],
            'to' => 'resolved',
        ],
        'escalate_vpaa' => [
            'roles' => ['hod', 'teacher'],
            'from' => ['needs_confirmation', 'in_progress'],
            'to' => 'academic_appeal',
        ],
        // "Not upheld": the complaint fails, but was made in good faith. No warning.
        // Every decline must state the facts it rests on (decided 6 Dec 2026).
        'decline_complaint' => [
            'roles' => ['hod', 'vpaa', 'dc'],
            'from' => ['pending', 'assigned', 'in_progress', 'needs_confirmation', 'dc_intake', 'flagged_investigation'],
            'to' => 'declined',
        ],
        // "False complaint": the student knew it was untrue. Needs written facts (attached proof
        // is optional), at any point of the HoD's review, and gives the student a warning.
        // (Replaces 'flag_investigation'; old flagged cases are still heard or declined by the DC.)
        'mark_false_complaint' => [
            'roles' => ['hod', 'vpaa'],
            'from' => ['pending', 'assigned', 'in_progress', 'needs_confirmation'],
            'to' => 'declined',
        ],
        'request_revision' => [
            'roles' => ['hod', 'vpaa'],
            'from' => ['needs_confirmation'],
            'to' => 'in_progress',
        ],
        // An HoD who teaches responds as the teacher concerned on a complaint about them.
        'teacher_respond' => [
            'roles' => ['teacher', 'hod'],
            'from' => ['assigned', 'in_progress'],
            'to' => 'needs_confirmation', // may override to 'in_progress'
        ],
        // Disciplinary complaints go straight to Disciplinary Committee (decided 2 Dec 2026).
        // The Gender Directorate is read-only, so it has no actions here.
        'refer_to_dc' => [
            'roles' => ['hod', 'vpaa'],
            'from' => ['pending', 'assigned', 'in_progress', 'needs_confirmation'],
            'to' => 'dc_intake',
        ],
        'return_to_hod' => [
            'roles' => ['dc'],
            'from' => ['dc_intake'],
            'to' => 'pending',
        ],
        // Cases flagged as possibly false before 6 Dec 2026 are heard or declined by the DC.
        // Also from dc_hearing: after a remand the Committee has 48 hours to set the new
        // hearing date, and that date then becomes the deadline (decided 6 Dec 2026).
        'schedule_hearing' => [
            'roles' => ['dc'],
            'from' => ['dc_intake', 'flagged_investigation', 'dc_hearing'],
            'to' => 'dc_hearing',
        ],
        'submit_dc_recommendation' => [
            'roles' => ['dc'],
            'from' => ['joint_docket', 'dc_hearing', 'escalated', 'committee_review'],
            'to' => 'sanction_recommended',
        ],
        // The University Council has no login. The Disciplinary Committee records the
        // Council's resolution from its signed minutes and sends it to the President.
        'record_council_resolution' => [
            'roles' => ['dc'],
            'from' => ['sanction_recommended'],
            'to' => 'council_decided',
        ],
        // The President endorses the Council's final penalty, never Disciplinary Committee's directly.
        'promulgate_decree' => [
            'roles' => ['president'],
            'from' => ['council_decided', 'president_review'],
            'to' => 'resolved',
        ],
        // The President receives the case only once the Council has decided (6 Dec 2026),
        // so a case can be sent back for a new hearing only from that point.
        'remand_dc' => [
            'roles' => ['president'],
            'from' => ['council_decided'],
            'to' => 'dc_hearing',
        ],
        'vpaa_determination' => [
            // Normally the VPAA. Where the VPAA already handled the case at first instance,
            // only the President may decide the appeal: see assertAppealIsHeardByAnotherOffice.
            'roles' => ['vpaa', 'president'],
            'from' => ['academic_appeal'],
            'to' => 'resolved',
        ],
        // The student may withdraw an academic complaint at any point before it
        // is closed. Disciplinary complaints can never be withdrawn (decided 2 Dec 2026).
        'withdraw' => [
            'roles' => ['student'],
            'from' => ['pending', 'assigned', 'in_progress', 'needs_confirmation', 'academic_appeal'],
            'to' => 'withdrawn',
        ],
        // A teacher appeals a decided disciplinary case directly from their Faculty Dashboard
        // (only after the final decision is sent to them; never via an in-person entry).
        'file_appeal' => [
            'roles' => ['student', 'teacher'],
            'from' => ['resolved', 'declined'],
            'to' => 'academic_appeal', // switches to 'president_review' for misconduct track
        ],
    ];

    /**
     * Validate a transition and return the target status.
     */
    public static function resolveTargetStatus(
        string $action,
        string $actorRole,
        string $currentStatus,
        string $track,
        ?string $requestedTeacherAction = null,
        string $handlerRole = 'hod'
    ): string {
        if (!isset(self::TRANSITIONS[$action])) {
            throw new DomainException("Unknown workflow action: {$action}", 400);
        }

        $rule = self::TRANSITIONS[$action];
        if (!in_array($actorRole, $rule['roles'], true)) {
            throw new DomainException("Role '{$actorRole}' is not authorized to perform '{$action}'.", 403);
        }

        if (!in_array($currentStatus, $rule['from'], true)) {
            throw new DomainException("Action '{$action}' is invalid while complaint is in '{$currentStatus}' status.", 422);
        }

        if ($action === 'withdraw' && $track !== self::TRACK_ACADEMIC) {
            throw new DomainException('Disciplinary complaints cannot be withdrawn.', 422);
        }

        self::assertAppealIsHeardByAnotherOffice($action, $actorRole, $handlerRole);

        if ($action === 'teacher_respond' && $requestedTeacherAction !== null) {
            if (!in_array($requestedTeacherAction, ['needs_confirmation', 'in_progress'], true)) {
                throw new DomainException("Invalid teacher response status '{$requestedTeacherAction}'.", 422);
            }
            return $requestedTeacherAction;
        }

        if ($action === 'file_appeal') {
            return $track === self::TRACK_DISCIPLINARY ? 'president_review' : 'academic_appeal';
        }

        return $rule['to'];
    }

    /**
     * Nobody decides an appeal against their own decision.
     *
     * An academic appeal is the VPAA's to decide - unless the VPAA is the office that
     * handled the complaint in the first place, which happens when it names the department's
     * own HoD. Then the appeal goes up to the President, because a VPAA ruling on their own
     * determination is not an appeal at all.
     */
    private static function assertAppealIsHeardByAnotherOffice(string $action, string $actorRole, string $handlerRole): void
    {
        if ($action !== 'vpaa_determination') {
            return;
        }

        if ($handlerRole === 'vpaa') {
            if ($actorRole !== 'president') {
                throw new DomainException(
                    'The VPAA handled this complaint, so the appeal against it is for the President to decide.',
                    403
                );
            }
            return;
        }

        if ($actorRole !== 'vpaa') {
            throw new DomainException('An academic appeal is decided by the VPAA.', 403);
        }
    }

    private const LINK_TIMELINE_TITLES = [
        'Linked to Primary Case',
        'Companion Case Linked',
        'Unlinked from Primary Case',
        'Companion Case Unlinked',
    ];

    /**
     * Enforce server-side Sealed Identity protection so faculty never see complainant PII.
     *
     * @param array<string, mixed> $complaint
     * @return array<string, mixed>
     */
    public static function redactForRole(array $complaint, string $viewerRole): array
    {
        $isSealed = !empty($complaint['is_identity_sealed']) || ($complaint['severity'] ?? '') === 'serious';
        if ($viewerRole === 'teacher' && $isSealed) {
            $complaint['student_name'] = 'Verified Enrolled Student (Sealed)';
            $complaint['student_id'] = 'Hidden (sealed identity)';
            $complaint['student_uuid'] = null;
        }
        // Students and teachers must never see cross-case linking IDs or raw linking timeline entries.
        if (in_array($viewerRole, ['student', 'teacher'], true)) {
            unset($complaint['parent_case_id'], $complaint['linked_cases'], $complaint['related_cases'], $complaint['parent_case_summary']);
            if (isset($complaint['timeline']) && is_array($complaint['timeline'])) {
                $complaint['timeline'] = array_values(array_filter(
                    $complaint['timeline'],
                    static fn ($entry): bool => !in_array((string) ($entry['title'] ?? ''), self::LINK_TIMELINE_TITLES, true)
                ));
            }
        }
        if ($viewerRole !== 'teacher') {
            unset($complaint['consolidation_notice']);
        }

        return $complaint;
    }

    public static function newReference(): string
    {
        $chars = '';
        for ($i = 0; $i < 8; $i++) {
            $chars .= self::REFERENCE_ALPHABET[random_int(0, 31)];
        }
        return self::REFERENCE_PREFIX . '-' . substr($chars, 0, 4) . '-' . substr($chars, 4, 4);
    }

    /**
     * Tidy what a person typed: any case, spaces or dashes anywhere, and the letters
     * people confuse with digits (O for 0, I or L for 1). "amb 7k3q x9pd" -> "AMB-7K3Q-X9PD".
     * Anything that is not a new-style reference comes back upper-cased and trimmed.
     */
    public static function normalizeReference(string $raw): string
    {
        $upper = strtoupper(trim($raw));
        $compact = preg_replace('/[\s\-_]+/', '', $upper) ?? '';
        if (str_starts_with($compact, self::REFERENCE_PREFIX) && strlen($compact) === strlen(self::REFERENCE_PREFIX) + 8) {
            $body = strtr(substr($compact, strlen(self::REFERENCE_PREFIX)), ['O' => '0', 'I' => '1', 'L' => '1']);
            $candidate = self::REFERENCE_PREFIX . '-' . substr($body, 0, 4) . '-' . substr($body, 4, 4);
            if (self::isRandomReference($candidate)) {
                return $candidate;
            }
        }
        return $upper;
    }

    public static function isRandomReference(string $ref): bool
    {
        return preg_match('/^AMB-[0-9A-HJKMNP-TV-Z]{4}-[0-9A-HJKMNP-TV-Z]{4}$/', $ref) === 1;
    }

    /**
     * Does this action close the case with a decision the student is entitled to read?
     *
     * Read straight off the transition table, so an action added later is counted
     * without anyone having to remember this list. Students are emailed only for
     * these (decided 6 Dec 2026); every other step reaches them on Telegram and in
     * the portal, which keeps the mailbox for the things that actually need it.
     */
    public static function isDecisionAction(string $action): bool
    {
        $to = self::TRANSITIONS[$action]['to'] ?? null;
        return $to === 'resolved' || $to === 'declined';
    }

    public static function computeSlaDueAt(string $track, string $status): ?string
    {
        if (in_array($status, ['resolved', 'declined', 'withdrawn'], true)) {
            return null;
        }

        $hours = $track === self::TRACK_DISCIPLINARY ? 48 : 72;
        return gmdate('Y-m-d\TH:i:s\Z', time() + ($hours * 3600));
    }

    public static function computeAppealDeadline(string $status): ?string
    {
        if (!in_array($status, ['resolved', 'declined'], true)) {
            return null;
        }

        return gmdate('Y-m-d\TH:i:s\Z', time() + (7 * 86400));
    }

    /**
     * Build ordered workflow stages for the visual tracking stepper.
     *
     * @return array<int, array{key: string, label: string, state: string}>
     */
    public static function buildTrackingStages(string $track, string $status): array
    {
        if ($track === self::TRACK_DISCIPLINARY) {
            $stages = [
                ['key' => 'intake', 'label' => 'Received by Committee'],
                ['key' => 'hearing', 'label' => 'Committee Hearing'],
                ['key' => 'recommendation', 'label' => 'Committee Recommendation'],
                ['key' => 'council', 'label' => 'Council Decision'],
                ['key' => 'decree', 'label' => "President's Final Decision"],
            ];
            $stepIdx = match ($status) {
                'pending', 'dc_intake', 'gender_triaged', 'joint_docket' => 0,
                'dc_hearing', 'escalated', 'committee_review' => 1,
                'sanction_recommended' => 2,
                'council_decided' => 3,
                'resolved', 'president_review', 'declined' => 4,
                default => 0,
            };
        } else {
            $stages = [
                ['key' => 'submitted', 'label' => 'Submitted'],
                ['key' => 'triage', 'label' => 'Department Head Review'],
                ['key' => 'review', 'label' => 'Teacher Review'],
                ['key' => 'endorsed', 'label' => $status === 'withdrawn' ? 'Withdrawn by Student' : 'Approved & Closed'],
            ];
            $stepIdx = match ($status) {
                'pending' => 0,
                'assigned' => 1,
                'in_progress', 'needs_confirmation', 'academic_appeal' => 2,
                'resolved', 'declined', 'withdrawn' => 3,
                default => 0,
            };
        }

        foreach ($stages as $i => &$stage) {
            if ($i < $stepIdx) {
                $stage['state'] = 'completed';
            } elseif ($i === $stepIdx) {
                $stage['state'] = in_array($status, ['resolved', 'declined', 'withdrawn'], true) ? 'completed' : 'current';
            } else {
                $stage['state'] = 'pending';
            }
        }
        unset($stage);

        return $stages;
    }

    /**
     * Build a sanitized public/QR tracking summary (never leaks private statement or sealed PII).
     *
     * @param array<string, mixed> $complaint
     * @param array<int, array<string, mixed>> $timeline
     * @return array<string, mixed>
     */
    public static function buildPublicTrackingView(array $complaint, array $timeline): array
    {
        $track = (string) ($complaint['track'] ?? self::TRACK_ACADEMIC);
        $status = (string) ($complaint['status'] ?? 'pending');

        $safeTimeline = array_map(static function (array $row): array {
            return [
                'title' => (string) ($row['title'] ?? ''),
                // Entries written before 5 Dec 2026 say 'admin'/'committee'; show the current name.
                // The stored value is left alone because the entry hash covers it.
                'actor_role' => \AmboCMS\Security\AuthMiddleware::normalizeRole((string) ($row['actor_role'] ?? '')),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'entry_hash' => substr((string) ($row['entry_hash'] ?? ''), 0, 12),
            ];
        }, $timeline);

        return [
            'id' => (string) $complaint['id'],
            'department' => (string) ($complaint['department'] ?? ''),
            'course' => (string) ($complaint['course'] ?? ''),
            'category' => (string) ($complaint['category'] ?? ''),
            'track' => $track,
            'status' => $status,
            'is_identity_sealed' => !empty($complaint['is_identity_sealed']),
            'submitted_date' => (string) ($complaint['submitted_date'] ?? ''),
            'sla_due_at' => $complaint['sla_due_at'] ?? null,
            'appeal_deadline_at' => $complaint['appeal_deadline_at'] ?? null,
            'stages' => self::buildTrackingStages($track, $status),
            'timeline' => $safeTimeline,
        ];
    }
}
