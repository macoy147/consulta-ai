<?php

namespace App\Services;

class TeachingLoadOcrParser
{
    public const FIELD_LIMITS = [
        'faculty_name' => 150, 'faculty_id' => 50, 'department' => 150,
        'semester' => 80, 'school_year' => 40,
    ];

    public const SUBJECT_LIMITS = [
        'edp_code' => 50, 'subject_code' => 50, 'type' => 30, 'units' => 20,
        'section' => 80, 'days' => 80, 'time' => 100, 'room' => 100,
    ];

    private const LABEL = 'Faculty\s+Name|Instructor\s+Name|Faculty\s+(?:ID(?:\s+(?:No\.?|Number))?|Identifier|Number|No\.?)|Employee\s+(?:ID(?:\s+(?:No\.?|Number))?|Number|No\.?)|ID\s+(?:No\.?|Number)|Name|Department|College|Semester|School\s+Year|Academic\s+Year';

    private const EDP = '(?:EDP[-\s]?\d+[A-Z0-9-]*|\d{3,12})';

    private const CLOCK = '(?<![A-Z0-9:])(?>(?:0?[1-9]|1[0-2]):[0-5]\d\s*[AP]\.?M\.?|(?:[01]?\d|2[0-3]):[0-5]\d|(?:0?[1-9]|1[0-2])\s*[AP]\.?M\.?)(?![A-Z0-9:]|\s*[AP]\.?M\b)';

    private const DAYS = '(?:MON(?:DAY)?|TUE(?:SDAY)?|WED(?:NESDAY)?|THU(?:RSDAY)?|FRI(?:DAY)?|SAT(?:URDAY)?|SUN(?:DAY)?|TH|SU|[MTWHFS])+(?:[\s,\/&-]+(?:MON(?:DAY)?|TUE(?:SDAY)?|WED(?:NESDAY)?|THU(?:RSDAY)?|FRI(?:DAY)?|SAT(?:URDAY)?|SUN(?:DAY)?|TH|SU|[MTWHFS])+)*';

    /** Extract reviewable text only; this does not establish an official faculty assignment. */
    public function parse(string $text): array
    {
        $fields = array_fill_keys(array_keys(self::FIELD_LIMITS), '');
        $subjects = [];
        $warnings = [];
        $header = null;
        $unknown = false;

        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim(str_replace(["\u{00A0}", "\u{2013}", "\u{2014}"], [' ', '-', '-'], $line));
            if ($line === '') {
                continue;
            }
            if (preg_match('/\bEDP\s+CODE\b.*\bSUBJECT\b.*\b(?:UNITS|SECTION|TIME)\b/iu', $line)) {
                $header = str_contains($line, '|') ? $this->headerColumns($line) : null;
                continue;
            }
            if (preg_match('/^(?<semester>(?:\d+(?:st|nd|rd|th)|First|Second|Third)\s+Semester)\s+(?:S\.?\s*Y\.?|School\s+Year|Academic\s+Year)\s*:?\s*(?<start>\d{4})\s*-\s*(?<end>\d{4})$/iu', $line, $term)) {
                $this->setField($fields, $warnings, 'semester', $term['semester']);
                $this->setField($fields, $warnings, 'school_year', $term['start'].'-'.$term['end']);
                continue;
            }
            if (preg_match_all('/\b('.self::LABEL.')\s*:\s*/iu', $line, $labels, PREG_OFFSET_CAPTURE)) {
                foreach ($labels[0] as $index => [$label, $offset]) {
                    $start = $offset + strlen($label);
                    $end = $labels[0][$index + 1][1] ?? strlen($line);
                    $this->setField($fields, $warnings, $this->fieldForLabel($labels[1][$index][0]), trim(substr($line, $start, $end - $start), " \t|;"));
                }
                continue;
            }
            if (preg_match('/^(?<label>'.self::LABEL.')\s*(?:\|\s*|\s+)(?<value>\S.*)$/iu', $line, $metadata)) {
                $this->setField($fields, $warnings, $this->fieldForLabel($metadata['label']), trim($metadata['value'], " \t|;"));
                continue;
            }
            if (preg_match('/^\|?\s*'.self::EDP.'\b/iu', $line)) {
                $subject = $this->parseSubject($line, $header, $warnings);
                if ($subject === null) {
                    $warnings[] = 'A possible subject row could not be recognized: '.mb_substr($line, 0, 100);
                } elseif (count($subjects) >= 40) {
                    $warnings[] = 'Only the first 40 subject rows are shown. The remaining text is kept for review.';
                } else {
                    $subjects[] = $subject;
                    if ($subject['units'] === '' || $subject['section'] === '' || $subject['days'] === '' || $subject['time'] === '') {
                        $warnings[] = 'Some details for '.$subject['edp_code'].' were not recognized. Review its subject row.';
                    }
                    foreach ($subject as $key => $value) {
                        if (mb_strlen($value) > self::SUBJECT_LIMITS[$key]) {
                            $warnings[] = 'The recognized '.str_replace('_', ' ', $key).' for '.$subject['edp_code'].' is unusually long. Correct it before saving.';
                        }
                    }
                }
                continue;
            }
            if (! preg_match('/(?:TEACHING\s+LOAD|FICTIONAL\s+SAMPLE|NOT\s+AN\s+OFFICIAL|SAMPLE\s+(?:ONLY|DOCUMENT)|For\s+OCR\s+testing|DEMONSTRATION\s+DOCUMENT|^Total(?:\s+(?:Units|Subjects|Load))?\s*[:|]?\s*\d|^[-=_|\s]+$)/iu', $line)) {
                $unknown = true;
            }
        }
        if ($fields['faculty_name'] === '' || $fields['faculty_id'] === '') {
            $warnings[] = 'Faculty name or faculty ID was not recognized. Enter the missing details before saving.';
        }
        if ($subjects === []) {
            $warnings[] = 'No subject rows were recognized. Add or correct the subjects using the original document.';
        }
        if ($unknown) {
            $warnings[] = 'Some document lines were not recognized. Check the original text for missing information.';
        }
        foreach ($fields as $key => $value) {
            if (mb_strlen($value) > self::FIELD_LIMITS[$key]) {
                $warnings[] = 'The recognized '.str_replace('_', ' ', $key).' is unusually long. Correct it before saving.';
            }
        }

