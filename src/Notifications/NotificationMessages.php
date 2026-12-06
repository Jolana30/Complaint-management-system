<?php

declare(strict_types=1);

namespace AmboCMS\Notifications;

use AmboCMS\Config\Env;
use DateTimeImmutable;

/**
 * What each person is told, for each thing that happens to a case.
 *
 * build() returns the message as parts (subject, heading, lead, details, notice, next step,
 * button). NotificationRenderer turns those parts into the email, the Telegram message and
 * the SMS. Nothing here sends anything.
 *
 * Rules every message keeps:
 * - University words (TEAM_WORKFLOW_GUIDE.md §5), never internal keys like 'dc_intake'.
 * - No student names or IDs in any message. People sign in to see them.
 * - A teacher is told a complaint is sealed only as "🔒 Sealed identity".
 * - Disciplinary messages are 'discreet': the subject, Telegram and SMS (all of which show
 *   on a lock screen) say only that there is an update. Details are in the email body.
 * - The teacher named in a disciplinary case hears only the final decision (decided 5 Dec 2026).
 *
 * Audiences: student (the complainant), teacher (the teacher concerned), handler (the HoD of
 * the complaint's department, or the VPAA when it names that HoD), dc, vpaa, president, gender.
 *
 * Academic appeals go to the VPAA, except on a complaint the VPAA handled itself (one that
 * names the HoD): then they go to the President, because nobody hears an appeal against
 * their own decision (decided 6 Dec 2026). appealAudience() and appealOffice() say which.
 */
final class NotificationMessages
{
    public const AUDIENCES = ['student', 'teacher', 'handler', 'dc', 'vpaa', 'president', 'gender'];

    private const ACADEMIC_ONLY = [
        'assign_teacher', 'teacher_respond', 'convene_remark_panel', 'endorse_grade', 'request_revision',
        'escalate_vpaa', 'mark_false_complaint', 'return_to_hod', 'vpaa_determination', 'withdraw',
    ];

    private const DISCIPLINARY_ONLY = [
        'refer_to_dc', 'schedule_hearing', 'submit_dc_recommendation', 'record_council_resolution', 'promulgate_decree', 'remand_dc',
    ];

    /**
     * @param array<string, mixed> $c   the complaint, unredacted (never sent as is)
     * @param array<string, mixed> $ctx actor_role, warning_status ('confirmed'|'overturned'|null)
     * @return array<string, mixed>|null null when this audience is not told about this event
     */
    public static function build(string $event, string $audience, array $c, array $ctx = []): ?array
    {
        $m = new self($c, $ctx);
        // Belt and braces: the workflow never does these, but a message must never be
        // the thing that tells a teacher about a disciplinary case.
        if ($m->disciplinary && in_array($event, self::ACADEMIC_ONLY, true)) {
            return null;
        }
        if (!$m->disciplinary && in_array($event, self::DISCIPLINARY_ONLY, true)) {
            return null;
        }
        return match ($event) {
            'created' => $m->created($audience),
            'assign_teacher' => $m->assigned($audience),
            'teacher_respond' => $m->teacherResponded($audience),
            'convene_remark_panel' => $m->remarkPanel($audience),
            'endorse_grade' => $m->endorsed($audience),
            'request_revision' => $m->revisionRequested($audience),
            'escalate_vpaa' => $m->sentToVpaa($audience),
            'decline_complaint' => $m->declined($audience),
            'mark_false_complaint' => $m->falseComplaint($audience),
            'refer_to_dc' => $m->referred($audience),
            'return_to_hod' => $m->returnedToHod($audience),
            'schedule_hearing' => $m->hearingSet($audience),
            'submit_dc_recommendation' => $m->recommended($audience),
            'record_council_resolution' => $m->councilDecided($audience),
            'promulgate_decree' => $m->decree($audience),
            'remand_dc' => $m->remanded($audience),
            'vpaa_determination' => $m->vpaaDecided($audience),
            'withdraw' => $m->withdrawn($audience),
            'file_appeal' => $m->appealed($audience),
            'overdue' => $m->overdue($audience),
            default => null,
        };
    }

    private string $ref;
    private string $course;
    private string $dept;
    private bool $disciplinary;
    private bool $vpaaHandles;
    private string $appUrl;

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed> $ctx
     */
    private function __construct(private readonly array $c, private readonly array $ctx)
    {
        $this->ref = (string) ($c['id'] ?? '');
        $course = trim((string) ($c['course'] ?? ''));
        $this->course = ($course === '' || strcasecmp($course, 'General') === 0) ? 'your course' : $course;
        $this->dept = trim((string) ($c['department'] ?? ''));
        $this->disciplinary = in_array((string) ($c['track'] ?? 'academic'), ['disciplinary', 'misconduct'], true);
        // Rows written before the VPAA and President were split say 'president'; both mean the VPAA.
        $this->vpaaHandles = in_array((string) ($c['handler_role'] ?? 'hod'), ['vpaa', 'president'], true);
        $this->appUrl = rtrim(Env::get('APP_URL', 'https://ambo-cms.vercel.app'), '/');
    }

    // ---------------------------------------------------------------- filed

