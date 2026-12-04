<?php
/**
 * api/config/spreadsheet_export.php
 * Zero-dependency Excel SpreadsheetML (.xls) generator for MMWGH LINGKOD exports.
 * Produces bold styled category headers, proper per-column alignment, auto-fitted widths,
 * wrapped row heights, and explicit String typing (prevents phone scientific notation).
 */

declare(strict_types=1);

function spreadsheetXmlEscape($value): string
{
    $s = (string)$value;
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s) ?? $s;
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

/**
 * Build SpreadsheetML XML string.
 *
 * @param array{
 *   sheet_name?: string,
 *   hospital?: string,
 *   title: string,
 *   meta_lines?: string[],
 *   columns: array<int, array{label: string, align?: 'Left'|'Center'|'Right', min_width?: int, max_width?: int, type?: 'String'|'Number'}>,
 *   rows: array<int, array<int, mixed>>,
 *   empty_message?: string
 * } $config
 */
function buildSpreadsheetMlXml(array $config): string
{
    $hospital    = trim((string)($config['hospital'] ?? 'MARIVELES MENTAL WELLNESS AND GENERAL HOSPITAL'));
    $title       = trim((string)($config['title'] ?? 'REPORT'));
    $metaLines   = array_values(array_filter(array_map('strval', $config['meta_lines'] ?? []), static fn($l) => trim($l) !== ''));
    $columns     = $config['columns'] ?? [];
    $rows        = $config['rows'] ?? [];
    $emptyMsg    = (string)($config['empty_message'] ?? 'No records found.');

    $colCount    = max(1, count($columns));
    $mergeAcross = $colCount - 1;

    $rawSheet = preg_replace('/[\[\]\:\*\?\/\\\\]/', '', (string)($config['sheet_name'] ?? $title));
    $sheetName = substr(trim($rawSheet ?: 'Report'), 0, 31);

    // Compute balanced column widths from headers and cell contents (in points)
    $colWidths = [];
    foreach ($columns as $ci => $col) {
        $label = (string)($col['label'] ?? '');
        $maxLen = mb_strlen($label);
        foreach ($rows as $row) {
            $cellVal = trim((string)($row[$ci] ?? ''));
            foreach (explode("\n", $cellVal) as $line) {
                $len = mb_strlen($line);
                if ($len > $maxLen) $maxLen = $len;
            }
        }
        $minW = (int)($col['min_width'] ?? 86);
        $maxW = (int)($col['max_width'] ?? 240);
        $colWidths[$ci] = min($maxW, max($minW, (int)round($maxLen * 6.8 + 26)));
    }

    $alignKey = static function (array $col): string {
        $a = ucfirst(strtolower((string)($col['align'] ?? 'Left')));
        return in_array($a, ['Left', 'Center', 'Right'], true) ? $a : 'Left';
    };

    $xml = [];
    $xml[] = '<?xml version="1.0" encoding="UTF-8"?>';
    $xml[] = '<?mso-application progid="Excel.Sheet"?>';
    $xml[] = '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"';
    $xml[] = ' xmlns:o="urn:schemas-microsoft-com:office:office"';
    $xml[] = ' xmlns:x="urn:schemas-microsoft-com:office:excel"';
    $xml[] = ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';
    $xml[] = ' <Styles>';
    $xml[] = '  <Style ss:ID="Default" ss:Name="Normal">';
    $xml[] = '   <Alignment ss:Vertical="Center"/>';
    $xml[] = '   <Font ss:FontName="Calibri" ss:Size="10" ss:Color="#0F172A"/>';
    $xml[] = '  </Style>';
    $xml[] = '  <Style ss:ID="HospitalBanner">';
    $xml[] = '   <Alignment ss:Horizontal="Left" ss:Vertical="Center"/>';
    $xml[] = '   <Font ss:FontName="Calibri" ss:Size="13" ss:Bold="1" ss:Color="#166534"/>';
    $xml[] = '   <Interior ss:Color="#F0FDF4" ss:Pattern="Solid"/>';
    $xml[] = '   <Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#166534"/></Borders>';
    $xml[] = '  </Style>';
    $xml[] = '  <Style ss:ID="ReportTitle">';
    $xml[] = '   <Alignment ss:Horizontal="Left" ss:Vertical="Center"/>';
    $xml[] = '   <Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1" ss:Color="#0F172A"/>';
    $xml[] = '  </Style>';
    $xml[] = '  <Style ss:ID="MetaLine">';
    $xml[] = '   <Alignment ss:Horizontal="Left" ss:Vertical="Center"/>';
    $xml[] = '   <Font ss:FontName="Calibri" ss:Size="9.5" ss:Color="#475569"/>';
    $xml[] = '  </Style>';

    foreach (['Left', 'Center', 'Right'] as $al) {
        $xml[] = '  <Style ss:ID="Hdr' . $al . '">';
        $xml[] = '   <Alignment ss:Horizontal="' . $al . '" ss:Vertical="Center" ss:WrapText="1"/>';
        $xml[] = '   <Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#FFFFFF"/>';
        $xml[] = '   <Interior ss:Color="#166534" ss:Pattern="Solid"/>';
        $xml[] = '   <Borders>';
        $xml[] = '    <Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#14532D"/>';
        $xml[] = '    <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#14532D"/>';
        $xml[] = '    <Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#15803D"/>';
        $xml[] = '    <Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#15803D"/>';
        $xml[] = '   </Borders>';
        $xml[] = '  </Style>';

        foreach ([['Even', '#FFFFFF'], ['Odd', '#F8FAFC']] as [$parity, $bg]) {
            $xml[] = '  <Style ss:ID="Cell' . $al . $parity . '">';
            $xml[] = '   <Alignment ss:Horizontal="' . $al . '" ss:Vertical="Center" ss:WrapText="1"/>';
            $xml[] = '   <Font ss:FontName="Calibri" ss:Size="10" ss:Color="#0F172A"/>';
            $xml[] = '   <Interior ss:Color="' . $bg . '" ss:Pattern="Solid"/>';
            $xml[] = '   <Borders>';
            $xml[] = '    <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>';
            $xml[] = '    <Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>';
            $xml[] = '    <Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>';
            $xml[] = '   </Borders>';
            $xml[] = '  </Style>';
        }
    }

    $xml[] = ' </Styles>';
    $xml[] = ' <Worksheet ss:Name="' . spreadsheetXmlEscape($sheetName) . '">';
    $xml[] = '  <Table ss:ExpandedColumnCount="' . $colCount . '">';

    foreach ($colWidths as $w) {
        $xml[] = '   <Column ss:AutoFitWidth="0" ss:Width="' . $w . '"/>';
    }

    $xml[] = '   <Row ss:Height="28"><Cell ss:MergeAcross="' . $mergeAcross . '" ss:StyleID="HospitalBanner"><Data ss:Type="String">' . spreadsheetXmlEscape($hospital) . '</Data></Cell></Row>';
    $xml[] = '   <Row ss:Height="22"><Cell ss:MergeAcross="' . $mergeAcross . '" ss:StyleID="ReportTitle"><Data ss:Type="String">' . spreadsheetXmlEscape($title) . '</Data></Cell></Row>';
    foreach ($metaLines as $mLine) {
        $xml[] = '   <Row ss:Height="18"><Cell ss:MergeAcross="' . $mergeAcross . '" ss:StyleID="MetaLine"><Data ss:Type="String">' . spreadsheetXmlEscape($mLine) . '</Data></Cell></Row>';
    }
    $xml[] = '   <Row ss:Height="8"/>';

    $xml[] = '   <Row ss:Height="26">';
    foreach ($columns as $col) {
        $al = $alignKey($col);
        $xml[] = '    <Cell ss:StyleID="Hdr' . $al . '"><Data ss:Type="String">' . spreadsheetXmlEscape($col['label'] ?? '') . '</Data></Cell>';
    }
    $xml[] = '   </Row>';

    if (empty($rows)) {
        $xml[] = '   <Row ss:Height="24"><Cell ss:MergeAcross="' . $mergeAcross . '" ss:StyleID="CellCenterEven"><Data ss:Type="String">' . spreadsheetXmlEscape($emptyMsg) . '</Data></Cell></Row>';
    } else {
        foreach ($rows as $idx => $row) {
            $parity = ($idx % 2 === 1) ? 'Odd' : 'Even';
            $maxLines = 1;
            foreach ($columns as $ci => $col) {
                $valStr = (string)($row[$ci] ?? '');
                $charsPerLine = max(12, (int)floor(($colWidths[$ci] - 14) / 6.0));
                $lines = 0;
                foreach (explode("\n", $valStr) as $seg) {
                    $lines += max(1, (int)ceil(max(1, mb_strlen($seg)) / $charsPerLine));
                }
                if ($lines > $maxLines) $maxLines = $lines;
            }
            $rowHeight = min(140, max(22, $maxLines * 15 + 8));
            $xml[] = '   <Row ss:Height="' . $rowHeight . '">';
            foreach ($columns as $ci => $col) {
                $al = $alignKey($col);
                $val = $row[$ci] ?? '';
                $isNum = (($col['type'] ?? 'String') === 'Number') && is_numeric($val);
                $dataType = $isNum ? 'Number' : 'String';
                $xml[] = '    <Cell ss:StyleID="Cell' . $al . $parity . '"><Data ss:Type="' . $dataType . '">' . spreadsheetXmlEscape($val) . '</Data></Cell>';
            }
            $xml[] = '   </Row>';
        }
    }

    $freezeRow = 4 + count($metaLines);
    $xml[] = '  </Table>';
    $xml[] = '  <WorksheetOptions xmlns="urn:schemas-microsoft-com:office:excel">';
    $xml[] = '   <FreezePanes/>';
    $xml[] = '   <FrozenNoSplit/>';
    $xml[] = '   <SplitHorizontal>' . $freezeRow . '</SplitHorizontal>';
    $xml[] = '   <TopRowBottomPane>' . $freezeRow . '</TopRowBottomPane>';
    $xml[] = '   <ActivePane>2</ActivePane>';
    $xml[] = '  </WorksheetOptions>';
    $xml[] = ' </Worksheet>';
    $xml[] = '</Workbook>';

    return implode("\n", $xml) . "\n";
}

function sendSpreadsheetDownload(string $filename, array $config): void
{
    if (ob_get_length()) {
        ob_end_clean();
    }
    $cleanName = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?: 'MMWGH_Export.xls';
    if (!str_ends_with(strtolower($cleanName), '.xls')) {
        $cleanName = preg_replace('/\.csv$/i', '', $cleanName) . '.xls';
    }
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $cleanName . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo buildSpreadsheetMlXml($config);
    exit;
}
