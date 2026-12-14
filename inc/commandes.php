<?php
// ============================================================
//  SUIVI DES COMMANDES
//  attente   : le client a ouvert WhatsApp, message pas encore reçu (invisible dans le tableau de bord)
//  recue     : vous avez reçu le message et validé le n° de commande (pas encore encaissée)
//  payee     : l'argent est encaissé (passage obligatoire avant la suite)
//  traitement: la montre est en préparation
//  expedition: la montre est en cours d'expédition
//  terminee  : livrée, commande terminée
//  annulee   : le client s'est désisté
// ============================================================

const ETATS = [
    'recue'      => ['Reçue', 'Commandes reçues'],
    'payee'      => ['Payée', 'Payées'],
    'traitement' => ['En cours de traitement', 'En cours de traitement'],
    'expedition' => ["En cours d'expédition", "En cours d'expédition"],
    'terminee'   => ['Terminée', 'Terminées'],
    'annulee'    => ['Annulée', 'Annulées'],
];

// Les étapes dans l'ordre, et la colonne qui garde la date de chacune
const ETAPES = ['recue', 'payee', 'traitement', 'expedition', 'terminee'];
const DATE_ETAPE = ['recue' => 'valide_le', 'payee' => 'paye_le', 'traitement' => 'traitement_le', 'expedition' => 'expedie_le', 'terminee' => 'termine_le'];

// Ce que voit le client (page « Mes commandes » et messages WhatsApp)
const ETAPES_CLIENT = [
    'recue'      => 'Commande reçue',
    'payee'      => 'Commande confirmée',
    'traitement' => 'En cours de traitement',
    'expedition' => 'Commande expédiée',
    'terminee'   => 'Commande livrée',
];
const ETATS_CLIENT = [
    'attente'    => 'Envoyez le message WhatsApp pour confirmer',
    'recue'      => 'Commande reçue',
    'payee'      => 'Commande confirmée',
    'traitement' => 'En cours de traitement',
    'expedition' => 'Commande expédiée',
    'terminee'   => 'Commande livrée',
    'annulee'    => 'Commande annulée',
];

function numero_commande(int $id): string { return 'CMD-' . (1000 + $id); }

// Position d'une étape (attente = -1, annulee = -2)
function rang_etape(string $etat): int {
    if ($etat === 'attente') return -1;
    $i = array_search($etat, ETAPES, true);
    return $i === false ? -2 : $i;
}

// Étapes possibles depuis l'état actuel : on avance ou on recule d'une seule étape.
// Une commande « Reçue » n'est pas encaissée : elle doit passer par « Payée ».
function etapes_possibles(array $cmd): array {
    $avant = $cmd['etat'];
    if ($avant === 'attente') return ['recue', 'annulee'];
    if ($avant === 'annulee') return [$cmd['paye_le'] ? 'payee' : 'recue'];
    $i = rang_etape($avant);
    $ok = [];
    if (isset(ETAPES[$i + 1])) $ok[] = ETAPES[$i + 1];
    if ($i > 0) $ok[] = ETAPES[$i - 1];
    if ($avant !== 'terminee') $ok[] = 'annulee';
    return $ok;
}

// ---------- stock ----------
// Montres d'une commande : colonne « montres » (« PF-H-001,PF-F-002 »), sinon la référence d'une montre seule
function refs_commande(array $cmd): array {
    $m = (string)($cmd['montres'] ?? '');
    if ($m === '' && str_starts_with((string)$cmd['ref'], 'PF-')) $m = $cmd['ref'];
    return array_values(array_filter(array_map('trim', explode(',', $m))));
}

// Noms des montres de la liste qui n'ont plus de stock
function stock_manquant(array $refs): array {
    if (!$refs) return [];
    $st = db()->prepare('SELECT nom FROM produits WHERE ref IN (' . implode(',', array_fill(0, count($refs), '?')) . ') AND stock <= 0');
    $st->execute($refs);
    return array_map(fn($n) => '« ' . nom_court($n) . ' »', $st->fetchAll(PDO::FETCH_COLUMN));
}