    private function created(string $to): ?array
    {
        if ($this->disciplinary) {
            return match ($to) {
                'student' => $this->discreet([
                    'heading' => 'Your report has been received',
                    'lead' => 'The Disciplinary Committee has received your report and will handle it confidentially.',
                    'next' => 'The Committee reviews new reports within 48 hours and may contact you. A disciplinary report cannot be withdrawn once it is filed, because the university must see it through.',
                    'action' => $this->trackButton(),
                    'short' => 'Your report has been received.',
                    'sms' => true,
                ]),
                'dc' => $this->discreet([
                    'heading' => 'New disciplinary report',
                    'lead' => 'A new disciplinary report has been filed' . $this->inDept() . '.',
                    'details' => $this->staffDetails(withCourse: false),
                    'next' => $this->deadlineSentence('Review it, then set a hearing date or decline it with the facts'),
                    'action' => $this->button('Open the case file', 'committee_complaint_details.html'),
                    'short' => 'A new report needs the Disciplinary Committee.',
                    'sms' => true,
                ]),
                'gender' => $this->genderNotice('A gender-related report has been filed with the Disciplinary Committee.'),
                default => null,
            };
        }

        $by = $this->vpaaHandles ? 'the Vice President for Academic Affairs (VPAA)' : 'the Head of Department';
        return match ($to) {
            'student' => [
                'subject' => "We received your complaint {$this->ref}",
                'heading' => 'Your complaint has been received',
                'lead' => "Your complaint about {$this->course} has been filed and sent to {$by}.",
                'body' => $this->vpaaHandles ? ['The VPAA handles it because it names the Head of Department.'] : [],
                'details' => $this->studentDetails(),
                'next' => ucfirst($by) . ' checks it and sends it to the teacher concerned, usually within 3 days. Keep your case reference: it is all you need to follow your case.',
                'action' => $this->trackButton(),
                'short' => 'Your complaint has been received.',
            ],
            'handler' => [
                'subject' => "New complaint to check: {$this->course} ({$this->ref})",
                'heading' => 'A new complaint needs checking',
                'lead' => "A student has filed an academic complaint about {$this->course}" . $this->inDept() . '.',
                'body' => $this->vpaaHandles ? ['It comes to the VPAA because it names the Head of Department.'] : [],
                'details' => $this->staffDetails(),
                'next' => $this->deadlineSentence('Check it and send it to the teacher concerned, or decline it with the facts'),
                'action' => $this->button('Check and send on', 'admin_assign.html'),
                'short' => "New complaint to check: {$this->course}.",
            ],
            default => null,
        };
    }

    // ---------------------------------------------------------------- academic review

    private function assigned(string $to): ?array
    {
        $by = $this->vpaaHandles ? 'The VPAA' : 'The Head of Department';
        return match ($to) {
            'student' => [
                'subject' => "Your complaint {$this->ref} has been sent to the teacher",
                'heading' => 'Your complaint is with the teacher',
                'lead' => "{$by} checked your complaint and sent it to the teacher concerned for a response.",
                'details' => $this->studentDetails(),
                'next' => $this->deadlineSentence('The teacher has to respond', ', and you will be told when the response has been reviewed'),
                'action' => $this->trackButton(),
                'short' => 'Your complaint has been sent to the teacher.',
            ],
            'teacher' => [
                'subject' => "Complaint to respond to: {$this->course} ({$this->ref})",
                'heading' => 'A student complaint needs your response',
                'lead' => "{$by} has sent you a student complaint about {$this->course}.",
                'body' => $this->blindReview()
                    ? ['Blind review: the student\'s name and ID are hidden on the exam script.']
                    : [],
                'details' => $this->teacherDetails(),
                'next' => $this->deadlineSentence('Read it and submit your response', '. You can propose a mark change, keep the original mark with your reasons, or ask for a neutral re-marking panel'),
                'action' => $this->button('Respond to the complaint', 'teacher_respond.html'),
                'short' => "A complaint about {$this->course} needs your response.",
            ],
            default => null,
        };
    }

    private function teacherResponded(string $to): ?array
    {
        $status = (string) ($this->c['status'] ?? '');
        if ($status === 'needs_confirmation') {
            return match ($to) {
                'student' => [
                    'subject' => "The teacher has responded to your complaint {$this->ref}",
                    'heading' => 'The teacher has responded',
                    'lead' => 'The teacher has responded to your complaint. ' . ($this->vpaaHandles ? 'The VPAA' : 'The Head of Department') . ' now reviews the response.',
                    'details' => $this->studentDetails(),
                    'next' => 'You will be told the outcome. You can see the response by opening your case.',
                    'action' => $this->trackButton(),
                    'short' => 'The teacher has responded to your complaint.',
                ],
                'handler' => [
                    'subject' => "Teacher has responded: {$this->course} ({$this->ref})",
                    'heading' => 'A response is ready for your decision',
                    'lead' => "The teacher concerned has responded to the complaint about {$this->course}.",
                    'details' => $this->staffDetails(),
                    'next' => $this->deadlineSentence('Endorse the outcome to close the case, or ask the teacher to revise'),
                    'action' => $this->button('Review the response', 'admin_confirm.html'),
                    'short' => "The teacher has responded on {$this->course}.",
                ],
                default => null,
            };
        }
        if ($status === 'remark_panel') {
            return match ($to) {
                'student' => [
                    'subject' => "Your work will be re-marked ({$this->ref})",
                    'heading' => 'The teacher asked for a neutral re-marking',
                    'lead' => 'The teacher asked for your work to be re-marked by a panel of three teachers who were not involved.',
                    'details' => $this->studentDetails(),
                    'next' => 'The Head of Department arranges the panel. You will be told the result.',
                    'action' => $this->trackButton(),
                    'short' => 'Your work will be re-marked by a neutral panel.',
                ],
                'handler' => [
                    'subject' => "Re-marking panel requested: {$this->course} ({$this->ref})",
                    'heading' => 'The teacher asked for a re-marking panel',
                    'lead' => "The teacher concerned asked for a neutral 3-member panel to re-mark the work in the complaint about {$this->course}.",
                    'details' => $this->staffDetails(),
                    'next' => $this->deadlineSentence('Convene the panel'),
                    'action' => $this->button('Open the case file', 'complaint_details.html'),
                    'short' => "A re-marking panel is requested on {$this->course}.",
                ],
                default => null,
            };
        }
        // A progress note ("still checking") changes nothing anyone has to do.
        return null;
    }

