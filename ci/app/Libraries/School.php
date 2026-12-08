<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use RuntimeException;

/**
 * School academic-year automation.
 *
 * This service is the single source of truth for the moving parts of the
 * portal: classes, subjects, terms, sessions and the termly broadsheet.
 * It deliberately uses the database connection directly so that it behaves
 * the same way for the admin screens, the legacy controllers and any CLI
 * maintenance task.
 */
class School
{
    /** @var BaseConnection */
    protected $db;

    /** @var array<string,string>|null */
    protected $varCache;

    /** @var array<string,string>|null */
    protected $catalogCache;

    /** Labels that must never be treated as school classes. */
    protected const NON_CLASS_LABELS = ['leaver', 'left', 'graduated', 'graduated_student'];

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?: \Config\Database::connect();
    }

    public function db(): BaseConnection
    {
        return $this->db;
    }

    // -----------------------------------------------------------------
    // Variables
    // -----------------------------------------------------------------

    /**
     * @return array<string,string>
     */
    public function allVars(): array
    {
        if ($this->varCache !== null) {
            return $this->varCache;
        }

        $rows = $this->db->table('variable')
            ->select('name,value')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $vars = [];
        foreach ($rows as $row) {
            // First occurrence wins, matching the rest of the portal.
            if (! array_key_exists($row['name'], $vars)) {
                $vars[$row['name']] = $row['value'];
            }
        }

        return $this->varCache = $vars;
    }

    public function var(string $name, $default = null)
    {
        $vars = $this->allVars();

        return array_key_exists($name, $vars) ? $vars[$name] : $default;
    }

    public function varRow(string $name): ?array
    {
        $row = $this->db->table('variable')
            ->where('name', $name)
            ->orderBy('id', 'ASC')
            ->get(1)
            ->getRowArray();

        return $row ?: null;
    }

    public function setVar(string $name, $value): void
    {
        $row = $this->varRow($name);
        $now = date('Y-m-d H:i:s');

        if ($row) {
            $this->db->table('variable')
                ->where('id', $row['id'])
                ->update(['value' => $value, 'updated_at' => $now]);
        } else {
            $this->db->table('variable')->insert([
                'name'       => $name,
                'value'      => $value,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => '0000-00-00 00:00:00',
            ]);
        }

        $this->varCache = null;
    }

    public function ensureVar(string $name, $value = ''): void
    {
        if ($this->varRow($name) === null) {
            $this->setVar($name, $value);
        }
    }

    // -----------------------------------------------------------------
    // Sessions, terms and classes
    // -----------------------------------------------------------------

    public function currentTerm(): int
    {
        $term = (int) trim((string) $this->var('term', '1'));

        return ($term >= 1 && $term <= 3) ? $term : 1;
    }

    public function currentSession(): string
    {
        return trim((string) $this->var('session', date('y') . ((int) date('y') + 1)));
    }

    public function sessionTerm(?string $session = null, ?int $term = null): string
    {
        $session = $session !== null ? trim($session) : $this->currentSession();
        $term    = $term !== null ? $term : $this->currentTerm();

        return $session . $term;
    }

    /**
     * Turn 2122 -> 2223, 2627 -> 2728 while preserving unusual formats.
     */
    public function nextSession(string $session): string
    {
        $session = trim($session);

        if (preg_match('/^(\d{4})\s*[\/-]\s*(\d{4})$/', $session, $m)) {
            $start = (int) $m[1];
            $end   = (int) $m[2];

            return ($start + 1) . '/' . ($end + 1);
        }

        $digits = preg_replace('/\D/', '', $session);
        if (strlen($digits) === 4) {
            $first  = (int) substr($digits, 0, 2);
            $second = (int) substr($digits, 2, 2);

            // Normal sessions are YY + (YY+1); tolerate legacy values too.
            if ($second === (($first + 1) % 100)) {
                return sprintf('%02d%02d', $second, ($second + 1) % 100);
            }

            return sprintf('%02d%02d', $second, ($first + 1) % 100);
        }

        return $session;
    }

    /**
     * Human readable session, e.g. 2627 -> 2026/2027.
     */
    public function sessionLabel(string $session): string
    {
        $session = trim($session);

        if (preg_match('/^\d{4}$/', $session)) {
            return '20' . substr($session, 0, 2) . '/20' . substr($session, 2, 2);
        }

        return $session;
    }

    /**
     * @return string[]
     */
    public function classes(): array
    {
        $raw = (string) $this->var('classes', '');
        $list = array_map('trim', explode(',', $raw));
        $list = array_values(array_filter($list, static function ($class) {
            return $class !== '' && ! in_array(strtolower($class), self::NON_CLASS_LABELS, true);
        }));

        $unique = [];
        $seen   = [];
        foreach ($list as $class) {
            $key = strtolower($class);
            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $unique[]   = $class;
            }
        }

        return $unique;
    }

    public function setClasses(array $classes): void
    {
        $classes = $this->cleanClassList($classes);
        $this->setVar('classes', implode(',', $classes));
    }

    /**
     * @return array<string,string> class => junior|senior
     */
    public function classTiers(): array
    {
        $decoded = json_decode((string) $this->var('class_tiers', ''), true);
        $tiers   = is_array($decoded) ? $decoded : [];

        foreach ($this->classes() as $class) {
            if (! isset($tiers[$class])) {
                $tiers[$class] = $this->inferTier($class);
            }
        }

        return $tiers;
    }

    public function tierFor(string $class): string
    {
        $tiers = $this->classTiers();

        return $tiers[$class] ?? $this->inferTier($class);
    }

    public function isSeniorClass(string $class): bool
    {
        return $this->tierFor($class) === 'senior';
    }

    protected function inferTier(string $class): string
    {
        $needle = strtoupper(trim($class));

        if (strpos($needle, 'SS') === 0) {
            return 'senior';
        }

        return 'junior';
    }

    public function addClass(string $name, ?int $position = null, ?string $tier = null): array
    {
        $name = trim($name);
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9 .&\/_-]{0,19}$/', $name)) {
            throw new InvalidArgumentException('Class names may only contain letters, numbers, spaces, dots, dashes, slashes and ampersands.');
        }

        $classes = $this->classes();
        foreach ($classes as $existing) {
            if (strcasecmp($existing, $name) === 0) {
                throw new InvalidArgumentException('That class already exists.');
            }
        }

        if ($position === null || $position < 0 || $position > count($classes)) {
            $classes[] = $name;
        } else {
            array_splice($classes, $position, 0, [$name]);
        }

        $this->setClasses($classes);
        $this->ensureVar('nic_' . $name, '0');

        $tiers = $this->classTiers();
        $tiers[$name] = in_array($tier, ['junior', 'senior'], true) ? $tier : $this->inferTier($name);
        $this->setVar('class_tiers', json_encode($tiers));

        return $this->classes();
    }

    public function removeClass(string $name): array
    {
        $classes = $this->classes();
        $found   = false;
        foreach ($classes as $index => $class) {
            if (strcasecmp($class, $name) === 0) {
                $found = true;
                unset($classes[$index]);
                if (strcasecmp($class, $name) !== 0) {
                    $name = $class;
                }
            }
        }

        if (! $found) {
            throw new InvalidArgumentException('Class not found.');
        }

        $count = $this->db->table('students')
            ->where('class', $name)
            ->where('deleted_at IS NULL', null, false)
            ->countAllResults();

        if ($count > 0) {
            throw new RuntimeException('Move the ' . $count . ' student(s) in ' . $name . ' to another class before deleting it.');
        }

        $this->setClasses(array_values($classes));

        $row = $this->varRow('nic_' . $name);
        if ($row) {
            $this->db->table('variable')->where('id', $row['id'])->delete();
        }

        $tiers = $this->classTiers();
        unset($tiers[$name]);
        $this->setVar('class_tiers', json_encode($tiers));

        return $this->classes();
    }

    /**
     * @param string[] $ordered
     */
    public function reorderClasses(array $ordered): array
    {
        $current = $this->classes();
        $clean   = $this->cleanClassList($ordered);

        // Keep every existing class, even if the browser omitted one.
        foreach ($current as $class) {
            if (! in_array($class, $clean, true)) {
                $clean[] = $class;
            }
        }

        $this->setClasses($clean);

        return $this->classes();
    }

    /**
     * @param string[] $classes
     * @return string[]
     */
    protected function cleanClassList(array $classes): array
    {
        $clean = [];
        $seen  = [];

        foreach ($classes as $class) {
            $class = trim((string) $class);
            if ($class === '' || in_array(strtolower($class), self::NON_CLASS_LABELS, true)) {
                continue;
            }

            if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9 .&\/_-]{0,19}$/', $class)) {
                continue;
            }

            $key = strtolower($class);
            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $clean[]    = $class;
            }
        }

        return $clean;
    }

    /**
     * Find student classes that are not in the configured list and append them.
     *
     * @return string[] newly adopted classes
     */
    public function adoptUnknownClasses(): array
    {
        $classes = $this->classes();
        $rows    = $this->db->table('students')
            ->select('class')
            ->where('deleted_at IS NULL', null, false)
            ->groupBy('class')
            ->get()
            ->getResultArray();

        $added = [];
        foreach ($rows as $row) {
            $class = trim((string) $row['class']);
            if ($class === '' || in_array(strtolower($class), self::NON_CLASS_LABELS, true)) {
                continue;
            }

            $exists = false;
            foreach ($classes as $configured) {
                if (strcasecmp($configured, $class) === 0) {
                    $exists = true;
                    break;
                }
            }

            if (! $exists) {
                try {
                    $classes   = $this->addClass($class);
                    $added[]   = $class;
                } catch (\Throwable $e) {
                    // A malformed legacy class should not stop a sync.
                    continue;
                }
            }
        }

        return $added;
    }

    /**
     * Count active students per class.
     *
     * @return array<string,int>
     */
    public function classCounts(): array
    {
        $rows = $this->db->table('students')
            ->select('class, COUNT(*) AS total')
            ->where('deleted_at IS NULL', null, false)
            ->groupBy('class')
            ->get()
            ->getResultArray();

        $counts = [];
        foreach ($rows as $row) {
            $counts[trim((string) $row['class'])] = (int) $row['total'];
        }

        return $counts;
    }

    /**
     * Keep every nic_CLASS variable in sync with the student table.
     *
     * @return array<string,int>
     */
    public function recalcNic(): array
    {
        $counts = $this->classCounts();
        $result = [];

        foreach ($this->classes() as $class) {
            $count = $counts[$class] ?? 0;
            $this->setVar('nic_' . $class, (string) $count);
            $result[$class] = $count;
        }

        return $result;
    }

    // -----------------------------------------------------------------
    // Subjects and broadsheet schema
    // -----------------------------------------------------------------

    /**
     * @return string[]
     */
    public function subjects(): array
    {
        $raw = (string) $this->var('subjects', '');
        $list = array_values(array_filter(array_map('trim', explode(',', $raw)), static function ($code) {
            return $code !== '';
        }));

        $unique = [];
        $seen   = [];
        foreach ($list as $code) {
            $code = strtolower($code);
            if (! isset($seen[$code])) {
                $seen[$code] = true;
                $unique[]    = $code;
            }
        }

        return $unique;
    }

    public function setSubjects(array $codes): array
    {
        $codes = array_values(array_unique(array_map(static function ($code) {
            return strtolower(trim((string) $code));
        }, $codes)));

        $codes = array_values(array_filter($codes, static function ($code) {
            return preg_match('/^[a-z][a-z0-9]{0,9}$/', $code);
        }));

        $this->setVar('subjects', implode(',', $codes));

        return $codes;
    }

    /**
     * @return array<string,string> code => full subject name
     */
    public function subjectCatalog(): array
    {
        if ($this->catalogCache !== null) {
            return $this->catalogCache;
        }

        $rows = $this->db->table('subjects')
            ->select('subject_code,subject')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $catalog = [];
        foreach ($rows as $row) {
            $code = strtolower(trim((string) $row['subject_code']));
            if ($code !== '' && ! isset($catalog[$code])) {
                $catalog[$code] = $row['subject'];
            }
        }

        return $this->catalogCache = $catalog;
    }

    public function subjectName(string $code): string
    {
        $catalog = $this->subjectCatalog();

        return $catalog[strtolower($code)] ?? strtoupper($code);
    }

    /**
     * @return array<int,array{code:string,name:string}>
     */
    public function subjectOptions(): array
    {
        $catalog = $this->subjectCatalog();
        $options = [];
        foreach ($this->subjects() as $code) {
            $options[] = ['code' => $code, 'name' => $catalog[$code] ?? strtoupper($code)];
        }

        return $options;
    }

    /**
     * Add or update a subject in the catalogue and optionally activate it.
     */
    public function saveSubject(string $code, string $name, bool $activate = true): void
    {
        $code = strtolower(trim($code));
        $name = trim($name);

        if (! preg_match('/^[a-z][a-z0-9]{0,9}$/', $code)) {
            throw new InvalidArgumentException('Subject codes must start with a letter and contain only letters and numbers (max 10 characters).');
        }
        if ($name === '') {
            throw new InvalidArgumentException('Enter the full subject name.');
        }

        $row = $this->db->table('subjects')->where('subject_code', $code)->get(1)->getRowArray();
        if ($row) {
            $this->db->table('subjects')->where('id', $row['id'])->update(['subject' => $name]);
        } else {
            $this->db->table('subjects')->insert(['subject_code' => $code, 'subject' => $name]);
        }

        $this->catalogCache = null;

        if ($activate) {
            $subjects = $this->subjects();
            if (! in_array($code, $subjects, true)) {
                $subjects[] = $code;
                $this->setSubjects($subjects);
            }
        }
    }

    /**
     * @return string[]
     */
    public function broadsheetColumns(): array
    {
        $rows = $this->db->query('SHOW COLUMNS FROM `broadsheet`')->getResultArray();
        $fields = [];
        foreach ($rows as $row) {
            $fields[] = $row['Field'] ?? $row['field'] ?? null;
        }

        return array_values(array_filter($fields));
    }

    /**
     * @return array{missing:string[],available:string[]}
     */
    public function broadsheetHealth(): array
    {
        $columns = $this->broadsheetColumns();
        $available = [];
        $missing = [];

        foreach ($this->subjects() as $code) {
            if (in_array($code . '_cat', $columns, true)) {
                $available[] = $code;
            } else {
                $missing[] = $code;
            }
        }

        return ['missing' => $missing, 'available' => $available];
    }

    /**
     * Add score columns that are referenced by the subject list.
     *
     * @return array{added:string[],rebuilt:bool,errors:string[]}
     */
    public function ensureBroadsheetSchema(bool $rebuildTotals = false): array
    {
        $result = ['added' => [], 'rebuilt' => false, 'errors' => []];
        $reserved = ['id', 'students_id', 'name', 'class', 'sessionterm', 'cat', 'project', 'exam', 'cat_total', 'project_total', 'exam_total'];

        $columns = $this->broadsheetColumns();

        foreach ($this->subjects() as $code) {
            if (in_array($code, $reserved, true) || ! preg_match('/^[a-z][a-z0-9]{0,9}$/', $code)) {
                continue;
            }

            if (in_array($code . '_cat', $columns, true)) {
                continue;
            }

            try {
                $this->db->query('ALTER TABLE `broadsheet` ADD COLUMN `' . $code . '_cat` INT(11) NOT NULL DEFAULT 0');
                $this->db->query('ALTER TABLE `broadsheet` ADD COLUMN `' . $code . '_project` INT(11) NOT NULL DEFAULT 0');
                $this->db->query('ALTER TABLE `broadsheet` ADD COLUMN `' . $code . '_exam` INT(11) NOT NULL DEFAULT 0');
                $this->db->query('ALTER TABLE `broadsheet` ADD COLUMN `' . $code . '_total` INT(11) GENERATED ALWAYS AS (`' . $code . '_cat` + `' . $code . '_project` + `' . $code . '_exam`) VIRTUAL');

                $columns[] = $code . '_cat';
                $columns[] = $code . '_project';
                $columns[] = $code . '_exam';
                $columns[] = $code . '_total';
                $result['added'][] = $code;
            } catch (\Throwable $e) {
                $result['errors'][] = 'Could not add ' . strtoupper($code) . ': ' . $e->getMessage();
            }
        }

        if ($rebuildTotals) {
            $prefixes = [];
            foreach ($this->broadsheetColumns() as $field) {
                if (substr($field, -4) === '_cat' && ! in_array($field, ['cat_total'], true)) {
                    $prefix = substr($field, 0, -4);
                    if ($prefix !== '' && ! in_array($prefix, $reserved, true)) {
                        $prefixes[] = $prefix;
                    }
                }
            }

            if ($prefixes) {
                try {
                    foreach (['cat', 'project', 'exam'] as $type) {
                        $parts = [];
                        foreach ($prefixes as $prefix) {
                            $parts[] = '`' . $prefix . '_' . $type . '`';
                        }
                        $expression = implode(' + ', $parts);
                        $this->db->query('ALTER TABLE `broadsheet` MODIFY COLUMN `' . $type . '_total` INT(11) GENERATED ALWAYS AS (' . $expression . ') VIRTUAL');
                    }
                    $result['rebuilt'] = true;
                } catch (\Throwable $e) {
                    $result['errors'][] = 'Could not rebuild aggregate totals: ' . $e->getMessage();
                }
            }
        }

        return $result;
    }

    // -----------------------------------------------------------------
    // Broadsheet population and student lifecycle
    // -----------------------------------------------------------------

    /**
     * Add every active student to the current (or given) session/term.
     *
     * Safe to run repeatedly: existing rows are updated in place and duplicate
     * rows for the same student/term are collapsed.
     *
     * @param string[]|null $classes
     * @return array<string,mixed>
     */
    public function syncBroadsheet(?string $sessionterm = null, ?array $classes = null, bool $adoptUnknown = true): array
    {
        $st      = $sessionterm ?: $this->sessionTerm();
        $adopted = $adoptUnknown ? $this->adoptUnknownClasses() : [];
        $classes = $classes ?: $this->classes();

        $this->recalcNic();

        $students = $this->db->table('students')
            ->select('adm,fname,lname,class')
            ->where('deleted_at IS NULL', null, false)
            ->orderBy('class', 'ASC')
            ->orderBy('lname', 'ASC')
            ->orderBy('fname', 'ASC')
            ->get()
            ->getResultArray();

        $existingRows = $this->db->table('broadsheet')
            ->select('id,students_id,name,class,cat_total,project_total,exam_total')
            ->where('sessionterm', $st)
            ->get()
            ->getResultArray();

        $byStudent = [];
        foreach ($existingRows as $row) {
            $byStudent[(int) $row['students_id']][] = $row;
        }

        $duplicates = 0;
        $kept       = [];

        foreach ($byStudent as $studentId => $rows) {
            if (count($rows) === 1) {
                $kept[$studentId] = $rows[0];
                continue;
            }

            usort($rows, static function ($a, $b) {
                $ta = (int) $a['cat_total'] + (int) $a['project_total'] + (int) $a['exam_total'];
                $tb = (int) $b['cat_total'] + (int) $b['project_total'] + (int) $b['exam_total'];
                if ($ta === $tb) {
                    return (int) $a['id'] <=> (int) $b['id'];
                }

                return $tb <=> $ta;
            });

            $winner = array_shift($rows);
            $kept[$studentId] = $winner;
            foreach ($rows as $duplicate) {
                $this->db->table('broadsheet')->where('id', $duplicate['id'])->delete();
                $duplicates++;
            }
        }

        $added = 0;
        $updated = 0;
        $skipped = 0;
        $perClass = [];

        foreach ($students as $student) {
            $class = trim((string) $student['class']);
            if (in_array(strtolower($class), self::NON_CLASS_LABELS, true) || ! in_array($class, $classes, true)) {
                $skipped++;
                continue;
            }

            $studentId = (int) $student['adm'];
            $name = trim(trim((string) $student['lname']) . ' ' . trim((string) $student['fname']));
            $perClass[$class] = ($perClass[$class] ?? 0) + 1;

            if (isset($kept[$studentId])) {
                $row = $kept[$studentId];
                $changes = [];
                if (trim((string) $row['name']) !== $name) {
                    $changes['name'] = $name;
                }
                if (trim((string) $row['class']) !== $class) {
                    $changes['class'] = $class;
                }
                if ($changes) {
                    $this->db->table('broadsheet')->where('id', $row['id'])->update($changes);
                    $updated++;
                }
                continue;
            }

            $this->db->table('broadsheet')->insert([
                'students_id' => $studentId,
                'name'        => $name,
                'class'       => $class,
                'sessionterm' => $st,
            ]);
            $added++;
        }

        return [
            'sessionterm'       => $st,
            'added'             => $added,
            'updated'           => $updated,
            'skipped'           => $skipped,
            'duplicates_removed'=> $duplicates,
            'adopted_classes'   => $adopted,
            'per_class'         => $perClass,
        ];
    }

    /**
     * Make sure one student has a row in a given session/term.
     */
    public function ensureStudentSheetRow(array $student, ?string $sessionterm = null): bool
    {
        $class = trim((string) ($student['class'] ?? ''));
        if ($class === '' || in_array(strtolower($class), self::NON_CLASS_LABELS, true)) {
            return false;
        }

        $st  = $sessionterm ?: $this->sessionTerm();
        $adm = (int) ($student['adm'] ?? 0);
        if ($adm <= 0) {
            return false;
        }

        $name = trim(trim((string) ($student['lname'] ?? '')) . ' ' . trim((string) ($student['fname'] ?? '')));
        $row  = $this->db->table('broadsheet')
            ->where('students_id', $adm)
            ->where('sessionterm', $st)
            ->orderBy('id', 'ASC')
            ->get(1)
            ->getRowArray();

        if ($row) {
            $changes = [];
            if ($name !== '' && trim((string) $row['name']) !== $name) {
                $changes['name'] = $name;
            }
            if (trim((string) $row['class']) !== $class) {
                $changes['class'] = $class;
            }
            if ($changes) {
                $this->db->table('broadsheet')->where('id', $row['id'])->update($changes);
            }

            return true;
        }

        $this->db->table('broadsheet')->insert([
            'students_id' => $adm,
            'name'        => $name,
            'class'       => $class,
            'sessionterm' => $st,
        ]);

        return true;
    }

    /**
     * Move students to the next configured class. The final class becomes
     * "Leaver" and is excluded from the active class list.
     *
     * @return array<string,int> "<from> -> <to>" => number of students
     */
    public function promoteStudents(): array
    {
        $classes = $this->classes();
        $moves   = [];

        if (! $classes) {
            return $moves;
        }

        $students = $this->db->table('students')
            ->select('id,adm,class')
            ->where('deleted_at IS NULL', null, false)
            ->get()
            ->getResultArray();

        foreach ($students as $student) {
            $current = trim((string) $student['class']);
            if (in_array(strtolower($current), self::NON_CLASS_LABELS, true)) {
                continue;
            }

            $index = array_search($current, $classes, true);
            if ($index === false) {
                continue;
            }

            $next = ($index + 1 >= count($classes)) ? 'Leaver' : $classes[$index + 1];

            if ($next === $current) {
                continue;
            }

            $this->db->table('students')->where('id', $student['id'])->update(['class' => $next]);
            $key = $current . ' -> ' . $next;
            $moves[$key] = ($moves[$key] ?? 0) + 1;
        }

        $this->recalcNic();

        return $moves;
    }

    /**
     * @return array<string,string>
     */
    public function promotionPreview(): array
    {
        $classes = $this->classes();
        $map = [];

        foreach ($classes as $index => $class) {
            $map[$class] = ($index + 1 >= count($classes)) ? 'Leaver' : $classes[$index + 1];
        }

        return $map;
    }

    /**
     * Advance the academic calendar and prepare the new broadsheet.
     *
     * @return array<string,mixed>
     */
    public function advanceTerm(bool $promoteAtSessionEnd = true, bool $sync = true): array
    {
        $oldTerm    = $this->currentTerm();
        $oldSession = $this->currentSession();
        $backup     = $this->backupSnapshot('pre_term');

        $promoted = [];
        $newTerm  = $oldTerm + 1;
        $newSession = $oldSession;

        if ($oldTerm >= 3) {
            $newSession = $this->nextSession($oldSession);
            $newTerm    = 1;

            if ($promoteAtSessionEnd) {
                $promoted = $this->promoteStudents();
            }
        }

        $this->setVar('term', (string) $newTerm);
        $this->setVar('session', $newSession);
        $this->syncReportSheetLabel($newSession);

        $this->recalcNic();
        $synced = $sync ? $this->syncBroadsheet($this->sessionTerm($newSession, $newTerm)) : [];

        return [
            'old_session' => $oldSession,
            'old_term'    => $oldTerm,
            'new_session' => $newSession,
            'new_term'    => $newTerm,
            'sessionterm' => $this->sessionTerm($newSession, $newTerm),
            'promoted'    => $promoted,
            'synced'      => $synced,
            'backup'      => $backup,
        ];
    }

    protected function syncReportSheetLabel(string $session): void
    {
        $current = trim((string) $this->var('ReportSheet', ''));
        $label   = $this->sessionLabel($session) . ' Session';

        if ($current === '' || preg_match('/^\d{4}\s*\/\s*\d{4}/', $current)) {
            $this->setVar('ReportSheet', $label);
        }
    }

    /**
     * Snapshot the academic tables before a destructive operation.
     *
     * @return string|null
     */
    public function backupSnapshot(string $tag = 'manual'): ?string
    {
        $tables = ['students', 'broadsheet', 'indiv_students', 'variable', 'subjects'];
        $data   = [];

        try {
            foreach ($tables as $table) {
                $data[$table] = $this->db->table($table)->get()->getResultArray();
            }

            $directory = WRITEPATH . 'backups';
            if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
                return null;
            }

            $file = $directory . DIRECTORY_SEPARATOR . 'snapshot_' . $tag . '_' . date('Ymd_His') . '.json';
            $json = json_encode([
                'generated_at' => date('c'),
                'tag'          => $tag,
                'session'      => $this->currentSession(),
                'term'         => $this->currentTerm(),
                'data'         => $data,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

            return file_put_contents($file, $json) !== false ? $file : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    // -----------------------------------------------------------------
    // Reporting helpers
    // -----------------------------------------------------------------

    /**
     * @return array<string,mixed>
     */
    public function sheetSummary(?string $sessionterm = null): array
    {
        $st      = $sessionterm ?: $this->sessionTerm();
        $classes = $this->classes();
        $counts  = $this->classCounts();

        $sheetRows = $this->db->table('broadsheet')
            ->select('class, COUNT(*) AS total')
            ->where('sessionterm', $st)
            ->groupBy('class')
            ->get()
            ->getResultArray();

        $sheetCounts = [];
        foreach ($sheetRows as $row) {
            $sheetCounts[$row['class']] = (int) $row['total'];
        }

        $rows = [];
        $studentTotal = 0;
        foreach ($classes as $class) {
            $studentCount = $counts[$class] ?? 0;
            $studentTotal += $studentCount;
            $sheetCount   = $sheetCounts[$class] ?? 0;
            $rows[] = [
                'class'    => $class,
                'students' => $studentCount,
                'sheet'    => $sheetCount,
                'missing'  => max(0, $studentCount - $sheetCount),
                'extra'    => max(0, $sheetCount - $studentCount),
            ];
        }

        $totalRows = $this->db->table('broadsheet')->where('sessionterm', $st)->countAllResults();

        return [
            'sessionterm' => $st,
            'session'     => $this->currentSession(),
            'term'        => $this->currentTerm(),
            'session_label'=> $this->sessionLabel($this->currentSession()),
            'classes'     => $rows,
            'sheet_total' => $totalRows,
            'student_total' => $studentTotal,
        ];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function recentSessionTerms(int $limit = 12): array
    {
        return $this->db->table('broadsheet')
            ->select('sessionterm, COUNT(*) AS total, COUNT(DISTINCT class) AS classes')
            ->groupBy('sessionterm')
            ->orderBy('sessionterm', 'DESC')
            ->get($limit)
            ->getResultArray();
    }

    public function sheetRow(int $adm, ?string $sessionterm = null): ?array
    {
        $row = $this->db->table('broadsheet')
            ->where('students_id', $adm)
            ->where('sessionterm', $sessionterm ?: $this->sessionTerm())
            ->orderBy('id', 'ASC')
            ->get(1)
            ->getRowArray();

        return $row ?: null;
    }

    /**
     * Latest term in which a student actually has scores. Useful early in a
     * new term before the current broadsheet has been filled in.
     */
    public function latestScoredSheet(int $adm, ?string $excludeSessionterm = null): ?array
    {
        $builder = $this->db->table('broadsheet')
            ->where('students_id', $adm)
            ->orderBy('sessionterm', 'DESC')
            ->orderBy('id', 'DESC');

        if ($excludeSessionterm !== null) {
            $builder->where('sessionterm !=', $excludeSessionterm);
        }

        $rows = $builder->get(10)->getResultArray();
        foreach ($rows as $row) {
            $total = (int) ($row['cat_total'] ?? 0) + (int) ($row['project_total'] ?? 0) + (int) ($row['exam_total'] ?? 0);
            if ($total > 0) {
                return $row;
            }
        }

        return null;
    }

    public function indivRow(int $adm, ?string $session = null, ?int $term = null): ?array
    {
        $row = $this->db->table('indiv_students')
            ->where('students_id', $adm)
            ->where('session', $session ?: $this->currentSession())
            ->where('term', (string) ($term ?: $this->currentTerm()))
            ->orderBy('id', 'DESC')
            ->get(1)
            ->getRowArray();

        return $row ?: null;
    }

    /**
     * Summarise a broadsheet row into performance terms that both AI and the
     * fallback writer can use.
     *
     * @return array<string,mixed>
     */
    public function performance(?array $row, ?array $subjectCodes = null): array
    {
        $subjectCodes = $subjectCodes ?: $this->subjects();
        $subjectScores = [];
        $sum = 0;
        $count = 0;

        foreach ($subjectCodes as $code) {
            if (! is_array($row) || ! array_key_exists($code . '_total', $row)) {
                continue;
            }

            $value = (int) $row[$code . '_total'];
            $subjectScores[] = [
                'code'  => $code,
                'name'  => $this->subjectName($code),
                'score' => $value,
            ];

            if ($value > 0) {
                $sum += $value;
                $count++;
            }
        }

        $average = $count > 0 ? round($sum / $count, 1) : 0;

        usort($subjectScores, static function ($a, $b) {
            return $b['score'] <=> $a['score'];
        });

        $best = [];
        $weak = [];
        foreach ($subjectScores as $subject) {
            if ($subject['score'] <= 0) {
                continue;
            }
            if (count($best) < 3) {
                $best[] = $subject;
            }
        }
        foreach (array_reverse($subjectScores) as $subject) {
            if ($subject['score'] <= 0) {
                continue;
            }
            if (count($weak) < 3) {
                $weak[] = $subject;
            }
        }

        if ($average >= 80) {
            $band = 'excellent';
        } elseif ($average >= 70) {
            $band = 'very good';
        } elseif ($average >= 60) {
            $band = 'good';
        } elseif ($average >= 50) {
            $band = 'fair';
        } else {
            $band = 'needs improvement';
        }

        return [
            'average'       => $average,
            'band'          => $band,
            'subject_count' => $count,
            'subject_total' => $sum,
            'subjects'      => $subjectScores,
            'best'          => $best,
            'weak'          => $weak,
            'overall_total' => is_array($row)
                ? (int) ($row['cat_total'] ?? 0) + (int) ($row['project_total'] ?? 0) + (int) ($row['exam_total'] ?? 0)
                : 0,
        ];
    }

    /**
     * @return string[]
     */
    public function pastComments(int $adm, int $limit = 8): array
    {
        $rows = $this->db->table('indiv_students')
            ->select('comment,session,term')
            ->where('students_id', $adm)
            ->where('comment !=', '')
            ->orderBy('session', 'DESC')
            ->orderBy('term', 'DESC')
            ->get($limit)
            ->getResultArray();

        return array_values(array_filter(array_map(static function ($row) {
            return trim((string) $row['comment']);
        }, $rows)));
    }

    /**
     * @return string[]
     */
    public function classPastComments(string $class, int $limit = 30): array
    {
        $rows = $this->db->table('indiv_students')
            ->select('comment')
            ->where('class', $class)
            ->where('comment !=', '')
            ->orderBy('id', 'DESC')
            ->get($limit)
            ->getResultArray();

        $comments = [];
        foreach ($rows as $row) {
            $comment = trim((string) $row['comment']);
            if ($comment !== '') {
                $comments[$comment] = $comment;
            }
        }

        return array_values($comments);
    }

    /**
     * School-wide comment bank, used when a class has no history yet.
     *
     * @return string[]
     */
    public function allPastComments(int $limit = 40): array
    {
        $rows = $this->db->table('indiv_students')
            ->select('comment')
            ->where('comment !=', '')
            ->orderBy('id', 'DESC')
            ->get($limit)
            ->getResultArray();

        $comments = [];
        foreach ($rows as $row) {
            $comment = trim((string) $row['comment']);
            if ($comment !== '') {
                $comments[$comment] = $comment;
            }
        }

        return array_values($comments);
    }

    public function saveComment(int $adm, string $class, string $comment, ?string $session = null, ?int $term = null): bool
    {
        $student = $this->db->table('students')
            ->select('adm,class')
            ->where('adm', $adm)
            ->where('deleted_at IS NULL', null, false)
            ->get(1)
            ->getRowArray();

        if (! $student) {
            return false;
        }

        $session = $session ?: $this->currentSession();
        $term    = $term ?: $this->currentTerm();
        $class   = $class !== '' ? $class : trim((string) $student['class']);
        $now     = date('Y-m-d H:i:s');

        $existing = $this->db->table('indiv_students')
            ->where('students_id', $adm)
            ->where('session', $session)
            ->where('term', (string) $term)
            ->orderBy('id', 'DESC')
            ->get(1)
            ->getRowArray();

        if ($existing) {
            $this->db->table('indiv_students')
                ->where('students_id', $adm)
                ->where('session', $session)
                ->where('term', (string) $term)
                ->update([
                    'comment'    => $comment,
                    'class'      => $class,
                    'updated_at' => $now,
                ]);

            return true;
        }

        $this->db->table('indiv_students')->insert([
            'students_id' => $adm,
            'term'        => (string) $term,
            'session'     => $session,
            'class'       => $class,
            'paid'        => 0,
            'balance'     => 0,
            'present'     => 0,
            'absent'      => 0,
            'comment'     => $comment,
            'created_at'  => $now,
            'updated_at'  => $now,
            'deleted_at'  => '0000-00-00 00:00:00',
        ]);

        return true;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function studentsInClass(string $class): array
    {
        return $this->db->table('students')
            ->where('class', $class)
            ->where('deleted_at IS NULL', null, false)
            ->orderBy('lname', 'ASC')
            ->orderBy('fname', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * Normalise a class label supplied by a human or an AI import.
     */
    public function normaliseClassName(string $class): string
    {
        $class = trim($class);
        if ($class === '') {
            return '';
        }

        $compact = preg_replace('/[^A-Za-z0-9]/', '', strtoupper($class));
        $compact = preg_replace('/^JSS/', 'JS', $compact);
        $compact = preg_replace('/^SSS/', 'SS', $compact);

        foreach ($this->classes() as $configured) {
            if (strcasecmp($configured, $class) === 0 || strcasecmp($configured, $compact) === 0) {
                return $configured;
            }
        }

        return $compact;
    }
}
