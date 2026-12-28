<?php
// ============================================================
//  SCRIPT DE NUIT : vérification des montres chez leurs fournisseurs (sans IA)
//  Lancé par la tâche Cron de LWS toutes les 5 minutes, toute la journée :  php /htdocs/cron/veille_fournisseurs.php
//  De 0 h à 6 h 59 : vérification. De 7 h à 23 h 59 : seulement les notifications (bilan, rappels, alertes).
//  Chaque lancement travaille environ 1 minute, puis s'arrête : LWS coupe les tâches trop longues.
//  Le lancement suivant reprend où le précédent s'est arrêté. Toute la nuit compte pour un seul « passage ».
//  Il lit le prix et la disponibilité de chaque montre qui a un lien, et note ce qu'il voit.
//  Il ne modifie le catalogue que pour les ruptures, et seulement si l'interrupteur est allumé dans
//  Admin → Fournisseurs → Stock (avec garde-fou et bouton Annuler). Les prix ne changent jamais sans un clic.
//
//  Options (pour les essais : le passage d'essai est fait en une fois, à part de celui de la nuit) :
//    --limite=5           nombre maximum de montres lues (par fournisseur)
//    --fournisseur=OCARAT un seul fournisseur
//    --ref=PF-26          une seule montre
//    --duree=60           secondes de travail par lancement (60 par défaut la nuit, sans limite pour un essai)
//    --sans-pause         pas d'attente entre deux pages (jamais pour WatchClick)
//    --sans-notif         n'envoie aucune notification (les affiche seulement)
//    --essai-notif        envoie seulement 2 notifications d'essai aux téléphones (aucune lecture), puis s'arrête
// ============================================================
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }       // jamais lancé depuis un navigateur
$_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['SCRIPT_NAME'] = '/cron/veille_fournisseurs.php';
require __DIR__ . '/../inc/auth.php';
require_once __DIR__ . '/../inc/veille.php';
set_time_limit(0);

const VEILLE_DUREE_LANCEMENT = 60;      // secondes de travail par lancement (une lecture en cours peut déborder de 35 s)
const VEILLE_NUIT = 7 * 3600;           // un passage commencé il y a moins de 7 h est celui en cours (au-delà : nouveau passage, même en journée pour un essai)
const VEILLE_NUIT_MAX = 6.5 * 3600;     // au-delà de 6 h 30, on clôt la nuit même s'il reste des montres (reprises la nuit suivante)

$opt = getopt('', ['limite:', 'fournisseur:', 'ref:', 'duree:', 'sans-pause', 'sans-notif', 'essai-notif']);
$GLOBALS['veille_sans_notif'] = isset($opt['sans-notif']);

// Essai des notifications sur les téléphones (après la mise en ligne)
if (isset($opt['essai-notif'])) {
    $n = (int)db()->query('SELECT COUNT(*) FROM abonnements_push')->fetchColumn();
    print("Appareils inscrits : $n" . (vapid_cles() ? '' : ' (clés de notification absentes : rien ne partira)') . "\n");
    veille_notifier('Fournisseurs : 1 nouveauté à valider (essai)', '1 prix à valider · 1 stock à mettre à jour', 'veille.php?o=prix', 'pf-fournisseurs');
    sleep(3);
    veille_notifier('Fournisseurs : 2 montres sans lien (essai)', "À compléter pour qu'elles soient surveillées : PF-00, PF-00", 'veille.php?o=liens', 'pf-fournisseurs-liens');
    print("Envoyées. Touche chaque notification : la page Fournisseurs doit s'ouvrir sur l'onglet Prix, puis Liens.\n");
    exit(0);
}
$essai = isset($opt['limite']) || !empty($opt['fournisseur']) || !empty($opt['ref']);
$limite = isset($opt['limite']) ? max(1, (int)$opt['limite']) : null;
$duree = isset($opt['duree']) ? max(10, (int)$opt['duree']) : ($essai ? PHP_INT_MAX : VEILLE_DUREE_LANCEMENT);
$t0 = time();
$dire = function (string $t) { $GLOBALS['veille_derniere_ligne'] = $t; print(date('H:i:s') . "  $t\n"); };