    private function remarkPanel(string $to): ?array
    {
        return match ($to) {
            'student' => [
                'subject' => "Your work will be re-marked ({$this->ref})",
                'heading' => 'A neutral panel will re-mark your work',
                'lead' => 'The Head of Department has set up a panel of three teachers who were not involved to re-mark your work.',
                'details' => $this->studentDetails(),
                'next' => 'You will be told the result.',
                'action' => $this->trackButton(),
                'short' => 'A neutral panel will re-mark your work.',
            ],
            'teacher' => [
                'subject' => "A neutral panel will re-mark the work ({$this->ref})",
                'heading' => 'A re-marking panel has been convened',
                'lead' => "The Head of Department set up a neutral 3-member panel to re-mark the work in the complaint about {$this->course}.",
                'details' => $this->teacherDetails(),
                'next' => 'No action is needed from you unless the panel contacts you.',
                'action' => $this->button('Open the case', 'complaint_details.html'),
                'short' => "A neutral panel will re-mark the work for {$this->course}.",
            ],
            default => null,
        };
    }

    private function endorsed(string $to): ?array
    {
        $by = $this->vpaaHandles ? 'The VPAA' : 'The Head of Department';
        $note = $this->remark('Official Grade Amendment Endorsed:');
        return match ($to) {
            'student' => [
                'subject' => "Decision on your complaint {$this->ref}",
                'heading' => 'Your complaint has been decided',
                'lead' => "{$by} has endorsed the outcome of your complaint and closed the case. Any change to your grade is sent to the Registrar.",
                'notice' => $note !== '' ? ['title' => 'Note from ' . lcfirst($by), 'text' => $note] : null,
                'details' => $this->studentDetails(),
                'next' => $this->appealSentence(),
                'action' => $this->trackButton(),
                'authority' => true,
                'short' => 'Your complaint has been decided.',
                'sms' => true,
            ],
            'teacher' => [
                'subject' => "Case closed: {$this->course} ({$this->ref})",
                'heading' => 'The case has been closed',
                'lead' => "{$by} endorsed the outcome of the complaint about {$this->course} and closed the case.",
                'details' => $this->teacherDetails(),
                'next' => 'No further action is needed from you.',
                'action' => $this->button('Open the case', 'complaint_details.html'),
                'short' => "The complaint about {$this->course} is closed.",
            ],
            default => null,
        };
    }

    private function revisionRequested(string $to): ?array
    {
        if ($to !== 'teacher') {
            return null;
        }
        $note = $this->remark('Revision requested:');
        return [
            'subject' => "Please revise your response ({$this->ref})",
            'heading' => 'Your response needs revising',
            'lead' => ($this->vpaaHandles ? 'The VPAA' : 'The Head of Department') . " asked you to revise your response to the complaint about {$this->course}.",
            'notice' => $note !== '' ? ['title' => 'What to change', 'text' => $note] : null,
            'details' => $this->teacherDetails(),
            'next' => $this->deadlineSentence('Submit your revised response'),
            'action' => $this->button('Revise your response', 'teacher_respond.html'),
            'short' => "Please revise your response on {$this->course}.",
        ];
    }

    private function sentToVpaa(string $to): ?array
    {
        $reason = $this->remark('Escalated to Academic Affairs (VPAA):');
        return match ($to) {
            'student' => [
                'subject' => "Your complaint {$this->ref} has gone to the {$this->appealShort()}",
                'heading' => "Your complaint is with the {$this->appealShort()}",
                'lead' => "Your complaint has been sent to {$this->appealOffice()} for a decision, because it could not be settled at the first step.",
                'details' => $this->studentDetails(),
                'next' => "You will be told the {$this->appealShort()}'s decision.",
                'action' => $this->trackButton(),
                'short' => "Your complaint has been sent to the {$this->appealShort()}.",
            ],
            $this->appealAudience() => [
                'subject' => "Academic complaint for your decision: {$this->course} ({$this->ref})",
                'heading' => "An academic complaint needs the {$this->appealShort()}'s decision",
                'lead' => "An academic complaint about {$this->course}" . $this->inDept() . " has been sent to the {$this->appealShort()} because it could not be settled at the first step.",
                'notice' => $reason !== '' ? ['title' => 'Why it was sent on', 'text' => $reason] : null,
                'details' => $this->staffDetails(),
                'next' => $this->deadlineSentence('Review it and record your decision'),
                'action' => $this->button('Open the case file', 'complaint_details.html'),
                'short' => "An academic complaint needs the {$this->appealShort()}'s decision.",
                'sms' => true,
            ],
            default => null,
        };
    }

    // ---------------------------------------------------------------- not taken forward

