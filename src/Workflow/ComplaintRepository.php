<?php

declare(strict_types=1);

namespace AmboCMS\Workflow;

use AmboCMS\Database\SupabaseDb;
use AmboCMS\Discipline\StudentWarnings;
use AmboCMS\Security\AccessPolicy;
use AmboCMS\Security\AuditLogger;
use DomainException;
use PDO;

/**
 * Persistence and query layer for complaints, timelines, attachments, and outbox rows.
 */
final class ComplaintRepository
{
    private const STAFF_LINK_VIEW_ROLES = ['hod', 'vpaa', 'dc', 'president', 'gender'];
    private const ALLOWED_URGENCIES = ['low', 'medium', 'high', 'critical'];
    private const ALLOWED_EVIDENCE_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'docx', 'mp3', 'm4a'];
    private const ALLOWED_FINDING_RULINGS = ['Substantiated', 'Partially Substantiated', 'Unsubstantiated'];
    private const ALLOWED_CATEGORIES = [
        'Assessment & Grading',
        'Attendance Policy',
        'Communication',
        'Teaching Quality',
        'Lab Resources',
        'Severe Misconduct / Harassment',
        'Sexual Harassment / Gender-Based',
        'Other',
    ];

    /** @var array<int, array<string, mixed>> */
    private array $lastPropagated = [];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Companion complaints updated during the most recent transition() call.
     *
     * @return array<int, array<string, mixed>>
     */
    public function consumeLastPropagated(): array
    {
        $rows = $this->lastPropagated;
        $this->lastPropagated = [];
        return $rows;
    }

    /**
     * List complaints scoped by viewer role and redact sealed identities for teachers.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listForUser(array $user): array
    {
        $role = (string) $user['role'];
        $rows = match ($role) {
            'student' => $this->queryAll(
                'SELECT * FROM complaints WHERE student_uuid = :uid OR student_id = :sid ORDER BY created_at DESC',
                ['uid' => $user['id'], 'sid' => $user['institutional_id']]
            ),
            'teacher' => $this->queryAll(
                "SELECT * FROM complaints
                 WHERE (assigned_teacher_uuid = :uid OR assigned_teacher = :tname)
                   AND track <> 'disciplinary' AND severity <> 'serious'
                   AND status IN ('assigned', 'in_progress', 'needs_confirmation', 'academic_appeal', 'resolved')
                 ORDER BY created_at DESC",
                ['uid' => $user['id'], 'tname' => $user['name']]
            ),
            'gender' => $this->queryAll(
                "SELECT * FROM complaints WHERE (track = 'disciplinary' OR severity = 'serious') AND is_gender_related = true ORDER BY created_at DESC"
            ),
            'hod' => $this->queryAll(
                "SELECT * FROM complaints WHERE track <> 'disciplinary' AND severity <> 'serious' ORDER BY created_at DESC"
            ),
            'dc' => $this->queryAll(
                "SELECT * FROM complaints
                 WHERE track = 'disciplinary'
                    OR status IN ('dc_intake', 'joint_docket', 'dc_hearing', 'sanction_recommended', 'council_decided', 'escalated', 'committee_review', 'flagged_investigation')
                 ORDER BY created_at DESC"
            ),
            'president', 'vpaa' => $this->queryAll('SELECT * FROM complaints ORDER BY created_at DESC'),
            default => [],
        };

        $rows = array_values(array_filter($rows, static fn (array $row): bool => AccessPolicy::canView($user, $row)));
        return array_map(static fn (array $row): array => ComplaintStateMachine::redactForRole($row, $role), $rows);
    }

    /**
     * Disciplinary hearing notices and final decisions for the named teacher, without complainant PII or statements.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listDisciplinaryDecisionsForTeacher(array $user): array
    {
        if (!in_array((string) ($user['role'] ?? ''), ['teacher', 'hod'], true)) {
            return [];
        }
        $rows = $this->queryAll(
            "SELECT id, status, hearing_date, remand_count, department, category, committee_decision, dc_recommended_penalty,
                    council_meeting_date, council_decision, council_reason, council_resolution_ref, final_penalty,
                    presidential_decree, appeal_deadline_at, submitted_date, updated_at, assigned_teacher_uuid, assigned_teacher,
                    track, severity
             FROM complaints
             WHERE (assigned_teacher_uuid = :uid OR assigned_teacher = :tname)
               AND (track = 'disciplinary' OR severity = 'serious')
               AND status IN ('dc_hearing', 'sanction_recommended', 'council_decided', 'resolved', 'president_review')
             ORDER BY updated_at DESC",
            ['uid' => $user['id'] ?? '', 'tname' => $user['name'] ?? '']
        );

        $out = [];
        foreach ($rows as $row) {
            if (!AccessPolicy::isNamedTeacher($user, $row)) {
                continue;
            }
            $status = (string) ($row['status'] ?? '');
            $isFinal = in_array($status, ['resolved', 'president_review'], true);
            $out[] = [
                'id' => (string) ($row['id'] ?? ''),
                'status' => $status,
                'hearing_date' => $row['hearing_date'] ?? null,
                'remand_count' => (int) ($row['remand_count'] ?? 0),
                'final_penalty' => $isFinal ? (string) ($row['final_penalty'] ?? '') : null,
                'council_resolution_ref' => $isFinal ? ($row['council_resolution_ref'] ?? null) : null,
                'appeal_deadline_at' => $isFinal ? ($row['appeal_deadline_at'] ?? null) : null,
                'issued_on' => substr((string) ($row['updated_at'] ?? $row['submitted_date'] ?? ''), 0, 10),
                'department' => $isFinal ? ($row['department'] ?? null) : null,
                'category' => $isFinal ? ($row['category'] ?? null) : null,
                'committee_decision' => $isFinal ? ($row['committee_decision'] ?? null) : null,
                'dc_recommended_penalty' => $isFinal ? ($row['dc_recommended_penalty'] ?? null) : null,
                'council_meeting_date' => $isFinal ? ($row['council_meeting_date'] ?? null) : null,
                'council_decision' => $isFinal ? ($row['council_decision'] ?? null) : null,
                'council_reason' => $isFinal ? ($row['council_reason'] ?? null) : null,
                'presidential_decree' => $isFinal ? ($row['presidential_decree'] ?? null) : null,
            ];
        }
        return $out;
    }

    public function findById(string $id, ?string $viewerRole = null): ?array
    {
        $id = ComplaintStateMachine::normalizeReference($id);
        $row = SupabaseDb::findOne($this->pdo, 'SELECT * FROM complaints WHERE id = :id LIMIT 1', ['id' => $id]);
        if ($row === null) {
            return null;
        }

        $row['timeline'] = $this->queryAll('SELECT * FROM complaint_timeline WHERE complaint_id = :id ORDER BY id ASC', ['id' => $id]);
        $row['attachments'] = $this->queryAll(
            'SELECT id, original_filename, mime_type, size_bytes, uploader_role, created_at FROM complaint_attachments WHERE complaint_id = :id ORDER BY created_at ASC',
            ['id' => $id]
        );

        return $viewerRole !== null ? ComplaintStateMachine::redactForRole($row, $viewerRole) : $row;
    }

    /**
     * Fetch one complaint for a user, or null if missing or forbidden (prevents ID probing).
     *
     * @param array<string, mixed> $user
     * @return array<string, mixed>|null
     */
    public function findForUser(string $id, array $user): ?array
    {
        $row = $this->findById($id);
        if ($row === null || !AccessPolicy::canView($user, $row)) {
            return null;
        }
        $role = (string) ($user['role'] ?? '');
        if (in_array($role, self::STAFF_LINK_VIEW_ROLES, true)) {
            $row['linked_cases'] = $this->findLinkedChildren((string) $row['id'], $user);
            $row['related_cases'] = $this->findRelatedCandidates($row, $user);
            if (!empty($row['parent_case_id'])) {
                $parent = $this->findById((string) $row['parent_case_id']);
                if ($parent !== null && AccessPolicy::canView($user, $parent)) {
                    $row['parent_case_summary'] = $this->summarizeCaseForStaff($parent);
                }
            }
        } elseif ($role === 'teacher') {
            $notice = $this->buildTeacherConsolidationNotice($row, $user);
            if ($notice !== null) {
                $row['consolidation_notice'] = $notice;
            }
        }
        return ComplaintStateMachine::redactForRole($row, $role);
    }

    /** @return array<int, array<string, mixed>> */
    public function getNotificationsForComplaint(string $complaintId): array
    {
        return $this->queryAll(
            'SELECT id, channel, event_type, recipient_target_masked, status, provider_message_id, sent_at, created_at
             FROM notification_outbox WHERE complaint_id = :cid ORDER BY created_at DESC LIMIT 25',
            ['cid' => $complaintId]
        );
    }

    /**
     * Create a new complaint inside a transaction and write its genesis audit entry.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function create(array $user, array $input): array
    {
        $track = ($input['track'] ?? '') === 'disciplinary' || ($input['severity'] ?? '') === 'serious'
            ? ComplaintStateMachine::TRACK_DISCIPLINARY
            : ComplaintStateMachine::TRACK_ACADEMIC;
        $validated = self::validateComplaintInput($input, $track, $user, null);
        $isSealed = !empty($input['is_identity_sealed']);
        $severity = $track === 'disciplinary' ? 'serious' : (($input['severity'] ?? 'normal') === 'serious' ? 'serious' : 'normal');
        $urgency = $validated['urgency'];
        $initialStatus = $track === ComplaintStateMachine::TRACK_DISCIPLINARY ? 'dc_intake' : 'pending';
        $isGenderRelated = !empty($input['is_gender_related'])
            || stripos($validated['category'], 'gender') !== false
            || stripos($validated['category'], 'sexual') !== false;
        $slaDueAt = ComplaintStateMachine::computeSlaDueAt($track, $initialStatus);

        $teacherUuidInput = trim((string) ($input['teacher_uuid'] ?? ''));
        if ($teacherUuidInput !== '') {
            [$teacherUuid, $teacherName] = $this->teacherFromRoster(
                $teacherUuidInput,
                $validated['department'],
                $validated['course']
            );
        } else {
            $teacherName = $validated['teacher_name'];
            $teacherUuid = $teacherName !== null ? $this->resolveTeacherUuid($teacherName) : null;
        }

        $handlerRole = $this->handlerFor($teacherUuid, $validated['department']);

        return $this->withTransaction(function () use (
            $user, $input, $validated, $track, $isSealed, $severity, $urgency, $initialStatus,
            $isGenderRelated, $slaDueAt, $teacherName, $teacherUuid, $handlerRole
        ): array {
            $id = $this->unusedReference();
            SupabaseDb::insert($this->pdo, 'complaints', [
                'id' => $id,
                'student_uuid' => $user['id'],
                'student_name' => $user['name'],
                'student_id' => $user['institutional_id'] ?: ($input['student_id'] ?? 'ugr/00000/16'),
                'department' => $validated['department'],
                'course' => $validated['course'],
                'category' => $validated['category'],
                'track' => $track,
                'is_identity_sealed' => $isSealed ? 'true' : 'false',
                'is_gender_related' => ($track === ComplaintStateMachine::TRACK_DISCIPLINARY && $isGenderRelated) ? 'true' : 'false',
                'severity' => $severity,
                'urgency' => $urgency,
                'title' => $validated['title'],
                'message' => $validated['message'],
                'status' => $initialStatus,
                'admin_remark' => $track === 'disciplinary'
                    ? 'Received directly by the Disciplinary Committee. The course teacher is not informed.'
                    : null,
                'attachment_name' => $validated['attachment_name'],
                'incident_date' => $validated['incident_date'],
                'sla_due_at' => $slaDueAt,
                'assigned_teacher' => $teacherName,
                'assigned_teacher_uuid' => $teacherUuid,
                'handler_role' => $handlerRole,
            ], '', ['submitted_date' => 'current_date']);

            $submitText = $isSealed
                ? 'Submitted with a sealed identity. The teacher will not see who sent it.'
                : "Complaint registered by {$user['name']}.";
            AuditLogger::append($this->pdo, $id, $user['id'], $user['role'], 'Complaint Submitted', $submitText);

            $triageTitle = $track === 'disciplinary' ? 'Received by Disciplinary Committee' : 'Pending Department Review';
            $triageText = $track === 'disciplinary'
                ? 'Routed directly to the Disciplinary Committee. The course teacher is not informed.'
                : 'Awaiting triage by the Department Head.';
            AuditLogger::append($this->pdo, $id, null, 'system', $triageTitle, $triageText);

            return $this->findById($id, $user['role']) ?? [];
        });
    }

    /**
     * Edit a complaint only while in `pending` status and owned by the student.
     *
     * @param array<string, mixed> $updates
     * @return array<string, mixed>
     */
    public function updatePending(string $id, array $user, array $updates): array
    {
        $existing = $this->findById($id);
        if ($existing === null || !AccessPolicy::canView($user, $existing)) {
            throw new DomainException('Complaint not found.', 404);
        }
        if ($user['role'] !== 'student' || ($existing['student_uuid'] !== $user['id'] && $existing['student_id'] !== $user['institutional_id'])) {
            throw new DomainException('Only the owning student may edit this complaint.', 403);
        }
        if ($existing['status'] !== 'pending') {
            throw new DomainException('Complaints can only be edited while in Pending status.', 422);
        }

        $validated = self::validateComplaintInput($updates, (string) $existing['track'], $user, $existing);
        $teacherName = $validated['has_teacher_key'] ? $validated['teacher_name'] : ($existing['assigned_teacher'] ?? null);
        $sealed = isset($updates['is_identity_sealed']) ? (bool) $updates['is_identity_sealed'] : (bool) $existing['is_identity_sealed'];

        return $this->withTransaction(function () use ($id, $existing, $user, $validated, $teacherName, $sealed): array {
            SupabaseDb::update($this->pdo, 'complaints', [
                'department' => $validated['department'],
                'course' => $validated['course'],
                'category' => $validated['category'],
                'track' => (string) $existing['track'],
                'is_identity_sealed' => $sealed ? 'true' : 'false',
                'urgency' => $validated['urgency'],
                'title' => $validated['title'],
                'message' => $validated['message'],
                'incident_date' => $validated['incident_date'],
                'attachment_name' => $validated['attachment_name'],
                'assigned_teacher' => $teacherName,
                'assigned_teacher_uuid' => $teacherName !== null ? $this->resolveTeacherUuid((string) $teacherName) : null,
            ], ['id' => $id]);

            AuditLogger::append($this->pdo, $id, $user['id'], $user['role'], 'Edited by Student', 'Student updated complaint details during pending triage window.');
            return $this->findById($id, $user['role']) ?? [];
        });
    }

    /**
     * Execute a validated state-machine transition and append a tamper-evident timeline entry.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function transition(string $id, array $user, string $action, array $payload): array
    {
        $isInternalPropagation = !empty($payload['_internal_propagated']);
        if (!$isInternalPropagation) {
            $this->lastPropagated = [];
        }
        $existing = $this->findById($id);
        $isTeacherDisciplinaryAppeal = $action === 'file_appeal'
            && in_array((string) ($user['role'] ?? ''), ['teacher', 'hod'], true)
            && $existing !== null
            && AccessPolicy::isDisciplinary($existing);

        if ($existing === null) {
            throw new DomainException('Complaint not found.', 404);
        }
        if ($isTeacherDisciplinaryAppeal) {
            if (!AccessPolicy::isNamedTeacher($user, $existing)) {
                throw new DomainException('Complaint not found.', 404);
            }
            if ((string) ($existing['status'] ?? '') !== 'resolved') {
                throw new DomainException('You can only appeal after the final decision has been issued and sent to you.', 422);
            }
            $deadline = trim((string) ($existing['appeal_deadline_at'] ?? ''));
            if ($deadline !== '' && ($ts = strtotime($deadline)) !== false && $ts < time()) {
                throw new DomainException('The 7-day appeal window has closed.', 422);
            }
        } elseif (!AccessPolicy::canView($user, $existing)) {
            throw new DomainException('Complaint not found.', 404);
        } elseif ($action === 'file_appeal') {
            $deadline = trim((string) ($existing['appeal_deadline_at'] ?? ''));
            if ($deadline !== '' && ($ts = strtotime($deadline)) !== false && $ts < time()) {
                throw new DomainException('The 7-day statutory appeal window has expired.', 422);
            }
        }
        if ($action === 'assign_teacher' && AccessPolicy::isDisciplinary($existing)) {
            throw new DomainException('Disciplinary cases are never assigned to a teacher.', 422);
        }

        $this->assertMayAct($existing, $user, $action, $payload);

        $targetStatus = ComplaintStateMachine::resolveTargetStatus(
            $action,
            $isTeacherDisciplinaryAppeal ? 'teacher' : (string) $user['role'],
            (string) $existing['status'],
            (string) $existing['track'],
            isset($payload['teacher_status']) ? (string) $payload['teacher_status'] : null,
            AccessPolicy::handlerRole($existing)
        );
        $nextTrack = match ($action) {
            'refer_to_dc' => ComplaintStateMachine::TRACK_DISCIPLINARY,
            'return_to_hod' => ComplaintStateMachine::TRACK_ACADEMIC,
            default => (string) $existing['track'],
        };

        $fields = [
            'status' => $targetStatus,
            'track' => $nextTrack,
            'sla_due_at' => ComplaintStateMachine::computeSlaDueAt($nextTrack, $targetStatus),
            'appeal_deadline_at' => ComplaintStateMachine::computeAppealDeadline($targetStatus),
        ];

        [$extraFields, $eventTitle, $eventText, $afterUpdate] = $this->buildTransitionEffects(
            $id,
            $existing,
            $user,
            $action,
            $targetStatus,
            $nextTrack,
            $payload,
            $isTeacherDisciplinaryAppeal
        );
        $fields = array_merge($fields, $extraFields);

        if ($isInternalPropagation && !empty($payload['_source_primary_id'])) {
            $eventText = "[Applied from Primary Case {$payload['_source_primary_id']}] {$eventText}";
        }

        $this->withTransaction(function () use ($id, $fields, $user, $eventTitle, $eventText, $afterUpdate): void {
            SupabaseDb::update($this->pdo, 'complaints', $fields, ['id' => $id]);
            AuditLogger::append($this->pdo, $id, $user['id'], (string) $user['role'], $eventTitle, $eventText);
            foreach ($afterUpdate as $step) {
                $step();
            }
        });

        $updated = $this->findById($id, (string) $user['role']) ?? [];
        if ($isTeacherDisciplinaryAppeal) {
            return [
                'id' => (string) ($updated['id'] ?? $id),
                'track' => 'disciplinary',
                'status' => (string) ($updated['status'] ?? 'president_review'),
                'final_penalty' => (string) ($updated['final_penalty'] ?? ''),
                'council_resolution_ref' => $updated['council_resolution_ref'] ?? null,
                'appeal_deadline_at' => $updated['appeal_deadline_at'] ?? null,
            ];
        }

        if (
            !$isInternalPropagation
            && !empty($payload['apply_to_linked'])
            && empty($existing['parent_case_id'])
            && ComplaintStateMachine::canPropagateToLinked($action)
        ) {
            $this->lastPropagated = $this->propagateToLinked($id, $user, $action, $payload);
            if (!empty($this->lastPropagated)) {
                $updated['propagated_case_ids'] = array_values(array_map(
                    static fn (array $r): string => (string) $r['id'],
                    $this->lastPropagated
                ));
            }
        }

        return $updated;
    }

    /**
     * @return array{0: array<string, mixed>, 1: string, 2: string, 3: array<int, callable(): void>}
     */
    private function buildTransitionEffects(
        string $id,
        array $existing,
        array $user,
        string $action,
        string $targetStatus,
        string $nextTrack,
        array $payload,
        bool $isTeacherDisciplinaryAppeal
    ): array {
        $fields = [];
        $afterUpdate = [];
        $eventTitle = 'Workflow Updated';
        $eventText = "Action {$action} executed by {$user['name']}.";

        switch ($action) {
            case 'assign_teacher':
                $teacher = trim((string) ($payload['assigned_teacher'] ?? $existing['assigned_teacher'] ?? ''));
                if ($teacher === '' || mb_strlen($teacher) > 120) {
                    throw new DomainException(
                        $teacher === '' ? 'Name the teacher concerned before sending the case on.' : 'Teacher name cannot exceed 120 characters.',
                        422
                    );
                }
                $corrected = $teacher !== (string) ($existing['assigned_teacher'] ?? '');
                $blind = !empty($payload['blind_review']);
                $adminRemarkRaw = array_key_exists('admin_remark', $payload) && $payload['admin_remark'] !== null
                    ? trim((string) $payload['admin_remark'])
                    : 'Assigned to course teacher for academic review.';
                if (mb_strlen($adminRemarkRaw) > 2000) {
                    throw new DomainException('Instructions cannot exceed 2,000 characters.', 422);
                }
                $fields['assigned_teacher'] = $teacher;
                $fields['assigned_teacher_uuid'] = $this->resolveTeacherUuid($teacher);
                $fields['handler_role'] = $this->handlerFor($fields['assigned_teacher_uuid'], (string) $existing['department']);
                $eventNote = $fields['handler_role'] !== AccessPolicy::handlerRole($existing)
                    ? ($fields['handler_role'] === 'vpaa'
                        ? ' The teacher named is this department\'s Head, so the VPAA now handles the complaint.'
                        : ' The Head of Department handles the complaint again.')
                    : '';
                $fields['admin_remark'] = ($adminRemarkRaw !== '' ? $adminRemarkRaw : 'Assigned to course teacher for academic review.')
                    . ($blind ? ' [Blind Review Protocol Active: Student details redacted]' : '');
                $who = $user['role'] === 'vpaa' ? 'The VPAA' : 'Department Head';
                $eventTitle = $blind ? 'Assigned for Blind Remarking' : 'Assigned to Instructor';
                $eventText = ($corrected
                        ? "{$who} corrected the teacher concerned to {$teacher} and sent the case on."
                        : "{$who} confirmed {$teacher} as the teacher concerned and sent the case on.")
                    . ($blind ? ' Exam script redacted for blind evaluation.' : '')
                    . $eventNote;
                break;

            case 'endorse_grade':
                $remark = trim((string) ($payload['remark'] ?? ''));
                if (mb_strlen($remark) > 2000) {
                    throw new DomainException('Closing note cannot exceed 2,000 characters.', 422);
                }
                if ($remark === '') {
                    $remark = 'Department Head signed grade correction slip to Registrar.';
                }
                $fields['admin_remark'] = "Official Grade Amendment Endorsed: {$remark}";
                $eventTitle = 'Grade Amendment Endorsed to Registrar';
                $eventText = 'Department Head signed official grade correction slip. Transmitted to University Registrar. Case resolved.';
                break;

            case 'escalate_vpaa':
                $reason = self::requirePayloadText($payload, ['reason'], 'Enter an escalation reason (up to 2,000 characters).', 2000);
                $fields['admin_remark'] = "Escalated to Academic Affairs (VPAA): \"{$reason}\"";
                $eventTitle = 'Escalated to Academic Affairs (VPAA)';
                $eventText = "Case escalated to Vice President for Academic Affairs. Rationale: \"{$reason}\"";
                break;

            case 'decline_complaint':
                $facts = self::requireFacts($payload);
                $type = (string) ($payload['decline_reason_type'] ?? 'not_upheld');
                if (!in_array($type, ['not_upheld', 'out_of_scope', 'insufficient_evidence', 'identity_required'], true)) {
                    throw new DomainException('Choose why the complaint is declined: not upheld, outside our scope, not enough evidence, or requires student identity. For a complaint the student knew was untrue, use "False complaint".', 422);
                }
                if ($type === 'identity_required' && (AccessPolicy::isDisciplinary($existing) || empty($existing['is_identity_sealed']))) {
                    throw new DomainException('Identity-required decline applies only to sealed academic complaints.', 422);
                }
                $fields['decline_reason'] = $facts;
                $fields['decline_reason_type'] = $type;
                $eventTitle = match ($user['role']) {
                    'dc' => 'Declined by the Disciplinary Committee',
                    'vpaa' => 'Declined by the VPAA',
                    default => $type === 'identity_required' ? 'Declined — Student Identity Required to Resolve' : 'Declined by the Head of Department',
                };
                $eventText = "Facts: {$facts}";
                break;

            case 'mark_false_complaint':
                if (AccessPolicy::isDisciplinary($existing)) {
                    throw new DomainException('A disciplinary complaint is decided by the Disciplinary Committee.', 422);
                }
                $facts = self::requireFacts($payload);
                $proofId = trim((string) ($payload['proof_attachment_id'] ?? ''));
                if ($proofId !== '') {
                    $this->assertProofAttachment($id, $proofId);
                }
                if (empty($existing['student_uuid'])) {
                    throw new DomainException('This complaint has no student account to warn.', 422);
                }
                $fields['decline_reason'] = $facts;
                $fields['decline_reason_type'] = 'false_complaint';
                $eventTitle = 'Found to Be a False Complaint';
                $proofNote = $proofId !== '' ? ' Proof is attached to the case.' : '';
                $eventText = "Facts: {$facts}{$proofNote} The student has been given a warning and may appeal to the VPAA within 7 days.";
                $afterUpdate[] = function () use ($id, $existing, $user, $facts, $proofId): void {
                    (new StudentWarnings($this->pdo))->issue($id, (string) $existing['student_uuid'], (string) $user['id'], $facts, $proofId !== '' ? $proofId : null);
                };
                break;

            case 'request_revision':
                $note = self::requirePayloadText($payload, ['reason'], 'Enter instructions for the teacher (up to 2,000 characters).', 2000);
                $fields['admin_remark'] = "Revision requested: {$note}";
                $eventTitle = 'Revision Requested by HoD';
                $eventText = "Department Head requested faculty revisions: \"{$note}\"";
                break;

            case 'teacher_respond':
                $reply = self::requirePayloadText($payload, ['teacher_reply', 'reply'], 'Enter your official response (up to 10,000 characters).', 10000);
                $fields['teacher_reply'] = $reply;
                $fields['assigned_teacher'] = (string) $user['name'];
                $fields['assigned_teacher_uuid'] = (string) $user['id'];
                if (array_key_exists('teacher_attachment', $payload)) {
                    $teacherAtt = self::validateAttachmentFilename($payload['teacher_attachment']);
                    if ($teacherAtt !== null) {
                        $fields['teacher_attachment'] = $teacherAtt;
                    }
                }
                $eventTitle = $targetStatus === 'needs_confirmation' ? 'Proposed Resolution Submitted to HoD' : 'Teacher Progress Update';
                $eventText = "Instructor {$user['name']} submitted response: \"" . mb_substr($reply, 0, 120) . '"';
                break;

            case 'refer_to_dc':
                $reason = self::requirePayloadText($payload, ['reason'], 'Enter the referral justification (up to 2,000 characters).', 2000);
                $fields['severity'] = 'serious';
                $fields['is_gender_related'] = !empty($payload['is_gender_related']) ? 'true' : 'false';
                $fields['admin_remark'] = "Referred to the Disciplinary Committee: {$reason}";
                $eventTitle = 'Referred to Disciplinary Committee';
                $eventText = 'Department Head referred the case to the Disciplinary Committee. The course teacher no longer has access.';
                break;

            case 'return_to_hod':
                $reason = self::requirePayloadText($payload, ['reason'], 'Enter the reason for returning this case to the Department Head (up to 2,000 characters).', 2000);
                $fields['severity'] = 'normal';
                $fields['admin_remark'] = "Returned to the Department Head by Disciplinary Committee: {$reason}";
                $eventTitle = 'Returned to Department Head';
                $eventText = 'The Disciplinary Committee returned the case to the academic track.';
                break;

            case 'schedule_hearing':
                $hearing = trim((string) ($payload['hearing_date'] ?? ''));
                self::assertStrictDate($hearing, 'Choose the hearing date (YYYY-MM-DD).');
                if ($hearing < gmdate('Y-m-d')) {
                    throw new DomainException('The hearing date cannot be in the past.', 422);
                }
                $minNotice = gmdate('Y-m-d', strtotime('+2 days'));
                if ($hearing < $minNotice) {
                    throw new DomainException('Give at least 2 days (48 hours) notice before the hearing date so the teacher can prepare.', 422);
                }
                $fields['hearing_date'] = $hearing;
                $fields['sla_due_at'] = $hearing . 'T20:59:59Z';
                $fields['admin_remark'] = "Disciplinary Committee hearing scheduled for {$hearing}. Redacted in-person hearing notice sent to the teacher's Notice Board.";
                $eventTitle = (string) $existing['status'] === 'dc_hearing' ? 'New Hearing Date Set' : 'Disciplinary Committee Hearing Scheduled';
                $eventText = "The Disciplinary Committee scheduled an in-person hearing for {$hearing} (at least 48 hours notice). The case is due by the end of that day.";
                break;

            case 'submit_dc_recommendation':
                $actionRec = self::requirePayloadText($payload, ['action_recommended'], 'Select a recommended penalty (up to 200 characters).', 200);
                $ruling = array_key_exists('finding_ruling', $payload) && $payload['finding_ruling'] !== null
                    ? trim((string) $payload['finding_ruling'])
                    : 'Substantiated';
                if (!in_array($ruling, self::ALLOWED_FINDING_RULINGS, true)) {
                    throw new DomainException('Choose a valid committee finding: Substantiated, Partially Substantiated, or Unsubstantiated.', 422);
                }
                $hearingDate = array_key_exists('hearing_date', $payload) && $payload['hearing_date'] !== null
                    ? trim((string) $payload['hearing_date'])
                    : gmdate('Y-m-d');
                self::assertStrictDate($hearingDate, 'Enter a valid hearing date (YYYY-MM-DD).');
                $decisionText = self::requirePayloadText($payload, ['decision_text'], 'Enter the facts found at the hearing (up to 4,000 characters).', 4000);
                $fields['committee_decision'] = $decisionText;
                $fields['dc_recommended_penalty'] = $actionRec;
                $fields['admin_remark'] = "Disciplinary Committee Hearing Completed: Recommendation ({$actionRec}) sent to the University Council.";
                $eventTitle = 'Disciplinary Committee Penalty Recommended to the University Council';
                $eventText = "Hearing concluded on {$hearingDate}. Finding: \"{$ruling}\". Recommended Penalty: \"{$actionRec}\".";
                break;

            case 'record_council_resolution':
                $council = CouncilResolution::validate($payload, $existing);
                if (empty($payload['_skip_minutes_owner_check'])) {
                    $this->assertMinutesAttachment($id, $council['minutes_attachment_id']);
                }
                $fields += [
                    'council_meeting_date' => $council['meeting_date'],
                    'council_resolution_ref' => $council['resolution_ref'],
                    'council_decision' => $council['decision'],
                    'council_final_penalty' => $council['final_penalty'],
                    'council_reason' => $council['reason'],
                    'council_minutes_attachment_id' => $council['minutes_attachment_id'],
                    'admin_remark' => 'University Council ' . CouncilResolution::verb($council['decision'])
                        . " the penalty: {$council['final_penalty']}. Awaiting the President's endorsement.",
                ];
                $eventTitle = CouncilResolution::eventTitle($council['decision']);
                $eventText = CouncilResolution::eventText($council, (string) ($existing['dc_recommended_penalty'] ?? ''));
                break;

            case 'promulgate_decree':
                $finalPenalty = trim((string) ($existing['council_final_penalty'] ?? ''));
                if ((string) $existing['status'] === 'president_review' && array_key_exists('appeal_penalty', $payload) && $payload['appeal_penalty'] !== null) {
                    $overridePenalty = trim((string) $payload['appeal_penalty']);
                    if ($overridePenalty !== '') {
                        if (mb_strlen($overridePenalty) > 200) {
                            throw new DomainException('Final penalty cannot exceed 200 characters.', 422);
                        }
                        $finalPenalty = $overridePenalty;
                    }
                }
                if ($finalPenalty === '') {
                    throw new DomainException('No University Council resolution is on file. Record the Council\'s decision before the decree.', 422);
                }
                $decreeNote = trim((string) ($payload['decree_text'] ?? ''));
                if ((string) $existing['status'] === 'president_review' && $decreeNote === '') {
                    throw new DomainException("Enter the President's appellate ruling.", 422);
                }
                if (mb_strlen($decreeNote) > 2000) {
                    throw new DomainException('Decree notes cannot exceed 2,000 characters.', 422);
                }
                $ref = trim((string) ($existing['council_resolution_ref'] ?? ''));
                $fields['presidential_decree'] = $finalPenalty . ($decreeNote !== '' ? " — {$decreeNote}" : '');
                $fields['final_penalty'] = $finalPenalty;
                $fields['admin_remark'] = "Presidential Decree Promulgated: {$finalPenalty}";
                $eventTitle = 'Presidential Decree Promulgated';
                $eventText = "The President endorsed the final penalty: \"{$finalPenalty}\""
                    . ($ref !== '' ? " (University Council resolution {$ref})" : '')
                    . '. The teacher concerned has been notified of the decision. 7-day appeal window opened.';
                break;

            case 'remand_dc':
                $code = (string) ($payload['reason_code'] ?? '');
                if (!array_key_exists($code, ComplaintStateMachine::REMAND_REASONS)) {
                    throw new DomainException('Choose why the case is sent back.', 422);
                }
                $note = trim((string) ($payload['reason_text'] ?? $payload['reason'] ?? ''));
                if (mb_strlen($note) > 2000) {
                    throw new DomainException('Remand explanation cannot exceed 2,000 characters.', 422);
                }
                if ($code === 'other' && mb_strlen($note) < 20) {
                    throw new DomainException('Write the reason for sending the case back (at least 20 characters).', 422);
                }
                $reason = $code === 'other'
                    ? $note
                    : ComplaintStateMachine::REMAND_REASONS[$code] . ($note !== '' ? ". {$note}" : '');
                $fields['remand_reason_code'] = $code;
                $fields['remand_reason_text'] = $note === '' ? null : $note;
                $fields['hearing_date'] = null;
                $fields['sla_due_at'] = gmdate('Y-m-d\TH:i:s\Z', time() + 48 * 3600);
                foreach (CouncilResolution::COLUMNS as $col) {
                    $fields[$col] = null;
                }
                $fields['remand_count'] = (string) (((int) ($existing['remand_count'] ?? 0)) + 1);
                $fields['admin_remark'] = "Sent back to the Disciplinary Committee by the President: \"{$reason}\"";
                $eventTitle = 'Sent Back for a New Hearing';
                $eventText = "The President sent the case back to the Disciplinary Committee for a new hearing. Reason: \"{$reason}\". The Committee has 48 hours to set the new hearing date.";
                break;

            case 'vpaa_determination':
                $warnings = new StudentWarnings($this->pdo);
                $warningNote = '';
                if ($warnings->warningUnderAppeal($id) !== null) {
                    $decision = (string) ($payload['warning_decision'] ?? '');
                    if (!in_array($decision, ['uphold', 'overturn'], true)) {
                        throw new DomainException('This appeal includes a false-complaint warning. Decide whether the warning stands (uphold) or is removed (overturn).', 422);
                    }
                    $afterUpdate[] = function () use ($warnings, $id, $decision, $user): void {
                        $warnings->decideAppeal($id, $decision === 'uphold', (string) $user['id']);
                    };
                    $warningNote = $decision === 'uphold' ? ' The false-complaint warning stands.' : ' The false-complaint warning is removed.';
                }
                $det = self::requirePayloadText($payload, ['determination'], "Enter the VPAA's final decision (up to 2,000 characters).", 2000);
                $fields['academic_determination'] = $det;
                $fields['admin_remark'] = "VPAA Determination: {$det}";
                $eventTitle = 'VPAA Final Determination Issued';
                $eventText = "Vice President for Academic Affairs concluded review: \"{$det}\". Registrar notified.{$warningNote}";
                break;

            case 'withdraw':
                $reason = trim((string) ($payload['reason'] ?? ''));
                if (mb_strlen($reason) > 1000) {
                    throw new DomainException('Withdrawal reason cannot exceed 1,000 characters.', 422);
                }
                $fields['admin_remark'] = 'Withdrawn by the student' . ($reason !== '' ? ": \"{$reason}\"" : '.');
                $eventTitle = 'Withdrawn by Student';
                $eventText = $reason !== '' ? "The student withdrew the complaint. Reason: \"{$reason}\"" : 'The student withdrew the complaint.';
                break;

            case 'file_appeal':
                if ($isTeacherDisciplinaryAppeal) {
                    if ((string) ($existing['status'] ?? '') !== 'resolved') {
                        throw new DomainException('You can only appeal after the final decision has been issued and sent to you.', 422);
                    }
                    if (mb_strlen(trim((string) ($payload['grounds'] ?? ''))) < 20) {
                        throw new DomainException('Write your grounds for appeal (at least 20 characters).', 422);
                    }
                } elseif ($user['role'] === 'teacher' && !AccessPolicy::isDisciplinary($existing)) {
                    throw new DomainException('Teachers appeal academic deadlocks using escalation to the VPAA.', 403);
                }
                $grounds = self::requirePayloadText($payload, ['grounds'], 'State your grounds for appeal (up to 2,000 characters).', 2000);
                if ((string) ($existing['decline_reason_type'] ?? '') === 'false_complaint') {
                    $afterUpdate[] = function () use ($id): void {
                        (new StudentWarnings($this->pdo))->onAppealFiled($id);
                    };
                }
                $targetBody = $nextTrack === 'disciplinary' ? 'University President' : 'Vice President for Academic Affairs (VPAA)';
                $fields['admin_remark'] = "7-Day Appeal Filed to {$targetBody}. Grounds: \"{$grounds}\"";
                $eventTitle = "7-Day Appeal Filed to {$targetBody}";
                $eventText = "Appealed by {$user['name']}. Grounds: \"{$grounds}\"";
                break;
        }

        return [$fields, $eventTitle, $eventText, $afterUpdate];
    }

    /**
     * Link a companion complaint under a Primary Case.
     *
     * @return array<string, mixed>
     */
    public function linkToPrimaryCase(string $childId, string $primaryId, array $user): array
    {
        $childId = ComplaintStateMachine::normalizeReference($childId);
        $primaryId = ComplaintStateMachine::normalizeReference($primaryId);
        if ($childId === '' || $primaryId === '' || $childId === $primaryId) {
            throw new DomainException('Choose a different complaint as the primary case.', 422);
        }

        $child = $this->findById($childId);
        $primary = $this->findById($primaryId);
        if ($child === null || $primary === null || !AccessPolicy::canView($user, $child) || !AccessPolicy::canView($user, $primary)) {
            throw new DomainException('Complaint not found.', 404);
        }

        $this->assertCanManageLinking($child, $user);
        $this->assertCanManageLinking($primary, $user);

        if (AccessPolicy::isDisciplinary($child) !== AccessPolicy::isDisciplinary($primary)) {
            throw new DomainException('Only complaints on the same track (academic or disciplinary) can be linked.', 422);
        }
        if (($child['status'] ?? '') === 'withdrawn' || ($primary['status'] ?? '') === 'withdrawn') {
            throw new DomainException('Withdrawn complaints cannot be linked.', 422);
        }
        if (!empty($primary['parent_case_id'])) {
            throw new DomainException("Case {$primaryId} is already linked under {$primary['parent_case_id']}. Link to the primary case instead.", 422);
        }
        if ($this->findLinkedChildren($childId, $user) !== []) {
            throw new DomainException('Unlink companion cases from this complaint before linking it under another primary case.', 422);
        }
        if (!$this->sameParty($child, $primary, 'assigned_teacher_uuid', 'assigned_teacher', allowUnset: true)) {
            throw new DomainException('Both complaints must concern the same teacher to be linked.', 422);
        }

        return $this->updateCaseLink($childId, $primaryId, $user, linked: true);
    }

    /** @return array<string, mixed> */
    public function unlinkFromPrimaryCase(string $childId, array $user): array
    {
        $childId = ComplaintStateMachine::normalizeReference($childId);
        $child = $this->findById($childId);
        if ($child === null || !AccessPolicy::canView($user, $child)) {
            throw new DomainException('Complaint not found.', 404);
        }
        $this->assertCanManageLinking($child, $user);

        $oldPrimary = trim((string) ($child['parent_case_id'] ?? ''));
        if ($oldPrimary === '') {
            throw new DomainException('This complaint is not linked to a primary case.', 422);
        }

        return $this->updateCaseLink($childId, $oldPrimary, $user, linked: false);
    }

    /** @return array<int, array<string, mixed>> */
    public function findLinkedChildren(string $primaryId, array $user): array
    {
        try {
            $rows = $this->queryAll('SELECT * FROM complaints WHERE parent_case_id = :pid ORDER BY created_at ASC', ['pid' => $primaryId]);
        } catch (\PDOException) {
            return [];
        }
        return array_values(array_map(
            fn (array $row): array => $this->summarizeCaseForStaff($row),
            array_filter($rows, static fn (array $row): bool => AccessPolicy::canView($user, $row))
        ));
    }

    /** @return array<int, array<string, mixed>> */
    public function findRelatedCandidates(array $complaint, array $user): array
    {
        if (!empty($complaint['parent_case_id']) || !in_array((string) ($user['role'] ?? ''), self::STAFF_LINK_VIEW_ROLES, true)) {
            return [];
        }

        $isDisc = AccessPolicy::isDisciplinary($complaint);
        $dept = trim((string) ($complaint['department'] ?? ''));
        $course = trim((string) ($complaint['course'] ?? ''));

        try {
            $rows = $this->queryAll(
                "SELECT * FROM complaints
                 WHERE id <> :id AND status <> 'withdrawn' AND (parent_case_id IS NULL OR parent_case_id = '')
                 ORDER BY created_at DESC LIMIT 50",
                ['id' => (string) ($complaint['id'] ?? '')]
            );
        } catch (\PDOException) {
            return [];
        }

        $out = [];
        foreach ($rows as $cand) {
            if (
                AccessPolicy::canView($user, $cand)
                && AccessPolicy::isDisciplinary($cand) === $isDisc
                && strcasecmp(trim((string) ($cand['department'] ?? '')), $dept) === 0
                && ($isDisc || strcasecmp(trim((string) ($cand['course'] ?? '')), $course) === 0)
                && $this->sameParty($complaint, $cand, 'assigned_teacher_uuid', 'assigned_teacher')
                && !$this->sameParty($complaint, $cand, 'student_uuid', 'student_id')
            ) {
                $out[] = $this->summarizeCaseForStaff($cand);
            }
        }
        return $out;
    }

    private function updateCaseLink(string $childId, string $primaryId, array $user, bool $linked): array
    {
        $this->withTransaction(function () use ($childId, $primaryId, $user, $linked): void {
            SupabaseDb::update($this->pdo, 'complaints', ['parent_case_id' => $linked ? $primaryId : null], ['id' => $childId]);
            $verb = $linked ? 'Linked' : 'Unlinked';
            $prep = $linked ? 'under' : 'from';
            AuditLogger::append($this->pdo, $childId, $user['id'], (string) $user['role'], "{$verb} " . ($linked ? 'to' : 'from') . ' Primary Case', "{$verb} as a companion case {$prep} primary case {$primaryId} by {$user['name']}.");
            AuditLogger::append($this->pdo, $primaryId, $user['id'], (string) $user['role'], "Companion Case {$verb}", "Companion case {$childId} was " . strtolower($verb) . " {$prep} this primary case by {$user['name']}.");
        });
        return $this->findForUser($childId, $user) ?? [];
    }

    /** @return array<int, array<string, mixed>> */
    private function propagateToLinked(string $primaryId, array $user, string $action, array $payload): array
    {
        try {
            $children = $this->queryAll(
                "SELECT * FROM complaints WHERE parent_case_id = :pid AND status <> 'withdrawn' ORDER BY created_at ASC",
                ['pid' => $primaryId]
            );
        } catch (\PDOException) {
            return [];
        }

        $childPayload = $payload;
        unset($childPayload['apply_to_linked']);
        $childPayload['_internal_propagated'] = true;
        $childPayload['_source_primary_id'] = $primaryId;
        if ($action === 'record_council_resolution') {
            $childPayload['_skip_minutes_owner_check'] = true;
        }

        $propagated = [];
        foreach ($children as $child) {
            if (!AccessPolicy::canView($user, $child)) {
                continue;
            }
            try {
                $propagated[] = $this->transition((string) $child['id'], $user, $action, $childPayload);
            } catch (DomainException) {
            }
        }
        return $propagated;
    }

    private function assertMayAct(array $existing, array $user, string $action, array $payload): void
    {
        $role = (string) $user['role'];
        if ($action === 'teacher_respond') {
            if ($role === 'hod' && !AccessPolicy::namesUser($existing, $user)) {
                throw new DomainException('Only the teacher named in the complaint can respond to it.', 403);
            }
            return;
        }
        if ($action === 'file_appeal' && in_array($role, ['teacher', 'hod'], true) && AccessPolicy::isDisciplinary($existing) && AccessPolicy::isNamedTeacher($user, $existing)) {
            return;
        }
        if ($role !== 'student' && AccessPolicy::namesUser($existing, $user)) {
            throw new DomainException('You cannot act on a complaint about yourself.', 403);
        }
        if (in_array($action, ComplaintStateMachine::HOD_ACTIONS, true) && in_array($role, ['hod', 'vpaa'], true)) {
            if (AccessPolicy::isDisciplinary($existing)) {
                throw new DomainException('Disciplinary complaints are handled by the Disciplinary Committee.', 403);
            }
            if (AccessPolicy::handlerRole($existing) !== $role) {
                throw new DomainException($role === 'vpaa'
                    ? 'The Head of Department handles this complaint.'
                    : 'This complaint names the Head of Department, so the VPAA handles it.', 403);
            }
        }
    }

    private function assertCanManageLinking(array $complaint, array $user): void
    {
        $role = (string) ($user['role'] ?? '');
        if ($role !== 'student' && AccessPolicy::namesUser($complaint, $user)) {
            throw new DomainException('You cannot link or unlink a complaint about yourself.', 403);
        }
        if (AccessPolicy::isDisciplinary($complaint)) {
            if ($role !== 'dc') {
                throw new DomainException('Only the Disciplinary Committee can link or unlink disciplinary complaints.', 403);
            }
            return;
        }
        if (!in_array($role, ['hod', 'vpaa'], true) || AccessPolicy::handlerRole($complaint) !== $role) {
            throw new DomainException('Only the assigned department handler (HoD or VPAA) can link or unlink academic complaints.', 403);
        }
    }

    private function handlerFor(?string $teacherUuid, string $department): string
    {
        if ($teacherUuid === null || $teacherUuid === '') {
            return 'hod';
        }
        $p = SupabaseDb::findOne($this->pdo, 'SELECT role, department FROM profiles WHERE id = :id LIMIT 1', ['id' => $teacherUuid]);
        return ($p !== null && $p['role'] === 'hod' && strcasecmp(trim((string) $p['department']), trim($department)) === 0)
            ? 'vpaa' : 'hod';
    }

    /**
     * Validate and normalize student complaint submission/update fields.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $user
     * @param array<string, mixed>|null $existing
     * @return array<string, mixed>
     */
    private static function validateComplaintInput(array $input, string $track, array $user, ?array $existing): array
    {
        $isUpdate = $existing !== null;
        $title = trim((string) ($isUpdate && !array_key_exists('title', $input) ? ($existing['title'] ?? '') : ($input['title'] ?? '')));
        if ($title === '' || mb_strlen($title) > 160) {
            throw new DomainException('Enter a complaint title (1 to 160 characters).', 422);
        }

        $message = trim((string) ($isUpdate && !array_key_exists('message', $input) ? ($existing['message'] ?? '') : ($input['message'] ?? '')));
        if (mb_strlen($message) < 50 || mb_strlen($message) > 10000) {
            throw new DomainException('Detailed description must be 50 to 10,000 characters.', 422);
        }

        $deptFallback = $isUpdate ? ($existing['department'] ?? '') : ($user['department'] ?? '');
        $department = trim((string) (array_key_exists('department', $input) ? $input['department'] : $deptFallback));
        if ($department === '' || mb_strlen($department) > 120) {
            throw new DomainException('Select a valid department (up to 120 characters).', 422);
        }

        if (array_key_exists('course', $input) && $input['course'] !== null) {
            $course = trim((string) $input['course']);
            if ($course === '' || mb_strlen($course) > 120) {
                throw new DomainException('Select or enter a valid course (up to 120 characters).', 422);
            }
        } else {
            $course = $isUpdate ? (string) ($existing['course'] ?? 'General') : 'General';
        }

        if (array_key_exists('category', $input) && $input['category'] !== null) {
            $category = trim((string) $input['category']);
            if (!in_array($category, self::ALLOWED_CATEGORIES, true)) {
                throw new DomainException('Select a valid complaint category.', 422);
            }
        } else {
            $category = $isUpdate ? (string) ($existing['category'] ?? 'Assessment & Grading') : 'Assessment & Grading';
        }

        $urgencyRaw = array_key_exists('urgency', $input) && $input['urgency'] !== null
            ? strtolower(trim((string) $input['urgency']))
            : ($isUpdate ? strtolower((string) ($existing['urgency'] ?? 'medium')) : ($track === 'disciplinary' ? 'critical' : 'medium'));
        if (!in_array($urgencyRaw, self::ALLOWED_URGENCIES, true)) {
            throw new DomainException('Urgency must be low, medium, high, or critical.', 422);
        }

        if (array_key_exists('incident_date', $input) && $input['incident_date'] !== null) {
            $incidentDate = trim((string) $input['incident_date']);
            self::assertStrictDate($incidentDate, 'Enter a valid incident date (YYYY-MM-DD).');
            if ($incidentDate > gmdate('Y-m-d')) {
                throw new DomainException('Incident date cannot be in the future.', 422);
            }
        } else {
            $incidentDate = $isUpdate ? (string) ($existing['incident_date'] ?? gmdate('Y-m-d')) : gmdate('Y-m-d');
        }

        $hasTeacherKey = array_key_exists('teacher_name', $input) || array_key_exists('assigned_teacher', $input);
        $teacherRaw = trim((string) ($input['teacher_name'] ?? $input['assigned_teacher'] ?? ''));
        if ($hasTeacherKey && mb_strlen($teacherRaw) > 120) {
            throw new DomainException('Teacher name cannot exceed 120 characters.', 422);
        }
        $teacherName = $teacherRaw === '' ? null : $teacherRaw;

        $attInput = array_key_exists('attachment_name', $input)
            ? $input['attachment_name']
            : ($isUpdate ? ($existing['attachment_name'] ?? null) : null);
        $attachmentName = self::validateAttachmentFilename($attInput);
        if ($track === ComplaintStateMachine::TRACK_DISCIPLINARY && $attachmentName === null) {
            throw new DomainException('Supporting evidence is required for the Ethics & Misconduct track.', 422);
        }

        return [
            'title' => $title,
            'message' => $message,
            'department' => $department,
            'course' => $course,
            'category' => $category,
            'urgency' => $urgencyRaw,
            'incident_date' => $incidentDate,
            'teacher_name' => $teacherName,
            'has_teacher_key' => $hasTeacherKey,
            'attachment_name' => $attachmentName,
        ];
    }

    private static function requirePayloadText(array $payload, array $keys, string $errorMsg, int $maxLen): string
    {
        $val = '';
        foreach ($keys as $k) {
            if (isset($payload[$k]) && trim((string) $payload[$k]) !== '') {
                $val = trim((string) $payload[$k]);
                break;
            }
        }
        if ($val === '' || mb_strlen($val) > $maxLen) {
            throw new DomainException($errorMsg, 422);
        }
        return $val;
    }

    private static function assertStrictDate(string $date, string $errorMsg): void
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new DomainException($errorMsg, 422);
        }
    }

    private static function validateAttachmentFilename(mixed $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $str = trim((string) $raw);
        if ($str === '') {
            return null;
        }
        $clean = basename($str);
        if ($clean === '' || $clean !== $str || $clean === '.' || $clean === '..' || mb_strlen($clean) > 255) {
            throw new DomainException('Attachment filename is invalid or too long (up to 255 characters).', 422);
        }
        $ext = strtolower(pathinfo($clean, PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_EVIDENCE_EXTENSIONS, true)) {
            throw new DomainException('Unsupported attachment file type. Allowed: PDF, JPG, PNG, DOCX, MP3, M4A.', 422);
        }
        return $clean;
    }

    private static function requireFacts(array $payload): string
    {
        $facts = trim((string) ($payload['facts'] ?? $payload['reason'] ?? ''));
        if (mb_strlen($facts) < StudentWarnings::MIN_FACTS || mb_strlen($facts) > 4000) {
            throw new DomainException('State the facts the decision is based on (' . StudentWarnings::MIN_FACTS . ' to 4,000 characters). The student reads them.', 422);
        }
        return $facts;
    }

    private function assertProofAttachment(string $complaintId, string $attachmentId): void
    {
        if ($attachmentId === '') {
            throw new DomainException('Attach the proof (for example the original exam paper) before marking a complaint as false.', 422);
        }
        $row = SupabaseDb::findOne($this->pdo, 'SELECT uploader_role FROM complaint_attachments WHERE id = :a AND complaint_id = :c LIMIT 1', ['a' => $attachmentId, 'c' => $complaintId]);
        if ($row === null || in_array((string) $row['uploader_role'], ['student', ''], true)) {
            throw new DomainException('The proof must be a file attached to this case by the teacher, HoD or VPAA.', 422);
        }
    }

    private function assertMinutesAttachment(string $complaintId, string $attachmentId): void
    {
        $row = SupabaseDb::findOne(
            $this->pdo,
            "SELECT mime_type, original_filename FROM complaint_attachments
             WHERE id = :aid AND complaint_id = :cid AND uploader_role IN ('dc', 'committee') LIMIT 1",
            ['aid' => $attachmentId, 'cid' => $complaintId]
        );
        if ($row === null) {
            throw new DomainException('Upload the signed Council minutes to this case first.', 422);
        }
        if (!in_array(strtolower(pathinfo((string) $row['original_filename'], PATHINFO_EXTENSION)), ['pdf', 'jpg', 'jpeg', 'png'], true)) {
            throw new DomainException('The Council minutes must be a PDF or a scanned image (JPG or PNG).', 422);
        }
    }

    private function unusedReference(): string
    {
        for ($i = 0; $i < 5; $i++) {
            $id = ComplaintStateMachine::newReference();
            if (SupabaseDb::findOne($this->pdo, 'SELECT 1 FROM complaints WHERE id = :id', ['id' => $id]) === null) {
                return $id;
            }
        }
        throw new \RuntimeException('Could not create a case reference. Please try again.');
    }

    /** @return array{0: string, 1: string} */
    private function teacherFromRoster(string $teacherUuid, string $department, string $course): array
    {
        foreach ((new \AmboCMS\Roster\RosterRepository($this->pdo))->teachersForCourse($department, $course) as $t) {
            if (hash_equals((string) $t['id'], $teacherUuid)) {
                return [(string) $t['id'], (string) $t['full_name']];
            }
        }
        throw new DomainException('Choose the teacher from the list for this course. If they are missing, tell your Department Head.', 422);
    }

    private function resolveTeacherUuid(string $teacherName): ?string
    {
        $row = SupabaseDb::findOne($this->pdo, "SELECT id FROM profiles WHERE role IN ('teacher', 'hod') AND full_name = :name LIMIT 1", ['name' => $teacherName]);
        return $row !== null ? (string) $row['id'] : null;
    }

    private function sameParty(array $a, array $b, string $uuidCol, string $altCol, bool $allowUnset = false): bool
    {
        $uA = trim((string) ($a[$uuidCol] ?? ''));
        $uB = trim((string) ($b[$uuidCol] ?? ''));
        if ($uA !== '' && $uB !== '') {
            return hash_equals($uA, $uB);
        }
        $nA = trim((string) ($a[$altCol] ?? ''));
        $nB = trim((string) ($b[$altCol] ?? ''));
        if ($nA !== '' && $nB !== '') {
            return strcasecmp($nA, $nB) === 0;
        }
        return $allowUnset;
    }

    /** @return array<string, mixed> */
    private function summarizeCaseForStaff(array $row): array
    {
        return [
            'id' => (string) ($row['id'] ?? ''),
            'title' => (string) ($row['title'] ?? ''),
            'department' => (string) ($row['department'] ?? ''),
            'course' => (string) ($row['course'] ?? ''),
            'track' => (string) ($row['track'] ?? 'academic'),
            'status' => (string) ($row['status'] ?? 'pending'),
            'submitted_date' => (string) ($row['submitted_date'] ?? ''),
            'assigned_teacher' => $row['assigned_teacher'] ?? null,
            'is_identity_sealed' => !empty($row['is_identity_sealed']),
            'parent_case_id' => $row['parent_case_id'] ?? null,
        ];
    }

    /** @return array<string, mixed>|null */
    private function buildTeacherConsolidationNotice(array $row, array $user): ?array
    {
        if (AccessPolicy::isDisciplinary($row)) {
            return null;
        }
        $parentId = trim((string) ($row['parent_case_id'] ?? ''));
        $groupRoot = $parentId !== '' ? $parentId : (string) ($row['id'] ?? '');
        if ($groupRoot === '') {
            return null;
        }

        try {
            $candidates = $this->queryAll(
                "SELECT * FROM complaints WHERE (id = :root OR parent_case_id = :root2) AND id <> :self AND status <> 'withdrawn' ORDER BY created_at ASC",
                ['root' => $groupRoot, 'root2' => $groupRoot, 'self' => $row['id']]
            );
        } catch (\PDOException) {
            return null;
        }

        $visibleSiblings = array_values(array_filter($candidates, static fn (array $cand): bool => AccessPolicy::canView($user, $cand)));
        if ($visibleSiblings === []) {
            return null;
        }

        $anySealed = false;
        $needsIndividualIdentity = false;
        foreach (array_merge([$row], $visibleSiblings) as $item) {
            $sealed = !empty($item['is_identity_sealed']) && !in_array($item['is_identity_sealed'], ['f', 'false'], true);
            if ($sealed) {
                $anySealed = true;
                $cat = trim((string) ($item['category'] ?? ''));
                $text = (string) ($item['title'] ?? '') . ' ' . (string) ($item['message'] ?? '');
                if (strcasecmp($cat, 'Attendance Policy') === 0
                    || preg_match('/\b(my attendance|marked absent|missing mark|missing score|not recorded|my lab score)\b/i', $text) === 1) {
                    $needsIndividualIdentity = true;
                }
            }
        }

        $count = count($visibleSiblings);
        $solvableWhileHidden = !$anySealed || !$needsIndividualIdentity;
        $verb = $count === 1 ? ' is' : 's are';
        $note = $solvableWhileHidden
            ? "Consolidated review: {$count} additional assigned academic complaint{$verb} linked to this course review. Student identities remain protected while addressing shared course or marking concerns."
            : "Consolidated review: {$count} additional assigned academic complaint{$verb} linked, but an individual student record (such as personal attendance or a missing mark) may require student identification — address general rubric/policy points here and note any individual record check for the Department Head.";

        return [
            'count' => $count,
            'solvable_while_hidden' => $solvableWhileHidden,
            'any_sealed' => $anySealed,
            'note' => $note,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function queryAll(string $sql, array $params = []): array
    {
        return SupabaseDb::fetchAll($this->pdo, $sql, $params);
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function withTransaction(callable $fn): mixed
    {
        return SupabaseDb::transaction($this->pdo, $fn);
    }
}
