<?php

declare(strict_types=1);

namespace AmboCMS\Security;

/**
 * The single rule for who may see or act on a complaint.
 *
 * Every endpoint that reads or changes a complaint (list, single view, tracking,
 * transitions, appeals, edits, attachments) must go through canView(). Keep this
 * class in step with the role table in the state-machine design doc.
 */
final class AccessPolicy
{
    /** Statuses at which the Disciplinary Committee handles a case. */
    private const COMMITTEE_STATUSES = [
        'dc_intake', 'joint_docket', 'dc_hearing', 'sanction_recommended', 'council_decided', 'escalated', 'committee_review', 'flagged_investigation',
    ];

    /**
     * Statuses at which the named teacher may see an academic case. The student
     * names the teacher when filing, but the teacher only sees the case once the
     * HoD has checked that name and sent it on (status 'assigned' onwards).
     * Pending, declined, withdrawn and flagged cases stay hidden from them.
     */
    public const TEACHER_STATUSES = [
        'assigned', 'in_progress', 'needs_confirmation', 'academic_appeal', 'resolved',
    ];

    /** Roles with institution-wide read access. */
    // The President sees every case: they endorse decrees and hear the appeals that end one.
    private const INSTITUTIONAL_ROLES = ['president'];

    /**
     * A disciplinary (misconduct) case. Serious severity is treated the same way,
     * because the current code marks every misconduct complaint as serious.
     *
     * @param array<string, mixed> $complaint
     */
    public static function isDisciplinary(array $complaint): bool
    {
        return ($complaint['track'] ?? '') === 'disciplinary' || ($complaint['severity'] ?? '') === 'serious';
    }

    /**
     * @param array<string, mixed> $user      authenticated user row (id, role, name, institutional_id)
     * @param array<string, mixed> $complaint complaint row
     */
    public static function canView(array $user, array $complaint): bool
    {
        $role = (string) ($user['role'] ?? '');

        switch ($role) {
            case 'student':
                return self::sameNonEmpty($complaint['student_uuid'] ?? null, $user['id'] ?? null)
                    || self::sameNonEmpty($complaint['student_id'] ?? null, $user['institutional_id'] ?? null);

            case 'teacher':
                return self::isNamedTeacherView($user, $complaint);

            case 'vpaa':
                // Academic authority: the academic track only. Disciplinary cases belong to
                // the Disciplinary Committee, the Council and the President.
                return !self::isDisciplinary($complaint);

            case 'hod':
                // Nobody handles a complaint that names them (decided 6 Dec 2026). An HoD named
                // in a complaint sees it only as the teacher concerned; a complaint about the
                // department's own HoD is handed to the VPAA (handler_role = 'vpaa').
                if (self::namesUser($complaint, $user)) {
                    return self::isNamedTeacherView($user, $complaint);
                }
                // Head of Department handles the academic track only.
                // Disciplinary complaints go straight to the Disciplinary Committee.
                return !self::isDisciplinary($complaint) && self::handlerRole($complaint) === 'hod';

            case 'gender':
                // Read-only, and only on cases marked gender-related.
                return self::isDisciplinary($complaint) && !empty($complaint['is_gender_related'])
                    && $complaint['is_gender_related'] !== 'f' && $complaint['is_gender_related'] !== 'false';

            case 'dc':
                return self::isDisciplinary($complaint)
                    || in_array((string) ($complaint['status'] ?? ''), self::COMMITTEE_STATUSES, true);

            default:
                return in_array($role, self::INSTITUTIONAL_ROLES, true);
        }
    }

    /**
     * Who handles an academic complaint: the HoD, or the VPAA when it names the HoD.
     * Rows written before the offices were split still say 'president'; both mean the VPAA.
     *
     * @param array<string, mixed> $complaint
     */
    public static function handlerRole(array $complaint): string
    {
        $handler = (string) ($complaint['handler_role'] ?? 'hod');
        return in_array($handler, ['vpaa', 'president'], true) ? 'vpaa' : 'hod';
    }

    /**
     * True when the complaint is about this user (they are the teacher it names).
     *
     * @param array<string, mixed> $complaint
     * @param array<string, mixed> $user
     */
    public static function namesUser(array $complaint, array $user): bool
    {
        return self::sameNonEmpty($complaint['assigned_teacher_uuid'] ?? null, $user['id'] ?? null);
    }

    /**
     * True when the user is the teacher named in this complaint (by UUID or teacher display name).
     * Used only for listing/appealing decided disciplinary decrees without exposing the case file.
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed> $complaint
     */
    public static function isNamedTeacher(array $user, array $complaint): bool
    {
        return self::sameNonEmpty($complaint['assigned_teacher_uuid'] ?? null, $user['id'] ?? null)
            || (in_array((string) ($user['role'] ?? ''), ['teacher', 'hod'], true)
                && self::sameNonEmpty($complaint['assigned_teacher'] ?? null, $user['name'] ?? null));
    }

    /**
     * The teacher's view: only their own academic cases, and only after the HoD has sent them on.
     * A teacher is never told about a disciplinary case, even one that names them.
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed> $complaint
     */
    private static function isNamedTeacherView(array $user, array $complaint): bool
    {
        if (self::isDisciplinary($complaint)) {
            return false;
        }
        if (!in_array((string) ($complaint['status'] ?? ''), self::TEACHER_STATUSES, true)) {
            return false;
        }
        return self::sameNonEmpty($complaint['assigned_teacher_uuid'] ?? null, $user['id'] ?? null)
            || (($user['role'] ?? '') === 'teacher' && self::sameNonEmpty($complaint['assigned_teacher'] ?? null, $user['name'] ?? null));
    }

    /**
     * Strict comparison that never matches two empty values (null === null would
     * otherwise let a user with no student ID read every complaint with no student ID).
     */
    private static function sameNonEmpty(mixed $a, mixed $b): bool
    {
        if ($a === null || $b === null) {
            return false;
        }
        $a = (string) $a;
        $b = (string) $b;
        return $a !== '' && $b !== '' && hash_equals($a, $b);
    }
}