    private function declined(string $to): ?array
    {
        $type = (string) ($this->c['decline_reason_type'] ?? 'not_upheld');
        $facts = trim((string) ($this->c['decline_reason'] ?? ''));
        $by = match ((string) ($this->ctx['actor_role'] ?? 'hod')) {
            'dc' => 'The Disciplinary Committee',
            'vpaa', 'president' => 'The VPAA',
            default => 'The Head of Department',
        };

        if ($to === 'student') {
            [$heading, $lead] = match ($type) {
                'insufficient_evidence' => [
                    'There was not enough evidence to take your complaint forward',
                    "{$by} reviewed your complaint but found there was not enough evidence to take it forward. You may file it again with evidence that supports it.",
                ],
                'out_of_scope' => [
                    'Your complaint is outside what this system handles',
                    "{$by} reviewed your complaint and found it is not something this system handles. The facts below explain why.",
                ],
                default => [
                    'Your complaint was not upheld',
                    "{$by} reviewed your complaint and did not uphold it. This is not a warning: your complaint is accepted as made in good faith.",
                ],
            };
            $msg = [
                'subject' => "Decision on your complaint {$this->ref}",
                'heading' => $heading,
                'lead' => $lead,
                'notice' => $facts !== '' ? ['title' => 'The facts the decision is based on', 'text' => $facts] : null,
                'details' => $this->studentDetails(),
                'next' => $this->appealSentence(),
                'action' => $this->trackButton(),
                'short' => 'A decision has been made on your complaint.',
                'sms' => true,
            ];
            return $this->disciplinary ? $this->discreet($msg) : $msg;
        }

        // The teacher hears that the case closed only if it had been sent to them.
        if ($to === 'teacher' && !$this->disciplinary && $this->teacherWasInvolved()) {
            return [
                'subject' => "Case closed: {$this->course} ({$this->ref})",
                'heading' => 'The complaint was not taken forward',
                'lead' => "{$by} declined the complaint about {$this->course}. The case is closed.",
                'details' => $this->teacherDetails(),
                'next' => 'No further action is needed from you.',
                'action' => $this->button('Open the case', 'complaint_details.html'),
                'short' => "The complaint about {$this->course} is closed.",
            ];
        }
        return null;
    }

    private function falseComplaint(string $to): ?array
    {
        $facts = trim((string) ($this->c['decline_reason'] ?? ''));
        if ($to === 'student') {
            return [
                'subject' => "Decision on your complaint {$this->ref}: false complaint",
                'heading' => 'Your complaint was found to be false',
                'lead' => ($this->vpaaHandles ? 'The VPAA' : 'The Head of Department') . ' found, with proof, that this complaint was not true, and has given you a formal warning.',
                'notice' => $facts !== '' ? ['title' => 'The facts the decision is based on', 'text' => $facts, 'tone' => 'warning'] : null,
                'body' => [
                    'The warning counts only once the appeal time has passed without an appeal, or if your appeal is refused. A confirmed warning stops counting after one academic year. Two warnings that count at the same time are sent to the Disciplinary Committee, which decides a penalty under the university\'s rules.',
                ],
                'details' => $this->studentDetails(),
                'next' => $this->appealSentence(),
                'action' => $this->trackButton(),
                'short' => 'A decision has been made on your complaint.',
                'sms' => true,
            ];
        }
        if ($to === 'teacher' && $this->teacherWasInvolved()) {
            return [
                'subject' => "Case closed: {$this->course} ({$this->ref})",
                'heading' => 'The complaint was found to be false',
                'lead' => "The complaint about {$this->course} was found to be false. The case is closed.",
                'details' => $this->teacherDetails(),
                'next' => 'No further action is needed from you.',
                'action' => $this->button('Open the case', 'complaint_details.html'),
                'short' => "The complaint about {$this->course} is closed.",
            ];
        }
        return null;
    }

    private function withdrawn(string $to): ?array
    {
        return match ($to) {
            'student' => [
                'subject' => "You withdrew your complaint {$this->ref}",
                'heading' => 'Your complaint has been withdrawn',
                'lead' => "You withdrew your complaint about {$this->course}. The case is closed.",
                'details' => $this->studentDetails(),
                'next' => 'If this was a mistake, you can file the complaint again.',
                'action' => $this->trackButton(),
                'short' => 'Your complaint has been withdrawn.',
            ],
            'handler' => [
                'subject' => "Complaint withdrawn: {$this->course} ({$this->ref})",
                'heading' => 'The student withdrew a complaint',
                'lead' => "The student withdrew their complaint about {$this->course}. The case is closed.",
                'details' => $this->staffDetails(),
                'next' => 'No further action is needed.',
                'action' => $this->button('Open the case file', 'complaint_details.html'),
                'short' => "A complaint about {$this->course} was withdrawn.",
            ],
            'teacher' => $this->teacherWasInvolved() ? [
                'subject' => "Complaint withdrawn: {$this->course} ({$this->ref})",
                'heading' => 'The student withdrew the complaint',
                'lead' => "The student withdrew the complaint about {$this->course}. The case is closed.",
                'details' => $this->teacherDetails(),
                'next' => 'No further action is needed from you.',
                'action' => null,
                'short' => "The complaint about {$this->course} was withdrawn.",
            ] : null,
            default => null,
        };
    }

    // ---------------------------------------------------------------- disciplinary

    private function referred(string $to): ?array
    {
        return match ($to) {
            'student' => $this->discreet([
                'heading' => 'Your complaint has gone to the Disciplinary Committee',
                'lead' => 'The Head of Department has referred your complaint to the Disciplinary Committee, which handles it confidentially. The teacher no longer has access to it.',
                'next' => 'The Committee may contact you. A complaint with the Disciplinary Committee cannot be withdrawn.',
                'action' => $this->trackButton(),
                'short' => 'There is an update on your case.',
            ]),
            'dc' => $this->discreet([
                'heading' => 'A case has been referred to the Committee',
                'lead' => 'The Head of Department' . $this->ofDept() . ' referred a case to the Disciplinary Committee.',
                'notice' => ($r = $this->remark('Referred to the Disciplinary Committee:')) !== '' ? ['title' => 'Why it was referred', 'text' => $r] : null,
                'details' => $this->staffDetails(withCourse: false),
                'next' => $this->deadlineSentence('Review it, then set a hearing date, return it to the Head of Department, or decline it with the facts'),
                'action' => $this->button('Open the case file', 'committee_complaint_details.html'),
                'short' => 'A case was referred to the Disciplinary Committee.',
                'sms' => true,
            ]),
            'gender' => $this->genderNotice('A case marked as gender-related has been referred to the Disciplinary Committee.'),
            default => null,
        };
    }

