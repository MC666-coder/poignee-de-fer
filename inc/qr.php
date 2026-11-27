<?php
// ============================================================
//  QR CODE en PHP pur (aucun service externe : la clé secrète de la double
//  authentification ne quitte jamais le site). Mode octet, correction « M », versions 1 à 10.
//  Méthode de la norme ISO/IEC 18004 (même algorithme que la bibliothèque de Project Nayuki).
// ============================================================

// [codewords d'erreur par bloc, nb blocs groupe 1, données/bloc g1, nb blocs groupe 2, données/bloc g2]
const QR_BLOCS_M = [
    1 => [10, 1, 16, 0, 0], 2 => [16, 1, 28, 0, 0], 3 => [26, 1, 44, 0, 0], 4 => [18, 2, 32, 0, 0], 5 => [24, 2, 43, 0, 0],
    6 => [16, 4, 27, 0, 0], 7 => [18, 4, 31, 0, 0], 8 => [22, 2, 38, 2, 39], 9 => [22, 3, 36, 2, 37], 10 => [26, 4, 43, 1, 44],
];
const QR_ALIGN = [1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50]];

function qr_gf_mul(int $x, int $y): int {
    $z = 0;
    for ($i = 7; $i >= 0; $i--) { $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF; $z ^= (($y >> $i) & 1) * $x; }
    return $z;
}
function qr_rs_diviseur(int $degre): array {
    $r = array_fill(0, $degre, 0); $r[$degre - 1] = 1; $racine = 1;
    for ($i = 0; $i < $degre; $i++) {
        for ($j = 0; $j < $degre; $j++) { $r[$j] = qr_gf_mul($r[$j], $racine); if ($j + 1 < $degre) $r[$j] ^= $r[$j + 1]; }
        $racine = qr_gf_mul($racine, 0x02);
    }
    return $r;
}
function qr_rs_reste(array $data, array $div): array {
    $r = array_fill(0, count($div), 0);
    foreach ($data as $b) {
        $f = $b ^ array_shift($r); $r[] = 0;
        foreach ($div as $i => $d) $r[$i] ^= qr_gf_mul($d, $f);
    }
    return $r;
}

