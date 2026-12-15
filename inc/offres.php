<?php
// ============================================================
//  COFFRETS ET PROMOTIONS
//  · Coffret = 2 montres ou plus du catalogue. Prix = somme des prix normaux des montres,
//    moins la remise du coffret (en %), arrondi à 500 FCFA.
//  · Coffret « sur mesure » : le client choisit ses montres sur le site, même calcul
//    avec la remise réglée dans l'admin (page Coffrets).
//  · Promotion : -X % ou -X FCFA sur une ou plusieurs montres, sur toute une marque ou sur un coffret,
//    avec dates facultatives. Elle s'applique au prix affiché et au prix enregistré dans la commande.
//    Priorité : la promotion propre à une montre l'emporte sur celle de sa marque ;
//    à égalité, la plus récente gagne.
// ============================================================

// Thème d'un coffret : texte libre choisi par l'équipe (ex. « Saint-Valentin », « Pour les jumeaux »).
// Ces idées sont seulement proposées dans l'admin, avec les thèmes déjà utilisés.
const THEMES_SUGGERES = ['Lui & elle', 'Amoureux', 'Meilleurs amis', 'Famille', 'Idée cadeau'];
// Anciens codes (premiers coffrets) -> texte affiché
const THEMES_ANCIENS = ['lui-elle' => 'Lui & elle', 'amoureux' => 'Amoureux', 'amis' => 'Meilleurs amis', 'famille' => 'Famille', 'cadeau' => 'Idée cadeau'];
function theme_lisible(string $t): string { return THEMES_ANCIENS[$t] ?? ($t !== '' ? $t : 'Coffret'); }
const COFFRET_MIN = 2;          // montres minimum dans un coffret
const COFFRET_MAX = 6;          // montres maximum (coffret sur mesure compris)
const REMISE_SUR_MESURE_DEFAUT = 10;

function arrondi_prix(float $x): int { return max(0, (int)(round($x / 500) * 500)); }

// « Montre Homme Tommy Hilfiger 1710314 Bracelet… » -> « Tommy Hilfiger 1710314 Bracelet… »
function nom_court(string $nom): string {
    return preg_replace('/^Montre\s+(?:(?:pour\s+)?(?:Homme|Femme)\s+)?/iu', '', $nom) ?: $nom;
}

function remise_sur_mesure(): int {
    $v = reglage('remise_sur_mesure');
    return $v === null ? REMISE_SUR_MESURE_DEFAUT : max(0, min(50, (int)$v));
}

// ---------- promotions ----------
// Montres de chaque promotion « montres » : id de la promotion => [réf, réf…]
function montres_des_promos(): array {
    static $m = null;
    if ($m === null) {
        $m = [];
        foreach (db()->query('SELECT promotion_id, produit_ref FROM promotion_montres ORDER BY id') as $r) $m[(int)$r['promotion_id']][] = $r['produit_ref'];
    }
    return $m;
}

// Promotions en cours (dates comprises), une par cible : « produit:PF-H-001 », « marque:3 », « coffret:CF-… » => ligne
function promos_en_cours(): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $st = db()->prepare('SELECT * FROM promotions WHERE actif = 1 AND (debut IS NULL OR debut <= ?) AND (fin IS NULL OR fin >= ?) ORDER BY id');
    $st->execute([now(), now()]);
    $cache = [];
    foreach ($st as $p) {                                                        // la plus récente gagne
        if ($p['cible_type'] === 'montres') foreach (montres_des_promos()[(int)$p['id']] ?? [] as $ref) $cache["produit:$ref"] = $p;
        else $cache[$p['cible_type'] . ':' . $p['cible_ref']] = $p;
    }
    return $cache;
}

// Promotion qui s'applique vraiment à une offre : celle de la montre, sinon celle de sa marque
function promo_de(array $o, string $type): ?array {
    $en = promos_en_cours();
    $p = $en["$type:{$o['id']}"] ?? null;
    if (!$p && $type === 'produit' && !empty($o['marque'])) {
        $mid = array_search($o['marque'], noms_marques(), true);
        if ($mid !== false) $p = $en["marque:$mid"] ?? null;
    }
    return $p;
}

function prix_apres_promo(int $prix, array $promo): int {
    $n = $promo['type'] === 'pct' ? $prix * (100 - (int)$promo['valeur']) / 100 : $prix - (int)$promo['valeur'];
    return max(0, (int)round($n / 100) * 100);
}

// Ajoute à une offre (montre ou coffret) : prix promo, ancien prix barré, étiquette, date de fin
function appliquer_promo(array $o, string $type): array {
    $promo = promo_de($o, $type);
    if (!$promo) return $o;
    $avant = (int)$o['prix'];
    $apres = prix_apres_promo($avant, $promo);
    if ($apres >= $avant) return $o;
    $pct = (int)round(100 - $apres * 100 / max(1, $avant));
    $o['prix_avant'] = $avant;
    $o['prix'] = $apres;
    $o['promo'] = ['libelle' => $promo['libelle'] ?: "-$pct %", 'pct' => $pct, 'fin' => $promo['fin'] ? date('c', strtotime($promo['fin'])) : null];
    return $o;
}

