<?php
// ============================================================
//  VISITES DU SITE (page Admin → Visites)
//  · Aucun cookie et rien de gardé dans le navigateur. L'adresse IP n'est jamais enregistrée.
//  · Pour ne pas compter deux fois la même personne dans la journée, on calcule une empreinte (IP + navigateur)
//    avec une clé secrète tirée au hasard chaque jour. Le lendemain, la clé et les empreintes sont effacées :
//    il ne reste que des nombres. Une personne qui revient le lendemain compte donc pour une nouvelle visite.
//  · La clé du jour est dans data/ (dossier fermé au public), pas dans la base : elle n'est jamais dans une sauvegarde.
//  · Le comptage part du navigateur (assets/js/visites.js) : la plupart des robots ne l'exécutent pas.
// ============================================================

const VISITES_CLE = __DIR__ . '/../data/visites-cle.php';
const VISITES_JOURS = 395;             // les statistiques sont effacées après 13 mois
const VISITES_MAX_IP = 200;            // nouvelles visites par heure et par connexion (au-delà : robot)
const VISITES_ORIGINES = ['instagram' => 'Instagram', 'whatsapp' => 'WhatsApp', 'google' => 'Google', 'facebook' => 'Facebook', 'tiktok' => 'TikTok', 'autre' => 'Autres sites', 'direct' => 'Lien direct'];

// Clé secrète du jour. À chaque nouveau jour : nouvelle clé, et les empreintes de la veille sont effacées.
function visites_cle_du_jour(): ?string {
    $f = @fopen(VISITES_CLE, 'c+');
    if (!$f || !flock($f, LOCK_EX)) return null;
    $jour = date('Y-m-d');
    $cle = null;
    if (preg_match('/^<\?php exit; \/\/ (\d{4}-\d{2}-\d{2}) ([0-9a-f]{64})$/', trim((string)stream_get_contents($f)), $m) && $m[1] === $jour) $cle = $m[2];
    else {
        db()->prepare('UPDATE visites SET empreinte = NULL, refs = NULL WHERE jour < ? AND empreinte IS NOT NULL')->execute([$jour]);
        $limite = date('Y-m-d', strtotime('-' . VISITES_JOURS . ' days'));
        db()->prepare('DELETE FROM visites WHERE jour < ?')->execute([$limite]);
        db()->prepare('DELETE FROM visites_montres WHERE jour < ?')->execute([$limite]);
        $cle = bin2hex(random_bytes(32));
        rewind($f);
        if (!ftruncate($f, 0) || !fwrite($f, "<?php exit; // $jour $cle") || !fflush($f)) $cle = null;
    }
    flock($f, LOCK_UN);
    fclose($f);
    return $cle;
}

function visites_robot(string $ua): bool {
    return $ua === '' || (bool)preg_match('/bot\b|bot[\/;_-]|crawl|spider|slurp|headless|lighthouse|pagespeed|facebookexternalhit|preview|curl|wget|python|java\/|httpclient|axios|phantom|monitor/i', $ua);
}

