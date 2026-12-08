<?php

namespace App\Controllers;

use App\Libraries\CommentWriter;
use App\Libraries\DataParser;
use App\Libraries\Groq;
use App\Libraries\School;

/**
 * AI-assisted imports, report-card comments and Groq settings.
 */
class Assistant extends BaseController
{
    // -----------------------------------------------------------------
    // Settings
    // -----------------------------------------------------------------

    public function settings()
    {
        if ($redirect = $this->denyNonAdmins()) {
            return $redirect;
        }

        $school = new School();
        $groq = new Groq($school);

        $this->render('manage/settings', [
            'title'      => 'AI Settings',
            'configured' => $groq->isConfigured(),
            'hasEnvKey'  => $groq->hasEnvKey(),
            'maskedKey'  => $groq->maskedKey(),
            'model'      => $groq->model(),
            'baseUrl'    => $groq->baseUrl(),
            'models'     => [
                'llama-3.3-70b-versatile',
                'llama-3.1-8b-instant',
                'openai/gpt-oss-120b',
                'openai/gpt-oss-20b',
                'meta-llama/llama-4-scout-17b-16e-instruct',
            ],
        ]);
    }

    public function saveSettings()
    {
        if ($redirect = $this->denyNonAdmins()) {
            return $redirect;
        }

        $school = new School();
        $key = trim((string) $this->request->getPost('api_key'));
        $model = trim((string) $this->request->getPost('model'));
        $base = trim((string) $this->request->getPost('base_url'));
        $clear = (bool) $this->request->getPost('clear_key');

        try {
            if ($clear) {
                $school->setVar('groq_api_key', '');
            } elseif ($key !== '') {
                $school->setVar('groq_api_key', $key);
            }

            $school->setVar('groq_model', $model !== '' ? $model : 'llama-3.3-70b-versatile');
            $school->setVar('groq_base_url', $base !== '' ? rtrim($base, '/') : 'https://api.groq.com/openai/v1');

            session()->setFlashdata('msg', 'AI settings saved.');
        } catch (\Throwable $e) {
            session()->setFlashdata('error', 'Could not save AI settings: ' . $e->getMessage());
        }

        return redirect()->to(base_url('settings'));
    }

    public function testSettings()
    {
        if ($redirect = $this->denyNonAdmins()) {
            return $redirect;
        }

        try {
            $groq = new Groq(new School());
            if (! $groq->isConfigured()) {
                throw new \RuntimeException('Add an API key first.');
            }
            $reply = $groq->testConnection();
            session()->setFlashdata('msg', 'Groq connection successful: ' . $reply);
        } catch (\Throwable $e) {
            session()->setFlashdata('error', 'Groq test failed: ' . $e->getMessage());
        }

        return redirect()->to(base_url('settings'));
    }

    // -----------------------------------------------------------------
    // Messy-data import
    // -----------------------------------------------------------------

    public function import()
    {
        if ($redirect = $this->denyNonAdmins()) {
            return $redirect;
        }

        $school = new School();
        $groq = new Groq($school);

        $this->render('manage/import', [
            'title'      => 'AI Data Import',
            'configured' => $groq->isConfigured(),
            'model'      => $groq->model(),
            'classes'    => $school->classes(),
            'subjects'   => $school->subjectOptions(),
            'session'    => $school->sessionLabel($school->currentSession()),
            'term'       => $school->currentTerm(),
        ]);
    }

