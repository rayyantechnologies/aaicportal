<?php

namespace App\Controllers;

use App\Libraries\School;

/**
 * JSON endpoints for the live score-sheet editor.
 */
class Scores extends BaseController
{
    /** @var array<string,int> */
    protected const LIMITS = ['cat' => 30, 'project' => 10, 'exam' => 60];

    /** @var string[]|null */
    protected $columnsCache;

    /** @var string[]|null */
    protected $subjectsCache;

    protected function columns(): array
    {
        if ($this->columnsCache === null) {
            $this->columnsCache = (new School())->broadsheetColumns();
        }

        return $this->columnsCache;
    }

    protected function subjects(): array
    {
        if ($this->subjectsCache === null) {
            $this->subjectsCache = (new School())->subjects();
        }

        return $this->subjectsCache;
    }

    public function save()
    {
        if ($redirect = $this->denyGuests()) {
            return $redirect;
        }

        $payload = $this->payload();
        $result = $this->saveOne($payload);

        if (! $result['success']) {
            return $this->response->setStatusCode($result['status'])->setJSON($result);
        }

        return $this->response->setJSON($result);
    }

    public function saveBatch()
    {
        if ($redirect = $this->denyGuests()) {
            return $redirect;
        }

        $payload = $this->payload();
        $items = $payload['scores'] ?? $payload['rows'] ?? [];

        if (! is_array($items)) {
            return $this->response->setStatusCode(400)->setJSON(['success' => false, 'message' => 'No scores were supplied.']);
        }

        $results = [];
        $saved = 0;
        $failed = 0;

        foreach ($items as $item) {
            $result = $this->saveOne(is_array($item) ? $item : []);
            $result['success'] ? $saved++ : $failed++;
            $results[] = $result;
        }

        return $this->response->setJSON([
            'success' => $failed === 0,
            'saved'   => $saved,
            'failed'  => $failed,
            'results' => $results,
            'message' => $saved . ' score(s) saved' . ($failed ? ', ' . $failed . ' failed.' : '.'),
        ]);
    }

