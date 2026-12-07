<?php
// Mot de passe oublié (clients) en 2 étapes :
// 1. le client donne son numéro → il reçoit un code à 6 chiffres sur WhatsApp (ou par SMS si textbee est réglé)
// 2. il tape le code et choisit son nouveau mot de passe (10 minutes, 5 essais maximum)
require __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/sms.php';
if (client()) rediriger('compte.php');

const CODE_ESSAIS = 5;

if (isset($_GET['recommencer'])) { unset($_SESSION['reset_jeton'], $_SESSION['reset_tel'], $_SESSION['code_test']); rediriger('mot-de-passe-oublie.php'); }

$err = '';
$v = ['indicatif' => '241', 'numero' => ''];
$etape = isset($_SESSION['reset_jeton']) ? 'code' : 'numero';

// ---------- étape 1 : envoyer un code ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'demander') {
    $v = ['indicatif' => (string)($_POST['indicatif'] ?? '241'), 'numero' => trim((string)($_POST['numero'] ?? ''))];
    $tel = normaliser_tel($v['indicatif'], $v['numero']);
    if (!csrf_ok()) $err = 'La page a expiré. Réessayez.';
    elseif (!$tel) $err = 'Ce numéro ne semble pas valide.';
    elseif (trop_de_tentatives('code-ip:' . ip(), 5, 3600) || time() - ($_SESSION['reset_t'] ?? 0) < 60) $err = 'Un code vient déjà d\'être demandé. Patientez une minute avant de réessayer.';
    else {
        $_SESSION['reset_t'] = time();
        noter_tentative('code-ip:' . ip());
        $jeton = bin2hex(random_bytes(32));                // ce que garde la session (le code, lui, n'est jamais stocké en clair)
        $st = db()->prepare('SELECT id, telephone FROM clients WHERE telephone IN (?, ?)');
        $st->execute(variantes_tel($tel));
        if ($c = $st->fetch()) {
            // 3 codes maximum par heure et par compte
            $st = db()->prepare('SELECT COUNT(*) FROM reinitialisations WHERE client_id = ? AND cree_le > ?');
            $st->execute([$c['id'], date('Y-m-d H:i:s', time() - 3600)]);
            if ((int)$st->fetchColumn() < 3) {
                $code = sprintf('%06d', random_int(0, 999999));
                db()->prepare('UPDATE reinitialisations SET utilise = 1 WHERE client_id = ?')->execute([$c['id']]);
                db()->prepare('INSERT INTO reinitialisations (client_id, jeton, expire_le, cree_le, code_hash, essais) VALUES (?, ?, ?, ?, ?, 0)')
                    ->execute([$c['id'], hash('sha256', $jeton), date('Y-m-d H:i:s', time() + WA_CODE_MINUTES * 60), now(), password_hash($code, PASSWORD_DEFAULT)]);
                $parti = wa_envoyer_code($c['telephone'], $code);
                // SMS sans accents : il tient en 1 seul SMS (un accent fait passer la limite de 160 à 70 caractères)
                if (!$parti && sms_pret()) $parti = envoyer_sms($c['telephone'], "Poignee de Fer : votre code est $code (valable " . WA_CODE_MINUTES . " min). Ne le donnez a personne.");
                if (!$parti && en_local()) $_SESSION['code_test'] = $code;      // sur ton PC uniquement : le code s'affiche à l'écran
                if (!$parti && !en_local()) error_log('Mot de passe oublié : aucun moyen d\'envoyer le code (modèle WhatsApp non validé et SMS non réglé).');
            }
        }
        // Même suite que le numéro soit client ou non : on ne révèle pas qui a un compte
        $_SESSION['reset_jeton'] = $jeton;
        $_SESSION['reset_tel'] = tel_lisible($tel);
        rediriger('mot-de-passe-oublie.php');
    }
}

// ---------- étape 2 : vérifier le code et changer le mot de passe ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'verifier' && isset($_SESSION['reset_jeton'])) {
    $code = preg_replace('/\D+/', '', (string)($_POST['code'] ?? ''));
    $mdp = (string)($_POST['mdp'] ?? '');
    $st = db()->prepare('SELECT * FROM reinitialisations WHERE jeton = ? AND utilise = 0 AND expire_le > ? AND code_hash IS NOT NULL');
    $st->execute([hash('sha256', $_SESSION['reset_jeton']), now()]);
    $r = $st->fetch();
    if (!csrf_ok()) $err = 'La page a expiré. Réessayez.';
    elseif (trop_de_tentatives('code-essai:' . ip(), 20, 3600)) $err = 'Trop d\'essais. Réessayez dans une heure.';
    elseif (!$r) { noter_tentative('code-essai:' . ip()); $err = 'Ce code n\'est plus valable ou est incorrect. Demandez un nouveau code.'; }
    elseif (strlen($code) !== 6 || !password_verify($code, $r['code_hash'])) {
        noter_tentative('code-essai:' . ip());
        $essais = (int)$r['essais'] + 1;
        db()->prepare('UPDATE reinitialisations SET essais = ?, utilise = ? WHERE id = ?')->execute([$essais, $essais >= CODE_ESSAIS ? 1 : 0, $r['id']]);
        $reste = CODE_ESSAIS - $essais;
        $err = $reste > 0 ? "Code incorrect. Il vous reste $reste essai" . ($reste > 1 ? 's' : '') . '.' : 'Code incorrect trop de fois. Demandez un nouveau code.';
    }
    elseif ($m = mdp_probleme($mdp)) $err = $m;
    elseif ($mdp !== ($_POST['mdp2'] ?? '')) $err = 'Les deux mots de passe ne sont pas identiques.';
    else {
        db()->prepare('UPDATE clients SET mot_de_passe = ? WHERE id = ?')->execute([password_hash($mdp, PASSWORD_DEFAULT), $r['client_id']]);
        db()->prepare('UPDATE reinitialisations SET utilise = 1 WHERE client_id = ?')->execute([$r['client_id']]);
        unset($_SESSION['reset_jeton'], $_SESSION['reset_tel'], $_SESSION['code_test'], $_SESSION['client_id'], $_SESSION['client_fp']);
        $_SESSION['flash'] = 'Votre mot de passe est changé. Connectez-vous avec le nouveau.';
        rediriger('connexion.php');
    }
}

