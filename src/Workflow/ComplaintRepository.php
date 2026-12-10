<?php

declare(strict_types=1);

namespace AmboCMS\Workflow;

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
        if ($role === 'student') {
            $stmt = $this->pdo->prepare(
                'SELECT * FROM complaints WHERE student_uuid = :uid OR student_id = :sid ORDER BY created_at DESC'
            );
            $stmt->execute(['uid' => $user['id'], 'sid' => $user['institutional_id']]);
        } elseif ($role === 'teacher') {
            $stmt = $this->pdo->prepare(
                "SELECT * FROM complaints
                 WHERE (assigned_teacher_uuid = :uid OR assigned_teacher = :tname)
                   AND track <> 'disciplinary' AND severity <> 'serious'
                   AND status IN ('assigned', 'in_progress', 'needs_confirmation', 'academic_appeal', 'resolved')
                 ORDER BY created_at DESC"
            );
            $stmt->execute(['uid' => $user['id'], 'tname' => $user['name']]);
        } elseif ($role === 'gender') {
            $stmt = $this->pdo->query(
                "SELECT * FROM complaints WHERE (track = 'disciplinary' OR severity = 'serious') AND is_gender_related = true ORDER BY created_at DESC"
            );
        } elseif ($role === 'hod') {
            $stmt = $this->pdo->query(
                "SELECT * FROM complaints WHERE track <> 'disciplinary' AND severity <> 'serious' ORDER BY created_at DESC"
            );
        } elseif ($role === 'dc') {
            $stmt = $this->pdo->query(
                "SELECT * FROM complaints
                 WHERE track = 'disciplinary'
                    OR status IN ('dc_intake', 'joint_docket', 'dc_hearing', 'sanction_recommended', 'council_decided', 'escalated', 'committee_review', 'flagged_investigation')
                 ORDER BY created_at DESC"
            );
        } elseif ($role === 'president' || $role === 'vpaa') {
            $stmt = $this->pdo->query('SELECT * FROM complaints ORDER BY created_at DESC');
        } else {
            return [];
        }

        $rows = $stmt ? $stmt->fetchAll() : [];
        // Defence in depth: the SQL scopes above must agree with AccessPolicy.
        $rows = array_values(array_filter($rows, static fn (array $row): bool => AccessPolicy::canView($user, $row)));
        return array_map(
            static fn (array $row): array => ComplaintStateMachine::redactForRole($row, $role),
            $rows
        );
    }

    /**
     * Final disciplinary decisions issued to the named teacher, without exposing any
     * complainant identity, student ID, course statement, or attachments.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listDisciplinaryDecisionsForTeacher(array $user): array
    {
        if (!in_array((string) ($user['role'] ?? ''), ['teacher', 'hod'], true)) {
            return [];
        }
        $stmt = $this->pdo->prepare(
            "SELECT id, status, final_penalty, council_resolution_ref, appeal_deadline_at, submitted_date, updated_at,
                    assigned_teacher_uuid, assigned_teacher, track, severity
             FROM complaints
             WHERE (assigned_teacher_uuid = :uid OR assigned_teacher = :tname)
               AND (track = 'disciplinary' OR severity = 'serious')
               AND status IN ('resolved', 'president_review')
             ORDER BY updated_at DESC"
        );
        $stmt->execute(['uid' => $user['id'] ?? '', 'tname' => $user['name'] ?? '']);
        $rows = $stmt->fetchAll() ?: [];
        $out = [];
        foreach ($rows as $row) {
            if (!AccessPolicy::isNamedTeacher($user, $row)) {
                continue;
            }
            $out[] = [
                'id' => (string) ($row['id'] ?? ''),
                'status' => (string) ($row['status'] ?? ''),
                'final_penalty' => (string) ($row['final_penalty'] ?? ''),
                'council_resolution_ref' => $row['council_resolution_ref'] ?? null,
                'appeal_deadline_at' => $row['appeal_deadline_at'] ?? null,
                'issued_on' => substr((string) ($row['updated_at'] ?? $row['submitted_date'] ?? ''), 0, 10),
            ];
        }
        return $out;
    }

    /**
     * @return array<string, mixed>|null
     */
    /** A fresh random reference. A clash is about one in a trillion, but check anyway. */
    private function unusedReference(): string
    {
        $check = $this->pdo->prepare('SELECT 1 FROM complaints WHERE id = :id');
        for ($i = 0; $i < 5; $i++) {
            $id = ComplaintStateMachine::newReference();
            $check->execute(['id' => $id]);
            if ($check->fetch() === false) {
                return $id;
            }
        }
        throw new \RuntimeException('Could not create a case reference. Please try again.');
    }

    public function findById(string $id, ?string $viewerRole = null): ?array
    {
        $id = ComplaintStateMachine::normalizeReference($id);
        $stmt = $this->pdo->prepare('SELECT * FROM complaints WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }

        $timelineStmt = $this->pdo->prepare('SELECT * FROM complaint_timeline WHERE complaint_id = :id ORDER BY id ASC');
        $timelineStmt->execute(['id' => $id]);
        $row['timeline'] = $timelineStmt->fetchAll() ?: [];

        $attStmt = $this->pdo->prepare('SELECT id, original_filename, mime_type, size_bytes, uploader_role, created_at FROM complaint_attachments WHERE complaint_id = :id ORDER BY created_at ASC');
        $attStmt->execute(['id' => $id]);
        $row['attachments'] = $attStmt->fetchAll() ?: [];

        if ($viewerRole !== null) {
            $row = ComplaintStateMachine::redactForRole($row, $viewerRole);
        }

        return $row;
    }

    /**
     * Fetch one complaint for a user, or null if it doesn't exist OR the user may not see it.
     * Both cases look identical to the caller, so IDs can't be probed for existence.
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

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getNotificationsForComplaint(string $complaintId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, channel, event_type, recipient_target_masked, status, provider_message_id, sent_at, created_at
             FROM notification_outbox WHERE complaint_id = :cid ORDER BY created_at DESC LIMIT 25'
        );
        $stmt->execute(['cid' => $complaintId]);
        return $stmt->fetchAll() ?: [];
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
        $isSealed = !empty($input['is_identity_sealed']);
        $severity = $track === 'disciplinary' ? 'serious' : (($input['severity'] ?? 'normal') === 'serious' ? 'serious' : 'normal');
        $urgency = (string) ($input['urgency'] ?? ($track === 'disciplinary' ? 'critical' : 'medium'));
        // Disciplinary complaints go straight to Disciplinary Committee; academic ones wait for the Head of Department.
        $initialStatus = $track === ComplaintStateMachine::TRACK_DISCIPLINARY ? 'dc_intake' : 'pending';
        $isGenderRelated = !empty($input['is_gender_related'])
            || stripos((string) ($input['category'] ?? ''), 'gender') !== false
            || stripos((string) ($input['category'] ?? ''), 'sexual') !== false;
        $slaDueAt = ComplaintStateMachine::computeSlaDueAt($track, $initialStatus);
        // The student names the teacher concerned (a course can have more than one).
        // The HoD checks or corrects the name in triage; the teacher sees nothing until then.
        $teacherUuidInput = trim((string) ($input['teacher_uuid'] ?? ''));
        if ($teacherUuidInput !== '') {
            // The student picked from this semester's roster: check the pick by account ID.
            [$teacherUuid, $teacherName] = $this->teacherFromRoster(
                $teacherUuidInput,
                (string) ($input['department'] ?? $user['department']),
                (string) ($input['course'] ?? '')
            );
        } else {
            // Legacy: name typed by the student (the prototype screens). Remove once every
            // form sends teacher_uuid, because matching by name can pick the wrong person.
            $teacherName = trim((string) ($input['teacher_name'] ?? $input['assigned_teacher'] ?? ''));
            $teacherName = $teacherName === '' ? null : mb_substr($teacherName, 0, 120);
            $teacherUuid = $teacherName !== null ? $this->resolveTeacherUuid($teacherName) : null;
        }

        // Nobody handles a complaint about themselves: one naming the department's own HoD goes to the VPAA.
        $handlerRole = $this->handlerFor($teacherUuid, (string) ($input['department'] ?? $user['department']));

        $this->pdo->beginTransaction();
        try {
            $id = $this->unusedReference();

            $stmt = $this->pdo->prepare(
                'INSERT INTO complaints (
                    id, student_uuid, student_name, student_id, department, course,
                    category, track, is_identity_sealed, is_gender_related, severity, urgency, title, message,
                    status, admin_remark, attachment_name, submitted_date, incident_date, sla_due_at,
                    assigned_teacher, assigned_teacher_uuid, handler_role
                 ) VALUES (
                    :id, :suid, :sname, :sid, :dept, :course,
                    :cat, :track, :sealed, :gender, :sev, :urg, :title, :msg,
                    :status, :remark, :att, current_date, :inc_date, :sla,
                    :tname, :tuuid, :handler
                 )'
            );
            $stmt->execute([
                'id' => $id,
                'suid' => $user['id'],
                'sname' => $user['name'],
                'sid' => $user['institutional_id'] ?: ($input['student_id'] ?? 'ugr/00000/16'),
                'dept' => (string) ($input['department'] ?? $user['department']),
                'course' => (string) ($input['course'] ?? 'General'),
                'cat' => (string) ($input['category'] ?? 'Assessment & Grading'),
                'track' => $track,
                'sealed' => $isSealed ? 'true' : 'false',
                'gender' => ($track === ComplaintStateMachine::TRACK_DISCIPLINARY && $isGenderRelated) ? 'true' : 'false',
                'sev' => $severity,
                'urg' => $urgency,
                'title' => trim((string) $input['title']),
                'msg' => trim((string) $input['message']),
                'status' => $initialStatus,
                'remark' => $track === 'disciplinary'
                    ? 'Received directly by the Disciplinary Committee. The course teacher is not informed.'
                    : null,
                'att' => $input['attachment_name'] ?? null,
                'inc_date' => (string) ($input['incident_date'] ?? gmdate('Y-m-d')),
                'sla' => $slaDueAt,
                'tname' => $teacherName,
                'tuuid' => $teacherUuid,
                'handler' => $handlerRole,
            ]);

            $submitText = $isSealed
                ? 'Submitted with a sealed identity. The teacher will not see who sent it.'
                : "Complaint registered by {$user['name']}.";
            AuditLogger::append($this->pdo, $id, $user['id'], $user['role'], 'Complaint Submitted', $submitText);

            $triageTitle = $track === 'disciplinary' ? 'Received by Disciplinary Committee' : 'Pending Department Review';
            $triageText = $track === 'disciplinary'
                ? 'Routed directly to the Disciplinary Committee. The course teacher is not informed.'
                : 'Awaiting triage by the Department Head.';
            AuditLogger::append($this->pdo, $id, null, 'system', $triageTitle, $triageText);

            $this->pdo->commit();
            return $this->findById($id, $user['role']) ?? [];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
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
        }
        if ($user['role'] !== 'student' || ($existing['student_uuid'] !== $user['id'] && $existing['student_id'] !== $user['institutional_id'])) {
            throw new DomainException('Only the owning student may edit this complaint.', 403);
        }
        if ($existing['status'] !== 'pending') {
            throw new DomainException('Complaints can only be edited while in Pending status.', 422);
        }

        // The track is fixed at filing. A student who filed on the wrong track withdraws
        // (academic) or the HoD refers it to Disciplinary Committee; an edit never moves it.
        $track = (string) $existing['track'];
        $teacherName = array_key_exists('teacher_name', $updates)
            ? (trim((string) $updates['teacher_name']) === '' ? null : mb_substr(trim((string) $updates['teacher_name']), 0, 120))
            : ($existing['assigned_teacher'] ?? null);
        $sealed = isset($updates['is_identity_sealed']) ? (bool) $updates['is_identity_sealed'] : (bool) $existing['is_identity_sealed'];

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'UPDATE complaints
                 SET department = :dept, course = :course, category = :cat, track = :track,
                     is_identity_sealed = :sealed, urgency = :urg, title = :title,
                     message = :msg, incident_date = :inc_date, attachment_name = :att,
                     assigned_teacher = :tname, assigned_teacher_uuid = :tuuid
                 WHERE id = :id'
            );
            $stmt->execute([
                'dept' => (string) ($updates['department'] ?? $existing['department']),
                'course' => (string) ($updates['course'] ?? $existing['course']),
                'cat' => (string) ($updates['category'] ?? $existing['category']),
                'track' => $track,
                'sealed' => $sealed ? 'true' : 'false',
                'urg' => (string) ($updates['urgency'] ?? $existing['urgency']),
                'title' => trim((string) ($updates['title'] ?? $existing['title'])),
                'msg' => trim((string) ($updates['message'] ?? $existing['message'])),
                'inc_date' => (string) ($updates['incident_date'] ?? $existing['incident_date']),
                'att' => $updates['attachment_name'] ?? $existing['attachment_name'],
                'tname' => $teacherName,
                'tuuid' => $teacherName !== null ? $this->resolveTeacherUuid((string) $teacherName) : null,
                'id' => $id,
            ]);

            AuditLogger::append($this->pdo, $id, $user['id'], $user['role'], 'Edited by Student', 'Student updated complaint details during pending triage window.');
            $this->pdo->commit();
            return $this->findById($id, $user['role']) ?? [];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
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
        $slaDueAt = ComplaintStateMachine::computeSlaDueAt($nextTrack, $targetStatus);
        $appealDeadline = ComplaintStateMachine::computeAppealDeadline($targetStatus);

        $fields = [
            'status' => $targetStatus,
            'track' => $nextTrack,
            'sla_due_at' => $slaDueAt,
            'appeal_deadline_at' => $appealDeadline,
        ];

        $afterUpdate = [];
        $eventTitle = 'Workflow Updated';
        $eventText = "Action {$action} executed by {$user['name']}.";

        switch ($action) {
            case 'assign_teacher':
                // Confirms the teacher the student named, or corrects it.
                $teacher = trim((string) ($payload['assigned_teacher'] ?? $existing['assigned_teacher'] ?? ''));
                if ($teacher === '') {
                    throw new DomainException('Name the teacher concerned before sending the case on.', 422);
                }
                $corrected = $teacher !== (string) ($existing['assigned_teacher'] ?? '');
                $blind = !empty($payload['blind_review']);
                $fields['assigned_teacher'] = $teacher;
                $fields['assigned_teacher_uuid'] = $this->resolveTeacherUuid($teacher);
                $fields['handler_role'] = $this->handlerFor($fields['assigned_teacher_uuid'], (string) $existing['department']);
                if ($fields['handler_role'] !== AccessPolicy::handlerRole($existing)) {
                    $eventNote = $fields['handler_role'] === 'vpaa'
                        ? ' The teacher named is this department\'s Head, so the VPAA now handles the complaint.'
                        : ' The Head of Department handles the complaint again.';
                }
                $fields['admin_remark'] = trim((string) ($payload['admin_remark'] ?? 'Assigned to course teacher for academic review.'))
                    . ($blind ? ' [Blind Review Protocol Active: Student details redacted]' : '');
                $who = $user['role'] === 'vpaa' ? 'The VPAA' : 'Department Head';
                $eventTitle = $blind ? 'Assigned for Blind Remarking' : 'Assigned to Instructor';
                $eventText = ($corrected
                        ? "{$who} corrected the teacher concerned to {$teacher} and sent the case on."
                        : "{$who} confirmed {$teacher} as the teacher concerned and sent the case on.")
                    . ($blind ? ' Exam script redacted for blind evaluation.' : '')
                    . ($eventNote ?? '');
                break;

            case 'endorse_grade':
                $remark = trim((string) ($payload['remark'] ?? 'Department Head signed grade correction slip to Registrar.'));
                $fields['admin_remark'] = "Official Grade Amendment Endorsed: {$remark}";
                $eventTitle = 'Grade Amendment Endorsed to Registrar';
                $eventText = 'Department Head signed official grade correction slip. Transmitted to University Registrar. Case resolved.';
                break;

            case 'escalate_vpaa':
                $reason = trim((string) ($payload['reason'] ?? 'Departmental grade impasse escalated for academic arbitration.'));
                $fields['admin_remark'] = "Escalated to Academic Affairs (VPAA): \"{$reason}\"";
                $eventTitle = 'Escalated to Academic Affairs (VPAA)';
                $eventText = "Case escalated to Vice President for Academic Affairs. Rationale: \"{$reason}\"";
                break;

            case 'decline_complaint':
                // "Not upheld": made in good faith but not supported. Every decline states its facts.
                $facts = self::requireFacts($payload);
                $type = (string) ($payload['decline_reason_type'] ?? 'not_upheld');
                if (!in_array($type, ['not_upheld', 'out_of_scope', 'insufficient_evidence', 'identity_required'], true)) {
                    throw new DomainException('Choose why the complaint is declined: not upheld, outside our scope, not enough evidence, or requires student identity. For a complaint the student knew was untrue, use "False complaint".', 422);
                }
                if ($type === 'identity_required') {
                    if (AccessPolicy::isDisciplinary($existing) || empty($existing['is_identity_sealed'])) {
                        throw new DomainException('Identity-required decline applies only to sealed academic complaints.', 422);
                    }
                }
                $fields['decline_reason'] = $facts;
                $fields['decline_reason_type'] = $type;
                $eventTitle = match ($user['role']) {
                    'dc' => 'Declined by the Disciplinary Committee',
                    'vpaa' => 'Declined by the VPAA',
                    default => $type === 'identity_required'
                        ? 'Declined — Student Identity Required to Resolve'
                        : 'Declined by the Head of Department',
                };
                $eventText = "Facts: {$facts}";
                break;

            case 'mark_false_complaint':
                // The student knew it was untrue. Needs the facts AND proof, and gives a warning.
                if (AccessPolicy::isDisciplinary($existing)) {
                    throw new DomainException('A disciplinary complaint is decided by the Disciplinary Committee.', 422);
                }
                $facts = self::requireFacts($payload);
                $proofId = trim((string) ($payload['proof_attachment_id'] ?? ''));
                $this->assertProofAttachment($id, $proofId);
                if (empty($existing['student_uuid'])) {
                    throw new DomainException('This complaint has no student account to warn.', 422);
                }
                $fields['decline_reason'] = $facts;
                $fields['decline_reason_type'] = 'false_complaint';
                $eventTitle = 'Found to Be a False Complaint';
                $eventText = "Facts: {$facts} Proof is attached to the case. The student has been given a warning and may appeal to the VPAA within 7 days.";
                $afterUpdate[] = function () use ($id, $existing, $user, $facts, $proofId): void {
                    (new StudentWarnings($this->pdo))->issue($id, (string) $existing['student_uuid'], (string) $user['id'], $facts, $proofId);
                };
                break;

            case 'request_revision':
                $note = trim((string) ($payload['reason'] ?? 'Please revise assessment response with marking rubric.'));
                $fields['admin_remark'] = "Revision requested: {$note}";
                $eventTitle = 'Revision Requested by HoD';
                $eventText = "Department Head requested faculty revisions: \"{$note}\"";
                break;

            case 'teacher_respond':
                $reply = trim((string) ($payload['teacher_reply'] ?? ''));
                $fields['teacher_reply'] = $reply;
                $fields['assigned_teacher'] = (string) $user['name'];
                $fields['assigned_teacher_uuid'] = (string) $user['id'];
                if (!empty($payload['teacher_attachment'])) {
                    $fields['teacher_attachment'] = (string) $payload['teacher_attachment'];
                }
                $eventTitle = match ($targetStatus) {
                    'needs_confirmation' => 'Proposed Resolution Submitted to HoD',
                    default => 'Teacher Progress Update',
                };
                $eventText = "Instructor {$user['name']} submitted response: \"" . mb_substr($reply, 0, 120) . '"';
                break;

            case 'refer_to_dc':

                $reason = trim((string) ($payload['reason'] ?? 'Department Head referred the case as a disciplinary matter.'));

                $fields['severity'] = 'serious';
                // Only a gender-related case opens the file to the Gender Directorate (read-only).
                $fields['is_gender_related'] = !empty($payload['is_gender_related']) ? 'true' : 'false';

                $fields['admin_remark'] = "Referred to the Disciplinary Committee: {$reason}";

                $eventTitle = 'Referred to Disciplinary Committee';

                $eventText = 'Department Head referred the case to the Disciplinary Committee. The course teacher no longer has access.';

                break;


            case 'return_to_hod':

                $reason = trim((string) ($payload['reason'] ?? 'Disciplinary Committee found this to be an academic matter.'));

                $fields['severity'] = 'normal';

                $fields['admin_remark'] = "Returned to the Department Head by Disciplinary Committee: {$reason}";

                $eventTitle = 'Returned to Department Head';

                $eventText = 'The Disciplinary Committee returned the case to the academic track.';

                break;


            case 'schedule_hearing':
                $hearing = trim((string) ($payload['hearing_date'] ?? ''));
                $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $hearing);
                if ($parsed === false || $parsed->format('Y-m-d') !== $hearing) {
                    throw new DomainException('Choose the hearing date (YYYY-MM-DD).', 422);
                }
                if ($hearing < gmdate('Y-m-d')) {
                    throw new DomainException('The hearing date cannot be in the past.', 422);
                }
                // The hearing date is the next deadline: end of that day, Ethiopian time.
                $fields['hearing_date'] = $hearing;
                $fields['sla_due_at'] = $hearing . 'T20:59:59Z';
                $again = (string) $existing['status'] === 'dc_hearing';
                $fields['admin_remark'] = "Disciplinary Committee hearing scheduled for {$hearing}.";
                $eventTitle = $again ? 'New Hearing Date Set' : 'Disciplinary Committee Hearing Scheduled';
                $eventText = "The Disciplinary Committee scheduled a hearing for {$hearing}. The case is due by the end of that day.";
                break;

            case 'submit_dc_recommendation':
                $actionRec = trim((string) ($payload['action_recommended'] ?? 'Formal Written Warning'));
                $decisionText = trim((string) ($payload['decision_text'] ?? ''));
                $ruling = trim((string) ($payload['finding_ruling'] ?? 'Substantiated'));
                $hearingDate = trim((string) ($payload['hearing_date'] ?? gmdate('Y-m-d')));
                $fields['committee_decision'] = $decisionText;
                $fields['dc_recommended_penalty'] = mb_substr($actionRec, 0, 200);
                $fields['admin_remark'] = "Disciplinary Committee Hearing Completed: Recommendation ({$actionRec}) sent to the University Council.";
                $eventTitle = 'Disciplinary Committee Penalty Recommended to the University Council';
                $eventText = "Hearing concluded on {$hearingDate}. Finding: \"{$ruling}\". Recommended Penalty: \"{$actionRec}\".";
                break;

            case 'record_council_resolution':
                $council = CouncilResolution::validate($payload, $existing);
                if (empty($payload['_skip_minutes_owner_check'])) {
                    $this->assertMinutesAttachment($id, $council['minutes_attachment_id']);
                }
                $fields['council_meeting_date'] = $council['meeting_date'];
                $fields['council_resolution_ref'] = $council['resolution_ref'];
                $fields['council_decision'] = $council['decision'];
                $fields['council_final_penalty'] = $council['final_penalty'];
                $fields['council_reason'] = $council['reason'];
                $fields['council_minutes_attachment_id'] = $council['minutes_attachment_id'];
                $fields['admin_remark'] = 'University Council ' . CouncilResolution::verb($council['decision'])
                    . " the penalty: {$council['final_penalty']}. Awaiting the President's endorsement.";
                $eventTitle = CouncilResolution::eventTitle($council['decision']);
                $eventText = CouncilResolution::eventText($council, (string) ($existing['dc_recommended_penalty'] ?? ''));
                break;

            case 'promulgate_decree':
                // The decree endorses the Council's final penalty. After an appeal
                // (president_review) the President may set a new one with reasons.
                $finalPenalty = trim((string) ($existing['council_final_penalty'] ?? ''));
                if ((string) $existing['status'] === 'president_review' && trim((string) ($payload['appeal_penalty'] ?? '')) !== '') {
                    $finalPenalty = mb_substr(trim((string) $payload['appeal_penalty']), 0, 200);
                }
                if ($finalPenalty === '') {
                    throw new DomainException('No University Council resolution is on file. Record the Council\'s decision before the decree.', 422);
                }
                $decreeNote = trim((string) ($payload['decree_text'] ?? ''));
                $decreeText = $finalPenalty . ($decreeNote !== '' ? " — {$decreeNote}" : '');
                $ref = trim((string) ($existing['council_resolution_ref'] ?? ''));
                $fields['presidential_decree'] = $decreeText;
                $fields['final_penalty'] = $finalPenalty;
                $fields['admin_remark'] = "Presidential Decree Promulgated: {$finalPenalty}";
                $eventTitle = 'Presidential Decree Promulgated';
                $eventText = "The President endorsed the final penalty: \"{$finalPenalty}\""
                    . ($ref !== '' ? " (University Council resolution {$ref})" : '')
                    . '. The teacher concerned has been notified of the decision. 7-day appeal window opened.';
                break;

            case 'remand_dc':
                // The President picks a reason from the list, or "Other" and writes it.
                $code = (string) ($payload['reason_code'] ?? '');
                if (!array_key_exists($code, ComplaintStateMachine::REMAND_REASONS)) {
                    throw new DomainException('Choose why the case is sent back.', 422);
                }
                $note = trim((string) ($payload['reason_text'] ?? $payload['reason'] ?? ''));
                if ($code === 'other' && mb_strlen($note) < 20) {
                    throw new DomainException('Write the reason for sending the case back (at least 20 characters).', 422);
                }
                $reason = $code === 'other'
                    ? $note
                    : ComplaintStateMachine::REMAND_REASONS[$code] . ($note !== '' ? ". {$note}" : '');
                $fields['remand_reason_code'] = $code;
                $fields['remand_reason_text'] = $note === '' ? null : mb_substr($note, 0, 2000);
                $fields['hearing_date'] = null;
                // The Committee has 48 hours to set the new hearing date.
                $fields['sla_due_at'] = gmdate('Y-m-d\TH:i:s\Z', time() + 48 * 3600);
                // A re-hearing produces a new recommendation, which goes back to the Council.
                foreach (CouncilResolution::COLUMNS as $col) {
                    $fields[$col] = null;
                }
                // A fresh deadline comes with the new status; remands are counted so repeats show.
                $fields['remand_count'] = (string) (((int) ($existing['remand_count'] ?? 0)) + 1);
                $fields['admin_remark'] = "Sent back to the Disciplinary Committee by the President: \"{$reason}\"";
                $eventTitle = 'Sent Back for a New Hearing';
                $eventText = "The President sent the case back to the Disciplinary Committee for a new hearing. Reason: \"{$reason}\". The Committee has 48 hours to set the new hearing date.";
                break;

            case 'vpaa_determination':
                $warnings = new StudentWarnings($this->pdo);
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
                $det = trim((string) ($payload['determination'] ?? 'Academic determination issued to Registrar.'));
                $fields['academic_determination'] = $det;
                $fields['admin_remark'] = "VPAA Determination: {$det}";
                $eventTitle = 'VPAA Final Determination Issued';
                $eventText = "Vice President for Academic Affairs concluded review: \"{$det}\". Registrar notified." . ($warningNote ?? '');
                break;

            case 'withdraw':
                $reason = trim((string) ($payload['reason'] ?? ''));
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
                if ((string) ($existing['decline_reason_type'] ?? '') === 'false_complaint') {
                    $afterUpdate[] = function () use ($id): void {
                        (new StudentWarnings($this->pdo))->onAppealFiled($id);
                    };
                }
                $grounds = trim((string) ($payload['grounds'] ?? 'Formal 7-day statutory appeal.'));
                $targetBody = $nextTrack === 'disciplinary' ? 'University President' : 'Vice President for Academic Affairs (VPAA)';
                $fields['admin_remark'] = "7-Day Appeal Filed to {$targetBody}. Grounds: \"{$grounds}\"";
                $eventTitle = "7-Day Appeal Filed to {$targetBody}";
                $eventText = "Appealed by {$user['name']}. Grounds: \"{$grounds}\"";
                break;
        }

        $this->pdo->beginTransaction();
        try {
            $setClauses = [];
            $params = ['id' => $id];
            foreach ($fields as $col => $val) {
                $setClauses[] = "{$col} = :{$col}";
                $params[$col] = $val;
            }

            $sql = 'UPDATE complaints SET ' . implode(', ', $setClauses) . ' WHERE id = :id';
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);

            if ($isInternalPropagation && !empty($payload['_source_primary_id'])) {
                $eventText = "[Applied from Primary Case {$payload['_source_primary_id']}] {$eventText}";
            }

            AuditLogger::append($this->pdo, $id, $user['id'], (string) $user['role'], $eventTitle, $eventText);
            foreach ($afterUpdate as $step) {
                $step();
            }
            $this->pdo->commit();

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
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Who may act on this complaint now. Nobody acts on a complaint about themselves
     * (except answering it as the teacher concerned); the HoD's triage actions go to the
     * VPAA on a complaint that names the department's own HoD (decided 6 Dec 2026).
     *
     * @param array<string, mixed> $existing
     * @param array<string, mixed> $user
     * @param array<string, mixed> $payload
     */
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

    /** 'vpaa' when the named teacher is this department's own HoD, else 'hod'. */
    private function handlerFor(?string $teacherUuid, string $department): string
    {
        if ($teacherUuid === null || $teacherUuid === '') {
            return 'hod';
        }
        $stmt = $this->pdo->prepare('SELECT role, department FROM profiles WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $teacherUuid]);
        $p = $stmt->fetch();
        return (is_array($p) && $p['role'] === 'hod' && strcasecmp(trim((string) $p['department']), trim($department)) === 0)
            ? 'vpaa' : 'hod';
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function requireFacts(array $payload): string
    {
        $facts = trim((string) ($payload['facts'] ?? $payload['reason'] ?? ''));
        if (mb_strlen($facts) < StudentWarnings::MIN_FACTS) {
            throw new DomainException('State the facts the decision is based on (at least ' . StudentWarnings::MIN_FACTS . ' characters). The student reads them.', 422);
        }
        return mb_substr($facts, 0, 4000);
    }

    /** Proof for a false complaint: a file on this case, added by staff (not the student). */
    private function assertProofAttachment(string $complaintId, string $attachmentId): void
    {
        if ($attachmentId === '') {
            throw new DomainException('Attach the proof (for example the original exam paper) before marking a complaint as false.', 422);
        }
        $stmt = $this->pdo->prepare("SELECT uploader_role FROM complaint_attachments WHERE id = :a AND complaint_id = :c LIMIT 1");
        $stmt->execute(['a' => $attachmentId, 'c' => $complaintId]);
        $row = $stmt->fetch();
        if (!is_array($row) || in_array((string) $row['uploader_role'], ['student', ''], true)) {
            throw new DomainException('The proof must be a file attached to this case by the teacher, HoD or VPAA.', 422);
        }
    }

    /**
     * The Council's signed minutes must already be uploaded to this case by the Disciplinary Committee.
     */
    private function assertMinutesAttachment(string $complaintId, string $attachmentId): void
    {
        $stmt = $this->pdo->prepare(
            "SELECT mime_type, original_filename FROM complaint_attachments
             WHERE id = :aid AND complaint_id = :cid AND uploader_role IN ('dc', 'committee') LIMIT 1"
        );
        $stmt->execute(['aid' => $attachmentId, 'cid' => $complaintId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new DomainException('Upload the signed Council minutes to this case first.', 422);
        }
        $ext = strtolower(pathinfo((string) $row['original_filename'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
            throw new DomainException('The Council minutes must be a PDF or a scanned image (JPG or PNG).', 422);
        }
    }

    /**
     * @return array{0: string, 1: string} teacher UUID and display name
     */
    private function teacherFromRoster(string $teacherUuid, string $department, string $course): array
    {
        $roster = new \AmboCMS\Roster\RosterRepository($this->pdo);
        foreach ($roster->teachersForCourse($department, $course) as $t) {
            if (hash_equals((string) $t['id'], $teacherUuid)) {
                return [(string) $t['id'], (string) $t['full_name']];
            }
        }
        throw new DomainException('Choose the teacher from the list for this course. If they are missing, tell your Department Head.', 422);
    }

    private function resolveTeacherUuid(string $teacherName): ?string
    {
        $stmt = $this->pdo->prepare("SELECT id FROM profiles WHERE role IN ('teacher', 'hod') AND full_name = :name LIMIT 1");
        $stmt->execute(['name' => $teacherName]);
        $row = $stmt->fetch();
        return is_array($row) ? (string) $row['id'] : null;
    }

    /**
     * Link a companion complaint under a Primary Case so staff can coordinate or batch-apply outcomes
     * without exposing complainants' identities to each other or to teachers.
     *
     * @return array<string, mixed> updated child complaint for the staff viewer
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
        if (!$this->sameTeacherOrUnset($child, $primary)) {
            throw new DomainException('Both complaints must concern the same teacher to be linked.', 422);
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('UPDATE complaints SET parent_case_id = :pid WHERE id = :cid');
            $stmt->execute(['pid' => $primaryId, 'cid' => $childId]);

            AuditLogger::append(
                $this->pdo,
                $childId,
                $user['id'],
                (string) $user['role'],
                'Linked to Primary Case',
                "Linked as a companion case under primary case {$primaryId} by {$user['name']}."
            );
            AuditLogger::append(
                $this->pdo,
                $primaryId,
                $user['id'],
                (string) $user['role'],
                'Companion Case Linked',
                "Companion case {$childId} was linked under this primary case by {$user['name']}."
            );
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->findForUser($childId, $user) ?? [];
    }

    /**
     * Remove the link between a companion complaint and its Primary Case.
     *
     * @return array<string, mixed>
     */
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

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('UPDATE complaints SET parent_case_id = NULL WHERE id = :cid');
            $stmt->execute(['cid' => $childId]);

            AuditLogger::append(
                $this->pdo,
                $childId,
                $user['id'],
                (string) $user['role'],
                'Unlinked from Primary Case',
                "Unlinked from primary case {$oldPrimary} by {$user['name']}."
            );
            AuditLogger::append(
                $this->pdo,
                $oldPrimary,
                $user['id'],
                (string) $user['role'],
                'Companion Case Unlinked',
                "Companion case {$childId} was unlinked from this primary case by {$user['name']}."
            );
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->findForUser($childId, $user) ?? [];
    }

    /**
     * Companion cases already linked under $primaryId.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findLinkedChildren(string $primaryId, array $user): array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM complaints WHERE parent_case_id = :pid ORDER BY created_at ASC');
            $stmt->execute(['pid' => $primaryId]);
            $rows = $stmt->fetchAll() ?: [];
        } catch (\PDOException) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            if (AccessPolicy::canView($user, $row)) {
                $out[] = $this->summarizeCaseForStaff($row);
            }
        }
        return $out;
    }

    /**
     * Unlinked complaints from other students that match this case's track, department, teacher,
     * and (for academic cases) course. Returned only to authorized staff.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findRelatedCandidates(array $complaint, array $user): array
    {
        if (!empty($complaint['parent_case_id'])) {
            return [];
        }
        $role = (string) ($user['role'] ?? '');
        if (!in_array($role, self::STAFF_LINK_VIEW_ROLES, true)) {
            return [];
        }

        $isDisc = AccessPolicy::isDisciplinary($complaint);
        $dept = trim((string) ($complaint['department'] ?? ''));
        $course = trim((string) ($complaint['course'] ?? ''));
        $id = (string) ($complaint['id'] ?? '');

        try {
            $stmt = $this->pdo->prepare(
                "SELECT * FROM complaints
                 WHERE id <> :id
                   AND status <> 'withdrawn'
                   AND (parent_case_id IS NULL OR parent_case_id = '')
                 ORDER BY created_at DESC
                 LIMIT 50"
            );
            $stmt->execute(['id' => $id]);
            $rows = $stmt->fetchAll() ?: [];
        } catch (\PDOException) {
            return [];
        }

        $out = [];
        foreach ($rows as $cand) {
            if (!AccessPolicy::canView($user, $cand)) {
                continue;
            }
            if (AccessPolicy::isDisciplinary($cand) !== $isDisc) {
                continue;
            }
            if (strcasecmp(trim((string) ($cand['department'] ?? '')), $dept) !== 0) {
                continue;
            }
            if (!$isDisc && strcasecmp(trim((string) ($cand['course'] ?? '')), $course) !== 0) {
                continue;
            }
            if (!$this->sameTeacherStrict($complaint, $cand)) {
                continue;
            }
            if ($this->sameStudent($complaint, $cand)) {
                continue;
            }
            $out[] = $this->summarizeCaseForStaff($cand);
        }

        return $out;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function propagateToLinked(string $primaryId, array $user, string $action, array $payload): array
    {
        try {
            $stmt = $this->pdo->prepare("SELECT * FROM complaints WHERE parent_case_id = :pid AND status <> 'withdrawn' ORDER BY created_at ASC");
            $stmt->execute(['pid' => $primaryId]);
            $children = $stmt->fetchAll() ?: [];
        } catch (\PDOException) {
            return [];
        }

        $propagated = [];
        $childPayload = $payload;
        unset($childPayload['apply_to_linked']);
        $childPayload['_internal_propagated'] = true;
        $childPayload['_source_primary_id'] = $primaryId;
        if ($action === 'record_council_resolution') {
            $childPayload['_skip_minutes_owner_check'] = true;
        }

        foreach ($children as $child) {
            if (!AccessPolicy::canView($user, $child)) {
                continue;
            }
            try {
                $updatedChild = $this->transition((string) $child['id'], $user, $action, $childPayload);
                $propagated[] = $updatedChild;
            } catch (DomainException) {
                // Companion case is in an incompatible status or skipped rule; leave it untouched.
            }
        }
        return $propagated;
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

    private function sameTeacherOrUnset(array $a, array $b): bool
    {
        $uuidA = trim((string) ($a['assigned_teacher_uuid'] ?? ''));
        $uuidB = trim((string) ($b['assigned_teacher_uuid'] ?? ''));
        if ($uuidA !== '' && $uuidB !== '') {
            return hash_equals($uuidA, $uuidB);
        }
        $nameA = trim((string) ($a['assigned_teacher'] ?? ''));
        $nameB = trim((string) ($b['assigned_teacher'] ?? ''));
        if ($nameA !== '' && $nameB !== '') {
            return strcasecmp($nameA, $nameB) === 0;
        }
        return true;
    }

    private function sameTeacherStrict(array $a, array $b): bool
    {
        $uuidA = trim((string) ($a['assigned_teacher_uuid'] ?? ''));
        $uuidB = trim((string) ($b['assigned_teacher_uuid'] ?? ''));
        if ($uuidA !== '' && $uuidB !== '') {
            return hash_equals($uuidA, $uuidB);
        }
        $nameA = trim((string) ($a['assigned_teacher'] ?? ''));
        $nameB = trim((string) ($b['assigned_teacher'] ?? ''));
        return $nameA !== '' && $nameB !== '' && strcasecmp($nameA, $nameB) === 0;
    }

    private function sameStudent(array $a, array $b): bool
    {
        $uuidA = trim((string) ($a['student_uuid'] ?? ''));
        $uuidB = trim((string) ($b['student_uuid'] ?? ''));
        if ($uuidA !== '' && $uuidB !== '') {
            return hash_equals($uuidA, $uuidB);
        }
        $sidA = trim((string) ($a['student_id'] ?? ''));
        $sidB = trim((string) ($b['student_id'] ?? ''));
        return $sidA !== '' && $sidB !== '' && strcasecmp($sidA, $sidB) === 0;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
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

    /**
     * Option A consolidation notice for a teacher: only counts companion academic cases
     * already assigned to this teacher (never pending, declined, withdrawn, or disciplinary),
     * and distinguishes complaints resolvable while sealed from individual-record checks.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $user
     * @return array<string, mixed>|null
     */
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
            $stmt = $this->pdo->prepare(
                "SELECT * FROM complaints
                 WHERE (id = :root OR parent_case_id = :root2)
                   AND id <> :self
                   AND status <> 'withdrawn'
                 ORDER BY created_at ASC"
            );
            $stmt->execute(['root' => $groupRoot, 'root2' => $groupRoot, 'self' => $row['id']]);
            $candidates = $stmt->fetchAll() ?: [];
        } catch (\PDOException) {
            return null;
        }

        $visibleSiblings = [];
        foreach ($candidates as $cand) {
            if (AccessPolicy::canView($user, $cand)) {
                $visibleSiblings[] = $cand;
            }
        }
        if ($visibleSiblings === []) {
            return null;
        }

        $group = array_merge([$row], $visibleSiblings);
        $anySealed = false;
        $needsIndividualIdentity = false;
        foreach ($group as $item) {
            $sealed = !empty($item['is_identity_sealed'])
                && $item['is_identity_sealed'] !== 'f'
                && $item['is_identity_sealed'] !== 'false';
            if ($sealed) {
                $anySealed = true;
                $cat = trim((string) ($item['category'] ?? ''));
                $text = (string) ($item['title'] ?? '') . ' ' . (string) ($item['message'] ?? '');
                if (
                    strcasecmp($cat, 'Attendance Policy') === 0
                    || preg_match('/\b(my attendance|marked absent|missing mark|missing score|not recorded|my lab score)\b/i', $text) === 1
                ) {
                    $needsIndividualIdentity = true;
                }
            }
        }

        $count = count($visibleSiblings);
        $solvableWhileHidden = !$anySealed || !$needsIndividualIdentity;
        if ($solvableWhileHidden) {
            $note = "Consolidated review: {$count} additional assigned academic complaint"
                . ($count === 1 ? ' is' : 's are')
                . ' linked to this course review. Student identities remain protected while addressing shared course or marking concerns.';
        } else {
            $note = "Consolidated review: {$count} additional assigned academic complaint"
                . ($count === 1 ? ' is' : 's are')
                . ' linked, but an individual student record (such as personal attendance or a missing mark) may require student identification — address general rubric/policy points here and note any individual record check for the Department Head.';
        }

        return [
            'count' => $count,
            'solvable_while_hidden' => $solvableWhileHidden,
            'any_sealed' => $anySealed,
            'note' => $note,
        ];
    }
}
