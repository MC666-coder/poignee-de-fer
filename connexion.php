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
    <?php if (!wa_entrant_pret() && (wa_code_pret() || (SMS_MODE === 'textbee' && TEXTBEE_API_KEY !== '' && TEXTBEE_DEVICE_ID !== ''))): ?>
      <p class="alt"><a href="mot-de-passe-oublie.php">Mot de passe oublié ?</a></p>
    <?php else: // lien automatique par WhatsApp (+241), ou à défaut le client nous écrit au +33 ?>
      <div class="oubli">
        <b>Mot de passe oublié ?</b>
        <?php if (wa_entrant_pret()): ?>
        <span>Envoyez « <?= e(WA_MOT_CLE_MDP) ?> » sur WhatsApp <b>depuis le numéro de votre compte</b> : vous recevez aussitôt un lien pour en choisir un nouveau.</span>
        <?php else: ?>
        <span>Écrivez-nous sur WhatsApp : nous vous envoyons un lien pour en choisir un nouveau, en quelques minutes.</span>
        <?php endif; ?>
        <a class="btn wa" href="<?= e(wa_entrant_pret() ? wa_lien_mdp() : wa_lien('Bonjour ' . BOUTIQUE . ' 👋 J\'ai oublié le mot de passe de mon compte. Pouvez-vous m\'envoyer un lien pour le changer ?')) ?>" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Z"/></svg><?= wa_entrant_pret() ? 'Recevoir mon lien sur WhatsApp' : 'Nous écrire sur WhatsApp' ?></a>
      </div>
    <?php endif; ?>
    <p class="alt">Pas encore de compte ? <a href="inscription.php?retour=<?= e(rawurlencode($retour)) ?>">Créer mon compte</a></p>
  </div>
</main>
<?php require __DIR__ . '/inc/footer.php'; ?>
