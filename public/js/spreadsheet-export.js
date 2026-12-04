/**
 * public/js/spreadsheet-export.js
 * Shared client-side Excel SpreadsheetML (.xls) exporter for MMWGH LINGKOD.
 * Produces bold emerald category headers, proper per-column alignment, auto-fitted column widths,
 * frozen header rows, and explicit String cell typing (prevents phone scientific notation).
 */
(function (global) {
  function xmlEscape(val) {
    return String(val == null ? '' : val)
      .replace(/[\x00-\x08\x0B\x0C\x0E-\x1F]/g, '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&apos;');
  }

  function normAlign(a) {
    const s = String(a || 'Left').toLowerCase();
    if (s === 'center') return 'Center';
    if (s === 'right') return 'Right';
    return 'Left';
  }

  function buildXml(opts) {
    const hospital = opts.hospital || 'MARIVELES MENTAL WELLNESS AND GENERAL HOSPITAL';
    const title = opts.title || 'EXPORTED RECORDS';
    const metaLines = (opts.metaLines || []).filter(l => String(l || '').trim() !== '');
    const columns = opts.columns || [];
    const rows = opts.rows || [];
    const emptyMessage = opts.emptyMessage || 'No records found.';
    const colCount = Math.max(1, columns.length);
    const mergeAcross = colCount - 1;
    const sheetName = String(opts.sheetName || title)
      .replace(/[\[\]\:\*\?\/\\]/g, '')
      .trim()
      .slice(0, 31) || 'Records';

    const colWidths = columns.map((col, ci) => {
      let maxLen = String(col.label || '').length;
      for (const row of rows) {
        const val = String(row[ci] == null ? '' : row[ci]).trim();
        for (const seg of val.split('\n')) {
          if (seg.length > maxLen) maxLen = seg.length;
        }
      }
      const minW = col.minWidth || 88;
      const maxW = col.maxWidth || 240;
      return Math.min(maxW, Math.max(minW, Math.round(maxLen * 6.8 + 26)));
    });

    const out = [
      '<?xml version="1.0" encoding="UTF-8"?>',
      '<?mso-application progid="Excel.Sheet"?>',
      '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"',
      ' xmlns:o="urn:schemas-microsoft-com:office:office"',
      ' xmlns:x="urn:schemas-microsoft-com:office:excel"',
      ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">',
      ' <Styles>',
      '  <Style ss:ID="Default" ss:Name="Normal">',
      '   <Alignment ss:Vertical="Center"/>',
      '   <Font ss:FontName="Calibri" ss:Size="10" ss:Color="#0F172A"/>',
      '  </Style>',
      '  <Style ss:ID="HospitalBanner">',
      '   <Alignment ss:Horizontal="Left" ss:Vertical="Center"/>',
      '   <Font ss:FontName="Calibri" ss:Size="13" ss:Bold="1" ss:Color="#166534"/>',
      '   <Interior ss:Color="#F0FDF4" ss:Pattern="Solid"/>',
      '   <Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#166534"/></Borders>',
      '  </Style>',
      '  <Style ss:ID="ReportTitle">',
      '   <Alignment ss:Horizontal="Left" ss:Vertical="Center"/>',
      '   <Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1" ss:Color="#0F172A"/>',
      '  </Style>',
      '  <Style ss:ID="MetaLine">',
      '   <Alignment ss:Horizontal="Left" ss:Vertical="Center"/>',
      '   <Font ss:FontName="Calibri" ss:Size="9.5" ss:Color="#475569"/>',
      '  </Style>'
    ];

    for (const al of ['Left', 'Center', 'Right']) {
      out.push(
        `  <Style ss:ID="Hdr${al}">`,
        `   <Alignment ss:Horizontal="${al}" ss:Vertical="Center" ss:WrapText="1"/>`,
        '   <Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#FFFFFF"/>',
        '   <Interior ss:Color="#166534" ss:Pattern="Solid"/>',
        '   <Borders>',
        '    <Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#14532D"/>',
        '    <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#14532D"/>',
        '    <Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#15803D"/>',
        '    <Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#15803D"/>',
        '   </Borders>',
        '  </Style>'
      );
      for (const [parity, bg] of [['Even', '#FFFFFF'], ['Odd', '#F8FAFC']]) {
        out.push(
          `  <Style ss:ID="Cell${al}${parity}">`,
          `   <Alignment ss:Horizontal="${al}" ss:Vertical="Center" ss:WrapText="1"/>`,
          '   <Font ss:FontName="Calibri" ss:Size="10" ss:Color="#0F172A"/>',
          `   <Interior ss:Color="${bg}" ss:Pattern="Solid"/>`,
          '   <Borders>',
          '    <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>',
          '    <Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>',
          '    <Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/>',
          '   </Borders>',
          '  </Style>'
        );
      }
    }

    out.push(
      ' </Styles>',
      ` <Worksheet ss:Name="${xmlEscape(sheetName)}">`,
      `  <Table ss:ExpandedColumnCount="${colCount}">`
    );

    for (const w of colWidths) {
      out.push(`   <Column ss:AutoFitWidth="0" ss:Width="${w}"/>`);
    }

    out.push(`   <Row ss:Height="28"><Cell ss:MergeAcross="${mergeAcross}" ss:StyleID="HospitalBanner"><Data ss:Type="String">${xmlEscape(hospital)}</Data></Cell></Row>`);
    out.push(`   <Row ss:Height="22"><Cell ss:MergeAcross="${mergeAcross}" ss:StyleID="ReportTitle"><Data ss:Type="String">${xmlEscape(title)}</Data></Cell></Row>`);
    for (const line of metaLines) {
      out.push(`   <Row ss:Height="18"><Cell ss:MergeAcross="${mergeAcross}" ss:StyleID="MetaLine"><Data ss:Type="String">${xmlEscape(line)}</Data></Cell></Row>`);
    }
    out.push('   <Row ss:Height="8"/>');

    out.push('   <Row ss:Height="26">');
    for (const col of columns) {
      const al = normAlign(col.align);
      out.push(`    <Cell ss:StyleID="Hdr${al}"><Data ss:Type="String">${xmlEscape(col.label || '')}</Data></Cell>`);
    }
    out.push('   </Row>');

    if (!rows.length) {
      out.push(`   <Row ss:Height="24"><Cell ss:MergeAcross="${mergeAcross}" ss:StyleID="CellCenterEven"><Data ss:Type="String">${xmlEscape(emptyMessage)}</Data></Cell></Row>`);
    } else {
      rows.forEach((row, idx) => {
        const parity = idx % 2 === 1 ? 'Odd' : 'Even';
        let maxLines = 1;
        columns.forEach((col, ci) => {
          const valStr = String(row[ci] == null ? '' : row[ci]);
          const charsPerLine = Math.max(12, Math.floor((colWidths[ci] - 14) / 6.0));
          let lines = 0;
          for (const seg of valStr.split('\n')) {
            lines += Math.max(1, Math.ceil(Math.max(1, seg.length) / charsPerLine));
          }
          if (lines > maxLines) maxLines = lines;
        });
        const rowHeight = Math.min(140, Math.max(22, maxLines * 15 + 8));
        out.push(`   <Row ss:Height="${rowHeight}">`);
        columns.forEach((col, ci) => {
          const al = normAlign(col.align);
          const raw = row[ci] == null ? '' : row[ci];
          const isNum = col.type === 'Number' && raw !== '' && !isNaN(Number(raw));
          const type = isNum ? 'Number' : 'String';
          out.push(`    <Cell ss:StyleID="Cell${al}${parity}"><Data ss:Type="${type}">${xmlEscape(raw)}</Data></Cell>`);
        });
        out.push('   </Row>');
      });
    }

    const freezeRow = 4 + metaLines.length;
    out.push(
      '  </Table>',
      '  <WorksheetOptions xmlns="urn:schemas-microsoft-com:office:excel">',
      '   <FreezePanes/>',
      '   <FrozenNoSplit/>',
      `   <SplitHorizontal>${freezeRow}</SplitHorizontal>`,
      `   <TopRowBottomPane>${freezeRow}</TopRowBottomPane>`,
      '   <ActivePane>2</ActivePane>',
      '  </WorksheetOptions>',
      ' </Worksheet>',
      '</Workbook>'
    );

    return out.join('\n') + '\n';
  }

  function download(filename, opts) {
    const cleanName = String(filename || 'MMWGH_Export.xls').replace(/\.csv$/i, '') .replace(/\.xls$/i, '') + '.xls';
    const xml = buildXml(opts);
    const blob = new Blob([xml], { type: 'application/vnd.ms-excel;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = cleanName;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  }

  global.MMWGHSpreadsheetExport = { buildXml, download };
})(typeof window !== 'undefined' ? window : globalThis);