// Trace du dernier lancement (affichée dans Admin → Fournisseurs) : prouve que la tâche Cron tourne, et dit comment elle s'est arrêtée
$GLOBALS['veille_derniere_ligne'] = 'Démarré';
reglage('veille_lancement', now() . ' | Démarré');
register_shutdown_function(function () use ($t0) {
    $err = error_get_last();
    $msg = ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true))
        ? 'Erreur : ' . $err['message'] . ' (ligne ' . $err['line'] . ')'
        : $GLOBALS['veille_derniere_ligne'];
    try { reglage('veille_lancement', now() . ' | ' . (time() - $t0) . ' s | ' . mb_substr($msg, 0, 300)); } catch (Throwable $e) {}
});

// Un seul lancement à la fois (si le précédent n'est pas fini, on ne relance pas)
$verrou = fopen(sys_get_temp_dir() . '/poignee_veille.lock', 'c');
if (!$verrou || !flock($verrou, LOCK_EX | LOCK_NB)) { $dire('Un lancement est déjà en cours : arrêt.'); exit(0); }

// La vérification ne se fait que la nuit, de 0 h à 6 h 59 (pas de clients sur le site). Le reste du temps, la tâche Cron
// ne sert qu'aux notifications : bilan à 7 h, rappels de 8 h à 20 h, alertes à 21 h et 22 h (voir veille_notifs_journee).
if (!$essai && (int)date('G') >= VEILLE_HEURE_BILAN) { $dire(veille_notifs_journee()); exit(0); }

// ---------- Le passage : celui de cette nuit (repris), ou un nouveau ----------
$nuit = null;
if (!$essai) {
    $der = db()->query("SELECT * FROM veille_passages WHERE note IS NULL OR note NOT LIKE 'Essai%' ORDER BY id DESC LIMIT 1")->fetch();
    if ($der && strtotime($der['debut']) > time() - VEILLE_NUIT) {
        if ($der['fin']) { $dire('Le passage de cette nuit est terminé : rien à faire.'); exit(0); }
        $nuit = $der;
    } else {
        // un passage d'une nuit précédente resté ouvert a été coupé en route : on le clôt comme interrompu
        db()->prepare("UPDATE veille_passages SET fin = ?, note = ? WHERE fin IS NULL AND (note IS NULL OR note NOT LIKE 'Essai%')")
            ->execute([now(), 'Interrompu : la tâche a été arrêtée avant la fin']);
    }
}
$etat = json_decode(reglage('veille_nuit') ?? '', true) ?: [];
if (!$nuit) {
    db()->prepare('INSERT INTO veille_passages (debut, note) VALUES (?, ?)')->execute([now(), $essai ? 'Essai' : null]);
    $id = (int)db()->lastInsertId();
    $nuit = db()->query('SELECT * FROM veille_passages WHERE id = ' . $id)->fetch();
    // ce qui attendait déjà avant le passage : pour ne notifier que ce qui est nouveau
    $etat = ['passage' => $id, 'cles' => veille_cles_propositions(veille_propositions()), 'bloques' => [], 'notes' => [], 'reessais' => [], 'derniere' => []];
    if (!$essai) reglage('veille_nuit', json_encode($etat));
    $dire($essai ? "Passage d'essai n° $id." : "Nouveau passage de nuit n° $id.");
} else {
    if (($etat['passage'] ?? null) !== (int)$nuit['id']) $etat = ['passage' => (int)$nuit['id'], 'cles' => [], 'bloques' => [], 'notes' => [], 'reessais' => [], 'derniere' => []];
    $etat['reessais'] ??= [];   // montres déjà relues une fois après un raté passager (état d'avant cette version : vide)
    $etat['derniere'] ??= [];   // heure de la dernière demande par fournisseur, même ratée : la pause compte depuis là
    $dire("Suite du passage de nuit n° {$nuit['id']} (commencé le {$nuit['debut']}, {$nuit['lues']} montre(s) lue(s)).");
}
$passage = (int)$nuit['id'];
$debut = $nuit['debut'];
$noter = function (string $n) use (&$etat) { if (!in_array($n, $etat['notes'], true)) $etat['notes'][] = $n; };

// ---------- Montres à lire ----------
// Montres en ligne qui ont un lien. Les moins récemment vérifiées d'abord : si la nuit ne suffit pas, on reprend où on en était.
$sql = 'SELECT p.ref, p.nom, p.modele, p.prix_achat, p.stock, f.nom AS fournisseur, v.*
        FROM produits p JOIN veille_montres v ON v.produit_ref = p.ref' . VEILLE_BIN . ' JOIN fournisseurs f ON f.id = p.fournisseur_id
        WHERE p.actif = 1 AND v.lien IS NOT NULL AND v.lien <> \'\'';
