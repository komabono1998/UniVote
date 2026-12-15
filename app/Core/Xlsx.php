<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Writes a one-sheet Excel workbook (.xlsx) with a bold header row, without needing any PHP
 * extension: the file is a small zip of XML parts, stored uncompressed.
 */
final class Xlsx
{
    /**
     * @param list<string> $header
     * @param list<list<string|int>> $rows
     * @param list<float> $widths column widths in characters
     */
    public static function build(string $sheetName, array $header, array $rows, array $widths = []): string
    {
        $cell = function (int $col, int $row, string|int $value, bool $bold = false): string {
            $ref = self::column($col) . $row;
            $style = $bold ? ' s="1"' : '';
            if (is_int($value)) {
                return "<c r=\"{$ref}\"{$style}><v>{$value}</v></c>";
            }
            // Inline strings are always text, never formulas, so values are written as they are.
            $text = htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');

            return "<c r=\"{$ref}\" t=\"inlineStr\"{$style}><is><t xml:space=\"preserve\">{$text}</t></is></c>";
        };

        $xmlRows = '';
        foreach (array_merge([$header], $rows) as $r => $values) {
            $cells = '';
            foreach (array_values($values) as $c => $value) {
                $cells .= $cell($c, $r + 1, $value, $r === 0);
            }
            $xmlRows .= '<row r="' . ($r + 1) . "\">{$cells}</row>";
        }
        $cols = '';
        foreach ($widths as $i => $width) {
            $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . "\" width=\"{$width}\" customWidth=\"1\"/>";
        }

        $name = htmlspecialchars(mb_substr(preg_replace('#[\[\]*?:/\\\\]#', ' ', $sheetName), 0, 31), ENT_XML1, 'UTF-8');
        $ns = 'http://schemas.openxmlformats.org';

        return self::zip([
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . "<Types xmlns=\"{$ns}/package/2006/content-types\">"
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                . '</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . "<Relationships xmlns=\"{$ns}/package/2006/relationships\">"
                . "<Relationship Id=\"rId1\" Type=\"{$ns}/officeDocument/2006/relationships/officeDocument\" Target=\"xl/workbook.xml\"/>"
                . '</Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . "<workbook xmlns=\"{$ns}/spreadsheetml/2006/main\" xmlns:r=\"{$ns}/officeDocument/2006/relationships\">"
                . "<sheets><sheet name=\"{$name}\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>",
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . "<Relationships xmlns=\"{$ns}/package/2006/relationships\">"
                . "<Relationship Id=\"rId1\" Type=\"{$ns}/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet1.xml\"/>"
                . "<Relationship Id=\"rId2\" Type=\"{$ns}/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/>"
                . '</Relationships>',
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . "<styleSheet xmlns=\"{$ns}/spreadsheetml/2006/main\">"
                . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
                . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
                . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
                . '</styleSheet>',
            'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . "<worksheet xmlns=\"{$ns}/spreadsheetml/2006/main\">"
                . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
                . ($cols !== '' ? "<cols>{$cols}</cols>" : '')
                . "<sheetData>{$xmlRows}</sheetData></worksheet>",
        ]);
    }

    /** A, B, ... Z, AA, AB ... for a column number from 0. */
    private static function column(int $index): string
    {
        $name = '';
        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $name = chr(65 + ($index - 1) % 26) . $name;
        }

        return $name;
    }

    /** @param array<string, string> $files name => contents, stored without compression */
    private static function zip(array $files): string
    {
        $data = '';
        $directory = '';
        [$time, $date] = [0, (2020 - 1980) << 9 | 1 << 5 | 1]; // a fixed date, so files do not depend on the clock
        foreach ($files as $name => $contents) {
            $crc = crc32($contents);
            $size = strlen($contents);
            $header = pack('vvvvvVVVvv', 20, 0x0800, 0, $time, $date, $crc, $size, $size, strlen($name), 0);
            $offset = strlen($data);
            $data .= "PK\x03\x04" . $header . $name . $contents;
            $directory .= "PK\x01\x02" . pack('v', 20) . $header . pack('vvvVV', 0, 0, 0, 0, $offset) . $name;
        }

        return $data . $directory . "PK\x05\x06" . pack('vvvvVVv', 0, 0, count($files), count($files), strlen($directory), strlen($data), 0);
    }
}
