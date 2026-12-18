<?php
// ============================================================
//  SCRIPT DE NUIT : vérification des montres chez leurs fournisseurs (sans IA)
//  Lancé par la tâche Cron de LWS :  php /htdocs/cron/veille_fournisseurs.php
//  Il lit le prix et la disponibilité de chaque montre qui a un lien, et note ce qu'il voit.
//  Il ne modifie le catalogue que pour les ruptures, et seulement si l'interrupteur est allumé dans
//  Admin → Fournisseurs → Stock (avec garde-fou et bouton Annuler). Les prix ne changent jamais sans un clic.
//
//  Options (pour les essais) :
//    --limite=5           nombre maximum de montres lues (par fournisseur)
//    --fournisseur=OCARAT un seul fournisseur
//    --ref=PF-26          une seule montre
//    --sans-pause         pas d'attente entre deux pages (jamais pour WatchClick)
//    --sans-notif         n'envoie aucune notification (les affiche seulement)
//    --essai-notif        envoie seulement 2 notifications d'essai aux téléphones (aucune lecture), puis s'arrête
// ============================================================
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }       // jamais lancé depuis un navigateur
$_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['SCRIPT_NAME'] = '/cron/veille_fournisseurs.php';
require __DIR__ . '/../inc/auth.php';
require_once __DIR__ . '/../inc/veille.php';
set_time_limit(0);

$opt = getopt('', ['limite:', 'fournisseur:', 'ref:', 'sans-pause', 'sans-notif', 'essai-notif']);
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
$limite = isset($opt['limite']) ? max(1, (int)$opt['limite']) : null;
$dire = fn(string $t) => print(date('H:i:s') . "  $t\n");

// Un seul passage à la fois (si le précédent n'est pas fini, on ne relance pas)
$verrou = fopen(sys_get_temp_dir() . '/poignee_veille.lock', 'c');
if (!$verrou || !flock($verrou, LOCK_EX | LOCK_NB)) { $dire('Un passage est déjà en cours : arrêt.'); exit(0); }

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

$clesAvant = veille_cles_propositions(veille_propositions());   // pour ne notifier que ce qui est nouveau
db()->prepare('INSERT INTO veille_passages (debut) VALUES (?)')->execute([now()]);
$passage = (int)db()->lastInsertId();
$lues = 0; $chg = 0; $err = 0; $notes = []; $lus = [];

// Les fournisseurs sont lus l'un après l'autre (un seul site à la fois)
foreach ($parFourn as $fourn => $montres) {
    $reg = reglage_lecture($fourn);
    if ($reg['mode'] === 'manuel') { $notes[] = "$fourn : vérification à la main"; $dire("$fourn : pas de lecture automatique."); continue; }
    $max = min($reg['max'], $limite ?? PHP_INT_MAX);
    $dire("$fourn : " . min($max, count($montres)) . ' montre(s) à lire sur ' . count($montres) . " (pause {$reg['pause']} s).");
    foreach (array_slice($montres, 0, $max) as $i => $m) {
        if ($i > 0 && $reg['pause'] && !(isset($opt['sans-pause']) && $reg['mode'] !== 'shopify')) sleep($reg['pause']);
        $r = veille_lire_montre($m, $reg);
        $chg += veille_enregistrer_lecture($m['ref'], $m, $r);
        if ($r['etat'] === 'bloque') {
            $err++; $notes[] = "$fourn a refusé (code {$r['http']}) : arrêt pour cette nuit";
            $dire("  {$m['ref']}  BLOQUÉ (code {$r['http']}) : on arrête $fourn pour cette nuit.");
            break;
        }
        if ($r['etat'] === 'erreur') $err++;
        $lues++; $lus[] = $m['ref'];
        $dire(sprintf('  %-9s %-11s %s', $m['ref'], $r['etat'], $r['detail']));
    }
}

// Règles : ruptures appliquées seulement si l'interrupteur est allumé, et jamais au-delà du garde-fou. Prix : jamais.
$regles = veille_appliquer_ruptures($lus, $lues);
if ($regles) { $notes[] = $regles; $dire($regles . '.'); }

// Notifications : nouveautés à valider, et rappel des liens manquants tous les 2 jours
veille_notifier_passage($clesAvant, $regles);
if ($r = veille_rappel_liens()) $dire(ucfirst($r) . '.');

db()->prepare('UPDATE veille_passages SET fin = ?, lues = ?, changements = ?, erreurs = ?, note = ? WHERE id = ?')
    ->execute([now(), $lues, $chg, $err, mb_substr(implode(' · ', $notes), 0, 255) ?: null, $passage]);
$dire("Fini : $lues montre(s) lue(s), $chg changement(s), $err problème(s).");
