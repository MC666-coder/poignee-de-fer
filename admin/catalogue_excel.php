<?php
// Fichier Excel « Montres par fournisseur » : fabriqué à neuf à chaque téléchargement, à partir de la base.
// Il est donc toujours à jour (montres, fournisseurs, pastilles, prix, stock). Réservé à l'admin.
// 3 onglets : Résumé (chiffres clés), Montres (liste filtrable), Fournisseurs.
require __DIR__ . '/_base.php';
exiger_admin();

if (!class_exists('ZipArchive')) { http_response_code(500); exit("L'extension PHP « zip » est nécessaire pour créer le fichier Excel."); }

$fourn = fournisseurs();
$parId = array_column($fourn, null, 'id');
$rows = db()->query('SELECT * FROM produits ORDER BY actif DESC, fournisseur_id IS NULL, fournisseur_id, cat, ref')->fetchAll();
$maj = 'Mis à jour le ' . date('d/m/Y') . ' à ' . date('H\hi');
const FORMULE = 'Prix de vente = achat × 2 + achat × 0,16 + 3 €  ·  Prix site = prix de vente × 655,957, arrondi au millier de FCFA';

// ---------- petites aides pour écrire le XML d'Excel ----------
function x(string $s): string { return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8'); }
function col(int $i): string { $s = ''; for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s; return $s; }
// Une cellule : texte, nombre ou vide, avec un style (numéro dans styles.xml)
function cell(int $c, int $r, $v, int $st = 0): string {
    $ref = col($c) . $r;
    if ($v === null || $v === '') return "<c r=\"$ref\" s=\"$st\"/>";
    if (is_int($v) || is_float($v)) return "<c r=\"$ref\" s=\"$st\"><v>$v</v></c>";
    return "<c r=\"$ref\" s=\"$st\" t=\"inlineStr\"><is><t xml:space=\"preserve\">" . x((string)$v) . "</t></is></c>";
}
// Un lien cliquable (formule LIEN_HYPERTEXTE) ; vide si pas d'adresse
function lien(int $c, int $r, ?string $url, int $st): string {
    if (!$url) return cell($c, $r, 'non renseigné', S_TXT);
    $u = x(str_replace('"', '', $url));
    return '<c r="' . col($c) . $r . "\" s=\"$st\" t=\"str\"><f>HYPERLINK(&quot;$u&quot;,&quot;$u&quot;)</f><v>$u</v></c>";
}
// $lignes : n° de ligne => cellules ; $hauteurs : n° de ligne => hauteur ; $fige : lignes figées en haut
function feuille(array $lignes, array $largeurs, int $fige = 0, string $filtre = '', array $fusions = [], array $hauteurs = []): string {
    $cols = ''; foreach ($largeurs as $i => $w) $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
    ksort($lignes);
    $data = ''; foreach ($lignes as $n => $cells) $data .= "<row r=\"$n\"" . (isset($hauteurs[$n]) ? " ht=\"{$hauteurs[$n]}\" customHeight=\"1\"" : '') . '>' . implode('', $cells) . '</row>';
    $vue = $fige ? '<pane ySplit="' . $fige . '" topLeftCell="A' . ($fige + 1) . '" activePane="bottomLeft" state="frozen"/>' : '';
    $merge = $fusions ? '<mergeCells count="' . count($fusions) . '">' . implode('', array_map(fn($f) => "<mergeCell ref=\"$f\"/>", $fusions)) . '</mergeCells>' : '';
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . "<sheetViews><sheetView workbookViewId=\"0\" showGridLines=\"0\">$vue</sheetView></sheetViews>"
        . "<cols>$cols</cols><sheetData>$data</sheetData>"
        . ($filtre ? "<autoFilter ref=\"$filtre\"/>" : '') . $merge . '</worksheet>';
}

// ---------- styles ----------
const S_TXT = 15, S_TETE = 1, S_EUR = 2, S_FCFA = 3, S_ENT = 4, S_TOT = 5, S_TOT_EUR = 6, S_TOT_FCFA = 7, S_EPUISE = 8,
      S_TITRE = 9, S_SOUS = 10, S_KPI_LBL = 11, S_KPI = 12, S_KPI_EUR = 13, S_KPI_FCFA = 14, S_SECTION = 16, S_TOT_ENT = 17, S_LIEN = 18;
$fills = '<fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
       . '<fill><patternFill patternType="solid"><fgColor rgb="FF1A2240"/></patternFill></fill>'      // 2 : en-tête bleu nuit
       . '<fill><patternFill patternType="solid"><fgColor rgb="FFF3EDE4"/></patternFill></fill>'      // 3 : total
       . '<fill><patternFill patternType="solid"><fgColor rgb="FFFCEBEB"/></patternFill></fill>'      // 4 : épuisée
       . '<fill><patternFill patternType="solid"><fgColor rgb="FFF1F3F8"/></patternFill></fill>';     // 5 : chiffres clés
$b = 'borderId="1" applyBorder="1"';
$xfs = '<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>'                                                      // 0
     . "<xf numFmtId=\"0\" fontId=\"1\" fillId=\"2\" $b applyFont=\"1\" applyFill=\"1\"><alignment vertical=\"center\" wrapText=\"1\"/></xf>" // 1 en-tête
     . "<xf numFmtId=\"164\" fontId=\"0\" fillId=\"0\" $b applyNumberFormat=\"1\"/>"                                 // 2 €
     . "<xf numFmtId=\"165\" fontId=\"0\" fillId=\"0\" $b applyNumberFormat=\"1\"/>"                                 // 3 FCFA
     . "<xf numFmtId=\"3\" fontId=\"0\" fillId=\"0\" $b applyNumberFormat=\"1\"/>"                                   // 4 entier
     . "<xf numFmtId=\"0\" fontId=\"2\" fillId=\"3\" $b applyFont=\"1\" applyFill=\"1\"/>"                           // 5 total
     . "<xf numFmtId=\"164\" fontId=\"2\" fillId=\"3\" $b applyNumberFormat=\"1\" applyFont=\"1\" applyFill=\"1\"/>"  // 6 total €
     . "<xf numFmtId=\"165\" fontId=\"2\" fillId=\"3\" $b applyNumberFormat=\"1\" applyFont=\"1\" applyFill=\"1\"/>"  // 7 total FCFA
     . "<xf numFmtId=\"3\" fontId=\"3\" fillId=\"4\" $b applyNumberFormat=\"1\" applyFont=\"1\" applyFill=\"1\"/>"    // 8 épuisée
     . '<xf numFmtId="0" fontId="4" fillId="0" borderId="0" applyFont="1"><alignment vertical="center"/></xf>'       // 9 titre
     . '<xf numFmtId="0" fontId="5" fillId="0" borderId="0" applyFont="1"/>'                                         // 10 sous-titre
     . '<xf numFmtId="0" fontId="5" fillId="5" borderId="0" applyFont="1" applyFill="1"><alignment vertical="bottom" wrapText="1"/></xf>' // 11 libellé chiffre clé
     . '<xf numFmtId="3" fontId="6" fillId="5" borderId="0" applyNumberFormat="1" applyFont="1" applyFill="1"><alignment horizontal="left"/></xf>'   // 12
     . '<xf numFmtId="166" fontId="6" fillId="5" borderId="0" applyNumberFormat="1" applyFont="1" applyFill="1"><alignment horizontal="left"/></xf>' // 13
     . '<xf numFmtId="165" fontId="6" fillId="5" borderId="0" applyNumberFormat="1" applyFont="1" applyFill="1"><alignment horizontal="left"/></xf>' // 14
     . "<xf numFmtId=\"0\" fontId=\"0\" fillId=\"0\" $b/>"                                                          // 15 texte encadré
     . '<xf numFmtId="0" fontId="7" fillId="0" borderId="0" applyFont="1"/>'                                         // 16 section
     . "<xf numFmtId=\"3\" fontId=\"2\" fillId=\"3\" $b applyNumberFormat=\"1\" applyFont=\"1\" applyFill=\"1\"/>"    // 17 total entier
     . "<xf numFmtId=\"0\" fontId=\"8\" fillId=\"0\" $b applyFont=\"1\"/>";                                  // 18 lien
$nbXf = 19; $stylePastille = [];
foreach ($fourn as $i => $f) {
    $fills .= '<fill><patternFill patternType="solid"><fgColor rgb="FF' . substr($f['couleur'], 1) . '"/></patternFill></fill>';
    $xfs .= '<xf numFmtId="0" fontId="0" fillId="' . (6 + $i) . "\" $b applyFill=\"1\"/>";
    $stylePastille[$f['id']] = $nbXf++;
}
$pastille = fn(?array $f) => $f ? $stylePastille[$f['id']] : S_TXT;
$styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
    . '<numFmts count="3"><numFmt numFmtId="164" formatCode="#,##0.00\ &quot;€&quot;"/><numFmt numFmtId="165" formatCode="#,##0\ &quot;FCFA&quot;"/><numFmt numFmtId="166" formatCode="#,##0\ &quot;€&quot;"/></numFmts>'
    . '<fonts count="9"><font><sz val="11"/><name val="Calibri"/></font>'
    . '<font><b/><sz val="11"/><color rgb="FFF0C9A4"/><name val="Calibri"/></font>'
    . '<font><b/><sz val="11"/><name val="Calibri"/></font>'
    . '<font><b/><sz val="11"/><color rgb="FFA32D2D"/><name val="Calibri"/></font>'
    . '<font><b/><sz val="16"/><color rgb="FF1A2240"/><name val="Calibri"/></font>'
    . '<font><i/><sz val="10"/><color rgb="FF666666"/><name val="Calibri"/></font>'
    . '<font><b/><sz val="18"/><color rgb="FF1A2240"/><name val="Calibri"/></font>'
    . '<font><b/><sz val="12"/><color rgb="FF1A2240"/><name val="Calibri"/></font>'
    . '<font><u/><sz val="11"/><color rgb="FF185FA5"/><name val="Calibri"/></font></fonts>'
    . '<fills count="' . (6 + count($fourn)) . "\">$fills</fills>"
    . '<borders count="2"><border/><border><left style="thin"><color rgb="FFD9D9D9"/></left><right style="thin"><color rgb="FFD9D9D9"/></right><top style="thin"><color rgb="FFD9D9D9"/></top><bottom style="thin"><color rgb="FFD9D9D9"/></bottom></border></borders>'
    . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
    . "<cellXfs count=\"$nbXf\">$xfs</cellXfs>"
    . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';

// ---------- chiffres par fournisseur (montres en ligne seulement) ----------
$stats = [];   // id fournisseur (0 = non indiqué) => chiffres
$tot = ['montres' => 0, 'pieces' => 0, 'epuisees' => 0, 'achat' => 0.0, 'marge' => 0.0, 'fcfa' => 0];
foreach ($rows as $p) {
    if (!$p['actif']) continue;
    $id = (int)$p['fournisseur_id'];
    $s = &$stats[$id];
    $s ??= ['montres' => 0, 'pieces' => 0, 'epuisees' => 0, 'achat' => 0.0, 'marge' => 0.0, 'fcfa' => 0];
    $stock = max(0, (int)$p['stock']);
    $a = $p['prix_achat'] !== null ? (float)$p['prix_achat'] : 0.0;
    $d = ['montres' => 1, 'pieces' => $stock, 'epuisees' => $stock ? 0 : 1, 'achat' => $stock * $a, 'marge' => $stock * marge_achat($a), 'fcfa' => $stock * (int)$p['prix']];
    foreach ($d as $k => $v) { $s[$k] += $v; $tot[$k] += $v; }
    unset($s);
}

// ---------- onglet « Résumé » ----------
$R = [];
$R[1] = [cell(0, 1, 'Poignée de Fer · Montres par fournisseur', S_TITRE)];
$R[2] = [cell(0, 2, $maj . ' (fichier fabriqué depuis l\'admin, toujours à jour au moment du téléchargement)', S_SOUS)];
$kpi = [['Montres en ligne', $tot['montres'], S_KPI], ['Pièces en stock', $tot['pieces'], S_KPI], ['Épuisées', $tot['epuisees'], S_KPI],
        ["Prix d'achat du stock", round($tot['achat']), S_KPI_EUR], ['Marge prévue sur le stock', round($tot['marge']), S_KPI_EUR], ['Valeur du stock au prix du site', $tot['fcfa'], S_KPI_FCFA]];
$R[4] = []; $R[5] = [];
foreach ($kpi as $i => [$l, $v, $st]) { $R[4][] = cell($i + 1, 4, $l, S_KPI_LBL); $R[5][] = cell($i + 1, 5, $v, $st); }
$R[7] = [cell(0, 7, 'Par fournisseur', S_SECTION)];
$tete = ['●', 'Fournisseur', 'Montres en ligne', 'Pièces en stock', 'Épuisées', "Prix d'achat du stock (€)", 'Marge prévue (€)', 'Valeur au prix du site (FCFA)', 'Site du fournisseur'];
$R[8] = array_map(fn($i) => cell($i, 8, $tete[$i], S_TETE), array_keys($tete));
$r = 9;
$lignesF = array_map(fn($f) => [$f, $stats[$f['id']] ?? null], $fourn);
if (isset($stats[0])) $lignesF[] = [null, $stats[0]];
foreach ($lignesF as [$f, $s]) {
    $s ??= ['montres' => 0, 'pieces' => 0, 'epuisees' => 0, 'achat' => 0, 'marge' => 0, 'fcfa' => 0];
    $R[$r] = [cell(0, $r, '', $pastille($f)), cell(1, $r, $f['nom'] ?? 'Fournisseur non indiqué', S_TXT), cell(2, $r, $s['montres'], S_ENT), cell(3, $r, $s['pieces'], S_ENT),
              cell(4, $r, $s['epuisees'], $s['epuisees'] ? S_EPUISE : S_ENT), cell(5, $r, round($s['achat'], 2), S_EUR), cell(6, $r, round($s['marge'], 2), S_EUR), cell(7, $r, $s['fcfa'], S_FCFA), $f ? lien(8, $r, $f['site'], S_LIEN) : cell(8, $r, '', S_TXT)];
    $r++;
}
$R[$r] = [cell(0, $r, '', S_TOT), cell(1, $r, 'Total', S_TOT), cell(2, $r, $tot['montres'], S_TOT_ENT), cell(3, $r, $tot['pieces'], S_TOT_ENT), cell(4, $r, $tot['epuisees'], S_TOT_ENT),
          cell(5, $r, round($tot['achat'], 2), S_TOT_EUR), cell(6, $r, round($tot['marge'], 2), S_TOT_EUR), cell(7, $r, $tot['fcfa'], S_TOT_FCFA), cell(8, $r, '', S_TOT)];
$resume = feuille($R, [4, 24, 16, 16, 14, 22, 30, 28, 40], 0, '', ['A1:I1', 'A2:I2'], [1 => 28, 4 => 30, 5 => 30]);

// ---------- onglet « Montres » ----------
$tete = ['●', 'Fournisseur', 'Réf', 'Code modèle', 'Montre', 'Catégorie', "Prix d'achat (€)", 'Frais (€)', 'Marge (€)', 'Prix de vente (€)', 'Prix site (FCFA)', 'Stock', 'Statut'];
$L = [1 => [cell(0, 1, 'Montres par fournisseur', S_TITRE)], 2 => [cell(0, 2, $maj . '  ·  ' . FORMULE, S_SOUS)]];
$L[4] = array_map(fn($i) => cell($i, 4, $tete[$i], S_TETE), array_keys($tete));
$r = 5;
foreach ($rows as $p) {
    $f = $parId[(int)$p['fournisseur_id']] ?? null;
    $a = $p['prix_achat'] !== null ? (float)$p['prix_achat'] : null;
    $stock = (int)$p['stock'];
    $L[$r] = [
        cell(0, $r, '', $pastille($f)),
        cell(1, $r, $f['nom'] ?? 'Non indiqué', S_TXT), cell(2, $r, $p['ref'], S_TXT), cell(3, $r, $p['modele'] ?? '', S_TXT), cell(4, $r, $p['nom'], S_TXT),
        cell(5, $r, CATEGORIES[$p['cat']] ?? $p['cat'], S_TXT),
        cell(6, $r, $a, S_EUR), cell(7, $r, $a !== null ? frais_achat($a) : null, S_EUR), cell(8, $r, $a !== null ? marge_achat($a) : null, S_EUR),
        cell(9, $r, $a !== null ? vente_euros($a) : null, S_EUR), cell(10, $r, (int)$p['prix'], S_FCFA),
        cell(11, $r, $stock, $stock <= 0 ? S_EPUISE : S_ENT), cell(12, $r, !$p['actif'] ? 'Retirée' : ($stock <= 0 ? 'Épuisée' : 'En ligne'), S_TXT),
    ];
    $r++;
}
$fin = $r - 1; $r++;
$L[$r] = [cell(0, $r, '', S_TOT), cell(1, $r, 'Stock en ligne', S_TOT), cell(2, $r, '', S_TOT), cell(3, $r, '', S_TOT), cell(4, $r, 'Prix d\'achat, marge prévue et prix site × pièces en stock', S_TOT), cell(5, $r, '', S_TOT),
          cell(6, $r, round($tot['achat'], 2), S_TOT_EUR), cell(7, $r, '', S_TOT), cell(8, $r, round($tot['marge'], 2), S_TOT_EUR), cell(9, $r, '', S_TOT),
          cell(10, $r, $tot['fcfa'], S_TOT_FCFA), cell(11, $r, $tot['pieces'], S_TOT_ENT), cell(12, $r, '', S_TOT)];
$montres = feuille($L, [4, 16, 11, 20, 52, 16, 15, 11, 11, 16, 16, 8, 10], 4, "A4:M$fin", ['A1:M1', 'A2:M2'], [1 => 26, 4 => 30]);

// ---------- onglet « Fournisseurs » ----------
$tete = ['●', 'Fournisseur', 'Couleur de la pastille', 'Montres en ligne', 'Ajouté le', 'Site du fournisseur'];
$F = [1 => array_map(fn($i) => cell($i, 1, $tete[$i], S_TETE), array_keys($tete))];
$cree = db()->query('SELECT id, cree_le FROM fournisseurs')->fetchAll(PDO::FETCH_KEY_PAIR);
$r = 2;
foreach ($fourn as $f) {
    $F[$r] = [cell(0, $r, '', $stylePastille[$f['id']]), cell(1, $r, $f['nom'], S_TXT), cell(2, $r, $f['couleur'], S_TXT), cell(3, $r, $f['montres'], S_ENT),
              cell(4, $r, date('d/m/Y', strtotime((string)$cree[$f['id']])), S_TXT), lien(5, $r, $f['site'], S_LIEN)];
    $r++;
}
$fournisseurs = feuille($F, [4, 22, 22, 16, 12, 40], 1, '', [], [1 => 24]);

// ---------- assemblage du fichier .xlsx (un zip de fichiers XML) ----------
$onglets = ['Résumé' => $resume, 'Montres' => $montres, 'Fournisseurs' => $fournisseurs];
$ct = $wb = $rel = '';
$i = 0;
foreach ($onglets as $nom => $xml) {
    $i++;
    $ct .= "<Override PartName=\"/xl/worksheets/sheet$i.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
    $wb .= '<sheet name="' . x($nom) . "\" sheetId=\"$i\" r:id=\"rId$i\"/>";
    $rel .= "<Relationship Id=\"rId$i\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet$i.xml\"/>";
}
$tmp = tempnam(sys_get_temp_dir(), 'xlsx');
$z = new ZipArchive();
$z->open($tmp, ZipArchive::OVERWRITE);
$z->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
    . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
    . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' . $ct
    . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
$z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
$z->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
    . "<sheets>$wb</sheets>"
    . '<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="1" hidden="1">Montres!$A$4:$L$' . $fin . '</definedName></definedNames></workbook>');
$z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . $rel . '<Relationship Id="rId9" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
$z->addFromString('xl/styles.xml', $styles);
$i = 0;
foreach ($onglets as $xml) $z->addFromString('xl/worksheets/sheet' . ++$i . '.xml', $xml);
$z->close();

journaliser(admin_moi()['identifiant'], 'catalogue', 'excel', '', 'a téléchargé le fichier Excel des fournisseurs');
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="Montres_par_fournisseur_' . date('Y-m-d') . '.xlsx"');
header('Content-Length: ' . filesize($tmp));
header('Cache-Control: no-store');
readfile($tmp);
unlink($tmp);
