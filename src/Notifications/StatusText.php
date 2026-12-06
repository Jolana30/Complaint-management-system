<?php

declare(strict_types=1);

namespace AmboCMS\Notifications;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The words people see in Telegram, email and SMS messages.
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
        'needs_confirmation' => 'Being reviewed by the Head of Department',
        'remark_panel' => 'Being re-marked by a panel',
        'dc_intake' => 'Received by the Disciplinary Committee',
        'joint_docket' => 'With the Disciplinary Committee',
        'dc_hearing' => 'Hearing in progress',
        'escalated' => 'With the Disciplinary Committee',
        'committee_review' => 'With the Disciplinary Committee',
        'flagged_investigation' => 'With the Disciplinary Committee',
        'gender_triaged' => 'With the Disciplinary Committee',
        'sanction_recommended' => 'With the University Council',
        'council_decided' => "Awaiting the President's decision",
        'academic_appeal' => 'Appeal with the VPAA',
        'president_review' => 'Appeal with the President',
        'resolved' => 'Decided',
        'declined' => 'Not taken forward',
        'withdrawn' => 'Withdrawn by you',
    ];

    private const STAFF = [
        'pending' => 'New, needs triage',
        'assigned' => 'Teacher reviewing',
        'in_progress' => 'Teacher reviewing',
        'needs_confirmation' => 'Teacher responded, needs decision',
        'remark_panel' => 'Panel re-marking',
        'dc_intake' => 'New case',
        'joint_docket' => 'New case',
        'dc_hearing' => 'Hearing',
        'escalated' => 'Hearing',
        'committee_review' => 'Hearing',
        'flagged_investigation' => 'Flagged as possibly false',
        'gender_triaged' => 'New case',
        'sanction_recommended' => 'Awaiting Council decision',
        'council_decided' => 'Awaiting decree',
        'academic_appeal' => 'Appeal with the VPAA',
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
