<?php
require __DIR__ . '/_base.php';

$err = '';
$envoye = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    if (!csrf_ok()) $err = 'La page a expiré. Réessayez.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = "Cette adresse e-mail n'est pas valide.";
    elseif (trop_de_tentatives('adm-mail-ip:' . ip(), 3, 3600)) $err = 'Trop de demandes. Réessayez dans une heure.';
    else {
        noter_tentative('adm-mail-ip:' . ip());
        $st = db()->prepare('SELECT id, identifiant, email FROM admins WHERE email = ?');
        $st->execute([$email]);
        if (($a = $st->fetch()) && !url_site()) {
            error_log('Mot de passe admin oublié : SITE_URL est vide dans inc/secrets.php, aucun lien envoyé.');
        } elseif ($a) {
            $jeton = bin2hex(random_bytes(32));
            db()->prepare('UPDATE admin_reinit SET utilise = 1 WHERE admin_id = ?')->execute([$a['id']]);
            db()->prepare('INSERT INTO admin_reinit (admin_id, jeton, expire_le, cree_le) VALUES (?, ?, ?, ?)')
                ->execute([$a['id'], hash('sha256', $jeton), date('Y-m-d H:i:s', time() + 1800), now()]);
            $lien = url_site() . '/admin/reinitialiser.php?t=' . $jeton;
            $nom = $a['identifiant'];
            $texte = "Bonjour $nom,\n\nIl semble que vous ayez oublié le mot de passe de votre espace admin " . BOUTIQUE . ". Pas d'inquiétude, ça arrive à tout le monde !\n\n"
                . "Pour en choisir un nouveau, ouvrez ce lien (valable 30 minutes, une seule fois) :\n$lien\n\n"
                . "Vous n'avez rien demandé ? Ignorez simplement cet e-mail : votre mot de passe actuel reste valable. Si cela se reproduit, prévenez votre associé.\n\n"
                . "À très vite,\nL'équipe " . BOUTIQUE;
            $html = mail_gabarit('Mot de passe oublié ?',
                '<p style="margin:0 0 12px">Bonjour <strong>' . mail_h($nom) . '</strong>,</p>'
                . '<p style="margin:0 0 12px">Il semble que vous ayez oublié le mot de passe de votre espace admin ' . mail_h(BOUTIQUE) . '. Pas d\'inquiétude, ça arrive à tout le monde !</p>'
                . '<p style="margin:0">Pour en choisir un nouveau, il suffit de cliquer sur le bouton ci-dessous :</p>'
                . mail_bouton('Choisir un nouveau mot de passe', $lien)
                . mail_note('Ce lien est valable <strong>30 minutes</strong> et ne fonctionne qu\'une seule fois. Si le bouton ne marche pas, copiez cette adresse dans votre navigateur :<br><span style="word-break:break-all;color:#a8692f">' . mail_h($lien) . '</span>')
                . mail_alerte('<strong>Vous n\'avez rien demandé ?</strong> Ignorez simplement cet e-mail : votre mot de passe actuel reste valable. Si cela se reproduit, prévenez votre associé.'));
            $ok = envoyer_mail($a['email'], 'Mot de passe oublié ? Choisissez-en un nouveau — ' . BOUTIQUE, $texte, $html);
            // même réponse que l'adresse existe ou non : on ne révèle pas quels e-mails sont des comptes admin
            if (!$ok) error_log("Mot de passe admin oublié : l'e-mail n'a pas pu partir (réglages Gmail ?).");
        }
        if (!$err) $envoye = true;
    }
}

admin_haut('Mot de passe oublié');
?>
<div class="auth">
  <h1>Mot de passe oublié</h1>
  <?php if ($envoye): ?>
    <p class="sub">Si cette adresse correspond à un compte admin, un e-mail vient de partir avec un lien valable 30 minutes.</p>
    <?php if (MAIL_MODE === 'test' && en_local() && !empty($_SESSION['mail_test'])): ?>
      <div class="msg ok"><b>Mode test : aucun e-mail réel n'est parti.</b><br>À : <?= e($_SESSION['mail_test']['a']) ?><br><?= nl2br(preg_replace('#(https?://\S+)#', '<a href="$1" style="color:inherit;word-break:break-all">$1</a>', e($_SESSION['mail_test']['texte']))) ?></div>
      <?php unset($_SESSION['mail_test']); ?>
    <?php endif; ?>
    <div class="f"><a class="btn ghost" href="connexion.php">Retour à la connexion</a></div>
  <?php else: ?>
    <p class="sub">Entrez l'e-mail de votre compte admin. Vous recevrez un lien pour choisir un nouveau mot de passe.</p>
    <?php if ($err): ?><div class="msg err"><?= e($err) ?></div><?php endif; ?>
    <form class="f" method="post">
      <?= csrf_field() ?>
      <label>E-mail <input name="email" type="email" autocomplete="email" required autofocus></label>
      <button class="btn gold" type="submit">Recevoir le lien</button>
    </form>
    <p class="alt"><a href="connexion.php">Retour à la connexion</a></p>
  <?php endif; ?>
</div>
<?php admin_bas();