// Renvoie la matrice (tableau de lignes de booléens) du QR code pour $texte
function qr_matrice(string $texte): array {
    $n = strlen($texte);
    for ($v = 1; $v <= 10; $v++) {
        [$ec, $b1, $d1, $b2, $d2] = QR_BLOCS_M[$v];
        $capa = $b1 * $d1 + $b2 * $d2;
        if (4 + ($v < 10 ? 8 : 16) + 8 * $n <= $capa * 8) break;
    }
    if ($v > 10) throw new RuntimeException('Texte trop long pour le QR code');

    // --- données : mode octet, longueur, octets, fin, remplissage
    $bits = '0100' . str_pad(decbin($n), $v < 10 ? 8 : 16, '0', STR_PAD_LEFT);
    for ($i = 0; $i < $n; $i++) $bits .= str_pad(decbin(ord($texte[$i])), 8, '0', STR_PAD_LEFT);
    $bits .= str_repeat('0', min(4, $capa * 8 - strlen($bits)));
    $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
    $data = array_map('bindec', str_split($bits, 8));
    for ($p = 0; count($data) < $capa; $p ^= 1) $data[] = $p ? 0x11 : 0xEC;

    // --- blocs + codes correcteurs, puis entrelacement
    $div = qr_rs_diviseur($ec);
    $blocs = []; $k = 0;
    foreach ([[$b1, $d1], [$b2, $d2]] as [$nb, $len]) for ($i = 0; $i < $nb; $i++) { $d = array_slice($data, $k, $len); $k += $len; $blocs[] = [$d, qr_rs_reste($d, $div)]; }
    $flux = [];
    for ($i = 0; $i < max($d1, $d2); $i++) foreach ($blocs as [$d]) if (isset($d[$i])) $flux[] = $d[$i];
    for ($i = 0; $i < $ec; $i++) foreach ($blocs as [, $e]) $flux[] = $e[$i];

    // --- motifs fixes
    $t = 17 + 4 * $v;
    $m = array_fill(0, $t, array_fill(0, $t, false));
    $fn = array_fill(0, $t, array_fill(0, $t, false));
    $pose = function (int $x, int $y, bool $noir) use (&$m, &$fn) { $m[$y][$x] = $noir; $fn[$y][$x] = true; };
    for ($i = 0; $i < $t; $i++) { $pose(6, $i, $i % 2 === 0); $pose($i, 6, $i % 2 === 0); }            // lignes de synchronisation
    foreach ([[3, 3], [$t - 4, 3], [3, $t - 4]] as [$cx, $cy])                                          // repères des coins
        for ($dy = -4; $dy <= 4; $dy++) for ($dx = -4; $dx <= 4; $dx++) {
            $x = $cx + $dx; $y = $cy + $dy;
            if ($x < 0 || $y < 0 || $x >= $t || $y >= $t) continue;
            $d = max(abs($dx), abs($dy));
            $pose($x, $y, $d !== 2 && $d !== 4);
        }
    $al = QR_ALIGN[$v]; $na = count($al);                                                                // motifs d'alignement
    for ($i = 0; $i < $na; $i++) for ($j = 0; $j < $na; $j++) {
        if (($i === 0 && $j === 0) || ($i === 0 && $j === $na - 1) || ($i === $na - 1 && $j === 0)) continue;
        for ($dy = -2; $dy <= 2; $dy++) for ($dx = -2; $dx <= 2; $dx++) $pose($al[$i] + $dx, $al[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
    }
    $format = function (int $masque) use ($pose, $t) {                                                  // informations de format (niveau M = 0)
        $data = (0 << 3) | $masque; $rem = $data;
        for ($i = 0; $i < 10; $i++) $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        $b = (($data << 10) | $rem) ^ 0x5412;
        $bit = fn($i) => (($b >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) $pose(8, $i, $bit($i));
        $pose(8, 7, $bit(6)); $pose(8, 8, $bit(7)); $pose(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) $pose(14 - $i, 8, $bit($i));
        for ($i = 0; $i < 8; $i++) $pose($t - 1 - $i, 8, $bit($i));
        for ($i = 8; $i < 15; $i++) $pose(8, $t - 15 + $i, $bit($i));
        $pose(8, $t - 8, true);
    };
    $format(0);                                                                                         // réserve la place
    if ($v >= 7) {                                                                                      // informations de version
        $rem = $v;
        for ($i = 0; $i < 12; $i++) $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
        $b = ($v << 12) | $rem;
        for ($i = 0; $i < 18; $i++) { $noir = (($b >> $i) & 1) === 1; $a = $t - 11 + $i % 3; $c = intdiv($i, 3); $pose($a, $c, $noir); $pose($c, $a, $noir); }
    }

    // --- placement des données en zigzag
    $i = 0; $total = count($flux) * 8;
    for ($droite = $t - 1; $droite >= 1; $droite -= 2) {
        if ($droite === 6) $droite = 5;
        for ($vert = 0; $vert < $t; $vert++) for ($j = 0; $j < 2; $j++) {
            $x = $droite - $j; $monte = (($droite + 1) & 2) === 0; $y = $monte ? $t - 1 - $vert : $vert;
            if (!$fn[$y][$x] && $i < $total) { $m[$y][$x] = (($flux[$i >> 3] >> (7 - ($i & 7))) & 1) === 1; $i++; }
        }
    }

    // --- choix du masque le plus lisible
    $masques = [
        fn($x, $y) => ($x + $y) % 2 === 0, fn($x, $y) => $y % 2 === 0, fn($x, $y) => $x % 3 === 0, fn($x, $y) => ($x + $y) % 3 === 0,
        fn($x, $y) => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0, fn($x, $y) => $x * $y % 2 + $x * $y % 3 === 0,
        fn($x, $y) => ($x * $y % 2 + $x * $y % 3) % 2 === 0, fn($x, $y) => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
    ];
    $base = $m; $meilleur = null; $score = PHP_INT_MAX;
    foreach ($masques as $k => $f) {
        $m = $base;
        for ($y = 0; $y < $t; $y++) for ($x = 0; $x < $t; $x++) if (!$fn[$y][$x] && $f($x, $y)) $m[$y][$x] = !$m[$y][$x];
        $format($k);
        $s = qr_penalite($m);
        if ($s < $score) { $score = $s; $meilleur = $m; }
    }
    return $meilleur;
}

function qr_penalite(array $m): int {
    $t = count($m); $p = 0; $noirs = 0;
    $lignes = [];
    for ($y = 0; $y < $t; $y++) { $l = ''; $c = ''; for ($x = 0; $x < $t; $x++) { $l .= $m[$y][$x] ? '1' : '0'; $c .= $m[$x][$y] ? '1' : '0'; } $lignes[] = $l; $lignes[] = $c; $noirs += substr_count($l, '1'); }
    foreach ($lignes as $l) {
        if (preg_match_all('/0{5,}|1{5,}/', $l, $r)) foreach ($r[0] as $run) $p += 3 + strlen($run) - 5;
        $p += 40 * (preg_match_all('/(?=10111010000|00001011101)/', $l));
    }
    for ($y = 0; $y < $t - 1; $y++) for ($x = 0; $x < $t - 1; $x++) {
        $c = $m[$y][$x];
        if ($c === $m[$y][$x + 1] && $c === $m[$y + 1][$x] && $c === $m[$y + 1][$x + 1]) $p += 3;
    }
    $total = $t * $t;
    $p += 10 * max(0, (int)ceil(abs($noirs * 20 - $total * 10) / $total) - 1);
    return $p;
}

// QR code en image SVG (net à toutes les tailles, avec la marge blanche obligatoire de 4 modules)
function qr_svg(string $texte, int $taille = 220): string {
    $m = qr_matrice($texte); $t = count($m); $q = 4; $w = $t + 2 * $q;
    $d = '';
    for ($y = 0; $y < $t; $y++) for ($x = 0; $x < $t; $x++) if ($m[$y][$x]) $d .= 'M' . ($x + $q) . ' ' . ($y + $q) . 'h1v1h-1z';
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $w . ' ' . $w . '" width="' . $taille . '" height="' . $taille . '" shape-rendering="crispEdges" role="img" aria-label="QR code à scanner">'
        . '<rect width="100%" height="100%" fill="#fff"/><path fill="#000" d="' . $d . '"/></svg>';
}
