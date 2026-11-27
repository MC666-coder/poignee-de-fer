<?php
require __DIR__ . '/inc/auth.php';
$c = client();
if (!$c) rediriger('connexion.php?retour=compte.php');

$ok = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);
$err = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $err[] = 'La page a expiré. Réessayez.';
    } elseif (($_POST['action'] ?? '') === 'infos') {
        $nom = trim($_POST['nom'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $quartier = trim($_POST['quartier'] ?? '');
        if (mb_strlen($nom) < 2 || mb_strlen($nom) > 120) $err[] = 'Indiquez votre nom.';
        if (mb_strlen($quartier) > 120 || strlen($email) > 190) $err[] = 'Un des champs est trop long.';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $err[] = "Cette adresse e-mail n'est pas valide.";
        if (!$err && $email !== '') {
            $st = db()->prepare('SELECT 1 FROM clients WHERE email = ? AND id <> ?');
            $st->execute([$email, $c['id']]);
            if ($st->fetch()) $err[] = 'Cette adresse e-mail est déjà utilisée par un autre compte.';
        }
        if (!$err) {
            db()->prepare('UPDATE clients SET nom = ?, email = ?, quartier = ? WHERE id = ?')
                ->execute([$nom, $email ?: null, $quartier ?: null, $c['id']]);
            $_SESSION['flash'] = 'Vos informations sont à jour.';
            rediriger('compte.php');
        }
    } elseif (($_POST['action'] ?? '') === 'mdp') {
        if (!password_verify($_POST['actuel'] ?? '', $c['mot_de_passe'])) $err[] = 'Mot de passe actuel incorrect.';
        elseif ($m = mdp_probleme((string)($_POST['nouveau'] ?? ''))) $err[] = $m;
        else {
            $h = password_hash($_POST['nouveau'], PASSWORD_DEFAULT);
            db()->prepare('UPDATE clients SET mot_de_passe = ? WHERE id = ?')->execute([$h, $c['id']]);
            session_regenerate_id(true);
            $_SESSION['client_fp'] = empreinte($h);
            $_SESSION['flash'] = 'Mot de passe modifié.';
            rediriger('compte.php');
        }
    }
}

$mes = mes_commandes($c);

$titre = 'Mon compte — Poignée de Fer';
require __DIR__ . '/inc/header.php';
?>
<main>
  <div class="auth wide">
    <div class="ac-head">
      <div class="av"><?= e(mb_strtoupper(mb_substr($c['nom'], 0, 1))) ?></div>
      <div><h1><?= e($c['nom']) ?></h1><p>Client n° <?= (int)$c['id'] ?> · <?= e(tel_lisible($c['telephone'])) ?></p></div>
    </div>
    <?php if ($ok): ?><div class="msg ok"><?= e($ok) ?></div><?php endif; ?>
    <?php foreach ($err as $m): ?><div class="msg err"><?= e($m) ?></div><?php endforeach; ?>

    <div class="tabs">
      <h2>Mes commandes</h2>
      <?php $enCours = count(array_filter($mes['commandes'], fn($o) => !in_array($o['etat'], ['terminee', 'annulee'], true))); ?>
      <div class="li"><div><b><?= count($mes['commandes']) ?> commande<?= count($mes['commandes']) > 1 ? 's' : '' ?></b><br>
        <small><?= $enCours ? $enCours . ' en cours de suivi' : 'Aucune commande en cours' ?></small></div>
        <div class="li-r"><a class="btn gold" style="min-height:40px;padding:0 18px" href="mes-commandes.php">Suivre mes commandes</a></div></div>

      <h2>Mes informations</h2>
      <form class="f" method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="infos">
        <label>Nom et prénom <input name="nom" required value="<?= e($c['nom']) ?>"></label>
        <div class="two-col">
          <label>Quartier <input name="quartier" value="<?= e($c['quartier']) ?>"></label>
          <label>E-mail <span class="opt">(facultatif)</span><input name="email" type="email" value="<?= e($c['email']) ?>"></label>
        </div>
        <button class="btn gold" type="submit">Enregistrer</button>
      </form>

      <h2>Mot de passe</h2>
      <form class="f" method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="mdp">
        <div class="two-col">
          <label>Actuel <input name="actuel" type="password" autocomplete="current-password" required></label>
          <label>Nouveau <input name="nouveau" type="password" autocomplete="new-password" minlength="8" required></label>
        </div>
        <button class="btn ghost" type="submit">Changer le mot de passe</button>
      </form>
    </div>

    <div class="links">
      <a class="btn ghost" href="index.php#collection">Voir la collection</a>
      <a class="btn ghost" href="deconnexion.php?t=<?= csrf() ?>">Se déconnecter</a>
    </div>
  </div>
</main>
<?php require __DIR__ . '/inc/footer.php'; ?>
