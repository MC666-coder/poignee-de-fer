<?php
require __DIR__ . '/inc/auth.php';
$c = client();
if (!$c) rediriger('connexion.php?retour=mes-commandes.php');

$mes = mes_commandes($c);
$page = 'commandes';
$titre = 'Mes commandes — Poignée de Fer';
require __DIR__ . '/inc/header.php';
?>
<main>
  <div class="mc">
    <div class="mc-head">
      <h1>Mes commandes</h1>
      <p><span class="live-dot" aria-hidden="true"></span> Le suivi se met à jour tout seul.</p>
    </div>

    <div id="suivi" class="suivis" data-v="<?= e($mes['v']) ?>" aria-live="polite">
      <?php foreach ($mes['commandes'] as $o) echo $o['html']; ?>
    </div>
    <div class="mc-vide" id="suivi-vide"<?= $mes['commandes'] ? ' hidden' : '' ?>>
      <p>Vous n'avez pas encore de commande.</p>
      <a class="btn gold" href="index.php#collection">Voir la collection</a>
    </div>
  </div>
</main>
<?php require __DIR__ . '/inc/footer.php'; ?>
