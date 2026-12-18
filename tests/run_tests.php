<?php

declare(strict_types=1);

/**
 * Automated PHP test suite for Ambo University CMS backend services.
 * Run: `php tests/run_tests.php`
 */

require_once dirname(__DIR__) . '/src/autoload.php';

use AmboCMS\Http\HttpClientInterface;
use AmboCMS\Notifications\EmailChannel;
use AmboCMS\Notifications\NotificationDispatcher;
use AmboCMS\Notifications\NotificationMessages;
use AmboCMS\Notifications\NotificationRenderer;
use AmboCMS\Notifications\TelegramChannel;
use AmboCMS\Security\AuditLogger;
use AmboCMS\Storage\SupabaseStorageClient;
use AmboCMS\Security\AccessPolicy;
use AmboCMS\Workflow\ComplaintRepository;
use AmboCMS\Workflow\ComplaintStateMachine;

final class MockHttpClient implements HttpClientInterface
{
    /** @var array<int, array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    public array $requests = [];

    /** @var callable|null */
    private $responder;

    public function __construct(?callable $responder = null)
    {
        $this->responder = $responder;
    }

    public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 6): array
    {
        $this->requests[] = [
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'body' => $body,
        ];

        if ($this->responder !== null) {
            return ($this->responder)($method, $url, $headers, $body);
        }

        return ['status' => 200, 'body' => '{"ok":true}', 'error' => null];
    }
}

function assertTrue(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
}

function assertSame(mixed $expected, mixed $actual, string $msg): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$msg} (expected " . var_export($expected, true) . ", got " . var_export($actual, true) . ")\n");
        exit(1);
    }
}

// 0. Renamed keys (5 Dec 2026): old role names still map in, never come out.
assertSame('hod', AmboCMS\Security\AuthMiddleware::normalizeRole('admin'), 'Legacy role admin is read as hod');
assertSame('dc', AmboCMS\Security\AuthMiddleware::normalizeRole('Committee'), 'Legacy role committee is read as dc');
assertSame('teacher', AmboCMS\Security\AuthMiddleware::normalizeRole('teacher'), 'Other roles pass through');
assertTrue(!in_array('admin', AmboCMS\Security\AuthMiddleware::VALID_ROLES, true), 'admin is no longer a stored role');
assertSame('disciplinary', ComplaintStateMachine::TRACK_DISCIPLINARY, 'Disciplinary track key');
// An audit entry written under the old role name must still verify: the migration never rewrites it.
$legacyHash = AuditLogger::computeEntryHash(AuditLogger::GENESIS_HASH, 'CMP-900', 'admin', 'Assigned', 'Old entry', '2026-11-01T10:00:00Z');
assertTrue(AuditLogger::verifyChain([['prev_hash' => AuditLogger::GENESIS_HASH, 'entry_hash' => $legacyHash, 'complaint_id' => 'CMP-900',
    'actor_role' => 'admin', 'title' => 'Assigned', 'description' => 'Old entry', 'created_at' => '2026-11-01T10:00:00Z']]), 'Old audit entries still verify after the rename');
$legacyView = ComplaintStateMachine::buildPublicTrackingView(['id' => 'CMP-900', 'track' => 'academic', 'status' => 'assigned'],
    [['title' => 'Assigned', 'actor_role' => 'admin', 'created_at' => '2026-11-01', 'entry_hash' => $legacyHash]]);
assertSame('hod', $legacyView['timeline'][0]['actor_role'], 'Tracker shows the new role name for old entries');

// 1. State Machine Transitions & Role Guards
assertSame('assigned', ComplaintStateMachine::resolveTargetStatus('assign_teacher', 'hod', 'pending', 'academic'), 'HoD assigns pending academic case');
assertSame('needs_confirmation', ComplaintStateMachine::resolveTargetStatus('teacher_respond', 'teacher', 'assigned', 'academic', 'needs_confirmation'), 'Teacher submits response for HoD review');
assertSame('resolved', ComplaintStateMachine::resolveTargetStatus('endorse_grade', 'hod', 'needs_confirmation', 'academic'), 'HoD endorses teacher resolution');
$panelRemoved = false;
try { ComplaintStateMachine::resolveTargetStatus('convene_remark_panel', 'hod', 'pending', 'academic'); } catch (DomainException $e) { $panelRemoved = $e->getCode() === 400; }
assertTrue($panelRemoved, 'convene_remark_panel action has been removed');
$panelStatusBlocked = false;
try { ComplaintStateMachine::resolveTargetStatus('teacher_respond', 'teacher', 'assigned', 'academic', 'remark_panel'); } catch (DomainException $e) { $panelStatusBlocked = $e->getCode() === 422; }
assertTrue($panelStatusBlocked, 'remark_panel teacher response status is rejected');
assertSame('academic_appeal', ComplaintStateMachine::resolveTargetStatus('file_appeal', 'student', 'resolved', 'academic'), 'Student files 7-day academic appeal');
assertSame('president_review', ComplaintStateMachine::resolveTargetStatus('file_appeal', 'student', 'resolved', 'disciplinary'), 'Student files 7-day misconduct appeal');
assertSame('dc_intake', ComplaintStateMachine::resolveTargetStatus('refer_to_dc', 'hod', 'assigned', 'academic'), 'HoD refers an academic case to Disciplinary Committee');
assertSame('pending', ComplaintStateMachine::resolveTargetStatus('return_to_hod', 'dc', 'dc_intake', 'disciplinary'), 'Disciplinary Committee returns an academic matter to the HoD');
assertSame('dc_hearing', ComplaintStateMachine::resolveTargetStatus('schedule_hearing', 'dc', 'dc_intake', 'disciplinary'), 'Disciplinary Committee schedules a hearing');
$genderBlocked = false;
try { ComplaintStateMachine::resolveTargetStatus('schedule_hearing', 'gender', 'dc_intake', 'disciplinary'); } catch (DomainException $e) { $genderBlocked = $e->getCode() === 403; }
assertTrue($genderBlocked, 'Gender Directorate is read-only: it cannot act on cases');
assertSame('sanction_recommended', ComplaintStateMachine::resolveTargetStatus('submit_dc_recommendation', 'dc', 'joint_docket', 'disciplinary'), 'Disciplinary Committee recommends sanction');
$early = false;
try { ComplaintStateMachine::resolveTargetStatus('remand_dc', 'president', 'sanction_recommended', 'disciplinary'); } catch (DomainException $e) { $early = $e->getCode() === 422; }
assertTrue($early, 'The President cannot send a case back before the Council has decided');
// The University Council decides on Disciplinary Committee's penalty; the Committee records the
// Council's resolution from its signed minutes and forwards it to the President.
assertSame('council_decided', ComplaintStateMachine::resolveTargetStatus('record_council_resolution', 'dc', 'sanction_recommended', 'disciplinary'), 'Disciplinary Committee records the Council resolution');
assertSame('resolved', ComplaintStateMachine::resolveTargetStatus('promulgate_decree', 'president', 'council_decided', 'disciplinary'), 'President endorses the Council decision in a decree');
assertSame('dc_hearing', ComplaintStateMachine::resolveTargetStatus('remand_dc', 'president', 'council_decided', 'disciplinary'), 'President can still remand after the Council decided');
$noCouncil = false;
try { ComplaintStateMachine::resolveTargetStatus('promulgate_decree', 'president', 'sanction_recommended', 'disciplinary'); } catch (DomainException $e) { $noCouncil = $e->getCode() === 422; }
assertTrue($noCouncil, 'No decree before the University Council has decided');
foreach (['president', 'hod', 'teacher', 'student', 'gender', 'vpaa'] as $r) {
    $blocked = false;
    try { ComplaintStateMachine::resolveTargetStatus('record_council_resolution', $r, 'sanction_recommended', 'disciplinary'); } catch (DomainException $e) { $blocked = $e->getCode() === 403; }
    assertTrue($blocked, "Role {$r} cannot record a Council resolution");
}
$stages = ComplaintStateMachine::buildTrackingStages('disciplinary', 'council_decided');
assertSame('council', $stages[3]['key'], 'Tracker shows a Council Decision step before the decree');
assertSame('current', $stages[3]['state'], 'Council Decision is the current step once recorded');
assertSame('pending', $stages[4]['state'], 'Decree is still pending after the Council decided');

// Council resolution validation
$recCase = ['dc_recommended_penalty' => 'Formal Written Warning'];
$minutes = '3f2b6c1e-8d4a-4f7b-9c2e-1a5d7e9b0c11';
$kept = AmboCMS\Workflow\CouncilResolution::validate(['council_meeting_date' => '2026-12-03', 'council_resolution_ref' => 'UC/23/2026',
    'council_decision' => 'kept', 'council_final_penalty' => 'something typed', 'council_minutes_attachment_id' => $minutes], $recCase, '2026-12-05');
assertSame('Formal Written Warning', $kept['final_penalty'], 'Kept means exactly Disciplinary Committee\'s penalty, whatever was typed');
$up = AmboCMS\Workflow\CouncilResolution::validate(['council_meeting_date' => '2026-12-03', 'council_resolution_ref' => 'UC/23/2026',
    'council_decision' => 'increased', 'council_final_penalty' => '1-Year Suspension', 'council_reason' => 'Repeat offence', 'council_minutes_attachment_id' => $minutes], $recCase, '2026-12-05');
assertSame('1-Year Suspension', $up['final_penalty'], 'Increased penalty is recorded');
$badCouncil = [
    'future meeting date' => ['council_meeting_date' => '2026-12-09', 'council_decision' => 'kept'],
    'bad date' => ['council_meeting_date' => '03/12/2026', 'council_decision' => 'kept'],
    'no resolution number' => ['council_resolution_ref' => '', 'council_decision' => 'kept'],
    'unknown decision' => ['council_decision' => 'rejected'],
    'changed without reason' => ['council_decision' => 'decreased', 'council_final_penalty' => 'Oral Warning', 'council_reason' => ''],
    'changed to the same penalty' => ['council_decision' => 'increased', 'council_final_penalty' => 'formal written warning', 'council_reason' => 'x'],
    'no minutes' => ['council_decision' => 'kept', 'council_minutes_attachment_id' => ''],
];
foreach ($badCouncil as $why => $override) {
    $input = $override + ['council_meeting_date' => '2026-12-03', 'council_resolution_ref' => 'UC/23/2026', 'council_minutes_attachment_id' => $minutes];
    $rejected = false;
    try { AmboCMS\Workflow\CouncilResolution::validate($input, $recCase, '2026-12-05'); } catch (DomainException $e) { $rejected = $e->getCode() === 422; }
    assertTrue($rejected, "Council resolution rejected: {$why}");
}
$rejected = false;
try { AmboCMS\Workflow\CouncilResolution::validate(['council_decision' => 'kept'], [], '2026-12-05'); } catch (DomainException $e) { $rejected = true; }
assertTrue($rejected, 'No Council resolution without an Disciplinary Committee recommendation');

// The teacher is told the final decision, and nothing about the complainant or the case.
$decisionMsg = NotificationRenderer::render(NotificationMessages::build('promulgate_decree', 'teacher', [
    'id' => 'CMP-202', 'track' => 'disciplinary', 'student_name' => 'Seladin Bergecho', 'student_id' => 'ugr/14298/16',
    'course' => 'CS-401', 'message' => 'Private statement', 'final_penalty' => '1-Year Suspension', 'council_resolution_ref' => 'UC/23/2026',
]), 'CMP-202');
$allText = implode(' ', [$decisionMsg['subject'], $decisionMsg['telegram_html'], $decisionMsg['email_html']]);
assertTrue(str_contains($decisionMsg['email_html'], '1-Year Suspension') && str_contains($decisionMsg['email_text'], '1-Year Suspension'), 'Teacher is told the final penalty by email');
assertTrue(!str_contains($decisionMsg['telegram_html'], 'Suspension'), 'Telegram (shown on a lock screen) names no penalty');
foreach (['Seladin', 'ugr/14298/16', 'CS-401', 'Private statement', 'track_complaint', 'complaint_details'] as $leak) {
    assertTrue(!str_contains($allText, $leak), "Teacher's decision notice does not reveal: {$leak}");
}
assertSame(false, $decisionMsg['track_button'], 'No tracker button: the teacher cannot open a disciplinary case');

// Withdrawal: academic only, by the student, before the case closes.
assertSame('withdrawn', ComplaintStateMachine::resolveTargetStatus('withdraw', 'student', 'pending', 'academic'), 'Student withdraws a pending academic complaint');
assertSame('withdrawn', ComplaintStateMachine::resolveTargetStatus('withdraw', 'student', 'needs_confirmation', 'academic'), 'Student withdraws before HoD confirms');
$wBlocked = false;
try { ComplaintStateMachine::resolveTargetStatus('withdraw', 'student', 'dc_intake', 'disciplinary'); } catch (DomainException $e) { $wBlocked = true; }
assertTrue($wBlocked, 'A disciplinary complaint can never be withdrawn');
$wBlocked = false;
try { ComplaintStateMachine::resolveTargetStatus('withdraw', 'student', 'pending', 'disciplinary'); } catch (DomainException $e) { $wBlocked = $e->getCode() === 422; }
assertTrue($wBlocked, 'Withdraw is refused on the misconduct track even from a shared status');
$wBlocked = false;
try { ComplaintStateMachine::resolveTargetStatus('withdraw', 'student', 'resolved', 'academic'); } catch (DomainException $e) { $wBlocked = true; }
assertTrue($wBlocked, 'A closed complaint cannot be withdrawn');
$wBlocked = false;
try { ComplaintStateMachine::resolveTargetStatus('withdraw', 'hod', 'pending', 'academic'); } catch (DomainException $e) { $wBlocked = $e->getCode() === 403; }
assertTrue($wBlocked, 'Only the student can withdraw');
assertSame(null, ComplaintStateMachine::computeSlaDueAt('academic', 'withdrawn'), 'A withdrawn complaint has no SLA clock');

// A complaint flagged as possibly false has a way out: Disciplinary Committee hears it or declines it.
assertSame('dc_hearing', ComplaintStateMachine::resolveTargetStatus('schedule_hearing', 'dc', 'flagged_investigation', 'academic'), 'Disciplinary Committee hears a flagged complaint');
assertSame('declined', ComplaintStateMachine::resolveTargetStatus('decline_complaint', 'dc', 'flagged_investigation', 'academic'), 'Disciplinary Committee declines a flagged complaint');

// 6 Dec 2026: false complaints, declines during review, step-aside, teacher appeals via the President's office
assertSame('declined', ComplaintStateMachine::resolveTargetStatus('mark_false_complaint', 'hod', 'in_progress', 'academic'), 'HoD can mark a complaint false during active review');
assertSame('declined', ComplaintStateMachine::resolveTargetStatus('decline_complaint', 'hod', 'needs_confirmation', 'academic'), 'HoD can decline during active review');
assertSame('assigned', ComplaintStateMachine::resolveTargetStatus('assign_teacher', 'vpaa', 'pending', 'academic'), 'The VPAA can take the HoD\'s triage actions (on a complaint naming the HoD)');

// --- The VPAA and the President are separate offices (6 Dec 2026) --------------
// An ordinary academic appeal is the VPAA's; the President does not reach down for it.
assertSame('resolved', ComplaintStateMachine::resolveTargetStatus('vpaa_determination', 'vpaa', 'academic_appeal', 'academic', null, 'hod'), 'The VPAA decides an ordinary academic appeal');
$wrongOffice = false;
try { ComplaintStateMachine::resolveTargetStatus('vpaa_determination', 'president', 'academic_appeal', 'academic', null, 'hod'); } catch (DomainException $e) { $wrongOffice = $e->getCode() === 403; }
assertTrue($wrongOffice, 'The President does not decide an ordinary academic appeal');

// Where the VPAA handled the complaint itself, the appeal against it goes up to the President.
assertSame('resolved', ComplaintStateMachine::resolveTargetStatus('vpaa_determination', 'president', 'academic_appeal', 'academic', null, 'vpaa'), 'The President decides the appeal on a complaint the VPAA handled');
$selfReview = false;
try { ComplaintStateMachine::resolveTargetStatus('vpaa_determination', 'vpaa', 'academic_appeal', 'academic', null, 'vpaa'); } catch (DomainException $e) { $selfReview = $e->getCode() === 403; }
assertTrue($selfReview, 'The VPAA cannot hear the appeal against their own determination');

// The President keeps the disciplinary end, and the VPAA cannot reach into it.
foreach (['promulgate_decree', 'remand_dc'] as $presidentOnly) {
    $blockedVpaa = false;
    try { ComplaintStateMachine::resolveTargetStatus($presidentOnly, 'vpaa', 'council_decided', 'disciplinary'); } catch (DomainException $e) { $blockedVpaa = $e->getCode() === 403; }
    assertTrue($blockedVpaa, "The VPAA cannot {$presidentOnly}");
}
$presAppealBlocked = false;
try { ComplaintStateMachine::resolveTargetStatus('file_appeal', 'president', 'resolved', 'disciplinary'); } catch (DomainException $e) { $presAppealBlocked = $e->getCode() === 403; }
assertTrue($presAppealBlocked, 'The President no longer enters in-person appeals for teachers');
assertSame('president_review', ComplaintStateMachine::resolveTargetStatus('file_appeal', 'teacher', 'resolved', 'disciplinary'), 'The teacher appeals a decided disciplinary case directly in the system');
$teacherAppealMsg = NotificationMessages::build('file_appeal', 'president', ['track' => 'disciplinary', 'id' => 'CMP-202', 'admin_remark' => '7-Day Appeal Filed to University President. Grounds: "Witnesses were not called."'], ['actor_role' => 'teacher']);
assertTrue($teacherAppealMsg !== null && str_contains($teacherAppealMsg['lead'] ?? '', 'teacher concerned'), 'President is notified when a teacher appeals a disciplinary decree');
assertTrue(!str_contains($decisionMsg['email_html'], 'in person'), 'Teacher final decision notice no longer tells them to appeal in person');
$gone = false;
try { ComplaintStateMachine::resolveTargetStatus('flag_investigation', 'hod', 'pending', 'academic'); } catch (DomainException $e) { $gone = $e->getCode() === 400; }
assertTrue($gone, 'The old "flag as suspected false" action is replaced by "false complaint"');
$blocked = false;
try { ComplaintStateMachine::resolveTargetStatus('mark_false_complaint', 'teacher', 'assigned', 'academic'); } catch (DomainException $e) { $blocked = $e->getCode() === 403; }
assertTrue($blocked, 'A teacher cannot mark a complaint as false');

$unauthorizedCaught = false;
try {
    ComplaintStateMachine::resolveTargetStatus('promulgate_decree', 'hod', 'sanction_recommended', 'disciplinary');
} catch (\DomainException $e) {
    $unauthorizedCaught = ($e->getCode() === 403);
}
assertTrue($unauthorizedCaught, 'HoD must be blocked from promulgating Presidential Decree');

// 2. Server-Side Sealed Identity Redaction
$sealedComplaint = [
    'id' => 'CMP-102',
    'student_uuid' => '00000000-0000-4000-8000-000000000001',
    'student_name' => 'Seladin Bergecho',
    'student_id' => 'ugr/14298/16',
    'is_identity_sealed' => true,
    'severity' => 'normal',
    'track' => 'academic',
    'status' => 'assigned',
];
$teacherView = ComplaintStateMachine::redactForRole($sealedComplaint, 'teacher');
assertSame('Verified Enrolled Student (Sealed)', $teacherView['student_name'], 'Teacher cannot see sealed student name');
assertSame('Hidden (sealed identity)', $teacherView['student_id'], 'Teacher cannot see sealed student ID');

// Random case references (decided 6 Dec 2026: no PIN; the reference is the key)
$refs = [];
for ($i = 0; $i < 500; $i++) {
    $r = ComplaintStateMachine::newReference();
    assertTrue(ComplaintStateMachine::isRandomReference($r), "New reference {$r} has the AMB-XXXX-XXXX shape");
    $refs[$r] = true;
}
assertSame(500, count($refs), '500 new references are all different');
assertTrue(!preg_match('/[ILOU]/', implode('', array_map(static fn ($r) => substr($r, 4), array_keys($refs)))), 'References never use I, L, O or U');
assertSame('AMB-7K3Q-X9PD', ComplaintStateMachine::normalizeReference(' amb 7k3q x9pd '), 'Typed reference is tidied: case and spaces');
assertSame('AMB-7K30-X91D', ComplaintStateMachine::normalizeReference('AMB7K3OX9LD'), 'O is read as 0 and L as 1');
assertSame('CMP-101', ComplaintStateMachine::normalizeReference('cmp-101'), 'Old references are left in their own format');
assertTrue(!ComplaintStateMachine::isRandomReference('CMP-101'), 'An old reference is not a random one (needs a login to track)');

$hodView = ComplaintStateMachine::redactForRole($sealedComplaint, 'hod');
assertSame('Seladin Bergecho', $hodView['student_name'], 'HoD retains complainant verification identity');

