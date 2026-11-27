<?php
require __DIR__ . '/inc/auth.php';
if (client()) rediriger('compte.php');

$err = '';
$v = ['indicatif' => '241', 'numero' => ''];
$retour = retour_sur();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v['indicatif'] = $_POST['indicatif'] ?? '241';
    $v['numero'] = trim($_POST['numero'] ?? '');
    $tel = normaliser_tel($v['indicatif'], $v['numero']);
    $kIp = 'cli-ip:' . ip();
    $kTel = 'cli-tel:' . ($tel ?? '-');

    if (!csrf_ok()) {
        $err = 'La page a expiré. Réessayez.';
    } elseif (trop_de_tentatives($kIp, 10, 900) || trop_de_tentatives($kTel, 5, 900)) {
        $err = 'Trop de tentatives. Pour votre sécurité, réessayez dans 15 minutes.';
    } else {
        $st = db()->prepare('SELECT id, mot_de_passe FROM clients WHERE telephone IN (?, ?)');
        $st->execute(variantes_tel($tel));
        $c = $st->fetch();
        $mdp = is_string($_POST['mdp'] ?? null) ? $_POST['mdp'] : '';
        if ($c && password_verify($mdp, $c['mot_de_passe'])) {
            effacer_tentatives($kTel);
            connecter((int)$c['id']);
            rediriger($retour);
        }
        if (!$c) password_verify($mdp, '$2y$10$usesomesillystringforsaltOWV7CYK6tTGrXvXqiDqW1WB6/mDDhm');  // même temps de réponse
        noter_tentative($kIp, $kTel);
        $err = 'Numéro ou mot de passe incorrect.';
    }
}

$titre = 'Connexion — Poignée de Fer';
require __DIR__ . '/inc/header.php';
?>
<main>
  <div class="auth">
    <h1>Connexion</h1>
    <p class="sub">Content de vous revoir.</p>
    <?php if (!empty($_SESSION['flash'])): ?><div class="msg ok"><?= e($_SESSION['flash']) ?></div><?php unset($_SESSION['flash']); endif; ?>
    <?php if ($err): ?><div class="msg err"><?= e($err) ?></div><?php endif; ?>
    <form class="f" method="post" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="retour" value="<?= e($retour) ?>">
      <label>Numéro WhatsApp
        <div class="tel">
          <select name="indicatif" aria-label="Indicatif du pays">
            <?php foreach (INDICATIFS as $k => $l): ?><option value="<?= $k ?>" <?= $v['indicatif'] == $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
          </select>
          <input name="numero" type="tel" inputmode="tel" autocomplete="tel-national" placeholder="77 12 34 56" required value="<?= e($v['numero']) ?>">
        </div>
      </label>
      <label>Mot de passe
        <input name="mdp" type="password" autocomplete="current-password" required>
      </label>
      <button class="btn gold" type="submit">Se connecter</button>
    </form>
    <p class="alt"><a href="mot-de-passe-oublie.php">Mot de passe oublié ?</a></p>
    <p class="alt">Pas encore de compte ? <a href="inscription.php?retour=<?= e(rawurlencode($retour)) ?>">Créer mon compte</a></p>
  </div>
</main>
<?php require __DIR__ . '/inc/footer.php'; ?>