    private function returnedToHod(string $to): ?array
    {
        $reason = $this->remark('Returned to the Department Head by Disciplinary Committee:');
        return match ($to) {
            'student' => [
                'subject' => "Your complaint {$this->ref} is back with the Head of Department",
                'heading' => 'Your complaint is back with the Head of Department',
                'lead' => 'The Disciplinary Committee found that this is an academic matter and returned your complaint to the Head of Department.',
                'details' => $this->studentDetails(),
                'next' => 'The Head of Department checks it and sends it to the teacher concerned.',
                'action' => $this->trackButton(),
                'short' => 'Your complaint is back with the Head of Department.',
            ],
            'handler' => [
                'subject' => "Complaint returned to you: {$this->course} ({$this->ref})",
                'heading' => 'The Disciplinary Committee returned a complaint',
                'lead' => 'The Disciplinary Committee found that this is an academic matter and returned it to you.',
                'notice' => $reason !== '' ? ['title' => 'The Committee\'s reason', 'text' => $reason] : null,
                'details' => $this->staffDetails(),
                'next' => $this->deadlineSentence('Check it and send it to the teacher concerned, or decline it with the facts'),
                'action' => $this->button('Check and send on', 'admin_assign.html'),
                'short' => 'The Disciplinary Committee returned a complaint to you.',
            ],
            default => null,
        };
    }

    private function hearingSet(string $to): ?array
    {
        if ($to !== 'student') {
            return null;
        }
        $date = self::day((string) ($this->c['hearing_date'] ?? ''));
        $again = (int) ($this->c['remand_count'] ?? 0) > 0;
        return $this->discreet([
            'heading' => $again ? 'A new hearing date has been set' : 'A hearing date has been set',
            'lead' => 'The Disciplinary Committee has set ' . ($again ? 'a new' : 'the') . ' hearing date for this case' . ($date !== '' ? ": {$date}." : '.'),
            'next' => 'The Committee will contact you if it needs you at the hearing.',
            'action' => $this->trackButton(),
            'short' => 'There is an update on your case.',
        ]);
    }

    private function recommended(string $to): ?array
    {
        return match ($to) {
            'student' => $this->discreet([
                'heading' => 'The Committee has finished its hearing',
                'lead' => 'The Disciplinary Committee has finished its hearing and sent its recommendation to the University Council.',
                'next' => 'The University Council decides next, then the President issues the final decision. You will be told.',
                'action' => $this->trackButton(),
                'short' => 'There is an update on your case.',
            ]),
            'president' => $this->discreet([
                'heading' => 'A recommendation is ready for the University Council',
                'lead' => 'The Disciplinary Committee has finished its hearing and recommended a penalty.',
                'details' => $this->staffDetails(withCourse: false) + array_filter(['Penalty recommended' => trim((string) ($this->c['dc_recommended_penalty'] ?? ''))]),
                'next' => 'After the University Council meets, record its decision and upload the signed minutes.',
                'action' => $this->button('Record the Council\'s decision', 'council_resolution.html'),
                'short' => 'A case is ready for the University Council.',
                'sms' => true,
            ]),
            default => null,
        };
    }

    private function councilDecided(string $to): ?array
    {
        $verb = match ((string) ($this->c['council_decision'] ?? '')) {
            'increased' => 'increased',
            'decreased' => 'decreased',
            default => 'kept',
        };
        return match ($to) {
            'student' => $this->discreet([
                'heading' => 'The University Council has decided',
                'lead' => 'The University Council has made its decision on this case.',
                'next' => 'The President now issues the final decision. You will be told.',
                'action' => $this->trackButton(),
                'short' => 'There is an update on your case.',
            ]),
            'dc' => $this->discreet([
                'heading' => 'The University Council has decided',
                'lead' => "The University Council {$verb} the penalty the Committee recommended.",
                'details' => $this->staffDetails(withCourse: false) + array_filter([
                    'Council resolution' => trim((string) ($this->c['council_resolution_ref'] ?? '')),
                    'Penalty decided' => trim((string) ($this->c['council_final_penalty'] ?? '')),
                ]),
                'next' => 'The President now issues the final decision. No action is needed from the Committee.',
                'action' => $this->button('Open the case file', 'committee_complaint_details.html'),
                'short' => 'The University Council has decided a case.',
            ]),
            default => null,
        };
    }

    private function decree(string $to): ?array
    {
        return match ($to) {
            'student' => $this->discreet([
                'heading' => 'The final decision has been issued',
                'lead' => 'The President has issued the final decision on this case. The case is now closed.',
                'next' => 'Open your case to read the decision. ' . $this->appealSentence(),
                'action' => $this->trackButton(),
                'authority' => true,
                'short' => 'The final decision on your case has been issued.',
                'sms' => true,
            ]),
            'teacher' => $this->teacherDecision(),
            'dc' => $this->discreet([
                'heading' => 'The final decision has been issued',
                'lead' => 'The President has issued the final decision on this case, endorsing the University Council\'s decision. The case is closed.',
                'details' => $this->staffDetails(withCourse: false) + array_filter(['Final decision' => trim((string) ($this->c['final_penalty'] ?? ''))]),
                'next' => 'No action is needed from the Committee.',
                'action' => $this->button('Open the case file', 'committee_complaint_details.html'),
                'authority' => true,
                'short' => 'A final decision has been issued.',
            ]),
            default => null,
        };
    }