    public function analyze()
    {
        if ($redirect = $this->denyNonAdmins()) {
            return $redirect;
        }

        $school = new School();
        $target = $this->request->getPost('target') === 'scores' ? 'scores' : 'students';
        $raw = trim((string) $this->request->getPost('raw_text'));
        $file = $this->request->getFile('datafile');

        if ($file && $file->isValid() && ! $file->hasMoved()) {
            if ($file->getSize() > 3 * 1024 * 1024) {
                session()->setFlashdata('error', 'The uploaded file is larger than 3 MB.');

                return redirect()->to(base_url('import'));
            }

            try {
                $raw = $file->getContents();
            } catch (\Throwable $e) {
                session()->setFlashdata('error', 'Could not read the uploaded file: ' . $e->getMessage());

                return redirect()->to(base_url('import'));
            }
        }

        $raw = trim((string) $raw);
        if ($raw === '') {
            session()->setFlashdata('error', 'Paste some data or choose a CSV/text file first.');

            return redirect()->to(base_url('import'));
        }

        // Keep a single request within sensible token limits.
        if (strlen($raw) > 250000) {
            $raw = substr($raw, 0, 250000);
        }

        $context = [
            'classes'  => $school->classes(),
            'subjects' => $school->subjectCatalog(),
        ];

        $warnings = [];
        $rows = [];
        $engine = 'fallback';
        $groq = new Groq($school);

        if ($groq->isConfigured()) {
            try {
                $chunks = $this->chunkInput($raw);
                foreach ($chunks as $index => $chunk) {
                    $result = $groq->structure($chunk, $target, $context);
                    $rows = array_merge($rows, $result['rows']);
                    foreach ($result['warnings'] as $warning) {
                        $warnings[] = $warning;
                    }
                    if (count($chunks) > 1) {
                        $warnings[] = 'AI processed part ' . ($index + 1) . ' of ' . count($chunks) . '.';
                    }
                }
                $engine = 'groq';
            } catch (\Throwable $e) {
                $warnings[] = 'AI extraction failed: ' . $e->getMessage();
                $rows = [];
            }
        }

        if (! $rows) {
            $parser = new DataParser();
            $fallback = $parser->parse($raw, $target, $context);
            $rows = $fallback['rows'];
            $warnings = array_merge($warnings, $fallback['warnings']);
            $engine = 'fallback';
        }

        $rows = array_slice($rows, 0, 1000);
        $rows = $target === 'scores'
            ? $this->normaliseScoreRows($rows, $school)
            : $this->normaliseStudentRows($rows, $school);

        if (! $rows && $engine === 'groq') {
            $parser = new DataParser();
            $fallback = $parser->parse($raw, $target, $context);
            $rows = $target === 'scores'
                ? $this->normaliseScoreRows($fallback['rows'], $school)
                : $this->normaliseStudentRows($fallback['rows'], $school);
            $warnings = array_merge($warnings, $fallback['warnings']);
            $engine = 'fallback';
        }

        if (! $rows) {
            session()->setFlashdata('error', 'No usable rows were detected. ' . implode(' ', array_slice($warnings, 0, 3)));

            return redirect()->to(base_url('import'));
        }

        $token = $this->storeImport([
            'target'   => $target,
            'rows'     => $rows,
            'warnings' => $warnings,
            'engine'   => $engine,
        ]);

        if ($token === null) {
            session()->setFlashdata('error', 'Could not prepare the import preview. Check that the writable/cache folder is writable.');

            return redirect()->to(base_url('import'));
        }

        $this->render('manage/import_preview', [
            'title'    => 'Import Preview',
            'token'    => $token,
            'target'   => $target,
            'rows'     => $rows,
            'warnings' => $warnings,
            'engine'   => $engine,
            'classes'  => $school->classes(),
            'subjects' => $school->subjectOptions(),
        ]);
    }

