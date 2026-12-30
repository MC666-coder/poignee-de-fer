<?php
// ============================================================
//  SURVEILLANCE DES FOURNISSEURS (admin seulement)
//  Chaque montre a son lien chez son fournisseur, rangé dans la table veille_montres.
//  Ces liens ne sont jamais envoyés au site public (seulement à l'admin : page Fournisseurs et formulaire du Catalogue).
// ============================================================
require_once __DIR__ . '/fournisseurs.php';

// Comparaison des réf PF entre produits et les tables de la surveillance : chez LWS (MariaDB 11.8), les tables
// n'ont pas le même classement des textes (collation) -> « Illegal mix of collations ». On impose une comparaison
// binaire (les réf PF ne contiennent que des lettres, des chiffres et des tirets), valable quel que soit le classement.
if (!defined('VEILLE_BIN')) define('VEILLE_BIN', DB_DRIVER === 'sqlite' ? '' : ' COLLATE utf8mb4_bin');

// « https://www.watchclick.com/… » -> « watchclick.com »
function domaine_de(string $url): string {
    $h = strtolower((string)parse_url($url, PHP_URL_HOST));
    return preg_replace('/^www\./', '', $h);
}

// Vérifie et nettoie un lien collé dans l'admin. Renvoie [lien propre, null] ou [null, message d'erreur].
// Le lien doit être en https et mener au site du fournisseur de la montre.
function lien_fournisseur_valide(string $brut, ?array $fournisseur): array {
    $u = trim($brut);
    if ($u === '') return [null, null];
    if (mb_strlen($u) > 500) return [null, 'Le lien est trop long.'];
    if (!preg_match('#^https://#i', $u)) return [null, 'Le lien doit commencer par https://'];
    $parts = parse_url($u);
    if (!$parts || empty($parts['host']) || empty($parts['path']) || $parts['path'] === '/') return [null, "Ce lien ne mène pas à la page d'une montre."];
    if ($fournisseur && !empty($fournisseur['site'])) {
        $attendu = domaine_de($fournisseur['site']);
        $donne = domaine_de($u);
        if ($attendu && $donne !== $attendu && !str_ends_with($donne, '.' . $attendu))
            return [null, "Ce lien n'est pas sur le site de {$fournisseur['nom']} ($attendu)."];
    }
    // on garde l'adresse sans les paramètres de suivi (?utm=…, #…)
    $propre = 'https://' . strtolower($parts['host']) . $parts['path'];
    return [$propre, null];
}

// Liens enregistrés : réf PF => ligne veille_montres
function veille_lignes(): array {
    $l = [];
    foreach (db()->query('SELECT * FROM veille_montres') as $r) $l[$r['produit_ref']] = $r;
    return $l;
}

function enregistrer_lien(string $ref, ?string $lien): void {
    $st = db()->prepare('SELECT id FROM veille_montres WHERE produit_ref = ?');
    $st->execute([$ref]);
    if ($id = $st->fetchColumn()) db()->prepare('UPDATE veille_montres SET lien = ?, modifie_le = ? WHERE id = ?')->execute([$lien, now(), $id]);
    else db()->prepare('INSERT INTO veille_montres (produit_ref, lien, modifie_le) VALUES (?, ?, ?)')->execute([$ref, $lien, now()]);
}

// ============================================================
//  LECTURE DES PAGES FOURNISSEURS (script de nuit, sans IA)
//  On lit seulement le prix et la disponibilité affichés sur la page de la montre.
//  Politesse : une page à la fois, une pause entre deux pages, arrêt immédiat si le site refuse.
// ============================================================

// Site d'un fournisseur d'après son nom : « monting.fr » ('' si aucun site n'est noté)
function site_du_fournisseur(string $nom): string {
    static $sites = null;
    if ($sites === null) {
        $sites = [];
        foreach (db()->query('SELECT nom, site FROM fournisseurs') as $f) $sites[mb_strtolower($f['nom'])] = domaine_de((string)$f['site']);
    }
    return $sites[mb_strtolower($nom)] ?? '';
}

// Rythme de lecture par fournisseur. WatchClick refuse vite (code 429) : très lent, et peu de pages par nuit.
// « frein » : le nombre de pages par nuit s'adapte tout seul entre « min » et « haut » (voir FREIN AUTOMATIQUE plus bas) ; « max » est le départ.
// MONTING interdit les robots d'IA dans son robots.txt : pas de lecture automatique tant que ce n'est pas décidé.
// Reconnu par son site (et non par son nom) : renommer un fournisseur dans l'admin ne change pas la façon de le lire.
function reglage_lecture(string $fournisseur): array {
    return match (site_du_fournisseur($fournisseur) ?: mb_strtolower($fournisseur)) {
        'watchclick.com', 'watchclick' => ['mode' => 'shopify', 'pause' => 600, 'max' => 12, 'frein' => true, 'min' => 3, 'haut' => 20],
        'monting.fr', 'monting' => ['mode' => 'manuel',  'pause' => 0,   'max' => 0],
        default      => ['mode' => 'jsonld',  'pause' => 10,  'max' => 400],
    };
}

