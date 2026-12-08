<?php
// Page « WhatsApp » : état des réglages de l'API WhatsApp Cloud et envois de test.
// Le jeton n'est jamais affiché. Réservé aux admins (double authentification comprise).
require __DIR__ . '/_base.php';
$moi = exiger_admin();

// ---------- Associé : uniquement l'état des envois (lecture seule), aucun réglage ni test ----------
if (!est_principal($moi)) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') rediriger('whatsapp.php');
    $liste = array_column(wa_statuts_modeles()['liste'] ?? [], 'status', 'name');
    $actifs = count(array_filter(WA_MODELES, fn($n) => ($liste[$n] ?? '') === 'APPROVED'));
    $etats = [
        ['Messages WhatsApp automatiques', 'Suivi des commandes envoyé aux clients à chaque étape (depuis le +241)',
            $actifs === count(WA_MODELES) && WA_CLOUD_TOKEN !== '', $actifs === count(WA_MODELES) ? 'Activés (' . $actifs . '/' . count(WA_MODELES) . ')' : 'Activés en partie (' . $actifs . '/' . count(WA_MODELES) . ')'],
        ['Mot de passe oublié par WhatsApp', 'Le client envoie « ' . WA_MOT_CLE_MDP . ' » au +241 et reçoit son lien tout seul',
            wa_entrant_pret(), wa_entrant_pret() ? 'Activé' : 'Pas encore activé'],
        ['SMS', 'Envoi de codes par SMS (textbee)',
            sms_pret(), sms_pret() ? 'Activés' : 'Non utilisés'],
        ['E-mails', 'Codes de connexion, alertes et mot de passe oublié des admins',
            MAIL_MODE === 'smtp' && SMTP_MOT_DE_PASSE !== '', MAIL_MODE === 'smtp' && SMTP_MOT_DE_PASSE !== '' ? 'Activés' : 'Désactivés'],
    ];
    admin_haut('WhatsApp', 'whatsapp'); ?>
<h1 class="t">Messages et notifications</h1>
<p class="lead">L'état des envois automatiques de la boutique. Les réglages sont gérés par l'admin principal.</p>
<section class="panel">
  <table class="wa-etat">
    <?php foreach ($etats as [$titre, $detail, $ok, $txt]): ?>
      <tr><td><b><?= e($titre) ?></b><br><small class="muted"><?= e($detail) ?></small></td>
        <td><span class="<?= $ok ? 'tag-ok' : 'tag-non' ?>"><?= e($txt) ?></span></td></tr>
    <?php endforeach; ?>
  </table>
  <p class="muted" style="margin-top:12px">Un problème ? Prévenez l'admin principal.</p>
</section>
<?php admin_bas();
    exit;
}