// Retire (-1) ou rend (+1) une pièce de chaque montre ; note dans l'historique quand une montre tombe à 0
function bouger_stock(array $refs, int $delta, string $par): void {
    foreach ($refs as $ref) {
        db()->prepare('UPDATE produits SET stock = CASE WHEN stock + ? < 0 THEN 0 ELSE stock + ? END WHERE ref = ?')->execute([$delta, $delta, $ref]);
        $st = db()->prepare('SELECT nom, stock FROM produits WHERE ref = ?');
        $st->execute([$ref]);
        $p = $st->fetch();
        if ($p && $delta < 0 && (int)$p['stock'] === 0) journaliser($par, 'catalogue', 'epuisee', $ref, "« {$p['nom']} » est épuisée : dernière pièce vendue");
        if ($p && $delta > 0 && (int)$p['stock'] === 1) journaliser($par, 'catalogue', 'remise', $ref, "« {$p['nom']} » est de nouveau disponible (commande annulée)");
    }
}

// Change l'étape d'une commande. Renvoie un message d'erreur ou null.
// $wa (sortie) : 'envoye' si le client sans compte a été prévenu automatiquement, 'a_faire' s'il faut le prévenir à la main.
function changer_etat(int $id, string $etat, string $par, ?string &$wa = null): ?string {
    $wa = null;
    if (!isset(ETATS[$etat])) return 'Étape inconnue.';
    $st = db()->prepare('SELECT * FROM commandes WHERE id = ?');
    $st->execute([$id]);
    $cmd = $st->fetch();
    if (!$cmd) return 'Commande introuvable.';
    $avant = $cmd['etat'];
    if ($avant === $etat) return null;
    if (!in_array($etat, etapes_possibles($cmd), true)) {
        if ($avant === 'recue' && rang_etape($etat) > 1) return "{$cmd['numero']} n'est pas encore encaissée : marquez-la d'abord « Payée ».";
        return "Impossible de passer {$cmd['numero']} de « " . (ETATS[$avant][0] ?? $avant) . " » à « " . ETATS[$etat][0] . " » directement.";
    }

    // Stock : retiré dès que la commande est payée (ou plus loin), rendu si elle revient avant ou est annulée
    $refs = refs_commande($cmd);
    $doitRetirer = $etat !== 'annulee' && rang_etape($etat) >= rang_etape('payee');
    $retire = (int)($cmd['stock_retire'] ?? 0) === 1;
    if ($doitRetirer && !$retire && ($manque = stock_manquant($refs)))
        return "Plus de stock pour " . implode(', ', $manque) . " : ajoutez des pièces dans le Catalogue, ou annulez {$cmd['numero']}.";

    $avance = $avant !== 'annulee' && $etat !== 'annulee' && rang_etape($etat) > rang_etape($avant);
    $champs = ['etat = ?', 'maj_le = ?', 'par = ?'];
    $vals = [$etat, now(), $par];
    if ($etat !== 'annulee') {
        // date de l'étape atteinte (gardée si on revient sur une étape déjà datée)
        $col = DATE_ETAPE[$etat];
        $champs[] = "$col = COALESCE($col, ?)"; $vals[] = now();
        // on efface les dates des étapes suivantes : elles seront redatées quand on y repassera
        foreach (ETAPES as $i => $e) if ($i > rang_etape($etat)) $champs[] = DATE_ETAPE[$e] . ' = NULL';
    }
    if ($doitRetirer !== $retire) { $champs[] = 'stock_retire = ?'; $vals[] = $doitRetirer ? 1 : 0; }
    $vals[] = $id;
    db()->prepare('UPDATE commandes SET ' . implode(', ', $champs) . ' WHERE id = ?')->execute($vals);
    if ($doitRetirer && !$retire) bouger_stock($refs, -1, $par);
    elseif (!$doitRetirer && $retire) bouger_stock($refs, +1, $par);

    // Historique, en mots simples
    $n = $cmd['numero']; $prix = fcfa((int)$cmd['prix']); $quoi = "{$cmd['produit']} · $prix";
    $details = ['avant' => $avant, 'apres' => $etat];
    if ($avant === 'attente' && $etat === 'recue')  { $code = 'valide';    $txt = "a validé la commande $n ($quoi)"; }
    elseif ($etat === 'annulee')                    { $code = 'annulee';   $txt = "a annulé la commande $n ($quoi)"; }
    elseif ($avant === 'annulee')                   { $code = 'restauree'; $txt = "a restauré la commande $n (« " . ETATS[$etat][0] . " »)"; }
    elseif (!$avance) {
        $code = 'retour';
        if ($avant === 'payee') { $txt = "a annulé l'encaissement de $n ($prix) : retour en « Reçue »"; $details['montant'] = -(int)$cmd['prix']; }
        else $txt = "a remis $n en « " . ETATS[$etat][0] . " » (au lieu de « " . (ETATS[$avant][0] ?? $avant) . " »)";
    }
    elseif ($etat === 'payee')                      { $code = 'payee';      $txt = "a encaissé $n : $prix ({$cmd['produit']})"; $details['montant'] = (int)$cmd['prix']; }
    elseif ($etat === 'traitement')                 { $code = 'traitement'; $txt = "a lancé le traitement de $n ($quoi)"; }
    elseif ($etat === 'expedition')                 { $code = 'expedition'; $txt = "a mis $n en expédition ($quoi)"; }
    elseif ($etat === 'terminee')                   { $code = 'terminee';   $txt = "a terminé la commande $n : livrée ($quoi)"; }
    else                                            { $code = $etat;        $txt = "a passé $n en « " . ETATS[$etat][0] . " »"; }

    // Client sans compte : on le prévient sur WhatsApp de chaque nouvelle étape
    if (in_array($etat, ETAPES, true)) {
        $prevenu = true;
        if ($avance && !$cmd['client_id']) {
            $prevenu = wa_envoyer_etape($cmd, $etat);
            $wa = $prevenu ? 'envoye' : 'a_faire';
            if ($prevenu) $details['whatsapp'] = 'envoyé';
        }
        // retour en arrière, restauration ou client avec compte : rien à envoyer
        if ($prevenu) db()->prepare('UPDATE commandes SET wa_etape = ? WHERE id = ?')->execute([$etat, $id]);
    }

    journaliser($par, 'commande', $code, $n, $txt, $details);
    return null;
}