// ============================================================
//  FREIN AUTOMATIQUE (fournisseurs qui refusent quand on lit trop de pages)
//  Refus : la nuit suivante, on demande environ un quart de pages en moins que ce qui a été accepté.
//  VEILLE_FREIN_NUITS nuits complètes de suite sans refus : une page de plus par nuit.
//  Si le site indique un délai (en-tête Retry-After), on ne lui demande rien avant la fin de ce délai.
//  Gardé dans reglages « veille_rythme » : { "watchclick": { max, propres, attendre, refus } }
// ============================================================
const VEILLE_FREIN_NUITS = 3;
const VEILLE_ATTENTE_MAX = 7 * 86400;   // un délai plus long (ou absurde) est ramené à 7 jours

function veille_rythme(string $fournisseur): array {
    $reg = reglage_lecture($fournisseur);
    $tous = json_decode(reglage('veille_rythme') ?? '', true) ?: [];
    $r = ($tous[mb_strtolower($fournisseur)] ?? []) + ['max' => $reg['max'], 'propres' => 0, 'attendre' => 0, 'refus' => null];
    if (!empty($reg['frein'])) $r['max'] = max($reg['min'], min($reg['haut'], (int)$r['max']));
    else $r['max'] = $reg['max'];
    return $r;
}

function veille_rythme_noter(string $fournisseur, array $r): void {
    $tous = json_decode(reglage('veille_rythme') ?? '', true) ?: [];
    $tous[mb_strtolower($fournisseur)] = $r;
    reglage('veille_rythme', json_encode($tous));
}

// Le site a refusé. $lues = pages acceptées cette nuit avant le refus (null pour un essai : on garde le délai, sans changer le rythme).
// Renvoie le rythme de la prochaine nuit.
function veille_frein_refus(string $fournisseur, ?int $lues, int $delai): array {
    $reg = reglage_lecture($fournisseur);
    $r = veille_rythme($fournisseur);
    if ($delai > 0) $r['attendre'] = max((int)$r['attendre'], time() + min($delai, VEILLE_ATTENTE_MAX));
    if ($lues !== null && !empty($reg['frein'])) {
        $r['max'] = max($reg['min'], (int)floor(min($lues, $r['max']) * 0.75));
        $r['propres'] = 0;
        $r['refus'] = now();
    }
    veille_rythme_noter($fournisseur, $r);
    return $r;
}

// Nuit complète sans refus : on remonte d'une page après VEILLE_FREIN_NUITS nuits de suite
function veille_frein_nuit_propre(string $fournisseur): array {
    $reg = reglage_lecture($fournisseur);
    $r = veille_rythme($fournisseur);
    if (empty($reg['frein'])) return $r;
    if (++$r['propres'] >= VEILLE_FREIN_NUITS) { $r['max'] = min($reg['haut'], $r['max'] + 1); $r['propres'] = 0; }
    veille_rythme_noter($fournisseur, $r);
    return $r;
}

// ============================================================
//  RETARD : montres qui n'ont pas été relues depuis longtemps (à regarder à la main)
// ============================================================
const VEILLE_RETARD_JOURS = 5;

// Par fournisseur lu automatiquement : [nom => ['total', 'max' (pages par nuit, null si tout est lu), 'montres' => les plus anciennes d'abord]]
function veille_retards(): array {
    $limite = date('Y-m-d H:i:s', time() - VEILLE_RETARD_JOURS * 86400);
    $o = [];
    foreach (veille_montres_lues() as $m) {
        $f = (string)($m['fournisseur'] ?? '');
        if ($f === '' || reglage_lecture($f)['mode'] === 'manuel') continue;
        $o[$f] ??= ['total' => 0, 'couleur' => $m['couleur'], 'max' => !empty(reglage_lecture($f)['frein']) ? veille_rythme($f)['max'] : null, 'montres' => []];
        $o[$f]['total']++;
        if ($m['verifie_le'] === null || $m['verifie_le'] < $limite) $o[$f]['montres'][] = $m;
    }
    $o = array_filter($o, fn($x) => $x['montres']);
    foreach ($o as &$x) usort($x['montres'], fn($a, $b) => strcmp((string)$a['verifie_le'], (string)$b['verifie_le']) ?: strcmp($a['ref'], $b['ref']));
    return $o;
}

const VEILLE_AGENT = 'PoigneeDeFer-veille/1.0 (verification prix et stock revendeur; +https://poigneedefer.fr)';

// Télécharge une page. Renvoie [code HTTP, contenu, raison de l'échec en clair ('' si tout est arrivé), délai demandé par le site en secondes (0 si aucun)].
function veille_telecharger(string $url): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
        CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_ENCODING => '',
        CURLOPT_USERAGENT => VEILLE_AGENT, CURLOPT_HTTPHEADER => ['Accept-Language: fr-FR,fr;q=0.9'],
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
    ]);
    $corps = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $errno = curl_errno($ch);
    $delai = max(0, (int)curl_getinfo($ch, CURLINFO_RETRY_AFTER));
    curl_close($ch);
    $raison = match (true) {
        $errno === 0 => '',
        $errno === CURLE_OPERATION_TIMEDOUT => $code ? 'page coupée pendant le téléchargement (plus de 25 s)' : 'le site ne répond pas (plus de 10 s)',
        in_array($errno, [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT], true) => 'site injoignable',
        in_array($errno, [CURLE_RECV_ERROR, CURLE_PARTIAL_FILE, CURLE_GOT_NOTHING], true) => 'connexion coupée pendant le téléchargement',
        default => 'erreur de téléchargement (code cURL ' . $errno . ')',
    };
    return [$code, is_string($corps) && $errno === 0 ? substr($corps, 0, 3_000_000) : '', $raison, $delai];
}

