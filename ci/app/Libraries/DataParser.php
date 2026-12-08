<?php

namespace App\Libraries;

/**
 * Small, dependency-free fallback parser for admissions and score imports.
 *
 * It is intentionally forgiving: delimiter sniffing, BOM removal, fuzzy
 * header names and whitespace-separated rows are all supported. The Groq
 * extractor is still preferred for genuinely messy documents; this class
 * keeps the feature useful when no API key has been configured yet.
 */
class DataParser
{
    /**
     * @return array{rows:array<int,array<string,mixed>>,warnings:string[],engine:string}
     */
    public function parse(string $raw, string $target, array $context = []): array
    {
        $raw = $this->clean($raw);
        if ($raw === '') {
            return ['rows' => [], 'warnings' => ['No data was supplied.'], 'engine' => 'fallback'];
        }

        $lines = preg_split('/\r\n|\r|\n/', $raw);
        $lines = array_values(array_filter(array_map('trim', $lines), static function ($line) {
            return $line !== '';
        }));

        if (! $lines) {
            return ['rows' => [], 'warnings' => ['No readable rows were found.'], 'engine' => 'fallback'];
        }

        $delimiter = $this->sniffDelimiter($lines);

        if ($target === 'scores') {
            return $this->parseScores($lines, $delimiter, $context);
        }

        return $this->parseStudents($lines, $delimiter, $context);
    }

    /**
     * Convert parsed rows into the canonical student shape.
     *
     * @return array{rows:array<int,array<string,mixed>>,warnings:string[],engine:string}
     */
    protected function parseStudents(array $lines, ?string $delimiter, array $context): array
    {
        $warnings = [];
        $rows = [];
        $headers = $this->split($lines[0], $delimiter);
        $map = $this->mapHeaders($headers, [
            'adm'   => ['adm', 'admission', 'admissionno', 'admissionnumber', 'admno', 'studentid', 'id'],
            'name'  => ['name', 'studentname', 'fullname', 'names'],
            'fname' => ['fname', 'firstname', 'first', 'givenname', 'othername'],
            'lname' => ['lname', 'lastname', 'surname', 'familyname', 'last'],
            'phone' => ['phone', 'guardianphone', 'parentphone', 'guardian', 'telephone', 'tel', 'mobile'],
            'class' => ['class', 'grade', 'level', 'classarm', 'studentclass'],
            'dob'   => ['dob', 'dateofbirth', 'birthdate', 'birthday'],
        ]);

        $hasHeader = count(array_filter($map)) >= 2;
        $start = $hasHeader ? 1 : 0;

        if (! $hasHeader) {
            $warnings[] = 'No recognisable header row was found; columns were read by position (ADM, Name, Class, Phone, DOB).';
            $map = ['adm' => 0, 'name' => 1, 'class' => 2, 'phone' => 3, 'dob' => 4];
        }

        foreach (array_slice($lines, $start) as $line) {
            $cells = $this->split($line, $delimiter);
            if (count($cells) === 1 && $delimiter !== null) {
                $cells = $this->splitWhitespace($line);
            }

            $get = static function ($key) use ($cells, $map) {
                if (! isset($map[$key])) {
                    return '';
                }

                return trim((string) ($cells[$map[$key]] ?? ''));
            };

            $adm = preg_replace('/\D/', '', $get('adm'));
            $name = $get('name');
            $fname = $get('fname');
            $lname = $get('lname');

            if ($adm === '' && $name === '') {
                continue;
            }

            if (($fname === '' || $lname === '') && $name !== '') {
                [$first, $last] = $this->splitName($name);
                $fname = $fname !== '' ? $fname : $first;
                $lname = $lname !== '' ? $lname : $last;
            }

            if ($adm === '') {
                $warnings[] = 'Skipped a row without an admission number: ' . $line;
                continue;
            }

            $rows[] = [
                'adm'   => $adm,
                'fname' => $fname,
                'lname' => $lname,
                'phone' => $get('phone'),
                'class' => $get('class'),
                'dob'   => $this->normaliseDate($get('dob')),
            ];
        }

        if (! $rows) {
            $warnings[] = 'The fallback parser could not identify any student rows. Try the AI extractor or a CSV with headers.';
        }

        return ['rows' => $rows, 'warnings' => $warnings, 'engine' => 'fallback'];
    }

    /**
     * @return array{rows:array<int,array<string,mixed>>,warnings:string[],engine:string}
     */
    protected function parseScores(array $lines, ?string $delimiter, array $context): array
    {
        $warnings = [];
        $rows = [];
        $headers = $this->split($lines[0], $delimiter);
        $map = $this->mapHeaders($headers, [
            'adm'     => ['adm', 'admission', 'admissionno', 'admno', 'studentid', 'id'],
            'subject' => ['subject', 'subjectcode', 'course', 'paper'],
            'cat'     => ['cat', 'ca', 'test', 'assessment', 'cat1', 'catscore'],
            'project' => ['project', 'proj', 'assignment', 'practical'],
            'exam'    => ['exam', 'examination', 'examscore'],
        ]);

        $hasHeader = count(array_filter($map)) >= 3;
        $start = $hasHeader ? 1 : 0;

        if (! $hasHeader) {
            $warnings[] = 'No recognisable score header was found; columns were read as ADM, SUBJECT, CAT, PROJECT, EXAM.';
            $map = ['adm' => 0, 'subject' => 1, 'cat' => 2, 'project' => 3, 'exam' => 4];
        }

        $subjectLookup = $this->subjectLookup($context);

        foreach (array_slice($lines, $start) as $line) {
            $cells = $this->split($line, $delimiter);
            if (count($cells) < 3) {
                $cells = $this->splitWhitespace($line);
            }

            $get = static function ($key) use ($cells, $map) {
                if (! isset($map[$key])) {
                    return '';
                }

                return trim((string) ($cells[$map[$key]] ?? ''));
            };

            $adm = preg_replace('/\D/', '', $get('adm'));
            if ($adm === '') {
                continue;
            }

            $subject = $this->normaliseSubject($get('subject'), $subjectLookup);
            if ($subject === '') {
                $warnings[] = 'Skipped a score row with an unknown subject: ' . $line;
                continue;
            }

            $rows[] = [
                'adm'     => $adm,
                'subject' => $subject,
                'cat'     => $this->number($get('cat')),
                'project' => $this->number($get('project')),
                'exam'    => $this->number($get('exam')),
            ];
        }

        if (! $rows) {
            $warnings[] = 'The fallback parser could not identify any score rows. Try the AI extractor or a CSV with headers.';
        }

        return ['rows' => $rows, 'warnings' => $warnings, 'engine' => 'fallback'];
    }

