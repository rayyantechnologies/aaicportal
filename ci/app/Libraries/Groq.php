<?php

namespace App\Libraries;

use RuntimeException;

/**
 * Thin Groq (OpenAI-compatible) client.
 *
 * Configuration resolution order:
 *   1. GROQ_API_KEY / groq.apiKey in .env
 *   2. the groq_api_key variable managed from the portal settings page
 *
 * The client is deliberately small: it only knows how to chat and how to
 * extract JSON. Domain rules live in School/DataParser.
 */
class Groq
{
    protected const DEFAULT_BASE = 'https://api.groq.com/openai/v1';
    protected const DEFAULT_MODEL = 'llama-3.3-70b-versatile';

    /** @var string */
    protected $apiKey;

    /** @var string */
    protected $model;

    /** @var string */
    protected $baseUrl;

    /** @var School */
    protected $school;

    public function __construct(?School $school = null)
    {
        $this->school = $school ?: new School();

        $envKey = '';
        if (function_exists('env')) {
            $envKey = (string) (env('GROQ_API_KEY') ?: env('groq.apiKey') ?: env('groq.api_key'));
        }

        $this->apiKey = trim($envKey !== '' ? $envKey : (string) $this->school->var('groq_api_key', ''));
        $this->model  = trim((string) $this->school->var('groq_model', self::DEFAULT_MODEL));
        $this->baseUrl = rtrim(trim((string) $this->school->var('groq_base_url', self::DEFAULT_BASE)), '/');

        if ($this->model === '') {
            $this->model = self::DEFAULT_MODEL;
        }
        if ($this->baseUrl === '') {
            $this->baseUrl = self::DEFAULT_BASE;
        }
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '';
    }

    public function model(): string
    {
        return $this->model;
    }

    public function baseUrl(): string
    {
        return $this->baseUrl;
    }

    public function maskedKey(): string
    {
        if ($this->apiKey === '') {
            return '';
        }

        $tail = substr($this->apiKey, -4);

        return str_repeat('*', max(4, strlen($this->apiKey) - 4)) . $tail;
    }

    public function hasEnvKey(): bool
    {
        if (! function_exists('env')) {
            return false;
        }

        return trim((string) (env('GROQ_API_KEY') ?: env('groq.apiKey') ?: env('groq.api_key'))) !== '';
    }