$args = [];
if (!empty($opt['fournisseur'])) { $sql .= ' AND f.nom = ?'; $args[] = $opt['fournisseur']; }
if (!empty($opt['ref'])) { $sql .= ' AND p.ref = ?'; $args[] = $opt['ref']; }
$st = db()->prepare($sql . ' ORDER BY v.verifie_le IS NOT NULL, v.verifie_le, p.ref');
$st->execute($args);
$parFourn = [];
foreach ($st as $m) $parFourn[$m['fournisseur']][] = $m;
// le fournisseur le plus lent d'abord (WatchClick : une page toutes les 10 min), pour qu'il ait sa page à chaque lancement
uksort($parFourn, fn($a, $b) => reglage_lecture($b)['pause'] <=> reglage_lecture($a)['pause'] ?: strcmp($a, $b));

$majPassage = db()->prepare('UPDATE veille_passages SET lues = lues + ?, changements = changements + ?, erreurs = erreurs + ? WHERE id = ?');
$lus = []; $resteDuTravail = false;

// Les fournisseurs sont lus l'un après l'autre (un seul site à la fois)
foreach ($parFourn as $fourn => $montres) {
    $reg = reglage_lecture($fourn);
    if ($reg['mode'] === 'manuel') { $noter("$fourn : vérification à la main"); continue; }
    if (in_array($fourn, $etat['bloques'], true)) continue;   // a refusé plus tôt cette nuit : on n'insiste pas
    $rythme = veille_rythme($fourn);   // pages par nuit : adaptées après un refus (frein automatique)
    if ($rythme['attendre'] > time()) {   // le site a demandé d'attendre : on ne lui demande rien avant
        $noter("$fourn demande d'attendre jusqu'au " . date('d/m à H\hi', $rythme['attendre']) . ' : pas lu');
        $dire("$fourn : le site demande d'attendre jusqu'au " . date('d/m à H\hi', $rythme['attendre']) . '.');
        $etat['bloques'][] = $fourn;
        continue;
    }
    $max = min($rythme['max'], $limite ?? PHP_INT_MAX);
    // déjà lues pendant ce passage (verifie_le au format « AAAA-MM-JJ HH:MM:SS » : comparaison de texte)
    $faites = $essai ? [] : array_filter($montres, fn($m) => $m['verifie_le'] !== null && $m['verifie_le'] >= $debut);
    $aLire = $essai ? $montres : array_values(array_filter($montres, fn($m) => $m['verifie_le'] === null || $m['verifie_le'] < $debut));
    $aLire = array_slice($aLire, 0, max(0, $max - count($faites)));
    if (!$aLire) continue;
    // la pause compte depuis la dernière page lue chez ce fournisseur, même lors d'un lancement précédent
    $dernier = (int)($etat['derniere'][$fourn] ?? 0);
    $nLues = count($faites);
    foreach ($montres as $m) if ($m['verifie_le']) $dernier = max($dernier, strtotime($m['verifie_le']));
    $sansPause = isset($opt['sans-pause']) && $reg['mode'] !== 'shopify';
    $dire("$fourn : " . count($aLire) . ' montre(s) à lire' . ($essai ? '' : ' cette nuit (' . count($faites) . ' déjà faite(s))') . " · pause {$reg['pause']} s.");

    foreach ($aLire as $m) {
        $attente = $sansPause ? 0 : max(0, $reg['pause'] - (time() - $dernier));
        if (time() - $t0 + $attente >= $duree) {   // plus le temps dans ce lancement : le suivant reprendra ici
            $resteDuTravail = true;
            $dire("  (la suite de $fourn au prochain lancement" . ($attente ? ", dans {$attente} s de pause" : '') . ')');
            break;
        }
        if ($attente) sleep($attente);
        $r = veille_lire_montre($m, $reg);
        $dernier = $etat['derniere'][$fourn] = time();
        // raté passager (page coupée, site qui ne répond pas…) : pas compté comme lu, relu une fois au prochain lancement
        if (!$essai && veille_erreur_passagere($r) && !in_array($m['ref'], $etat['reessais'], true)) {
            $etat['reessais'][] = $m['ref'];
            $resteDuTravail = true;
            $dire(sprintf('  %-9s %-11s %s Nouvel essai au prochain lancement.', $m['ref'], 'raté', $r['detail']));
            continue;
        }
        $chg = veille_enregistrer_lecture($m['ref'], $m, $r);
        if ($r['etat'] === 'bloque') {
            $majPassage->execute([0, $chg, 1, $passage]);
            $etat['bloques'][] = $fourn;
            $suite = veille_frein_refus($fourn, $essai ? null : $nLues, (int)$r['delai']);
            $noter("$fourn a refusé (code {$r['http']}) : arrêt pour cette nuit" . (!$essai && !empty($reg['frein']) ? ", {$suite['max']} montres la prochaine" : ''));
            $dire("  {$m['ref']}  BLOQUÉ (code {$r['http']}) : on arrête $fourn pour cette nuit.");
            break;
        }
        $majPassage->execute([1, $chg, $r['etat'] === 'erreur' ? 1 : 0, $passage]);   // avancement enregistré montre par montre
        $lus[] = $m['ref']; $nLues++;
        $dire(sprintf('  %-9s %-11s %s', $m['ref'], $r['etat'], $r['detail']));
    }
}

