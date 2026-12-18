<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * A minimal Excel (.xlsx) writer for exporting lists: one sheet, a bold
 * frozen header row with filters, text and number cells. No extra Composer
 * package needed (only PHP's zip extension).
 *
 *   $path = (new SimpleXlsx('Reminders', ['Name', 'Course'], $rows, [30, 40]))->save();
 */
class SimpleXlsx
{
    /**
     * @param  array<int, string>  $headers
     * @param  iterable<array<int, string|int|float|null>>  $rows
     * @param  array<int, int>  $widths  column widths in characters
     */
    public function __construct(
        private string $sheetName,
        private array $headers,
        private iterable $rows,
        private array $widths = [],
    ) {}

    /** Write the workbook to a temporary file and return its path. */
    public function save(): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP zip extension is needed to export Excel files.');
        }

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.$this->esc(mb_substr($this->sheetName, 0, 31)).'" sheetId="1" r:id="rId1"/></sheets>'
            .'<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">'
            .$this->esc("'".str_replace("'", "''", mb_substr($this->sheetName, 0, 31))."'!".'$A$1:$'.$this->col(count($this->headers)).'$'.max(1, $this->rowCount() + 1))
            .'</definedName></definedNames>'
            .'</workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');
        // Style 0: normal, wrapped top-aligned. Style 1: bold header with a light fill.
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>');
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->sheetXml());

        $zip->close();

        return $path;
    }

    private array $rowCache;

    private function materialisedRows(): array
    {
        return $this->rowCache ??= is_array($this->rows) ? array_values($this->rows) : iterator_to_array($this->rows, false);
    }

    private function rowCount(): int
    {
        return count($this->materialisedRows());
    }

    private function sheetXml(): string
    {
        $cols = '';
        foreach ($this->headers as $i => $_) {
            $w = $this->widths[$i] ?? 18;
            $cols .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$w.'" customWidth="1"/>';
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<cols>'.$cols.'</cols><sheetData>';

        $xml .= $this->rowXml(1, $this->headers, 1);
        foreach ($this->materialisedRows() as $i => $row) {
            $xml .= $this->rowXml($i + 2, array_values($row), 0);
        }

        $last = $this->col(count($this->headers)).max(1, $this->rowCount() + 1);

        return $xml.'</sheetData><autoFilter ref="A1:'.$last.'"/></worksheet>';
    }

    private function rowXml(int $r, array $cells, int $style): string
    {
        $xml = '<row r="'.$r.'">';
        foreach ($cells as $i => $value) {
            $ref = $this->col($i + 1).$r;
            if ($value === null || $value === '') {
                $xml .= '<c r="'.$ref.'" s="'.$style.'"/>';
            } elseif (is_int($value) || is_float($value)) {
                $xml .= '<c r="'.$ref.'" s="'.$style.'"><v>'.$value.'</v></c>';
            } else {
                $xml .= '<c r="'.$ref.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'.$this->esc((string) $value).'</t></is></c>';
            }
        }

        return $xml.'</row>';
    }

    /** 1 -> A, 27 -> AA */
    private function col(int $n): string
    {
        $s = '';
        while ($n > 0) {
            $m = ($n - 1) % 26;
            $s = chr(65 + $m).$s;
            $n = intdiv($n - 1, 26);
        }

        return $s;
    }

    private function esc(string $s): string
    {
        // Drop control characters Excel rejects, then escape XML.
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s) ?? '';

        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
