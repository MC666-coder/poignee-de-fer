<?php
// Deuxième étape de la connexion admin : le code à 6 chiffres
//   · application d'authentification (si activée)
//   · ou code reçu par e-mail (secours, ou tant que l'application n'est pas encore activée)
//   · ou un des 10 codes de secours imprimés
require __DIR__ . '/_base.php';

$p = $_SESSION['adm2fa'] ?? null;
$a = null;
if ($p && time() - $p['debut'] < 600) {
    $st = db()->prepare('SELECT * FROM admins WHERE id = ?');
    $st->execute([$p['id']]);
    $a = $st->fetch() ?: null;
}
if (!$a) {
    unset($_SESSION['adm2fa']);
    flash('Le délai de 10 minutes est dépassé. Reconnectez-vous.');
    rediriger('connexion.php');
}

$modes = $a['totp_actif'] ? ['app', 'mail', 'secours'] : ['mail'];
$mode = in_array($_GET['mode'] ?? $_POST['mode'] ?? '', $modes, true) ? ($_GET['mode'] ?? $_POST['mode']) : $modes[0];
$err = '';
$info = '';
$kId = 'adm-id:' . strtolower($a['identifiant']);

// Envoi (ou renvoi) du code par e-mail : 1 par minute, 5 par heure
$envoyer = function () use ($a, &$err, &$info) {
    if (time() - ($_SESSION['adm2fa']['mail_t'] ?? 0) < 60) { $err = 'Un code vient de partir. Attendez une minute avant d\'en demander un autre.'; return; }
    if (trop_de_tentatives('adm-code-mail:' . $a['id'], 5, 3600)) { $err = 'Trop de codes demandés. Réessayez dans une heure, ou utilisez un code de secours.'; return; }
    noter_tentative('adm-code-mail:' . $a['id']);
    $_SESSION['adm2fa']['mail_t'] = time();
    $_SESSION['adm2fa']['mail_ok'] = envoyer_code_mail($a);
    if ($_SESSION['adm2fa']['mail_ok']) $info = 'Un nouveau code vient de partir à ' . masquer_email($a['email']) . '.';
};
function masquer_email(?string $m): string {
    if (!$m || !str_contains($m, '@')) return 'votre adresse e-mail';
    [$u, $d] = explode('@', $m, 2);
    return mb_substr($u, 0, 2) . str_repeat('•', max(2, mb_strlen($u) - 2)) . '@' . $d;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $mode === 'mail' && $a['totp_actif'] && isset($_GET['envoyer'])) $envoyer();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) $err = 'La page a expiré. Réessayez.';
    elseif (($_POST['action'] ?? '') === 'renvoyer') $envoyer();
    elseif (trop_de_tentatives($kId, 10, 3600) || trop_de_tentatives('adm-ip:' . ip(), 5, 900)) $err = 'Trop de tentatives. Accès bloqué pendant 15 minutes.';
    else {
        $code = preg_replace('/\s+/', '', (string)($_POST['code'] ?? ''));
        $bon = false; $comment = '';
        if ($mode === 'app') {
            $pas = totp_verifier((string)$a['totp_cle'], $code, (int)$a['totp_dernier']);
            if ($pas) { db()->prepare('UPDATE admins SET totp_dernier = ? WHERE id = ?')->execute([$pas, $a['id']]); $bon = true; }
        } elseif ($mode === 'mail') {
            $bon = verifier_code_mail((int)$a['id'], $code);
            $comment = 'code reçu par e-mail';
        } else {
            $liste = json_decode((string)$a['codes_secours'], true) ?: [];
            $h = code_secours_hash($code);
            $reste = array_values(array_filter($liste, fn($x) => !hash_equals($x, $h)));
            if (strlen(code_secours_norme($code)) === 8 && count($reste) < count($liste)) {
                db()->prepare('UPDATE admins SET codes_secours = ? WHERE id = ?')->execute([json_encode($reste), $a['id']]);
                journaliser($a['identifiant'], 'equipe', '2fa', null, 's\'est connecté avec un code de secours (il en reste ' . count($reste) . ')');
                $bon = true; $comment = 'code de secours';
            }
        }
        if ($bon) {
            if (!empty($_POST['memoriser'])) memoriser_appareil((int)$a['id']);
            finir_connexion($a, $comment);
        }
        noter_tentative($kId, 'adm-ip:' . ip());
        $_SESSION['adm2fa']['essais'] = ($_SESSION['adm2fa']['essais'] ?? 0) + 1;
        journal_admin($a['identifiant'] . ' (code)', false);
        if ($_SESSION['adm2fa']['essais'] >= 5) {
            unset($_SESSION['adm2fa']);
            flash('Trop de codes incorrects. Reconnectez-vous depuis le début.');
            rediriger('connexion.php');
        }
        $err = $mode === 'secours' ? 'Ce code de secours est incorrect ou a déjà servi.' : 'Code incorrect ou expiré. Vérifiez et réessayez.';
    }
}

