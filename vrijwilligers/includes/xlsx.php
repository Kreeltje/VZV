<?php
// Een eenvoudig Excel-bestand (.xlsx) maken zonder extra bibliotheek.
// Tekst blijft tekst (dus "0612345678" houdt zijn 0), getallen worden getallen
// en ['datum' => 'JJJJ-MM-DD'] wordt een echte datum (sorteerbaar in Excel).
// De kopregel is vet, blijft staan bij scrollen en heeft filterknopjes.

function xlsxKolomLetter(int $nummer): string
{
    $letters = '';
    for ($n = $nummer + 1; $n > 0; $n = intdiv($n - 1, 26)) {
        $letters = chr(65 + ($n - 1) % 26) . $letters;
    }
    return $letters;
}

function xlsxTekst(string $tekst): string
{
    // Tekens die niet in XML mogen eruit, de rest veilig maken
    $tekst = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $tekst) ?? '';
    return htmlspecialchars($tekst, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function xlsxCel(string $ref, $waarde, int $stijl = 0): string
{
    $s = $stijl ? " s=\"$stijl\"" : '';
    if (is_array($waarde) && isset($waarde['datum'])) {
        $datum = DateTime::createFromFormat('!Y-m-d', $waarde['datum']);
        if (!$datum) return '';
        $serieel = (int) (new DateTime('1899-12-30'))->diff($datum)->days; // Excel telt dagen vanaf 30-12-1899
        return "<c r=\"$ref\" s=\"2\"><v>$serieel</v></c>";
    }
    if (is_int($waarde) || is_float($waarde)) {
        return "<c r=\"$ref\"$s><v>$waarde</v></c>";
    }
    $waarde = (string) $waarde;
    if ($waarde === '') return '';
    return "<c r=\"$ref\" t=\"inlineStr\"$s><is><t xml:space=\"preserve\">" . xlsxTekst($waarde) . '</t></is></c>';
}

/** Stuurt het bestand naar de browser en stopt. $rijen: lijst van lijsten met celwaarden. */
function stuurXlsx(string $bestandsnaam, string $bladnaam, array $kop, array $rijen): void
{
    $aantalKolommen = count($kop);
    $laatste = xlsxKolomLetter($aantalKolommen - 1) . (count($rijen) + 1);

    // Kolombreedte ongeveer naar de langste waarde
    $breedtes = array_map(fn($k) => mb_strlen($k) + 4, $kop);
    foreach ($rijen as $rij) {
        foreach (array_values($rij) as $i => $w) {
            $lengte = is_array($w) ? 11 : mb_strlen((string) $w);
            $breedtes[$i] = min(60, max($breedtes[$i] ?? 8, $lengte + 2));
        }
    }
    $cols = '';
    foreach ($breedtes as $i => $b) {
        $n = $i + 1;
        $cols .= "<col min=\"$n\" max=\"$n\" width=\"$b\" customWidth=\"1\"/>";
    }

    $data = '<row r="1">';
    foreach ($kop as $i => $k) $data .= xlsxCel(xlsxKolomLetter($i) . '1', $k, 1);
    $data .= '</row>';
    foreach ($rijen as $r => $rij) {
        $nr = $r + 2;
        $data .= "<row r=\"$nr\">";
        foreach (array_values($rij) as $i => $w) $data .= xlsxCel(xlsxKolomLetter($i) . $nr, $w);
        $data .= '</row>';
    }

    $blad = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . "<cols>$cols</cols><sheetData>$data</sheetData>"
        . "<autoFilter ref=\"A1:$laatste\"/>"
        . '</worksheet>';

    $bladnaam = xlsxTekst(mb_substr(preg_replace('/[\[\]\*\?\/\\\\:]/', '', $bladnaam), 0, 31));
    $bestanden = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . "<sheets><sheet name=\"$bladnaam\" sheetId=\"1\" r:id=\"rId1\"/></sheets>"
            . "<definedNames><definedName name=\"_xlnm._FilterDatabase\" localSheetId=\"0\" hidden=\"1\">'$bladnaam'!\$A\$1:\$" . preg_replace('/(\d+)$/', '\$$1', $laatste) . '</definedName></definedNames>'
            . '</workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>',
        // Stijl 1 = vet (kopregel), stijl 2 = datum dd-mm-jjjj
        'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="164" formatCode="dd\-mm\-yyyy"/></numFmts>'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="3">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>',
        'xl/worksheets/sheet1.xml' => $blad,
    ];

    $tijdelijk = tempnam(sys_get_temp_dir(), 'xlsx');
    $zip = new ZipArchive();
    $zip->open($tijdelijk, ZipArchive::OVERWRITE);
    foreach ($bestanden as $naam => $inhoud) $zip->addFromString($naam, $inhoud);
    $zip->close();

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $bestandsnaam . '"');
    header('Content-Length: ' . filesize($tijdelijk));
    header('Cache-Control: no-store');
    readfile($tijdelijk);
    unlink($tijdelijk);
    exit;
}