        return ['fields' => $fields, 'subjects' => $subjects, 'warnings' => array_values(array_unique($warnings))];
    }

    private function fieldForLabel(string $label): string
    {
        $label = strtolower(preg_replace('/\s+/u', ' ', $label));

        return match (true) {
            in_array($label, ['faculty name', 'instructor name', 'name'], true) => 'faculty_name',
            str_starts_with($label, 'faculty '), str_starts_with($label, 'employee '), str_starts_with($label, 'id ') => 'faculty_id',
            in_array($label, ['department', 'college'], true) => 'department',
            $label === 'semester' => 'semester',
            default => 'school_year',
        };
    }

    private function setField(array &$fields, array &$warnings, string $key, string $value): void
    {
        if ($key === 'faculty_name' && preg_match('/^(?<name>.+?)\s+\((?<id>(?=[A-Z0-9-]*\d)[A-Z0-9-]{3,50})\)$/iu', $value, $identity)) {
            $value = trim($identity['name']);
            $this->setField($fields, $warnings, 'faculty_id', $identity['id']);
        }
        if ($fields[$key] !== '' && $fields[$key] !== $value) {
            $warnings[] = 'Conflicting values were found for '.str_replace('_', ' ', $key).'. Check the original text.';
        } elseif ($value !== '') {
            $fields[$key] = $value;
        }
    }

    private function headerColumns(string $line): array
    {
        return array_map(function (string $cell): ?string {
            return match (strtoupper(preg_replace('/\s+/u', ' ', trim($cell)))) {
                'EDP CODE', 'EDP' => 'edp_code',
                'SUBJECT', 'SUBJECT CODE' => 'subject_code',
                'TYPE' => 'type', 'UNITS' => 'units', 'SECTION' => 'section',
                'DAY', 'DAYS' => 'days', 'TIME' => 'time', 'ROOM' => 'room',
                'START', 'START TIME' => 'start', 'END', 'END TIME' => 'end',
                default => null,
            };
        }, explode('|', trim($line, " \t|")));
    }

    private function parseSubject(string $line, ?array $header, array &$warnings): ?array
    {
        $subject = array_fill_keys(array_keys(self::SUBJECT_LIMITS), '');
        if (str_contains($line, '|')) {
            $columns = $header ?? array_keys(self::SUBJECT_LIMITS);
            $cells = array_map('trim', explode('|', trim($line)));
            if ($cells[0] === '') {
                array_shift($cells);
            }
            if (count($cells) > count($columns) && end($cells) === '') {
                array_pop($cells);
            }
            if (count($cells) !== count($columns) || count(array_filter($columns)) !== count($columns) || count(array_unique($columns)) !== count($columns)) {
                return null;
            }
            $row = array_combine($columns, $cells);
            if (! isset($row['edp_code'], $row['subject_code']) || ! preg_match('/^'.self::EDP.'$/iu', $row['edp_code']) || $row['subject_code'] === '') {
                return null;
            }
            foreach ($subject as $key => $_) {
                $subject[$key] = $row[$key] ?? '';
            }
            if (isset($row['start'], $row['end'])) {
                $subject['time'] = $row['start'].'-'.$row['end'];
            }
        } else {
            if (! preg_match('/^(?<edp>'.self::EDP.')\s+(?<rest>.+)$/iu', $line, $row)) {
                return null;
            }
            $subject['edp_code'] = $row['edp'];
            $rest = trim($row['rest']);
            $prefix = $rest;
            if (preg_match('/(?<time>'.self::CLOCK.'\s*(?:-|to)\s*'.self::CLOCK.')/iu', $rest, $schedule, PREG_OFFSET_CAPTURE)) {
                $prefix = trim(substr($rest, 0, $schedule['time'][1]));
                $subject['time'] = $schedule['time'][0];
                $subject['room'] = trim(substr($rest, $schedule['time'][1] + strlen($schedule['time'][0])));
                // A further clock belongs to an ambiguous schedule, not a room.
                // Keep the identifiable class without selecting only its first range.
                if (preg_match('/(?:'.self::CLOCK.'|(?<![A-Z0-9:])\d{1,3}:\d{1,3}(?![A-Z0-9:]))/iu', $subject['room'])) {
                    $subject['time'] = '';
                    $subject['room'] = '';
                    $warnings[] = 'The time for '.$subject['edp_code'].' contains more than one range or an extra clock. Check the original document.';
                }
            }
            $prefixPattern = '(?<code>[A-Z0-9][A-Z0-9 .&\/()-]*?)\s+(?:(?<type>LEC|LAB|LECTURE|LABORATORY|L)\s+)?(?<units>\d{1,2}(?:\.\d{1,2})?)\s+(?<section>[A-Z0-9][A-Z0-9._\/-]*)\s+(?<days>'.self::DAYS.')';
            if (preg_match('/^'.$prefixPattern.'$/iu', $prefix, $columns)) {
                // The day/time boundaries keep digits in spaced subject codes out of Units.
            } elseif (preg_match('/^'.$prefixPattern.'(?=\s|$)(?<unread>.*)$/iu', $rest, $columns)) {
                $subject['time'] = '';
                $subject['room'] = '';
            } elseif (preg_match('/^[A-Z0-9][A-Z0-9-]*\d[A-Z0-9-]*$/iu', $rest)) {
                $subject['subject_code'] = $rest;
                $this->warnUncertainCode($subject, $warnings);
                return $subject;
            } else {
                return null;
            }
            $subject['subject_code'] = trim($columns['code']);
            $subject['type'] = $columns['type'] ?? '';
            $subject['units'] = $columns['units'];
            $subject['section'] = $columns['section'];
            $subject['days'] = $columns['days'];
        }
        if ($subject['time'] !== '' && ! preg_match('/^'.self::CLOCK.'\s*(?:-|to)\s*'.self::CLOCK.'$/iu', $subject['time'])) {
            $subject['time'] = '';
            $warnings[] = 'The time for '.$subject['edp_code'].' was not recognized. Check the original document.';
        }
        if ($subject['days'] !== '' && ! preg_match('/^'.self::DAYS.'$/iu', $subject['days'])) {
            $warnings[] = 'The days for '.$subject['edp_code'].' were not recognized. Check the original document.';
        }
        if ($subject['units'] !== '' && ! preg_match('/^\d{1,2}(?:\.\d{1,2})?$/', $subject['units'])) {
            $warnings[] = 'The units for '.$subject['edp_code'].' were not recognized. Check the original document.';
        }
        $this->warnUncertainCode($subject, $warnings);

        $subject['time'] = preg_replace('/(?<=\d)(?=[AP]\.?M\.?\b)/iu', ' ', $subject['time']);

        return $subject;
    }

    private function warnUncertainCode(array $subject, array &$warnings): void
    {
        if (! preg_match('/^[A-Z]/iu', $subject['subject_code'])) {
            $warnings[] = 'Check the subject code for '.$subject['edp_code'].'. A leading character may have been misread.';
        }
    }
}
