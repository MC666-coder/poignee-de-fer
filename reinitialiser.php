<?php
require __DIR__ . '/inc/auth.php';

$jeton = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$st = db()->prepare('SELECT r.id, r.client_id, c.nom FROM reinitialisations r JOIN clients c ON c.id = r.client_id WHERE r.jeton = ? AND r.utilise = 0 AND r.expire_le > ?');
$st->execute([hash('sha256', $jeton), now()]);
$r = preg_match('/^[a-f0-9]{64}$/', $jeton) ? $st->fetch() : false;

$err = '';
if ($r && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $mdp = $_POST['mdp'] ?? '';
    if (!csrf_ok()) $err = 'La page a expiré. Réessayez.';
    elseif ($m = mdp_probleme((string)$mdp)) $err = $m;
    elseif ($mdp !== ($_POST['mdp2'] ?? '')) $err = 'Les deux mots de passe ne sont pas identiques.';
    else {
        db()->prepare('UPDATE clients SET mot_de_passe = ? WHERE id = ?')->execute([password_hash($mdp, PASSWORD_DEFAULT), $r['client_id']]);
        db()->prepare('UPDATE reinitialisations SET utilise = 1 WHERE client_id = ?')->execute([$r['client_id']]);
        unset($_SESSION['client_id'], $_SESSION['client_fp']);
        $_SESSION['flash'] = 'Votre mot de passe est changé. Connectez-vous avec le nouveau.';
        rediriger('connexion.php');
    }
}

$titre = 'Nouveau mot de passe — Poignée de Fer';
require __DIR__ . '/inc/header.php';
?>
<main>
  <div class="auth">
    <h1>Nouveau mot de passe</h1>
    <?php if (!$r): ?>
      <p class="sub">Ce lien n'est plus valable : il a expiré ou a déjà servi.</p>
      <div class="f"><a class="btn gold" href="mot-de-passe-oublie.php">Recevoir un nouveau lien</a></div>
    <?php else: ?>
      <p class="sub">Bonjour <?= e(explode(' ', $r['nom'])[0]) ?>, choisissez votre nouveau mot de passe.</p>
      <?php if ($err): ?><div class="msg err"><?= e($err) ?></div><?php endif; ?>
      <form class="f" method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="t" value="<?= e($jeton) ?>">
        <label>Nouveau mot de passe <input name="mdp" type="password" autocomplete="new-password" minlength="8" required autofocus></label>
        <label>Confirmer <input name="mdp2" type="password" autocomplete="new-password" minlength="8" required></label>
        <button class="btn gold" type="submit">Changer mon mot de passe</button>
      </form>
    <?php endif; ?>
  </div>
</main>
<?php require __DIR__ . '/inc/footer.php'; ?>
