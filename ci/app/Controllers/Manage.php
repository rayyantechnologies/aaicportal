<?php

namespace App\Controllers;

use App\Libraries\School;

/**
 * School setup and academic-calendar automation.
 */
class Manage extends BaseController
{
    public function index()
    {
        if ($redirect = $this->denyNonAdmins()) {
            return $redirect;
        }

        return redirect()->to(base_url('term'));
    }

    public function school()
    {
        if ($redirect = $this->denyNonAdmins()) {
            return $redirect;
        }

        $school = $this->schoolService();
        $classes = $school->classes();
        $counts = $school->classCounts();
        $tiers = $school->classTiers();
        $selected = $school->subjects();
        $catalog = $school->subjectCatalog();
        $health = $school->broadsheetHealth();

        $classRows = [];
        foreach ($classes as $index => $class) {
            $classRows[] = [
                'name'    => $class,
                'tier'    => $tiers[$class] ?? 'junior',
                'count'   => $counts[$class] ?? 0,
                'nic'     => trim((string) $school->var('nic_' . $class, '0')),
                'position'=> $index,
            ];
        }

        $inactive = [];
        foreach ($catalog as $code => $name) {
            if (! in_array($code, $selected, true)) {
                $inactive[$code] = $name;
            }
        }

        $this->render('manage/school', [
            'title'      => 'School Setup',
            'classes'    => $classRows,
            'tiers'      => $tiers,
            'subjects'   => $selected,
            'catalog'    => $catalog,
            'inactive'   => $inactive,
            'health'     => $health,
            'session'    => $school->currentSession(),
            'sessionLabel' => $school->sessionLabel($school->currentSession()),
            'term'       => $school->currentTerm(),
            'vars'       => $school->allVars(),
        ]);
    }

    public function saveClass()
    {
        if ($redirect = $this->denyNonAdmins()) {
            return $redirect;
        }

        $school = $this->schoolService();
        $action = (string) $this->request->getPost('action');

        try {
            if ($action === 'add') {
                $name = (string) $this->request->getPost('name');
                $tier = (string) $this->request->getPost('tier');
                $position = $this->request->getPost('position');
                $position = ($position === null || $position === '') ? null : (int) $position;

                $school->addClass($name, $position, $tier);
                $school->recalcNic();
                session()->setFlashdata('msg', 'Class "' . trim($name) . '" added. You can now promote students into it.');
            } elseif ($action === 'delete') {
                $school->removeClass((string) $this->request->getPost('name'));
                session()->setFlashdata('msg', 'Class removed.');
            } elseif ($action === 'reorder') {
                $order = $this->request->getPost('order');
                if (! is_array($order)) {
                    $order = [];
                }
                uksort($order, static function ($a, $b) use ($order) {
                    return (int) $order[$a] <=> (int) $order[$b];
                });
                $school->reorderClasses(array_keys($order));
                $school->recalcNic();
                session()->setFlashdata('msg', 'Class order saved.');
            } elseif ($action === 'tiers') {
                $tiers = $this->request->getPost('tier');
                if (! is_array($tiers)) {
                    $tiers = [];
                }
                $clean = [];
                foreach ($school->classes() as $class) {
                    $tier = $tiers[$class] ?? 'junior';
                    $clean[$class] = in_array($tier, ['junior', 'senior'], true) ? $tier : 'junior';
                }
                $school->setVar('class_tiers', json_encode($clean));
                session()->setFlashdata('msg', 'Class levels updated.');
            } else {
                session()->setFlashdata('error', 'Unknown class action.');
            }
        } catch (\Throwable $e) {
            session()->setFlashdata('error', $e->getMessage());
        }

        return redirect()->to(base_url('school'));
    }

    public function saveSubjects()
    {
        if ($redirect = $this->denyNonAdmins()) {
            return $redirect;
        }

        $school = $this->schoolService();
        $posted = $this->request->getPost('subjects');
        $positions = $this->request->getPost('positions');

        if (! is_array($posted)) {
            $posted = [];
        }
        if (! is_array($positions)) {
            $positions = [];
        }

        if (! $posted) {
            session()->setFlashdata('error', 'Keep at least one subject active.');
            return redirect()->to(base_url('school'));
        }

        $posted = array_values(array_unique(array_map('strval', $posted)));
        usort($posted, static function ($a, $b) use ($positions) {
            $pa = isset($positions[$a]) ? (int) $positions[$a] : 0;
            $pb = isset($positions[$b]) ? (int) $positions[$b] : 0;

            return $pa <=> $pb;
        });

        $school->setSubjects($posted);
        $result = $school->ensureBroadsheetSchema(false);

        $message = 'Subject list saved.';
        if ($result['added']) {
            $message .= ' Added score columns for: ' . implode(', ', array_map('strtoupper', $result['added'])) . '.';
        }
        if ($result['errors']) {
            session()->setFlashdata('error', implode(' ', $result['errors']));
        }
        session()->setFlashdata('msg', $message);

        return redirect()->to(base_url('school'));
    }