$res = null;
$v = ['indicatif' => '241', 'numero' => '', 'etape' => 'traitement'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v = ['indicatif' => (string)($_POST['indicatif'] ?? '241'), 'numero' => trim((string)($_POST['numero'] ?? '')), 'etape' => (string)($_POST['etape'] ?? 'traitement')];
    $tel = normaliser_tel($v['indicatif'], $v['numero']);
    $modeles = in_array($_POST['action'] ?? '', ['creer_modeles', 'actualiser'], true);
    if (!csrf_ok()) $res = ['ok' => false, 'erreur' => 'La page a expiré. Réessayez.'];
    elseif (!$tel && !$modeles) $res = ['ok' => false, 'erreur' => 'Ce numéro ne semble pas valide.'];
    elseif (trop_de_tentatives('wa-test:' . $moi['id'], 20, 3600)) $res = ['ok' => false, 'erreur' => 'Trop d\'essais (20 par heure). Réessayez plus tard.'];
    elseif (in_array($_POST['action'] ?? '', ['creer_modeles', 'actualiser'], true)) {
        if (($_POST['action']) === 'creer_modeles') {
            $r = wa_creer_modeles();
            $ko = array_filter($r, fn($x) => !in_array($x, ['créé', 'existe déjà'], true));
            $faits = count(array_filter($r, fn($x) => $x === 'créé'));
            $res = $ko ? ['ok' => false, 'quoi' => 'Création des modèles', 'erreur' => implode(' · ', array_map(fn($k, $x) => (ETAPES_CLIENT[$k] ?? $k) . ' : ' . $x, array_keys($ko), $ko))]
                       : ['ok' => true, 'quoi' => 'Création des modèles', 'texte' => $faits ? "$faits modèle(s) envoyé(s) à Meta pour validation. Ça prend en général quelques minutes : clique sur « Actualiser les statuts »." : 'Tous les modèles existent déjà chez Meta.'];
            journaliser($moi['identifiant'], 'equipe', 'watest', null, 'a envoyé les modèles WhatsApp à Meta pour validation');
        } else {
            $s = wa_statuts_modeles(true);
            $res = empty($s['erreur']) ? ['ok' => true, 'quoi' => 'Statuts des modèles', 'texte' => 'Statuts mis à jour depuis Meta.'] : ['ok' => false, 'quoi' => 'Statuts des modèles', 'erreur' => $s['erreur']];
        }
    }
    elseif (($_POST['action'] ?? '') === 'lien_mdp') {
        // Client qui a oublié son mot de passe : lien sécurisé (30 min) à lui envoyer depuis le WhatsApp de la boutique
        noter_tentative('wa-test:' . $moi['id']);
        $st = db()->prepare('SELECT id, nom, telephone FROM clients WHERE telephone IN (?, ?)');
        $st->execute(variantes_tel($tel));
        $c = $st->fetch();
        if (!$c) $res = ['ok' => false, 'quoi' => 'Lien « mot de passe oublié »', 'erreur' => 'Aucun compte client avec le numéro ' . tel_lisible($tel) . '.'];
        elseif (!url_site()) $res = ['ok' => false, 'quoi' => 'Lien « mot de passe oublié »', 'erreur' => 'SITE_URL est vide dans inc/secrets.php : impossible de fabriquer le lien.'];
        else {
            $jeton = bin2hex(random_bytes(32));
            db()->prepare('UPDATE reinitialisations SET utilise = 1 WHERE client_id = ?')->execute([$c['id']]);
            db()->prepare('INSERT INTO reinitialisations (client_id, jeton, expire_le, cree_le) VALUES (?, ?, ?, ?)')
                ->execute([$c['id'], hash('sha256', $jeton), date('Y-m-d H:i:s', time() + 1800), now()]);
            $lien = url_site() . '/reinitialiser.php?t=' . $jeton;
            $texte = 'Bonjour ' . explode(' ', $c['nom'])[0] . ", voici votre lien pour choisir un nouveau mot de passe (valable 30 minutes) :
$lien

L'équipe " . BOUTIQUE;
            journaliser($moi['identifiant'], 'equipe', 'lien_mdp', null, 'a créé un lien « mot de passe oublié » pour ' . tel_lisible($c['telephone']));
            $res = ['ok' => true, 'quoi' => 'Lien « mot de passe oublié »', 'a' => ' → ' . $c['nom'], 'texte' => 'Lien prêt, valable 30 minutes. Envoyez-le au client avec le bouton ci-dessous.', 'wa' => wa_lien_client($c['telephone'], $texte)];
        }
    }
    else {
        noter_tentative('wa-test:' . $moi['id']);
        if (($_POST['action'] ?? '') === 'hello') {
            // modèle d'exemple fourni par Meta, déjà validé, en anglais
            $res = wa_envoyer_modele($tel, 'hello_world', [], 'en_US');
            $res['quoi'] = 'Modèle de démonstration « hello_world »';
        } elseif (isset(WA_TEXTES[$v['etape']])) {
            $e = $v['etape'];
            $res = (WA_MODELES[$e] ?? '') === '' ? ['ok' => false, 'erreur' => "Aucun nom de modèle pour l'étape « $e » dans WA_MODELES (inc/config.php)."]
                : wa_envoyer_modele($tel, WA_MODELES[$e], ['CMD-1042', 'Montre de test', fcfa(85000)]);
            $res['quoi'] = 'Modèle de l\'étape « ' . (ETAPES_CLIENT[$e] ?? $e) . ' » (' . (WA_MODELES[$e] ?: 'sans nom') . ')';
        }
        if (!empty($res['erreur']) && stripos($res['erreur'], 'SSL certificate') !== false)
            $res['erreur'] .= " — PHP ne trouve pas les certificats de sécurité : il faut renseigner « curl.cainfo » dans le php.ini de WAMP (je peux t'aider).";
        journaliser($moi['identifiant'], 'equipe', 'watest', null, 'a fait un envoi de test WhatsApp vers ' . tel_lisible($tel) . ($res['ok'] ? '' : ' (échec)'));
        $res['a'] = ' → ' . tel_lisible($tel);
    }
}