    public function commitImport()
    {
        if ($redirect = $this->denyNonAdmins()) {
            return $redirect;
        }

        $school = new School();
        $token = (string) $this->request->getPost('token');

        if (! preg_match('/^[a-f0-9]{32}$/', $token)) {
            session()->setFlashdata('error', 'The import preview expired. Please analyse the data again.');

            return redirect()->to(base_url('import'));
        }

        $payload = $this->loadImport($token);
        if ($payload === null) {
            session()->setFlashdata('error', 'The import preview expired. Please analyse the data again.');

            return redirect()->to(base_url('import'));
        }

        $target = $payload['target'];
        $postedRows = $this->request->getPost('rows');
        $skip = $this->request->getPost('skip');
        $skip = is_array($skip) ? array_map('strval', array_keys($skip)) : [];

        // Start from the stored payload so a long import is never truncated by
        // PHP's max_input_vars limit, then overlay any edits from the browser.
        $rows = $payload['rows'];
        if (is_array($postedRows) && $postedRows) {
            foreach ($postedRows as $index => $postedRow) {
                if (is_array($postedRow) && isset($rows[$index]) && is_array($rows[$index])) {
                    $rows[$index] = array_merge($rows[$index], $postedRow);
                }
            }
        }

        $cleanRows = [];
        foreach ($rows as $index => $row) {
            if (in_array((string) $index, $skip, true) || ! is_array($row)) {
                continue;
            }
            $cleanRows[] = $row;
        }

        if (! $cleanRows) {
            session()->setFlashdata('error', 'No rows were selected for import.');

            return redirect()->to(base_url('import'));
        }

        try {
            $summary = $target === 'scores'
                ? $this->commitScores($cleanRows, $school)
                : $this->commitStudents($cleanRows, $school);

            $this->deleteImport($token);

            $message = $target === 'scores'
                ? 'Score import complete: ' . $summary['updated'] . ' updated, ' . $summary['created'] . ' created, ' . $summary['skipped'] . ' skipped.'
                : 'Admissions import complete: ' . $summary['created'] . ' created, ' . $summary['updated'] . ' updated, ' . $summary['skipped'] . ' skipped.';

            if (! empty($summary['warnings'])) {
                $message .= ' Notes: ' . implode(' ', array_slice($summary['warnings'], 0, 4));
            }

            session()->setFlashdata('msg', $message);
        } catch (\Throwable $e) {
            session()->setFlashdata('error', 'Import failed: ' . $e->getMessage());
        }

        return redirect()->to(base_url('import'));
    }

    // -----------------------------------------------------------------
    // Comment studio
    // -----------------------------------------------------------------

    public function comments()
    {
        if ($redirect = $this->denyGuests()) {
            return $redirect;
        }

        $school = new School();
        $classes = $school->classes();
        $class = (string) $this->request->getGet('class');
        if ($class === '' || ! in_array($class, $classes, true)) {
            $class = $classes[0] ?? '';
        }

        $this->renderCommentStudio($school, $class, [], null);
    }

    public function generateComments()
    {
        if ($redirect = $this->denyGuests()) {
            return $redirect;
        }

        $school = new School();
        $classes = $school->classes();
        $class = (string) $this->request->getPost('class');
        if (! in_array($class, $classes, true)) {
            $class = $classes[0] ?? '';
        }

        $selected = $this->request->getPost('selected');
        $selected = is_array($selected) ? array_map('strval', $selected) : [];

        $rows = $this->buildCommentRows($school, $class, $selected);
        if (! $rows) {
            session()->setFlashdata('error', 'No students with score data were found for that class.');

            return redirect()->to(base_url('comments?class=' . urlencode($class)));
        }

        $styleBank = $school->classPastComments($class, 25);
        if (! $styleBank) {
            $styleBank = $school->allPastComments(25);
        }

        $payload = [];
        foreach ($rows as $row) {
            $payload[] = [
                'adm'           => $row['adm'],
                'name'          => $row['name'],
                'class'         => $class,
                'average'       => $row['average'],
                'band'          => $row['band'],
                'best_subjects' => $row['best_names'],
                'weak_subjects' => $row['weak_names'],
                'present'       => $row['present'],
                'absent'        => $row['absent'],
                'past_comments' => $row['past'],
            ];
        }

        $suggestions = [];
        $engine = 'fallback';
        $groq = new Groq($school);

        if ($groq->isConfigured()) {
            try {
                $suggestions = $groq->comments($payload, $styleBank);
                $engine = 'groq';
            } catch (\Throwable $e) {
                session()->setFlashdata('error', 'AI comment generation failed, so the built-in writer was used: ' . $e->getMessage());
            }
        }

        $writer = new CommentWriter();
        foreach ($rows as $row) {
            $adm = (string) $row['adm'];
            if (! isset($suggestions[$adm]) || trim((string) $suggestions[$adm]) === '') {
                $suggestions[$adm] = $writer->write([
                    'name'    => $row['name'],
                    'average' => $row['average'],
                    'band'    => $row['band'],
                    'best'    => $row['best'],
                    'weak'    => $row['weak'],
                    'present' => $row['present'],
                    'absent'  => $row['absent'],
                ], $row['past'], $styleBank);
            }
        }

        $this->renderCommentStudio($school, $class, $suggestions, $engine);
    }

