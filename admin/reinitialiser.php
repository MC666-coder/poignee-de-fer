<?php
require __DIR__ . '/_base.php';

$jeton = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$r = false;
if (preg_match('/^[a-f0-9]{64}$/', $jeton)) {
    $st = db()->prepare('SELECT r.admin_id, a.identifiant FROM admin_reinit r JOIN admins a ON a.id = r.admin_id WHERE r.jeton = ? AND r.utilise = 0 AND r.expire_le > ?');
    $st->execute([hash('sha256', $jeton), now()]);
    $r = $st->fetch();
}

$err = '';
if ($r && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $mdp = $_POST['mdp'] ?? '';
    if (!csrf_ok()) $err = 'La page a expiré. Réessayez.';
    elseif ($m = mdp_admin_probleme((string)$mdp, (string)$r['identifiant'])) $err = $m;
    elseif ($mdp !== ($_POST['mdp2'] ?? '')) $err = 'Les deux mots de passe ne sont pas identiques.';
    else {
        db()->prepare('UPDATE admins SET mot_de_passe = ? WHERE id = ?')->execute([password_hash($mdp, PASSWORD_DEFAULT), $r['admin_id']]);
        journaliser($r['identifiant'], 'equipe', 'mdp', null, 'a changé son mot de passe (lien reçu par e-mail)');
        db()->prepare('UPDATE admin_reinit SET utilise = 1 WHERE admin_id = ?')->execute([$r['admin_id']]);
        // nouveau mot de passe = tous les appareils de confiance redemanderont le code à 6 chiffres
        oublier_appareils((int)$r['admin_id']);
        unset($_SESSION['admin'], $_SESSION['admin_fp']);
        flash('Mot de passe changé. Connectez-vous avec le nouveau.');
        rediriger('connexion.php');
    }
}

admin_haut('Nouveau mot de passe');
?>
<div class="auth">
  <h1>Nouveau mot de passe</h1>
  <?php if (!$r): ?>
    <p class="sub">Ce lien n'est plus valable : il a expiré ou a déjà servi.</p>
    <div class="f"><a class="btn gold" href="oublie.php">Recevoir un nouveau lien</a></div>
  <?php else: ?>
    <p class="sub">Compte « <?= e($r['identifiant']) ?> »</p>
    <?php if ($err): ?><div class="msg err"><?= e($err) ?></div><?php endif; ?>
    <form class="f" method="post">
      <?= csrf_field() ?><input type="hidden" name="t" value="<?= e($jeton) ?>">
      <label>Nouveau mot de passe <input name="mdp" type="password" autocomplete="new-password" minlength="12" data-regles="admin" required autofocus></label>
      <label>Confirmer <input name="mdp2" type="password" autocomplete="new-password" minlength="12" data-regles="admin" required></label>
      <p class="opt" style="margin:-8px 0 0;font-size:13px">Au moins 12 caractères, avec des lettres, des chiffres et un caractère spécial (! ? @ # - _ .).</p>
      <button class="btn gold" type="submit">Changer mon mot de passe</button>
    </form>
  <?php endif; ?>
</div>
<?php admin_bas();