// D'où vient la visite : lien spécial (?src=instagram), navigateur intégré d'une application, puis site précédent
function visites_origine(string $src, string $venuDe, string $ua): string {
    $alias = ['ig' => 'instagram', 'insta' => 'instagram', 'wa' => 'whatsapp', 'fb' => 'facebook'];
    $src = strtolower(trim($src));
    $src = $alias[$src] ?? $src;
    if ($src !== 'direct' && isset(VISITES_ORIGINES[$src])) return $src;
    if (str_contains($ua, 'Instagram')) return 'instagram';
    if (preg_match('/FBAN|FBAV/', $ua)) return 'facebook';
    if (preg_match('/musical_ly|BytedanceWebview|TikTok/i', $ua)) return 'tiktok';
    $h = strtolower(trim($venuDe));
    if ($h === '' || !preg_match('/^[a-z0-9.-]{1,190}$/', $h)) return 'direct';
    $chezNous = strtolower((string)parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
    if ($h === $chezNous || $h === "www.$chezNous") return 'direct';
    return match (true) {
        (bool)preg_match('/(^|\.)instagram\.com$/', $h) => 'instagram',
        (bool)preg_match('/(^|\.)(whatsapp\.com|wa\.me|wl\.co)$|^com\.whatsapp/', $h) => 'whatsapp',
        (bool)preg_match('/(^|\.)google\.[a-z.]{2,6}$|^com\.google\./', $h) => 'google',
        (bool)preg_match('/(^|\.)(facebook\.com|fb\.com|fb\.me)$/', $h) => 'facebook',
        (bool)preg_match('/(^|\.)tiktok\.com$/', $h) => 'tiktok',
        default => 'autre',
    };
}

// Références envoyées par le navigateur : seulement des montres en vente
function visites_refs(string $liste): array {
    $l = array_slice(array_unique(array_filter(explode(',', substr($liste, 0, 6000)), fn($r) => preg_match('/^[A-Z0-9-]{2,20}$/', $r))), 0, 400);
    if (!$l) return [];
    static $ok = null;
    $ok ??= array_flip(db()->query('SELECT ref FROM produits WHERE actif = 1')->fetchAll(PDO::FETCH_COLUMN));
    return array_values(array_filter($l, fn($r) => isset($ok[$r])));
}

// Enregistre une visite, ou complète celle du jour. $d : src, de (site précédent), v (montres vues), c (montres choisies), k (coffret prêt choisi)
function visites_noter(array $d): void {
    $txt = fn(string $k) => is_string($d[$k] ?? null) ? $d[$k] : '';
    $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 400);
    if (visites_robot($ua) || !($cle = visites_cle_du_jour())) return;
    $jour = date('Y-m-d');
    $emp = hash_hmac('sha256', ip() . '|' . $ua, $cle);
    $vues = visites_refs($txt('v'));
    $choix = visites_refs($txt('c'));
    $origine = visites_origine($txt('src'), $txt('de'), $ua);

    $lire = db()->prepare('SELECT id, origine, refs FROM visites WHERE jour = ? AND empreinte = ?');
    $lire->execute([$jour, $emp]);
    if (!($visite = $lire->fetch())) {
        $qui = 'visite:' . substr(hash_hmac('sha256', ip(), $cle), 0, 32);
        if (trop_de_tentatives($qui, VISITES_MAX_IP, 3600)) return;
        noter_tentative($qui);
        try {
            db()->prepare('INSERT INTO visites (jour, empreinte, origine, mobile) VALUES (?, ?, ?, ?)')
                ->execute([$jour, $emp, $origine, preg_match('/Mobi|Android|iPhone/', $ua) ? 1 : 0]);
        } catch (PDOException $e) { if ($e->getCode() !== '23000') throw $e; }   // déjà créée par un envoi simultané
        $lire->execute([$jour, $emp]);
        $visite = $lire->fetch();
        if (!$visite) return;
    }

    // chaque montre compte une seule fois par visite, même si la page est rechargée
    $deja = json_decode((string)$visite['refs'], true) ?: ['v' => [], 'c' => []];
    $vues = array_diff(array_unique([...$vues, ...$choix]), $deja['v']);   // une montre choisie a forcément été vue
    $choix = array_diff($choix, $deja['c']);
    foreach (array_unique([...$vues, ...$choix]) as $r) {
        $n = [in_array($r, $vues, true) ? 1 : 0, in_array($r, $choix, true) ? 1 : 0];
        $maj = db()->prepare('UPDATE visites_montres SET vues = vues + ?, choix = choix + ? WHERE jour = ? AND ref = ?');
        $maj->execute([...$n, $jour, $r]);
        if (!$maj->rowCount()) {
            try { db()->prepare('INSERT INTO visites_montres (vues, choix, jour, ref) VALUES (?, ?, ?, ?)')->execute([...$n, $jour, $r]); }
            catch (PDOException $e) { if ($e->getCode() !== '23000') throw $e; $maj->execute([...$n, $jour, $r]); }
        }
    }
    $o = $visite['origine'] === 'direct' ? $origine : $visite['origine'];   // la première origine connue est gardée
    $refs = ['v' => array_values([...$deja['v'], ...$vues]), 'c' => array_values([...$deja['c'], ...$choix])];
    if ($o !== $visite['origine'] || $vues || $choix || $txt('k') === '1')
        db()->prepare('UPDATE visites SET origine = ?, refs = ?, a_vu = CASE WHEN ? = 1 THEN 1 ELSE a_vu END, a_choisi = CASE WHEN ? = 1 THEN 1 ELSE a_choisi END WHERE id = ?')
            ->execute([$o, json_encode($refs), $refs['v'] || $txt('k') === '1' ? 1 : 0, $refs['c'] || $txt('k') === '1' ? 1 : 0, $visite['id']]);
}