    /**
     * The teacher a disciplinary case names: the decision, how to appeal, and nothing else.
     * No complainant, course, statement or link: they cannot open the case (decided 5 Dec 2026).
     */
    private function teacherDecision(): array
    {
        $penalty = trim((string) ($this->c['final_penalty'] ?? $this->c['council_final_penalty'] ?? ''));
        $penalty = $penalty === '' ? 'See the formal decree letter' : $penalty;
        $ref = trim((string) ($this->c['council_resolution_ref'] ?? ''));
        return [
            'subject' => "Ambo University: final decision on case {$this->ref}",
            'heading' => 'Final decision issued',
            'lead' => 'On ' . self::today() . ", the President of Ambo University issued the final decision on disciplinary case {$this->ref}, which concerns you.",
            'details' => array_filter([
                'Case' => $this->ref,
                'Decision' => $penalty,
                'University Council resolution' => $ref,
            ]),
            'body' => ['The Office of the President will send you the formal decree letter.'],
            'next' => 'To appeal, go in person to the Office of the President within 7 days of this notice. That office records your appeal.',
            'action' => null,
            'authority' => true,
            'discreet' => true,
            'no_sign_in' => true,
            // Lock screens show these, so they name no penalty.
            'short' => 'An official decision concerning you has been issued. Check your email or contact the Office of the President.',
            'sms' => true,
        ];
    }

    private function remanded(string $to): ?array
    {
        $code = (string) ($this->c['remand_reason_code'] ?? '');
        $note = trim((string) ($this->c['remand_reason_text'] ?? ''));
        $reasons = \AmboCMS\Workflow\ComplaintStateMachine::REMAND_REASONS;
        $reason = $code === 'other' || !isset($reasons[$code]) ? $note : $reasons[$code] . ($note !== '' ? ". {$note}" : '');
        return match ($to) {
            'dc' => $this->discreet([
                'heading' => 'A case has been sent back for a new hearing',
                'lead' => 'The President sent this case back to the Disciplinary Committee for a new hearing.',
                'notice' => $reason !== '' ? ['title' => 'The President\'s reason', 'text' => $reason] : null,
                'details' => $this->staffDetails(withCourse: false),
                'next' => $this->deadlineSentence('Set the new hearing date'),
                'action' => $this->button('Open the case file', 'committee_complaint_details.html'),
                'short' => 'A case was sent back for a new hearing.',
                'sms' => true,
            ]),
            'student' => $this->discreet([
                'heading' => 'The case will be heard again',
                'lead' => 'The President has asked the Disciplinary Committee to hear this case again.',
                'next' => 'You will be told the new hearing date.',
                'action' => $this->trackButton(),
                'short' => 'There is an update on your case.',
            ]),
            default => null,
        };
    }

    // ---------------------------------------------------------------- appeals

    private function appealed(string $to): ?array
    {
        $byTeacher = (string) ($this->ctx['actor_role'] ?? '') === 'president';
        if ($this->disciplinary) {
            return match ($to) {
                'teacher' => $byTeacher ? [
                    'subject' => "Ambo University: your appeal on case {$this->ref} is recorded",
                    'heading' => 'Your appeal has been recorded',
                    'lead' => "The Office of the President has recorded your appeal on case {$this->ref}.",
                    'next' => 'You will be told the President\'s decision.',
                    'action' => null,
                    'discreet' => true,
                    'no_sign_in' => true,
                    'short' => 'Your appeal has been recorded by the Office of the President.',
                ] : null,
                'student' => $this->discreet([
                    'heading' => $byTeacher ? 'The decision has been appealed' : 'We received your appeal',
                    'lead' => $byTeacher
                        ? 'The decision on this case has been appealed. The President will decide the appeal.'
                        : 'Your appeal has been received. The President will decide it.',
                    'next' => 'You will be told the President\'s decision.',
                    'action' => $this->trackButton(),
                    'short' => 'There is an update on your case.',
                ]),
                'president' => $byTeacher ? null : $this->discreet([
                    'heading' => 'A new appeal needs your decision',
                    'lead' => 'The decision on a disciplinary case has been appealed to the President.',
                    'notice' => ($g = $this->appealGrounds()) !== '' ? ['title' => 'Grounds for appeal', 'text' => $g] : null,
                    'details' => $this->staffDetails(withCourse: false),
                    'next' => 'Review the appeal and record your decision.',
                    'action' => $this->button('Open the case file', 'complaint_details.html'),
                    'short' => 'A new appeal needs the President\'s decision.',
                    'sms' => true,
                ]),
                default => null,
            };
        }

        return match ($to) {
            'student' => [
                'subject' => "We received your appeal ({$this->ref})",
                'heading' => 'Your appeal has been received',
                'lead' => "Your appeal has been sent to {$this->appealOffice()}, who will decide it.",
                'details' => $this->studentDetails(),
                'next' => "You will be told the {$this->appealShort()}'s decision.",
                'action' => $this->trackButton(),
                'short' => 'Your appeal has been received.',
            ],
            $this->appealAudience() => [
                'subject' => "New appeal to decide: {$this->course} ({$this->ref})",
                'heading' => 'A student has appealed a decision',
                'lead' => "A student has appealed the decision on their complaint about {$this->course}" . $this->inDept() . '.',
                'notice' => ($g = $this->appealGrounds()) !== '' ? ['title' => 'Grounds for appeal', 'text' => $g] : null,
                'details' => $this->staffDetails(),
                'next' => 'Review the appeal and record your decision.',
                'action' => $this->button('Open the case file', 'complaint_details.html'),
                'short' => "A new appeal needs the {$this->appealShort()}'s decision.",
                'sms' => true,
            ],
            default => null,
        };
    }

