<?php
// Page « Sécurité » : double authentification (activation, codes de secours, changement de téléphone)
// et appareils de confiance. Accessible même avant l'activation (c'est ici qu'on l'active).
require __DIR__ . '/_base.php';
$moi = exiger_admin(true);
$err = '';

// Vérifie le code de l'application ACTUELLE (ou un code de secours) avant une action sensible
$preuve = function (string $code) use ($moi): bool {
    $code = preg_replace('/\s+/', '', $code);
    if ($pas = totp_verifier((string)$moi['totp_cle'], $code, (int)$moi['totp_dernier'])) {
        db()->prepare('UPDATE admins SET totp_dernier = ? WHERE id = ?')->execute([$pas, $moi['id']]);
        return true;
    }
    $liste = json_decode((string)$moi['codes_secours'], true) ?: [];
    $reste = array_values(array_filter($liste, fn($x) => !hash_equals($x, code_secours_hash($code))));
    if (strlen(code_secours_norme($code)) === 8 && count($reste) < count($liste)) {
        db()->prepare('UPDATE admins SET codes_secours = ? WHERE id = ?')->execute([json_encode($reste), $moi['id']]);
        return true;
    }
    return false;
};
$nouveauxCodes = function () use ($moi): array {
    $codes = codes_secours_nouveaux();
    db()->prepare('UPDATE admins SET codes_secours = ? WHERE id = ?')->execute([json_encode(array_map('code_secours_hash', $codes)), $moi['id']]);
    return $codes;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $code = (string)($_POST['code'] ?? '');
    if (!csrf_ok()) $err = 'La page a expiré. Réessayez.';
    elseif ($action === 'mail_test' && !est_principal($moi)) $err = "Cette action est réservée à l'admin principal.";
    elseif ($action === 'mail_test') {
        // vérifie les réglages e-mail (SMTP) en écrivant à l'adresse de l'admin connecté
        if (empty($moi['email'])) $err = 'Votre compte n\'a pas d\'adresse e-mail.';
        elseif (trop_de_tentatives('mail-test:' . $moi['id'], 10, 3600)) $err = 'Trop d\'essais (10 par heure). Réessayez plus tard.';
        else {
            noter_tentative('mail-test:' . $moi['id']);
            $ok = envoyer_mail($moi['email'], 'Test des e-mails — ' . BOUTIQUE,
                "Bonjour {$moi['identifiant']},\n\nCet e-mail confirme que l'envoi fonctionne depuis le site " . BOUTIQUE . ".\nServeur : " . SMTP_HOTE . ':' . SMTP_PORT . "\n\nL'équipe Poignée de Fer");
            if ($ok && MAIL_MODE === 'test') flash('Mode test : rien n\'est parti (MAIL_MODE = « test »). Passez MAIL_MODE à « smtp » pour un vrai envoi.');
            elseif ($ok) flash('E-mail de test envoyé à ' . $moi['email'] . ' : regardez votre boîte (et les spams).');
            else $err = 'L\'e-mail de test n\'est pas parti. ' . (mail_derniere_erreur() ?? '');
            if (!$err) rediriger('securite.php#emails');
        }
    }
    elseif (trop_de_tentatives('adm-secu:' . $moi['id'], 8, 900)) $err = 'Trop d\'essais. Réessayez dans 15 minutes.';
    elseif ($action === 'activer') {
        // confirmer la nouvelle application avec un premier code
        $cle = $_SESSION['totp_nouvelle'] ?? '';
        $pas = $cle ? totp_verifier($cle, preg_replace('/\s+/', '', $code)) : null;
        if (!$pas) { noter_tentative('adm-secu:' . $moi['id']); $err = 'Code incorrect. Vérifiez que l\'heure de votre téléphone est à jour, puis tapez le code affiché maintenant.'; }
        else {
            $change = (bool)$moi['totp_actif'];
            db()->prepare('UPDATE admins SET totp_cle = ?, totp_actif = 1, totp_dernier = ? WHERE id = ?')->execute([$cle, $pas, $moi['id']]);
            unset($_SESSION['totp_nouvelle'], $_SESSION['totp_changement']);
            $_SESSION['codes_a_montrer'] = $nouveauxCodes();
            journaliser($moi['identifiant'], 'equipe', '2fa', null, $change ? 'a changé de téléphone pour la double authentification' : 'a activé la double authentification');
            flash($change ? 'Nouveau téléphone enregistré. L\'ancien ne donne plus de codes valables.' : 'Double authentification activée. Gardez précieusement vos codes de secours ci-dessous.');
            rediriger('securite.php');
        }
    } elseif ($action === 'changer' || $action === 'codes') {
        if (!$moi['totp_actif']) $err = 'Activez d\'abord la double authentification.';
        elseif (!$preuve($code)) { noter_tentative('adm-secu:' . $moi['id']); $err = 'Code incorrect. Tapez le code actuel de votre application, ou un code de secours.'; }
        elseif ($action === 'changer') { $_SESSION['totp_changement'] = true; unset($_SESSION['totp_nouvelle']); rediriger('securite.php#activer'); }
        else {
            $_SESSION['codes_a_montrer'] = $nouveauxCodes();
            journaliser($moi['identifiant'], 'equipe', '2fa', null, 'a créé de nouveaux codes de secours');
            flash('Nouveaux codes de secours créés. Les anciens ne marchent plus.');
            rediriger('securite.php');
        }
    } elseif ($action === 'oublier') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) db()->prepare('DELETE FROM appareils_confiance WHERE id = ? AND admin_id = ?')->execute([$id, $moi['id']]);
        else oublier_appareils((int)$moi['id']);
        journaliser($moi['identifiant'], 'equipe', '2fa', null, $id ? 'a retiré un appareil de confiance' : 'a retiré tous ses appareils de confiance');
        flash($id ? 'Appareil retiré : il demandera de nouveau le code.' : 'Tous les appareils demanderont de nouveau le code.');
        rediriger('securite.php');
    } elseif ($action === 'annuler') {
        unset($_SESSION['totp_changement'], $_SESSION['totp_nouvelle']);
        rediriger('securite.php');
    }
}

