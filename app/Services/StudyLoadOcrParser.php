<?php

namespace App\Services;

class StudyLoadOcrParser
{
    public const FIELD_LIMITS = [
        'student_name' => 255,
        'student_id' => 50,
        'program' => 255,
        'year_level' => 50,
        'section' => 50,
        'semester' => 80,
        'school_year' => 50,
        'enrollment_status' => 100,
    ];

    public const SUBJECT_LIMITS = [
        'edp_code' => 50,
        'subject_code' => 50,
        'type' => 30,
        'units' => 20,
        'days' => 80,
        'time' => 100,
        'room' => 100,
    ];

    /** Organize OCR output for human review; this does not verify enrollment. */
    public function parse(string $text): array
    {
        $fields = array_fill_keys(array_keys(self::FIELD_LIMITS), '');
        $subjects = [];
        $warnings = [];
        $unknownLines = 0;
        $labelPattern = '/\b(Student\s+Name|Student\s+(?:ID(?:\s+(?:No\.?|Number))?|Number|No\.?)|ID\s+(?:No\.?|Number)|Name|Course\s*\/\s*Program|Program\s*\/\s*Course|Program|Course|Year\s+Level|Section|Semester|School\s+Year|Academic\s+Year|Enrollment\s+Status|Enrolment\s+Status|Status)\s*:\s*/iu';

        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim(str_replace(["\u{00A0}", "\u{2013}", "\u{2014}"], [' ', '-', '-'], $line));
            if ($line === '') {
                continue;
            }

            if (preg_match_all($labelPattern, $line, $labels, PREG_OFFSET_CAPTURE)) {
                foreach ($labels[0] as $index => [$match, $offset]) {
                    $label = strtolower(preg_replace('/\s+/u', ' ', $labels[1][$index][0]));
                    $key = match (true) {
                        in_array($label, ['student name', 'name'], true) => 'student_name',
                        str_starts_with($label, 'student '), str_starts_with($label, 'id ') => 'student_id',
                        str_contains($label, 'program'), $label === 'course' => 'program',
                        $label === 'year level' => 'year_level',
                        $label === 'section' => 'section',
                        $label === 'semester' => 'semester',
                        in_array($label, ['school year', 'academic year'], true) => 'school_year',
                        default => 'enrollment_status',
                    };
                    $start = $offset + strlen($match);
                    $end = $labels[0][$index + 1][1] ?? strlen($line);
                    $value = trim(substr($line, $start, $end - $start), " \t|;");
                    if ($fields[$key] !== '' && $fields[$key] !== $value) {
                        $warnings[] = 'Conflicting values were found for '.str_replace('_', ' ', $key).'. Check the original text.';
                    } elseif ($value !== '') {
                        $fields[$key] = $value;
                    }
                }
                continue;
            }

            if (preg_match('/^(?:EDP[-\s]?\d+[A-Z0-9-]*|\d{3,12})\b/iu', $line)) {
                $subject = $this->parseSubject($line);
                if ($subject !== null && count($subjects) < 40) {
                    $subjects[] = $subject;
                    if ($subject['units'] === '' || $subject['days'] === '' || $subject['time'] === '') {
                        $warnings[] = 'Some details for '.$subject['edp_code'].' were not recognized. Review its subject row.';
                    }
                } elseif ($subject !== null) {
                    $warnings[] = 'Only the first 40 subject rows are shown. The remaining text is kept for review.';
                } else {
                    $warnings[] = 'A possible subject row could not be recognized: '.mb_substr($line, 0, 100);
                }
                continue;
            }

            if (! preg_match('/(?:STUDY\s+LOAD|FICTIONAL\s+SAMPLE|NOT\s+AN\s+OFFICIAL|SAMPLE\s+(?:ONLY|DOCUMENT)|SUBJECTS\s+AND\s+CLASS\s+SCHEDULE|For\s+OCR\s+testing|DEMONSTRATION\s+DOCUMENT|EDP\s+CODE|\bSUBJECT\b.*\b(?:UNITS|TIME)\b|^College\s*:|^Total\s+(?:Units|Subjects)\s*:|^[-=_|\s]+$)/iu', $line)) {
                $unknownLines++;
            }
        }

        if ($fields['student_name'] === '' || $fields['student_id'] === '') {
            $warnings[] = 'Student name or student ID was not recognized. Enter the missing details before saving.';
        }
        if ($subjects === []) {
            $warnings[] = 'No subject rows were recognized. Add or correct the subjects using the original document.';
        }
        if ($unknownLines > 0) {
            $warnings[] = 'Some document lines were not recognized. Check the original text for missing information.';
        }
        foreach ($fields as $key => $value) {
            if (mb_strlen($value) > self::FIELD_LIMITS[$key]) {
                $warnings[] = 'The recognized '.str_replace('_', ' ', $key).' is unusually long. Correct it before saving.';
            }
        }

        return ['fields' => $fields, 'subjects' => $subjects, 'warnings' => array_values(array_unique($warnings))];
    }

    private function parseSubject(string $line): ?array
    {
        $line = preg_replace('/\s*\|\s*/u', ' ', $line);
        if (! preg_match('/^(?<edp>EDP[-\s]?\d+[A-Z0-9-]*|\d{3,12})\s+(?<code>[A-Z]{2,8}[ -]?\d{2,5}[A-Z]?)\b(?<rest>.*)$/iu', $line, $match)) {
            return null;
        }

        $subject = array_fill_keys(array_keys(self::SUBJECT_LIMITS), '');
        $subject['edp_code'] = trim($match['edp']);
        $subject['subject_code'] = trim($match['code']);
        $rest = trim($match['rest']);
        if (preg_match('/^(?:(?<type>LEC|LAB|LECTURE|LABORATORY)\s+)?(?<units>\d{1,2}(?:\.\d{1,2})?)\b\s*(?<rest>.*)$/iu', $rest, $columns)) {
            $subject['type'] = $columns['type'] ?? '';
            $subject['units'] = $columns['units'];
            $rest = trim($columns['rest']);
        }

        $clock = '(?:\d{1,2}:\d{2}(?:\s*[AP]\.?M\.?)?|\d{1,2}\s*[AP]\.?M\.?)';
        if (preg_match('/(?<time>'.$clock.'\s*(?:-|to)\s*'.$clock.')/iu', $rest, $schedule, PREG_OFFSET_CAPTURE)) {
            $subject['days'] = trim(substr($rest, 0, $schedule['time'][1]));
            $subject['time'] = $schedule['time'][0];
            $subject['room'] = trim(substr($rest, $schedule['time'][1] + strlen($schedule['time'][0])));
        } elseif (preg_match('/^(MWF|TTH|MTH|MW|TF|SAT|SUN|MON(?:DAY)?|TUE(?:SDAY)?|WED(?:NESDAY)?|THU(?:RSDAY)?|FRI(?:DAY)?|SATURDAY|SUNDAY)\b/iu', $rest, $day)) {
            $subject['days'] = $day[0];
        }

        return $subject;
    }
}
