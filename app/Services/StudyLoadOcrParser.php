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
        $tableHasCourse = false;
        $labelPattern = '/\b(Student\s+Name|Student\s+(?:ID(?:\s+(?:No\.?|Number))?|Number|No\.?)|ID\s+(?:No\.?|Number)|Name|Course\s*\/\s*Program|Program\s*\/\s*Course|Program|Course|Year\s+Level|Section|Semester|School\s+Year|Academic\s+Year|Enrollment\s+Status|Enrolment\s+Status|Status)\s*:\s*/iu';

        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim(str_replace(["\u{00A0}", "\u{2013}", "\u{2014}"], [' ', '-', '-'], $line));
            if ($line === '') {
                continue;
            }

            // Inspect headings before metadata: the table's Course/Status cells are not student values.
            if (preg_match('/\bEDP\s+CODE\b.*\bSUBJECT\b.*\b(?:UNITS|TIME)\b/iu', $line)) {
                $tableHasCourse = (bool) preg_match('/\bROOM\b.*\bCOURSE\b/iu', $line);
                continue;
            }

            if (preg_match('/^(?<semester>(?:\d+(?:st|nd|rd|th)|First|Second|Third)\s+Semester)\s+(?:S\.?\s*Y\.?|School\s+Year|Academic\s+Year)\s*:?\s*(?<start>\d{4})\s*-\s*(?<end>\d{4})$/iu', $line, $term)) {
                $this->setField($fields, $warnings, 'semester', $term['semester']);
                $this->setField($fields, $warnings, 'school_year', $term['start'].'-'.$term['end']);
                continue;
            }

            if (preg_match('/^OFFICIALLY\s+ENROLLED$/iu', $line)) {
                $this->setField($fields, $warnings, 'enrollment_status', $line);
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
                    $this->setField($fields, $warnings, $key, $value);
                }
                continue;
            }

            if (preg_match('/^(?<label>Student\s+Name|Student\s+(?:ID(?:\s+(?:No\.?|Number))?|Number|No\.?)|ID\s+(?:No\.?|Number)|Name|Course\s*\/\s*Program|Program\s*\/\s*Course|Program|Course|Year\s+Level|Section|Semester|School\s+Year|Academic\s+Year|Enrollment\s+Status|Enrolment\s+Status)\s*(?:\|\s*|\s+)(?<value>\S.*)$/iu', $line, $metadata)) {
                $label = strtolower(preg_replace('/\s+/u', ' ', $metadata['label']));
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
                $this->setField($fields, $warnings, $key, trim($metadata['value'], " \t|;"));
                continue;
            }

            if (preg_match('/^(?:EDP[-\s]?\d+[A-Z0-9-]*|\d{3,12})\b/iu', $line)) {
                $subject = $this->parseSubject($line, $tableHasCourse, $fields['program'], $warnings);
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

            if (! preg_match('/(?:STUDY\s+LOAD|FICTIONAL\s+SAMPLE|NOT\s+AN\s+OFFICIAL|SAMPLE\s+(?:ONLY|DOCUMENT)|SUBJECTS\s+AND\s+CLASS\s+SCHEDULE|For\s+OCR\s+testing|DEMONSTRATION\s+DOCUMENT|EDP\s+CODE|\bSUBJECT\b.*\b(?:UNITS|TIME)\b|^College(?:\s*:|\s+|\s*\|)|^Total(?:\s+(?:Units|Subjects))?\s*[:|]?\s*\d|^[-=_|\s]+$)/iu', $line)) {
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

    private function setField(array &$fields, array &$warnings, string $key, string $value): void
    {
        // Portal exports print the ID after the name; retain the name's punctuation and casing.
        if ($key === 'student_name' && preg_match('/^(?<name>.+?)\s+\((?<id>(?=[A-Z0-9-]*\d)[A-Z0-9-]{5,50})\)$/iu', $value, $identity)) {
            $value = trim($identity['name']);
            $this->setField($fields, $warnings, 'student_id', $identity['id']);
        }

        if ($fields[$key] !== '' && $fields[$key] !== $value) {
            $warnings[] = 'Conflicting values were found for '.str_replace('_', ' ', $key).'. Check the original text.';
        } elseif ($value !== '') {
            $fields[$key] = $value;
        }
    }

    private function parseSubject(string $line, bool $tableHasCourse, string $program, array &$warnings): ?array
    {
        $line = preg_replace('/\s*\|\s*/u', ' ', $line);
        if (! preg_match('/^(?<edp>EDP[-\s]?\d+[A-Z0-9-]*|\d{3,12})\s+(?<rest>.+)$/iu', $line, $match)) {
            return null;
        }

        $subject = array_fill_keys(array_keys(self::SUBJECT_LIMITS), '');
        $subject['edp_code'] = trim($match['edp']);
        $rest = trim($match['rest']);
        // Match whole clock tokens. Atomic matching prevents an invalid AM/PM suffix
        // from being reclassified as a room after backtracking to a shorter time.
        $clock = '(?<![A-Z0-9:])(?>(?:[01]?\d|2[0-3]):[0-5]\d(?:\s*[AP]\.?M\.?)?|(?:0?[1-9]|1[0-2])\s*[AP]\.?M\.?)(?![A-Z0-9:])';
        $schedulePrefix = $rest;
        if (preg_match('/(?<time>'.$clock.'\s*(?:-|to)\s*'.$clock.')/iu', $rest, $schedule, PREG_OFFSET_CAPTURE)) {
            $schedulePrefix = trim(substr($rest, 0, $schedule['time'][1]));
            $subject['time'] = $schedule['time'][0];
            $subject['room'] = trim(substr($rest, $schedule['time'][1] + strlen($schedule['time'][0])));
            // A further clock belongs to an ambiguous schedule, not a room.
            // Keep the identifiable subject without selecting only its first range.
            if (preg_match('/(?:'.$clock.'|(?<![A-Z0-9:])\d{1,3}:\d{1,3}(?![A-Z0-9:]))/iu', $subject['room'])) {
                $subject['time'] = '';
                $subject['room'] = '';
                $warnings[] = 'The time for '.$subject['edp_code'].' contains more than one range or an extra clock. Check the original document.';
            }
        }

        $day = '(?:MON(?:DAY)?|TUE(?:SDAY)?|WED(?:NESDAY)?|THU(?:RSDAY)?|FRI(?:DAY)?|SAT(?:URDAY)?|SUN(?:DAY)?|TH|SU|[MTWHFS])';
        $days = $day.'+(?:[\s,\/&-]+'.$day.'+)*';
        if (preg_match('/^(?<code>[A-Z][A-Z0-9 .&\/()-]*?)\s+(?:(?<type>LEC|LAB|LECTURE|LABORATORY|L)\s+)?(?<units>\d{1,2}(?:\.\d{1,2})?)\s+(?<days>[A-Z][A-Z\s,\/&-]{0,79})$/iu', $schedulePrefix, $columns)) {
            $subject['subject_code'] = trim($columns['code']);
            $subject['type'] = $columns['type'] ?? '';
            $subject['units'] = $columns['units'];
            $subject['days'] = $columns['days'];
            if (! preg_match('/^'.$days.'$/iu', $subject['days'])) {
                $warnings[] = 'The days for '.$subject['edp_code'].' were not recognized. Check the original document.';
            }
        } elseif (preg_match('/^(?<code>[A-Z][A-Z0-9 .&\/()-]*?)\s+(?:(?<type>LEC|LAB|LECTURE|LABORATORY|L)\s+)?(?<units>\d{1,2}(?:\.\d{1,2})?)\s+(?<days>'.$days.')(?=\s|$)(?<unread>.*)$/iu', $rest, $columns)) {
            $subject['subject_code'] = trim($columns['code']);
            $subject['type'] = $columns['type'] ?? '';
            $subject['units'] = $columns['units'];
            $subject['days'] = $columns['days'];
            // Preserve identifiable columns when a damaged schedule cannot be split safely.
            $subject['time'] = '';
            $subject['room'] = '';
        } elseif (preg_match('/^[A-Z][A-Z0-9-]*\d[A-Z0-9-]*$/iu', $rest)) {
            $subject['subject_code'] = $rest;
        } else {
            // Do not guess which number is a unit or subject suffix if the row boundaries are missing.
            return null;
        }

        if ($tableHasCourse && $subject['room'] !== '') {
            if ($program !== '' && preg_match('/^(?<room>.+?)\s+'.preg_quote($program, '/').'(?:\s+(?:ENROLLED|REGISTERED|DROPPED|WITHDRAWN|CANCELLED|CANCELED))?$/iu', $subject['room'], $tail)) {
                $subject['room'] = trim($tail['room']);
            } else {
                $warnings[] = 'The room and course columns for '.$subject['edp_code'].' could not be separated. Check the original document.';
            }
        }

        $subject['time'] = preg_replace('/(?<=\d)(?=[AP]\.?M\.?\b)/iu', ' ', $subject['time']);

        return $subject;
    }
}