function statut_promo(array $p): string {
    if (!$p['actif']) return 'arretee';
    if ($p['debut'] && $p['debut'] > now()) return 'a_venir';
    if ($p['fin'] && $p['fin'] < now()) return 'terminee';
    return 'en_cours';
}

// ---------- coffrets ----------
// Montres en ligne d'un coffret (les montres retirées du catalogue sont ignorées)
function montres_du_coffret(int $id): array {
    $st = db()->prepare('SELECT p.* FROM coffret_montres m JOIN produits p ON p.ref = m.produit_ref WHERE m.coffret_id = ? AND p.actif = 1 ORDER BY m.position, m.id');
    $st->execute([$id]);
    return $st->fetchAll();
}

function montre_resume(array $r): array {
    return ['id' => $r['ref'], 'nom' => $r['nom'], 'court' => nom_court($r['nom']), 'cat' => $r['cat'], 'img' => $r['img'] ?: null, 'prix' => (int)$r['prix'], 'epuise' => (int)($r['stock'] ?? 1) <= 0];
}

// Une ligne « coffrets » -> le format de la page. null si moins de 2 montres en ligne.
function coffret_vers_page(array $c, bool $public = true): ?array {
    $montres = array_map('montre_resume', montres_du_coffret((int)$c['id']));
    if ($public && count($montres) < COFFRET_MIN) return null;
    $separes = array_sum(array_column($montres, 'prix'));
    $o = [
        'id' => $c['ref'], 'type' => 'coffret', 'nom' => $c['nom'], 'theme' => $c['theme'], 'theme_label' => theme_lisible((string)$c['theme']),
        'desc' => (string)$c['description'], 'badge' => $c['badge'] ?: null, 'remise' => (int)$c['remise'],
        'montres' => $montres, 'prix_separes' => $separes, 'prix' => arrondi_prix($separes * (100 - (int)$c['remise']) / 100),
        'epuise' => in_array(true, array_column($montres, 'epuise'), true),   // une montre épuisée = coffret indisponible
    ];
    return $public ? appliquer_promo($o, 'coffret') : $o;
}

function coffrets_actifs(): array {
    $l = [];
    foreach (db()->query('SELECT * FROM coffrets WHERE actif = 1 ORDER BY cree_le DESC, id DESC') as $c)
        if (($o = coffret_vers_page($c)) && (!$o['epuise'] || epuisees_visibles())) $l[] = $o;
    usort($l, fn($a, $b) => $a['epuise'] <=> $b['epuise']);       // les coffrets disponibles d'abord
    return $l;
}

function coffret(string $ref): ?array {
    $st = db()->prepare('SELECT * FROM coffrets WHERE ref = ? AND actif = 1');
    $st->execute([$ref]);
    $c = $st->fetch();
    return $c ? coffret_vers_page($c) : null;
}

// Coffret composé par le client : liste de références de montres en ligne (2 à 6, sans doublon)
function coffret_sur_mesure(array $refs): ?array {
    $refs = array_values(array_unique(array_filter(array_map(fn($r) => preg_replace('/[^A-Za-z0-9-]/', '', (string)$r), $refs))));
    if (count($refs) < COFFRET_MIN || count($refs) > COFFRET_MAX) return null;
    $montres = [];
    foreach ($refs as $ref) {
        $st = db()->prepare('SELECT * FROM produits WHERE ref = ? AND actif = 1');
        $st->execute([$ref]);
        $r = $st->fetch();
        if (!$r) return null;
        $montres[] = montre_resume($r);
    }
    $remise = remise_sur_mesure();
    $separes = array_sum(array_column($montres, 'prix'));
    return [
        'id' => 'SUR-MESURE', 'type' => 'sur_mesure', 'nom' => 'Coffret sur mesure', 'theme_label' => 'Sur mesure',
        'remise' => $remise, 'montres' => $montres, 'prix_separes' => $separes, 'prix' => arrondi_prix($separes * (100 - $remise) / 100),
        'compose' => implode(',', $refs),
        'epuise' => in_array(true, array_column($montres, 'epuise'), true),
    ];
}

// Texte enregistré dans la commande et envoyé sur WhatsApp : « Coffret Amoureux « Nos deux » : A + B »
function libelle_commande(array $o): string {
    if (empty($o['montres'])) return mb_substr($o['nom'], 0, 255);
    $t = ($o['type'] === 'sur_mesure' ? 'Coffret sur mesure' : "Coffret « {$o['nom']} »") . ' : ' . implode(' + ', array_column($o['montres'], 'court'));
    return mb_strlen($t) > 255 ? mb_substr($t, 0, 254) . '…' : $t;
}

// Références des montres d'une offre (pour le stock) : ['PF-H-001'] ou celles du coffret
function refs_offre(array $o): array {
    return !empty($o['montres']) ? array_column($o['montres'], 'id') : [$o['id']];
}

// Ce que le client commande : une montre (PF-…), un coffret (CF-…) ou un coffret sur mesure (liste de montres)
function offre(string $ref, string $compose = ''): ?array {
    if ($compose !== '') return coffret_sur_mesure(explode(',', $compose));
    if (str_starts_with($ref, 'CF-')) return coffret($ref);
    $p = produit($ref);
    return $p ? $p + ['type' => 'montre'] : null;
}
