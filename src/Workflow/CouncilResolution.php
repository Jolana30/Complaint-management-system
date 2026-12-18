<?php

declare(strict_types=1);

namespace AmboCMS\Workflow;

use DomainException;

/**
 * The University Council's say on a Disciplinary Committee penalty recommendation.
 *
 * The Council has no login. The Disciplinary Committee copies the resolution
 * from the Council's signed minutes and forwards the case to the President;
 * the minutes are the authoritative record.
 * The Council keeps, increases or decreases Disciplinary Committee's recommended penalty, and the
 * President then endorses the Council's final penalty in a decree.
 */
final class CouncilResolution
{
    public const DECISIONS = ['kept', 'increased', 'decreased'];

    /** Columns cleared when the President remands the case for a new Disciplinary Committee hearing. */
    public const COLUMNS = [
        'council_meeting_date', 'council_resolution_ref', 'council_decision',
        'council_final_penalty', 'council_reason', 'council_minutes_attachment_id',
    ];

    /**
     * @param array<string, mixed> $payload  form input from the Disciplinary Committee
     * @param array<string, mixed> $complaint current complaint row
     * @return array{meeting_date: string, resolution_ref: string, decision: string, final_penalty: string, reason: ?string, minutes_attachment_id: string}
     */
    public static function validate(array $payload, array $complaint, ?string $today = null): array
    {
        $today ??= gmdate('Y-m-d');
        $dcPenalty = trim((string) ($complaint['dc_recommended_penalty'] ?? ''));
        if ($dcPenalty === '') {
            throw new DomainException('Disciplinary Committee has not recorded a recommended penalty for this case.', 422);
        }

        $date = trim((string) ($payload['council_meeting_date'] ?? ''));
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new DomainException('Enter the Council meeting date (YYYY-MM-DD).', 422);
        }
        if ($date > $today) {
            throw new DomainException('The Council meeting date cannot be in the future.', 422);
        }

        $ref = trim((string) ($payload['council_resolution_ref'] ?? ''));
        if ($ref === '' || mb_strlen($ref) > 60) {
            throw new DomainException('Enter the resolution or minute number from the Council minutes (up to 60 characters).', 422);
        }

        $decision = (string) ($payload['council_decision'] ?? '');
        if (!in_array($decision, self::DECISIONS, true)) {
            throw new DomainException('The Council decision must be: kept, increased or decreased.', 422);
        }

        $reason = trim((string) ($payload['council_reason'] ?? ''));
        if (mb_strlen($reason) > 2000) {
            throw new DomainException('Council reason cannot exceed 2,000 characters.', 422);
        }
        if ($decision === 'kept') {
            // Keeping the penalty means exactly Disciplinary Committee's penalty, whatever was typed.
            $finalPenalty = $dcPenalty;
        } else {
            $finalPenalty = trim((string) ($payload['council_final_penalty'] ?? ''));
            if ($finalPenalty === '' || mb_strlen($finalPenalty) > 200) {
                throw new DomainException('Enter the penalty the Council decided (up to 200 characters).', 422);
            }
            if (strcasecmp($finalPenalty, $dcPenalty) === 0) {
                throw new DomainException('The penalty is the same as Disciplinary Committee recommended. Choose "kept" instead.', 422);
            }
            if ($reason === '') {
                throw new DomainException('Give the Council\'s reason for changing the penalty, as written in the minutes.', 422);
            }
        }

        $minutesId = trim((string) ($payload['council_minutes_attachment_id'] ?? ''));
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $minutesId) !== 1) {
            throw new DomainException('Upload the signed Council minutes before recording the resolution.', 422);
        }

        return [
            'meeting_date' => $date,
            'resolution_ref' => $ref,
            'decision' => $decision,
            'final_penalty' => $finalPenalty,
            'reason' => $reason === '' ? null : mb_substr($reason, 0, 2000),
            'minutes_attachment_id' => strtolower($minutesId),
        ];
    }

    public static function verb(string $decision): string
    {
        return match ($decision) {
            'increased' => 'increased',
            'decreased' => 'decreased',
            default => 'kept',
        };
    }

    public static function eventTitle(string $decision): string
    {
        return match ($decision) {
            'increased' => 'University Council Increased the Penalty',
            'decreased' => 'University Council Decreased the Penalty',
            default => 'University Council Kept the Disciplinary Committee Penalty',
        };
    }

    /**
     * @param array{meeting_date: string, resolution_ref: string, decision: string, final_penalty: string, reason: ?string} $council
     */
    public static function eventText(array $council, string $dcPenalty): string
    {
        $text = "Resolution {$council['resolution_ref']} (meeting of {$council['meeting_date']}). ";
        if ($council['decision'] === 'kept') {
            $text .= "The Council kept Disciplinary Committee's penalty: \"{$council['final_penalty']}\".";
        } else {
            $text .= "Disciplinary Committee recommended \"{$dcPenalty}\"; the Council {$council['decision']} it to \"{$council['final_penalty']}\". "
                . "Reason: \"{$council['reason']}\".";
        }
        return $text . ' Recorded by the Disciplinary Committee from the signed minutes.';
    }
}