$etat = fn(bool $ok, string $oui, string $non) => '<span class="' . ($ok ? 'tag-ok' : 'tag-non') . '">' . ($ok ? $oui : $non) . '</span>';
admin_haut('WhatsApp', 'whatsapp');
?>
<h1 class="t">WhatsApp automatique</h1>
<p class="lead">Les clients sans compte reçoivent un message à chaque étape de leur commande. Ici, tu vérifies les réglages et tu fais des envois de test.</p>

<?php if ($res): ?>
  <div class="msg <?= $res['ok'] ? 'ok' : 'err' ?>">
    <b><?= e($res['quoi'] ?? 'Envoi') ?><?= e($res['a'] ?? '') ?></b><br>
    <?= $res['ok'] ? (isset($res['texte']) ? e($res['texte']) : 'Parti ! Regarde le téléphone : le message arrive en quelques secondes.' . (!empty($res['id']) ? '<br><small>Identifiant Meta : ' . e($res['id']) . '</small>' : '')) : e($res['erreur']) ?>
    <?php if (!empty($res['wa'])): ?><div style="margin-top:10px"><a class="btn wa" href="<?= e($res['wa']) ?>" target="_blank" rel="noopener">Envoyer le lien au client sur WhatsApp</a></div><?php endif; ?>
  </div>
<?php endif; ?>

<section class="panel">
  <h2>Réglages (inc/config.php · jeton dans inc/secrets.php)</h2>
  <table class="wa-etat">
    <tr><td>Jeton d'accès (WA_CLOUD_TOKEN)</td><td><?= $etat(WA_CLOUD_TOKEN !== '', 'rempli (caché)', 'vide') ?></td></tr>
    <tr><td>ID du numéro (WA_CLOUD_PHONE_ID)</td><td><?= WA_CLOUD_PHONE_ID !== '' ? '<code>' . e(WA_CLOUD_PHONE_ID) . '</code>' : $etat(false, '', 'vide') ?></td></tr>
    <tr><td>Version de l'API · langue des modèles</td><td><code><?= e(WA_CLOUD_VERSION) ?></code> · <code><?= e(WA_CLOUD_LANGUE) ?></code></td></tr>
    <tr><td>ID du compte WhatsApp Business (WA_CLOUD_WABA_ID)</td><td><?= WA_CLOUD_WABA_ID !== '' ? '<code>' . e(WA_CLOUD_WABA_ID) . '</code>' : $etat(false, '', 'vide') ?></td></tr>
  </table>
  <p class="muted" style="margin-top:12px"><?= (WA_CLOUD_TOKEN !== '' && WA_CLOUD_PHONE_ID !== '')
      ? 'Les étapes qui ont un modèle partent automatiquement. Les autres affichent toujours le bouton « Prévenir le client sur WhatsApp ».'
      : 'Tant que le jeton et l\'ID du numéro sont vides, rien ne part automatiquement : le bouton « Prévenir le client sur WhatsApp » reste affiché sur les cartes.' ?></p>
</section>

<?php
$statuts = wa_statuts_modeles();
$parNom = array_column($statuts['liste'] ?? [], null, 'name');
$libStatut = ['APPROVED' => ['Actif', 'tag-ok'], 'PENDING' => ["En cours d'examen", 'tag-non'], 'IN_APPEAL' => ['En appel', 'tag-non'],
    'REJECTED' => ['Refusé', 'tag-ko'], 'PAUSED' => ['En pause', 'tag-ko'], 'DISABLED' => ['Désactivé', 'tag-ko']];
