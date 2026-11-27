<?php
require __DIR__ . '/inc/auth.php';
require __DIR__ . '/inc/sms.php';
if (client()) rediriger('compte.php');

$err = '';
$envoye = false;
$v = ['indicatif' => '241', 'numero' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v['indicatif'] = $_POST['indicatif'] ?? '241';
    $v['numero'] = trim($_POST['numero'] ?? '');
    $tel = normaliser_tel($v['indicatif'], $v['numero']);

    if (!csrf_ok()) {
        $err = 'La page a expiré. Réessayez.';
    } elseif (!$tel) {
        $err = 'Ce numéro de téléphone ne semble pas valide.';
    } elseif (trop_de_tentatives('sms-ip:' . ip(), 5, 3600) || time() - ($_SESSION['reset_t'] ?? 0) < 120) {
        $err = 'Un SMS vient déjà d\'être demandé. Patientez 2 minutes avant de réessayer.';
    } else {
        $_SESSION['reset_t'] = time();
        noter_tentative('sms-ip:' . ip());
        $st = db()->prepare('SELECT id, telephone FROM clients WHERE telephone IN (?, ?)');
        $st->execute(variantes_tel($tel));
        if ($c = $st->fetch()) {
            // 3 SMS maximum par heure et par compte,
            // et pas plus d'un SMS toutes les 2 minutes
            $st = db()->prepare('SELECT COUNT(*) n, MAX(cree_le) d FROM reinitialisations WHERE client_id = ? AND cree_le > ?');
            $st->execute([$c['id'], date('Y-m-d H:i:s', time() - 3600)]);
            $h = $st->fetch();
            if (!url_site()) {
                error_log('Mot de passe oublié : SITE_URL est vide dans inc/secrets.php, aucun lien envoyé.');
            } elseif ($h['n'] < 3 && (!$h['d'] || strtotime($h['d']) < time() - 120)) {
                $jeton = bin2hex(random_bytes(32));
                db()->prepare('UPDATE reinitialisations SET utilise = 1 WHERE client_id = ?')->execute([$c['id']]);
                db()->prepare('INSERT INTO reinitialisations (client_id, jeton, expire_le, cree_le) VALUES (?, ?, ?, ?)')
                    ->execute([$c['id'], hash('sha256', $jeton), date('Y-m-d H:i:s', time() + 1800), now()]);
                $lien = url_site() . '/reinitialiser.php?t=' . $jeton;
                envoyer_sms($c['telephone'], BOUTIQUE . " : pour choisir un nouveau mot de passe, ouvrez ce lien (valable 30 min) : $lien");
            }
        }
        // Même message que le numéro existe ou non (on ne révèle pas qui est client)
        $envoye = true;
    }
}

$titre = 'Mot de passe oublié — Poignée de Fer';
require __DIR__ . '/inc/header.php';
?>
<main>
  <div class="auth">
    <h1>Mot de passe oublié</h1>
    <?php if ($envoye): ?>
      <p class="sub">Si ce numéro correspond à un compte, vous allez recevoir un SMS avec un lien pour choisir un nouveau mot de passe. Le lien est valable 30 minutes.</p>
      <?php if (SMS_MODE === 'test' && en_local() && !empty($_SESSION['sms_test'])): ?>
        <div class="msg ok"><b>Mode test : aucun SMS réel n'est parti.</b><br>SMS pour <?= e($_SESSION['sms_test']['a']) ?> :<br><?= preg_replace('#(https?://\S+)#', '<a href="$1" style="color:inherit;word-break:break-all">$1</a>', e($_SESSION['sms_test']['texte'])) ?></div>
        <?php unset($_SESSION['sms_test']); ?>
      <?php endif; ?>
      <div class="f"><a class="btn ghost" href="connexion.php">Retour à la connexion</a></div>
    <?php else: ?>
      <p class="sub">Entrez le numéro WhatsApp de votre compte. Vous recevrez un lien par SMS.</p>
      <?php if ($err): ?><div class="msg err"><?= e($err) ?></div><?php endif; ?>
      <form class="f" method="post" novalidate>
        <?= csrf_field() ?>
        <label>Numéro de téléphone
          <div class="tel">
            <select name="indicatif" aria-label="Indicatif du pays">
              <?php foreach (INDICATIFS as $k => $l): ?><option value="<?= $k ?>" <?= $v['indicatif'] == $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
            <input name="numero" type="tel" inputmode="tel" autocomplete="tel-national" placeholder="77 12 34 56" required value="<?= e($v['numero']) ?>">
          </div>
        </label>
        <button class="btn gold" type="submit">Recevoir le lien par SMS</button>
      </form>
      <p class="alt"><a href="connexion.php">Retour à la connexion</a></p>
    <?php endif; ?>
  </div>
</main>
<?php require __DIR__ . '/inc/footer.php'; ?>