// Erreur passagère (raté du site ou du réseau) : la montre est relue une fois plus tard dans la même nuit
function veille_erreur_passagere(array $r): bool {
    return $r['etat'] === 'erreur' && !empty($r['passagere']);
}

// « Disponible » d'après le texte schema.org (InStock, LimitedAvailability…). null = on ne sait pas.
function veille_dispo_schema(?string $a): ?int {
    if (!$a) return null;
    $a = strtolower(basename(str_replace('\\', '/', $a)));
    if (in_array($a, ['instock', 'limitedavailability', 'onlineonly', 'instoreonly'], true)) return 1;
    if (in_array($a, ['outofstock', 'soldout', 'discontinued', 'preorder', 'backorder', 'presale'], true)) return 0;
    return null;
}

// Prix et disponibilité dans les données « Product » (JSON-LD) de la page : Montre_outlet, OCARAT…
function veille_lire_jsonld(string $html): array {
    preg_match_all('~<script[^>]+application/ld\+json[^>]*>(.*?)</script>~si', $html, $m);
    foreach ($m[1] as $bloc) {
        $d = json_decode(trim(html_entity_decode($bloc, ENT_QUOTES | ENT_HTML5, 'UTF-8')), true);
        if (!is_array($d)) $d = json_decode(trim($bloc), true);
        if (!is_array($d)) continue;
        $liste = isset($d['@graph']) ? $d['@graph'] : (array_is_list($d) ? $d : [$d]);
        foreach ($liste as $p) {
            $type = (array)($p['@type'] ?? []);
            if (!in_array('Product', $type, true) || empty($p['offers'])) continue;
            $o = $p['offers'];
            if (array_is_list($o)) $o = $o[0] ?? [];
            $prix = $o['price'] ?? $o['lowPrice'] ?? null;
            return ['prix' => is_numeric($prix) ? round((float)$prix, 2) : null, 'dispo' => veille_dispo_schema($o['availability'] ?? null),
                    'devise' => $o['priceCurrency'] ?? 'EUR', 'nom' => (string)($p['name'] ?? '')];
        }
    }
    return ['prix' => null, 'dispo' => null, 'devise' => null, 'nom' => ''];
}

// Boutique Shopify (WatchClick) : la fiche « .js » est légère (prix en centimes, disponible oui/non)
function veille_lire_shopify(string $json): array {
    $d = json_decode($json, true);
    if (!is_array($d) || !isset($d['price'])) return ['prix' => null, 'dispo' => null, 'devise' => null, 'nom' => ''];
    return ['prix' => round($d['price'] / 100, 2), 'dispo' => !empty($d['available']) ? 1 : 0, 'devise' => 'EUR', 'nom' => (string)($d['title'] ?? '')];
}

// Le code modèle apparaît-il sur la page ? (sinon le lien mène peut-être à une autre montre)
function veille_code_present(string $page, ?string $modele): ?bool {
    if (!$modele) return null;
    $plat = fn($t) => preg_replace('/[^a-z0-9]/', '', strtolower($t));
    return str_contains($plat($page), $plat($modele));
}

// Lit une montre chez son fournisseur. Renvoie le résultat sans rien modifier dans le catalogue.
// etat : ok | rupture | prix | introuvable | a_verifier | bloque | erreur
function veille_lire_montre(array $m, array $reglage): array {
    $url = $reglage['mode'] === 'shopify' ? rtrim($m['lien'], '/') . '.js' : $m['lien'];
    [$code, $corps, $raison, $delai] = veille_telecharger($url);
    $r = ['http' => $code, 'prix' => null, 'dispo' => null, 'etat' => 'erreur', 'detail' => '', 'passagere' => false, 'delai' => $delai];
    if (in_array($code, [403, 406, 429, 503], true)) return ['etat' => 'bloque', 'detail' => "Le site a refusé la lecture (code $code)."] + $r;
    if (in_array($code, [404, 410], true)) return ['etat' => 'introuvable', 'detail' => "La page de la montre n'existe plus chez le fournisseur (code $code)."] + $r;
    if ($raison !== '') return ['detail' => ucfirst($raison) . '.', 'passagere' => true] + $r;
    if (in_array($code, [500, 502, 504], true)) return ['detail' => "Le site du fournisseur a eu une panne passagère (code $code).", 'passagere' => true] + $r;
    if ($code !== 200) return ['detail' => "Réponse inattendue du site (code $code)."] + $r;
    if ($corps === '') return ['detail' => 'Le site a renvoyé une page vide.', 'passagere' => true] + $r;

    $lu = $reglage['mode'] === 'shopify' ? veille_lire_shopify($corps) : veille_lire_jsonld($corps);
    $r['prix'] = $lu['prix']; $r['dispo'] = $lu['dispo'];
    if ($lu['devise'] && $lu['devise'] !== 'EUR') return ['etat' => 'a_verifier', 'detail' => "Prix affiché en {$lu['devise']}, pas en euros."] + $r;
    if ($lu['prix'] === null && $lu['dispo'] === null) return ['etat' => 'a_verifier', 'detail' => "Prix et disponibilité introuvables sur la page."] + $r;
    if (veille_code_present($corps, $m['modele'] ?? null) === false) return ['etat' => 'a_verifier', 'detail' => "Le code {$m['modele']} n'apparaît pas sur la page : le lien mène peut-être à une autre montre."] + $r;

    $eur = fn($v) => number_format((float)$v, 2, ',', ' ') . ' €';
    $achat = $m['prix_achat'] !== null ? (float)$m['prix_achat'] : null;
    $txt = ($lu['prix'] !== null ? $eur($lu['prix']) : 'prix non affiché') . ($achat !== null ? ' (achat noté : ' . $eur($achat) . ')' : '')
         . ' · ' . ($lu['dispo'] === 1 ? 'en stock' : ($lu['dispo'] === 0 ? 'en rupture' : 'disponibilité inconnue'));
    $etat = $lu['dispo'] === 0 ? 'rupture' : ($lu['prix'] !== null && $achat !== null && abs($lu['prix'] - $achat) >= 0.01 ? 'prix' : 'ok');
    return ['etat' => $etat, 'detail' => $txt] + $r;
}

