<?php
require_once __DIR__ . "/offres.php";
require_once __DIR__ . "/fournisseurs.php";

// Le catalogue se gère maintenant depuis l'espace admin (admin/ > Catalogue).
// Cette liste ne sert qu'une fois : elle remplit le catalogue à la première visite.
const PRODUITS_DEPART = [
  ['id'=>'PF-01','nom'=>'Hilfiger Chrono Bleu','cat'=>'homme','prix'=>65000,'desc'=>'Cadran bleu nuit, boîtier or rose, bracelet cuir marron.','img'=>'img/hilfiger.jpg','badge'=>'Vu dans la pub'],
  ['id'=>'PF-02','nom'=>'Festina Quartz Acier','cat'=>'femme','prix'=>48000,'desc'=>'Cadran nacré, chiffres or rose, bracelet acier.','img'=>'img/festina.jpg','badge'=>'Vu dans la pub'],
  ['id'=>'PF-03','nom'=>'Héritage Or','cat'=>'homme','prix'=>45000,'desc'=>'Boîtier doré, cadran noir, cuir marron.','caseC'=>'#c9a24a','dial'=>'#141414','strap'=>'#6b3f22','hand'=>'#e8cf8a'],
  ['id'=>'PF-04','nom'=>'Chrono Noir','cat'=>'homme','prix'=>52000,'desc'=>'Tout noir, style chronographe, silicone.','caseC'=>'#2f2f33','dial'=>'#0b0b0b','strap'=>'#1a1a1a','hand'=>'#d6a27c','chrono'=>true],
  ['id'=>'PF-05','nom'=>'Rose Élégance','cat'=>'femme','prix'=>35000,'desc'=>'Or rose, cadran blanc, maille milanaise.','caseC'=>'#d9a08a','dial'=>'#fbf7f2','strap'=>'#d4a18d','hand'=>'#8a5a48','small'=>true,'links'=>true,'badge'=>'Nouveau'],
  ['id'=>'PF-06','nom'=>'Carré Doré','cat'=>'femme','prix'=>42000,'desc'=>'Boîtier carré doré, cadran champagne, cuir noir.','caseC'=>'#c9a24a','dial'=>'#efe0b8','strap'=>'#1c1a18','hand'=>'#5a4318','small'=>true,'square'=>true],
  ['id'=>'PF-07','nom'=>'Coffret Him & Her','cat'=>'duo','prix'=>105000,'desc'=>'Hilfiger Chrono Bleu + Festina Quartz, en coffret cadeau.','duo'=>true,'badge'=>'Idée cadeau'],
];

// « mixte » : la montre apparaît à la fois dans Homme et dans Femme (un seul stock)
const CATEGORIES = ['homme' => 'Pour lui', 'femme' => 'Pour elle', 'mixte' => 'Pour lui & elle', 'duo' => 'Coffret lui & elle'];

// Style par défaut des montres sans photo, selon la catégorie
const STYLE_DEFAUT = [
  'homme' => ['caseC'=>'#c98f6a','dial'=>'#1d3a6b','strap'=>'#5a3520','hand'=>'#f0c9a4'],
  'femme' => ['caseC'=>'#d2d4d8','dial'=>'#f5f2ec','strap'=>'#c9ccd1','hand'=>'#c98f6a','small'=>true,'links'=>true],
  'duo'   => ['duo'=>true],
];

// Une ligne de la base -> le format utilisé par la page (identique à l'ancien tableau)
function produit_vers_page(array $r): array {
    $style = $r['style'] ? (json_decode($r['style'], true) ?: []) : [];
    if (!$r['img'] && !$style) $style = STYLE_DEFAUT[$r['cat']] ?? STYLE_DEFAUT['homme'];
    return array_merge($style, [
        'id' => $r['ref'], 'nom' => $r['nom'], 'cat' => $r['cat'], 'prix' => (int)$r['prix'],
        'desc' => (string)$r['description'], 'img' => $r['img'] ?: null, 'badge' => $r['badge'] ?: null,
        'epuise' => (int)($r['stock'] ?? 1) <= 0,
        'marque' => noms_marques()[(int)($r['marque_id'] ?? 0)] ?? null,
    ]);
}