// ---------- Fin du lancement : la nuit est-elle finie ? ----------
$trop = !$essai && $resteDuTravail && time() - strtotime($debut) > VEILLE_NUIT_MAX;
if ($trop) $noter('Pas fini avant le matin : la suite la nuit prochaine');
if ($resteDuTravail && !$trop) {
    reglage('veille_nuit', json_encode($etat));
    $n = (int)db()->query('SELECT lues FROM veille_passages WHERE id = ' . $passage)->fetchColumn();
    $dire('Lancement fini : ' . count($lus) . " montre(s) lue(s) cette fois, $n depuis le début du passage. La suite au prochain lancement.");
    exit(0);
}

// Toutes les montres de la nuit sont lues : règles, notifications, clôture du passage
if (!$essai) {   // toutes les montres lues pendant ce passage, sur tous les lancements
    $st = db()->prepare('SELECT produit_ref FROM veille_montres WHERE verifie_le >= ?');
    $st->execute([$debut]);
    $lus = $st->fetchAll(PDO::FETCH_COLUMN);
}
// Frein automatique : un fournisseur lu jusqu'au bout de son quota sans refus compte pour une nuit complète
if (!$essai) foreach ($parFourn as $fourn => $montres) {
    if (empty(reglage_lecture($fourn)['frein']) || in_array($fourn, $etat['bloques'], true)) continue;
    $quota = min(veille_rythme($fourn)['max'], count($montres));
    if (count(array_intersect(array_column($montres, 'ref'), $lus)) >= $quota) $dire("$fourn : nuit sans refus, " . veille_frein_nuit_propre($fourn)['max'] . ' montres la prochaine nuit.');
}
$lues = (int)db()->query('SELECT lues FROM veille_passages WHERE id = ' . $passage)->fetchColumn();
// Règles : ruptures appliquées seulement si l'interrupteur est allumé, et jamais au-delà du garde-fou. Prix : jamais.
$regles = veille_appliquer_ruptures($lus, $lues);
if ($regles) { $noter($regles); $dire($regles . '.'); }

// Notifications : la nuit, le bilan est gardé pour 7 h (avec le rappel des liens manquants) ; un essai prévient tout de suite
veille_notifier_passage($etat['cles'], $regles, !$essai);
if ($essai && ($r = veille_rappel_liens())) $dire(ucfirst($r) . '.');
if (!$essai) $dire('Bilan gardé pour la notification de ' . VEILLE_HEURE_BILAN . ' h.');

$note = implode(' · ', array_merge($essai ? ['Essai'] : [], $etat['notes']));
db()->prepare('UPDATE veille_passages SET fin = ?, note = ? WHERE id = ?')->execute([now(), mb_substr($note, 0, 255) ?: null, $passage]);
if (!$essai) reglage('veille_nuit', '{}');
$p = db()->query('SELECT * FROM veille_passages WHERE id = ' . $passage)->fetch();
$dire("Passage terminé : {$p['lues']} montre(s) lue(s), {$p['changements']} changement(s), {$p['erreurs']} problème(s).");