// Tous les chiffres de la page Admin → Visites pour les $jours derniers jours (aujourd'hui compris)
function visites_stats(int $jours): array {
    visites_cle_du_jour();   // efface les empreintes de la veille si aucune visite ne l'a encore fait
    $un = function (string $sql, array $a) { $st = db()->prepare($sql); $st->execute($a); return $st; };
    $fin = date('Y-m-d');
    $debut = date('Y-m-d', strtotime('-' . ($jours - 1) . ' days'));
    $premier = db()->query('SELECT MIN(jour) FROM visites')->fetchColumn() ?: null;

    $t = $un('SELECT COUNT(*) total, COALESCE(SUM(mobile), 0) mobile, COALESCE(SUM(a_vu), 0) vu, COALESCE(SUM(a_choisi), 0) choisi FROM visites WHERE jour BETWEEN ? AND ?', [$debut, $fin])->fetch();
    $s = array_map('intval', $t) + ['debut' => $debut, 'fin' => $fin, 'premier' => $premier, 'evolution' => null];

    // comparaison avec la période d'avant, seulement si elle a été comptée en entier
    $avant = [date('Y-m-d', strtotime('-' . (2 * $jours - 1) . ' days')), date('Y-m-d', strtotime("-$jours days"))];
    if ($premier && $premier < $avant[0]) {
        $n = (int)$un('SELECT COUNT(*) FROM visites WHERE jour BETWEEN ? AND ?', $avant)->fetchColumn();
        if ($n) $s['evolution'] = (int)round(($s['total'] - $n) * 100 / $n);
    }

    $parJour = $un('SELECT jour, COUNT(*) n FROM visites WHERE jour BETWEEN ? AND ? GROUP BY jour', [$debut, $fin])->fetchAll(PDO::FETCH_KEY_PAIR);
    $s['jours'] = [];
    for ($i = $jours - 1; $i >= 0; $i--) { $j = date('Y-m-d', strtotime("-$i days")); $s['jours'][$j] = (int)($parJour[$j] ?? 0); }
    $s['origines'] = array_map('intval', $un('SELECT origine, COUNT(*) n FROM visites WHERE jour BETWEEN ? AND ? GROUP BY origine ORDER BY n DESC', [$debut, $fin])->fetchAll(PDO::FETCH_KEY_PAIR));

    // commandes reçues (message WhatsApp arrivé, non annulées), depuis le début du comptage
    $s['commandes'] = 0;
    $cmd = [];
    if ($premier) foreach ($un("SELECT ref, montres FROM commandes WHERE etat NOT IN ('attente', 'annulee') AND cree_le >= ?", [max($debut, $premier) . ' 00:00:00']) as $c) {
        $s['commandes']++;
        foreach (array_unique(array_filter(explode(',', (string)($c['montres'] ?: $c['ref'])))) as $r) $cmd[$r] = ($cmd[$r] ?? 0) + 1;
    }

    $m = $un('SELECT ref, SUM(vues) vues, SUM(choix) choix FROM visites_montres WHERE jour BETWEEN ? AND ? GROUP BY ref ORDER BY vues DESC, choix DESC, ref', [$debut, $fin])->fetchAll();
    $s['vues'] = (int)array_sum(array_column($m, 'vues'));
    $taux = $s['vues'] ? array_sum(array_column($m, 'choix')) / $s['vues'] : 0;
    $infos = [];
    foreach (db()->query('SELECT ref, nom, img, prix, actif FROM produits') as $p) $infos[$p['ref']] = $p;
    $s['montres'] = array_map(fn($x) => [
        'ref' => $x['ref'], 'vues' => (int)$x['vues'], 'choix' => (int)$x['choix'], 'commandes' => $cmd[$x['ref']] ?? 0, 'p' => $infos[$x['ref']] ?? null,
        // vue au moins 30 fois, et choisie deux fois moins souvent que la moyenne des montres
        'a_revoir' => $x['vues'] >= 30 && $taux > 0 && $x['choix'] / $x['vues'] < $taux / 2 && !isset($cmd[$x['ref']]),
    ], array_slice($m, 0, 10));
    return $s;
}