    private function vpaaDecided(string $to): ?array
    {
        $decision = trim((string) ($this->c['academic_determination'] ?? ''));
        $warning = match ((string) ($this->ctx['warning_status'] ?? '')) {
            'confirmed' => 'The false-complaint warning stands.',
            'overturned' => 'The false-complaint warning has been removed.',
            default => '',
        };
        $by = $this->vpaaHandles ? 'the President' : 'the VPAA';
        return match ($to) {
            'student' => [
                'subject' => "Decision on your appeal {$this->ref}",
                'heading' => 'Your appeal has been decided',
                'lead' => ucfirst($this->appealOffice()) . ' has decided your appeal. This decision is final.' . ($warning !== '' ? " {$warning}" : ''),
                'notice' => $decision !== '' ? ['title' => 'The ' . $this->appealShort() . '\'s decision', 'text' => $decision] : null,
                'details' => $this->studentDetails(),
                'action' => $this->trackButton(),
                'authority' => true,
                'short' => 'Your appeal has been decided.',
                'sms' => true,
            ],
            'handler' => [
                'subject' => "Appeal decided: {$this->course} ({$this->ref})",
                'heading' => 'An appeal has been decided',
                'lead' => ucfirst($by) . " has decided the appeal on the complaint about {$this->course}. The case is closed." . ($warning !== '' ? " {$warning}" : ''),
                'notice' => $decision !== '' ? ['title' => 'The decision', 'text' => $decision] : null,
                'details' => $this->staffDetails(),
                'next' => 'If the decision changes a grade, it has gone to the Registrar.',
                'action' => $this->button('Open the case file', 'complaint_details.html'),
                'authority' => true,
                'short' => "The appeal on {$this->course} has been decided.",
            ],
            'teacher' => $this->teacherWasInvolved() ? [
                'subject' => "Appeal decided: {$this->course} ({$this->ref})",
                'heading' => 'An appeal has been decided',
                'lead' => ucfirst($by) . " has decided the appeal on the complaint about {$this->course}. The case is closed.",
                'notice' => $decision !== '' ? ['title' => 'The decision', 'text' => $decision] : null,
                'details' => $this->teacherDetails(),
                'action' => $this->button('Open the case', 'complaint_details.html'),
                'authority' => true,
                'short' => "The appeal on {$this->course} has been decided.",
            ] : null,
            default => null,
        };
    }

    // ---------------------------------------------------------------- reminders

    private function overdue(string $to): ?array
    {
        $due = StatusText::deadline((string) ($this->c['sla_due_at'] ?? ''));
        $when = $due !== null ? " It was due on {$due}." : '';
        $status = (string) ($this->c['status'] ?? '');
        $teacherStage = in_array($status, ['assigned', 'in_progress'], true);
        if ($this->disciplinary && in_array($to, ['teacher', 'handler'], true)) {
            return null;
        }
        $msg = match ($to) {
            'teacher' => $teacherStage ? [
                'subject' => "Overdue: your response on {$this->course} ({$this->ref})",
                'heading' => 'Your response is overdue',
                'lead' => "The complaint about {$this->course} is still waiting for your response.{$when}",
                'details' => $this->teacherDetails(),
                'next' => 'Please respond as soon as possible. The Head of Department has also been told.',
                'action' => $this->button('Respond to the complaint', 'teacher_respond.html'),
                'short' => "Your response on {$this->course} is overdue.",
                'sms' => true,
            ] : null,
            'handler' => [
                'subject' => "Overdue: {$this->course} ({$this->ref})",
                'heading' => 'A case is overdue',
                'lead' => ($teacherStage
                    ? "The teacher has not yet responded to the complaint about {$this->course}."
                    : "The complaint about {$this->course} is waiting for your action.") . $when,
                'details' => $this->staffDetails(),
                'next' => $teacherStage ? 'Follow up with the teacher concerned.' : 'Please act on it as soon as possible.',
                'action' => $this->button('Open the case file', 'complaint_details.html'),
                'short' => "A case is overdue: {$this->course}.",
                'sms' => true,
            ],
            'dc' => $this->discreet([
                'heading' => 'A case is overdue',
                'lead' => 'A case with the Disciplinary Committee is waiting for its next step.' . $when,
                'details' => $this->staffDetails(withCourse: false),
                'next' => 'Please act on it as soon as possible.',
                'action' => $this->button('Open the case file', 'committee_complaint_details.html'),
                'short' => 'A Disciplinary Committee case is overdue.',
                'sms' => true,
            ]),
            'vpaa', 'president' => $this->discreet([
                'heading' => 'A case is overdue',
                'lead' => 'A case is waiting for action by the ' . ($to === 'vpaa' ? 'Office of the VPAA' : 'Office of the President') . '.' . $when,
                'details' => $this->staffDetails(withCourse: !$this->disciplinary),
                'next' => 'Please act on it as soon as possible.',
                'action' => $this->button('Open the case file', 'complaint_details.html'),
                'short' => 'A case with your office is overdue.',
                'sms' => true,
            ]),
            default => null,
        };
        return $msg;
    }

    // ---------------------------------------------------------------- helpers

    /**
     * Mark a message as discreet: a subject that says only "update on case …".
     *
     * @param array<string, mixed> $msg
     * @return array<string, mixed>
     */
    private function discreet(array $msg): array
    {
        $msg['subject'] = "Ambo University: update on case {$this->ref}";
        $msg['discreet'] = true;
        return $msg;
    }