?>
<section class="panel">
  <h2>Modèles de messages</h2>
  <p class="muted">Un modèle par étape, validé par Meta. Seules les étapes dont le modèle est <b>Actif</b> partent automatiquement ; les autres gardent le bouton « Prévenir le client ».</p>
  <table class="wa-etat">
    <?php foreach (ETAPES_CLIENT as $k => $lib): $nom = WA_MODELES[$k] ?? ''; $m = $parNom[$nom] ?? null; [$txt, $cls] = $m ? ($libStatut[$m['status']] ?? [$m['status'], 'tag-non']) : ['Pas encore créé', 'tag-non']; ?>
      <tr><td><b><?= e($lib) ?></b><br><small class="muted"><code><?= e($nom ?: '—') ?></code><?= $m && ($m['category'] ?? '') !== 'UTILITY' ? ' · <span style="color:var(--err)">catégorie ' . e($m['category']) . ' (devrait être Utilité)</span>' : '' ?><?= $m && !empty($m['rejected_reason']) && $m['rejected_reason'] !== 'NONE' ? ' · raison : ' . e($m['rejected_reason']) : '' ?></small></td>
        <td><span class="<?= $cls ?>"><?= e($txt) ?></span></td></tr>
    <?php endforeach; ?>
    <?php $m = $parNom[WA_MODELE_CODE] ?? null; [$txt, $cls] = $m ? ($libStatut[$m['status']] ?? [$m['status'], 'tag-non']) : ['Bloqué par Meta', 'tag-non']; ?>
    <tr><td><b>Code « mot de passe oublié »</b><br><small class="muted"><code><?= e(WA_MODELE_CODE) ?></code> · catégorie Authentification · code à 6 chiffres valable <?= WA_CODE_MINUTES ?> min</small>
      <?php if (!$m): ?><br><small class="muted">Meta réserve ce type de modèle aux <b>entreprises vérifiées</b>. Une fois l'activité déclarée : Meta Business Suite → Paramètres → Centre de sécurité → <b>Vérification de l'entreprise</b>, puis bouton « Créer les modèles manquants ». En attendant : lien sécurisé ci-dessous (« Client qui a oublié son mot de passe »).</small><?php endif; ?></td>
      <td><span class="<?= $cls ?>"><?= e($txt) ?></span></td></tr>
  </table>
  <?php if (!empty($statuts['erreur'])): ?><p class="muted" style="color:var(--err)"><?= e($statuts['erreur']) ?></p><?php endif; ?>
  <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px">
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="creer_modeles"><button class="btn gold" type="submit">Créer les modèles manquants chez Meta</button></form>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="actualiser"><button class="sbtn" type="submit" style="min-height:50px">Actualiser les statuts</button></form>
  </div>
  <details style="margin-top:14px"><summary class="muted" style="cursor:pointer">Voir les textes des 5 messages</summary>
    <?php foreach (ETAPES_CLIENT as $k => $lib): ?><div class="wa-apercu"><b><?= e($lib) ?></b><p><?= nl2br(e(strtr(WA_TEXTES[$k], ['{{1}}' => WA_EXEMPLES[0], '{{2}}' => WA_EXEMPLES[1], '{{3}}' => WA_EXEMPLES[2]]))) ?></p></div><?php endforeach; ?>
  </details>
</section>

<?php $livraisons = array_reverse(json_decode((string)reglage('wa_livraisons'), true) ?: [], true); ?>
<section class="panel" id="livraisons">
  <h2>Derniers messages envoyés</h2>
  <p class="muted">L'état que Meta renvoie pour chaque message : <b>Envoyé</b> (parti de chez Meta), <b>Livré</b> (arrivé sur le téléphone), <b>Lu</b>, ou <b>Échec</b> avec la raison. Nécessite le webhook ci-dessous.</p>
  <?php if (!$livraisons): ?>
    <p class="muted"><?= wa_entrant_pret() ? 'Aucun état reçu pour l\'instant. Faites un envoi de test : il apparaîtra ici en quelques secondes.' : 'Configurez le webhook ci-dessous pour voir ici si chaque message est bien livré.' ?></p>
  <?php else: ?>
    <table class="wa-etat">
      <?php foreach ($livraisons as $l): $cls = ['failed' => 'tag-ko', 'sent' => 'tag-non'][$l['etat']] ?? 'tag-ok'; $expl = wa_explication_echec($l['erreur'] ?? null); ?>
        <tr><td><b><?= e(tel_lisible($l['a'])) ?></b> <small class="muted">· <?= e(date('d/m H:i', $l['t'])) ?></small>
          <?php if (!empty($l['erreur'])): ?><br><small style="color:var(--err)"><?= e($l['erreur']) ?></small><?php endif; ?>
          <?php if ($expl): ?><br><small class="muted"><?= e($expl) ?></small><?php endif; ?></td>
          <td><span class="<?= $cls ?>"><?= e(WA_ETATS_LIVRAISON[$l['etat']] ?? $l['etat']) ?></span></td></tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>
</section>