// Valider une commande à partir du n° reçu sur WhatsApp (CMD-1042, 1042, cmd 1042…)
function valider_numero(string $saisie, string $par, ?string &$wa = null): array {
    if (!preg_match('/(\d{3,})/', $saisie, $m)) return ['err' => 'Tapez le numéro reçu dans le message, par exemple CMD-1042.'];
    $id = (int)$m[1] - 1000;
    $st = db()->prepare('SELECT * FROM commandes WHERE id = ?');
    $st->execute([$id]);
    $c = $st->fetch();
    if (!$c) return ['err' => 'Aucune commande ne porte le numéro ' . numero_commande(max(0, $id)) . '.'];
    if ($c['etat'] !== 'attente') return ['err' => $c['numero'] . ' est déjà dans le tableau (« ' . (ETATS[$c['etat']][0] ?? $c['etat']) . ' »).', 'id' => $id];
    changer_etat($id, 'recue', $par, $wa);
    return ['ok' => $c['numero'] . ' validée : elle est dans « Commandes reçues ».', 'id' => $id];
}

// Toutes les données du tableau de bord (utilisées par la page et par la mise à jour en direct)
function donnees_tableau(): array {
    // ménage : les demandes jamais confirmées disparaissent au bout de 30 jours
    if (random_int(1, 30) === 1) {
        db()->prepare("DELETE FROM commandes WHERE etat = 'attente' AND cree_le < ?")->execute([date('Y-m-d H:i:s', time() - 30 * 86400)]);
        // politique de confidentialité : les commandes terminées ou annulées sont gardées 3 ans
        db()->prepare("DELETE FROM commandes WHERE etat IN ('terminee', 'annulee') AND COALESCE(maj_le, cree_le) < ?")->execute([date('Y-m-d H:i:s', strtotime('-3 years'))]);
    }

    $rows = db()->query("SELECT o.id, o.numero, o.ref, o.produit, o.prix, o.etat, o.cree_le, o.maj_le, o.par, o.client_id,
            o.valide_le, o.paye_le, o.traitement_le, o.expedie_le, o.termine_le, o.tel AS tel_cmd, o.nom_client, o.quartier_client, o.wa_etape, o.montres,
            c.nom, c.telephone, c.quartier, p.img
        FROM commandes o
        LEFT JOIN clients c ON c.id = o.client_id
        LEFT JOIN produits p ON p.ref = o.ref
        WHERE o.etat <> 'attente'
        ORDER BY COALESCE(o.maj_le, o.cree_le) DESC, o.id DESC LIMIT 300")->fetchAll();

    // Fournisseur de chaque montre (pastille + « À commander chez ») : admin seulement
    $fourn = [];
    foreach (db()->query('SELECT p.ref, p.nom, p.modele, f.nom AS fnom, f.couleur FROM produits p LEFT JOIN fournisseurs f ON f.id = p.fournisseur_id') as $m)
        $fourn[$m['ref']] = ['ref' => $m['ref'], 'nom' => nom_court($m['nom']), 'modele' => $m['modele'], 'fournisseur' => $m['fnom'], 'couleur' => $m['couleur']];

    $cmd = [];
    foreach ($rows as $r) {
        $refs = array_filter(explode(',', (string)$r['montres'])) ?: [$r['ref']];
        $achat = array_values(array_map(fn($ref) => $fourn[$ref] ?? ['ref' => $ref, 'nom' => $ref, 'modele' => null, 'fournisseur' => null, 'couleur' => null], $refs));
        $invite = !$r['client_id'];
        $tel = $r['tel_cmd'] ?: $r['telephone'];
        // Client sans compte pas encore prévenu de l'étape actuelle : bouton WhatsApp avec le message prêt
        $wa = $invite && in_array($r['etat'], ETAPES, true) && $r['wa_etape'] !== $r['etat'] ? wa_lien_client($tel, wa_message_etape($r, $r['etat'])) : null;
        $cmd[] = [
            'id' => (int)$r['id'], 'numero' => $r['numero'], 'produit' => $r['produit'], 'ref' => $r['ref'], 'prix' => (int)$r['prix'],
            'etat' => $r['etat'], 'img' => $r['img'], 'invite' => $invite,
            'client' => $r['nom'] ?: $r['nom_client'], 'tel' => $tel, 'tel_lisible' => $tel ? tel_lisible($tel) : null, 'quartier' => $r['quartier'] ?: $r['quartier_client'],
            'cree' => $r['cree_le'], 'maj' => $r['maj_le'], 'par' => $r['par'],
            'valide' => $r['valide_le'], 'paye' => $r['paye_le'], 'traitement' => $r['traitement_le'], 'expedie' => $r['expedie_le'], 'termine' => $r['termine_le'],
            'wa' => $wa, 'achat' => $achat,
        ];
    }

    $debutMois = date('Y-m-01 00:00:00');
    $q = fn($sql, $p = []) => (function () use ($sql, $p) { $st = db()->prepare($sql); $st->execute($p); return (int)$st->fetchColumn(); })();
    $stats = [
        'recue' => $q("SELECT COUNT(*) FROM commandes WHERE etat = 'recue'"),
        'payee' => $q("SELECT COUNT(*) FROM commandes WHERE etat = 'payee'"),
        'traitement' => $q("SELECT COUNT(*) FROM commandes WHERE etat = 'traitement'"),
        'expedition' => $q("SELECT COUNT(*) FROM commandes WHERE etat = 'expedition'"),
        'terminee_mois' => $q("SELECT COUNT(*) FROM commandes WHERE etat = 'terminee' AND termine_le >= ?", [$debutMois]),
        // argent réellement encaissé ce mois (passage en « Payée »), hors commandes annulées depuis
        'ca_mois' => $q("SELECT COALESCE(SUM(prix),0) FROM commandes WHERE paye_le >= ? AND etat <> 'annulee'", [$debutMois]),
        'a_encaisser' => $q("SELECT COALESCE(SUM(prix),0) FROM commandes WHERE etat = 'recue'"),
        'en_cours_valeur' => $q("SELECT COALESCE(SUM(prix),0) FROM commandes WHERE etat IN ('recue','payee','traitement','expedition')"),
        'attente' => $q("SELECT COUNT(*) FROM commandes WHERE etat = 'attente' AND cree_le > ?", [date('Y-m-d H:i:s', time() - 7 * 86400)]),
        'clients' => $q('SELECT COUNT(*) FROM clients'),
    ];
    $stats['a_preparer'] = $stats['payee'] + $stats['traitement'];

    $att = db()->prepare("SELECT o.id, o.numero, o.produit, o.prix, o.cree_le, COALESCE(c.nom, o.nom_client) AS nom, o.tel FROM commandes o LEFT JOIN clients c ON c.id = o.client_id
        WHERE o.etat = 'attente' AND o.cree_le > ? ORDER BY o.id DESC LIMIT 30");
    $att->execute([date('Y-m-d H:i:s', time() - 7 * 86400)]);
    $attente = array_map(fn($a) => $a + ['tel_lisible' => $a['tel'] ? tel_lisible($a['tel']) : null], $att->fetchAll());

    $d = ['commandes' => $cmd, 'stats' => $stats, 'attente' => $attente, 'maintenant' => now()];
    $d['v'] = md5(json_encode([$cmd, $stats, $attente]));
    return $d;
}

// ---------- Page « Mes commandes » (client connecté) ----------

// « Sam. 22 nov · 14:05 »
function date_suivi(?string $dt): string {
    if (!$dt) return '';
    $t = strtotime($dt);
    $jours = ['Dim.', 'Lun.', 'Mar.', 'Mer.', 'Jeu.', 'Ven.', 'Sam.'];
    $mois = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    return $jours[(int)date('w', $t)] . ' ' . date('j', $t) . ' ' . $mois[(int)date('n', $t) - 1] . ' · ' . date('H:i', $t);
}

// Une commande sous forme de carte avec sa frise de suivi (timeline verticale)
function carte_suivi(array $o, ?string $wa): string {
    $etat = $o['etat'];
    $rang = rang_etape($etat);
    $annulee = $etat === 'annulee';
    $h = substr(md5(json_encode([$o, $wa])), 0, 12);

    $statut = match (true) {
        $etat === 'attente' => 'En attente de votre message WhatsApp',
        $annulee => 'Commande annulée',
        default => ETAPES_CLIENT[$etat],
    };
    $photo = $o['img'] ? '<img src="' . e($o['img']) . '" alt="" width="74" height="74" loading="lazy">' : '<span>PF</span>';

    $li = '';
    foreach (ETAPES as $i => $e) {
        $date = $o[DATE_ETAPE[$e]] ?? null;
        $fait = $annulee ? (bool)$date : $i <= $rang;
        $actuelle = !$annulee && $i === $rang;
        $cls = $actuelle ? 'fait actuelle' : ($fait ? 'fait' : '');
        $li .= '<li class="' . $cls . '"' . ($actuelle ? ' aria-current="step"' : '') . '><i aria-hidden="true"></i><div><b>' . e(ETAPES_CLIENT[$e]) . '</b>'
            . ($fait && $date ? '<small>' . e(date_suivi($date)) . '</small>' : '') . '</div></li>';
    }

    return '<article class="suivi s-' . e($etat) . '" data-n="' . e($o['numero']) . '" data-h="' . $h . '">'
        . '<div class="sv-top"><div class="sv-ph">' . $photo . '</div><div class="sv-id">'
        . '<small>' . e($o['numero']) . ' · commandée le ' . e(date('d/m/Y', strtotime($o['cree_le']))) . '</small>'
        . '<b>' . e($o['produit']) . '</b><span class="sv-px">' . e(fcfa((int)$o['prix'])) . '</span></div></div>'
        . '<div class="sv-now"><span>' . ($annulee ? 'Annulée le ' . e(date_suivi($o['maj_le'] ?: $o['cree_le'])) : 'Statut') . '</span><b>' . e($statut) . '</b></div>'
        . '<ol class="sv-steps">' . $li . '</ol>'
        . ($wa ? '<a class="choose" href="' . e($wa) . '" target="_blank" rel="noopener">Envoyer le message sur WhatsApp</a>' : '')
        . '</article>';
}

// Commandes d'un client (page « Mes commandes », mise à jour en direct)
function mes_commandes(array $client): array {
    $st = db()->prepare('SELECT o.id, o.numero, o.ref, o.produit, o.prix, o.etat, o.cree_le, o.maj_le,
            o.valide_le, o.paye_le, o.traitement_le, o.expedie_le, o.termine_le, p.img
        FROM commandes o LEFT JOIN produits p ON p.ref = o.ref
        WHERE o.client_id = ? ORDER BY o.id DESC LIMIT 50');
    $st->execute([$client['id']]);
    $list = [];
    foreach ($st->fetchAll() as $o) {
        $wa = null;
        if ($o['etat'] === 'attente') {
            $wa = wa_lien("Bonjour " . BOUTIQUE . " 👋\nJe souhaite commander :\n• {$o['produit']} (réf. {$o['ref']})\n• Prix : " . fcfa((int)$o['prix']) . "\n• N° de commande : {$o['numero']}\n\nNom : {$client['nom']}\nWhatsApp : " . tel_lisible($client['telephone']) . "\nQuartier : " . ($client['quartier'] ?: 'à préciser'));
        }
        $list[] = ['numero' => $o['numero'], 'etat' => $o['etat'], 'html' => carte_suivi($o, $wa)];
    }
    return ['commandes' => $list, 'v' => md5(json_encode($list))];
}
