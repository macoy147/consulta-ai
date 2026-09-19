<?php

namespace Tests\Unit;

use App\Models\User;
use App\Support\ReportWorkbook;
use Carbon\Carbon;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class ReportWorkbookTest extends TestCase
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    public function test_package_parts_are_well_formed_and_all_relationships_resolve(): void
    {
        $parts = $this->unzip(ReportWorkbook::contents($this->report()));
        $this->assertCount(7, $parts);
        foreach ($parts as $name => $xml) {
            $this->assertTrue((new DOMDocument)->loadXML($xml, LIBXML_NONET), $name);
        }
        foreach (['_rels/.rels' => '', 'xl/_rels/workbook.xml.rels' => 'xl/'] as $relationshipPart => $base) {
            $document = new DOMDocument;
            $document->loadXML($parts[$relationshipPart], LIBXML_NONET);
            foreach ($document->getElementsByTagName('Relationship') as $relationship) {
                $this->assertNotSame('External', $relationship->getAttribute('TargetMode'));
                $this->assertArrayHasKey($base.$relationship->getAttribute('Target'), $parts);
            }
        }
        $workbook = $this->query($parts['xl/workbook.xml']);
        $this->assertSame(['Summary', 'Daily activity'], array_map(fn ($node) => $node->getAttribute('name'), iterator_to_array($workbook->query('//m:sheet'))));
        $this->assertSame(['rId1', 'rId2'], array_map(fn ($node) => $node->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id'), iterator_to_array($workbook->query('//m:sheet'))));
        $types = new DOMDocument;
        $types->loadXML($parts['[Content_Types].xml'], LIBXML_NONET);
        foreach ($types->getElementsByTagName('Override') as $type) {
            $this->assertArrayHasKey(ltrim($type->getAttribute('PartName'), '/'), $parts);
        }
        foreach (['sheet1.xml' => 7, 'sheet2.xml' => 6] as $name => $frozenRows) {
            $sheet = $this->query($parts['xl/worksheets/'.$name]);
            $this->assertSame((string) $frozenRows, $sheet->evaluate('string(//m:pane/@ySplit)'));
            $this->assertSame('1', $sheet->evaluate('string(//m:pageSetup/@fitToWidth)'));
            $this->assertSame('0', $sheet->evaluate('string(//m:pageSetup/@fitToHeight)'));
            foreach ($sheet->query('//m:c/@s') as $style) {
                $this->assertLessThan(8, (int) $style->value);
            }
        }
        $this->assertSame('A6:C8', $this->query($parts['xl/worksheets/sheet2.xml'])->evaluate('string(//m:autoFilter/@ref)'));
    }

    public function test_text_is_unicode_safe_xml_escaped_and_never_executed_as_a_formula(): void
    {
        $report = $this->report();
        $report['scopeLabel'] = "Cebu & <Guidance> \"añó\" — 日本語 😀\x00\x01\x0B\xFF";
        $report['roleLabel'] = '=HYPERLINK("https://example.invalid","secret")';
        $report['byStatus'] = [['label' => '+SUM(A1:A3)', 'total' => 2], ['label' => '-1+2', 'total' => 1]];
        $report['byPriority'] = [['label' => '@SUM(A1:A3)', 'total' => 3], ['label' => '_x0041_', 'total' => 0]];
        $parts = $this->unzip(ReportWorkbook::contents($report));
        $sheet = $this->query($parts['xl/worksheets/sheet1.xml']);
        $this->assertSame($report['roleLabel'], $sheet->evaluate('string(//m:c[@r="A2"]/m:is/m:t)'));
        $this->assertStringStartsWith('Cebu & <Guidance> "añó" — 日本語 😀', $sheet->evaluate('string(//m:c[@r="B4"]/m:is/m:t)'));
        $this->assertSame(0, $sheet->query('//m:f')->length);
        $this->assertSame(0, $sheet->query('//m:c[m:is][@t!="inlineStr"]')->length);
        $this->assertSame('+SUM(A1:A3)', $sheet->evaluate('string(//m:c[@r="A14"]/m:is/m:t)'));
        $this->assertSame('-1+2', $sheet->evaluate('string(//m:c[@r="A15"]/m:is/m:t)'));
        $this->assertSame('@SUM(A1:A3)', $sheet->evaluate('string(//m:c[@r="A18"]/m:is/m:t)'));
        $this->assertSame('_x005F_x0041_', $sheet->evaluate('string(//m:c[@r="A19"]/m:is/m:t)'));
        foreach ($parts as $xml) {
            $this->assertStringNotContainsString("\x00", $xml);
            $this->assertStringNotContainsString("\x01", $xml);
            $this->assertStringNotContainsString("\x0B", $xml);
            $this->assertStringNotContainsString('vbaProject', $xml);
            $this->assertStringNotContainsString('TargetMode="External"', $xml);
        }
    }

    public function test_counts_are_real_numbers_and_generation_time_is_local_without_mutating_input(): void
    {
        $report = $this->report();
        $report['generatedAt'] = Carbon::parse('2026-09-18 17:40:00', 'UTC');
        $parts = $this->unzip(ReportWorkbook::contents($report));
        $sheet = $this->query($parts['xl/worksheets/sheet1.xml']);
        $this->assertSame('2026-09-19 01:40 Philippine time (UTC+8)', $sheet->evaluate('string(//m:c[@r="B5"]/m:is/m:t)'));
        $this->assertSame('2026-09-18 17:40:00 UTC', $report['generatedAt']->format('Y-m-d H:i:s T'));
        foreach (['B8' => 9, 'B9' => 6, 'B10' => 3, 'B11' => 4, 'B14' => 6, 'B15' => 3] as $reference => $count) {
            $this->assertSame('n', $sheet->evaluate('string(//m:c[@r="'.$reference.'"]/@t)'));
            $this->assertSame((string) $count, $sheet->evaluate('string(//m:c[@r="'.$reference.'"]/m:v)'));
        }
        $daily = $this->query($parts['xl/worksheets/sheet2.xml']);
        $this->assertSame('2026-09-17', $daily->evaluate('string(//m:c[@r="A7"]/m:is/m:t)'));
        $this->assertSame('5', $daily->evaluate('string(//m:c[@r="B7"]/m:v)'));
        $this->assertSame('0', $daily->evaluate('string(//m:c[@r="C8"]/m:v)'));
        $this->assertSame(4, $daily->query('//m:c[@t="n"]')->length);
    }

    public function test_records_unknown_fields_and_personal_identifiers_are_never_exported(): void
    {
        $report = $this->report();
        $report['recentCases'] = new Collection([new User(['name' => 'Private Person Z987', 'email' => 'private-z987@example.invalid'])]);
        $report['secret'] = 'Confidential assessment z987';
        $report['daily'][0]['student'] = 'Private Person Z987';
        $report['byStatus'][0]['reason'] = 'Confidential assessment z987';
        $report['counts']['institutional_id'] = 'PRIVATE-ID-Z987';
        $all = implode("\n", $this->unzip(ReportWorkbook::contents($report)));
        foreach (['Private Person Z987', 'private-z987@example.invalid', 'Confidential assessment z987', 'PRIVATE-ID-Z987', 'recentCases', 'institutional_id'] as $private) {
            $this->assertStringNotContainsString($private, $all);
        }
    }

    public function test_empty_aggregate_workbook_remains_valid_and_repeated_builds_leave_no_temporary_files(): void
    {
        $report = $this->report();
        $report['counts'] = [];
        $report['byStatus'] = [];
        $report['byPriority'] = [];
        $report['daily'] = [];
        // Windows tempnam can truncate the prefix. Check both possible spellings.
        $before = array_unique(array_merge(glob(sys_get_temp_dir().DIRECTORY_SEPARATOR.'consulta-xlsx-*') ?: [], glob(sys_get_temp_dir().DIRECTORY_SEPARATOR.'con*.tmp') ?: []));
        for ($i = 0; $i < 3; $i++) {
            $parts = $this->unzip(ReportWorkbook::contents($report));
            $sheet = $this->query($parts['xl/worksheets/sheet1.xml']);
            $this->assertSame(4, $sheet->query('//m:c[@t="n"][m:v="0"]')->length);
            $this->assertSame(0, $this->query($parts['xl/worksheets/sheet2.xml'])->query('//m:autoFilter')->length);
        }
        $after = array_unique(array_merge(glob(sys_get_temp_dir().DIRECTORY_SEPARATOR.'consulta-xlsx-*') ?: [], glob(sys_get_temp_dir().DIRECTORY_SEPARATOR.'con*.tmp') ?: []));
        $this->assertSame([], array_values(array_diff($after, $before)));
    }

    public function test_invalid_numeric_input_cannot_create_a_formula_or_silently_convert_to_a_count(): void
    {
        $report = $this->report();
        $report['counts']['requests'] = '=1+1';
        $this->expectException(InvalidArgumentException::class);
        ReportWorkbook::contents($report);
    }

    private function report(): array
    {
        return [
            'counts' => ['requests' => 9, 'openCases' => 6, 'resolvedCases' => 3, 'referrals' => 4],
            'byStatus' => [['label' => 'Open', 'total' => 6], ['label' => 'Resolved', 'total' => 3]],
            'byPriority' => [['label' => 'Normal', 'total' => 7], ['label' => 'Urgent', 'total' => 2]],
            'daily' => [['date' => '2026-09-17', 'cases' => 5, 'referrals' => 4], ['date' => '2026-09-18', 'cases' => 4, 'referrals' => 0]],
            'roleLabel' => 'Faculty', 'scopeLabel' => 'Assigned cases',
            'from' => '2026-09-17', 'to' => '2026-09-18',
            'generatedAt' => Carbon::parse('2026-09-18 14:30:00', 'Asia/Manila'),
        ];
    }

    private function unzip(string $contents): array
    {
        $this->assertStringStartsWith('PK', $contents);
        $path = tempnam(sys_get_temp_dir(), 'workbook-test-');
        $zip = new ZipArchive;
        try {
            file_put_contents($path, $contents);
            $this->assertTrue($zip->open($path));
            $parts = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $parts[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
            }
            $zip->close();

            return $parts;
        } finally {
            unlink($path);
        }
    }

    private function query(string $xml): DOMXPath
    {
        $document = new DOMDocument;
        $this->assertTrue($document->loadXML($xml, LIBXML_NONET));
        $query = new DOMXPath($document);
        $query->registerNamespace('m', self::NS);

        return $query;
    }
}
