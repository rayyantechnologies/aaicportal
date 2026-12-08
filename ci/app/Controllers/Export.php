<?php

namespace App\Controllers;

use App\Libraries\School;

/**
 * CSV / JSON / SQL data exports.
 */
class Export extends BaseController
{
    public function index()
    {
        if ($redirect = $this->denyNonAdmins()) {
            return $redirect;
        }

        $school = new School();
        $db = $school->db();

        $this->render('manage/export', [
            'title'        => 'Data Export',
            'session'      => $school->currentSession(),
            'sessionLabel' => $school->sessionLabel($school->currentSession()),
            'term'         => $school->currentTerm(),
            'sessionterm'  => $school->sessionTerm(),
            'classes'      => $school->classes(),
            'recent'       => $school->recentSessionTerms(20),
            'counts'       => [
                'students'    => $db->table('students')->where('deleted_at IS NULL', null, false)->countAllResults(),
                'broadsheet'  => $db->table('broadsheet')->countAllResults(),
                'comments'    => $db->table('indiv_students')->countAllResults(),
                'subjects'    => $db->table('subjects')->countAllResults(),
            ],
        ]);
    }

    public function download()
    {
        if ($redirect = $this->denyNonAdmins()) {
            return $redirect;
        }

        $school = new School();
        $type = (string) $this->request->getGet('type');
        $st = trim((string) $this->request->getGet('st'));
        $class = trim((string) $this->request->getGet('class'));

        if ($st === '') {
            $st = $school->sessionTerm();
        }

        switch ($type) {
            case 'students':
                return $this->csv('aaic_students_' . date('Ymd_His') . '.csv', $this->studentsRows($school), [
                    'id', 'adm', 'fname', 'lname', 'phone', 'class', 'dob', 'created_at',
                ]);

            case 'broadsheet':
                return $this->broadsheetCsv($school, $st, $class);

            case 'scores':
                return $this->scoresMatrixCsv($school, $st, $class);

            case 'comments':
                return $this->commentsCsv($school, $st);

            case 'variables':
                return $this->csv('aaic_variables_' . date('Ymd_His') . '.csv', $this->variablesRows($school), ['id', 'name', 'value']);

            case 'json':
                return $this->jsonBackup($school);

            case 'sql':
                return $this->sqlBackup($school);

            default:
                session()->setFlashdata('error', 'Unknown export type.');

                return redirect()->to(base_url('export'));
        }
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    protected function studentsRows(School $school): array
    {
        return $school->db()->table('students')
            ->where('deleted_at IS NULL', null, false)
            ->orderBy('class', 'ASC')
            ->orderBy('lname', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    protected function variablesRows(School $school): array
    {
        return $school->db()->table('variable')
            ->select('id,name,value')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();
    }

    protected function broadsheetCsv(School $school, string $st, string $class)
    {
        $columns = $school->broadsheetColumns();
        $builder = $school->db()->table('broadsheet')->where('sessionterm', $st);
        if ($class !== '') {
            $builder->where('class', $class);
        }
        $rows = $builder->orderBy('class', 'ASC')->orderBy('name', 'ASC')->get()->getResultArray();

        return $this->csv('aaic_broadsheet_' . $st . '_' . date('Ymd_His') . '.csv', $rows, $columns);
    }

    protected function scoresMatrixCsv(School $school, string $st, string $class)
    {
        $subjects = $school->subjects();
        $catalog = $school->subjectCatalog();
        $columns = $school->broadsheetColumns();

        $builder = $school->db()->table('broadsheet')->where('sessionterm', $st);
        if ($class !== '') {
            $builder->where('class', $class);
        }
        $rows = $builder->orderBy('class', 'ASC')->orderBy('name', 'ASC')->get()->getResultArray();

        $headers = ['ADM', 'NAME', 'CLASS'];
        foreach ($subjects as $code) {
            $label = strtoupper($code) . ' - ' . ($catalog[$code] ?? $code);
            $headers[] = $label . ' CAT';
            $headers[] = $label . ' PROJECT';
            $headers[] = $label . ' EXAM';
            $headers[] = $label . ' TOTAL';
        }

        $data = [];
        foreach ($rows as $row) {
            $line = [
                $row['students_id'] ?? '',
                $row['name'] ?? '',
                $row['class'] ?? '',
            ];

            foreach ($subjects as $code) {
                foreach (['cat', 'project', 'exam', 'total'] as $part) {
                    $field = $code . '_' . $part;
                    $line[] = in_array($field, $columns, true) ? ($row[$field] ?? 0) : '';
                }
            }

            $data[] = array_combine($headers, $line);
        }

        return $this->csv('aaic_scores_' . $st . '_' . date('Ymd_His') . '.csv', $data, $headers);
    }

    protected function commentsCsv(School $school, string $st)
    {
        $rows = $school->db()->table('indiv_students')
            ->select('indiv_students.id,indiv_students.students_id,indiv_students.session,indiv_students.term,indiv_students.class,indiv_students.present,indiv_students.absent,indiv_students.paid,indiv_students.balance,indiv_students.comment,students.lname,students.fname')
            ->join('students', 'students.adm = indiv_students.students_id', 'left')
            ->orderBy('indiv_students.id', 'DESC')
            ->get()
            ->getResultArray();

        return $this->csv('aaic_comments_' . date('Ymd_His') . '.csv', $rows, [
            'id', 'students_id', 'session', 'term', 'class', 'present', 'absent', 'paid', 'balance', 'comment', 'lname', 'fname',
        ]);
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @param string[] $headers
     */
    protected function csv(string $filename, array $rows, array $headers, bool $useHeaderRow = true)
    {
        $handle = fopen('php://temp', 'r+');
        if ($useHeaderRow) {
            fputcsv($handle, $headers);
        }

        foreach ($rows as $row) {
            if (! $useHeaderRow) {
                $line = array_map([$this, 'safeCsvValue'], array_values($row));
                fputcsv($handle, $line);
                continue;
            }

            $line = [];
            foreach ($headers as $header) {
                $line[] = $this->safeCsvValue($row[$header] ?? '');
            }
            fputcsv($handle, $line);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody("\xEF\xBB\xBF" . $csv);
    }

    protected function safeCsvValue($value): string
    {
        if ($value === null) {
            return '';
        }

        $value = (string) $value;
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
            return "'" . $value;
        }

        return $value;
    }

    protected function jsonBackup(School $school)
    {
        $db = $school->db();
        $tables = $this->tableNames($school);
        $data = [
            'generated_at' => date('c'),
            'session'      => $school->currentSession(),
            'term'         => $school->currentTerm(),
            'tables'       => [],
        ];

        foreach ($tables as $table) {
            $data['tables'][$table] = $db->table($table)->get()->getResultArray();
        }

        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        return $this->response
            ->setHeader('Content-Type', 'application/json; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="aaic_backup_' . date('Ymd_His') . '.json"')
            ->setBody($json);
    }

    protected function sqlBackup(School $school)
    {
        $db = $school->db();
        $tables = $this->tableNames($school);
        $out = "-- AAIC Portal database backup\n";
        $out .= "-- Generated: " . date('c') . "\n";
        $out .= "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";

        foreach ($tables as $table) {
            $safeTable = str_replace('`', '``', $table);
            try {
                $create = $db->query('SHOW CREATE TABLE `' . $safeTable . '`')->getRowArray();
                $createSql = $create['Create Table'] ?? $create['Create View'] ?? null;
                if (! $createSql) {
                    continue;
                }

                $out .= "DROP TABLE IF EXISTS `" . $safeTable . "`;\n";
                $out .= $createSql . ";\n\n";

                $fieldRows = $db->query('SHOW COLUMNS FROM `' . $safeTable . '`')->getResultArray();
                $writable = [];
                foreach ($fieldRows as $field) {
                    $extra = strtoupper((string) ($field['Extra'] ?? ''));
                    if (strpos($extra, 'GENERATED') === false) {
                        $writable[] = $field['Field'];
                    }
                }

                if (! $writable) {
                    continue;
                }

                $columns = array_map(static function ($column) {
                    return '`' . str_replace('`', '``', $column) . '`';
                }, $writable);

                $rows = $db->query('SELECT ' . implode(',', $columns) . ' FROM `' . $safeTable . '`')->getResultArray();

                foreach ($rows as $row) {
                    $values = [];
                    foreach ($writable as $column) {
                        $value = $row[$column] ?? null;
                        if ($value === null) {
                            $values[] = 'NULL';
                        } elseif (is_int($value) || is_float($value)) {
                            $values[] = (string) $value;
                        } else {
                            $values[] = $db->escape((string) $value);
                        }
                    }
                    $out .= 'INSERT INTO `' . $safeTable . '` (' . implode(',', $columns) . ') VALUES (' . implode(',', $values) . ");\n";
                }

                $out .= "\n";
            } catch (\Throwable $e) {
                $out .= "-- Could not export " . $table . ': ' . str_replace("\n", ' ', $e->getMessage()) . "\n\n";
            }
        }

        $out .= "SET FOREIGN_KEY_CHECKS=1;\n";

        return $this->response
            ->setHeader('Content-Type', 'application/sql; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="aaic_backup_' . date('Ymd_His') . '.sql"')
            ->setBody($out);
    }

    /**
     * @return string[]
     */
    protected function tableNames(School $school): array
    {
        $rows = $school->db()->query('SHOW TABLES')->getResultArray();
        $tables = [];

        foreach ($rows as $row) {
            $values = array_values($row);
            $name = (string) ($values[0] ?? '');
            if ($name !== '') {
                $tables[] = $name;
            }
        }

        sort($tables);

        return $tables;
    }
}
