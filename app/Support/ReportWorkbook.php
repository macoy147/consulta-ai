<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;
use XMLWriter;
use ZipArchive;

/** A self-contained, aggregate-only XLSX export; it never serializes case records. */
final class ReportWorkbook
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    public static function contents(array $report): string
    {
        $generated = $report['generatedAt'] ?? null;
        if (! $generated instanceof DateTimeInterface) {
            throw new InvalidArgumentException('A report generation timestamp is required.');
        }

        $generated = DateTimeImmutable::createFromInterface($generated)->setTimezone(new DateTimeZone(SchoolTime::ZONE));
        $period = (string) ($report['from'] ?? '').' to '.(string) ($report['to'] ?? '');
        $scope = (string) ($report['scopeLabel'] ?? '');
        $stamp = $generated->format('Y-m-d H:i').' Philippine time (UTC+8)';

        // Explicit projection is intentional: recentCases and any other record data stay out.
        $summary = [
            [self::text('CONSULTA.AI · Consultation report', 1), self::text('', 1), self::text('', 1)],
            [self::text((string) ($report['roleLabel'] ?? ''), 2)],
            [self::text('Period', 6), self::text($period)],
            [self::text('Scope', 6), self::text($scope)],
            [self::text('Generated', 6), self::text($stamp)],
            [],
            [self::text('Measure', 3), self::text('Total', 3)],
        ];
        foreach (['requests' => 'Cases opened', 'openCases' => 'Open cases', 'resolvedCases' => 'Resolved cases', 'referrals' => 'Referrals sent'] as $key => $label) {
            $alternate = count($summary) % 2 === 1;
            $summary[] = [self::text($label, $alternate ? 4 : 0), self::number($report['counts'][$key] ?? 0, $alternate)];
        }
        foreach (['byStatus' => 'Current case status', 'byPriority' => 'Case priority'] as $key => $heading) {
            $summary[] = [];
            $summary[] = [self::text($heading, 3), self::text('Total', 3)];
            foreach ($report[$key] ?? [] as $item) {
                $alternate = count($summary) % 2 === 1;
                $summary[] = [self::text((string) $item['label'], $alternate ? 4 : 0), self::number($item['total'], $alternate)];
            }
        }

        $daily = [
            [self::text('CONSULTA.AI · Daily activity', 1), self::text('', 1), self::text('', 1)],
            [self::text($period, 2)],
            [self::text($scope)],
            [self::text($stamp)],
            [],
            [self::text('Date', 3), self::text('Cases opened', 3), self::text('Referrals sent', 3)],
        ];
        foreach ($report['daily'] ?? [] as $item) {
            $alternate = count($daily) % 2 === 0;
            $daily[] = [self::text((string) $item['date'], $alternate ? 4 : 0), self::number($item['cases'], $alternate), self::number($item['referrals'], $alternate)];
        }

        $parts = [
            '[Content_Types].xml' => self::contentTypes(),
            '_rels/.rels' => self::relationships([
                ['rId1', self::REL.'/officeDocument', 'xl/workbook.xml'],
            ]),
            'xl/workbook.xml' => self::workbook(count($summary), count($daily)),
            'xl/_rels/workbook.xml.rels' => self::relationships([
                ['rId1', self::REL.'/worksheet', 'worksheets/sheet1.xml'],
                ['rId2', self::REL.'/worksheet', 'worksheets/sheet2.xml'],
                ['rId3', self::REL.'/styles', 'styles.xml'],
            ]),
            'xl/styles.xml' => self::styles(),
            'xl/worksheets/sheet1.xml' => self::worksheet($summary, [40, 22, 24], 7, ['A1:C1', 'A2:C2', 'B3:C3', 'B4:C4', 'B5:C5']),
            'xl/worksheets/sheet2.xml' => self::worksheet($daily, [28, 26, 26], 6, ['A1:C1', 'A2:C2', 'A3:C3', 'A4:C4'], count($daily) > 6 ? 'A6:C'.count($daily) : null),
        ];

        $path = tempnam(sys_get_temp_dir(), 'consulta-xlsx-');
        if ($path === false) {
            throw new RuntimeException('Unable to prepare the report download.');
        }
        $zip = new ZipArchive;
        $opened = false;
        try {
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to create the report workbook.');
            }
            $opened = true;
            foreach ($parts as $name => $xml) {
                if (! $zip->addFromString($name, $xml)) {
                    throw new RuntimeException('Unable to write the report workbook.');
                }
            }
            $closed = $zip->close();
            $opened = false;
            if (! $closed || ($bytes = file_get_contents($path)) === false) {
                throw new RuntimeException('Unable to finish the report workbook.');
            }

            return $bytes;
        } finally {
            if ($opened) {
                $zip->close();
            }
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    private static function text(string $value, int $style = 0): array
    {
        // Convert invalid UTF-8 and remove codepoints forbidden by XML 1.0.
        $clean = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        $clean = preg_replace('/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $clean) ?? '';

        // Escape literal SpreadsheetML escape sequences so Excel preserves the text.
        $clean = preg_replace('/_x([0-9a-fA-F]{4})_/', '_x005F_x$1_', $clean) ?? $clean;

        return ['value' => $clean, 'style' => $style, 'numeric' => false];
    }

    private static function number(mixed $value, bool $alternate): array
    {
        if ((! is_int($value) && ! (is_string($value) && ctype_digit($value))) || (int) $value < 0) {
            throw new InvalidArgumentException('Report totals must be non-negative integers.');
        }

        return ['value' => (string) (int) $value, 'style' => $alternate ? 7 : 5, 'numeric' => true];
    }

    private static function xml(string $root, string $namespace): XMLWriter
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8', 'yes');
        $xml->startElementNS(null, $root, $namespace);

        return $xml;
    }

    private static function finish(XMLWriter $xml): string
    {
        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    private static function element(XMLWriter $xml, string $name, array $attributes): void
    {
        $xml->startElement($name);
        foreach ($attributes as $key => $value) {
            $xml->writeAttribute($key, (string) $value);
        }
        $xml->endElement();
    }

    private static function relationships(array $relationships): string
    {
        $xml = self::xml('Relationships', 'http://schemas.openxmlformats.org/package/2006/relationships');
        foreach ($relationships as [$id, $type, $target]) {
            self::element($xml, 'Relationship', ['Id' => $id, 'Type' => $type, 'Target' => $target]);
        }

        return self::finish($xml);
    }

    private static function contentTypes(): string
    {
        $xml = self::xml('Types', 'http://schemas.openxmlformats.org/package/2006/content-types');
        self::element($xml, 'Default', ['Extension' => 'rels', 'ContentType' => 'application/vnd.openxmlformats-package.relationships+xml']);
        self::element($xml, 'Default', ['Extension' => 'xml', 'ContentType' => 'application/xml']);
        foreach (['/xl/workbook.xml' => 'sheet.main', '/xl/styles.xml' => 'styles', '/xl/worksheets/sheet1.xml' => 'worksheet', '/xl/worksheets/sheet2.xml' => 'worksheet'] as $part => $type) {
            self::element($xml, 'Override', ['PartName' => $part, 'ContentType' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.'.$type.'+xml']);
        }

        return self::finish($xml);
    }

    private static function workbook(int $summaryRows, int $dailyRows): string
    {
        $xml = self::xml('workbook', self::NS);
        $xml->writeAttribute('xmlns:r', self::REL);
        $xml->startElement('bookViews');
        self::element($xml, 'workbookView', ['activeTab' => 0]);
        $xml->endElement();
        $xml->startElement('sheets');
        foreach (['Summary', 'Daily activity'] as $i => $name) {
            self::element($xml, 'sheet', ['name' => $name, 'sheetId' => $i + 1, 'r:id' => 'rId'.($i + 1)]);
        }
        $xml->endElement();
        $xml->startElement('definedNames');
        foreach ([['Summary', $summaryRows, 7], ['Daily activity', $dailyRows, 6]] as $i => [$name, $rows, $header]) {
            foreach (['_xlnm.Print_Area' => "'$name'!\$A\$1:\$C\$$rows", '_xlnm.Print_Titles' => "'$name'!\$$header:\$$header"] as $key => $value) {
                $xml->startElement('definedName');
                $xml->writeAttribute('name', $key);
                $xml->writeAttribute('localSheetId', (string) $i);
                $xml->text($value);
                $xml->endElement();
            }
        }
        $xml->endElement();

        return self::finish($xml);
    }

    private static function worksheet(array $rows, array $widths, int $freezeRows, array $merges, ?string $filter = null): string
    {
        $xml = self::xml('worksheet', self::NS);
        $xml->startElement('sheetPr');
        self::element($xml, 'pageSetUpPr', ['fitToPage' => 1]);
        $xml->endElement();
        self::element($xml, 'dimension', ['ref' => 'A1:C'.count($rows)]);
        $xml->startElement('sheetViews');
        $xml->startElement('sheetView');
        $xml->writeAttribute('workbookViewId', '0');
        $xml->writeAttribute('showGridLines', '0');
        self::element($xml, 'pane', ['ySplit' => $freezeRows, 'topLeftCell' => 'A'.($freezeRows + 1), 'activePane' => 'bottomLeft', 'state' => 'frozen']);
        self::element($xml, 'selection', ['pane' => 'bottomLeft', 'activeCell' => 'A'.($freezeRows + 1), 'sqref' => 'A'.($freezeRows + 1)]);
        $xml->endElement();
        $xml->endElement();
        self::element($xml, 'sheetFormatPr', ['defaultRowHeight' => 22]);
        $xml->startElement('cols');
        foreach ($widths as $i => $width) {
            self::element($xml, 'col', ['min' => $i + 1, 'max' => $i + 1, 'width' => $width, 'customWidth' => 1]);
        }
        $xml->endElement();
        $xml->startElement('sheetData');
        foreach ($rows as $i => $cells) {
            $xml->startElement('row');
            $xml->writeAttribute('r', (string) ($i + 1));
            if ($i === 0 || $i === 3) {
                $xml->writeAttribute('ht', $i === 0 ? '38' : '36');
                $xml->writeAttribute('customHeight', '1');
            }
            foreach ($cells as $column => $cell) {
                $xml->startElement('c');
                $xml->writeAttribute('r', chr(65 + $column).($i + 1));
                $xml->writeAttribute('s', (string) $cell['style']);
                $xml->writeAttribute('t', $cell['numeric'] ? 'n' : 'inlineStr');
                if ($cell['numeric']) {
                    $xml->writeElement('v', $cell['value']);
                } else {
                    $xml->startElement('is');
                    $xml->startElement('t');
                    $xml->writeAttribute('xml:space', 'preserve');
                    $xml->text($cell['value']);
                    $xml->endElement();
                    $xml->endElement();
                }
                $xml->endElement();
            }
            $xml->endElement();
        }
        $xml->endElement();
        if ($filter) {
            self::element($xml, 'autoFilter', ['ref' => $filter]);
        }
        $xml->startElement('mergeCells');
        $xml->writeAttribute('count', (string) count($merges));
        foreach ($merges as $range) {
            self::element($xml, 'mergeCell', ['ref' => $range]);
        }
        $xml->endElement();
        self::element($xml, 'printOptions', ['horizontalCentered' => 1]);
        self::element($xml, 'pageMargins', ['left' => 0.35, 'right' => 0.35, 'top' => 0.5, 'bottom' => 0.5, 'header' => 0.2, 'footer' => 0.2]);
        self::element($xml, 'pageSetup', ['paperSize' => 9, 'orientation' => 'portrait', 'fitToWidth' => 1, 'fitToHeight' => 0]);
        $xml->startElement('headerFooter');
        $xml->writeElement('oddFooter', '&LCONSULTA.AI&RPage &P of &N');
        $xml->endElement();

        return self::finish($xml);
    }

    private static function styles(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <fonts count="4">
    <font><sz val="11"/><color rgb="FF243447"/><name val="Calibri"/><family val="2"/></font>
    <font><b/><sz val="20"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>
    <font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>
    <font><b/><sz val="11"/><color rgb="FF243447"/><name val="Calibri"/><family val="2"/></font>
  </fonts>
  <fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF183C57"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFF0F5F8"/><bgColor indexed="64"/></patternFill></fill></fills>
  <borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>
  <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
  <cellXfs count="8">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>
    <xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>
    <xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>
    <xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>
    <xf numFmtId="0" fontId="0" fillId="3" borderId="0" xfId="0" applyFill="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>
    <xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>
    <xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>
    <xf numFmtId="3" fontId="0" fillId="3" borderId="0" xfId="0" applyNumberFormat="1" applyFill="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>
  </cellXfs>
  <cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
</styleSheet>
XML;
    }
}