    public function addSubject()
    {
        if ($redirect = $this->denyNonAdmins()) {
            return $redirect;
        }

        $school = $this->schoolService();

        try {
            $code = (string) $this->request->getPost('code');
            $name = (string) $this->request->getPost('name');
            $school->saveSubject($code, $name, true);
            $result = $school->ensureBroadsheetSchema(false);

            $message = 'Subject ' . strtoupper(trim($code)) . ' saved.';
            if ($result['added']) {
                $message .= ' Score columns created.';
            }
            if ($result['errors']) {
                session()->setFlashdata('error', implode(' ', $result['errors']));
            }
            session()->setFlashdata('msg', $message);
        } catch (\Throwable $e) {
            session()->setFlashdata('error', $e->getMessage());
        }

        return redirect()->to(base_url('school'));
    }

    public function repairSchema()
    {
        if ($redirect = $this->denyNonAdmins()) {
            return $redirect;
        }

        $school = $this->schoolService();
        $rebuild = (bool) $this->request->getPost('rebuild_totals');

        $result = $school->ensureBroadsheetSchema($rebuild);

        $parts = [];
        if ($result['added']) {
            $parts[] = 'Added columns for ' . implode(', ', array_map('strtoupper', $result['added'])) . '.';
        }
        if ($result['rebuilt']) {
            $parts[] = 'Aggregate totals now include every score column.';
        }
        if ($result['errors']) {
            session()->setFlashdata('error', implode(' ', $result['errors']));
        }

        session()->setFlashdata('msg', $parts ? implode(' ', $parts) : 'Broadsheet schema is already healthy.');

        return redirect()->to(base_url('school'));
    }

    public function term()
    {
        if ($redirect = $this->denyNonAdmins()) {
            return $redirect;
        }

        $school = $this->schoolService();

        $this->render('manage/term', [
            'title'        => 'Academic Calendar',
            'summary'      => $school->sheetSummary(),
            'recent'       => $school->recentSessionTerms(15),
            'preview'      => $school->promotionPreview(),
            'classes'      => $school->classes(),
            'session'      => $school->currentSession(),
            'sessionLabel' => $school->sessionLabel($school->currentSession()),
            'term'         => $school->currentTerm(),
            'nextSession'  => $school->nextSession($school->currentSession()),
            'nextLabel'    => $school->sessionLabel($school->nextSession($school->currentSession())),
        ]);
    }

    public function advance()
    {
        if ($redirect = $this->denyNonAdmins()) {
            return $redirect;
        }

        $school = $this->schoolService();
        $promote = (bool) $this->request->getPost('promote');

        try {
            $result = $school->advanceTerm($promote, true);
            $message = 'Academic calendar moved to ' . $school->sessionLabel($result['new_session'])
                . ' term ' . $result['new_term'] . '.';

            if ($result['synced']) {
                $message .= ' Broadsheet: ' . (int) $result['synced']['added'] . ' student(s) added, '
                    . (int) $result['synced']['updated'] . ' updated.';
            }
            if ($result['promoted']) {
                $moves = [];
                foreach ($result['promoted'] as $move => $count) {
                    $moves[] = $move . ' (' . $count . ')';
                }
                $message .= ' Promotions: ' . implode(', ', $moves) . '.';
            }
            if (! empty($result['backup'])) {
                $message .= ' Backup saved.';
            }

            session()->setFlashdata('msg', $message);
        } catch (\Throwable $e) {
            session()->setFlashdata('error', 'Could not advance term: ' . $e->getMessage());
        }

        return redirect()->to(base_url('term'));
    }

    public function sync()
    {
        if ($redirect = $this->denyNonAdmins()) {
            return $redirect;
        }

        $school = $this->schoolService();

        try {
            $result = $school->syncBroadsheet();
            $message = 'Broadsheet synced for ' . $result['sessionterm'] . ': '
                . (int) $result['added'] . ' added, '
                . (int) $result['updated'] . ' updated, '
                . (int) $result['duplicates_removed'] . ' duplicate row(s) removed.';

            if (! empty($result['adopted_classes'])) {
                $message .= ' New classes detected: ' . implode(', ', $result['adopted_classes']) . '.';
            }
            session()->setFlashdata('msg', $message);
        } catch (\Throwable $e) {
            session()->setFlashdata('error', 'Could not sync broadsheet: ' . $e->getMessage());
        }

        return redirect()->to(base_url('term'));
    }

    public function promote()
    {
        if ($redirect = $this->denyNonAdmins()) {
            return $redirect;
        }

        $school = $this->schoolService();

        try {
            $moves = $school->promoteStudents();

            if (! $moves) {
                session()->setFlashdata('error', 'No students were promoted. Check that student classes match the configured order.');
            } else {
                $parts = [];
                foreach ($moves as $move => $count) {
                    $parts[] = $move . ' (' . $count . ')';
                }
                session()->setFlashdata('msg', 'Promotion complete: ' . implode(', ', $parts) . '.');
            }
        } catch (\Throwable $e) {
            session()->setFlashdata('error', 'Promotion failed: ' . $e->getMessage());
        }

        return redirect()->to(base_url('term'));
    }
}