// Enregistre le résultat d'une lecture + l'historique des changements. Ne touche jamais au catalogue.
function veille_enregistrer_lecture(string $ref, array $avant, array $r): int {
    $chg = 0;
    $hist = db()->prepare('INSERT INTO veille_historique (produit_ref, quoi, avant, apres, cree_le) VALUES (?, ?, ?, ?, ?)');
    $deja = $avant['verifie_le'] !== null;
    if ($r['prix'] !== null && $deja && $avant['prix_fourn'] !== null && abs((float)$avant['prix_fourn'] - $r['prix']) >= 0.01) { $hist->execute([$ref, 'prix', $avant['prix_fourn'], $r['prix'], now()]); $chg++; }
    if ($r['dispo'] !== null && $deja && $avant['dispo_fourn'] !== null && (int)$avant['dispo_fourn'] !== $r['dispo']) { $hist->execute([$ref, 'dispo', $avant['dispo_fourn'], $r['dispo'], now()]); $chg++; }
    if ($r['etat'] === 'introuvable' && $avant['etat'] !== 'introuvable') { $hist->execute([$ref, 'introuvable', $avant['etat'], 'introuvable', now()]); $chg++; }
    if ($r['etat'] === 'bloque') {   // site qui refuse : on garde la dernière lecture valable, on note juste la tentative
        db()->prepare('UPDATE veille_montres SET http = ? WHERE produit_ref = ?')->execute([$r['http'], $ref]);
        return 0;
    }
    db()->prepare('UPDATE veille_montres SET verifie_le = ?, etat = ?, detail = ?, http = ?, prix_fourn = COALESCE(?, prix_fourn), dispo_fourn = COALESCE(?, dispo_fourn),
        introuvable_nuits = CASE WHEN ? = \'introuvable\' THEN introuvable_nuits + 1 WHEN ? = \'erreur\' THEN introuvable_nuits ELSE 0 END WHERE produit_ref = ?')
        ->execute([now(), $r['etat'], mb_substr($r['detail'], 0, 255), $r['http'], $r['prix'], $r['dispo'], $r['etat'], $r['etat'], $ref]);
    return $chg;
}

// ============================================================
//  PROPOSITIONS (onglets Prix, Stock, À vérifier) et décisions de l'équipe
//  Rien n'est appliqué sans un clic : « Appliquer » change le catalogue, « Garder » / « Ignorer »
//  mettent la proposition de côté tant que le fournisseur n'affiche rien de nouveau.
// ============================================================
const VEILLE_ECART_MAX = 0.30;   // au-delà de 30 % d'écart de prix d'un coup : « À vérifier », pas « Prix »

// Toutes les montres en ligne qui ont un lien, avec ce que le script a lu
function veille_montres_lues(): array {
    return db()->query('SELECT p.ref, p.nom, p.img, p.modele, p.prix, p.prix_achat, p.stock, f.nom AS fournisseur, f.couleur, v.*
        FROM produits p JOIN veille_montres v ON v.produit_ref = p.ref' . VEILLE_BIN . ' LEFT JOIN fournisseurs f ON f.id = p.fournisseur_id
        WHERE p.actif = 1 AND v.lien IS NOT NULL AND v.lien <> \'\' ORDER BY p.ref')->fetchAll();
}

function veille_ecart(array $m): ?float {
    if ($m['prix_fourn'] === null || $m['prix_achat'] === null || (float)$m['prix_achat'] <= 0) return null;
    return ((float)$m['prix_fourn'] - (float)$m['prix_achat']) / (float)$m['prix_achat'];
}

// Range chaque montre lue dans le bon onglet
function veille_propositions(): array {
    $o = ['prix' => [], 'stock' => [], 'verifier' => [], 'lues' => 0, 'jamais' => 0];
    foreach (veille_montres_lues() as $m) {
        if ($m['verifie_le'] === null) { $o['jamais']++; continue; }
        $o['lues']++;
        if (in_array($m['etat'], ['a_verifier', 'introuvable', 'erreur'], true)) { $o['verifier'][] = $m; continue; }
        $ecart = veille_ecart($m);
        $garde = $m['prix_ignore'] !== null && $m['prix_fourn'] !== null && abs((float)$m['prix_ignore'] - (float)$m['prix_fourn']) < 0.01;
        if ($ecart !== null && abs($ecart) >= 0.0001 && !$garde) {
            if (abs($ecart) > VEILLE_ECART_MAX) $o['verifier'][] = $m + ['raison' => sprintf("Le prix a bougé de %+d %% d'un coup : à confirmer avant d'appliquer.", round($ecart * 100))];
            else $o['prix'][] = $m;
        }
        if (!$m['verrou'] && $m['dispo_fourn'] !== null && ($m['dispo_ignore'] === null || (int)$m['dispo_ignore'] !== (int)$m['dispo_fourn'])) {
            if ((int)$m['dispo_fourn'] === 0 && (int)$m['stock'] > 0) $o['stock'][] = $m + ['sens' => 'rupture'];
            elseif ((int)$m['dispo_fourn'] === 1 && (int)$m['stock'] <= 0) $o['stock'][] = $m + ['sens' => 'retour'];
        }
    }
    return $o;
}