$mailOk = $_SESSION['adm2fa']['mail_ok'] ?? null;
admin_haut('Vérification');
?>
<div class="auth">
  <h1>Vérification</h1>
  <?php if ($mode === 'app'): ?>
    <p class="sub">Ouvrez votre application d'authentification et tapez le code à 6 chiffres affiché pour <b>Poignee de Fer</b>.</p>
  <?php elseif ($mode === 'mail'): ?>
    <p class="sub"><?= $a['totp_actif'] ? 'Code de secours par e-mail.' : 'Pour votre sécurité, un code à 6 chiffres vient de partir par e-mail.' ?>
      <?php if ($mailOk !== null): ?><br>Adresse : <b><?= e(masquer_email($a['email'])) ?></b> · valable 10 minutes.<?php endif; ?></p>
  <?php else: ?>
    <p class="sub">Tapez un de vos 10 codes de secours (format ABCD-EFGH). Chaque code ne sert qu'une fois.</p>
  <?php endif; ?>

  <?php if ($err): ?><div class="msg err"><?= e($err) ?></div><?php endif; ?>
  <?php if ($info): ?><div class="msg ok"><?= e($info) ?></div><?php endif; ?>
  <?php if ($mode === 'mail' && $mailOk === false): ?>
    <div class="msg err">L'e-mail n'a pas pu partir. <?= $a['email'] ? 'Les réglages e-mail (MAIL_MODE / SMTP dans inc/config.php) ne sont peut-être pas faits.' : 'Ce compte n\'a pas d\'adresse e-mail.' ?><?= $a['totp_actif'] ? ' Utilisez l\'application ou un code de secours.' : '' ?></div>
  <?php endif; ?>
  <?php if ($mode === 'mail' && MAIL_MODE === 'test' && en_local() && !empty($_SESSION['mail_test'])): ?>
    <div class="msg ok"><b>Mode test (sur ton PC seulement) : aucun e-mail réel n'est parti.</b><br><?= nl2br(e($_SESSION['mail_test']['texte'])) ?></div>
  <?php endif; ?>

  <?php if ($mode !== 'mail' || $mailOk !== null): ?>
  <form class="f" method="post" action="verification.php" autocomplete="off">
    <?= csrf_field() ?><input type="hidden" name="mode" value="<?= e($mode) ?>">
    <label><?= $mode === 'secours' ? 'Code de secours' : 'Code à 6 chiffres' ?>
      <input name="code" required autofocus class="code-2fa"
        <?= $mode === 'secours' ? 'maxlength="9" placeholder="ABCD-EFGH" autocapitalize="characters"' : 'inputmode="numeric" pattern="[0-9 ]*" maxlength="7" placeholder="123456" autocomplete="one-time-code"' ?>>
    </label>
    <label class="sans"><input type="checkbox" name="memoriser" value="1" style="width:auto;min-height:0"> Se souvenir de cet appareil pendant 30 jours</label>
    <button class="btn gold" type="submit">Valider</button>
  </form>
  <?php endif; ?>

  <div class="alt" style="display:grid;gap:8px;margin-top:20px">
    <?php if ($mode === 'mail'): ?>
      <form method="post" action="verification.php" style="margin:0"><?= csrf_field() ?><input type="hidden" name="mode" value="mail"><input type="hidden" name="action" value="renvoyer">
        <button class="lien-btn" type="submit">Renvoyer un code par e-mail</button></form>
    <?php endif; ?>
    <?php if ($a['totp_actif']): ?>
      <?php if ($mode !== 'app'): ?><a href="verification.php?mode=app">Utiliser l'application d'authentification</a><?php endif; ?>
      <?php if ($mode !== 'mail'): ?><a href="verification.php?mode=mail&amp;envoyer=1">Je n'ai pas mon téléphone : recevoir un code par e-mail</a><?php endif; ?>
      <?php if ($mode !== 'secours'): ?><a href="verification.php?mode=secours">Utiliser un code de secours</a><?php endif; ?>
    <?php endif; ?>
    <a href="connexion.php">← Recommencer la connexion</a>
  </div>
</div>
<?php admin_bas();