// ----- marques (filtre du site) -----
function noms_marques(bool $relire = false): array {
    static $n = null;
    if ($n === null || $relire) $n = array_column(db()->query('SELECT id, nom FROM marques')->fetchAll(), 'nom', 'id');
    return $n;
}
// Liste pour l'admin, avec le nombre de montres en ligne de chaque marque (les plus fournies d'abord)
function marques(): array {
    $l = db()->query('SELECT m.id, m.nom, COUNT(p.id) AS montres FROM marques m LEFT JOIN produits p ON p.marque_id = m.id AND p.actif = 1
                      GROUP BY m.id, m.nom ORDER BY montres DESC, m.nom')->fetchAll();
    foreach ($l as &$m) { $m['id'] = (int)$m['id']; $m['montres'] = (int)$m['montres']; }
    return $l;
}
// Compare deux noms de marque sans tenir compte des majuscules, accents et espaces (« FESTINA » = « Festina »)
function cle_marque(string $nom): string {
    $t = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $nom)));
    $t = class_exists('Normalizer') ? preg_replace('/\p{Mn}/u', '', Normalizer::normalize($t, Normalizer::FORM_D)) : $t;
    return str_replace([' ', '-', '_', "'"], '', $t);
}
function marque_existante(string $nom): ?array {
    foreach (marques() as $m) if (cle_marque($m['nom']) === cle_marque($nom)) return $m;
    return null;
}
function creer_marque(string $nom): int {
    db()->prepare('INSERT INTO marques (nom, cree_le) VALUES (?, ?)')->execute([$nom, now()]);
    noms_marques(true);
    return (int)db()->lastInsertId();
}

// Les montres épuisées restent visibles (« Épuisée ») sauf si l'équipe choisit de les masquer (Admin → Catalogue)
function epuisees_visibles(): bool { return reglage('epuisees_visibles') !== '0'; }

function produits_actifs(): array {
    $rows = db()->query('SELECT * FROM produits WHERE actif = 1' . (epuisees_visibles() ? '' : ' AND stock > 0') . ' ORDER BY stock <= 0, cree_le DESC, id DESC')->fetchAll();
    return array_map(fn($r) => appliquer_promo(produit_vers_page($r), 'produit'), $rows);
}

function produit(string $ref): ?array {
    $st = db()->prepare('SELECT * FROM produits WHERE ref = ? AND actif = 1');
    $st->execute([$ref]);
    $r = $st->fetch();
    return $r ? appliquer_promo(produit_vers_page($r), 'produit') : null;
}

// Liste complète pour l'admin (montres en ligne et retirées) + empreinte pour la mise à jour en direct
function catalogue_admin(): array {
    $rows = db()->query('SELECT * FROM produits ORDER BY actif DESC, cree_le DESC, id DESC')->fetchAll();
    // Liens chez les fournisseurs (admin seulement, jamais dans catalogue_public)
    $liens = [];
    foreach (db()->query("SELECT produit_ref, lien FROM veille_montres WHERE lien IS NOT NULL AND lien <> ''") as $l) $liens[$l['produit_ref']] = $l['lien'];
    $list = [];
    foreach ($rows as $r) {
        $p = produit_vers_page($r);
        $p['actif'] = (int)$r['actif'];
        $p['stock'] = (int)$r['stock'];
        $p['cat_label'] = CATEGORIES[$r['cat']] ?? $r['cat'];
        // Admin seulement : fournisseur (pastille) et prix d'achat
        $p['fournisseur_id'] = $r['fournisseur_id'] !== null ? (int)$r['fournisseur_id'] : null;
        $p['prix_achat'] = $r['prix_achat'] !== null ? (float)$r['prix_achat'] : null;
        $p['modele'] = $r['modele'] ?? null;
        $p['lien_fourn'] = $liens[$r['ref']] ?? null;
        $p['marque_id'] = $r['marque_id'] !== null ? (int)$r['marque_id'] : null;
        $list[] = $p;
    }
    $fourn = fournisseurs();
    $marques = marques();
    return ['produits' => $list, 'fournisseurs' => $fourn, 'marques' => $marques, 'epuisees_visibles' => epuisees_visibles(), 'v' => md5(json_encode([$list, $fourn, $marques]) . (int)epuisees_visibles())];
}

// Montres en ligne pour le site + empreinte (la collection se met à jour toute seule)
function catalogue_public(): array {
    $d = ['produits' => produits_actifs(), 'coffrets' => coffrets_actifs(), 'remise_sur_mesure' => remise_sur_mesure()];
    return $d + ['v' => md5(json_encode($d))];
}
