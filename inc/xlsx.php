<?php
/**
 * Penulis .xlsx minimal tanpa library (butuh ekstensi zip).
 * $sheets = ['Nama sheet' => [[sel, sel, ...], ...]]. Baris pertama = judul kolom (tebal).
 * Angka (int/float) tetap angka dengan pemisah ribuan; teks apa adanya; null = sel kosong.
 * Baris dengan kunci '_tebal' => true ditulis tebal (mis. baris total).
 */
function xlsx_unduh(string $namaFile, array $sheets): void {
    $x = fn($s) => htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $kolom = function (int $i): string {   // 0 -> A, 26 -> AA
        for ($s = '', $i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s;
        return $s;
    };
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $ns = 'http://schemas.openxmlformats.org';

    $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::OVERWRITE);
    $wbSheets = $wbRels = $ctSheets = '';
    $n = 0;
    foreach ($sheets as $nama => $rows) {
        $n++;
        $lebar = [];
        $data = '';
        foreach (array_values($rows) as $ri => $r) {
            $tebal = $ri === 0 || !empty($r['_tebal']);
            unset($r['_tebal']);
            $data .= '<row r="' . ($ri + 1) . '">';
            foreach (array_values($r) as $c => $v) {
                $lebar[$c] = max($lebar[$c] ?? 8, min(50, mb_strlen((string)$v) + 2));
                if ($v === null || $v === '') continue;
                $ref = $kolom($c) . ($ri + 1);
                if (is_int($v) || is_float($v)) $data .= "<c r=\"$ref\" s=\"" . ($tebal ? 3 : 2) . "\"><v>$v</v></c>";
                else $data .= "<c r=\"$ref\" s=\"" . ($tebal ? 1 : 0) . '" t="inlineStr"><is><t xml:space="preserve">' . $x($v) . '</t></is></c>';
            }
            $data .= '</row>';
        }
        $cols = '';
        foreach ($lebar as $c => $w) $cols .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . "\" width=\"$w\" customWidth=\"1\"/>";
        $zip->addFromString("xl/worksheets/sheet$n.xml", "$xml<worksheet xmlns=\"$ns/spreadsheetml/2006/main\">"
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . ($cols ? "<cols>$cols</cols>" : '') . "<sheetData>$data</sheetData></worksheet>");
        $judul = mb_substr(preg_replace('#[\[\]:*?/\\\\]#', '', (string)$nama), 0, 31);
        $wbSheets .= '<sheet name="' . $x($judul) . "\" sheetId=\"$n\" r:id=\"rId$n\"/>";
        $wbRels .= "<Relationship Id=\"rId$n\" Type=\"$ns/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet$n.xml\"/>";
        $ctSheets .= "<Override PartName=\"/xl/worksheets/sheet$n.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
    }
    $rStyle = $n + 1;
    $zip->addFromString('[Content_Types].xml', "$xml<Types xmlns=\"$ns/package/2006/content-types\">"
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . "$ctSheets</Types>");
    $zip->addFromString('_rels/.rels', "$xml<Relationships xmlns=\"$ns/package/2006/relationships\">"
        . "<Relationship Id=\"rId1\" Type=\"$ns/officeDocument/2006/relationships/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>");
    $zip->addFromString('xl/workbook.xml', "$xml<workbook xmlns=\"$ns/spreadsheetml/2006/main\" xmlns:r=\"$ns/officeDocument/2006/relationships\"><sheets>$wbSheets</sheets></workbook>");
    $zip->addFromString('xl/_rels/workbook.xml.rels', "$xml<Relationships xmlns=\"$ns/package/2006/relationships\">$wbRels"
        . "<Relationship Id=\"rId$rStyle\" Type=\"$ns/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/></Relationships>");
    // Gaya: 0 teks, 1 teks tebal, 2 angka #,##0, 3 angka tebal
    $zip->addFromString('xl/styles.xml', "$xml<styleSheet xmlns=\"$ns/spreadsheetml/2006/main\">"
        . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
        . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="4">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        . '<xf numFmtId="3" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyNumberFormat="1"/>'
        . '</cellXfs></styleSheet>');
    $zip->close();

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $namaFile . '"');
    header('Content-Length: ' . filesize($tmp));
    header('Cache-Control: no-store');
    readfile($tmp);
    unlink($tmp);
    exit;
}
