<?php

declare(strict_types=1);

namespace AmboCMS\Notifications;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The words people see in Telegram and email messages.
 *
 * Internal status keys (pending, dc_intake, ...) never reach a message. These labels
 * match STATUS_LABELS in assets/js/app.js, so the bot and the website say the same thing:
 * students see what is happening to their complaint, staff see what needs doing.
 * Change both places together.
 */
final class StatusText
{
    private const TIMEZONE = 'Africa/Addis_Ababa';

    private const STUDENT = [
        'pending' => 'Received',
        'assigned' => 'With your teacher',
        'in_progress' => 'With your teacher',
        'needs_confirmation' => 'With Department Head',
        'remark_panel' => 'Being re-checked by a panel',
        'dc_intake' => 'Received by Committee',
        'joint_docket' => 'With the Disciplinary Committee',
        'dc_hearing' => 'Hearing in progress',
        'escalated' => 'With the Disciplinary Committee',
        'committee_review' => 'With the Disciplinary Committee',
        'flagged_investigation' => 'With the Disciplinary Committee',
        'gender_triaged' => 'With the Disciplinary Committee',
        'sanction_recommended' => 'With the University Council',
        'council_decided' => "Waiting for the President's decision",
        'academic_appeal' => 'Appeal with Academic Affairs',
        'president_review' => 'Appeal with the President',
        'resolved' => 'Resolved',
        'declined' => 'Not taken forward',
        'withdrawn' => 'Withdrawn by you',
    ];

    private const STAFF = [
        'pending' => 'New — needs review',
        'assigned' => 'With teacher',
        'in_progress' => 'With teacher',
        'needs_confirmation' => 'Teacher replied — needs approval',
        'remark_panel' => 'Panel re-checking',
        'dc_intake' => 'New case',
        'joint_docket' => 'New case',
        'dc_hearing' => 'Hearing',
        'escalated' => 'Hearing',
        'committee_review' => 'Hearing',
        'flagged_investigation' => 'Flagged to check',
        'gender_triaged' => 'New case',
        'sanction_recommended' => 'Waiting for Council decision',
        'council_decided' => 'Waiting for final approval',
        'academic_appeal' => 'Appeal with Academic Affairs',
        'president_review' => 'Appeal with the President',
        'resolved' => 'Closed',
        'declined' => 'Declined',
        'withdrawn' => 'Withdrawn',
    ];

    private const ROLES = [
        'student' => 'Student',
        'teacher' => 'Teacher',
        'hod' => 'Head of Department',
        'gender' => 'Gender Directorate',
        'dc' => 'Disciplinary Committee',
        'vpaa' => 'Vice President for Academic Affairs',
        'president' => 'Office of the President',
        'sysadmin' => 'System Administrator',
    ];

    public static function status(string $status, string $viewerRole): string
    {
        $set = $viewerRole === 'student' ? self::STUDENT : self::STAFF;
        return $set[$status] ?? ucfirst(str_replace('_', ' ', $status));
    }

    public static function track(string $track): string
    {
        return $track === 'disciplinary' ? 'Disciplinary' : 'Academic';
    }

    public static function role(string $role): string
    {
        return self::ROLES[$role] ?? ucfirst($role);
    }

    /**
     * A response deadline in East Africa Time, e.g. "Wed 9 Dec 2026, 4:28 PM (EAT)".
     * "EAT", not "Ethiopian time": the Ethiopian clock counts hours from 6 AM, so
     * "4:28 Ethiopian time" would mean something else to most readers.
     */
    public static function deadline(?string $isoUtc): ?string
    {
        if ($isoUtc === null || trim($isoUtc) === '') {
            return null;
        }
        try {
            $at = (new DateTimeImmutable($isoUtc))->setTimezone(new DateTimeZone(self::TIMEZONE));
        } catch (\Throwable) {
            return null;
        }
        return $at->format('D j M Y, g:i A') . ' (EAT)';
    }
}