$codeTest = $_SESSION['code_test'] ?? null;
// Aucun moyen d'envoyer un code (modèle WhatsApp pas encore validé par Meta, pas de SMS) : le client nous écrit
$canal = wa_code_pret() || sms_pret() || en_local();
if (!$canal || wa_entrant_pret()) $etape = 'aide';   // avec les messages reçus sur le +241, le lien arrive tout seul
$titre = 'Mot de passe oublié — Poignée de Fer';
require __DIR__ . '/inc/header.php';
?>
<main>
  <div class="auth">
    <h1>Mot de passe oublié</h1>
    <?php if ($etape === 'aide'): ?>
      <?php if (wa_entrant_pret()): ?>
      <p class="sub">Pas de panique : envoyez « <b><?= e(WA_MOT_CLE_MDP) ?></b> » sur WhatsApp <b>depuis le numéro de votre compte</b>. Vous recevez aussitôt un lien pour choisir un nouveau mot de passe, valable 30 minutes.</p>
      <div class="f">
        <a class="btn gold" href="<?= e(wa_lien_mdp()) ?>" target="_blank" rel="noopener">Recevoir mon lien sur WhatsApp</a>
        <a class="btn ghost" href="connexion.php">Retour à la connexion</a>
      </div>
      <?php else: ?>
      <p class="sub">Pas de panique : écrivez-nous sur WhatsApp depuis le numéro de votre compte. Nous vous envoyons un lien pour choisir un nouveau mot de passe, en quelques minutes.</p>
      <div class="f">
        <a class="btn gold" href="<?= e(wa_lien('Bonjour ' . BOUTIQUE . ' 👋 J\'ai oublié le mot de passe de mon compte. Pouvez-vous m\'envoyer un lien pour le changer ?')) ?>" target="_blank" rel="noopener">Nous écrire sur WhatsApp</a>
        <a class="btn ghost" href="connexion.php">Retour à la connexion</a>
      </div>
      <?php endif; ?>
    <?php elseif ($etape === 'code'): ?>
      <p class="sub">Si le numéro <b><?= e($_SESSION['reset_tel'] ?? '') ?></b> correspond à un compte, vous venez de recevoir un <b>code à 6 chiffres</b> par <?= wa_code_pret() ? 'WhatsApp' : 'SMS' ?>. Il est valable <?= WA_CODE_MINUTES ?> minutes.</p>
      <?php if ($codeTest && en_local()): ?><div class="msg ok"><b>Mode test (sur ton PC uniquement) :</b> aucun message n'est parti. Le code est <b><?= e($codeTest) ?></b>.</div><?php endif; ?>
      <?php if ($err): ?><div class="msg err"><?= e($err) ?></div><?php endif; ?>
      <form class="f" method="post" autocomplete="off">
        <?= csrf_field() ?><input type="hidden" name="action" value="verifier">
        <label>Code reçu <input name="code" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" placeholder="123456" autocomplete="one-time-code" required autofocus></label>
        <label>Nouveau mot de passe <input name="mdp" type="password" autocomplete="new-password" minlength="8" required></label>
        <label>Confirmer <input name="mdp2" type="password" autocomplete="new-password" minlength="8" required></label>
        <p class="opt" style="margin:-8px 0 0;font-size:13px">Au moins 8 caractères, avec des lettres et des chiffres.</p>
        <button class="btn gold" type="submit">Changer mon mot de passe</button>
      </form>
      <p class="alt">Pas reçu de code ? <a href="mot-de-passe-oublie.php?recommencer=1">Recommencer</a> · <a href="connexion.php">Retour à la connexion</a></p>
    <?php else: ?>
      <p class="sub">Entrez le numéro de votre compte : vous recevrez un code à 6 chiffres par <?= wa_code_pret() ? 'WhatsApp' : 'SMS' ?>.</p>
      <?php if ($err): ?><div class="msg err"><?= e($err) ?></div><?php endif; ?>
      <form class="f" method="post" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="demander">
        <label>Numéro WhatsApp
          <div class="tel">
            <select name="indicatif" aria-label="Indicatif du pays">
              <?php foreach (INDICATIFS as $k => $l): ?><option value="<?= $k ?>" <?= $v['indicatif'] == $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
            <input name="numero" type="tel" inputmode="tel" autocomplete="tel-national" placeholder="77 12 34 56" required value="<?= e($v['numero']) ?>">
          </div>
        </label>
        <button class="btn gold" type="submit">Recevoir le code</button>
      </form>
      <p class="alt"><a href="connexion.php">Retour à la connexion</a></p>
    <?php endif; ?>
  </div>
</main>
<?php require __DIR__ . '/inc/footer.php'; ?>