function veille_noter(string $ref, string $quoi, $avant, $apres, string $par): void {
    db()->prepare('INSERT INTO veille_historique (produit_ref, quoi, avant, apres, cree_le, par) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$ref, $quoi, $avant === null ? null : (string)$avant, $apres === null ? null : (string)$apres, now(), $par === '' ? null : $par]);
}

// Exécute un bouton de la page. Renvoie le message à afficher (ou lève une exception avec le message d'erreur).
function veille_decider(string $action, string $ref, string $par, ?string $prixPerso = null): string {
    $st = db()->prepare('SELECT p.ref, p.nom, p.prix, p.prix_achat, p.stock, v.* FROM produits p JOIN veille_montres v ON v.produit_ref = p.ref' . VEILLE_BIN . ' WHERE p.ref = ? AND p.actif = 1');
    $st->execute([$ref]);
    $m = $st->fetch();
    if (!$m) throw new RuntimeException('Montre introuvable.');
    $nom = nom_court($m['nom']) . " ($ref)";
    $eur = fn($v) => number_format((float)$v, 2, ',', ' ') . ' €';
    switch ($action) {
        case 'prix_appliquer':
            if ($m['prix_fourn'] === null) throw new RuntimeException("Pas de prix lu pour $nom.");
            $achat = (float)$m['prix_fourn']; $vente = prix_site_fcfa($achat);
            db()->prepare('UPDATE produits SET prix_achat = ?, prix = ? WHERE ref = ?')->execute([$achat, $vente, $ref]);
            db()->prepare('UPDATE veille_montres SET prix_ignore = NULL, etat = ? WHERE produit_ref = ?')->execute([(int)$m['dispo_fourn'] === 0 ? 'rupture' : 'ok', $ref]);
            veille_noter($ref, 'prix_applique', $m['prix_achat'] . ' € / ' . $m['prix'] . ' FCFA', $achat . ' € / ' . $vente . ' FCFA', $par);
            journaliser($par, 'catalogue', 'modifiee', $ref, "a appliqué le prix du fournisseur à $nom : achat " . $eur($achat) . ', vente ' . number_format($vente, 0, ',', ' ') . ' FCFA');
            return "Prix appliqué : $nom passe à " . number_format($vente, 0, ',', ' ') . ' FCFA.';
        case 'prix_perso':    // « Mon prix » : nouveau prix d'achat du fournisseur, prix de vente choisi par l'équipe
            if ($m['prix_fourn'] === null) throw new RuntimeException("Pas de prix lu pour $nom.");
            $achat = (float)$m['prix_fourn'];
            $brut = preg_replace('/[\s\x{00A0}\x{202F}.]/u', '', (string)$prixPerso);
            if (!preg_match('/^\d{1,9}$/', $brut)) throw new RuntimeException("Écris ton prix en FCFA, sans lettres (par exemple 89000) pour $nom.");
            $vente = (int)$brut;
            $cout = (int)round(($achat + frais_achat($achat)) * TAUX_EURO);
            if ($vente < $cout) throw new RuntimeException("Prix trop bas pour $nom : il faut au moins " . number_format($cout, 0, ',', ' ') . ' FCFA pour couvrir l\'achat et les frais.');
            db()->prepare('UPDATE produits SET prix_achat = ?, prix = ? WHERE ref = ?')->execute([$achat, $vente, $ref]);
            db()->prepare('UPDATE veille_montres SET prix_ignore = NULL, etat = ? WHERE produit_ref = ?')->execute([(int)$m['dispo_fourn'] === 0 ? 'rupture' : 'ok', $ref]);
            veille_noter($ref, 'prix_perso', $m['prix_achat'] . ' € / ' . $m['prix'] . ' FCFA', $achat . ' € / ' . $vente . ' FCFA', $par);
            journaliser($par, 'catalogue', 'modifiee', $ref, "a mis son propre prix à $nom : achat " . $eur($achat) . ', vente ' . number_format($vente, 0, ',', ' ') . ' FCFA (formule : ' . number_format(prix_site_fcfa($achat), 0, ',', ' ') . ' FCFA)');
            return "Ton prix est appliqué : $nom passe à " . number_format($vente, 0, ',', ' ') . ' FCFA (bénéfice ' . number_format($vente - $cout, 0, ',', ' ') . ' FCFA).';
        case 'prix_garder':
            db()->prepare('UPDATE veille_montres SET prix_ignore = prix_fourn WHERE produit_ref = ?')->execute([$ref]);
            veille_noter($ref, 'prix_garde', $m['prix_achat'], $m['prix_fourn'], $par);
            return "Prix gardé pour $nom : on ne le reproposera que si le fournisseur change encore son prix.";
        case 'stock_appliquer':
            if ($m['dispo_fourn'] === null) throw new RuntimeException("Pas de disponibilité lue pour $nom.");
            $nouveau = (int)$m['dispo_fourn'] === 0 ? 0 : 1;
            db()->prepare('UPDATE produits SET stock = ? WHERE ref = ?')->execute([$nouveau, $ref]);
            veille_noter($ref, 'stock_applique', $m['stock'], $nouveau, $par);
            journaliser($par, 'catalogue', 'modifiee', $ref, ($nouveau ? 'a remis en vente ' : 'a mis en Épuisée ') . "$nom (fournisseur)");
            return $nouveau ? "$nom est de nouveau en vente (stock 1)." : "$nom est maintenant Épuisée sur le site.";
        case 'stock_ignorer':
            db()->prepare('UPDATE veille_montres SET dispo_ignore = dispo_fourn WHERE produit_ref = ?')->execute([$ref]);
            veille_noter($ref, 'stock_ignore', $m['stock'], $m['dispo_fourn'], $par);
            return "Proposition ignorée pour $nom.";
        case 'verrouiller':
        case 'deverrouiller':
            $v = $action === 'verrouiller' ? 1 : 0;
            db()->prepare('UPDATE veille_montres SET verrou = ? WHERE produit_ref = ?')->execute([$v, $ref]);
            veille_noter($ref, $action, null, null, $par);
            return $v ? "$nom est verrouillée : le stock ne sera plus proposé pour elle." : "$nom est déverrouillée.";
        case 'rupture_annuler':   // annule une rupture appliquée la nuit : stock remis, montre verrouillée
            $h = db()->prepare("SELECT avant FROM veille_historique WHERE produit_ref = ? AND quoi = 'rupture_auto' ORDER BY id DESC LIMIT 1");
            $h->execute([$ref]);
            $avant = $h->fetchColumn();
            if ($avant === false) throw new RuntimeException("Aucune rupture automatique à annuler pour $nom.");
            $stock = max(1, (int)$avant);
            db()->prepare('UPDATE produits SET stock = ? WHERE ref = ?')->execute([$stock, $ref]);
            db()->prepare('UPDATE veille_montres SET verrou = 1 WHERE produit_ref = ?')->execute([$ref]);
            veille_noter($ref, 'rupture_annulee', 0, $stock, $par);
            journaliser($par, 'catalogue', 'modifiee', $ref, "a annulé la rupture automatique de $nom (stock remis à $stock, montre verrouillée)");
            return "Rupture annulée : $nom est de nouveau en vente ($stock en stock) et verrouillée.";
        case 'retirer':           // suggestion après plusieurs « page introuvable » : c'est l'équipe qui décide
            db()->prepare('UPDATE produits SET actif = 0 WHERE ref = ?')->execute([$ref]);
            veille_noter($ref, 'retiree', null, null, $par);
            journaliser($par, 'catalogue', 'retiree', $ref, "a retiré « {$m['nom']} » du catalogue (introuvable chez le fournisseur)");
            return "$nom est retirée du site. Tu peux la remettre en ligne depuis le Catalogue.";
        case 'verif_ok':      // « C'est vérifié » : on efface l'alerte jusqu'à la prochaine lecture
            db()->prepare("UPDATE veille_montres SET etat = 'vu', prix_ignore = prix_fourn WHERE produit_ref = ?")->execute([$ref]);
            veille_noter($ref, 'verifie', $m['etat'], null, $par);
            return "Alerte retirée pour $nom.";
    }
    throw new RuntimeException('Action inconnue.');
}

// ============================================================
//  RÈGLES AUTOMATIQUES (étape 5)
//  Ruptures : appliquées la nuit seulement si l'interrupteur est allumé (éteint pendant la semaine d'essai).
//  Chaque rupture appliquée a un bouton « Annuler », qui remet le stock et verrouille la montre.
//  Garde-fou : trop de ruptures d'un coup = probablement un problème chez le fournisseur → rien n'est appliqué.
//  Prix : jamais automatiques.
// ============================================================
const VEILLE_RUPTURES_MAX = 0.20;   // part maximale de montres lues qui passent en rupture la même nuit
const VEILLE_INTROUVABLE_NUITS = 3; // après 3 lectures « page introuvable » de suite, on suggère de retirer la montre

function veille_auto_ruptures(): bool { return reglage('veille_auto_ruptures') === '1'; }

// Montres lues pendant ce passage qui sont en rupture chez le fournisseur mais en vente chez nous
function veille_ruptures_candidates(array $refs): array {
    if (!$refs) return [];
    $in = implode(',', array_fill(0, count($refs), '?'));
    $st = db()->prepare("SELECT p.ref, p.stock FROM produits p JOIN veille_montres v ON v.produit_ref = p.ref" . VEILLE_BIN . "
        WHERE p.ref IN ($in) AND p.actif = 1 AND p.stock > 0 AND v.dispo_fourn = 0 AND v.verrou = 0
          AND (v.dispo_ignore IS NULL OR v.dispo_ignore <> 0)");
    $st->execute(array_values($refs));
    return $st->fetchAll();
}

// Applique les ruptures de la nuit (si autorisé). Renvoie une phrase pour le compte-rendu, ou null.
function veille_appliquer_ruptures(array $refs, int $lues): ?string {
    $cand = veille_ruptures_candidates($refs);
    if (!$cand) return null;
    $n = count($cand);
    if (!veille_auto_ruptures()) return "$n rupture" . ($n > 1 ? 's' : '') . ' à valider (application automatique éteinte)';
    if ($n > max(2, VEILLE_RUPTURES_MAX * $lues)) return "Garde-fou : $n ruptures sur $lues montres lues, rien n'a été appliqué (à vérifier)";
    $maj = db()->prepare('UPDATE produits SET stock = 0 WHERE ref = ? AND stock > 0');
    foreach ($cand as $c) {
        $maj->execute([$c['ref']]);
        veille_noter($c['ref'], 'rupture_auto', $c['stock'], 0, '');
    }
    return "$n rupture" . ($n > 1 ? 's' : '') . ' appliquée' . ($n > 1 ? 's' : '');
}

// Ruptures appliquées automatiquement ces 7 derniers jours et pas encore annulées (onglet Stock)
function veille_ruptures_recentes(): array {
    return db()->query("SELECT h.id AS hid, h.avant, h.cree_le AS applique_le, p.ref, p.nom, p.img, p.stock, p.prix, p.prix_achat, f.nom AS fournisseur, f.couleur, v.*
        FROM veille_historique h JOIN produits p ON p.ref = h.produit_ref" . VEILLE_BIN . " JOIN veille_montres v ON v.produit_ref = p.ref" . VEILLE_BIN . " LEFT JOIN fournisseurs f ON f.id = p.fournisseur_id
        WHERE h.quoi = 'rupture_auto' AND h.cree_le >= '" . date('Y-m-d H:i:s', time() - 7 * 86400) . "' AND p.actif = 1 AND p.stock = 0
          AND NOT EXISTS (SELECT 1 FROM veille_historique h2 WHERE h2.produit_ref = h.produit_ref AND h2.id > h.id AND h2.quoi IN ('rupture_annulee', 'stock_applique'))
        ORDER BY h.id DESC")->fetchAll();
}

// Montres en vente sans lien (celles qu'on doit encore remplir).
// Une montre épuisée sans lien est normale (plus vendue chez le fournisseur) : si elle revient en stock, elle revient ici.
function veille_liens_a_remplir(): array {
    return db()->query("SELECT p.ref, p.nom FROM produits p LEFT JOIN veille_montres v ON v.produit_ref = p.ref" . VEILLE_BIN . "
        WHERE p.actif = 1 AND p.stock > 0 AND (v.lien IS NULL OR v.lien = '') ORDER BY p.ref")->fetchAll();
}

// ============================================================
//  NOTIFICATIONS (téléphones des deux admins, choix « Fournisseurs » de chaque appareil, heures calmes respectées)
// ============================================================
$GLOBALS['veille_sans_notif'] = false;   // essais : on affiche la notification au lieu de l'envoyer

function veille_notifier(string $titre, string $corps, string $url, string $tag): void {
    if (!empty($GLOBALS['veille_sans_notif'])) { echo "    [notification non envoyée] $titre — $corps ($url)\n"; return; }
    if (!vapid_cles()) return;
    $abonnes = db()->query('SELECT * FROM abonnements_push')->fetchAll();
    try { notifier($abonnes, 'fournisseurs', ['title' => $titre, 'body' => $corps, 'tag' => $tag, 'renotify' => true, 'url' => $url]); }
    catch (Throwable $e) { error_log('Push fournisseurs : ' . $e->getMessage()); }
}

// Clés des propositions en attente (pour savoir ce qui est nouveau après un passage)
function veille_cles_propositions(array $p): array {
    $k = [];
    foreach (['prix', 'stock', 'verifier'] as $o) foreach ($p[$o] as $m) $k[] = "$o:{$m['ref']}";
    return $k;
}

// Ce qui reste à traiter dans les onglets Prix, Stock et À vérifier
function veille_a_traiter(?array $p = null): array {
    $p ??= veille_propositions();
    $n = ['prix' => count($p['prix']), 'stock' => count($p['stock']), 'verifier' => count($p['verifier'])];
    return $n + ['total' => array_sum($n), 'onglet' => $n['prix'] ? 'prix' : ($n['stock'] ? 'stock' : 'verifier')];
}
// « 4 prix à changer · 7 stocks à revoir · 31 à vérifier » (les trois chiffres, même à 0)
function veille_texte_a_traiter(array $n): string {
    return $n['prix'] . ' prix à changer · ' . $n['stock'] . ' stock' . ($n['stock'] > 1 ? 's' : '') . ' à revoir · ' . $n['verifier'] . ' à vérifier';
}

// Après le passage : y a-t-il du nouveau à valider ? La nuit, le bilan est gardé pour 7 h (personne ne valide à 2 h du matin) ;
// pour un essai à la main, il part tout de suite.
function veille_notifier_passage(array $clesAvant, ?string $regles, bool $pourLeMatin = false): void {
    $p = veille_propositions();
    $nouvelles = array_diff(veille_cles_propositions($p), $clesAvant);
    $auto = $regles && (str_contains($regles, 'appliquée') || str_starts_with($regles, 'Garde-fou'));
    if (!$nouvelles && !$auto) { if ($pourLeMatin) reglage('veille_bilan', '{}'); return; }
    // le lien ouvre l'onglet de la première nouveauté (prix, puis stock, puis à vérifier)
    $onglets = array_map(fn($k) => explode(':', $k)[0], $nouvelles);
    $premier = in_array('prix', $onglets, true) ? 'prix' : (in_array('stock', $onglets, true) || $auto ? 'stock' : 'verifier');
    $nb = count($nouvelles);
    $titre = $nb ? "Fournisseurs : $nb nouveauté" . ($nb > 1 ? 's' : '') . ' à valider' : 'Fournisseurs : ' . lcfirst($regles);
    $bilan = ['titre' => $titre, 'onglet' => $premier, 'regles' => $auto ? $regles : null];
    if ($pourLeMatin) { reglage('veille_bilan', json_encode($bilan)); return; }
    veille_envoyer_bilan($bilan, $p);
}
function veille_envoyer_bilan(array $bilan, ?array $p = null): bool {
    $n = veille_a_traiter($p);
    if (!$n['total'] && !$bilan['regles']) return false;   // tout a déjà été traité : rien à annoncer
    $corps = 'Vérification de la nuit terminée · ' . veille_texte_a_traiter($n) . ($bilan['regles'] ? ' · ' . $bilan['regles'] : '');
    veille_notifier($bilan['titre'], $corps, 'veille.php?o=' . $bilan['onglet'], 'pf-fournisseurs');
    return true;
}

// ============================================================
//  NOTIFICATIONS DE LA JOURNÉE (heure de Libreville), une fois par heure au plus :
//    7 h       : bilan de la nuit (+ rappel des liens manquants tous les 2 jours)
//    8 h–20 h  : rappel « pas encore tout traité », s'il reste quelque chose
//    21 h      : alerte « prochaine vérification dans 3 h »
//    22 h      : dernière alerte « prochaine vérification dans 2 h » (avant les heures calmes de 23 h, où rien ne sonne)
//    23 h–6 h  : rien (heures calmes ; la nuit, on vérifie)
//  Toutes ont la même étiquette : chaque notification remplace la précédente sur le téléphone.
// ============================================================
const VEILLE_HEURE_BILAN = 7;
const VEILLE_HEURES_RAPPEL = [8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20];
const VEILLE_HEURES_ALERTE = [21 => 3, 22 => 2];   // heure => heures restantes avant la vérification de minuit

function veille_notifs_journee(?int $maintenant = null): string {
    $t = $maintenant ?? time();
    $h = (int)date('G', $t);
    $creneau = date('Y-m-d H', $t);
    if (reglage('veille_notif_creneau') === $creneau) return "Notification de {$h} h déjà faite : rien à faire.";
    $faire = $h === VEILLE_HEURE_BILAN || in_array($h, VEILLE_HEURES_RAPPEL, true) || isset(VEILLE_HEURES_ALERTE[$h]);
    if (!$faire) return "Rien à envoyer à {$h} h.";
    reglage('veille_notif_creneau', $creneau);   // noté avant l'envoi : jamais deux fois dans la même heure

    if ($h === VEILLE_HEURE_BILAN) {
        $msg = [];
        $bilan = json_decode(reglage('veille_bilan') ?? '', true);
        reglage('veille_bilan', '{}');
        $msg[] = !empty($bilan['titre']) && veille_envoyer_bilan($bilan) ? 'Bilan de la nuit envoyé.' : 'Pas de bilan à envoyer (rien de nouveau cette nuit, ou déjà traité).';
        if ($r = veille_rappel_liens()) $msg[] = ucfirst($r) . '.';
        return implode(' ', $msg);
    }
    $n = veille_a_traiter();
    if (!$n['total']) return "Tout est traité : pas de notification à {$h} h.";
    $lien = 'veille.php?o=' . $n['onglet'];
    if (isset(VEILLE_HEURES_ALERTE[$h])) {
        $reste = VEILLE_HEURES_ALERTE[$h];
        veille_notifier("Attention : prochaine vérification dans $reste h", 'Faites-les avant minuit : ' . veille_texte_a_traiter($n), $lien, 'pf-fournisseurs');
        return "Alerte de {$h} h envoyée ({$n['total']} à traiter).";
    }
    veille_notifier('Fournisseurs : pas encore tout traité', $n['total'] . ' changement' . ($n['total'] > 1 ? 's' : '') . ' à faire sur vos montres : ' . veille_texte_a_traiter($n), $lien, 'pf-fournisseurs');
    return "Rappel de {$h} h envoyé ({$n['total']} à traiter).";
}

// Rappel tous les 2 jours tant que des montres en vente n'ont pas leur lien (les épuisées ne comptent pas)
const VEILLE_RAPPEL_LIENS = 2 * 86400;
function veille_rappel_liens(): ?string {
    $l = veille_liens_a_remplir();
    if (!$l) return null;
    $dernier = (int)(reglage('veille_rappel_liens') ?? 0);
    if (time() - $dernier < VEILLE_RAPPEL_LIENS - 3600) return null;   // marge d'une heure : le Cron ne tombe jamais pile à la même seconde
    $n = count($l);
    $exemples = implode(', ', array_map(fn($m) => $m['ref'], array_slice($l, 0, 3))) . ($n > 3 ? '…' : '');
    veille_notifier("Fournisseurs : $n montre" . ($n > 1 ? 's' : '') . ' sans lien', ($n > 1 ? "À compléter pour qu'elles soient surveillées : " : "À compléter pour qu'elle soit surveillée : ") . $exemples, 'veille.php?o=liens', 'pf-fournisseurs-liens');
    reglage('veille_rappel_liens', (string)time());
    return "rappel liens envoyé ($n)";
}