// 3. SHA-256 Tamper-Evident Audit Chain
$t1 = '2026-10-12T09:30:00Z';
$h1 = AuditLogger::computeEntryHash(AuditLogger::GENESIS_HASH, 'CMP-101', 'student', 'Submitted', 'Filed complaint', $t1);
$t2 = '2026-10-12T10:00:00Z';
$h2 = AuditLogger::computeEntryHash($h1, 'CMP-101', 'hod', 'Assigned', 'Assigned to Mr. Eyuel', $t2);

$validChain = [
    ['complaint_id' => 'CMP-101', 'actor_role' => 'student', 'title' => 'Submitted', 'description' => 'Filed complaint', 'created_at' => $t1, 'prev_hash' => AuditLogger::GENESIS_HASH, 'entry_hash' => $h1],
    ['complaint_id' => 'CMP-101', 'actor_role' => 'hod', 'title' => 'Assigned', 'description' => 'Assigned to Mr. Eyuel', 'created_at' => $t2, 'prev_hash' => $h1, 'entry_hash' => $h2],
];
assertTrue(AuditLogger::verifyChain($validChain), 'Valid SHA-256 hash chain passes verification');

$tampered = $validChain;
$tampered[0]['description'] = 'Tampered text';
assertTrue(!AuditLogger::verifyChain($tampered), 'Tampered timeline description fails hash chain verification');

// 4. Tracking Stages & Public View Sanitization
$publicTrack = ComplaintStateMachine::buildPublicTrackingView($sealedComplaint, $validChain);
assertTrue(!isset($publicTrack['notifications']), 'Public tracking view leaves out who was notified and how');
assertSame(4, count($publicTrack['stages']), 'Tracking view returns 4 ordered stages');
assertSame('current', $publicTrack['stages'][1]['state'], 'Assigned academic complaint highlights stage 2');
assertTrue(!isset($publicTrack['student_name']), 'Public tracking view omits student PII');

// 5. Notification Redaction
$teacherContent = NotificationRenderer::render(NotificationMessages::build('assign_teacher', 'teacher', $sealedComplaint), (string) $sealedComplaint['id']);
assertTrue(!str_contains($teacherContent['telegram_html'], 'Seladin'), 'Teacher Telegram alert never includes sealed student name');
assertTrue(!str_contains($teacherContent['email_html'], 'ugr/14298/16'), 'Teacher Email alert never includes sealed student ID');

$misconductCase = ['id' => 'CMP-108', 'track' => 'disciplinary', 'status' => 'joint_docket', 'is_identity_sealed' => true, 'severity' => 'serious'];
$miscContent = NotificationRenderer::render(NotificationMessages::build('created', 'dc', $misconductCase + ['dc_recommended_penalty' => 'Dismissal']), 'CMP-108');
assertTrue(str_contains($miscContent['telegram_html'], 'A new report needs the Disciplinary Committee'), 'Disciplinary Telegram uses discreet lock-screen wording');
assertSame('Ambo University: update on case CMP-108', $miscContent['subject'], 'Disciplinary email subject says only that there is an update');

// 6. Mocked Channel Dispatchers (Telegram, Brevo Email, Supabase Storage)
putenv('TELEGRAM_BOT_TOKEN=test-tg-token');
putenv('BREVO_API_KEY=test-brevo-key');
putenv('MAIL_FROM_EMAIL=cms@ambou.edu.et');
putenv('SUPABASE_URL=https://demo.supabase.co');
putenv('SUPABASE_SERVICE_ROLE_KEY=test-service-key');

$mockHttp = new MockHttpClient(static function (string $method, string $url): array {
    if (str_contains($url, 'api.telegram.org')) {
        return ['status' => 200, 'body' => '{"ok":true,"result":{"message_id":99}}', 'error' => null];
    }
    if (str_contains($url, 'api.brevo.com')) {
        return ['status' => 201, 'body' => '{"messageId":"<brevo-1>"}', 'error' => null];
    }
    if (str_contains($url, '/storage/v1/object/upload/sign/')) {
        return ['status' => 200, 'body' => '{"url":"/object/upload/sign/complaint-evidence/CMP-101/test.pdf?token=abc"}', 'error' => null];
    }
    return ['status' => 200, 'body' => '{}', 'error' => null];
});

$tg = new TelegramChannel($mockHttp, null);
$tgRes = $tg->handleUpdate(['message' => ['chat' => ['id' => '12345'], 'text' => '/start']]);
assertTrue($tgRes['handled'], 'Telegram /start command handled');
assertSame('https://api.telegram.org/bottest-tg-token/sendMessage', $mockHttp->requests[0]['url'], 'Telegram API URL formatted properly');

$mail = new EmailChannel($mockHttp);
$mailRes = $mail->send('abebe.k@student.ambo.edu.et', 'Abebe', 'Test Subject', '<p>Hello</p>');
assertSame('sent', $mailRes['status'], 'Brevo Email HTTP dispatch succeeded');

$storage = new SupabaseStorageClient($mockHttp);
$signed = $storage->createSignedUploadUrl('CMP-101', 'exam script.pdf');
assertTrue(str_contains($signed['signed_url'], 'https://demo.supabase.co/storage/v1/object/upload/sign/'), 'Supabase signed upload URL constructed');

// 7. Access control: one rule for every endpoint (AccessPolicy)

$student   = ['id' => 'u-stu-1', 'role' => 'student', 'name' => 'Abebe Kebede', 'institutional_id' => 'ugr/12345/16'];
$student2  = ['id' => 'u-stu-2', 'role' => 'student', 'name' => 'Hana Tesfaye', 'institutional_id' => 'ugr/99999/16'];
$noIdUser  = ['id' => 'u-stu-3', 'role' => 'student', 'name' => 'No ID', 'institutional_id' => null];
$teacher   = ['id' => 'u-tch-1', 'role' => 'teacher', 'name' => 'Mr. Eyuel', 'institutional_id' => null];
$teacher2  = ['id' => 'u-tch-2', 'role' => 'teacher', 'name' => 'Mr. Bekele', 'institutional_id' => null];
$gender    = ['id' => 'u-gen-1', 'role' => 'gender', 'name' => 'Sister Aster', 'institutional_id' => null];
$committee = ['id' => 'u-asd-1', 'role' => 'dc', 'name' => 'Dr. Daniel', 'institutional_id' => null];
$hod       = ['id' => 'u-hod-1', 'role' => 'hod', 'name' => 'Dr. Gemechu', 'institutional_id' => null];
$unknown   = ['id' => 'u-x', 'role' => 'auditor', 'name' => 'X', 'institutional_id' => null];

$academic = ['id' => 'CMP-201', 'track' => 'academic', 'severity' => 'normal', 'status' => 'assigned',
    'student_uuid' => 'u-stu-1', 'student_id' => 'ugr/12345/16', 'assigned_teacher_uuid' => 'u-tch-1', 'assigned_teacher' => 'Mr. Eyuel'];
// A misconduct case that still names the accused teacher (the dangerous case).
$misconduct = ['id' => 'CMP-202', 'track' => 'disciplinary', 'severity' => 'serious', 'status' => 'pending',
    'student_uuid' => 'u-stu-1', 'student_id' => 'ugr/12345/16', 'assigned_teacher_uuid' => 'u-tch-1', 'assigned_teacher' => 'Mr. Eyuel'];
$noStudentId = ['id' => 'CMP-203', 'track' => 'academic', 'severity' => 'normal', 'status' => 'pending',
    'student_uuid' => null, 'student_id' => null, 'assigned_teacher_uuid' => null, 'assigned_teacher' => null];

assertTrue(AccessPolicy::canView($student, $academic), 'Student sees own complaint');
assertTrue(!AccessPolicy::canView($student2, $academic), 'Student cannot read another student\'s complaint');
assertTrue(!AccessPolicy::canView($noIdUser, $noStudentId), 'Empty IDs never match each other (null === null is not ownership)');
assertTrue(AccessPolicy::canView($teacher, $academic), 'Teacher sees academic complaint about own course');
assertTrue(!AccessPolicy::canView($teacher2, $academic), 'Other teacher cannot read it');
assertTrue(!AccessPolicy::canView($teacher, $misconduct), 'Accused teacher can NEVER see a disciplinary case, even one naming them');
assertTrue(!AccessPolicy::canView($gender, $academic), 'Gender Directorate never sees academic cases');
assertTrue(AccessPolicy::canView($committee, $misconduct) && !AccessPolicy::canView($committee, $academic), 'Disciplinary Committee scoped to disciplinary cases');
assertTrue(AccessPolicy::canView($hod, $academic), 'Head of Department sees academic cases');
assertTrue(!AccessPolicy::canView($unknown, $academic), 'Unknown roles see nothing');
assertTrue(!AccessPolicy::canView($hod, $misconduct), 'HoD never sees disciplinary cases: they go straight to Disciplinary Committee');
$genderCase = $misconduct + ['is_gender_related' => true];
assertTrue(AccessPolicy::canView($gender, $genderCase), 'Gender Directorate sees gender-related disciplinary cases');
assertTrue(!AccessPolicy::canView($gender, $misconduct), 'Gender Directorate does not see other disciplinary cases');
assertTrue(!AccessPolicy::canView($teacher, $genderCase), 'Teacher never sees a gender-related case either');
foreach (['pending', 'declined', 'withdrawn', 'flagged_investigation'] as $hiddenStatus) {
    assertTrue(!AccessPolicy::canView($teacher, ['status' => $hiddenStatus] + $academic), "Teacher named by the student does not see a '{$hiddenStatus}' case");
}
foreach (AccessPolicy::TEACHER_STATUSES as $shownStatus) {
    assertTrue(AccessPolicy::canView($teacher, ['status' => $shownStatus] + $academic), "Teacher sees their case once it is '{$shownStatus}'");
}