// Activation (ou changement de téléphone) : une nouvelle clé, gardée en session jusqu'à confirmation
$enActivation = !$moi['totp_actif'] || !empty($_SESSION['totp_changement']);
if ($enActivation && empty($_SESSION['totp_nouvelle'])) $_SESSION['totp_nouvelle'] = totp_nouvelle_cle();
$cle = $_SESSION['totp_nouvelle'] ?? '';
$codesAMontrer = $_SESSION['codes_a_montrer'] ?? null;
unset($_SESSION['codes_a_montrer']);
$nbCodes = count(json_decode((string)$moi['codes_secours'], true) ?: []);

$st = db()->prepare('SELECT * FROM appareils_confiance WHERE admin_id = ? AND expire_le > ? ORDER BY vu_le DESC');
$st->execute([$moi['id'], now()]);
$appareils = $st->fetchAll();
$ici = hash('sha256', (string)($_COOKIE[APPAREIL_COOKIE] ?? ''));

admin_haut('Sécurité', 'securite');
?>
<h1 class="t">Sécurité</h1>
<p class="lead">La double authentification protège votre compte : même avec votre mot de passe, personne ne peut entrer sans le code à 6 chiffres de votre téléphone.</p>
<?php if ($err): ?><div class="msg err"><?= e($err) ?></div><?php endif; ?>

<?php if ($codesAMontrer): ?>
<section class="panel secours" id="codes">
  <h2>Vos 10 codes de secours</h2>
  <p>Si vous perdez votre téléphone, chacun de ces codes permet de se connecter <b>une seule fois</b>. Imprimez-les ou recopiez-les, et rangez-les en lieu sûr (pas dans le téléphone). <b>Ils ne seront plus jamais affichés.</b></p>
  <ol class="codes"><?php foreach ($codesAMontrer as $c): ?><li><?= e($c) ?></li><?php endforeach; ?></ol>
  <button type="button" class="sbtn" data-imprimer>Imprimer les codes</button>
</section>
<?php endif; ?>

