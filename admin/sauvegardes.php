<?php
// Page « Sauvegardes » : sauvegardes automatiques de la base, téléchargement et sauvegarde immédiate.
// Réservée aux admins avec double authentification (une sauvegarde contient les données des clients).
require __DIR__ . '/_base.php';
$moi = exiger_principal();   // réservé à l'admin principal

// Téléchargement d'une sauvegarde
if (isset($_GET['telecharger'])) {
    $f = sauvegarde_chemin((string)$_GET['telecharger']);
    if (!$f || !hash_equals(csrf(), (string)($_GET['t'] ?? ''))) { http_response_code(404); exit('Sauvegarde introuvable.'); }
    journaliser($moi['identifiant'], 'equipe', 'sauvegarde', null, 'a téléchargé la sauvegarde ' . basename($f));
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="' . basename($f) . '"');
    header('Content-Length: ' . filesize($f));
    header('Cache-Control: no-store');
    readfile($f);
    exit;
}

$msg = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) $msg = ['err', 'La page a expiré. Réessayez.'];
    elseif (trop_de_tentatives('sauvegarde:' . $moi['id'], 10, 3600)) $msg = ['err', 'Trop de sauvegardes demandées (10 par heure). Réessayez plus tard.'];
    else {
        noter_tentative('sauvegarde:' . $moi['id']);
        $nom = sauvegarde_creer();
        if ($nom) { journaliser($moi['identifiant'], 'equipe', 'sauvegarde', null, "a fait une sauvegarde de la base ($nom)"); $_SESSION['flash_sauv'] = ['ok', "Sauvegarde créée : $nom."]; rediriger('sauvegardes.php'); }
        $msg = ['err', "La sauvegarde n'a pas pu être créée (dossier data/sauvegardes non accessible en écriture ?)."];
    }
}
if (!$msg && isset($_SESSION['flash_sauv'])) { $msg = $_SESSION['flash_sauv']; unset($_SESSION['flash_sauv']); }

$liste = sauvegardes_liste();
$derniere = (int)reglage('sauvegarde_derniere');
$taille = fn(int $o) => $o >= 1048576 ? number_format($o / 1048576, 1, ',', ' ') . ' Mo' : number_format(max(1, $o / 1024), 0, ',', ' ') . ' Ko';

admin_haut('Sauvegardes', 'sauvegardes');
?>
<div class="head">
  <div><h1 class="t">Sauvegardes</h1><p class="lead" style="margin:0">Une copie complète de la base (commandes, clients, catalogue, coffrets, réglages) est faite automatiquement chaque jour. On garde les <?= SAUVEGARDE_GARDER ?> dernières.</p></div>
</div>
<?php if ($msg): ?><div class="msg <?= $msg[0] ?>"><?= e($msg[1]) ?></div><?php endif; ?>

<div class="panel">
  <h2>État</h2>
  <p class="lead" style="margin-top:0"><?= $derniere ? 'Dernière sauvegarde : <b>' . e(date('d/m/Y à H:i', $derniere)) . '</b>.' : 'Aucune sauvegarde pour le moment.' ?>
    La prochaine se fera toute seule dans les 24 h qui suivent, lors d'une visite du site.</p>
  <form method="post"><?= csrf_field() ?><button class="btn gold" type="submit">Faire une sauvegarde maintenant</button></form>
</div>

<div class="panel">
  <h2>Fichiers (<?= count($liste) ?>)</h2>
  <?php if (!$liste): ?><p class="lead">Aucun fichier pour l'instant.</p><?php endif; ?>
  <div class="cf-list">
    <?php foreach ($liste as $s): ?>
      <div class="cf-item">
        <div class="cf-txt"><b><?= e(date('d/m/Y à H:i', $s['date'])) ?></b><small><?= e($s['nom']) ?> · <?= $taille($s['taille']) ?></small></div>
        <div class="cf-act"><a class="sbtn" href="sauvegardes.php?telecharger=<?= e(rawurlencode($s['nom'])) ?>&amp;t=<?= e(csrf()) ?>">Télécharger</a></div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="panel">
  <h2>En cas de problème : restaurer</h2>
  <ol class="lead" style="margin:0;padding-left:20px">
    <li>Téléchargez la sauvegarde voulue ci-dessus.</li>
    <li>Ouvrez <b>phpMyAdmin</b> (espace client de l'hébergeur), choisissez la base du site.</li>
    <li>Onglet <b>Importer</b> → choisissez le fichier <code>.sql.gz</code> → <b>Exécuter</b>. La base revient exactement à l'état de cette sauvegarde.</li>
  </ol>
  <p class="note" style="text-align:left;margin-top:12px">Conseil : une fois par mois, téléchargez une sauvegarde et rangez-la en lieu sûr (clé USB, Google Drive privé). Ces fichiers contiennent les numéros des clients : ne les partagez jamais.</p>
</div>
<?php admin_bas();