    protected function clean(string $raw): string
    {
        $raw = str_replace("\xEF\xBB\xBF", '', $raw);
        $raw = str_replace(["\0", "\xEF\xBF\xBD"], '', $raw);

        return trim($raw);
    }

    protected function sniffDelimiter(array $lines): ?string
    {
        $sample = implode("\n", array_slice($lines, 0, 10));
        $candidates = ["\t" => substr_count($sample, "\t"), ',' => substr_count($sample, ','), ';' => substr_count($sample, ';'), '|' => substr_count($sample, '|')];

        arsort($candidates);
        $delimiter = key($candidates);

        return $candidates[$delimiter] > 0 ? $delimiter : null;
    }

    /**
     * @return string[]
     */
    protected function split(string $line, ?string $delimiter): array
    {
        if ($delimiter === null) {
            return [$line];
        }

        return array_map('trim', str_getcsv($line, $delimiter));
    }

    /**
     * @return string[]
     */
    protected function splitWhitespace(string $line): array
    {
        return array_values(array_filter(preg_split('/\s{2,}|\t+/', trim($line))));
    }

    /**
     * @param string[] $headers
     * @param array<string,string[]> $aliases
     * @return array<string,int>
     */
    protected function mapHeaders(array $headers, array $aliases): array
    {
        $normalised = [];
        foreach ($headers as $index => $header) {
            $key = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $header));
            if ($key !== '' && ! isset($normalised[$key])) {
                $normalised[$key] = $index;
            }
        }

        $map = [];
        foreach ($aliases as $field => $names) {
            foreach ($names as $name) {
                if (isset($normalised[$name])) {
                    $map[$field] = $normalised[$name];
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * @return array{0:string,1:string}
     */
    protected function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name));
        if (count($parts) === 1) {
            return [$parts[0], ''];
        }

        $last = array_pop($parts);

        return [implode(' ', $parts), $last];
    }

    protected function normaliseDate(string $date): string
    {
        $date = trim($date);
        if ($date === '') {
            return '';
        }

        $time = strtotime($date);

        return $time ? date('Y-m-d', $time) : '';
    }

    protected function number(string $value): int
    {
        if (preg_match('/-?\d+(?:\.\d+)?/', $value, $m)) {
            return (int) round((float) $m[0]);
        }

        return 0;
    }

    /**
     * @return array<string,string> lowercased name/code => code
     */
    protected function subjectLookup(array $context): array
    {
        $lookup = [
            'maths' => 'mt', 'math' => 'mt', 'mathematics' => 'mt',
            'english' => 'en', 'eng' => 'en',
            'arabic' => 'ar', 'yoruba' => 'yo',
            'islamicstudies' => 'ir', 'islamicreligiousstudies' => 'ir', 'irs' => 'ir',
            'quran' => 'qr', 'quraan' => 'qr', "qur'an" => 'qr',
            'biology' => 'pv', 'prevocationalstudies' => 'pv',
            'chemistry' => 'bs1', 'literature' => 'bs1', 'literatureinenglish' => 'bs1',
            'digitaltech' => 'bs2', 'digitech' => 'bs2', 'computerscience' => 'cs',
            'economics' => 'bu', 'businessstudies' => 'bu',
            'government' => 'ca', 'ccp' => 'ca', 'civic' => 'nv',
            'nationalvalue' => 'nv', 'civiceducation' => 'nv',
            'history' => 'ht', 'french' => 'fr', 'agric' => 'ag', 'agriculturalscience' => 'ag',
        ];

        $catalog = $context['subjects'] ?? [];
        if (is_array($catalog)) {
            foreach ($catalog as $code => $name) {
                $code = strtolower(trim((string) $code));
                $lookup[$code] = $code;
                $lookup[strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $name))] = $code;
                // "Biology" should also match "Prevocational Studies/Biology".
                foreach (preg_split('/\s*\/\s*/', (string) $name) as $alias) {
                    if (trim($alias) !== '') {
                        $lookup[strtolower(preg_replace('/[^a-z0-9]/i', '', $alias))] = $code;
                    }
                }
            }
        }

        return $lookup;
    }

    protected function normaliseSubject(string $subject, array $lookup): string
    {
        $key = strtolower(preg_replace('/[^a-z0-9]/i', '', trim($subject)));
        if ($key === '') {
            return '';
        }

        if (isset($lookup[$key])) {
            return $lookup[$key];
        }

        foreach ($lookup as $alias => $code) {
            $aliasKey = strtolower(preg_replace('/[^a-z0-9]/i', '', $alias));
            if ($aliasKey !== '' && (strpos($aliasKey, $key) !== false || strpos($key, $aliasKey) !== false)) {
                return $code;
            }
        }

        return '';
    }
}