<?php if ($enActivation): ?>
<section class="panel" id="activer">
  <h2><?= $moi['totp_actif'] ? 'Changer de téléphone' : 'Activer la double authentification' ?></h2>
  <div class="tfa">
    <ol class="tfa-steps">
      <li><b>Installez une application d'authentification</b> sur votre téléphone : <b>Google Authenticator</b> ou <b>Microsoft Authenticator</b> (gratuites, App Store / Play Store).</li>
      <li><b>Dans l'application, touchez « + »</b> puis « Scanner un code QR », et visez le code ci-contre.<br>
        <small>Impossible de scanner ? Choisissez « Saisir une clé » et tapez : <code class="cle"><?= e(cle_lisible($cle)) ?></code> (compte : <?= e($moi['identifiant']) ?>, type : basé sur l'heure).</small></li>
      <li><b>Tapez le code à 6 chiffres</b> qui s'affiche pour « Poignee de Fer » :</li>
    </ol>
    <div class="qr"><?= qr_svg(totp_lien($cle, $moi['identifiant']), 210) ?></div>
  </div>
  <form class="f tfa-f" method="post" autocomplete="off">
    <?= csrf_field() ?><input type="hidden" name="action" value="activer">
    <input name="code" class="code-2fa" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" placeholder="123456" autocomplete="one-time-code" required aria-label="Code à 6 chiffres">
    <button class="btn gold" type="submit"><?= $moi['totp_actif'] ? 'Enregistrer ce téléphone' : 'Activer' ?></button>
  </form>
  <?php if ($moi['totp_actif']): ?><form method="post" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="action" value="annuler"><button class="sbtn" type="submit">Annuler, garder l'ancien téléphone</button></form><?php endif; ?>
</section>
<?php endif; ?>

<?php if ($moi['totp_actif']): ?>
<section class="panel">
  <h2>Double authentification <span class="tag-ok">Activée</span></h2>
  <div class="tfa-grid">
    <div>
      <h3>Codes de secours</h3>
      <p class="muted"><?= $nbCodes ?> code<?= $nbCodes > 1 ? 's' : '' ?> encore utilisable<?= $nbCodes > 1 ? 's' : '' ?>.<?= $nbCodes <= 3 ? ' Pensez à en créer de nouveaux.' : '' ?></p>
      <form class="mini" method="post" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="codes">
        <input name="code" class="code-2fa" placeholder="Code actuel" maxlength="9" required aria-label="Code actuel de l'application"><button class="sbtn" type="submit">Créer 10 nouveaux codes</button></form>
    </div>
    <div>
      <h3>Nouveau téléphone</h3>
      <p class="muted">Vous changez de téléphone ? Confirmez avec le code de l'ancien (ou un code de secours), puis scannez le nouveau QR code.</p>
      <form class="mini" method="post" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="changer">
        <input name="code" class="code-2fa" placeholder="Code actuel" maxlength="9" required aria-label="Code actuel de l'application"><button class="sbtn" type="submit">Changer de téléphone</button></form>
    </div>
  </div>
  <p class="muted" style="margin-top:14px">Téléphone perdu ? Connectez-vous avec un code de secours ou un code reçu par e-mail, puis changez de téléphone ici.</p>
</section>
<?php endif; ?>

<section class="panel">
  <h2>Appareils de confiance</h2>
  <p class="muted">Ces appareils ne demandent pas le code pendant 30 jours (case « Se souvenir de cet appareil »). Retirez ceux que vous ne reconnaissez pas, ou un appareil perdu.</p>
  <?php if (!$appareils): ?><p class="muted">Aucun appareil de confiance.</p><?php else: ?>
  <div class="alist">
    <?php foreach ($appareils as $ap): ?>
      <div class="arow"><div><b><?= e($ap['appareil'] ?: 'Appareil') ?></b><?= hash_equals($ap['jeton'], $ici) ? ' <span class="tag-ok">cet appareil</span>' : '' ?><br>
        <small>Ajouté le <?= e(date('d/m/Y', strtotime($ap['cree_le']))) ?> · dernière utilisation <?= e(date('d/m/Y à H:i', strtotime($ap['vu_le'] ?: $ap['cree_le']))) ?> · jusqu'au <?= e(date('d/m/Y', strtotime($ap['expire_le']))) ?></small></div>
        <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="action" value="oublier"><input type="hidden" name="id" value="<?= (int)$ap['id'] ?>"><button class="sbtn" type="submit">Retirer</button></form></div>
    <?php endforeach; ?>
  </div>
  <form method="post" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="oublier"><button class="sbtn red" type="submit">Retirer tous les appareils</button></form>
  <?php endif; ?>
</section>
<?php if (est_principal($moi)): // réglages des e-mails : admin principal uniquement ?>
<section class="panel" id="emails">
  <h2>E-mails du site</h2>
  <p class="muted">Ils servent aux codes de connexion envoyés par e-mail, aux alertes « nouvelle connexion » et au « mot de passe oublié ». Réglages dans <code>inc/config.php</code> (MAIL_MODE et SMTP_…).</p>
  <table class="wa-etat">
    <tr><td>Mode</td><td><?= MAIL_MODE === 'test' ? '<span class="tag-non">test (rien ne part)</span>' : '<span class="tag-ok">' . e(MAIL_MODE) . '</span>' ?></td></tr>
    <tr><td>Serveur</td><td><code><?= e(SMTP_HOTE) ?>:<?= (int)SMTP_PORT ?></code> · <?= SMTP_SECURITE === 'ssl' ? 'SSL' : 'STARTTLS' ?></td></tr>
    <tr><td>Compte · expéditeur</td><td><code><?= e(SMTP_UTILISATEUR) ?></code> · <code><?= e(MAIL_EXPEDITEUR) ?></code></td></tr>
    <tr><td>Mot de passe</td><td><?= SMTP_MOT_DE_PASSE !== '' ? '<span class="tag-ok">rempli (caché)</span>' : '<span class="tag-non">vide</span>' ?></td></tr>
  </table>
  <form method="post" style="margin-top:14px"><?= csrf_field() ?><input type="hidden" name="action" value="mail_test">
    <button class="sbtn" type="submit" style="min-height:44px">M'envoyer un e-mail de test<?= $moi['email'] ? ' (' . e($moi['email']) . ')' : '' ?></button></form>
</section>
<?php endif; ?>
<script src="<?= asset('admin/admin.js', '../') ?>"></script>
<?php admin_bas();