<section class="panel" id="webhook">
  <h2>Messages reçus sur le +241 <span class="<?= wa_entrant_pret() ? 'tag-ok' : 'tag-non' ?>"><?= wa_entrant_pret() ? 'Activé' : 'À configurer' ?></span></h2>
  <p class="muted">Quand un client écrit « <?= e(WA_MOT_CLE_MDP) ?> » au +241, il reçoit tout seul un lien pour changer son mot de passe. Tout autre message reçoit une réponse « écrivez-nous au <?= e(tel_lisible(WHATSAPP)) ?> ».</p>
  <table class="wa-etat">
    <tr><td>Adresse à donner à Meta (URL de rappel)</td><td><code><?= e((url_site() ?: 'https://ton-domaine') . '/whatsapp-webhook.php') ?></code></td></tr>
    <tr><td>Jeton de vérification</td><td><?= WA_WEBHOOK_TOKEN !== '' ? '<code>' . e(WA_WEBHOOK_TOKEN) . '</code>' : $etat(false, '', 'vide dans inc/secrets.php') ?></td></tr>
    <tr><td>Clé secrète de l'appli (WA_APP_SECRET)</td><td><?= $etat(WA_APP_SECRET !== '', 'rempli (caché)', 'vide : à coller dans inc/secrets.php') ?></td></tr>
  </table>
  <p class="muted" style="margin-top:10px">Chez Meta : WhatsApp → Configuration → Webhook → « Modifier » : collez l'adresse et le jeton, validez, puis abonnez-vous au champ <b>messages</b>. La clé secrète se trouve dans Paramètres de l'app → De base. L'appli Meta doit être <b>publiée</b> (mode Live).</p>
</section>

<div class="tfa-grid">
  <section class="panel">
    <h2>1. Message de démonstration</h2>
    <p class="muted">Envoie le modèle « hello_world » de Meta (en anglais, déjà validé). Avec le numéro de test de Meta, le destinataire doit d'abord être ajouté dans la liste « To » de l'application Meta.</p>
    <form class="f" method="post" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="hello">
      <div class="tel"><select name="indicatif" aria-label="Indicatif"><?php foreach (INDICATIFS as $k => $l): ?><option value="<?= $k ?>" <?= $v['indicatif'] == $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
        <input name="numero" type="tel" inputmode="tel" placeholder="77 12 34 56" value="<?= e($v['numero']) ?>" required aria-label="Numéro WhatsApp"></div>
      <button class="btn gold" type="submit">Envoyer « hello_world »</button>
    </form>
  </section>
  <section class="panel">
    <h2>2. Message d'une étape</h2>
    <p class="muted">Envoie le vrai modèle d'une étape, avec une commande fictive : CMD-1042 · Montre de test · 85 000 FCFA.</p>
    <form class="f" method="post" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="etape">
      <select name="etape" aria-label="Étape"><?php foreach (ETAPES_CLIENT as $k => $lib): ?><option value="<?= $k ?>" <?= $v['etape'] === $k ? 'selected' : '' ?>><?= e($lib) ?></option><?php endforeach; ?></select>
      <div class="tel"><select name="indicatif" aria-label="Indicatif"><?php foreach (INDICATIFS as $k => $l): ?><option value="<?= $k ?>" <?= $v['indicatif'] == $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
        <input name="numero" type="tel" inputmode="tel" placeholder="77 12 34 56" value="<?= e($v['numero']) ?>" required aria-label="Numéro WhatsApp"></div>
      <button class="btn gold" type="submit">Envoyer le message de l'étape</button>
    </form>
  </section>
  <section class="panel">
    <h2>3. Client qui a oublié son mot de passe</h2>
    <p class="muted">Tapez le numéro de son compte : le site crée un lien sécurisé (valable 30 min), que vous lui envoyez depuis le WhatsApp de la boutique. Utile tant que le code automatique n'est pas validé par Meta.</p>
    <form class="f" method="post" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="lien_mdp">
      <div class="tel"><select name="indicatif" aria-label="Indicatif"><?php foreach (INDICATIFS as $k => $l): ?><option value="<?= $k ?>" <?= $v['indicatif'] == $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
        <input name="numero" type="tel" inputmode="tel" placeholder="77 12 34 56" required aria-label="Numéro du client"></div>
      <button class="btn gold" type="submit">Créer le lien</button>
    </form>
  </section>
</div>
<?php admin_bas();