// Through the real repository code, on an in-memory database.
if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $db->exec('CREATE TABLE complaints (id TEXT PRIMARY KEY, track TEXT, severity TEXT, status TEXT, student_uuid TEXT, student_id TEXT,
        student_name TEXT, assigned_teacher_uuid TEXT, assigned_teacher TEXT, is_identity_sealed INTEGER DEFAULT 0, is_gender_related INTEGER DEFAULT 0, created_at TEXT,
        submitted_date TEXT, updated_at TEXT, sla_due_at TEXT, appeal_deadline_at TEXT, admin_remark TEXT, department TEXT DEFAULT \'Information Technology\',
        category TEXT DEFAULT \'Severe Misconduct / Harassment\', handler_role TEXT DEFAULT \'hod\', remand_count INTEGER DEFAULT 0, decline_reason TEXT, decline_reason_type TEXT, teacher_reply TEXT, teacher_attachment TEXT, academic_determination TEXT,
        remand_reason_code TEXT, remand_reason_text TEXT, hearing_date TEXT)');
    $db->exec('CREATE TABLE complaint_timeline (id INTEGER PRIMARY KEY, complaint_id TEXT, actor_uuid TEXT, actor_role TEXT, title TEXT, description TEXT, prev_hash TEXT, entry_hash TEXT, created_at TEXT)');
    $db->exec('CREATE TABLE profiles (id TEXT, role TEXT, full_name TEXT, department TEXT)');
    $db->exec("INSERT INTO profiles (id, role, full_name, department) VALUES ('u-tch-1', 'teacher', 'Mr. Eyuel', 'Information Technology'),
        ('u-tch-2', 'teacher', 'Mr. Bekele', 'Information Technology'), ('u-hod-1', 'hod', 'Dr. Gemechu', 'Information Technology')");
    $db->exec('CREATE TABLE complaint_attachments (id TEXT, complaint_id TEXT, original_filename TEXT, mime_type TEXT, size_bytes INTEGER, uploader_role TEXT, created_at TEXT)');
    $ins = $db->prepare('INSERT INTO complaints (id, track, severity, status, student_uuid, student_id, student_name, assigned_teacher_uuid, assigned_teacher, created_at)
        VALUES (:id, :track, :severity, :status, :student_uuid, :student_id, :name, :assigned_teacher_uuid, :assigned_teacher, :created_at)');
    $pendingNamed = ['id' => 'CMP-204', 'track' => 'academic', 'severity' => 'normal', 'status' => 'pending',
        'student_uuid' => 'u-stu-1', 'student_id' => 'ugr/12345/16', 'assigned_teacher_uuid' => 'u-tch-1', 'assigned_teacher' => 'Mr. Eyuel'];
    $withdrawable = ['id' => 'CMP-205'] + $pendingNamed;
    foreach ([$academic, $misconduct, $pendingNamed, $withdrawable] as $row) {
        $ins->execute(['id' => $row['id'], 'track' => $row['track'], 'severity' => $row['severity'], 'status' => $row['status'],
            'student_uuid' => $row['student_uuid'], 'student_id' => $row['student_id'], 'name' => 'Abebe Kebede',
            'assigned_teacher_uuid' => $row['assigned_teacher_uuid'], 'assigned_teacher' => $row['assigned_teacher'], 'created_at' => '2026-12-01']);
    }
    $repo = new ComplaintRepository($db);

    assertSame(null, $repo->findForUser('CMP-202', $teacher), 'GET /api/complaints?id= returns nothing to the accused teacher');
    assertSame(null, $repo->findForUser('CMP-201', $student2), 'GET /api/complaints?id= returns nothing for another student\'s case');
    assertSame(null, $repo->findForUser('CMP-999', $student), 'Missing and forbidden look the same (no ID probing)');
    $own = $repo->findForUser('CMP-201', $student);
    assertSame('CMP-201', $own['id'] ?? null, 'Owner still gets their complaint');

    $teacherList = array_column($repo->listForUser($teacher), 'id');
    assertTrue(!in_array('CMP-202', $teacherList, true), 'Disciplinary case never appears in the accused teacher\'s list');

    $blocked = false;
    try {
        $repo->transition('CMP-201', $teacher2, 'teacher_respond', ['reply' => 'x']);
    } catch (DomainException $e) {
        $blocked = $e->getCode() === 404;
    }
    assertTrue($blocked, 'Another teacher cannot act on a case that is not theirs');

    $blocked = false;
    try {
        $repo->transition('CMP-202', $hod, 'assign_teacher', ['assigned_teacher' => 'Mr. Eyuel']);
    } catch (DomainException $e) {
        $blocked = in_array($e->getCode(), [404, 422], true);
    }
    assertTrue($blocked, 'A disciplinary case can never be assigned to a teacher');
    assertSame(null, $repo->findForUser('CMP-202', $hod), 'HoD cannot open a disciplinary case by ID');

    // The student named the teacher at filing; the teacher sees nothing until the HoD sends it on.
    assertSame(null, $repo->findForUser('CMP-204', $teacher), 'Teacher named at filing cannot open the case before HoD triage');
    assertTrue(!in_array('CMP-204', array_column($repo->listForUser($teacher), 'id'), true), 'Pending case is not in the named teacher\'s list');
    $confirmed = $repo->transition('CMP-204', $hod, 'assign_teacher', []);
    assertSame('Mr. Eyuel', $confirmed['assigned_teacher'] ?? null, 'HoD confirms the teacher the student named (no hard-coded default)');
    assertSame('CMP-204', $repo->findForUser('CMP-204', $teacher)['id'] ?? null, 'Teacher sees the case once the HoD has sent it on');

    // HoD corrects a wrong name: the case moves to the right teacher.
    $db->exec("UPDATE complaints SET status = 'pending', assigned_teacher = 'Mr. Eyuel', assigned_teacher_uuid = 'u-tch-1' WHERE id = 'CMP-204'");
    $corrected = $repo->transition('CMP-204', $hod, 'assign_teacher', ['assigned_teacher' => 'Mr. Bekele']);
    assertSame('u-tch-2', $corrected['assigned_teacher_uuid'] ?? null, 'HoD correction re-points the case to the right teacher');
    assertSame(null, $repo->findForUser('CMP-204', $teacher), 'The wrongly named teacher loses sight of the case');

    // Withdrawal through the repository.
    $blocked = false;
    try { $repo->transition('CMP-205', $student2, 'withdraw', []); } catch (DomainException $e) { $blocked = $e->getCode() === 404; }
    assertTrue($blocked, 'Another student cannot withdraw someone else\'s complaint');
    $blocked = false;
    try { $repo->transition('CMP-202', $student, 'withdraw', []); } catch (DomainException $e) { $blocked = true; }
    assertTrue($blocked, 'Student cannot withdraw their own disciplinary complaint');
    $w = $repo->transition('CMP-205', $student, 'withdraw', ['reason' => 'Settled with the teacher']);
    assertSame('withdrawn', $w['status'] ?? null, 'Student withdraws their own academic complaint');
    assertSame(null, $w['sla_due_at'] ?? null, 'Withdrawal stops the SLA clock');

    // Full disciplinary path: Disciplinary Committee -> Council (recorded by the President's office) -> decree -> teacher told.
    foreach (['dc_recommended_penalty', 'committee_decision', 'presidential_decree', 'final_penalty', 'council_meeting_date',
              'council_resolution_ref', 'council_decision', 'council_final_penalty', 'council_reason', 'council_minutes_attachment_id'] as $col) {
        $db->exec("ALTER TABLE complaints ADD COLUMN {$col} TEXT");
    }
    $president = ['id' => 'u-pre-1', 'role' => 'president', 'name' => 'Prof. Bayisa', 'institutional_id' => null];
    $vpaa      = ['id' => 'u-vpa-1', 'role' => 'vpaa', 'name' => 'Dr. Tolosa', 'institutional_id' => null];
    $db->exec("UPDATE complaints SET status = 'dc_hearing' WHERE id = 'CMP-202'");
    $rec = $repo->transition('CMP-202', $committee, 'submit_dc_recommendation', ['action_recommended' => 'Formal Written Warning', 'decision_text' => 'Substantiated']);
    assertSame('Formal Written Warning', $rec['dc_recommended_penalty'] ?? null, 'Disciplinary Committee\'s penalty is stored on its own');

    $blocked = false;
    try { $repo->transition('CMP-202', $president, 'promulgate_decree', []); } catch (DomainException $e) { $blocked = $e->getCode() === 422; }
    assertTrue($blocked, 'The President cannot issue a decree before the Council has decided');

    $councilInput = ['council_meeting_date' => gmdate('Y-m-d'), 'council_resolution_ref' => 'UC/23/2026', 'council_decision' => 'increased',
        'council_final_penalty' => '1-Year Suspension', 'council_reason' => 'Second offence on record', 'council_minutes_attachment_id' => $minutes];
    $blocked = false;
    try { $repo->transition('CMP-202', $committee, 'record_council_resolution', $councilInput); } catch (DomainException $e) { $blocked = $e->getCode() === 422; }
    assertTrue($blocked, 'Council resolution needs the signed minutes uploaded to this case');
    $db->exec("INSERT INTO complaint_attachments (id, complaint_id, original_filename, mime_type, size_bytes, uploader_role, created_at)
               VALUES ('{$minutes}', 'CMP-202', 'UC-23-2026-minutes.pdf', 'application/pdf', 1000, 'dc', '2026-12-05')");
    $blocked = false;
    try { $repo->transition('CMP-202', $president, 'record_council_resolution', $councilInput); } catch (DomainException $e) { $blocked = $e->getCode() === 403; }
    assertTrue($blocked, 'Office of the President cannot record the Council\'s decision directly');

    $council = $repo->transition('CMP-202', $committee, 'record_council_resolution', $councilInput);
    assertSame('council_decided', $council['status'] ?? null, 'Council decision recorded');
    assertSame('1-Year Suspension', $council['council_final_penalty'] ?? null, 'Council\'s final penalty is stored');
    $lastEvent = end($council['timeline']);
    assertSame('University Council Increased the Penalty', $lastEvent['title'] ?? null, 'Audit trail says the Council increased the penalty');
    assertTrue(str_contains((string) $lastEvent['description'], 'Formal Written Warning') && str_contains((string) $lastEvent['description'], 'Second offence'), 'Audit trail keeps Disciplinary Committee\'s penalty and the Council\'s reason');

    $decree = $repo->transition('CMP-202', $president, 'promulgate_decree', ['decree_text' => 'Under the Senate Legislation']);
    assertSame('resolved', $decree['status'] ?? null, 'Decree closes the case');
    assertSame('1-Year Suspension', $decree['final_penalty'] ?? null, 'The decree carries the Council\'s penalty, not Disciplinary Committee\'s');
    assertSame(null, $repo->findForUser('CMP-202', $teacher), 'The teacher still cannot open the disciplinary case');

    $db->exec('CREATE TABLE notification_outbox (id INTEGER PRIMARY KEY, complaint_id TEXT, recipient_uuid TEXT, channel TEXT, event_type TEXT, recipient_target_masked TEXT, payload_json TEXT, status TEXT, provider_message_id TEXT, error_message TEXT, attempts INTEGER, sent_at TEXT, created_at TEXT)');
    $db->exec('ALTER TABLE profiles ADD COLUMN created_at TEXT');
    $db->exec('ALTER TABLE profiles ADD COLUMN email TEXT');
    $db->exec('ALTER TABLE profiles ADD COLUMN notify_email INTEGER DEFAULT 0');
    $db->exec("UPDATE profiles SET email = 'eyuel@ambou.edu.et', notify_email = 1 WHERE id = 'u-tch-1'");
    $dispatcher = new NotificationDispatcher($db, new MockHttpClient());
    $sent = $dispatcher->dispatchWorkflowTransition($decree, 'promulgate_decree', $president);
    assertTrue(in_array('teacher', array_column($sent, 'recipient_role'), true), 'The teacher concerned is notified of the final decision');
    $teacherMail = $db->query("SELECT payload_json FROM notification_outbox WHERE recipient_uuid = 'u-tch-1'")->fetchAll();
    assertSame(1, count($teacherMail), 'Exactly one notice to the named teacher, and to no other teacher');
    assertSame(0, (int) $db->query("SELECT COUNT(*) AS n FROM notification_outbox WHERE recipient_uuid = 'u-tch-2'")->fetch()['n'], 'Other teachers are not told');

    // A remand sends the case back for a new hearing, so the old Council resolution no longer applies.
    $db->exec("UPDATE complaints SET status = 'council_decided' WHERE id = 'CMP-202'");
    $sendBack = static function (callable $fn): ?int { try { $fn(); } catch (DomainException $e) { return $e->getCode(); } return null; };
    assertSame(422, $sendBack(fn () => $repo->transition('CMP-202', $president, 'remand_dc', [])), 'Sending a case back needs a reason');
    assertSame(422, $sendBack(fn () => $repo->transition('CMP-202', $president, 'remand_dc', ['reason_code' => 'other', 'reason_text' => 'too short'])), '"Other" needs the President\'s own words');
    $remanded = $repo->transition('CMP-202', $president, 'remand_dc', ['reason_code' => 'not_heard', 'reason_text' => 'The second witness was not called.']);
    assertSame('not_heard', $remanded['remand_reason_code'] ?? null, 'The reason picked from the list is stored');
    assertTrue(str_contains((string) end($remanded['timeline'])['description'], 'Someone was not heard'), 'The case history shows the reason in words');
    $due = strtotime((string) $remanded['sla_due_at']);
    assertTrue($due > time() + 47 * 3600 && $due <= time() + 48 * 3600 + 5, 'The Committee has 48 hours to set the new hearing date');
    assertSame(422, $sendBack(fn () => $repo->transition('CMP-202', $committee, 'schedule_hearing', ['hearing_date' => '2020-01-01'])), 'A hearing date cannot be in the past');
    assertSame(422, $sendBack(fn () => $repo->transition('CMP-202', $committee, 'schedule_hearing', ['hearing_date' => gmdate('Y-m-d', time() + 86400)])), 'A hearing date must give at least 2 days (48 hours) notice');
    $hearingDay = gmdate('Y-m-d', time() + 6 * 86400);
    $scheduled = $repo->transition('CMP-202', $committee, 'schedule_hearing', ['hearing_date' => $hearingDay]);
    assertSame($hearingDay . 'T20:59:59Z', $scheduled['sla_due_at'] ?? null, 'Once set, the hearing date is the deadline');
    assertTrue(!AccessPolicy::canView($teacher, $scheduled), 'Teacher still cannot open the disciplinary case file when a hearing is scheduled');
    $hearingNotices = $repo->listDisciplinaryDecisionsForTeacher($teacher);
    assertSame(['CMP-202'], array_column($hearingNotices, 'id'), 'Teacher sees redacted hearing notice on Notice Board once hearing is scheduled');
    assertSame($hearingDay, $hearingNotices[0]['hearing_date'] ?? null, 'Hearing notice includes the scheduled hearing date');
    assertSame(null, $hearingNotices[0]['final_penalty'] ?? null, 'Hearing notice never leaks pre-decree penalty info');
    assertSame(null, $hearingNotices[0]['category'] ?? null, 'Hearing notice hides category before final decision');
    assertSame(null, $hearingNotices[0]['committee_decision'] ?? null, 'Hearing notice hides DC finding before final decision');
    assertSame(null, $hearingNotices[0]['council_reason'] ?? null, 'Hearing notice hides Council reason before final decision');
    assertTrue(!array_key_exists('student_name', $hearingNotices[0] ?? []), 'Hearing notice never exposes student identity');
    $db->exec("UPDATE complaints SET status = 'council_decided' WHERE id = 'CMP-202'");
    $remanded = $repo->transition('CMP-202', $president, 'remand_dc', ['reason_code' => 'other', 'reason_text' => 'The Council asked for the bribery evidence to be re-examined.']);
    assertSame('dc_hearing', $remanded['status'] ?? null, 'Remand returns the case to Disciplinary Committee');
    assertSame(null, $remanded['council_decision'] ?? null, 'Remand clears the old Council resolution');
    assertSame(2, (int) ($remanded['remand_count'] ?? 0), 'Each send-back is counted');

    // Teacher appeals a decided disciplinary case directly in the system (only after final decision is sent to them).
    $expectCode = static function (callable $fn, int $code, string $msg): void {
        $got = null;
        try { $fn(); } catch (DomainException $e) { $got = $e->getCode(); }
        assertSame($code, $got, $msg);
    };
    $db->exec("UPDATE complaints SET status = 'council_decided' WHERE id = 'CMP-202'");
    $expectCode(fn () => $repo->transition('CMP-202', $teacher, 'file_appeal', ['grounds' => 'The teacher wants to appeal before any decision was sent.']), 422, 'Teacher cannot appeal before the final decision has been issued and sent to them');

    $db->exec("UPDATE complaints SET status = 'resolved', category = 'Severe Misconduct / Harassment', committee_decision = 'Substantiated during hearing', council_decision = 'increased', council_reason = 'Second offence on record', presidential_decree = '1-Year Suspension — Under the Senate Legislation', final_penalty = '1-Year Suspension', updated_at = '2026-12-09' WHERE id = 'CMP-202'");
    $teacherDecisions = $repo->listDisciplinaryDecisionsForTeacher($teacher);
    assertSame(['CMP-202'], array_column($teacherDecisions, 'id'), 'Teacher sees decided disciplinary notice summary on Faculty Dashboard');
    assertSame('Severe Misconduct / Harassment', $teacherDecisions[0]['category'] ?? null, 'Decided notice shares complaint category');
    assertSame('Information Technology', $teacherDecisions[0]['department'] ?? null, 'Decided notice shares department');
    assertSame('Substantiated during hearing', $teacherDecisions[0]['committee_decision'] ?? null, 'Decided notice shares Committee finding');
    assertSame('Second offence on record', $teacherDecisions[0]['council_reason'] ?? null, 'Decided notice shares Council reason');
    assertSame('1-Year Suspension — Under the Senate Legislation', $teacherDecisions[0]['presidential_decree'] ?? null, 'Decided notice shares Presidential decree text');
    assertTrue(!array_key_exists('student_name', $teacherDecisions[0] ?? []) && !array_key_exists('student_id', $teacherDecisions[0] ?? []) && !array_key_exists('message', $teacherDecisions[0] ?? []), 'Disciplinary decision summary never exposes student identity or raw narrative');
    $expectCode(fn () => $repo->transition('CMP-202', $teacher2, 'file_appeal', ['grounds' => 'Unrelated teacher probing another teacher\'s case.']), 404, 'Another teacher cannot appeal or probe someone else\'s disciplinary case');
    $expectCode(fn () => $repo->transition('CMP-202', $president, 'file_appeal', ['grounds' => 'The teacher says two witnesses were never heard.']), 403, 'President cannot file an appeal on a teacher\'s behalf');
    $expectCode(fn () => $repo->transition('CMP-202', $teacher, 'file_appeal', ['grounds' => 'short']), 422, 'A teacher\'s appeal needs their grounds written down');
    $tAppeal = $repo->transition('CMP-202', $teacher, 'file_appeal', ['grounds' => 'The teacher says two witnesses were never heard.']);
    assertSame('president_review', $tAppeal['status'] ?? null, 'Teacher appeals decided disciplinary case directly in the system');
    assertTrue(!array_key_exists('student_name', $tAppeal) && !array_key_exists('message', $tAppeal), 'Appeal response never exposes student identity or statement to the teacher');
    assertSame(null, $repo->findForUser('CMP-202', $teacher), 'The teacher still cannot open the confidential disciplinary case file');

    // ---- Step-aside: a complaint naming the department's own HoD goes to the VPAA ----
    $db->exec('CREATE TABLE student_warnings (id TEXT PRIMARY KEY, student_uuid TEXT, complaint_id TEXT UNIQUE, facts TEXT, proof_attachment_id TEXT, issued_by TEXT,
        issued_at TEXT, appeal_deadline_at TEXT, status TEXT, decided_by TEXT, confirmed_at TEXT, expires_at TEXT)');
    $db->exec('CREATE TABLE student_conduct_cases (id TEXT PRIMARY KEY, student_uuid TEXT, warning_ids TEXT, status TEXT, opened_at TEXT, penalty TEXT, legal_basis TEXT,
        decided_by TEXT, decided_at TEXT, appeal_deadline_at TEXT, appeal_grounds TEXT, appeal_decision TEXT, appeal_decided_by TEXT, appeal_decided_at TEXT)');
    $addCase = static function (PDO $db, string $id, string $status, ?string $teacherUuid, ?string $teacherName, string $handler = 'hod'): void {
        $st = $db->prepare("INSERT INTO complaints (id, track, severity, status, student_uuid, student_id, student_name, assigned_teacher_uuid, assigned_teacher, created_at, handler_role)
            VALUES (:id, 'academic', 'normal', :st, 'u-stu-1', 'ugr/12345/16', 'Abebe Kebede', :tu, :tn, '2026-12-06', :h)");
        $st->execute(['id' => $id, 'st' => $status, 'tu' => $teacherUuid, 'tn' => $teacherName, 'h' => $handler]);
    };
    $addCase($db, 'CMP-301', 'pending', 'u-hod-1', 'Dr. Gemechu', 'vpaa');
    assertSame(null, $repo->findForUser('CMP-301', $hod), 'The HoD cannot see a pending complaint about themselves');
    $expectCode(fn () => $repo->transition('CMP-301', $hod, 'decline_complaint', ['facts' => str_repeat('x', 40)]), 404, 'The HoD cannot act on a complaint about themselves');
    $byVpaa = $repo->transition('CMP-301', $vpaa, 'assign_teacher', []);
    assertSame('assigned', $byVpaa['status'] ?? null, 'The VPAA triages a complaint that names the HoD');
    assertSame('vpaa', $byVpaa['handler_role'] ?? null, 'It stays with the VPAA');
    $expectCode(fn () => $repo->transition('CMP-301', $president, 'decline_complaint', ['facts' => str_repeat('x', 40)]), 403, 'The President does not do the VPAA\'s academic work');
    assertSame('CMP-301', $repo->findForUser('CMP-301', $hod)['id'] ?? null, 'The named HoD now sees it, as the teacher concerned');
    $expectCode(fn () => $repo->transition('CMP-301', $hod, 'decline_complaint', ['facts' => str_repeat('x', 40)]), 403, 'Even then, the HoD cannot decide it');
    $resp = $repo->transition('CMP-301', $hod, 'teacher_respond', ['teacher_reply' => 'The mark follows the published rubric.']);
    assertSame('needs_confirmation', $resp['status'] ?? null, 'The named HoD answers as the teacher');
    $addCase($db, 'CMP-302', 'pending', 'u-tch-1', 'Mr. Eyuel');
    $expectCode(fn () => $repo->transition('CMP-302', $president, 'assign_teacher', []), 403, 'The VPAA does not take over ordinary complaints from the HoD');
    $reroute = $repo->transition('CMP-302', $hod, 'assign_teacher', ['assigned_teacher' => 'Dr. Gemechu']);
    assertSame('vpaa', $reroute['handler_role'] ?? null, 'Correcting the name to the HoD hands the case to the VPAA');

    // ---- Declines state their facts; "false complaint" needs proof and gives a warning ----
    $addCase($db, 'CMP-303', 'pending', 'u-tch-1', 'Mr. Eyuel');
    $expectCode(fn () => $repo->transition('CMP-303', $hod, 'decline_complaint', ['facts' => 'Not valid.']), 422, 'A decline must state its facts');
    $expectCode(fn () => $repo->transition('CMP-303', $hod, 'decline_complaint', ['facts' => str_repeat('y', 40), 'decline_reason_type' => 'false_complaint']), 422, 'A plain decline cannot be a false-complaint finding');
    $dec = $repo->transition('CMP-303', $hod, 'decline_complaint', ['facts' => 'The exam was marked against the published key; the mark is correct.']);
    assertSame('not_upheld', $dec['decline_reason_type'] ?? null, 'A decline is "not upheld" by default, with no warning');
    assertSame(0, (int) $db->query("SELECT COUNT(*) AS n FROM student_warnings")->fetch()['n'], 'Not upheld gives no warning');

    $addCase($db, 'CMP-304', 'in_progress', 'u-tch-1', 'Mr. Eyuel');
    $facts = 'The original exam script shows the answer the student says was marked wrong was never written.';
    $expectCode(fn () => $repo->transition('CMP-304', $hod, 'mark_false_complaint', ['facts' => 'Too short.']), 422, 'False complaint still requires at least 30 characters of facts');
    $db->exec("INSERT INTO complaint_attachments (id, complaint_id, original_filename, mime_type, size_bytes, uploader_role, created_at) VALUES
        ('att-stu', 'CMP-304', 'my-note.pdf', 'application/pdf', 10, 'student', '2026-12-06'),
        ('att-tch', 'CMP-304', 'original-script.pdf', 'application/pdf', 10, 'teacher', '2026-12-06'),
        ('att-tch2', 'CMP-305', 'original-script-2.pdf', 'application/pdf', 10, 'teacher', '2026-12-06')");
    $expectCode(fn () => $repo->transition('CMP-304', $hod, 'mark_false_complaint', ['facts' => $facts, 'proof_attachment_id' => 'att-stu']), 422, 'The student\'s own file is not proof');
    $expectCode(fn () => $repo->transition('CMP-304', $hod, 'mark_false_complaint', ['facts' => $facts, 'proof_attachment_id' => 'att-tch2']), 422, 'Proof must be on this case');
    // Written facts alone succeed without attached proof, and optional staff proof still links when provided.
    $false1 = $repo->transition('CMP-304', $hod, 'mark_false_complaint', ['facts' => $facts]);
    assertSame('false_complaint', $false1['decline_reason_type'] ?? null, 'Marked as a false complaint using written facts alone');
    $warn = new AmboCMS\Discipline\StudentWarnings($db);
    $warn1 = $db->query("SELECT status, proof_attachment_id FROM student_warnings WHERE complaint_id = 'CMP-304'")->fetch();
    assertSame('pending_appeal', $warn1['status'], 'Warning issued, waiting out the appeal period');
    assertSame(null, $warn1['proof_attachment_id'], 'Optional proof_attachment_id is stored as NULL when omitted');
    assertSame(0, $warn->activeCount('u-stu-1'), 'A warning does not count before it is confirmed');

    // Appeal to the VPAA: the decision must say whether the warning stands
    $repo->transition('CMP-304', $student, 'file_appeal', ['grounds' => 'I did write that answer; page 3.']);
    assertSame('under_appeal', $db->query("SELECT status FROM student_warnings WHERE complaint_id = 'CMP-304'")->fetch()['status'], 'Appeal puts the warning on hold');
    $expectCode(fn () => $repo->transition('CMP-304', $president, 'vpaa_determination', ['determination' => 'Decision stands.']), 403, 'The President does not decide an appeal the VPAA should hear');
    $expectCode(fn () => $repo->transition('CMP-304', $vpaa, 'vpaa_determination', ['determination' => 'Decision stands.']), 422, 'The VPAA must decide the warning too');
    $repo->transition('CMP-304', $vpaa, 'vpaa_determination', ['determination' => 'Script checked; decision stands.', 'warning_decision' => 'uphold']);
    assertSame(1, $warn->activeCount('u-stu-1'), 'An upheld appeal confirms the warning');

    // Second warning: confirmed when the 7 days pass with no appeal -> conduct case
    $addCase($db, 'CMP-305', 'assigned', 'u-tch-1', 'Mr. Eyuel');
    $repo->transition('CMP-305', $hod, 'mark_false_complaint', ['facts' => $facts, 'proof_attachment_id' => 'att-tch2']);
    assertSame([], $warn->confirmExpiredAppealWindows(time() + 6 * 86400), 'Not confirmed before 7 days');
    assertSame(['u-stu-1'], $warn->confirmExpiredAppealWindows(time() + 8 * 86400), 'Confirmed after 7 days; the second active warning reaches the limit');
    $case = $db->query("SELECT * FROM student_conduct_cases WHERE student_uuid = 'u-stu-1'")->fetch();
    assertSame('open', $case['status'] ?? null, 'A student conduct case opens for the Disciplinary Committee');
    assertSame(0, $warn->activeCount('u-stu-1', time() + 400 * 86400), 'Warnings stop counting after one academic year');
    assertSame(2, count($warn->historyFor('u-stu-1')), 'But the record is kept');

    $conduct = new AmboCMS\Discipline\StudentConduct($db);
    $dcUser = ['id' => 'u-dc-1', 'role' => 'dc', 'name' => 'Dr. Daniel'];
    $expectCode(fn () => $conduct->recordPenalty($hod, $case['id'], 'Written warning', 'Senate Legislation Art. 1'), 403, 'Only the Disciplinary Committee decides the penalty');
    $expectCode(fn () => $conduct->recordPenalty($dcUser, $case['id'], 'Written warning', ''), 422, 'The penalty must name the rule it rests on');
    $conduct->recordPenalty($dcUser, $case['id'], 'Written warning on the student file', 'Ambo University Senate Legislation, student conduct article');
    $expectCode(fn () => $conduct->appeal($student2, $case['id'], 'Another student tries to appeal this one'), 404, 'Only the student concerned can appeal');
    $conduct->appeal($student, $case['id'], 'The first warning was about a different course and was a mistake.');
    $expectCode(fn () => $conduct->decideAppeal($president, $case['id'], 'changed', 'The penalty is too heavy for the facts.'), 422, 'A changed penalty must be written');
    $final = $conduct->decideAppeal($president, $case['id'], 'changed', 'The penalty is too heavy for the facts found.', 'Oral warning');
    assertSame('Oral warning', $final['penalty'] ?? null, 'The President can change the penalty on appeal');
} else {
    echo "SKIP: pdo_sqlite not available; repository access tests not run\n";
}


// ---- System administrator, role approvals and course roster (5 Dec 2026) ----
$sysA = ['id' => 'u-sys-a', 'role' => 'sysadmin', 'name' => 'ICT A', 'department' => 'ICT Directorate'];
assertTrue(!AccessPolicy::canView($sysA, $academic) && !AccessPolicy::canView($sysA, $misconduct), 'A system administrator can never read complaints');
// A person can edit their own user_metadata in Supabase, so a role claimed there counts
// for nothing: the role is read from profiles, and a login with no profile gets no access.
assertSame(null, AmboCMS\Security\AuthMiddleware::loadProfileById('u-new', ['user_metadata' => ['role' => 'sysadmin']], null),
    'A login with no profile behind it is refused, whatever its token claims');

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $adb = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $adb->exec('CREATE TABLE profiles (id TEXT PRIMARY KEY, full_name TEXT, institutional_id TEXT, role TEXT, department TEXT, email TEXT, auth_email TEXT, auth_user_id TEXT, activated_at TEXT, must_change_password INTEGER DEFAULT 1, temp_password TEXT, is_active TEXT DEFAULT \'true\', created_at TEXT)');
    $adb->exec('CREATE TABLE role_change_requests (id TEXT PRIMARY KEY, target_uuid TEXT, from_role TEXT, to_role TEXT, reason TEXT, status TEXT, requested_by TEXT, requested_at TEXT, decided_by TEXT, decided_at TEXT)');
    $adb->exec('CREATE TABLE admin_audit_log (id INTEGER PRIMARY KEY, actor_uuid TEXT, actor_role TEXT, action TEXT, target_type TEXT, target_id TEXT, details TEXT, created_at TEXT)');
    $adb->exec('CREATE TABLE app_settings (key TEXT PRIMARY KEY, value TEXT, updated_by TEXT, updated_at TEXT)');
    $adb->exec("INSERT INTO app_settings (key, value) VALUES ('current_semester', '2026/27-S1')");
    $adb->exec('CREATE TABLE course_offerings (id TEXT PRIMARY KEY, department TEXT, semester TEXT, course_code TEXT, course_name TEXT, section TEXT, teacher_uuid TEXT, source TEXT, created_by TEXT, created_at TEXT)');
    $adb->exec("INSERT INTO profiles (id, full_name, institutional_id, role, department) VALUES
        ('u-sys-a', 'ICT A', 'ICT/1', 'sysadmin', 'ICT Directorate'),
        ('u-sys-b', 'ICT B', 'ICT/2', 'sysadmin', 'ICT Directorate'),
        ('u-hod-it', 'Dr. Gemechu', 'HOD/1022/02', 'hod', 'Information Technology'),
        ('u-hod-cs', 'Dr. Lemma', 'HOD/2000/01', 'hod', 'Computer Science'),
        ('u-t-1', 'Mr. Eyuel', 'FAC/4891/08', 'teacher', 'Information Technology'),
        ('u-t-2', 'Mrs. Hana', 'FAC/5000/09', 'teacher', 'Information Technology'),
        ('u-t-3', 'Mr. Eyuel', 'FAC/9999/11', 'teacher', 'Computer Science'),
        ('u-t-old', 'Dr. Retired', 'FAC/0001/90', 'teacher', 'Information Technology'),
        ('u-t-4', 'Dr. Worku', 'FAC/6000/05', 'teacher', 'Information Technology'),
        ('u-stu', 'Abebe Kebede', 'ugr/12345/16', 'student', 'Information Technology')");
    $adb->exec("UPDATE profiles SET is_active = 'false' WHERE id = 'u-t-old'");
    $sysB = ['id' => 'u-sys-b', 'role' => 'sysadmin', 'name' => 'ICT B'];
    $hodIT = ['id' => 'u-hod-it', 'role' => 'hod', 'name' => 'Dr. Gemechu', 'department' => 'Information Technology'];
    $rm = new AmboCMS\Admin\RoleManager($adb);
    $expect = static function (callable $fn, int $code, string $msg): void {
        $got = null;
        try { $fn(); } catch (DomainException $e) { $got = $e->getCode(); }
        assertSame($code, $got, $msg);
    };

    $expect(fn () => $rm->listAccounts($hodIT), 403, 'Only a sysadmin can list accounts');
    $expect(fn () => $rm->changeRole($sysA, 'u-sys-a', 'teacher', 'x'), 403, 'Nobody changes their own role');
    $expect(fn () => $rm->changeRole($sysA, 'u-t-2', 'gender', ''), 422, 'A role change needs a reason');

    $r = $rm->changeRole($sysA, 'u-t-2', 'gender', 'Appointed Gender Director, letter 12/2026');
    assertSame('applied', $r['status'], 'Role change applies immediately');
    $r = $rm->changeRole($sysA, 'u-t-4', 'dc', 'Appointed to Disciplinary Committee, letter 14/2026');
    assertSame('applied', $r['status'], 'Single-admin mode applies DC role immediately');
    assertSame('dc', $adb->query("SELECT role FROM profiles WHERE id = 'u-t-4'")->fetch()['role'], 'Role updated in profiles');
    $expect(fn () => $rm->changeRole($sysA, 'u-stu', 'teacher', 'Not allowed'), 422, 'A student account cannot be changed to a staff role');
    $expect(fn () => $rm->changeRole($sysA, 'u-t-4', 'student', 'Not allowed'), 422, 'A staff account cannot be changed to a student role');

    $createdPres = $rm->createAccount($sysA, ['full_name' => 'Prof. X', 'institutional_id' => 'EXEC/0009/01', 'email' => '', 'role' => 'president', 'department' => 'Office'],
        new class implements AmboCMS\Auth\AuthDirectory {
            public function createUser(string $e, string $pw, array $m = []): string { return 'auth-pres-1'; }
            public function setPassword(string $u, string $pw): void {}
            public function signIn(string $e, string $pw): ?array { return null; }
        });
    assertSame('president', $createdPres['role'], 'Sysadmin can create an account with any role directly');
    assertTrue(!empty($createdPres['temporary_password']), 'Creating an account returns a temporary password for paper distribution');
    $fakeInvite = new class implements AmboCMS\Auth\AuthDirectory {
        public int $calls = 0;
        public string $lastEmail = '';
        public function createUser(string $e, string $pw, array $m = []): string { $this->calls++; $this->lastEmail = $e; return 'u-new-' . $this->calls; }
        public function setPassword(string $u, string $pw): void {}
        public function signIn(string $e, string $pw): ?array { return null; }
    };
    $new = $rm->createAccount($sysA, ['full_name' => 'Mr. Bekele', 'institutional_id' => 'FAC/7000/12', 'email' => 'bekele@ambou.edu.et', 'role' => 'teacher', 'department' => 'Information Technology'], $fakeInvite);
    assertSame('teacher', $new['role'] ?? null, 'Teacher account created');
    assertSame(AmboCMS\Auth\SupabaseAuthAdmin::authEmailFor('FAC/7000/12'), $fakeInvite->lastEmail, 'The login address is derived from the staff ID, not typed in');
    $storedNew = $adb->query("SELECT id, auth_email, auth_user_id FROM profiles WHERE institutional_id = 'FAC/7000/12'")->fetch();
    assertSame($fakeInvite->lastEmail, $storedNew['auth_email'], 'The profile records which login belongs to it');
    assertTrue($storedNew['auth_user_id'] !== $storedNew['id'], 'Our person id and the login id are kept apart, so complaints never need repointing');
    assertTrue(preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $storedNew['id']) === 1, 'The profile id is a real UUID we minted');
    $noEmail = $rm->createAccount($sysA, ['full_name' => 'Student With No Mailbox', 'institutional_id' => 'ugr/55555/16', 'role' => 'student', 'department' => 'Information Technology'], $fakeInvite);
    assertSame('student', $noEmail['role'] ?? null, 'An account can be created with no email at all, because a code is what starts it');
    $expect(fn () => $rm->createAccount($sysA, ['full_name' => 'Dup', 'institutional_id' => 'fac/7000/12', 'email' => 'd@ambou.edu.et', 'role' => 'teacher', 'department' => 'IT'], $fakeInvite), 422, 'Staff IDs are unique (case-insensitive)');
    $expect(fn () => $rm->createAccount($sysA, ['full_name' => 'Bad ID', 'institutional_id' => 'ehdjbdjhdbjdbjd', 'role' => 'teacher', 'department' => 'IT'], $fakeInvite), 422, 'Random text ID is rejected');
    $expect(fn () => $rm->createAccount($sysA, ['full_name' => 'Stu As Staff', 'institutional_id' => 'ugr/99999/16', 'role' => 'teacher', 'department' => 'IT'], $fakeInvite), 422, 'Student ID format is rejected for staff role');
    $expect(fn () => $rm->createAccount($sysA, ['full_name' => 'Staff As Stu', 'institutional_id' => 'FAC/9999/12', 'role' => 'student', 'department' => 'IT'], $fakeInvite), 422, 'Staff ID format is rejected for student role');
    assertSame('ugr/55555/16', AmboCMS\Admin\RoleManager::validateInstitutionalId('UGR/55555/16', 'student'), 'Student ID prefix normalized to lowercase');
    assertSame('FAC/7001/12', AmboCMS\Admin\RoleManager::validateInstitutionalId('fac/7001/12', 'teacher'), 'Staff ID prefix normalized to uppercase');

    $expect(fn () => $rm->setActive($sysA, 'u-sys-a', false, 'leaving'), 403, 'Nobody deactivates their own account');
    $rm->setActive($sysA, 'u-sys-b', false, 'Left the university');
    $expect(fn () => $rm->changeRole($sysB, 'u-sys-a', 'teacher', 'z'), 422, 'The last active sysadmin cannot be removed');
    $rm->setActive($sysA, 'u-sys-b', true, 'Returned');
    $deactivatedLogin = AmboCMS\Security\AuthMiddleware::loadProfileById('u-t-old', [], $adb);
    assertSame(null, $deactivatedLogin, 'A deactivated account cannot sign in');

    // Sysadmin email updates and validation
    $expect(fn () => $rm->updateEmail($hodIT, 'u-t-1', 'x@ambou.edu.et'), 403, 'Only sysadmin can update account email');
    $expect(fn () => $rm->updateEmail($sysA, 'u-t-1', 'not-an-email'), 422, 'Invalid email rejected');
    $expect(fn () => $rm->updateEmail($sysA, 'u-t-1', 'user@users.ambo-cms.invalid'), 422, 'Internal .invalid email rejected');
    $updatedEmail = $rm->updateEmail($sysA, 'u-t-1', 'eyuel.new@ambou.edu.et');
    assertSame('eyuel.new@ambou.edu.et', $updatedEmail['email'] ?? null, 'Sysadmin updates existing account email');
    $clearedEmail = $rm->updateEmail($sysA, 'u-t-1', '');
    assertSame(null, $clearedEmail['email'] ?? null, 'Sysadmin can clear account email');

    $adb->exec("INSERT INTO role_change_requests (id, target_uuid, from_role, to_role, reason, status, requested_by, requested_at) VALUES ('req-legacy-1', 'u-t-1', 'teacher', 'dc', 'Legacy request', 'pending', 'u-sys-a', '2026-12-01T10:00:00Z')");
    $rejected = $rm->decideRequest($sysB, 'req-legacy-1', false, 'Superseded by single-admin policy');
    assertSame('rejected', $rejected['status'], 'Legacy pending role request can still be rejected');

    $actions = array_column($adb->query('SELECT action FROM admin_audit_log ORDER BY id')->fetchAll(), 'action');
    foreach (['role_changed', 'role_change_rejected', 'account_created', 'account_deactivated', 'account_reactivated', 'account_email_updated'] as $a) {
        assertTrue(in_array($a, $actions, true), "Admin log records {$a}");
    }

    // Semester setting
    $expect(fn () => AmboCMS\Admin\Settings::setCurrentSemester($adb, $hodIT, '2026/27-S2'), 403, 'Only a sysadmin sets the semester');
    $expect(fn () => AmboCMS\Admin\Settings::setCurrentSemester($adb, $sysA, '2026/29-S1'), 422, 'Semester year must be consecutive');
    $expect(fn () => AmboCMS\Admin\Settings::setCurrentSemester($adb, $sysA, 'Fall 2026'), 422, 'Semester format is checked');

    // Restore u-t-2 to teacher before testing course roster management (she was set to gender above).
    $rm->changeRole($sysA, 'u-t-2', 'teacher', 'Restored to teaching duties');

    // Course roster management (manual entries by HoD, matched by staff ID)
    $roster = new AmboCMS\Roster\RosterRepository($adb);
    $v1 = AmboCMS\Roster\RosterRepository::validateRow(['course_code' => 'itec3081', 'course_name' => 'System Analysis & Design', 'section' => 'a', 'teacher_staff_id' => 'FAC/4891/08'], $adb);
    assertSame(null, $v1['error'], 'Valid roster row passes checks');
    assertSame('ITEC3081', $v1['course_code'], 'Course codes are upper-cased');
    assertSame('A', $v1['section'], 'Sections are upper-cased');
    $vSameName = AmboCMS\Roster\RosterRepository::validateRow(['course_code' => 'ITEC1', 'teacher_staff_id' => 'FAC/9999/11'], $adb);
    assertSame('u-t-3', $vSameName['teacher_uuid'], 'Two teachers named Mr. Eyuel: the staff ID decides');

    foreach ([
        [['course_code' => '', 'teacher_staff_id' => 'FAC/4891/08'], 'empty code'],
        [['course_code' => 'ITEC2', 'teacher_staff_id' => ''], 'empty staff ID'],
        [['course_code' => 'ITEC3', 'teacher_staff_id' => 'NOPE/1'], 'unknown staff ID'],
        [['course_code' => 'ITEC4', 'teacher_staff_id' => 'ICT/2'], 'non-teaching account'],
        [['course_code' => 'ITEC5', 'teacher_staff_id' => 'FAC/0001/90'], 'deactivated teacher'],
    ] as [$badRow, $why]) {
        $checkedBad = AmboCMS\Roster\RosterRepository::validateRow($badRow, $adb);
        assertTrue($checkedBad['error'] !== null, "Rejected {$why}");
    }

    $expect(fn () => $roster->listFor($hodIT, 'Computer Science', '2026/27-S1'), 403, 'A HoD cannot view another department list');
    $expect(fn () => $roster->addEntry(['id' => 'u-t-1', 'role' => 'teacher', 'department' => 'Information Technology'], 'Information Technology', '2026/27-S1', ['course_code' => 'ITEC3101', 'teacher_staff_id' => 'fac/5000/09']), 403, 'A teacher cannot manage roster');
    $expect(fn () => $roster->addEntry($sysA, 'Information Technology', '2026/27-S1', ['course_code' => 'ITEC3101', 'teacher_staff_id' => 'fac/5000/09']), 403, 'Sysadmin cannot manage department course lists (HoD only)');

    $e1 = $roster->addEntry($hodIT, 'Information Technology', '2026/27-S1', ['course_code' => 'itec3101', 'course_name' => 'Internet Programming', 'section' => 'b', 'teacher_staff_id' => 'fac/5000/09']);
    assertSame('u-t-2', $e1['teacher_uuid'], 'Teacher matched by staff ID, case-insensitive');
    $teachers = $roster->teachersForCourse('Information Technology', 'itec3101');
    assertSame(['u-t-2'], array_column($teachers, 'id'), 'Students see this semester\'s teacher for the course');
    assertSame([], $roster->teachersForCourse('Information Technology', 'ITEC3101', '2026/27-S2'), 'Another semester has its own list');
    $added = $roster->addEntry($hodIT, 'Information Technology', '2026/27-S1', ['course_code' => 'ITEC3101', 'section' => 'B', 'teacher_staff_id' => 'FAC/7000/12']);
    assertSame(2, count($roster->teachersForCourse('Information Technology', 'ITEC3101')), 'HoD adds a second teacher by hand');
    $expect(fn () => $roster->addEntry($hodIT, 'Information Technology', '2026/27-S1', ['course_code' => 'ITEC3101', 'section' => 'B', 'teacher_staff_id' => 'FAC/7000/12']), 422, 'No duplicate manual entry');
    $roster->removeEntry($hodIT, $added['id']);
    assertSame(1, count($roster->teachersForCourse('Information Technology', 'ITEC3101')), 'HoD removes an entry');
    $expect(fn () => $roster->removeEntry(['id' => 'u-hod-cs', 'role' => 'hod', 'department' => 'Computer Science'], $v1['teacher_uuid']), 404, 'Unknown entry');
    $expect(fn () => $roster->removeEntry(['id' => 'u-hod-cs', 'role' => 'hod', 'department' => 'Computer Science'], $e1['id']), 403, 'A HoD cannot remove another department\'s entry');
    $logActions = array_column($adb->query('SELECT action FROM admin_audit_log')->fetchAll(), 'action');
    assertTrue(in_array('roster_entry_added', $logActions, true) && in_array('roster_entry_removed', $logActions, true), 'Roster additions and removals are logged');
}


// ---------------------------------------------------------------------------
// Supabase token verification (HS256 and the key-pair algorithms)
// ---------------------------------------------------------------------------
putenv('SUPABASE_URL=https://testproject.supabase.co');
unset($_ENV['SUPABASE_URL']);

$b64u = static fn (string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
$makeJwt = static function (array $header, array $payload, callable $sign) use ($b64u): string {
    $input = $b64u(json_encode($header, JSON_THROW_ON_ERROR)) . '.' . $b64u(json_encode($payload, JSON_THROW_ON_ERROR));
    return $input . '.' . $b64u($sign($input));
};
// OpenSSL emits ECDSA signatures as DER; a JWT carries r and s laid end to end.
$derToRaw = static function (string $der): string {
    $offset = 2 + (ord($der[1]) > 0x80 ? ord($der[1]) & 0x7F : 0);
    $part = static function (string $der, int &$offset): string {
        $len = ord($der[$offset + 1]);
        $value = substr($der, $offset + 2, $len);
        $offset += 2 + $len;
        return str_pad(ltrim($value, "\x00"), 32, "\x00", STR_PAD_LEFT);
    };
    $r = $part($der, $offset);
    $s = $part($der, $offset);
    return $r . $s;
};

$ecKey = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
$ecDetails = openssl_pkey_get_details($ecKey);
$jwks = ['keys' => [[
    'kty' => 'EC', 'crv' => 'P-256', 'kid' => 'key-one', 'alg' => 'ES256', 'use' => 'sig',
    'x' => $b64u($ecDetails['ec']['x']), 'y' => $b64u($ecDetails['ec']['y']),
]]];
$jwksClient = new MockHttpClient(static fn (): array => ['status' => 200, 'body' => json_encode($jwks), 'error' => null]);

$goodClaims = ['sub' => '00000000-0000-4000-8000-000000000001', 'iss' => 'https://testproject.supabase.co/auth/v1', 'aud' => 'authenticated', 'exp' => time() + 3600];
$signEc = static function (string $input) use ($ecKey, $derToRaw): string {
    openssl_sign($input, $der, $ecKey, OPENSSL_ALGO_SHA256);
    return $derToRaw($der);
};

AmboCMS\Security\Jwt::resetCache();
$esToken = $makeJwt(['alg' => 'ES256', 'typ' => 'JWT', 'kid' => 'key-one'], $goodClaims, $signEc);
$verified = AmboCMS\Security\Jwt::verify($esToken, $jwksClient);
assertSame('00000000-0000-4000-8000-000000000001', $verified['sub'] ?? null, 'ES256 token signed by the published key is accepted');

// Tampering with the payload must break the signature.
[$h, $p, $s] = explode('.', $esToken);
$forgedPayload = $b64u(json_encode(['sub' => 'attacker', 'iss' => 'https://testproject.supabase.co/auth/v1', 'aud' => 'authenticated', 'exp' => time() + 3600], JSON_THROW_ON_ERROR));
AmboCMS\Security\Jwt::resetCache();
assertSame(null, AmboCMS\Security\Jwt::verify("{$h}.{$forgedPayload}.{$s}", $jwksClient), 'A swapped payload is refused');

// A token from a different key pair, same shape, must not pass.
$otherKey = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
$strangerToken = $makeJwt(['alg' => 'ES256', 'typ' => 'JWT', 'kid' => 'key-one'], $goodClaims, static function (string $input) use ($otherKey, $derToRaw): string {
    openssl_sign($input, $der, $otherKey, OPENSSL_ALGO_SHA256);
    return $derToRaw($der);
});
AmboCMS\Security\Jwt::resetCache();
assertSame(null, AmboCMS\Security\Jwt::verify($strangerToken, $jwksClient), 'A token signed by another key pair is refused');

// Expiry, algorithm downgrade and the unsigned "none" trick.
AmboCMS\Security\Jwt::resetCache();
$expired = $makeJwt(['alg' => 'ES256', 'typ' => 'JWT', 'kid' => 'key-one'], ['sub' => 'u', 'aud' => 'authenticated', 'exp' => time() - 3600], $signEc);
assertSame(null, AmboCMS\Security\Jwt::verify($expired, $jwksClient), 'An expired token is refused');
AmboCMS\Security\Jwt::resetCache();
$noExpiry = $makeJwt(['alg' => 'ES256', 'typ' => 'JWT', 'kid' => 'key-one'], ['sub' => 'u', 'aud' => 'authenticated'], $signEc);
assertSame(null, AmboCMS\Security\Jwt::verify($noExpiry, $jwksClient), 'A token with no expiry is refused');
AmboCMS\Security\Jwt::resetCache();
$unsigned = $b64u(json_encode(['alg' => 'none', 'typ' => 'JWT'], JSON_THROW_ON_ERROR)) . '.' . $b64u(json_encode($goodClaims, JSON_THROW_ON_ERROR)) . '.';
assertSame(null, AmboCMS\Security\Jwt::verify($unsigned, $jwksClient), 'alg "none" is refused');
AmboCMS\Security\Jwt::resetCache();
$wrongIssuer = $makeJwt(['alg' => 'ES256', 'typ' => 'JWT', 'kid' => 'key-one'], ['sub' => 'u', 'iss' => 'https://someone-else.supabase.co/auth/v1', 'aud' => 'authenticated', 'exp' => time() + 3600], $signEc);
assertSame(null, AmboCMS\Security\Jwt::verify($wrongIssuer, $jwksClient), 'A token issued by another project is refused');

// The shared-secret projects still work.
putenv('SUPABASE_JWT_SECRET=a-very-long-test-signing-secret-value');
unset($_ENV['SUPABASE_JWT_SECRET']);
$hsToken = $makeJwt(['alg' => 'HS256', 'typ' => 'JWT'], $goodClaims, static fn (string $input): string => hash_hmac('sha256', $input, 'a-very-long-test-signing-secret-value', true));
assertSame('00000000-0000-4000-8000-000000000001', (AmboCMS\Security\Jwt::verify($hsToken) ?? [])['sub'] ?? null, 'HS256 token signed with the shared secret is accepted');
$hsForged = $makeJwt(['alg' => 'HS256', 'typ' => 'JWT'], $goodClaims, static fn (string $input): string => hash_hmac('sha256', $input, 'not-the-secret', true));
assertSame(null, AmboCMS\Security\Jwt::verify($hsForged), 'HS256 token signed with the wrong secret is refused');
putenv('SUPABASE_JWT_SECRET=');

// A JWKS the project has rotated: the old cached copy must not lock out a new key.
AmboCMS\Security\Jwt::resetCache();
$rotatedKey = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
$rotatedDetails = openssl_pkey_get_details($rotatedKey);
$serveCount = 0;
$rotatingClient = new MockHttpClient(static function () use (&$serveCount, $jwks, $rotatedDetails, $b64u): array {
    $serveCount++;
    $body = $serveCount === 1 ? $jwks : ['keys' => [[
        'kty' => 'EC', 'crv' => 'P-256', 'kid' => 'key-two', 'alg' => 'ES256',
        'x' => $b64u($rotatedDetails['ec']['x']), 'y' => $b64u($rotatedDetails['ec']['y']),
    ]]];
    return ['status' => 200, 'body' => json_encode($body), 'error' => null];
});
$rotatedToken = $makeJwt(['alg' => 'ES256', 'typ' => 'JWT', 'kid' => 'key-two'], $goodClaims, static function (string $input) use ($rotatedKey, $derToRaw): string {
    openssl_sign($input, $der, $rotatedKey, OPENSSL_ALGO_SHA256);
    return $derToRaw($der);
});
assertTrue((AmboCMS\Security\Jwt::verify($rotatedToken, $rotatingClient) ?? [])['sub'] === $goodClaims['sub'], 'An unknown key id triggers one refetch, so a rotated key works');
AmboCMS\Security\Jwt::resetCache();
putenv('SUPABASE_URL=');


// ---------------------------------------------------------------------------
// First login: activation codes, throttling, and what each failure reveals
// ---------------------------------------------------------------------------
if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $adb2 = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $adb2->exec('CREATE TABLE profiles (id TEXT PRIMARY KEY, full_name TEXT, institutional_id TEXT, role TEXT, department TEXT,
        email TEXT, telegram_chat_id TEXT, auth_email TEXT, auth_user_id TEXT, activated_at TEXT, must_change_password INTEGER DEFAULT 1, temp_password TEXT, is_active INTEGER DEFAULT 1)');
    $adb2->exec('CREATE TABLE activation_codes (id INTEGER PRIMARY KEY AUTOINCREMENT, profile_id TEXT, code_hash TEXT, issued_by TEXT,
        issued_at TEXT, expires_at TEXT, used_at TEXT, attempts INTEGER DEFAULT 0, delivered_to TEXT)');
    $adb2->exec('CREATE TABLE password_reset_tokens (id INTEGER PRIMARY KEY AUTOINCREMENT, profile_id TEXT, code_hash TEXT,
        requested_at TEXT, expires_at TEXT, used_at TEXT, attempts INTEGER DEFAULT 0, delivered_to TEXT)');
    $adb2->exec('CREATE TABLE auth_attempts (id INTEGER PRIMARY KEY AUTOINCREMENT, identifier TEXT, kind TEXT, succeeded INTEGER, attempted_at TEXT)');
    $adb2->exec('CREATE TABLE admin_audit_log (id INTEGER PRIMARY KEY AUTOINCREMENT, actor_uuid TEXT, actor_role TEXT, action TEXT,
        target_type TEXT, target_id TEXT, details TEXT, created_at TEXT)');

    // A stand-in for Supabase Auth: remembers passwords instead of calling out.
    $fakeAuth = new class implements AmboCMS\Auth\AuthDirectory {
        /** @var array<string, string> user id => login address */
        public array $emailById = [];
        /** @var array<string, string> user id => password */
        public array $byId = [];
        public function createUser(string $email, string $password, array $metadata = []): string
        {
            $id = 'auth-' . count($this->emailById);
            $this->emailById[$id] = $email;
            $this->byId[$id] = $password;
            return $id;
        }
        public function setPassword(string $userId, string $password): void
        {
            $this->byId[$userId] = $password;
        }
        public function signIn(string $email, string $password): ?array
        {
            $userId = array_search($email, $this->emailById, true);
            if ($userId === false || ($this->byId[$userId] ?? null) !== $password) {
                return null;
            }
            return ['access_token' => 'token-for-' . $userId, 'refresh_token' => 'r', 'expires_at' => time() + 3600, 'user_id' => $userId];
        }
    };

    // A profile and its login are created together, and share one id.
    $addPerson = static function (PDO $db, object $auth, string $id, string $sid, string $role, string $dept, string $tgChatId = '5550001'): void {
        $email = AmboCMS\Auth\SupabaseAuthAdmin::authEmailFor($sid);
        // The login has an id of its own; the profile records which login belongs to it.
        $loginId = 'login-' . $id;
        $auth->emailById[$loginId] = $email;
        $db->prepare('INSERT INTO profiles (id, full_name, institutional_id, role, department, telegram_chat_id, auth_email, auth_user_id)
                      VALUES (:id, :n, :sid, :r, :d, :tg, :ae, :au)')
           ->execute(['id' => $id, 'n' => 'Person ' . $id, 'sid' => $sid, 'r' => $role, 'd' => $dept, 'tg' => $tgChatId, 'ae' => $email, 'au' => $loginId]);
    };
    $addPerson($adb2, $fakeAuth, 'p-stu', 'ugr/12345/16', 'student', 'Information Technology');
    $addPerson($adb2, $fakeAuth, 'p-tch', 'FAC/4891/08', 'teacher', 'Information Technology');
    $addPerson($adb2, $fakeAuth, 'p-pres', 'EXEC/0001/01', 'president', 'Office of the President');
    $addPerson($adb2, $fakeAuth, 'p-cs-stu', 'ugr/77777/16', 'student', 'Computer Science');
    $addPerson($adb2, $fakeAuth, 'p-sys', 'ICT/0007/10', 'sysadmin', 'ICT Directorate');

    $activation = new AmboCMS\Auth\AccountActivation($adb2, $fakeAuth);
    $sysadmin = ['id' => 'p-sys', 'role' => 'sysadmin', 'department' => 'ICT Directorate'];
    $hodIt = ['id' => 'p-hod', 'role' => 'hod', 'department' => 'Information Technology'];

    $expect(fn () => $activation->issueFirstAdministratorTemporaryPassword('p-tch'), 403, 'Bootstrap temporary password only applies to sysadmin');
    $bootTemp = $activation->issueFirstAdministratorTemporaryPassword('p-sys');
    $bootLogin = $activation->login('ICT/0007/10', $bootTemp['password']);
    assertTrue($bootLogin['must_change_password'] === true, 'First sysadmin temporary password works for login.html and flags password change');

    // Who may start whose account
    $expect(fn () => $activation->issueCode($hodIt, 'p-cs-stu', 'telegram'), 403, 'A HoD cannot start an account in another department');
    $expect(fn () => $activation->issueCode($hodIt, 'p-pres', 'telegram'), 403, 'A HoD cannot issue a code for the President');
    $expect(fn () => $activation->issueCode($sysadmin, 'p-pres', 'screen'), 422, 'A code for a judging role never goes to the issuer\'s screen');
    $expect(fn () => $activation->issueCode($sysadmin, 'nobody', 'telegram'), 404, 'Unknown account');
    $expect(fn () => $activation->issueCode($hodIt, 'p-stu', 'sms'), 422, 'SMS delivery is no longer supported');

    $issued = $activation->issueCode($hodIt, 'p-stu', 'telegram');
    assertTrue(preg_match('/^[0-9A-HJKMNP-TV-Z]{5}-[0-9A-HJKMNP-TV-Z]{5}$/', $issued['code']) === 1, 'The code is ten readable characters in two groups');
    assertSame('Telegram', $issued['delivered_to'], 'The audit trail records delivery channel');
    $stored = $adb2->query('SELECT code_hash FROM activation_codes WHERE used_at IS NULL')->fetch();
    assertTrue($stored['code_hash'] !== $issued['code'], 'Only the hash of the code is stored');
    assertTrue(in_array('activation_code_issued', array_column($adb2->query('SELECT action FROM admin_audit_log')->fetchAll(), 'action'), true), 'Issuing a code is logged');

    // Redeeming it with the updated password policy (min 8, number, capital letter, special char)
    $expect(fn () => $activation->activate('ugr/12345/16', $issued['code'], 'Ab1!567'), 422, 'A password shorter than 8 chars is refused');
    $expect(fn () => $activation->activate('ugr/12345/16', $issued['code'], 'Abcdefg!'), 422, 'A password without a number is refused');
    $expect(fn () => $activation->activate('ugr/12345/16', $issued['code'], 'abcdef1!'), 422, 'A password without a capital letter is refused');
    $expect(fn () => $activation->activate('ugr/12345/16', $issued['code'], 'Abcdef12'), 422, 'A password without a special character is refused');
    $expect(fn () => $activation->activate('ugr/12345/16', $issued['code'], 'ugr/12345/16'), 422, 'A password that is just the ID is refused');
    $expect(fn () => $activation->activate('ugr/12345/16', 'AAAAA-BBBBB', 'Strong@1'), 401, 'A wrong code is refused');
    $expect(fn () => $activation->activate('ugr/99999/16', $issued['code'], 'Strong@1'), 401, 'An unknown ID gets the same answer as a wrong code');

    $done = $activation->activate('ugr/12345/16', strtolower(str_replace('-', ' ', $issued['code'])), 'Strong@1');
    assertSame('student', $done['user']['role'], 'Activation signs the person in with their real role');
    assertTrue(!isset($done['user']['auth_email']), 'The internal login address is never sent to the browser');
    assertTrue($fakeAuth->byId['login-p-stu'] === 'Strong@1', 'The chosen password is set on the login, not stored here');
    assertSame(0, (int) $adb2->query("SELECT COUNT(*) AS n FROM activation_codes WHERE profile_id = 'p-stu' AND used_at IS NULL")->fetch()['n'], 'The code is spent');
    $expect(fn () => $activation->activate('ugr/12345/16', $issued['code'], 'Strong@2'), 401, 'The same code cannot be used twice');

    // Signing in afterwards
    $signedIn = $activation->login('UGR/12345/16', 'Strong@1');
    assertSame('token-for-login-p-stu', $signedIn['session']['access_token'], 'The ID is matched whatever its case');
    $expect(fn () => $activation->login('ugr/12345/16', 'wrong-password-here'), 401, 'A wrong password is refused');

    // Paper-based temporary password flow & enforced change on login
    $issuedTemp = $activation->issueTemporaryPassword($sysadmin, 'p-tch', 'screen');
    assertTrue(strlen($issuedTemp['password']) >= 8, 'Generated temporary password meets minimum length');
    $tempLogin = $activation->login('FAC/4891/08', $issuedTemp['password']);
    assertTrue($tempLogin['must_change_password'] === true, 'Logging in with a temporary password flags must_change_password');
    $expect(fn () => $activation->changePassword(['id' => 'p-tch', 'role' => 'teacher'], 'weakpass', $issuedTemp['password']), 422, 'Forced password change enforces policy');
    $changed = $activation->changePassword(['id' => 'p-tch', 'role' => 'teacher'], 'Teacher#99', $issuedTemp['password']);
    assertTrue($changed['must_change_password'] === false, 'Changing password clears must_change_password');
    $afterChangeLogin = $activation->login('FAC/4891/08', 'Teacher#99');
    assertTrue($afterChangeLogin['must_change_password'] === false, 'Subsequent login no longer forces password change');

    // A new code retires the old one
    $first = $activation->issueCode($sysadmin, 'p-tch', 'screen');
    $second = $activation->issueCode($sysadmin, 'p-tch', 'screen');
    assertSame(1, (int) $adb2->query("SELECT COUNT(*) AS n FROM activation_codes WHERE profile_id = 'p-tch' AND used_at IS NULL")->fetch()['n'], 'Only one code is ever live for a person');
    $expect(fn () => $activation->activate('FAC/4891/08', $first['code'], 'Strong@1'), 401, 'Issuing a new code kills the previous one');

    // Guessing at a code burns it; guessing at an account pauses it
    $adb2->exec("DELETE FROM auth_attempts");
    $target = $activation->issueCode($sysadmin, 'p-tch', 'screen');
    for ($i = 0; $i < 5; $i++) {
        try { $activation->activate('FAC/4891/08', 'ZZZZZ-ZZZZ' . $i, 'Strong@1'); } catch (DomainException $e) { /* expected */ }
    }
    $expect(fn () => $activation->activate('FAC/4891/08', $target['code'], 'Strong@1'), 401, 'After five wrong guesses even the right code is dead');

    $adb2->exec("DELETE FROM auth_attempts");
    // 3 wrong login attempts per account -> 5-minute pause, with explicit remaining-attempt warnings,
    // and client IP records never double-count against the account's 3 attempts.
    $tryWrong = static function (string $id, string $ip) use ($activation): array {
        try {
            $activation->login($id, 'wrong-password', $ip);
            return [200, ''];
        } catch (DomainException $e) {
            return [$e->getCode(), $e->getMessage()];
        }
    };
    [$c1, $m1] = $tryWrong('ugr/12345/16', '10.0.0.5');
    assertSame(401, $c1, '1st wrong login returns 401');
    assertTrue(str_contains($m1, '2 attempts left') && str_contains($m1, '5-minute'), '1st wrong login warns 2 attempts left');
    [$c2, $m2] = $tryWrong('ugr/12345/16', '10.0.0.5');
    assertSame(401, $c2, '2nd wrong login returns 401 even with client IP (no double-counting)');
    assertTrue(str_contains($m2, '1 attempt left') && str_contains($m2, '5-minute'), '2nd wrong login warns 1 attempt left');
    // Successful login before the 3rd strike resets the failure streak.
    $okReset = $activation->login('ugr/12345/16', 'Strong@1', '10.0.0.5');
    assertTrue(!empty($okReset['session']['access_token']), 'Right password on 3rd try succeeds');
    [$cAfterOk, $mAfterOk] = $tryWrong('ugr/12345/16', '10.0.0.5');
    assertSame(401, $cAfterOk, 'After successful login, wrong try starts fresh at 2 left');
    assertTrue(str_contains($mAfterOk, '2 attempts left'), 'Counter reset after successful login');
    $tryWrong('ugr/12345/16', '10.0.0.5'); // 2nd wrong -> 1 left
    [$c3, $m3] = $tryWrong('ugr/12345/16', '10.0.0.5'); // 3rd wrong -> 5-min lock
    assertSame(429, $c3, '3rd wrong login locks the account immediately');
    assertTrue(str_contains($m3, '5 minutes'), 'Lockout message states 5-minute wait');
    $expect(fn () => $activation->login('ugr/12345/16', 'Strong@1', '10.0.0.5'), 429, 'Repeated failures pause the account, even for the right password');

    // The login address is derived, stable, and does not collide on punctuation alone
    assertSame(
        AmboCMS\Auth\SupabaseAuthAdmin::authEmailFor('ugr/12345/16'),
        AmboCMS\Auth\SupabaseAuthAdmin::authEmailFor('UGR/12345/16 '),
        'The same ID always maps to the same login address'
    );
    assertTrue(
        AmboCMS\Auth\SupabaseAuthAdmin::authEmailFor('ugr/12345/16') !== AmboCMS\Auth\SupabaseAuthAdmin::authEmailFor('ugr-12345-16'),
        'Two IDs differing only in punctuation get different login addresses'
    );
    assertTrue(str_ends_with(AmboCMS\Auth\SupabaseAuthAdmin::authEmailFor('ugr/12345/16'), '.invalid'), 'Login addresses sit in reserved space, so no mail can ever go there');

    // Self-service forgot/reset password via registered email + voluntary changePassword guard
    $adb2->exec("DELETE FROM auth_attempts");
    $adb2->exec("UPDATE profiles SET email = 'abebe.k@student.ambou.edu.et', must_change_password = 0 WHERE id = 'p-stu'");

    // Voluntary changePassword requires current_password once must_change_password is false
    $expect(fn () => $activation->changePassword(['id' => 'p-stu', 'role' => 'student'], 'Student#99', null), 422, 'Voluntary password change requires current password');
    $expect(fn () => $activation->changePassword(['id' => 'p-stu', 'role' => 'student'], 'Student#99', 'WrongOld#1'), 401, 'Voluntary password change verifies current password');
    $voluntary = $activation->changePassword(['id' => 'p-stu', 'role' => 'student'], 'Student#99', 'Strong@1');
    assertTrue($voluntary['must_change_password'] === false, 'Voluntary password change succeeds with current password');

    // Forgot password: unknown / no-email accounts return sent=false without throwing or minting tokens
    $expect(fn () => $activation->requestPasswordReset('   ', '10.0.0.9'), 422, 'Empty ID rejected on forgot password');
    $unknownReq = $activation->requestPasswordReset('ugr/99999/16', '10.0.0.9');
    assertSame(false, $unknownReq['sent'], 'Unknown ID does not mint a reset token');
    $noEmailReq = $activation->requestPasswordReset('ugr/77777/16', '10.0.0.9');
    assertSame(false, $noEmailReq['sent'], 'Account without registered email does not mint a reset token');

    // Registered email account gets a 10-char code hashed in password_reset_tokens
    $resetReq1 = $activation->requestPasswordReset('UGR/12345/16', '10.0.0.9');
    assertSame(true, $resetReq1['sent'], 'Registered email account mints reset token');
    assertSame('ab***@student.ambou.edu.et', $resetReq1['delivered_to'], 'Audit destination masks email address');
    assertTrue(preg_match('/^[0-9A-HJKMNP-TV-Z]{5}-[0-9A-HJKMNP-TV-Z]{5}$/', (string) $resetReq1['code']) === 1, 'Reset code uses 10-char readable alphabet');
    $storedReset = $adb2->query('SELECT code_hash FROM password_reset_tokens WHERE used_at IS NULL')->fetch();
    assertTrue($storedReset && $storedReset['code_hash'] !== $resetReq1['code'], 'Only hash of reset code is stored');

    // Second request retires the first one
    $resetReq2 = $activation->requestPasswordReset('ugr/12345/16', '10.0.0.9');
    assertSame(1, (int) $adb2->query("SELECT COUNT(*) AS n FROM password_reset_tokens WHERE profile_id = 'p-stu' AND used_at IS NULL")->fetch()['n'], 'Only one live reset token per profile');
    $expect(fn () => $activation->resetPassword('ugr/12345/16', (string) $resetReq1['code'], 'ResetPass#1', '10.0.0.9'), 401, 'Superseded reset code is rejected');

    // Policy failure with valid code returns 422 without burning the code
    $expect(fn () => $activation->resetPassword('ugr/12345/16', (string) $resetReq2['code'], 'weak', '10.0.0.9'), 422, 'Reset enforces password complexity');
    $resetDone = $activation->resetPassword('ugr/12345/16', strtolower(str_replace('-', ' ', (string) $resetReq2['code'])), 'ResetPass#1', '10.0.0.9');
    assertSame('student', $resetDone['user']['role'], 'Password reset signs user in');
    assertTrue($resetDone['user']['must_change_password'] === false, 'Password reset clears must_change_password');
    $expect(fn () => $activation->resetPassword('ugr/12345/16', (string) $resetReq2['code'], 'ResetPass#2', '10.0.0.9'), 401, 'Reset code is single-use');
    assertTrue(!empty($activation->login('ugr/12345/16', 'ResetPass#1', '10.0.0.9')['session']['access_token']), 'User can sign in with reset password');

    // 3rd request within 15 minutes works, 4th is throttled (429)
    $resetReq3 = $activation->requestPasswordReset('ugr/12345/16', '10.0.0.9');
    assertSame(true, $resetReq3['sent'], '3rd forgot-password request within window allowed');
    $expect(fn () => $activation->requestPasswordReset('ugr/12345/16', '10.0.0.9'), 429, '4th forgot-password request within 15 minutes is throttled');

    // 5 wrong code guesses burn the live reset token
    $adb2->exec("DELETE FROM auth_attempts WHERE kind = 'reset'");
    for ($i = 0; $i < 5; $i++) {
        try { $activation->resetPassword('ugr/12345/16', 'ZZZZZ-ZZZZ' . $i, 'ResetPass#9', '10.0.0.9'); } catch (DomainException $e) { /* expected */ }
    }
    $expect(fn () => $activation->resetPassword('ugr/12345/16', (string) $resetReq3['code'], 'ResetPass#9', '10.0.0.9'), 401, 'Reset token burns after 5 wrong guesses');
    $expect(fn () => $activation->resetPassword('ugr/12345/16', (string) $resetReq3['code'], 'ResetPass#9', '10.0.0.9'), 429, '6+ failed reset attempts trigger 15-minute throttle');

    // Password reset email renders cleanly in HTML and plain text
    $resetMail = [
        'subject' => 'Reset your Ambo CMS password',
        'heading' => 'Reset your password',
        'lead' => 'Hello Person p-stu, someone asked to reset the password for your Ambo University CMS account (ugr/12345/16).',
        'body' => ["Your one-time reset code is: {$resetReq3['code']}", 'This code works once and expires in 30 minutes.'],
        'details' => ['Institutional ID' => 'ugr/12345/16', 'Reset code' => $resetReq3['code']],
        'next' => 'Use the button below to choose a new password.',
        'action' => ['label' => 'Choose a new password', 'url' => 'https://ambo-cms.vercel.app/login.html?reset=' . rawurlencode((string) $resetReq3['code']) . '&id=ugr%2F12345%2F16'],
        'footer' => 'Ignore this email if you did not ask for it.',
    ];
    assertTrue(str_contains(NotificationRenderer::emailHtml($resetMail), (string) $resetReq3['code']) && str_contains(NotificationRenderer::emailText($resetMail), (string) $resetReq3['code']), 'Password reset email renders reset code in HTML and text');
}


// ---------------------------------------------------------------------------
// Nobody decides an appeal against their own decision
// ---------------------------------------------------------------------------
if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $cdb = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $cdb->exec('CREATE TABLE student_conduct_cases (id TEXT PRIMARY KEY, student_uuid TEXT, warning_ids TEXT, status TEXT,
        opened_at TEXT, penalty TEXT, legal_basis TEXT, decided_by TEXT, decided_at TEXT, appeal_deadline_at TEXT,
        appeal_grounds TEXT, appeal_decision TEXT, appeal_decided_by TEXT, appeal_decided_at TEXT)');
    $cdb->exec('CREATE TABLE student_warnings (id TEXT PRIMARY KEY, student_uuid TEXT, complaint_id TEXT, facts TEXT,
        proof_attachment_id TEXT, issued_by TEXT, issued_at TEXT, appeal_deadline_at TEXT, status TEXT, decided_by TEXT,
        confirmed_at TEXT, expires_at TEXT)');
    $cdb->exec('CREATE TABLE profiles (id TEXT PRIMARY KEY, full_name TEXT, institutional_id TEXT, department TEXT)');
    $cdb->exec("INSERT INTO profiles VALUES
        ('u-stu-1', 'Abebe Kebede', 'ugr/12345/16', 'Information Technology'),
        ('u-stu-2', 'Bontu Tadesse', 'ugr/18102/16', 'Information Technology'),
        ('u-pre-1', 'Prof. Bayisa', 'EXEC/0001/01', 'Office of the President'),
        ('u-pre-2', 'Prof. Tesfaye', 'EXEC/0002/01', 'Office of the President')");
    $cdb->exec("INSERT INTO student_warnings (id, student_uuid, complaint_id, facts, issued_at, status, decided_by, confirmed_at, expires_at) VALUES
        ('w-1', 'u-stu-1', 'CMP-401', 'Verified register contradicted claim.', '2026-11-01T10:00:00Z', 'confirmed', 'u-vpa-1', '2026-11-08T10:00:00Z', '2099-11-08T10:00:00Z'),
        ('w-2', 'u-stu-1', 'CMP-402', 'Exam booklet was blank on item 3.', '2026-11-15T10:00:00Z', 'confirmed', 'u-pre-1', '2026-11-22T10:00:00Z', '2099-11-22T10:00:00Z')");
    $cdb->exec("INSERT INTO student_conduct_cases (id, student_uuid, warning_ids, status, opened_at, penalty, legal_basis, appeal_grounds)
        VALUES ('cc-1', 'u-stu-1', 'w-1,w-2', 'appealed', '2026-11-23T10:00:00Z', 'Written warning', 'Senate Legislation art. 12', 'I did not lie.')");

    $conduct = new AmboCMS\Discipline\StudentConduct($cdb);
    $reasons = str_repeat('The committee weighed the evidence. ', 2);

    // Listing & isolation for StudentConduct UI endpoints
    foreach (['hod', 'teacher', 'vpaa', 'gender', 'sysadmin'] as $badRole) {
        $expectCode(fn () => $conduct->listForUser(['id' => 'u-x', 'role' => $badRole]), 403, "{$badRole} cannot view student conduct cases");
    }
    $pre1List = $conduct->listForUser(['id' => 'u-pre-1', 'role' => 'president']);
    assertSame(1, count($pre1List), 'President sees student conduct cases');
    assertSame('Abebe Kebede', $pre1List[0]['student_name'] ?? null, 'Hydrated conduct case includes student name');
    assertSame(2, count($pre1List[0]['warnings'] ?? []), 'Hydrated conduct case embeds linked warnings');
    assertSame(false, $pre1List[0]['can_president_decide'] ?? null, 'can_president_decide is false when President confirmed an underlying warning');

    $pre2List = $conduct->listForUser(['id' => 'u-pre-2', 'role' => 'president']);
    assertSame(true, $pre2List[0]['can_president_decide'] ?? null, 'can_president_decide is true when President had no part in warnings');

    assertSame(0, count($conduct->listForUser(['id' => 'u-stu-2', 'role' => 'student'])), 'Another student sees no conduct cases');
    assertSame(null, $conduct->findForUser('cc-1', ['id' => 'u-stu-2', 'role' => 'student']), 'Another student cannot open cc-1 directly');
    $stuList = $conduct->listForUser(['id' => 'u-stu-1', 'role' => 'student']);
    assertSame('cc-1', $stuList[0]['id'] ?? null, 'Target student sees their own conduct case');
    $stuWarnings = $conduct->warningsForStudent('u-stu-1');
    assertSame(2, count($stuWarnings), 'Student warning ledger returns both warnings');
    assertTrue(!empty($stuWarnings[0]['is_active']), 'Unexpired confirmed warning is marked active');

    // The President confirmed warning w-2, so this appeal is not theirs to hear.
    $expectCode(
        fn () => $conduct->decideAppeal(['id' => 'u-pre-1', 'role' => 'president'], 'cc-1', 'upheld', $reasons),
        403,
        'Whoever confirmed a warning cannot then decide the appeal against the case it caused'
    );

    // A President who had no hand in the warnings decides it normally.
    $decided = $conduct->decideAppeal(['id' => 'u-pre-2', 'role' => 'president'], 'cc-1', 'overturned', $reasons);
    assertSame('overturned', $decided['status'] ?? null, 'A President with no part in the warnings decides the appeal');
}

// ---------------------------------------------------------------------------
// Email reaches a student for decisions only; Telegram still carries every step
// ---------------------------------------------------------------------------
$sm = AmboCMS\Workflow\ComplaintStateMachine::class;

foreach (['endorse_grade', 'decline_complaint', 'mark_false_complaint', 'promulgate_decree', 'vpaa_determination'] as $decision) {
    assertTrue($sm::isDecisionAction($decision), "{$decision} closes the case, so the student is emailed");
}
foreach (['assign_teacher', 'teacher_respond', 'request_revision', 'refer_to_dc', 'schedule_hearing',
          'submit_dc_recommendation', 'record_council_resolution', 'remand_dc', 'escalate_vpaa',
          'return_to_hod', 'file_appeal', 'withdraw'] as $step) {
    assertTrue(!$sm::isDecisionAction($step), "{$step} is a step, not a decision, so it sends no email");
}
assertTrue(!$sm::isDecisionAction('no_such_action'), 'An unknown action never counts as a decision');

// Every action that lands on resolved or declined must be covered, so that an
// action added later cannot silently stop emailing the student their decision.
$table = (new ReflectionClass($sm))->getConstant('TRANSITIONS');
foreach ($table as $action => $spec) {
    $closes = in_array($spec['to'] ?? '', ['resolved', 'declined'], true);
    assertSame($closes, $sm::isDecisionAction($action), "isDecisionAction agrees with the transition table for {$action}");
}

// The notifier must honour sendEmail: false even when the recipient has email on.
$spy = new class implements AmboCMS\Http\HttpClientInterface {
    /** @var array<int, string> */
    public array $urls = [];

    public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 10): array
    {
        $this->urls[] = $url;
        return ['status' => 201, 'body' => '{"messageId":"spy-1"}', 'error' => null];
    }
};
putenv('BREVO_API_KEY=test-key-not-a-secret');
$recipient = ['id' => 'u-stu-9', 'role' => 'student', 'full_name' => 'Test Student',
    'email' => 'student@example.com', 'notify_email' => true];
$case = ['id' => 'AMB-7K3Q-X9PD', 'track' => 'academic', 'course' => 'Maths 101', 'status' => 'pending'];

$dispatcher = new AmboCMS\Notifications\NotificationDispatcher(null, $spy);
$stepContent = NotificationRenderer::render(NotificationMessages::build('assign_teacher', 'student', $case), $case['id']);
$dispatcher->notifyWithContent($recipient, $case['id'], 'assign_teacher', $stepContent, sendEmail: false);
assertSame([], $spy->urls, 'A step sends no email to the student even with email switched on');

$decisionContent = NotificationRenderer::render(NotificationMessages::build('endorse_grade', 'student', ['status' => 'resolved'] + $case), $case['id']);
$dispatcher->notifyWithContent($recipient, $case['id'], 'endorse_grade', $decisionContent, sendEmail: true);
assertSame(1, count($spy->urls), 'A decision does send the student one email');
assertTrue(str_contains($spy->urls[0] ?? '', 'api.brevo.com'), 'Email goes out through Brevo');
putenv('BREVO_API_KEY');

// ---- Email: Gmail over SMTP, missing settings, and who is told what ----

final class FakeSmtp implements AmboCMS\Mail\SmtpConnection
{
    /** @var string[] */
    public array $written = [];
    public int $opened = 0;
    /** @var string[] */
    private array $replies = [];
    private string $step = '';

    public function __construct(private readonly string $goodPassword = 'abcdefghijklmnop')
    {
    }

    public function open(string $host, int $port, bool $implicitTls, int $timeoutSeconds): void
    {
        $this->opened++;
        $this->replies = ['220 smtp.gmail.com ESMTP ready'];
    }

    public function startTls(): void
    {
    }

    public function write(string $data): void
    {
        $this->written[] = $data;
        $cmd = rtrim($data, "\r\n");
        if ($this->step === 'user') {
            $this->step = 'pass';
            $this->replies[] = '334 UGFzc3dvcmQ6';
            return;
        }
        if ($this->step === 'pass') {
            $this->step = '';
            $this->replies[] = base64_decode($cmd) === $this->goodPassword ? '235 2.7.0 Accepted' : '535 5.7.8 Username and Password not accepted';
            return;
        }
        if (str_ends_with($data, "\r\n.\r\n")) {
            $this->replies[] = '250 2.0.0 OK 1700000000 gsmtp';
            return;
        }
        $verb = strtoupper(strtok($cmd, ' :') ?: '');
        match ($verb) {
            'EHLO' => array_push($this->replies, '250-smtp.gmail.com at your service', '250-AUTH LOGIN PLAIN', '250 SMTPUTF8'),
            'AUTH' => [$this->step = 'user', $this->replies[] = '334 VXNlcm5hbWU6'],
            'MAIL', 'RCPT', 'RSET' => $this->replies[] = '250 OK',
            'DATA' => $this->replies[] = '354 Go ahead',
            'QUIT' => $this->replies[] = '221 Bye',
            default => $this->replies[] = '500 Unknown',
        };
    }

    public function readLine(): string
    {
        return array_shift($this->replies) ?? '';
    }

    public function close(): void
    {
    }

    public function message(): string
    {
        foreach ($this->written as $w) {
            if (str_ends_with($w, "\r\n.\r\n")) {
                return $w;
            }
        }
        return '';
    }
}

$smtpConfig = ['host' => 'smtp.gmail.com', 'port' => 465, 'username' => 'ambocms.notify@gmail.com', 'password' => 'abcdefghijklmnop', 'encryption' => 'ssl'];
$fake = new FakeSmtp();
$mailer = new AmboCMS\Mail\SmtpMailer($smtpConfig, $fake);
$r1 = $mailer->send('ambocms.notify@gmail.com', 'Ambo University Complaints', 'abebe@gmail.com', 'Abebe', "Decision\r\nBcc: spy@evil.example", '<p>Hello</p>', 'Hello');
assertSame('sent', $r1['status'], 'Gmail SMTP: email sent');
$msg = $fake->message();
assertTrue(str_contains($msg, 'From: "Ambo University Complaints" <ambocms.notify@gmail.com>'), 'Gmail SMTP: sender name and address');
assertTrue(!str_contains($msg, "\r\nBcc:"), 'A line break in a subject cannot add a header');
assertTrue(str_contains($msg, 'Content-Type: multipart/alternative'), 'Text and HTML versions are both sent');
assertTrue(in_array(base64_encode('ambocms.notify@gmail.com') . "\r\n", $fake->written, true), 'Signs in with the Gmail address');
$r2 = $mailer->send('ambocms.notify@gmail.com', 'Ambo University Complaints', 'hana@gmail.com', 'ሀና', 'የቅሬታ ውሳኔ', '<p>ሰላም</p>', 'ሰላም');
assertSame('sent', $r2['status'], 'Second email in the same request');
assertSame(1, $fake->opened, 'One connection is reused for several emails');
assertTrue(str_contains($fake->message() . implode('', $fake->written), '=?UTF-8?B?'), 'Amharic subject and name are encoded');
$mailer->disconnect();
assertSame("QUIT\r\n", end($fake->written), 'Says goodbye to the server');

$badFake = new FakeSmtp('another-password');
$bad = (new AmboCMS\Mail\SmtpMailer($smtpConfig, $badFake))->send('ambocms.notify@gmail.com', 'CMS', 'a@gmail.com', 'A', 'S', '<p>x</p>', 'x');
assertSame('failed', $bad['status'], 'Wrong app password: not sent');
assertTrue(str_contains((string) $bad['error'], 'app password') && !str_contains((string) $bad['error'], 'abcdefghijklmnop'), 'The error explains the app password and never shows it');
$noConn = new FakeSmtp();
$badTo = (new AmboCMS\Mail\SmtpMailer($smtpConfig, $noConn))->send('ambocms.notify@gmail.com', 'CMS', "a@gmail.com\r\nRCPT TO:<x@y.z>", 'A', 'S', '<p>x</p>', 'x');
assertSame('failed', $badTo['status'], 'A recipient address with a line break is refused');
assertSame(0, $noConn->opened, 'Refused before connecting');

// Missing settings: simulated in the demo, an error on the live site.
putenv('MAIL_DRIVER=gmail');
putenv('SMTP_PASSWORD');
putenv('APP_ENV=production');
$live = (new EmailChannel(new MockHttpClient()))->send('a@gmail.com', 'A', 'S', '<p>x</p>');
assertSame('failed', $live['status'], 'Live site: missing Gmail settings are a failure, not a silent success');
assertTrue(str_contains((string) $live['error'], 'SMTP_PASSWORD'), 'The error names the missing setting');
putenv('APP_ENV=demo');
assertSame('simulated', (new EmailChannel(new MockHttpClient()))->send('a@gmail.com', 'A', 'S', '<p>x</p>')['status'], 'Demo: recorded as simulated');
assertSame('smtp', EmailChannel::driver(), 'MAIL_DRIVER=gmail sends over SMTP');
putenv('MAIL_DRIVER=log');

// Every message, for everyone: university words, no internal keys, no student names.
$sample = [
    'id' => 'AMB-7K3Q-X9PD', 'track' => 'academic', 'status' => 'needs_confirmation', 'department' => 'Information Technology', 'course' => 'ITEC3101',
    'student_uuid' => 'u-s1', 'student_name' => 'Seladin Bergecho', 'student_id' => 'ugr/14298/16', 'is_identity_sealed' => true,
    'assigned_teacher_uuid' => 'u-t1', 'assigned_teacher' => 'Mr. Eyuel', 'teacher_reply' => 'Checked.', 'sla_due_at' => '2026-12-10T12:00:00Z',
    'appeal_deadline_at' => '2026-12-14T12:00:00Z', 'decline_reason' => 'The script was marked against the published key.', 'decline_reason_type' => 'not_upheld',
    'admin_remark' => 'Revision requested: Attach the marking rubric.', 'hearing_date' => '2026-12-15', 'dc_recommended_penalty' => 'Formal Written Warning',
    'council_decision' => 'increased', 'council_final_penalty' => '1-Year Suspension', 'final_penalty' => '1-Year Suspension', 'council_resolution_ref' => 'UC/23/2026',
    'remand_reason_code' => 'not_heard', 'academic_determination' => 'The mark stands.', 'is_gender_related' => true, 'message' => 'Private statement',
];
$events = ['created', 'assign_teacher', 'teacher_respond', 'endorse_grade', 'request_revision', 'escalate_vpaa', 'decline_complaint',
    'mark_false_complaint', 'refer_to_dc', 'return_to_hod', 'schedule_hearing', 'submit_dc_recommendation', 'record_council_resolution', 'promulgate_decree',
    'remand_dc', 'vpaa_determination', 'withdraw', 'file_appeal', 'overdue'];
$rendered = 0;
foreach (['academic', 'disciplinary'] as $trk) {
    foreach (['needs_confirmation', 'assigned'] as $st) {
        foreach ($events as $ev) {
            foreach (NotificationMessages::AUDIENCES as $aud) {
                foreach ([['actor_role' => 'hod', 'teacher_was_sent' => true], ['actor_role' => 'president']] as $ctx) {
                    $m = NotificationMessages::build($ev, $aud, ['track' => $trk, 'status' => $st] + $sample, $ctx);
                    if ($m === null) {
                        continue;
                    }
                    $rendered++;
                    $out = NotificationRenderer::render($m, $sample['id']);
                    $all = implode(' ', [$out['subject'], $out['email_html'], $out['email_text'], $out['telegram_html']]);
                    $where = "{$trk}/{$st}/{$ev}/{$aud}";
                    foreach (['Seladin', 'ugr/14298/16', 'Private statement', 'Mr. Eyuel'] as $leak) {
                        assertTrue(!str_contains($all, $leak), "{$where}: never names the student or quotes the statement ({$leak})");
                    }
                    assertTrue(preg_match('/\b(dc_intake|needs_confirmation|remark_panel|academic_appeal|sanction_recommended|council_decided|promulgate|asdc|Safe Harbor)\b/i', $all) !== 1, "{$where}: no internal keys");
                    if ($trk === 'disciplinary') {
                        $lock = $out['subject'] . ' ' . $out['telegram_html'];
                        foreach (array_merge(['Suspension', 'Warning', 'ITEC3101'], $aud === 'student' ? ['hearing', 'Council'] : []) as $secret) {
                            assertTrue(!str_contains($lock, $secret), "{$where}: lock-screen text gives away nothing ({$secret})");
                        }
                        if ($aud === 'teacher') {
                            assertTrue(in_array($ev, ['schedule_hearing', 'promulgate_decree', 'file_appeal'], true), "{$where}: the teacher named in a disciplinary case receives only hearing notices, the final decision, and their own appeal receipt");
                        }
                    }
                    if ($aud === 'teacher' && $trk === 'academic' && isset($m['details']['Student'])) {
                        assertTrue(str_contains($m['details']['Student'], '🔒 Sealed identity'), "{$where}: sealed shows as 🔒 Sealed identity");
                    }
                }
            }
        }
    }
}
assertTrue($rendered > 150, "Every situation has its own message ({$rendered} checked)");
$hearing = NotificationMessages::build('schedule_hearing', 'student', ['track' => 'disciplinary'] + $sample);
assertTrue(str_contains(NotificationRenderer::emailHtml($hearing), 'Tuesday 15 December 2026'), 'The hearing date is in the email body');
$teacherHearing = NotificationMessages::build('schedule_hearing', 'teacher', ['track' => 'disciplinary'] + $sample);
assertTrue($teacherHearing !== null && str_contains(NotificationRenderer::emailHtml($teacherHearing), 'Tuesday 15 December 2026') && str_contains(NotificationRenderer::emailHtml($teacherHearing), 'In person before the Disciplinary Committee'), 'Teacher hearing notice includes date and in-person defense mode');
$declined = NotificationRenderer::render(NotificationMessages::build('decline_complaint', 'student', ['status' => 'declined'] + $sample), $sample['id']);
assertTrue(str_contains($declined['email_html'], 'published key') && str_contains($declined['email_html'], 'appeal'), 'A decline gives the student the facts and how to appeal');
$false = NotificationMessages::build('mark_false_complaint', 'student', $sample);
assertTrue(str_contains($false['heading'], 'false') && $false['notice']['tone'] === 'warning', 'A false-complaint finding says so plainly');
$councilPres = NotificationMessages::build('record_council_resolution', 'president', ['track' => 'disciplinary', 'status' => 'council_decided'] + $sample);
assertTrue($councilPres !== null && str_contains((string) ($councilPres['action']['url'] ?? ''), 'complaint_details.html'), 'Council decision recorded by DC notifies the President');
assertSame(null, NotificationMessages::build('record_council_resolution', 'dc', ['track' => 'disciplinary', 'status' => 'council_decided'] + $sample), 'DC is not notified of its own Council resolution submission');
assertSame(null, NotificationMessages::build('submit_dc_recommendation', 'president', ['track' => 'disciplinary', 'status' => 'sanction_recommended'] + $sample), 'President is not notified before DC records the Council decision');

// Who is told: the real dispatcher on an in-memory database.
if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $ndb = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $ndb->exec('CREATE TABLE profiles (id TEXT PRIMARY KEY, full_name TEXT, role TEXT, department TEXT, email TEXT, notify_email INTEGER DEFAULT 1,
        notify_telegram INTEGER DEFAULT 0, telegram_chat_id TEXT, is_active TEXT DEFAULT \'true\', created_at TEXT)');
    $ndb->exec("INSERT INTO profiles (id, full_name, role, department, email, is_active, created_at) VALUES
        ('u-s0', 'Oldest Student', 'student', 'Information Technology', 's0@gmail.com', 'true', '2020-01-01'),
        ('u-s1', 'Seladin Bergecho', 'student', 'Information Technology', 's1@gmail.com', 'true', '2026-01-01'),
        ('u-v1', 'Dr. Tolera', 'vpaa', 'Office of the VPAA', 'v1@gmail.com', 'true', '2026-01-01'),
        ('u-t1', 'Mr. Eyuel', 'teacher', 'Information Technology', 't1@gmail.com', 'true', '2026-01-01'),
        ('u-t2', 'Mr. Bekele', 'teacher', 'Information Technology', 't2@gmail.com', 'true', '2026-01-01'),
        ('u-h-cs', 'Dr. Lemma', 'hod', 'Computer Science', 'hcs@gmail.com', 'true', '2019-01-01'),
        ('u-h-it', 'Dr. Gemechu', 'hod', 'information technology ', 'hit@gmail.com', 'true', '2026-01-01'),
        ('u-h-old', 'Former Head', 'hod', 'Information Technology', 'hold@gmail.com', 'false', '2018-01-01'),
        ('u-d1', 'Dr. Daniel', 'dc', 'Law', 'd1@gmail.com', 'true', '2026-01-01'),
        ('u-d2', 'Retired Member', 'dc', 'Law', 'd2@gmail.com', 'false', '2026-01-01'),
        ('u-p1', 'Prof. Bayisa', 'president', 'Office', 'p1@gmail.com', 'true', '2026-01-01'),
        ('u-g1', 'Sister Aster', 'gender', 'Gender Directorate', 'g1@gmail.com', 'true', '2026-01-01')");
    $ndb->exec('CREATE TABLE complaints (id TEXT PRIMARY KEY, track TEXT, status TEXT, department TEXT, course TEXT, student_uuid TEXT, student_name TEXT, student_id TEXT,
        is_identity_sealed INTEGER, severity TEXT, assigned_teacher_uuid TEXT, assigned_teacher TEXT, teacher_reply TEXT, handler_role TEXT DEFAULT \'hod\',
        is_gender_related INTEGER DEFAULT 0, sla_due_at TEXT, appeal_deadline_at TEXT, admin_remark TEXT, final_penalty TEXT, council_resolution_ref TEXT, academic_determination TEXT)');
    $ndb->exec("INSERT INTO complaints VALUES ('AMB-7K3Q-X9PD', 'academic', 'pending', 'Information Technology', 'ITEC3101', 'u-s1', 'Seladin Bergecho', 'ugr/14298/16',
        1, 'normal', 'u-t1', 'Mr. Eyuel', NULL, 'hod', 0, '2026-12-10T12:00:00Z', NULL, NULL, NULL, NULL, NULL)");
    $ndb->exec('CREATE TABLE complaint_timeline (id INTEGER PRIMARY KEY, complaint_id TEXT, title TEXT)');
    $ndb->exec('CREATE TABLE notification_outbox (id INTEGER PRIMARY KEY, complaint_id TEXT, recipient_uuid TEXT, channel TEXT, event_type TEXT, recipient_target_masked TEXT,
        payload_json TEXT, status TEXT, provider_message_id TEXT, error_message TEXT, attempts INTEGER, sent_at TEXT, created_at TEXT)');
    // The student follows on Telegram, as most Ambo students do.
    $ndb->exec("UPDATE profiles SET notify_telegram = 1, telegram_chat_id = '5550001' WHERE id = 'u-s1'");
    $nd = new NotificationDispatcher($ndb, new MockHttpClient());
    $studentEmails = static fn (PDO $db, string $event): int => (int) $db->query("SELECT COUNT(*) AS n FROM notification_outbox WHERE recipient_uuid = 'u-s1' AND channel = 'email' AND event_type = '{$event}'")->fetch()['n'];
    $toldFor = static function (PDO $db, string $event): array {
        $st = $db->prepare('SELECT DISTINCT recipient_uuid FROM notification_outbox WHERE event_type = :e ORDER BY recipient_uuid');
        $st->execute(['e' => $event]);
        return array_column($st->fetchAll(), 'recipient_uuid');
    };
    $setCase = static fn (string $sql) => $ndb->exec("UPDATE complaints SET {$sql} WHERE id = 'AMB-7K3Q-X9PD'");
    $case = ['id' => 'AMB-7K3Q-X9PD'];

    $nd->dispatchComplaintCreated($case);
    assertSame(['u-h-it', 'u-s1'], $toldFor($ndb, 'created'), 'New complaint: the student and the Head of its own department only (not another department, not a deactivated Head)');
    assertSame(0, $studentEmails($ndb, 'created'), 'The student\'s receipt goes to Telegram, not email (a step, not a decision)');
    assertSame(1, (int) $ndb->query("SELECT COUNT(*) AS n FROM notification_outbox WHERE recipient_uuid = 'u-h-it' AND channel = 'email'")->fetch()['n'], 'Staff are emailed');

    $hodUser = ['id' => 'u-h-it', 'role' => 'hod', 'name' => 'Dr. Gemechu'];
    $setCase("status = 'assigned'");
    $ndb->exec("INSERT INTO complaint_timeline (complaint_id, title) VALUES ('AMB-7K3Q-X9PD', 'Assigned to Instructor')");
    $nd->dispatchWorkflowTransition($case, 'assign_teacher', $hodUser);
    assertSame(['u-s1', 'u-t1'], $toldFor($ndb, 'assign_teacher'), 'Sent to the teacher: the student and that teacher; the HoD who acted is not told');

    // The endpoint passes the teacher's redacted copy: no student account on it.
    $setCase("status = 'needs_confirmation', teacher_reply = 'Checked against the key.'");
    $redacted = ComplaintStateMachine::redactForRole($ndb->query("SELECT * FROM complaints")->fetch(), 'teacher');
    assertSame(null, $redacted['student_uuid'], '(the teacher\'s copy hides the student)');
    $nd->dispatchWorkflowTransition($redacted, 'teacher_respond', ['id' => 'u-t1', 'role' => 'teacher', 'name' => 'Mr. Eyuel']);
    $told = $toldFor($ndb, 'teacher_respond');
    assertSame(['u-h-it', 'u-s1'], $told, 'Teacher responds on a sealed case: the right student and the HoD are told');
    assertTrue(!in_array('u-s0', $told, true), 'Never "the first student in the database"');

    $setCase("status = 'dc_intake', track = 'disciplinary', is_gender_related = 1, severity = 'serious', admin_remark = 'Referred to the Disciplinary Committee: harassment'");
    $nd->dispatchWorkflowTransition($case, 'refer_to_dc', $hodUser);
    assertSame(['u-d1', 'u-g1', 'u-s1'], $toldFor($ndb, 'refer_to_dc'), 'Referral: student, active Committee members, Gender Directorate; never the teacher concerned');

    $ndb->exec("UPDATE profiles SET role = 'dc' WHERE id = 'u-t2'");
    $setCase("assigned_teacher_uuid = 'u-t2', status = 'dc_hearing'");
    $nd->dispatchOverdue($ndb->query("SELECT * FROM complaints")->fetch());
    assertSame(['u-d1'], $toldFor($ndb, 'overdue'), 'A Committee member named in the case is not told about it');
    $ndb->exec("UPDATE profiles SET role = 'teacher' WHERE id = 'u-t2'");

    // Academic appeals: the VPAA, or the President when the VPAA handled the complaint.
    $setCase("track = 'academic', status = 'academic_appeal', is_gender_related = 0, severity = 'normal', admin_remark = '7-Day Appeal Filed to Vice President for Academic Affairs (VPAA). Grounds: \"Page 3 was not marked.\"'");
    $nd->dispatchWorkflowTransition($case, 'file_appeal', ['id' => 'u-s1', 'role' => 'student', 'name' => 'Seladin Bergecho']);
    assertSame(['u-v1'], $toldFor($ndb, 'file_appeal'), 'A student\'s academic appeal goes to the VPAA (the student who filed it is not told)');
    $setCase("handler_role = 'vpaa'");
    $ndb->exec('DELETE FROM notification_outbox');
    $nd->dispatchWorkflowTransition($case, 'file_appeal', ['id' => 'u-s1', 'role' => 'student', 'name' => 'Seladin Bergecho']);
    assertSame(['u-p1'], $toldFor($ndb, 'file_appeal'), 'The VPAA handled this complaint, so the appeal goes to the President');
    $setCase("status = 'resolved', academic_determination = 'The mark stands.'");
    $nd->dispatchWorkflowTransition($case, 'vpaa_determination', ['id' => 'u-p1', 'role' => 'president', 'name' => 'Prof. Bayisa']);
    assertSame(1, $studentEmails($ndb, 'vpaa_determination'), 'An appeal decision is a decision: the student is emailed');
    $appealMail = json_decode((string) $ndb->query("SELECT payload_json FROM notification_outbox WHERE event_type = 'vpaa_determination' AND recipient_uuid = 'u-v1' AND channel = 'email'")->fetch()['payload_json'], true);
    assertSame('Appeal decided: ITEC3101 (AMB-7K3Q-X9PD)', $appealMail['subject'] ?? null, 'The VPAA who handled it hears the President\'s decision');
    $setCase("handler_role = 'hod', track = 'disciplinary', severity = 'serious'");

    $setCase("assigned_teacher_uuid = 'u-t1', status = 'resolved', final_penalty = '1-Year Suspension'");
    $nd->dispatchWorkflowTransition($case, 'promulgate_decree', ['id' => 'u-p1', 'role' => 'president', 'name' => 'Prof. Bayisa']);
    assertSame(['u-d1', 'u-s1', 'u-t1'], $toldFor($ndb, 'promulgate_decree'), 'Decree: the student, the Committee and the teacher concerned');
    assertSame(1, $studentEmails($ndb, 'promulgate_decree'), 'The final decision is emailed to the student');
    assertSame(0, $studentEmails($ndb, 'refer_to_dc'), 'A referral is a step: no email to the student');
    $teacherSubj = json_decode((string) $ndb->query("SELECT payload_json FROM notification_outbox WHERE event_type = 'promulgate_decree' AND recipient_uuid = 'u-t1'")->fetch()['payload_json'], true)['subject'];
    assertSame('Ambo University: final decision on case AMB-7K3Q-X9PD', $teacherSubj, 'The teacher\'s subject names no penalty');

    $nd->dispatchConductPenaltyRecorded([
        'id' => 'cc-n-1',
        'student_uuid' => 'u-s1',
        'penalty' => 'Written Reprimand',
        'legal_basis' => 'Ambo University Senate Legislation Art. 142',
        'appeal_deadline_at' => '2099-12-20T12:00:00Z',
    ]);
    assertSame(['u-s1'], $toldFor($ndb, 'conduct_penalty_recorded'), 'Conduct penalty notice goes to the student');

    $nd->dispatchConductAppealFiled(['id' => 'cc-n-1', 'student_uuid' => 'u-s1']);
    assertSame(['u-p1'], $toldFor($ndb, 'conduct_appeal_filed'), 'Conduct appeal notice goes to the President');

    $nd->dispatchConductAppealDecided([
        'id' => 'cc-n-1',
        'student_uuid' => 'u-s1',
        'status' => 'changed',
        'penalty' => 'Oral Warning',
        'legal_basis' => 'Ambo University Senate Legislation Art. 142',
    ], 'u-p1');
    assertSame(['u-d1', 'u-s1'], $toldFor($ndb, 'conduct_appeal_decided'), 'Conduct appeal outcome goes to the student and Disciplinary Committee');

    foreach ($ndb->query('SELECT payload_json FROM notification_outbox')->fetchAll() as $row) {
        assertTrue(!str_contains($row['payload_json'], 'Seladin'), 'No logged notice names the student');
    }
    assertSame(0, (int) $ndb->query("SELECT COUNT(*) AS n FROM notification_outbox WHERE status NOT IN ('simulated', 'sent')")->fetch()['n'], 'Every notice went out');
}
putenv('MAIL_DRIVER');

// ---------------------------------------------------------------------------
// Related-case linking (Primary Case + Linked Companion Cases)
// ---------------------------------------------------------------------------
if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $ldb = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $ldb->exec('CREATE TABLE profiles (id TEXT PRIMARY KEY, full_name TEXT, role TEXT, department TEXT, is_active TEXT DEFAULT \'true\')');
    $ldb->exec("INSERT INTO profiles VALUES
        ('u-s1', 'Abebe Kebede', 'student', 'Information Technology', 'true'),
        ('u-s2', 'Bontu Tadesse', 'student', 'Information Technology', 'true'),
        ('u-t1', 'Mr. Eyuel', 'teacher', 'Information Technology', 'true'),
        ('u-h1', 'Dr. Gemechu', 'hod', 'Information Technology', 'true'),
        ('u-dc1', 'Dr. Daniel', 'dc', 'Law', 'true'),
        ('u-p1', 'Prof. Bayisa', 'president', 'Office', 'true')");
    $ldb->exec('CREATE TABLE complaints (
        id TEXT PRIMARY KEY, student_uuid TEXT, student_name TEXT, student_id TEXT,
        department TEXT, course TEXT, category TEXT, track TEXT,
        is_identity_sealed INTEGER DEFAULT 0, is_gender_related INTEGER DEFAULT 0,
        severity TEXT, urgency TEXT, title TEXT, message TEXT, status TEXT,
        admin_remark TEXT, teacher_reply TEXT, teacher_attachment TEXT,
        decline_reason TEXT, decline_reason_type TEXT, committee_decision TEXT,
        dc_recommended_penalty TEXT, council_meeting_date TEXT, council_resolution_ref TEXT,
        council_decision TEXT, council_final_penalty TEXT, council_reason TEXT,
        council_minutes_attachment_id TEXT, presidential_decree TEXT, final_penalty TEXT,
        academic_determination TEXT, attachment_name TEXT, submitted_date TEXT,
        incident_date TEXT, sla_due_at TEXT, appeal_deadline_at TEXT,
        assigned_teacher TEXT, assigned_teacher_uuid TEXT, handler_role TEXT DEFAULT \'hod\',
        hearing_date TEXT, remand_reason_code TEXT, remand_reason_text TEXT,
        remand_count INTEGER DEFAULT 0, parent_case_id TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP
    )');
    $ldb->exec('CREATE TABLE complaint_timeline (id INTEGER PRIMARY KEY AUTOINCREMENT, complaint_id TEXT, actor_uuid TEXT, actor_role TEXT, title TEXT, description TEXT, prev_hash TEXT, entry_hash TEXT, created_at TEXT)');
    $ldb->exec('CREATE TABLE complaint_attachments (id TEXT PRIMARY KEY, complaint_id TEXT, original_filename TEXT, mime_type TEXT, size_bytes INTEGER, uploader_role TEXT, created_at TEXT)');
    $ldb->exec('CREATE TABLE student_warnings (id TEXT PRIMARY KEY, student_uuid TEXT, complaint_id TEXT, facts TEXT, proof_attachment_id TEXT, issued_by TEXT, issued_at TEXT, appeal_deadline_at TEXT, status TEXT, decided_by TEXT, confirmed_at TEXT, expires_at TEXT)');
    $ldb->exec('CREATE TABLE student_conduct_cases (id TEXT PRIMARY KEY, student_uuid TEXT, status TEXT, created_at TEXT)');

    $lRepo = new ComplaintRepository($ldb);
    $stu1 = ['id' => 'u-s1', 'role' => 'student', 'name' => 'Abebe Kebede', 'institutional_id' => 'ugr/12345/16', 'department' => 'Information Technology'];
    $stu2 = ['id' => 'u-s2', 'role' => 'student', 'name' => 'Bontu Tadesse', 'institutional_id' => 'ugr/18102/16', 'department' => 'Information Technology'];
    $hod1 = ['id' => 'u-h1', 'role' => 'hod', 'name' => 'Dr. Gemechu', 'institutional_id' => null, 'department' => 'Information Technology'];
    $tch1 = ['id' => 'u-t1', 'role' => 'teacher', 'name' => 'Mr. Eyuel', 'institutional_id' => null, 'department' => 'Information Technology'];
    $dc1  = ['id' => 'u-dc1', 'role' => 'dc', 'name' => 'Dr. Daniel', 'institutional_id' => null, 'department' => 'Law'];
    $pre1 = ['id' => 'u-p1', 'role' => 'president', 'name' => 'Prof. Bayisa', 'institutional_id' => null, 'department' => 'Office'];

    $ldb->exec("INSERT INTO complaints (id, student_uuid, student_name, student_id, department, course, category, track, is_identity_sealed, severity, urgency, title, message, status, assigned_teacher, assigned_teacher_uuid, handler_role, submitted_date) VALUES
        ('AMB-7A22-0001', 'u-s1', 'Abebe Kebede', 'ugr/12345/16', 'Information Technology', 'SAD', 'Assessment & Grading', 'academic', 0, 'normal', 'high', 'Q4 Key Error', 'Answer key for Q4 is wrong across all sections.', 'pending', 'Mr. Eyuel', 'u-t1', 'hod', '2026-12-09'),
        ('AMB-7A22-0002', 'u-s2', 'Bontu Tadesse', 'ugr/18102/16', 'Information Technology', 'SAD', 'Assessment & Grading', 'academic', 1, 'normal', 'high', 'Q4 Key Wrong', 'Same Q4 answer key error affected my midterm paper.', 'pending', 'Mr. Eyuel', 'u-t1', 'hod', '2026-12-09'),
        ('AMB-7A22-0003', 'u-s1', 'Abebe Kebede', 'ugr/12345/16', 'Information Technology', 'SAD', 'Assessment & Grading', 'academic', 0, 'normal', 'medium', 'Another Q4 note', 'Same student should not show as a different-student match.', 'pending', 'Mr. Eyuel', 'u-t1', 'hod', '2026-12-09'),
        ('AMB-7D22-0004', 'u-s1', 'Abebe Kebede', 'ugr/12345/16', 'Information Technology', 'SAD', 'Severe Misconduct / Harassment', 'disciplinary', 1, 'serious', 'critical', 'Misconduct A', 'First student misconduct report.', 'dc_intake', 'Mr. Eyuel', 'u-t1', 'hod', '2026-12-09'),
        ('AMB-7D22-0005', 'u-s2', 'Bontu Tadesse', 'ugr/18102/16', 'Information Technology', 'IP', 'Severe Misconduct / Harassment', 'disciplinary', 1, 'serious', 'critical', 'Misconduct B', 'Second student report against same teacher.', 'dc_intake', 'Mr. Eyuel', 'u-t1', 'hod', '2026-12-09')");

    $primView = $lRepo->findForUser('AMB-7A22-0001', $hod1);
    $relIds = array_column($primView['related_cases'] ?? [], 'id');
    assertSame(['AMB-7A22-0002'], $relIds, 'HoD sees matching unlinked complaint from a different student (same course/teacher)');

    // Disciplinary case hidden from HoD (404); student cannot probe other student's case (404) or link own cases (403).
    $expect(fn () => $lRepo->linkToPrimaryCase('AMB-7D22-0004', 'AMB-7A22-0001', $hod1), 404, 'HoD cannot see or link disciplinary complaints');
    $expect(fn () => $lRepo->linkToPrimaryCase('AMB-7A22-0002', 'AMB-7A22-0001', $stu1), 404, 'Student cannot probe or link another student\'s complaint');
    $expect(fn () => $lRepo->linkToPrimaryCase('AMB-7A22-0003', 'AMB-7A22-0001', $stu1), 403, 'Students cannot link complaints');
    $expect(fn () => $lRepo->linkToPrimaryCase('AMB-7A22-0002', 'AMB-7A22-0001', $pre1), 403, 'President cannot link complaints directly');
    $linkedChild = $lRepo->linkToPrimaryCase('AMB-7A22-0002', 'AMB-7A22-0001', $hod1);
    assertSame('AMB-7A22-0001', $linkedChild['parent_case_id'] ?? null, 'Companion case stores primary parent_case_id');

    $primAfterLink = $lRepo->findForUser('AMB-7A22-0001', $hod1);
    assertSame(['AMB-7A22-0002'], array_column($primAfterLink['linked_cases'] ?? [], 'id'), 'Primary case lists its linked companion cases for HoD');
    assertSame([], $primAfterLink['related_cases'] ?? null, 'Already linked case leaves candidate suggestions');

    // Chaining (linking under a case that already has a parent) is blocked.
    $expect(fn () => $lRepo->linkToPrimaryCase('AMB-7A22-0003', 'AMB-7A22-0002', $hod1), 422, 'Cannot chain a case under a companion case');

    // Privacy: student never sees linked_cases, related_cases, parent_case_id, linking timeline entries, or consolidation_notice.
    $stuView = $lRepo->findForUser('AMB-7A22-0002', $stu2);
    assertTrue(!array_key_exists('parent_case_id', $stuView) && !array_key_exists('linked_cases', $stuView), 'Student never sees cross-case linking metadata');
    assertTrue(!array_key_exists('consolidation_notice', $stuView), 'Student never receives teacher consolidation notice');
    $stuLinkTimeline = array_filter($stuView['timeline'] ?? [], static fn (array $e): bool => str_contains((string) ($e['title'] ?? ''), 'Primary Case') || str_contains((string) ($e['title'] ?? ''), 'Companion Case'));
    assertSame([], array_values($stuLinkTimeline), 'Student never sees cross-case linking timeline entries');

    // Propagate assign_teacher and endorse_grade from Primary to Companion.
    $lRepo->transition('AMB-7A22-0001', $hod1, 'assign_teacher', ['assigned_teacher' => 'Mr. Eyuel', 'blind_review' => true, 'apply_to_linked' => true]);
    $prop = $lRepo->consumeLastPropagated();
    assertSame(['AMB-7A22-0002'], array_column($prop, 'id'), 'assign_teacher propagates to linked companion case');
    $childForTeacher = $lRepo->findForUser('AMB-7A22-0002', $tch1);
    assertSame('assigned', $childForTeacher['status'] ?? null, 'Linked companion case moved to assigned');
    assertSame('Verified Enrolled Student (Sealed)', $childForTeacher['student_name'] ?? null, 'Sealed identity remains protected for teacher on linked case');
    assertTrue(!array_key_exists('parent_case_id', $childForTeacher), 'Teacher never sees parent_case_id');
    $tchLinkTimeline = array_filter($childForTeacher['timeline'] ?? [], static fn (array $e): bool => str_contains((string) ($e['title'] ?? ''), 'Primary Case') || str_contains((string) ($e['title'] ?? ''), 'Companion Case'));
    assertSame([], array_values($tchLinkTimeline), 'Teacher never sees raw cross-case linking timeline entries');
    assertSame(1, $childForTeacher['consolidation_notice']['count'] ?? null, 'Teacher sees redacted Option A consolidation count for assigned sibling');
    assertSame(true, $childForTeacher['consolidation_notice']['solvable_while_hidden'] ?? null, 'Course-wide rubric issue can be solved while sealed');

    // A pending companion linked under 0001 must remain excluded from teacher consolidation_notice until assigned.
    $lRepo->linkToPrimaryCase('AMB-7A22-0003', 'AMB-7A22-0001', $hod1);
    $pendingCheck = $lRepo->findForUser('AMB-7A22-0001', $tch1);
    assertSame(1, $pendingCheck['consolidation_notice']['count'] ?? null, 'Pending linked case is excluded from teacher consolidation notice');
    $lRepo->unlinkFromPrimaryCase('AMB-7A22-0003', $hod1);

    $ldb->exec("UPDATE complaints SET status = 'needs_confirmation' WHERE id IN ('AMB-7A22-0001', 'AMB-7A22-0002')");
    $lRepo->transition('AMB-7A22-0001', $hod1, 'endorse_grade', ['remark' => 'Key corrected for Q4.', 'apply_to_linked' => true]);
    $childResolved = $lRepo->findById('AMB-7A22-0002');
    assertSame('resolved', $childResolved['status'] ?? null, 'endorse_grade with apply_to_linked resolves linked companion case');

    // False complaint NEVER propagates even if apply_to_linked is passed.
    $ldb->exec("INSERT INTO complaints (id, student_uuid, student_name, student_id, department, course, category, track, is_identity_sealed, severity, urgency, title, message, status, assigned_teacher, assigned_teacher_uuid, handler_role, parent_case_id, submitted_date) VALUES
        ('AMB-7F22-0006', 'u-s1', 'Abebe Kebede', 'ugr/12345/16', 'Information Technology', 'SAD', 'Assessment & Grading', 'academic', 0, 'normal', 'medium', 'False P', 'Claimed paper lost.', 'needs_confirmation', 'Mr. Eyuel', 'u-t1', 'hod', NULL, '2026-12-09'),
        ('AMB-7F22-0007', 'u-s2', 'Bontu Tadesse', 'ugr/18102/16', 'Information Technology', 'SAD', 'Assessment & Grading', 'academic', 0, 'normal', 'medium', 'False C', 'Companion claim.', 'needs_confirmation', 'Mr. Eyuel', 'u-t1', 'hod', 'AMB-7F22-0006', '2026-12-09')");
    $ldb->exec("INSERT INTO complaint_attachments VALUES ('att-proof-1', 'AMB-7F22-0006', 'original-paper.pdf', 'application/pdf', 1200, 'teacher', '2026-12-09')");
    $lRepo->transition('AMB-7F22-0006', $hod1, 'mark_false_complaint', [
        'facts' => 'Original exam script attached shows score was properly totalled.',
        'proof_attachment_id' => 'att-proof-1',
        'apply_to_linked' => true,
    ]);
    assertSame('needs_confirmation', ($lRepo->findById('AMB-7F22-0007'))['status'] ?? null, 'False-complaint warning never batch-propagates to linked cases');

    // Disciplinary linking (across different courses for the same teacher) + full DC -> Council -> President propagation.
    $dcPrim = $lRepo->findForUser('AMB-7D22-0004', $dc1);
    assertSame(['AMB-7D22-0005'], array_column($dcPrim['related_cases'] ?? [], 'id'), 'DC sees matching disciplinary complaint against same teacher even in a different course');
    $lRepo->linkToPrimaryCase('AMB-7D22-0005', 'AMB-7D22-0004', $dc1);
    $lRepo->transition('AMB-7D22-0004', $dc1, 'schedule_hearing', ['hearing_date' => '2099-01-15', 'apply_to_linked' => true]);
    $lRepo->transition('AMB-7D22-0004', $dc1, 'submit_dc_recommendation', ['action_recommended' => '1-Year Suspension', 'decision_text' => 'Substantiated', 'apply_to_linked' => true]);
    $minutesId2 = '4a2b6c1e-8d4a-4f7b-9c2e-1a5d7e9b0c22';
    $ldb->exec("INSERT INTO complaint_attachments VALUES ('{$minutesId2}', 'AMB-7D22-0004', 'UC-99-minutes.pdf', 'application/pdf', 1000, 'dc', '2026-12-09')");
    $lRepo->transition('AMB-7D22-0004', $dc1, 'record_council_resolution', [
        'council_meeting_date' => gmdate('Y-m-d'),
        'council_resolution_ref' => 'UC/99/2026',
        'council_decision' => 'kept',
        'council_minutes_attachment_id' => $minutesId2,
        'apply_to_linked' => true,
    ]);
    $lRepo->transition('AMB-7D22-0004', $pre1, 'promulgate_decree', ['decree_text' => 'Endorsed', 'apply_to_linked' => true]);
    $discChild = $lRepo->findById('AMB-7D22-0005');
    assertSame('resolved', $discChild['status'] ?? null, 'Disciplinary decree propagates to linked companion case');
    assertSame('1-Year Suspension', $discChild['final_penalty'] ?? null, 'Linked disciplinary companion case receives Council penalty');

    // Unlinking works cleanly.
    $lRepo->unlinkFromPrimaryCase('AMB-7D22-0005', $dc1);
    assertSame(null, ($lRepo->findById('AMB-7D22-0005'))['parent_case_id'] ?? null, 'Unlinking clears parent_case_id');

    // Sealed academic identity-required decline: allowed on sealed academic, blocked on unsealed or disciplinary.
    $ldb->exec("INSERT INTO complaints (id, student_uuid, student_name, student_id, department, course, category, track, is_identity_sealed, severity, urgency, title, message, status, assigned_teacher, assigned_teacher_uuid, handler_role, submitted_date) VALUES
        ('AMB-7S22-0008', 'u-s2', 'Bontu Tadesse', 'ugr/18102/16', 'Information Technology', 'SAD', 'Assessment & Grading', 'academic', 1, 'normal', 'medium', 'My midterm addition error', 'My individual midterm paper marks add up to 23 instead of 18.', 'pending', 'Mr. Eyuel', 'u-t1', 'hod', '2026-12-09'),
        ('AMB-7N22-0009', 'u-s1', 'Abebe Kebede', 'ugr/12345/16', 'Information Technology', 'SAD', 'Assessment & Grading', 'academic', 0, 'normal', 'medium', 'Open midterm addition error', 'My individual midterm paper marks add up to 23 instead of 18.', 'pending', 'Mr. Eyuel', 'u-t1', 'hod', '2026-12-09')");
    $expect(fn () => $lRepo->transition('AMB-7N22-0009', $hod1, 'decline_complaint', [
        'decline_reason_type' => 'identity_required',
        'facts' => 'This complaint is not sealed so identity is already visible.',
    ]), 422, 'identity_required decline rejected for unsealed academic complaint');
    $idReq = $lRepo->transition('AMB-7S22-0008', $hod1, 'decline_complaint', [
        'decline_reason_type' => 'identity_required',
        'facts' => 'Individual score verification requires identifying the student record; please re-submit unsealed.',
    ]);
    assertSame('declined', $idReq['status'] ?? null, 'Sealed academic complaint declined as identity_required');
    assertSame('identity_required', $idReq['decline_reason_type'] ?? null, 'Decline reason type stored as identity_required');
    $idMsg = NotificationMessages::build('decline_complaint', 'student', $idReq, ['actor_role' => 'hod']);
    assertTrue(str_contains((string) ($idMsg['heading'] ?? ''), 'identity') && str_contains((string) ($idMsg['lead'] ?? ''), 'without sealing'), 'Student notification explains they can re-submit without sealing');

    // ---------------------------------------------------------------------------
    // Unified field validation across submission, edits, transitions, conduct, accounts
    // ---------------------------------------------------------------------------
    $validMsg50 = str_repeat('a', 50);
    $baseCreate = [
        'department' => 'Information Technology',
        'course' => 'SAD',
        'category' => 'Assessment & Grading',
        'track' => 'academic',
        'urgency' => 'high',
        'incident_date' => gmdate('Y-m-d'),
        'title' => 'Midterm Question 4 Deduction',
        'message' => $validMsg50,
        'teacher_name' => 'Mr. Eyuel',
    ];
    $expect(fn () => $lRepo->create($stu1, ['title' => '   '] + $baseCreate), 422, 'create rejects whitespace title');
    $expect(fn () => $lRepo->create($stu1, ['title' => str_repeat('T', 161)] + $baseCreate), 422, 'create rejects title > 160 chars');
    $expect(fn () => $lRepo->create($stu1, ['message' => 'Too short'] + $baseCreate), 422, 'create rejects message < 50 chars');
    $expect(fn () => $lRepo->create($stu1, ['message' => str_repeat('M', 10001)] + $baseCreate), 422, 'create rejects message > 10000 chars');
    $expect(fn () => $lRepo->create($stu1, ['department' => ''] + $baseCreate), 422, 'create rejects empty department');
    $expect(fn () => $lRepo->create($stu1, ['course' => ''] + $baseCreate), 422, 'create rejects explicit empty course');
    $expect(fn () => $lRepo->create($stu1, ['category' => 'Unknown Category'] + $baseCreate), 422, 'create rejects invalid category');
    $expect(fn () => $lRepo->create($stu1, ['urgency' => 'extreme'] + $baseCreate), 422, 'create rejects invalid urgency');
    $expect(fn () => $lRepo->create($stu1, ['incident_date' => '2099-01-01'] + $baseCreate), 422, 'create rejects future incident_date');
    $expect(fn () => $lRepo->create($stu1, ['incident_date' => 'not-a-date'] + $baseCreate), 422, 'create rejects malformed incident_date');
    $expect(fn () => $lRepo->create($stu1, ['teacher_name' => str_repeat('N', 121)] + $baseCreate), 422, 'create rejects teacher_name > 120 chars');
    $expect(fn () => $lRepo->create($stu1, ['attachment_name' => 'bad.exe'] + $baseCreate), 422, 'create rejects disallowed attachment extension');
    $expect(fn () => $lRepo->create($stu1, ['attachment_name' => '../secret.pdf'] + $baseCreate), 422, 'create rejects traversal attachment filename');
    $expect(fn () => $lRepo->create($stu1, ['track' => 'disciplinary', 'category' => 'Severe Misconduct / Harassment'] + $baseCreate), 422, 'create rejects disciplinary complaint without attachment');

    $createdValid = $lRepo->create($stu1, $baseCreate + ['attachment_name' => 'exam.pdf']);
    assertSame('pending', $createdValid['status'] ?? null, 'Valid academic complaint created cleanly');

    // updatePending applies same field checks
    $expect(fn () => $lRepo->updatePending($createdValid['id'], $stu1, ['title' => '']), 422, 'updatePending rejects empty title');
    $expect(fn () => $lRepo->updatePending($createdValid['id'], $stu1, ['message' => 'short']), 422, 'updatePending rejects message < 50 chars');
    $expect(fn () => $lRepo->updatePending($createdValid['id'], $stu1, ['urgency' => 'urgent-ish']), 422, 'updatePending rejects invalid urgency');
    $expect(fn () => $lRepo->updatePending($createdValid['id'], $stu1, ['incident_date' => '2099-01-01']), 422, 'updatePending rejects future date');
    $updatedValid = $lRepo->updatePending($createdValid['id'], $stu1, ['title' => 'Updated Subject']);
    assertSame('Updated Subject', $updatedValid['title'] ?? null, 'Valid updatePending saves cleanly');

    // Transition field checks
    $expect(fn () => $lRepo->transition($createdValid['id'], $hod1, 'assign_teacher', ['assigned_teacher' => str_repeat('X', 121)]), 422, 'assign_teacher rejects teacher > 120 chars');
    $expect(fn () => $lRepo->transition($createdValid['id'], $hod1, 'refer_to_dc', ['reason' => '   ']), 422, 'refer_to_dc rejects blank reason');
    $lRepo->transition($createdValid['id'], $hod1, 'assign_teacher', ['assigned_teacher' => 'Mr. Eyuel']);
    $expect(fn () => $lRepo->transition($createdValid['id'], $tch1, 'teacher_respond', ['teacher_reply' => '   ']), 422, 'teacher_respond rejects blank reply');
    $expect(fn () => $lRepo->transition($createdValid['id'], $tch1, 'teacher_respond', ['teacher_reply' => 'Checked rubric', 'teacher_attachment' => 'marks.xlsx']), 422, 'teacher_respond rejects unsupported .xlsx attachment');
    $lRepo->transition($createdValid['id'], $tch1, 'teacher_respond', ['teacher_reply' => 'Checked and corrected.', 'teacher_status' => 'needs_confirmation', 'teacher_attachment' => 'marks.docx']);
    $expect(fn () => $lRepo->transition($createdValid['id'], $hod1, 'request_revision', ['reason' => '']), 422, 'request_revision rejects blank note');
    $expect(fn () => $lRepo->transition($createdValid['id'], $hod1, 'escalate_vpaa', ['reason' => '']), 422, 'escalate_vpaa rejects blank reason');
    $lRepo->transition($createdValid['id'], $hod1, 'escalate_vpaa', ['reason' => 'Marks dispute unresolved at department level.']);
    $preVpaa = ['id' => 'u-vpaa-v', 'role' => 'vpaa', 'name' => 'Dr. V', 'institutional_id' => null, 'department' => 'Academic Affairs'];
    $expect(fn () => $lRepo->transition($createdValid['id'], $preVpaa, 'vpaa_determination', ['determination' => '']), 422, 'vpaa_determination rejects blank decision');
    $lRepo->transition($createdValid['id'], $preVpaa, 'vpaa_determination', ['determination' => 'Award 2 additional marks for Q4.']);

    // Expired 7-day deadline rejected directly in transition()
    $ldb->exec("UPDATE complaints SET appeal_deadline_at = '2020-01-01T00:00:00Z' WHERE id = '{$createdValid['id']}'");
    $expect(fn () => $lRepo->transition($createdValid['id'], $stu1, 'file_appeal', ['grounds' => 'Deadline passed appeal test grounds.']), 422, 'file_appeal via transition rejects expired 7-day deadline');

    // DC recommendation bounds
    $ldb->exec("INSERT INTO complaints (id, student_uuid, student_name, student_id, department, course, category, track, is_identity_sealed, severity, urgency, title, message, status, submitted_date) VALUES
        ('AMB-7V22-0010', 'u-s1', 'Abebe Kebede', 'ugr/12345/16', 'Information Technology', 'SAD', 'Severe Misconduct / Harassment', 'disciplinary', 1, 'serious', 'critical', 'DC Test', '{$validMsg50}', 'dc_hearing', '2026-12-09')");
    $expect(fn () => $lRepo->transition('AMB-7V22-0010', $dc1, 'submit_dc_recommendation', ['action_recommended' => 'Dismissal', 'finding_ruling' => 'BadRuling', 'decision_text' => 'Facts recorded.']), 422, 'submit_dc_recommendation rejects invalid finding_ruling');
    $expect(fn () => $lRepo->transition('AMB-7V22-0010', $dc1, 'submit_dc_recommendation', ['action_recommended' => 'Dismissal', 'hearing_date' => 'bad-date', 'decision_text' => 'Facts recorded.']), 422, 'submit_dc_recommendation rejects malformed hearing_date');
    $expect(fn () => $lRepo->transition('AMB-7V22-0010', $dc1, 'submit_dc_recommendation', ['action_recommended' => 'Dismissal', 'decision_text' => '  ']), 422, 'submit_dc_recommendation rejects blank decision_text');

    // CouncilResolution max length check
    $expect(fn () => AmboCMS\Workflow\CouncilResolution::validate([
        'council_meeting_date' => gmdate('Y-m-d'),
        'council_resolution_ref' => 'UC/1/2026',
        'council_decision' => 'increased',
        'council_final_penalty' => 'Dismissal',
        'council_reason' => str_repeat('R', 2001),
        'council_minutes_attachment_id' => $minutesId2,
    ], ['dc_recommended_penalty' => '1-Year Suspension']), 422, 'CouncilResolution rejects council_reason > 2000 chars');

    // StudentConduct new_penalty max 300 & reason max 2000
    $scDb = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $scDb->exec('CREATE TABLE profiles (id TEXT PRIMARY KEY, full_name TEXT, institutional_id TEXT, role TEXT, department TEXT)');
    $scDb->exec('CREATE TABLE student_warnings (id TEXT PRIMARY KEY, student_uuid TEXT, complaint_id TEXT, facts TEXT, proof_attachment_id TEXT, issued_by TEXT, issued_at TEXT, appeal_deadline_at TEXT, status TEXT, decided_by TEXT, confirmed_at TEXT, expires_at TEXT)');
    $scDb->exec("CREATE TABLE student_conduct_cases (id TEXT PRIMARY KEY, student_uuid TEXT, warning_ids TEXT, status TEXT, opened_at TEXT, penalty TEXT, legal_basis TEXT, decided_by TEXT, decided_at TEXT, appeal_deadline_at TEXT, appeal_grounds TEXT, appeal_decision TEXT, appeal_decided_by TEXT, appeal_decided_at TEXT)");
    $scDb->exec("INSERT INTO student_conduct_cases (id, student_uuid, warning_ids, status, opened_at, penalty, legal_basis, appeal_grounds) VALUES ('cc-val', 'u-s1', '', 'appealed', '2026-12-01T00:00:00Z', 'Probation', 'Senate Art 12.', 'Appeal grounds long enough here.')");
    $sc = new AmboCMS\Discipline\StudentConduct($scDb);
    $expect(fn () => $sc->decideAppeal($pre1, 'cc-val', 'changed', 'Reasons exceeding twenty characters.', str_repeat('P', 301)), 422, 'StudentConduct decideAppeal rejects new_penalty > 300 chars');
    $expect(fn () => $sc->decideAppeal($pre1, 'cc-val', 'upheld', str_repeat('R', 2001)), 422, 'StudentConduct decideAppeal rejects reason > 2000 chars');

    // RoleManager reason & department bounds
    $rDb = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $rDb->exec("CREATE TABLE profiles (id TEXT PRIMARY KEY, full_name TEXT, institutional_id TEXT, role TEXT, department TEXT, email TEXT, auth_email TEXT, auth_user_id TEXT, must_change_password TEXT, temp_password TEXT, is_active TEXT DEFAULT 'true', activated_at TEXT, created_at TEXT)");
    $rDb->exec('CREATE TABLE admin_audit_log (id INTEGER PRIMARY KEY AUTOINCREMENT, actor_uuid TEXT, actor_role TEXT, action TEXT, target_type TEXT, target_id TEXT, details TEXT, created_at TEXT)');
    $rDb->exec("INSERT INTO profiles (id, full_name, institutional_id, role, department, is_active) VALUES ('u-sa', 'Admin A', 'ICT/0001/01', 'sysadmin', 'ICT Directorate', 'true'), ('u-t9', 'Teacher T', 'FAC/1111/10', 'teacher', 'Computer Science', 'true')");
    $rmVal = new AmboCMS\Admin\RoleManager($rDb);
    $saActor = ['id' => 'u-sa', 'role' => 'sysadmin', 'name' => 'Admin A'];
    $noopAuth = new class implements AmboCMS\Auth\AuthDirectory {
        public function createUser(string $e, string $pw, array $m = []): string { return 'a-1'; }
        public function setPassword(string $u, string $pw): void {}
        public function signIn(string $e, string $pw): ?array { return null; }
    };
    $expect(fn () => $rmVal->createAccount($saActor, ['full_name' => 'X', 'institutional_id' => 'FAC/2222/10', 'role' => 'teacher', 'department' => str_repeat('D', 121)], $noopAuth), 422, 'RoleManager rejects department > 120 chars');
    $expect(fn () => $rmVal->changeRole($saActor, 'u-t9', 'hod', str_repeat('Z', 501)), 422, 'RoleManager changeRole rejects reason > 500 chars');
    $expect(fn () => $rmVal->setActive($saActor, 'u-t9', false, str_repeat('Z', 501)), 422, 'RoleManager setActive rejects reason > 500 chars');
}

echo "ALL_PHP_TESTS_PASSED\n";