    public function saveComments()
    {
        if ($redirect = $this->denyGuests()) {
            return $redirect;
        }

        $school = new School();
        $class = (string) $this->request->getPost('class');
        $comments = $this->request->getPost('comments');

        if (! is_array($comments)) {
            session()->setFlashdata('error', 'No comments were submitted.');

            return redirect()->to(base_url('comments?class=' . urlencode($class)));
        }

        $saved = 0;
        $skipped = 0;

        foreach ($comments as $adm => $comment) {
            $adm = (int) $adm;
            $comment = trim((string) $comment);
            if ($adm <= 0 || $comment === '') {
                $skipped++;
                continue;
            }

            if ($school->saveComment($adm, $class, $comment)) {
                $saved++;
            } else {
                $skipped++;
            }
        }

        session()->setFlashdata('msg', $saved . ' comment(s) saved for ' . $school->sessionLabel($school->currentSession()) . ' term ' . $school->currentTerm() . '.' . ($skipped ? ' ' . $skipped . ' skipped.' : ''));

        return redirect()->to(base_url('comments?class=' . urlencode($class)));
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    /**
     * @return array<int,array<string,mixed>>
     */
    protected function buildCommentRows(School $school, string $class, array $selected = []): array
    {
        $students = $school->studentsInClass($class);
        if (! $students) {
            return [];
        }

        $adms = [];
        foreach ($students as $student) {
            $adms[] = (int) $student['adm'];
        }

        $session = $school->currentSession();
        $term = $school->currentTerm();
        $st = $school->sessionTerm();
        $subjects = $school->subjects();

        // Batch the database work: the portal may be hosted far from the
        // browser, so one query per student quickly becomes too slow.
        $sheetMap = [];
        $rowSet = $school->db()->table('broadsheet')
            ->where('sessionterm', $st)
            ->whereIn('students_id', $adms)
            ->get()
            ->getResultArray();
        foreach ($rowSet as $row) {
            $adm = (int) $row['students_id'];
            if (! isset($sheetMap[$adm])) {
                $sheetMap[$adm] = $row;
            }
        }

        $indivMap = [];
        $indivSet = $school->db()->table('indiv_students')
            ->where('session', $session)
            ->where('term', (string) $term)
            ->whereIn('students_id', $adms)
            ->orderBy('id', 'DESC')
            ->get()
            ->getResultArray();
        foreach ($indivSet as $row) {
            $adm = (int) $row['students_id'];
            if (! isset($indivMap[$adm])) {
                $indivMap[$adm] = $row;
            }
        }

        $pastMap = [];
        $pastSet = $school->db()->table('indiv_students')
            ->select('students_id,comment')
            ->whereIn('students_id', $adms)
            ->where('comment !=', '')
            ->orderBy('session', 'DESC')
            ->orderBy('term', 'DESC')
            ->get()
            ->getResultArray();
        foreach ($pastSet as $row) {
            $adm = (int) $row['students_id'];
            $comment = trim((string) $row['comment']);
            if ($comment !== '' && count($pastMap[$adm] ?? []) < 8) {
                $pastMap[$adm][] = $comment;
            }
        }

        // If the current sheet has not been filled yet, use the most recent
        // scored term as a reference (clearly flagged in the UI).
        $previousMap = [];
        $previousSet = $school->db()->table('broadsheet')
            ->whereIn('students_id', $adms)
            ->where('sessionterm !=', $st)
            ->orderBy('sessionterm', 'DESC')
            ->orderBy('id', 'DESC')
            ->get()
            ->getResultArray();
        foreach ($previousSet as $row) {
            $adm = (int) $row['students_id'];
            if (isset($previousMap[$adm])) {
                continue;
            }
            $total = (int) ($row['cat_total'] ?? 0) + (int) ($row['project_total'] ?? 0) + (int) ($row['exam_total'] ?? 0);
            if ($total > 0) {
                $previousMap[$adm] = $row;
            }
        }

        $rows = [];
        foreach ($students as $student) {
            $adm = (int) $student['adm'];
            if ($selected && ! in_array((string) $adm, $selected, true)) {
                continue;
            }

            $sheet = $sheetMap[$adm] ?? null;
            $scoreSource = $st;
            $currentTotal = is_array($sheet)
                ? (int) ($sheet['cat_total'] ?? 0) + (int) ($sheet['project_total'] ?? 0) + (int) ($sheet['exam_total'] ?? 0)
                : 0;
            if ($currentTotal <= 0 && isset($previousMap[$adm])) {
                $sheet = $previousMap[$adm];
                $scoreSource = (string) $sheet['sessionterm'];
            }

            $indiv = $indivMap[$adm] ?? null;
            $performance = $school->performance($sheet, $subjects);
            $past = $pastMap[$adm] ?? [];

            $bestNames = [];
            foreach ($performance['best'] as $subject) {
                $bestNames[] = $subject['name'];
            }
            $weakNames = [];
            foreach ($performance['weak'] as $subject) {
                $weakNames[] = $subject['name'];
            }

            $rows[] = [
                'adm'        => $adm,
                'name'       => trim(trim((string) $student['lname']) . ' ' . trim((string) $student['fname'])),
                'class'      => $class,
                'average'    => $performance['average'],
                'band'       => $performance['band'],
                'best'       => $performance['best'],
                'weak'       => $performance['weak'],
                'best_names' => $bestNames,
                'weak_names' => $weakNames,
                'present'    => (int) ($indiv['present'] ?? 0),
                'absent'     => (int) ($indiv['absent'] ?? 0),
                'existing'   => trim((string) ($indiv['comment'] ?? '')),
                'past'       => $past,
                'has_scores' => $sheet !== null,
                'score_source' => $scoreSource,
                'current_scores' => $currentTotal > 0,
            ];
        }

        return $rows;
    }

    protected function renderCommentStudio(School $school, string $class, array $suggestions, ?string $engine): void
    {
        $this->render('manage/comments', [
            'title'       => 'Comment Studio',
            'classes'     => $school->classes(),
            'class'       => $class,
            'rows'        => $this->buildCommentRows($school, $class),
            'suggestions' => $suggestions,
            'engine'      => $engine,
            'session'     => $school->sessionLabel($school->currentSession()),
            'term'        => $school->currentTerm(),
        ]);
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    protected function normaliseStudentRows(array $rows, School $school): array
    {
        $clean = [];
        $classes = $school->classes();

        foreach ($rows as $row) {
            $adm = preg_replace('/\D/', '', (string) ($row['adm'] ?? ''));
            if ($adm === '') {
                continue;
            }

            $fname = trim((string) ($row['fname'] ?? ''));
            $lname = trim((string) ($row['lname'] ?? ''));
            $full = trim((string) ($row['name'] ?? ''));

            if (($fname === '' || $lname === '') && $full !== '') {
                $parts = preg_split('/\s+/', $full);
                if (count($parts) > 1) {
                    $last = array_pop($parts);
                    $fname = $fname !== '' ? $fname : implode(' ', $parts);
                    $lname = $lname !== '' ? $lname : $last;
                } elseif ($fname === '') {
                    $fname = $full;
                }
            }

            $class = trim((string) ($row['class'] ?? ''));
            if ($class !== '') {
                $class = $school->normaliseClassName($class);
                if ($class !== '' && ! in_array($class, $classes, true)) {
                    // Keep it; commit will adopt it autonomously.
                }
            }

            $dob = trim((string) ($row['dob'] ?? ''));
            if ($dob !== '') {
                $time = strtotime($dob);
                $dob = $time ? date('Y-m-d', $time) : '';
            }

            $clean[] = [
                'adm'   => $adm,
                'fname' => $fname,
                'lname' => $lname,
                'phone' => trim((string) ($row['phone'] ?? '')),
                'class' => $class,
                'dob'   => $dob,
            ];
        }

        return $clean;
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    protected function normaliseScoreRows(array $rows, School $school): array
    {
        $clean = [];
        $active = $school->subjects();
        $lookup = [];
        foreach ($school->subjectCatalog() as $code => $name) {
            $lookup[strtolower($code)] = $code;
            $lookup[strtolower(preg_replace('/[^a-z0-9]/i', '', $name))] = $code;
            foreach (preg_split('/\s*\/\s*/', $name) as $alias) {
                $lookup[strtolower(preg_replace('/[^a-z0-9]/i', '', $alias))] = $code;
            }
        }

        foreach ($rows as $row) {
            $adm = preg_replace('/\D/', '', (string) ($row['adm'] ?? ''));
            $subjectRaw = trim((string) ($row['subject'] ?? ''));
            $key = strtolower(preg_replace('/[^a-z0-9]/i', '', $subjectRaw));
            $subject = $lookup[$key] ?? strtolower($subjectRaw);

            if ($adm === '' || $subject === '' || ! in_array($subject, $active, true)) {
                continue;
            }

            $clean[] = [
                'adm'     => $adm,
                'subject' => $subject,
                'cat'     => (int) ($row['cat'] ?? 0),
                'project' => (int) ($row['project'] ?? 0),
                'exam'    => (int) ($row['exam'] ?? 0),
            ];
        }

        return $clean;
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<string,mixed>
     */
    protected function commitStudents(array $rows, School $school): array
    {
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $warnings = [];
        $touched = [];
        $now = date('Y-m-d H:i:s');

        foreach ($rows as $row) {
            $adm = (int) preg_replace('/\D/', '', (string) ($row['adm'] ?? ''));
            $fname = trim((string) ($row['fname'] ?? ''));
            $lname = trim((string) ($row['lname'] ?? ''));
            $phone = trim((string) ($row['phone'] ?? ''));
            $class = trim((string) ($row['class'] ?? ''));
            $dob = trim((string) ($row['dob'] ?? ''));

            if ($adm <= 0) {
                $skipped++;
                continue;
            }

            if ($class !== '') {
                $class = $school->normaliseClassName($class);
                if ($class !== '' && ! in_array($class, $school->classes(), true)) {
                    try {
                        $school->addClass($class);
                        $warnings[] = 'New class ' . $class . ' was added automatically.';
                    } catch (\Throwable $e) {
                        $warnings[] = 'Could not add class ' . $class . ': ' . $e->getMessage();
                    }
                }
            }

            $existing = $school->db()->table('students')
                ->where('adm', $adm)
                ->where('deleted_at IS NULL', null, false)
                ->orderBy('id', 'ASC')
                ->get(1)
                ->getRowArray();

            if ($existing) {
                $changes = ['updated_at' => $now];
                if ($fname !== '') {
                    $changes['fname'] = $fname;
                }
                if ($lname !== '') {
                    $changes['lname'] = $lname;
                }
                if ($phone !== '') {
                    $changes['phone'] = $phone;
                }
                if ($class !== '') {
                    $changes['class'] = $class;
                }
                if ($dob !== '') {
                    $changes['dob'] = $dob;
                }

                $school->db()->table('students')->where('id', $existing['id'])->update($changes);
                $updated++;
                $touched[] = ['adm' => $adm, 'fname' => $fname ?: $existing['fname'], 'lname' => $lname ?: $existing['lname'], 'class' => $class ?: $existing['class']];
                continue;
            }

            if ($fname === '' && $lname === '') {
                $skipped++;
                continue;
            }

            if ($class === '') {
                $class = $school->classes()[0] ?? '';
            }
            if ($class === '') {
                $skipped++;
                continue;
            }

            $school->db()->table('students')->insert([
                'adm'        => $adm,
                'fname'      => $fname,
                'lname'      => $lname,
                'phone'      => $phone,
                'class'      => $class,
                'dob'        => $dob !== '' ? $dob : null,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => '0000-00-00 00:00:00',
            ]);
            $created++;
            $touched[] = ['adm' => $adm, 'fname' => $fname, 'lname' => $lname, 'class' => $class];
        }

        foreach ($touched as $student) {
            $school->ensureStudentSheetRow($student);
        }
        $school->recalcNic();

        return [
            'created'  => $created,
            'updated'  => $updated,
            'skipped'  => $skipped,
            'warnings' => $warnings,
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<string,mixed>
     */
    protected function commitScores(array $rows, School $school): array
    {
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $warnings = [];
        $st = $school->sessionTerm();

        foreach ($rows as $row) {
            $adm = (int) preg_replace('/\D/', '', (string) ($row['adm'] ?? ''));
            $subject = strtolower(trim((string) ($row['subject'] ?? '')));

            if ($adm <= 0 || ! in_array($subject, $school->subjects(), true)) {
                $skipped++;
                continue;
            }

            $student = $school->db()->table('students')
                ->where('adm', $adm)
                ->where('deleted_at IS NULL', null, false)
                ->get(1)
                ->getRowArray();

            if (! $student) {
                $skipped++;
                continue;
            }

            $school->ensureStudentSheetRow($student, $st);
            $sheet = $school->db()->table('broadsheet')
                ->where('students_id', $adm)
                ->where('sessionterm', $st)
                ->orderBy('id', 'ASC')
                ->get(1)
                ->getRowArray();

            if (! $sheet) {
                $skipped++;
                continue;
            }

            $cat = (int) ($row['cat'] ?? 0);
            $project = (int) ($row['project'] ?? 0);
            $exam = (int) ($row['exam'] ?? 0);

            if ($cat < 0 || $cat > 30 || $project < 0 || $project > 10 || $exam < 0 || $exam > 60) {
                $warnings[] = 'Scores for ADM ' . $adm . ' (' . strtoupper($subject) . ') were clamped to the 30/10/60 scale.';
            }

            $cat = max(0, min(30, $cat));
            $project = max(0, min(10, $project));
            $exam = max(0, min(60, $exam));

            $school->db()->table('broadsheet')
                ->where('id', $sheet['id'])
                ->update([
                    $subject . '_cat'     => $cat,
                    $subject . '_project' => $project,
                    $subject . '_exam'    => $exam,
                ]);

            if ((int) $sheet['cat_total'] + (int) $sheet['project_total'] + (int) $sheet['exam_total'] > 0) {
                $updated++;
            } else {
                $created++;
            }
        }

        return [
            'created'  => $created,
            'updated'  => $updated,
            'skipped'  => $skipped,
            'warnings' => $warnings,
        ];
    }

    /**
     * @return string[]
     */
    protected function chunkInput(string $raw, int $maxChars = 14000): array
    {
        if (strlen($raw) <= $maxChars) {
            return [$raw];
        }

        $lines = preg_split('/\r\n|\r|\n/', $raw);
        $chunks = [];
        $buffer = '';

        foreach ($lines as $line) {
            if (strlen($buffer) + strlen($line) + 1 > $maxChars && $buffer !== '') {
                $chunks[] = $buffer;
                $buffer = '';
            }
            $buffer .= $line . "\n";
        }

        if (trim($buffer) !== '') {
            $chunks[] = $buffer;
        }

        return $chunks ?: [$raw];
    }

    /**
     * @param array<string,mixed> $payload
     */
    protected function storeImport(array $payload): ?string
    {
        $directory = WRITEPATH . 'cache' . DIRECTORY_SEPARATOR . 'imports';
        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            return null;
        }

        // Drop abandoned previews after an hour.
        foreach (glob($directory . DIRECTORY_SEPARATOR . '*.json') ?: [] as $old) {
            if (is_file($old) && filemtime($old) < time() - 3600) {
                @unlink($old);
            }
        }

        try {
            $token = bin2hex(random_bytes(16));
        } catch (\Throwable $e) {
            return null;
        }

        $payload['created_at'] = time();
        $file = $directory . DIRECTORY_SEPARATOR . $token . '.json';

        return file_put_contents($file, json_encode($payload, JSON_UNESCAPED_UNICODE)) !== false ? $token : null;
    }

    /**
     * @return array<string,mixed>|null
     */
    protected function loadImport(string $token): ?array
    {
        $file = WRITEPATH . 'cache' . DIRECTORY_SEPARATOR . 'imports' . DIRECTORY_SEPARATOR . $token . '.json';
        if (! is_file($file)) {
            return null;
        }

        $payload = json_decode((string) file_get_contents($file), true);

        return is_array($payload) ? $payload : null;
    }

    protected function deleteImport(string $token): void
    {
        $file = WRITEPATH . 'cache' . DIRECTORY_SEPARATOR . 'imports' . DIRECTORY_SEPARATOR . $token . '.json';
        if (is_file($file)) {
            @unlink($file);
        }
    }
}