    /**
     * @param array<int,array{role:string,content:string}> $messages
     */
    public function chat(array $messages, float $temperature = 0.2, int $maxTokens = 2048): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Groq is not configured. Add an API key in AI Settings.');
        }

        $payload = json_encode([
            'model'       => $this->model,
            'messages'    => $messages,
            'temperature' => $temperature,
            'max_tokens'  => $maxTokens,
        ]);

        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL            => $this->baseUrl . '/chat/completions',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $this->apiKey,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT        => 120,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if ($body === false || $error !== '') {
            throw new RuntimeException('Could not reach Groq: ' . ($error ?: 'unknown network error'));
        }

        if ($status < 200 || $status >= 300) {
            $decoded = json_decode($body, true);
            $message = $decoded['error']['message'] ?? substr((string) $body, 0, 400);
            throw new RuntimeException('Groq returned HTTP ' . $status . ': ' . $message);
        }

        $decoded = json_decode($body, true);
        $text = $decoded['choices'][0]['message']['content'] ?? null;

        if (! is_string($text) || trim($text) === '') {
            throw new RuntimeException('Groq returned an empty response.');
        }

        return trim($text);
    }

    /**
     * @param array<int,array{role:string,content:string}> $messages
     * @return array<string,mixed>
     */
    public function jsonChat(array $messages, float $temperature = 0.1, int $maxTokens = 3000): array
    {
        $text = $this->chat($messages, $temperature, $maxTokens);
        $json = self::extractJson($text);

        if ($json === null) {
            throw new RuntimeException('The AI response was not valid JSON. Try again or use the fallback parser.');
        }

        return $json;
    }

    /**
     * Extract structured rows from free-form admissions/scores text.
     *
     * @param array<string,mixed> $context
     * @return array{rows:array<int,array<string,mixed>>,warnings:string[],engine:string}
     */
    public function structure(string $raw, string $target, array $context = []): array
    {
        $classes = implode(', ', $context['classes'] ?? []);
        $catalog = $context['subjects'] ?? [];
        $subjectLines = [];
        if (is_array($catalog)) {
            foreach ($catalog as $code => $name) {
                $subjectLines[] = $code . ' = ' . $name;
            }
        }

        if ($target === 'scores') {
            $schema = '{"rows":[{"adm":1234,"subject":"en","cat":0,"project":0,"exam":0}],"warnings":["..."]}';
            $rules = <<<TXT
Target: SCORE SHEET IMPORT.
Return strict JSON only (no markdown, no commentary).
Each row must contain:
- adm: integer admission number
- subject: subject code exactly as listed below (or a name from the list, which you convert to its code)
- cat: integer 0-30
- project: integer 0-10
- exam: integer 0-60
Rules:
1. Never invent a student or score. If a value is missing, use 0 and add a warning.
2. Convert subject names to the closest subject code in the catalogue.
3. If a line contains only total scores, leave the individual components at 0 and warn.
Subject catalogue:
TXT;
            $rules .= "\n" . implode("\n", $subjectLines);
        } else {
            $schema = '{"rows":[{"adm":1234,"fname":"Given names","lname":"Surname","phone":"080...","class":"JS1","dob":"2008-05-12"}],"warnings":["..."]}';
            $rules = <<<TXT
Target: STUDENT ADMISSIONS IMPORT.
Return strict JSON only (no markdown, no commentary).
Each row must contain:
- adm: integer admission number (digits only)
- fname: first/given names
- lname: surname/family name
- phone: guardian phone as text (keep leading 0 and +)
- class: normalise to one of the existing classes below (e.g. "JSS 1" -> "JS1")
- dob: YYYY-MM-DD or empty string
Rules:
1. Never invent data. If a field is absent, use an empty string and add a warning.
2. Split full names into given names and surname. In Nigerian records the surname may appear first or last; use the most likely interpretation and warn when uncertain.
3. Ignore decorative headings, totals, blank rows and page numbers.
4. Do not merge two students into one row.
Existing classes:
TXT;
            $rules .= "\n" . $classes;
        }

        $system = 'You are a meticulous school records data extractor for a Nigerian secondary school. You output only valid JSON. You never hallucinate records.';
        $user = $rules . "\n\nReturn this exact shape:\n" . $schema . "\n\nMessy input:\n<<<\n" . $raw . "\n>>>";

        $json = $this->jsonChat([
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ], 0.05, 4000);

        $rows = $json['rows'] ?? [];
        if (! is_array($rows)) {
            throw new RuntimeException('The AI returned an unexpected structure.');
        }

        $warnings = [];
        if (isset($json['warnings']) && is_array($json['warnings'])) {
            foreach ($json['warnings'] as $warning) {
                if (is_string($warning) && trim($warning) !== '') {
                    $warnings[] = trim($warning);
                }
            }
        }

        $clean = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $clean[] = $row;
            }
        }

        return ['rows' => $clean, 'warnings' => $warnings, 'engine' => 'groq'];
    }

    /**
     * Generate report comments for a batch of students.
     *
     * @param array<int,array<string,mixed>> $students
     * @param string[] $styleBank
     * @return array<string,string> admission number => comment
     */
    public function comments(array $students, array $styleBank = []): array
    {
        $system = 'You are an experienced class teacher writing short, professional report-card comments for a Nigerian secondary school. You are fair, specific and encouraging.';
        $style = $styleBank ? "- " . implode("\n- ", array_slice($styleBank, 0, 15)) : '(no previous comments available)';

        $payload = json_encode($students, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $user = <<<TXT
Write one report-card comment per student in the JSON below.

Rules:
1. Each comment must be 2-3 sentences, between 25 and 55 words.
2. Use natural teacher language, appropriate pronouns (infer from the student name) and British/Nigerian school phrasing.
3. Mention the academic performance (average and strongest/weakest subjects) and attendance where available.
4. End with a specific, actionable piece of advice.
5. Do not invent awards, incidents or subjects that are not in the data.
6. Reuse the tone and vocabulary of the previous school comments below, but do not copy any comment verbatim.
7. If a student already has a past comment, use it as continuity, not as a final answer.

Previous comments from this school (style reference):
{$style}

Return strict JSON only in this shape:
{"comments":{"ADM":"comment text","ADM2":"comment text"}}

Students:
{$payload}
TXT;

        $json = $this->jsonChat([
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ], 0.35, 3000);

        $comments = $json['comments'] ?? [];
        if (! is_array($comments)) {
            throw new RuntimeException('The AI did not return comments.');
        }

        $clean = [];
        foreach ($comments as $adm => $comment) {
            if (is_string($comment) && trim($comment) !== '') {
                $clean[(string) $adm] = trim($comment);
            }
        }

        return $clean;
    }

    public function testConnection(): string
    {
        return $this->chat([
            ['role' => 'system', 'content' => 'Reply with exactly: AAIC AI connection OK'],
            ['role' => 'user', 'content' => 'ping'],
        ], 0, 20);
    }

    /**
     * Pull the first valid JSON object/array out of an LLM response.
     *
     * @return array<string,mixed>|array<int,mixed>|null
     */
    public static function extractJson(string $text): ?array
    {
        $text = trim($text);

        // Strip common markdown fences.
        $text = preg_replace('/^```(?:json)?\s*/i', '', $text);
        $text = preg_replace('/\s*```$/', '', $text);
        $text = trim($text);

        $decoded = json_decode($text, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        $start = null;
        $open = null;
        $length = strlen($text);
        for ($i = 0; $i < $length; $i++) {
            if ($text[$i] === '{' || $text[$i] === '[') {
                $start = $i;
                $open = $text[$i];
                break;
            }
        }

        if ($start === null) {
            return null;
        }

        $close = $open === '{' ? '}' : ']';
        $depth = 0;
        $inString = false;
        $escape = false;

        for ($i = $start; $i < $length; $i++) {
            $char = $text[$i];

            if ($inString) {
                if ($escape) {
                    $escape = false;
                } elseif ($char === '\\') {
                    $escape = true;
                } elseif ($char === '"') {
                    $inString = false;
                }
                continue;
            }

            if ($char === '"') {
                $inString = true;
            } elseif ($char === $open) {
                $depth++;
            } elseif ($char === $close) {
                $depth--;
                if ($depth === 0) {
                    $candidate = substr($text, $start, $i - $start + 1);
                    $decoded = json_decode($candidate, true);
                    if (is_array($decoded)) {
                        return $decoded;
                    }
                    break;
                }
            }
        }

        return null;
    }
}