    private function genderNotice(string $lead): ?array
    {
        if (empty($this->c['is_gender_related']) || in_array($this->c['is_gender_related'], ['false', 'f', '0', 0], true)) {
            return null;
        }
        return $this->discreet([
            'heading' => 'A gender-related case is open to you',
            'lead' => $lead,
            'details' => $this->staffDetails(withCourse: false),
            'next' => 'You can read the case file. The Disciplinary Committee decides the case.',
            'action' => $this->button('Read the case file', 'complaint_details.html'),
            'short' => 'A gender-related case is open to the Gender Directorate.',
        ]);
    }

    /** @return array<string, string> */
    private function studentDetails(): array
    {
        return array_filter([
            'Case reference' => $this->ref,
            'Course' => $this->course === 'your course' ? '' : $this->course,
            'Status' => StatusText::status((string) ($this->c['status'] ?? 'pending'), 'student'),
        ]);
    }

    /** @return array<string, string> */
    private function teacherDetails(): array
    {
        return array_filter([
            'Case reference' => $this->ref,
            'Course' => $this->course === 'your course' ? '' : $this->course,
            'Student' => $this->isSealed() ? '🔒 Sealed identity (verified enrolled student)' : '',
            'Respond by' => in_array((string) ($this->c['status'] ?? ''), ['assigned', 'in_progress'], true)
                ? (string) StatusText::deadline((string) ($this->c['sla_due_at'] ?? '')) : '',
        ]);
    }

    /** @return array<string, string> */
    private function staffDetails(bool $withCourse = true): array
    {
        return array_filter([
            'Case reference' => $this->ref,
            'Department' => $this->dept,
            'Course' => $withCourse && $this->course !== 'your course' ? $this->course : '',
            'Status' => StatusText::status((string) ($this->c['status'] ?? 'pending'), 'staff'),
            'Due' => (string) StatusText::deadline((string) ($this->c['sla_due_at'] ?? '')),
        ]);
    }

    private function deadlineSentence(string $what, string $after = ''): string
    {
        $due = StatusText::deadline((string) ($this->c['sla_due_at'] ?? ''));
        return $what . ($due !== null ? " by {$due}" : '') . $after . '.';
    }

    private function appealSentence(): string
    {
        $to = $this->disciplinary ? 'the President' : $this->appealOffice();
        $by = StatusText::deadline((string) ($this->c['appeal_deadline_at'] ?? ''));
        return $by !== null
            ? "If you disagree, you can appeal to {$to} until {$by}. Open your case and choose Appeal."
            : "If you disagree, you can appeal to {$to} within 7 days. Open your case and choose Appeal.";
    }

    /** @return array{label: string, url: string} */
    private function trackButton(): array
    {
        return ['label' => 'Follow your case', 'url' => "{$this->appUrl}/track_complaint.html?id=" . rawurlencode($this->ref)];
    }

    /** @return array{label: string, url: string} */
    private function button(string $label, string $page): array
    {
        $url = "{$this->appUrl}/{$page}" . (str_contains($page, '?') ? '' : '?id=' . rawurlencode($this->ref));
        return ['label' => $label, 'url' => $url];
    }

    /** Who decides an academic appeal on this complaint (see the class comment). */
    private function appealAudience(): string
    {
        return $this->vpaaHandles ? 'president' : 'vpaa';
    }

    private function appealOffice(): string
    {
        return $this->vpaaHandles ? 'the President' : 'the Vice President for Academic Affairs (VPAA)';
    }

    private function appealShort(): string
    {
        return $this->vpaaHandles ? 'President' : 'VPAA';
    }

    private function appealGrounds(): string
    {
        $r = trim((string) ($this->c['admin_remark'] ?? ''));
        $at = strpos($r, 'Grounds:');
        return str_starts_with($r, '7-Day Appeal Filed') && $at !== false ? trim(trim(substr($r, $at + 8)), '"') : '';
    }

    private function inDept(): string
    {
        return $this->dept !== '' ? " in {$this->dept}" : '';
    }

    private function ofDept(): string
    {
        return $this->dept !== '' ? " of {$this->dept}" : '';
    }

    /** The note a person wrote, without the prefix the workflow adds to admin_remark. */
    private function remark(string $prefix): string
    {
        $r = trim((string) ($this->c['admin_remark'] ?? ''));
        if ($r === '' || !str_starts_with($r, $prefix)) {
            return '';
        }
        return trim(trim(substr($r, strlen($prefix))), '"');
    }

    private function blindReview(): bool
    {
        return str_contains((string) ($this->c['admin_remark'] ?? ''), 'Blind Review');
    }

    private function isSealed(): bool
    {
        $sealed = $this->c['is_identity_sealed'] ?? false;
        return ($sealed !== false && !in_array($sealed, ['false', 'f', '0', 0, null, ''], true))
            || ($this->c['severity'] ?? '') === 'serious';
    }

    private function teacherAnswered(): bool
    {
        return trim((string) ($this->c['teacher_reply'] ?? '')) !== '';
    }

    private function teacherWasInvolved(): bool
    {
        // teacher_was_sent: the case history shows it was sent to them (the dispatcher checks).
        return $this->teacherAnswered() || !empty($this->ctx['teacher_was_sent']);
    }

    private static function day(string $ymd): string
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd);
        return $d === false ? '' : $d->format('l j F Y');
    }

    private static function today(): string
    {
        return (new DateTimeImmutable('now', new \DateTimeZone('Africa/Addis_Ababa')))->format('j F Y');
    }
}