    /**
     * Add a student directly from the score sheet and create their row in the
     * current term so editing can continue without leaving the page.
     */
    public function addStudent()
    {
        if ($redirect = $this->denyGuests()) {
            return $redirect;
        }

        $school = new School();
        $data = $this->payload();

        $adm = (int) preg_replace('/\D/', '', (string) ($data['adm'] ?? ''));
        $fname = trim((string) ($data['fname'] ?? ''));
        $lname = trim((string) ($data['lname'] ?? ''));
        $phone = trim((string) ($data['phone'] ?? ''));
        $class = trim((string) ($data['class'] ?? ''));
        $dob = trim((string) ($data['dob'] ?? ''));

        if ($adm <= 0 || $fname === '' || $lname === '') {
            return $this->response->setStatusCode(422)->setJSON([
                'success' => false,
                'message' => 'Admission number, first name and surname are required.',
            ]);
        }

        $exists = $school->db()->table('students')
            ->where('adm', $adm)
            ->where('deleted_at IS NULL', null, false)
            ->countAllResults();

        if ($exists) {
            return $this->response->setStatusCode(409)->setJSON([
                'success' => false,
                'message' => 'Admission number ' . $adm . ' already exists. Search for the student instead.',
            ]);
        }

        if ($class === '') {
            $class = $school->classes()[0] ?? '';
        }
        if ($class === '') {
            return $this->response->setStatusCode(422)->setJSON([
                'success' => false,
                'message' => 'Create a class in School Setup first.',
            ]);
        }

        if (! in_array($class, $school->classes(), true)) {
            try {
                $school->addClass($class);
            } catch (\Throwable $e) {
                return $this->response->setStatusCode(422)->setJSON([
                    'success' => false,
                    'message' => 'Invalid class: ' . $e->getMessage(),
                ]);
            }
        }

        $now = date('Y-m-d H:i:s');
        $id = $school->db()->table('students')->insert([
            'adm'        => $adm,
            'fname'      => $fname,
            'lname'      => $lname,
            'phone'      => $phone,
            'class'      => $class,
            'dob'        => $dob !== '' ? $dob : null,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => '0000-00-00 00:00:00',
        ], true);

        if (! $id) {
            return $this->response->setStatusCode(500)->setJSON([
                'success' => false,
                'message' => 'Could not save the student. Check the admission number and try again.',
            ]);
        }

        $school->ensureStudentSheetRow([
            'adm'   => $adm,
            'fname' => $fname,
            'lname' => $lname,
            'class' => $class,
        ]);
        $school->recalcNic();

        $sheet = $school->sheetRow($adm);

        return $this->response->setJSON([
            'success' => true,
            'message' => $lname . ' ' . $fname . ' added to ' . $class . '.',
            'student' => [
                'id'    => (int) $id,
                'adm'   => $adm,
                'name'  => trim($lname . ' ' . $fname),
                'class' => $class,
                'phone' => $phone,
            ],
            'row' => $sheet ? [
                'id'    => (int) $sheet['id'],
                'adm'   => $adm,
                'name'  => $sheet['name'],
                'class' => $class,
            ] : null,
        ]);
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    protected function saveOne(array $data): array
    {
        $id = (int) ($data['id'] ?? 0);
        $field = strtolower(trim((string) ($data['field'] ?? '')));

        if ($id <= 0) {
            return ['success' => false, 'status' => 422, 'message' => 'Missing score row.'];
        }

        if (! preg_match('/^([a-z][a-z0-9]{0,9})_(cat|project|exam)$/', $field, $match)) {
            return ['success' => false, 'status' => 422, 'message' => 'Invalid score field.'];
        }

        $subject = $match[1];
        $part = $match[2];
        if (! in_array($subject, $this->subjects(), true)) {
            return ['success' => false, 'status' => 422, 'message' => 'That subject is not active.'];
        }
        if (! in_array($field, $this->columns(), true)) {
            return ['success' => false, 'status' => 422, 'message' => 'That score column does not exist.'];
        }

        $model = new \App\Models\Broadsheet();
        $row = $model->find($id);
        if (! $row) {
            return ['success' => false, 'status' => 404, 'message' => 'Score row not found.'];
        }

        $raw = $data['value'] ?? null;
        if (is_string($raw) && trim($raw) === '') {
            $raw = 0;
        }
        if (! is_numeric($raw)) {
            return ['success' => false, 'status' => 422, 'message' => 'Enter a number for the score.'];
        }

        $max = self::LIMITS[$part];
        $value = (int) round((float) $raw);
        $clamped = max(0, min($max, $value));
        $previous = (int) ($row[$field] ?? 0);

        if ($previous === $clamped) {
            return [
                'success'  => true,
                'id'       => $id,
                'field'    => $field,
                'value'    => $clamped,
                'previous' => $previous,
                'unchanged'=> true,
                'clamped'  => $clamped !== $value,
                'totals'   => $this->totals($id),
                'message'  => $clamped !== $value
                    ? 'Score was limited to ' . $max . '.'
                    : 'No change.',
            ];
        }

        $updated = $model->update($id, [$field => $clamped]);
        if (! $updated) {
            return ['success' => false, 'status' => 500, 'message' => 'The score could not be saved.'];
        }

        return [
            'success'  => true,
            'id'       => $id,
            'field'    => $field,
            'value'    => $clamped,
            'previous' => $previous,
            'unchanged'=> false,
            'clamped'  => $clamped !== $value,
            'totals'   => $this->totals($id),
            'message'  => $clamped !== $value
                ? 'Score was adjusted to the allowed maximum of ' . $max . '.'
                : 'Saved.',
        ];
    }

    /**
     * @return array<string,int>
     */
    protected function totals(int $id): array
    {
        $row = (new \App\Models\Broadsheet())->find($id);

        if (! $row) {
            return ['cat' => 0, 'project' => 0, 'exam' => 0, 'total' => 0];
        }

        $cat = (int) ($row['cat_total'] ?? 0);
        $project = (int) ($row['project_total'] ?? 0);
        $exam = (int) ($row['exam_total'] ?? 0);

        return [
            'cat'     => $cat,
            'project' => $project,
            'exam'    => $exam,
            'total'   => $cat + $project + $exam,
        ];
    }

    /**
     * Accept either JSON or form-encoded requests.
     *
     * @return array<string,mixed>
     */
    protected function payload(): array
    {
        $json = $this->request->getJSON(true);

        return is_array($json) ? $json : $this->request->getPost();
    }
}
