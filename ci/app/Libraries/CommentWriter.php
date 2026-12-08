<?php

namespace App\Libraries;

/**
 * Deterministic report-card comment writer used when Groq is unavailable or
 * when an AI call fails. It reuses the tone and closing ideas of previous
 * comments so reports still sound like the school rather than a template.
 */
class CommentWriter
{
    /**
     * @param array<string,mixed> $student
     * @param string[] $pastComments comments for this student, newest first
     * @param string[] $classBank comments used at this school/class
     */
    public function write(array $student, array $pastComments = [], array $classBank = []): string
    {
        $name = trim((string) ($student['name'] ?? 'The student'));
        $average = (float) ($student['average'] ?? 0);
        $band = (string) ($student['band'] ?? $this->band($average));

        $opening = $this->opening($band, $average);

        $best = $this->names($student['best'] ?? []);
        $weak = $this->names($student['weak'] ?? []);

        $strength = $best !== ''
            ? ' Performance is strongest in ' . $best . '.'
            : '';

        $improve = $weak !== ''
            ? ' More attention should be given to ' . $weak . '.'
            : '';

        $attendance = $this->attendance($student);

        // Reuse the school's voice from previous reports where possible.
        $pattern = $this->closingFromPast($pastComments, $classBank, $band);

        $sentences = trim($opening . $strength . $improve . $attendance . ' ' . $pattern);

        // Keep comments readable on a report card.
        if ($this->length($sentences) > 420) {
            $sentences = $this->truncate($sentences, 420);
        }

        return $sentences;
    }

    protected function band(float $average): string
    {
        if ($average >= 80) {
            return 'excellent';
        }
        if ($average >= 70) {
            return 'very good';
        }
        if ($average >= 60) {
            return 'good';
        }
        if ($average >= 50) {
            return 'fair';
        }

        return 'needs improvement';
    }

    protected function opening(string $band, float $average): string
    {
        switch ($band) {
            case 'excellent':
                return 'This is an excellent term. The student has demonstrated outstanding understanding across most subjects and should keep up this standard.';
            case 'very good':
                return 'The student has performed very well this term and shows a clear grasp of the subjects taught.';
            case 'good':
                return 'The student has had a good term overall, with steady progress in most subjects.';
            case 'fair':
                return 'The student has made a fair effort this term, but the result shows room for greater consistency.';
            default:
                return 'This term has been challenging for the student. A more disciplined approach to study is needed to improve the result.';
        }
    }

    /**
     * @param array<int,mixed> $subjects
     */
    protected function names($subjects): string
    {
        if (! is_array($subjects) || ! $subjects) {
            return '';
        }

        $names = [];
        foreach (array_slice($subjects, 0, 2) as $subject) {
            if (is_array($subject) && isset($subject['name'])) {
                $names[] = $subject['name'];
            } elseif (is_string($subject)) {
                $names[] = $subject;
            }
        }

        return implode(' and ', $names);
    }

    /**
     * @param array<string,mixed> $student
     */
    protected function attendance(array $student): string
    {
        $present = (int) ($student['present'] ?? 0);
        $absent = (int) ($student['absent'] ?? 0);

        if ($present === 0 && $absent === 0) {
            return '';
        }

        if ($absent >= 15) {
            return ' Attendance of ' . $present . ' days with ' . $absent . ' absences is a concern; regular attendance will directly improve performance.';
        }

        if ($absent > 0) {
            return ' The student was present ' . $present . ' times and absent ' . $absent . ' times; better punctuality will help.';
        }

        return ' Excellent attendance (' . $present . ' days present) is commendable.';
    }

    /**
     * Choose a closing sentence that echoes the school's previous comments.
     *
     * @param string[] $pastComments
     * @param string[] $classBank
     */
    protected function closingFromPast(array $pastComments, array $classBank, string $band): string
    {
        $pool = $pastComments ?: $classBank;

        foreach (array_slice($pool, 0, 8) as $comment) {
            $comment = strtolower($comment);
            if ($band === 'needs improvement' && (strpos($comment, 'effort') !== false || strpos($comment, 'study') !== false || strpos($comment, 'improve') !== false)) {
                return 'With more effort, consistent revision and parental support, the student can achieve a much better result next term.';
            }
            if (($band === 'excellent' || $band === 'very good') && (strpos($comment, 'keep') !== false || strpos($comment, 'maintain') !== false || strpos($comment, 'roll') !== false)) {
                return 'The student is encouraged to maintain this momentum and remain focused in the next term.';
            }
        }

        if ($band === 'excellent' || $band === 'very good') {
            return 'The student should maintain this momentum and aim even higher next term.';
        }
        if ($band === 'good' || $band === 'fair') {
            return 'More consistent study habits at home and in class will unlock a better result next term.';
        }

        return 'Closer supervision, regular revision and greater commitment are needed to improve next term.';
    }

    protected function length(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
    }

    protected function truncate(string $value, int $limit): string
    {
        if ($this->length($value) <= $limit) {
            return $value;
        }

        $cut = function_exists('mb_substr') ? mb_substr($value, 0, $limit) : substr($value, 0, $limit);
        $pos = strrpos($cut, '.');
        if ($pos !== false && $pos > 200) {
            $cut = substr($cut, 0, $pos + 1);
        }

        return trim($cut);
    }
}
