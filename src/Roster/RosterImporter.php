<?php

declare(strict_types=1);

namespace AmboCMS\Roster;

use AmboCMS\Admin\AdminLog;
use AmboCMS\Admin\RoleManager;
use AmboCMS\Admin\Settings;
use DomainException;
use PDO;

/**
 * Imports a department's teaching assignments for one semester from the Registrar's
 * spreadsheet, saved from Excel as CSV. Two steps, as is usual for imports:
 *   1. preview(): checks every row and shows what would change. Nothing is saved.
 *   2. commit(): checks again on the server (a preview from the browser is never
 *      trusted) and, only if there are no errors, replaces that department's list
 *      for that semester in one transaction. All or nothing.
 * Existing complaints are not affected: each complaint keeps the teacher it was filed against.
 */
final class RosterImporter
{
    public const MAX_BYTES = 1048576; // 1 MB
    public const MAX_ROWS = 2000;

    /** Accepted column headings (case and spacing don't matter). */
    private const HEADERS = [
        'course_code' => ['course_code', 'course code', 'code', 'course no', 'course number', 'course'],
        'course_name' => ['course_name', 'course name', 'course title', 'title'],
        'section' => ['section', 'sec', 'section name'],
        'teacher_staff_id' => ['teacher_staff_id', 'staff_id', 'staff id', 'teacher id', 'instructor id', 'employee id'],
        'teacher_name' => ['teacher_name', 'teacher name', 'teacher', 'instructor', 'instructor name'],
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string, mixed> $actor
     * @return array{department: string, semester: string, rows: array<int, array<string, mixed>>, errors: array<int, array{line: int, message: string}>, warnings: array<int, array{line: int, message: string}>, replaces: int}
     */
    public function preview(array $actor, string $department, string $semester, string $csv): array
    {
        RosterRepository::assertCanManage($actor, $department);
        Settings::assertSemester($semester);
        [$records, $errors] = self::parse($csv);

        $rows = [];
        $warnings = [];
        $seen = [];
        foreach ($records as $rec) {
            $line = $rec['line'];
            $checked = self::validateRow($rec, $this->pdo);
            if ($checked['error'] !== null) {
                $errors[] = ['line' => $line, 'message' => $checked['error']];
                continue;
            }
            $key = strtoupper($checked['course_code']) . '|' . strtoupper($checked['section']) . '|' . $checked['teacher_uuid'];
            if (isset($seen[$key])) {
                $warnings[] = ['line' => $line, 'message' => "Same as line {$seen[$key]}; listed once."];
                continue;
            }
            $seen[$key] = $line;
            if ($checked['warning'] !== null) {
                $warnings[] = ['line' => $line, 'message' => $checked['warning']];
            }
            unset($checked['error'], $checked['warning']);
            $rows[] = ['line' => $line] + $checked;
        }
        if ($records !== [] && $rows === [] && $errors === []) {
            $errors[] = ['line' => 0, 'message' => 'The file has no usable rows.'];
        }

        $count = $this->pdo->prepare('SELECT COUNT(*) AS n FROM course_offerings WHERE department = :d AND semester = :s');
        $count->execute(['d' => $department, 's' => $semester]);

        usort($errors, static fn (array $a, array $b): int => $a['line'] <=> $b['line']);
        return [
            'department' => $department,
            'semester' => $semester,
            'rows' => $rows,
            'errors' => $errors,
            'warnings' => $warnings,
            'replaces' => (int) ($count->fetch()['n'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $actor
     * @return array{imported: int, replaced: int}
     */
    public function commit(array $actor, string $department, string $semester, string $csv): array
    {
        $preview = $this->preview($actor, $department, $semester, $csv);
        if ($preview['errors'] !== []) {
            throw new DomainException('The file still has ' . count($preview['errors']) . ' problem(s). Fix them and upload it again; nothing was imported.', 422);
        }

        $repo = new RosterRepository($this->pdo);
        $this->pdo->beginTransaction();
        try {
            $del = $this->pdo->prepare('DELETE FROM course_offerings WHERE department = :d AND semester = :s');
            $del->execute(['d' => $department, 's' => $semester]);
            foreach ($preview['rows'] as $row) {
                $repo->insert(RoleManager::uuid(), $department, $semester, $row, 'import', (string) $actor['id']);
            }
            AdminLog::append($this->pdo, $actor, 'roster_imported', 'roster', "{$department}|{$semester}", [
                'department' => $department, 'semester' => $semester,
                'imported' => count($preview['rows']), 'replaced' => $preview['replaces'],
                'file_sha256' => hash('sha256', $csv),
            ]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        return ['imported' => count($preview['rows']), 'replaced' => $preview['replaces']];
    }

    /**
     * Read CSV text as Excel saves it: UTF-8 with or without BOM, comma or semicolon,
     * quoted fields. Returns the records and any file-level errors.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array{line: int, message: string}>}
     */
    public static function parse(string $csv): array
    {
        if (strlen($csv) > self::MAX_BYTES) {
            return [[], [['line' => 0, 'message' => 'The file is larger than 1 MB. Split it by department.']]];
        }
        if (str_starts_with($csv, "\xEF\xBB\xBF")) {
            $csv = substr($csv, 3);
        }
        if (trim($csv) === '') {
            return [[], [['line' => 0, 'message' => 'The file is empty.']]];
        }
        if (!mb_check_encoding($csv, 'UTF-8')) {
            return [[], [['line' => 0, 'message' => 'Save the file as "CSV UTF-8" in Excel and upload it again.']]];
        }

        $firstLine = strtok($csv, "\r\n") ?: '';
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $csv);
        rewind($fh);

        $header = fgetcsv($fh, 0, $delimiter, '"', '');
        $columns = [];
        foreach ((array) $header as $i => $title) {
            $norm = strtolower(trim(preg_replace('/\s+/', ' ', str_replace(['_', '-'], ' ', (string) $title)) ?? ''));
            foreach (self::HEADERS as $field => $aliases) {
                foreach ($aliases as $alias) {
                    if ($norm === str_replace('_', ' ', $alias) && !isset($columns[$field])) {
                        $columns[$field] = $i;
                    }
                }
            }
        }
        $missing = array_diff(['course_code', 'teacher_staff_id'], array_keys($columns));
        if ($missing !== []) {
            fclose($fh);
            return [[], [['line' => 1, 'message' => 'The first row must have column headings. Missing: '
                . implode(', ', array_map(static fn ($m) => $m === 'course_code' ? 'Course code' : 'Staff ID', $missing)) . '.']]];
        }

        $records = [];
        $errors = [];
        $line = 1;
        while (($cells = fgetcsv($fh, 0, $delimiter, '"', '')) !== false) {
            $line++;
            if ($cells === [null] || implode('', array_map('trim', array_map('strval', $cells))) === '') {
                continue; // blank line
            }
            if (count($records) >= self::MAX_ROWS) {
                $errors[] = ['line' => $line, 'message' => 'More than ' . self::MAX_ROWS . ' rows. Split the file by department.'];
                break;
            }
            $rec = ['line' => $line];
            foreach (array_keys(self::HEADERS) as $field) {
                $rec[$field] = isset($columns[$field]) ? trim((string) ($cells[$columns[$field]] ?? '')) : '';
            }
            $records[] = $rec;
        }
        fclose($fh);
        return [$records, $errors];
    }

    /**
     * Check one row and find the teacher by staff ID.
     *
     * @param array<string, mixed> $rec course_code, course_name, section, teacher_staff_id, teacher_name
     * @return array{course_code: string, course_name: string, section: string, teacher_staff_id: string, teacher_uuid: ?string, teacher_name: string, error: ?string, warning: ?string}
     */
    public static function validateRow(array $rec, PDO $pdo): array
    {
        $out = [
            'course_code' => strtoupper(trim((string) ($rec['course_code'] ?? ''))),
            'course_name' => mb_substr(trim((string) ($rec['course_name'] ?? '')), 0, 160),
            'section' => strtoupper(trim((string) ($rec['section'] ?? ''))) ?: 'A',
            'teacher_staff_id' => trim((string) ($rec['teacher_staff_id'] ?? '')),
            'teacher_uuid' => null,
            'teacher_name' => '',
            'error' => null,
            'warning' => null,
        ];
        if ($out['course_code'] === '') {
            $out['error'] = 'Course code is empty.';
            return $out;
        }
        if (mb_strlen($out['course_code']) > 20 || preg_match('/^[\p{L}\p{N} .\/-]+$/u', $out['course_code']) !== 1) {
            $out['error'] = "Course code \"{$out['course_code']}\" is not valid (letters, numbers, spaces, . / - only; up to 20).";
            return $out;
        }
        if (mb_strlen($out['section']) > 10) {
            $out['error'] = 'Section is longer than 10 characters.';
            return $out;
        }
        if ($out['teacher_staff_id'] === '') {
            $out['error'] = 'Staff ID is empty. Teachers are matched by staff ID, not by name.';
            return $out;
        }

        $stmt = $pdo->prepare('SELECT id, full_name, role, is_active FROM profiles WHERE lower(institutional_id) = lower(:sid) LIMIT 1');
        $stmt->execute(['sid' => $out['teacher_staff_id']]);
        $teacher = $stmt->fetch();
        if (!is_array($teacher)) {
            $out['error'] = "No account has staff ID {$out['teacher_staff_id']}. Ask ICT to create it first.";
            return $out;
        }
        // Heads of Department teach too. A complaint about the department's own HoD goes to the VPAA.
        if (!in_array((string) $teacher['role'], ['teacher', 'hod'], true)) {
            $out['error'] = "{$teacher['full_name']} ({$out['teacher_staff_id']}) is not a teaching account.";
            return $out;
        }
        if (in_array($teacher['is_active'], [false, 0, '0', 'f', 'false'], true)) {
            $out['error'] = "{$teacher['full_name']} ({$out['teacher_staff_id']}) has been deactivated.";
            return $out;
        }
        $out['teacher_uuid'] = (string) $teacher['id'];
        $out['teacher_name'] = (string) $teacher['full_name'];

        $given = trim((string) ($rec['teacher_name'] ?? ''));
        if ($given !== '' && strcasecmp(preg_replace('/\s+/', ' ', $given) ?? '', (string) $teacher['full_name']) !== 0) {
            $out['warning'] = "The file says \"{$given}\" but staff ID {$out['teacher_staff_id']} belongs to {$teacher['full_name']}. The staff ID is used.";
        }
        return $out;
    }
}
