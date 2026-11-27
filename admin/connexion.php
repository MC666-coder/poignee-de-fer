<?php
require __DIR__ . '/_base.php';

if (isset($_GET['sortir']) && csrf_get_ok()) {
    unset($_SESSION['admin'], $_SESSION['admin_fp'], $_SESSION['admin_vu'], $_SESSION['admin_debut']);
    session_regenerate_id(true);
    rediriger('connexion.php');
}
if (admin_moi()) rediriger(equipe_prete() ? 'index.php' : 'configuration.php');

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = is_string($_POST['identifiant'] ?? null) ? trim($_POST['identifiant']) : '';
    $mdp = is_string($_POST['mdp'] ?? null) ? $_POST['mdp'] : '';
    $kIp = 'adm-ip:' . ip();
    $kId = 'adm-id:' . strtolower($id);
    if (!csrf_ok()) $err = 'La page a expiré. Réessayez.';
    elseif (trop_de_tentatives($kIp, 5, 900) || trop_de_tentatives($kId, 10, 3600)) $err = 'Trop de tentatives. Accès bloqué pendant 15 minutes.';
    else {
        $st = db()->prepare('SELECT * FROM admins WHERE identifiant = ? OR (email IS NOT NULL AND email = ?)');
        $st->execute([$id, $id]);
        $a = $st->fetch();
        if ($a && $a['identifiant'] === 'demo' && !en_local()) {
            // le compte de démo (demo / demo) ne fonctionne que sur ton PC : en ligne, il serait une porte ouverte.
            // Refusé comme un mauvais mot de passe (suite du code) : on ne dit pas qu'il existe.
        } elseif ($a && password_verify($mdp, $a['mot_de_passe'])) {
            // mot de passe correct : on demande maintenant le code à 6 chiffres (double authentification)
            debut_connexion($a);
        }
        if (!$a) password_verify($mdp, '$2y$10$usesomesillystringforsaltOWV7CYK6tTGrXvXqiDqW1WB6/mDDhm');
        noter_tentative($kIp, $kId);
        journal_admin($id ?: '(vide)', false);
        $err = 'Identifiant ou mot de passe incorrect.';
    }
}

admin_haut('Connexion');
?>
<div class="auth">
  <h1>Espace admin</h1>
  <p class="sub">Réservé à l'équipe Poignée de Fer.</p>
  <?php if ($err): ?><div class="msg err"><?= e($err) ?></div><?php endif; ?>
  <form class="f" method="post">
    <?= csrf_field() ?>
    <label>Identifiant ou e-mail <input name="identifiant" autocomplete="username" required autofocus></label>
    <label>Mot de passe <input name="mdp" type="password" autocomplete="current-password" required></label>
    <button class="btn gold" type="submit">Entrer</button>
  </form>
  <p class="alt"><a href="oublie.php">Mot de passe oublié ?</a></p>
</div>
<?php admin_bas();
