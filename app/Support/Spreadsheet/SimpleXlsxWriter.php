<?php

namespace App\Support\Spreadsheet;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class SimpleXlsxWriter
{
    public function store(array $sheets, ?string $creator = null): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pos-report-');

        if ($path === false) {
            throw new RuntimeException('Tidak dapat membuat file sementara untuk export Excel.');
        }

        $normalizedSheets = $this->normalizeSheets($sheets);
        $creatorName = $creator ?: config('app.name', 'POS Terdistribusi');

        $zip = new ZipArchive();
        $opened = $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        if ($opened !== true) {
            @unlink($path);

            throw new RuntimeException('Tidak dapat membuat workbook Excel.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml($normalizedSheets));
        $zip->addFromString('_rels/.rels', $this->rootRelationshipsXml());
        $zip->addFromString('docProps/core.xml', $this->corePropertiesXml($creatorName));
        $zip->addFromString('docProps/app.xml', $this->appPropertiesXml($normalizedSheets));
        $zip->addFromString('xl/workbook.xml', $this->workbookXml($normalizedSheets));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelationshipsXml($normalizedSheets));
        $zip->addFromString('xl/styles.xml', $this->stylesXml());

        foreach ($normalizedSheets as $index => $sheet) {
            $zip->addFromString(
                'xl/worksheets/sheet'.($index + 1).'.xml',
                $this->worksheetXml($sheet['rows'])
            );
        }

        $zip->close();

        return $path;
    }

    private function normalizeSheets(array $sheets): array
    {
        $normalized = [];
        $usedNames = [];

        foreach (array_values($sheets) as $index => $sheet) {
            $name = $sheet['name'] ?? 'Sheet '.($index + 1);
            $rows = is_array($sheet['rows'] ?? null) ? $sheet['rows'] : [];
            $name = $this->uniqueSheetName($this->sanitizeSheetName((string) $name), $usedNames);
            $usedNames[] = mb_strtolower($name);

            $normalized[] = [
                'name' => $name,
                'rows' => array_map(
                    fn (mixed $row) => is_array($row) ? array_values($row) : [$row],
                    $rows === [] ? [[]] : $rows
                ),
            ];
        }

        return $normalized === [] ? [['name' => 'Sheet 1', 'rows' => [[]]]] : $normalized;
    }

    private function sanitizeSheetName(string $name): string
    {
        $sanitized = preg_replace('/[\\\\\\/*\\[\\]:?]/', ' ', $name) ?? 'Sheet';
        $sanitized = trim(preg_replace('/\s+/', ' ', $sanitized) ?? 'Sheet');
        $sanitized = $sanitized === '' ? 'Sheet' : $sanitized;

        return Str::limit($sanitized, 31, '');
    }

    private function uniqueSheetName(string $name, array $usedNames): string
    {
        $baseName = $name;
        $candidate = $baseName;
        $suffix = 2;

        while (in_array(mb_strtolower($candidate), $usedNames, true)) {
            $marker = ' '.$suffix;
            $candidate = Str::limit($baseName, 31 - strlen($marker), '').$marker;
            $suffix++;
        }

        return $candidate;
    }

    private function contentTypesXml(array $sheets): string
    {
        $worksheetOverrides = '';

        foreach ($sheets as $index => $sheet) {
            $worksheetOverrides .= '<Override PartName="/xl/worksheets/sheet'.($index + 1).'.xml" '
                .'ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$worksheetOverrides
            .'</Types>';
    }

    private function rootRelationshipsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            .'</Relationships>';
    }

    private function corePropertiesXml(string $creator): string
    {
        $timestamp = Carbon::now('UTC')->format('Y-m-d\TH:i:s\Z');
        $creator = $this->escape($creator);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
            .'xmlns:dc="http://purl.org/dc/elements/1.1/" '
            .'xmlns:dcterms="http://purl.org/dc/terms/" '
            .'xmlns:dcmitype="http://purl.org/dc/dcmitype/" '
            .'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            .'<dc:creator>'.$creator.'</dc:creator>'
            .'<cp:lastModifiedBy>'.$creator.'</cp:lastModifiedBy>'
            .'<dcterms:created xsi:type="dcterms:W3CDTF">'.$timestamp.'</dcterms:created>'
            .'<dcterms:modified xsi:type="dcterms:W3CDTF">'.$timestamp.'</dcterms:modified>'
            .'</cp:coreProperties>';
    }

    private function appPropertiesXml(array $sheets): string
    {
        $titles = '';

        foreach ($sheets as $sheet) {
            $titles .= '<vt:lpstr>'.$this->escape($sheet['name']).'</vt:lpstr>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" '
            .'xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
            .'<Application>POS Terdistribusi</Application>'
            .'<HeadingPairs><vt:vector size="2" baseType="variant">'
            .'<vt:variant><vt:lpstr>Worksheets</vt:lpstr></vt:variant>'
            .'<vt:variant><vt:i4>'.count($sheets).'</vt:i4></vt:variant>'
            .'</vt:vector></HeadingPairs>'
            .'<TitlesOfParts><vt:vector size="'.count($sheets).'" baseType="lpstr">'
            .$titles
            .'</vt:vector></TitlesOfParts>'
            .'</Properties>';
    }

    private function workbookXml(array $sheets): string
    {
        $sheetXml = '';

        foreach ($sheets as $index => $sheet) {
            $sheetXml .= '<sheet name="'.$this->escape($sheet['name']).'" sheetId="'.($index + 1).'" r:id="rId'.($index + 1).'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$sheetXml.'</sheets>'
            .'</workbook>';
    }

    private function workbookRelationshipsXml(array $sheets): string
    {
        $relationships = '';

        foreach ($sheets as $index => $sheet) {
            $relationships .= '<Relationship Id="rId'.($index + 1).'" '
                .'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" '
                .'Target="worksheets/sheet'.($index + 1).'.xml"/>';
        }

        $relationships .= '<Relationship Id="rId'.(count($sheets) + 1).'" '
            .'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" '
            .'Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$relationships
            .'</Relationships>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="1"><font><sz val="11"/><name val="Calibri"/><family val="2"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }

    private function worksheetXml(array $rows): string
    {
        $maxColumnCount = 1;
        $rowXml = '';

        foreach ($rows as $rowIndex => $row) {
            $cells = '';
            $maxColumnCount = max($maxColumnCount, count($row));

            foreach ($row as $columnIndex => $value) {
                if ($value === null || $value === '') {
                    continue;
                }

                $cells .= $this->cellXml($rowIndex + 1, $columnIndex + 1, $value);
            }

            $rowXml .= '<row r="'.($rowIndex + 1).'">'.$cells.'</row>';
        }

        $dimension = 'A1:'.$this->columnReference($maxColumnCount).max(count($rows), 1);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<dimension ref="'.$dimension.'"/>'
            .'<sheetViews><sheetView workbookViewId="0"/></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="15"/>'
            .'<sheetData>'.$rowXml.'</sheetData>'
            .'</worksheet>';
    }

    private function cellXml(int $row, int $column, mixed $value): string
    {
        $reference = $this->columnReference($column).$row;

        if (is_int($value) || is_float($value)) {
            return '<c r="'.$reference.'"><v>'.$value.'</v></c>';
        }

        $text = $this->escape((string) $value);

        return '<c r="'.$reference.'" t="inlineStr"><is><t xml:space="preserve">'.$text.'</t></is></c>';
    }

    private function columnReference(int $index): string
    {
        $reference = '';

        while ($index > 0) {
            $index--;
            $reference = chr(65 + ($index % 26)).$reference;
            $index = intdiv($index, 26);
        }

        return $reference;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
