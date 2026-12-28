<?php
// Socle de l'espace admin : indépendant du site (pas d'en-tête ni de pied de page du site).
require_once __DIR__ . '/../inc/auth.php';
require_once __DIR__ . '/../inc/mail.php';
require_once __DIR__ . '/../inc/sms.php';
require_once __DIR__ . '/../inc/totp.php';

header('X-Robots-Tag: noindex, nofollow');   // l'espace admin n'apparaît jamais sur Google
const ADMIN_INACTIVITE = 1800;                 // déconnexion après 30 min sans activité
const ADMIN_DUREE_MAX  = 43200;                // et au plus tard 12 h après la connexion

function admin_moi(): ?array {
    static $a = false;
    if ($a !== false) return $a;
    $a = null;
    if (!empty($_SESSION['admin'])) {
        $st = db()->prepare('SELECT * FROM admins WHERE id = ?');
        $st->execute([$_SESSION['admin']]);
        $a = $st->fetch() ?: null;
        $t = time();
        $valide = $a
            && ($a['identifiant'] !== 'demo' || en_local())                                  // compte de démo : jamais en ligne
            && hash_equals($_SESSION['admin_fp'] ?? '', empreinte($a['mot_de_passe']))   // mot de passe inchangé
            && $t - ($_SESSION['admin_vu'] ?? 0) < ADMIN_INACTIVITE
            && $t - ($_SESSION['admin_debut'] ?? 0) < ADMIN_DUREE_MAX;
        if (!$valide) {
            if ($a) flash('Votre session a expiré. Reconnectez-vous.');
            $a = null;
            unset($_SESSION['admin'], $_SESSION['admin_fp'], $_SESSION['admin_vu'], $_SESSION['admin_debut']);
        } elseif (empty($_SERVER['HTTP_X_POLL'])) {
            // les mises à jour automatiques en arrière-plan ne comptent pas comme de l'activité
            $_SESSION['admin_vu'] = $t;
        }
    }
    return $a;
}

// Secondes avant la déconnexion automatique (30 min sans activité, 12 h au plus après la connexion)
function admin_reste(): int {
    $t = time();
    return max(0, min(ADMIN_INACTIVITE - ($t - ($_SESSION['admin_vu'] ?? 0)), ADMIN_DUREE_MAX - ($t - ($_SESSION['admin_debut'] ?? 0))));
}

// Initiales pour l'avatar : « claude_MM » → « CM », « marie » → « MA »
function initiales(string $id): string {
    $m = array_values(array_filter(preg_split('/[\s._\-@]+/u', $id)));
    $s = count($m) > 1 ? mb_substr($m[0], 0, 1) . mb_substr($m[1], 0, 1) : mb_substr($m[0] ?? '?', 0, 2);
    return mb_strtoupper($s);
}

function connecter_admin(array $a): void {
    session_regenerate_id(true);
    $_SESSION['admin'] = (int)$a['id'];
    $_SESSION['admin_fp'] = empreinte($a['mot_de_passe']);
    $_SESSION['admin_vu'] = $_SESSION['admin_debut'] = time();
}

// Appareil lisible à partir du navigateur : « Chrome sur Windows », « Safari sur iPhone »…
function appareil_lisible(string $ua): string {
    $os = match (true) {
        str_contains($ua, 'iPhone') => 'iPhone', str_contains($ua, 'iPad') => 'iPad',
        str_contains($ua, 'Android') => 'Android', str_contains($ua, 'Windows') => 'Windows',
        str_contains($ua, 'Mac OS X') => 'Mac', str_contains($ua, 'Linux') => 'Linux', default => 'appareil inconnu',
    };
    $nav = match (true) {
        str_contains($ua, 'Edg/') => 'Edge', str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
        str_contains($ua, 'SamsungBrowser') => 'Samsung Internet', str_contains($ua, 'Firefox/') => 'Firefox',
        str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS') => 'Chrome', str_contains($ua, 'Safari/') => 'Safari', default => 'un navigateur',
    };
    return "$nav sur $os";
}

function date_longue(int $t): string {
    $j = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $m = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    return $j[(int)date('w', $t)] . ' ' . date('j', $t) . ' ' . $m[(int)date('n', $t) - 1] . ' ' . date('Y', $t) . ' · ' . date('H:i', $t);
}

// E-mail de sécurité envoyé à l'admin à chaque connexion réussie
function mail_connexion(array $a): void {
    if (empty($a['email'])) return;
    $quand = date_longue(time()) . ' (heure de Libreville)';
    $appareil = appareil_lisible((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    $ip = ip();
    $lien = url_site() ? url_site() . '/admin/oublie.php' : 'la page « Mot de passe oublié » de l\'espace admin';
    $nom = $a['identifiant'];
    $sujet = 'Nouvelle connexion à votre espace admin — ' . BOUTIQUE;
    $texte = "Bonjour $nom,\n\nPetit message de sécurité : une connexion à votre espace admin " . BOUTIQUE . " vient d'avoir lieu.\n\n"
        . "Date et heure : $quand\nAppareil : $appareil\nAdresse IP : $ip\n\n"
        . "C'est bien vous ? Tout va bien, vous n'avez rien à faire.\n"
        . "Ce n'est pas vous ? Changez tout de suite votre mot de passe : $lien\net prévenez votre associé.\n\nÀ très vite,\nL'équipe " . BOUTIQUE;
    $ligne = fn($l, $v) => '<tr><td style="padding:10px 0;border-bottom:1px solid #f0e6da;color:#7a6a5c;font-size:14px">' . $l . '</td><td style="padding:10px 0;border-bottom:1px solid #f0e6da;text-align:right;font-weight:600;font-size:14px;color:#22160f">' . mail_h($v) . '</td></tr>';
    $html = mail_gabarit('Nouvelle connexion à votre espace admin',
        '<p style="margin:0 0 12px">Bonjour <strong>' . mail_h($nom) . '</strong>,</p>'
        . '<p style="margin:0 0 14px">Petit message de sécurité : une connexion à votre espace admin ' . mail_h(BOUTIQUE) . ' vient d\'avoir lieu.</p>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $ligne('Date et heure', $quand) . $ligne('Appareil', $appareil) . $ligne('Adresse IP', $ip) . '</table>'
        . '<p style="margin:16px 0 0">C\'est bien vous ? Tout va bien, vous n\'avez rien à faire.</p>'
        . mail_alerte('<strong>Ce n\'est pas vous ?</strong> Changez tout de suite votre mot de passe et prévenez votre associé.'
            . (url_site() ? '<br><a href="' . mail_h($lien) . '" style="display:inline-block;margin-top:10px;background:#22160f;color:#f0c08e;text-decoration:none;padding:9px 16px;border-radius:999px;font-weight:600;font-size:14px">Changer mon mot de passe</a>' : '')));
    envoyer_mail($a['email'], $sujet, $texte, $html);
}

function journal_admin(string $identifiant, bool $ok): void {
    db()->prepare('INSERT INTO journal_admin (identifiant, ip, reussi, cree_le) VALUES (?, ?, ?, ?)')->execute([mb_substr($identifiant, 0, 190), ip(), $ok ? 1 : 0, now()]);
}

// La double authentification est obligatoire (sauf le compte de démo, qui ne marche que sur ton PC)
function double_auth_requise(array $a): bool {
    return !($a['identifiant'] === 'demo' && en_local());
}

// Rôle « principal » (le développeur) : voit tout. Rôle « associe » : gestion de la boutique, sans réglages techniques.
function est_principal(?array $a = null): bool {
    $a = $a ?? admin_moi();
    return $a && (($a['role'] ?? 'associe') === 'principal');
}

// Page réservée à l'admin principal : l'associé est renvoyé au tableau de bord
function exiger_principal(): array {
    $a = exiger_admin();
    if (!est_principal($a)) { flash("Cette page est réservée à l'admin principal."); rediriger('index.php'); }
    return $a;
}

function exiger_admin(bool $sansDoubleAuth = false): array {
    $a = admin_moi();
    if (!$a) { unset($_SESSION['admin']); rediriger('connexion.php'); }
    // tant que la double authentification n'est pas activée, seule la page « Sécurité » est accessible
    if (!$sansDoubleAuth && !$a['totp_actif'] && double_auth_requise($a)) {
        flash('Dernière étape : activez la double authentification pour protéger votre compte.');
        rediriger('securite.php');
    }
    return $a;
}

// ---------- connexion en deux étapes ----------
// Étape 1 (mot de passe correct) : on ne connecte pas encore, on demande le code à 6 chiffres
function debut_connexion(array $a): never {
    if (!double_auth_requise($a) || appareil_de_confiance((int)$a['id'])) finir_connexion($a, $a['totp_actif'] ? 'appareil de confiance' : '');
    session_regenerate_id(true);
    $_SESSION['adm2fa'] = ['id' => (int)$a['id'], 'debut' => time(), 'essais' => 0, 'mail_t' => 0];
    // pas encore d'application : le code part tout de suite par e-mail
    if (!$a['totp_actif']) { $_SESSION['adm2fa']['mail_t'] = time(); $_SESSION['adm2fa']['mail_ok'] = envoyer_code_mail($a); }
    rediriger('verification.php');
}

// Étape 2 (code correct) : la vraie connexion, avec l'alerte e-mail et la notification habituelles
function finir_connexion(array $a, string $comment = ''): never {
    unset($_SESSION['adm2fa']);
    effacer_tentatives('adm-id:' . strtolower($a['identifiant']));
    journal_admin($a['identifiant'], true);
    mail_connexion($a);
    try {
        notifier(abonnes_de($a['identifiant']), 'securite', ['title' => 'Nouvelle connexion à ton compte admin',
            'body' => appareil_lisible((string)($_SERVER['HTTP_USER_AGENT'] ?? '')) . ' · ' . date('H:i') . ($comment ? " · $comment" : '') . ' · ce n\'est pas toi ? Change ton mot de passe.',
            'tag' => 'pf-connexion-' . time(), 'url' => 'index.php']);
    } catch (Throwable $e) { error_log('Push : ' . $e->getMessage()); }
    connecter_admin($a);
    if (!$a['totp_actif'] && double_auth_requise($a)) rediriger('securite.php');
    rediriger(equipe_prete() ? 'index.php' : 'configuration.php');
}

// L'équipe est prête quand il y a 2 vrais comptes (plus de « demo ») avec un e-mail chacun
function equipe_prete(): bool {
    $n = db()->query("SELECT COUNT(*) FROM admins WHERE identifiant <> 'demo' AND email IS NOT NULL AND email <> ''")->fetchColumn();
    $demo = db()->query("SELECT COUNT(*) FROM admins WHERE identifiant = 'demo'")->fetchColumn();
    return $n >= ADMIN_MAX && !$demo;
}

function flash(?string $m = null): ?string {
    if ($m !== null) { $_SESSION['admin_flash'] = $m; return null; }
    $m = $_SESSION['admin_flash'] ?? null;
    unset($_SESSION['admin_flash']);
    return $m;
}

function admin_haut(string $titre, string $actif = ''): void {
    $moi = admin_moi();
    $config = $moi && !equipe_prete() && est_principal($moi);
    ?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($titre) ?> — Admin Poignée de Fer</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@500;600&family=Manrope:wght@400;500;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('assets/css/style.css', '../') ?>">
<link rel="stylesheet" href="<?= asset('admin/admin.css', '../') ?>">
<meta name="csrf" content="<?= csrf() ?>">
<link rel="manifest" href="manifest.webmanifest">
<meta name="theme-color" content="#0a0d1b">
<link rel="icon" type="image/png" href="icons/icon-192.png">
<link rel="apple-touch-icon" href="icons/apple-touch-icon.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="PF Admin">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
</head>
<?php $feed = $moi && in_array($actif, ['bord', 'catalogue'], true); ?>
<body class="adm<?= $feed ? ' has-feed' : '' ?>">
<?php if ($moi): ?>
<aside class="side">
  <div class="logo"><b>POIGNÉE DE FER</b><small>Espace admin</small></div>
  <nav>
    <?php if ($config): ?><a href="configuration.php" class="<?= $actif === 'config' ? 'on' : '' ?>">Configuration <span class="dot"></span></a><?php endif; ?>
    <a href="index.php" class="<?= $actif === 'bord' ? 'on' : '' ?>">Tableau de bord</a>
    <a href="visites.php" class="<?= $actif === 'visites' ? 'on' : '' ?>">Visites</a>
    <a href="catalogue.php" class="<?= $actif === 'catalogue' ? 'on' : '' ?>">Catalogue</a>
    <a href="coffrets.php" class="<?= $actif === 'coffrets' ? 'on' : '' ?>">Coffrets</a>
    <a href="promotions.php" class="<?= $actif === 'promotions' ? 'on' : '' ?>">Promotions</a>
    <a href="veille.php" class="<?= $actif === 'veille' ? 'on' : '' ?>">Fournisseurs</a>
    <a href="application.php" class="<?= $actif === 'application' ? 'on' : '' ?>">Application</a>
    <a href="whatsapp.php" class="<?= $actif === 'whatsapp' ? 'on' : '' ?>">WhatsApp</a>
    <?php if (est_principal($moi)): ?><a href="sauvegardes.php" class="<?= $actif === 'sauvegardes' ? 'on' : '' ?>">Sauvegardes</a><?php endif; ?>
    <a href="securite.php" class="<?= $actif === 'securite' ? 'on' : '' ?>">Sécurité<?php if (!$moi['totp_actif'] && double_auth_requise($moi)): ?> <span class="dot"></span><?php endif; ?></a>
    <a href="../index.php">Voir le site ↗</a>
  </nav>
  <div class="who<?= est_principal($moi) ? '' : ' associe' ?>" id="who" data-reste="<?= admin_reste() ?>" data-max="<?= ADMIN_INACTIVITE ?>">
    <div class="who-id">
      <span class="who-av" aria-hidden="true"><?= e(initiales($moi['identifiant'])) ?></span>
      <div><b><?= e($moi['identifiant']) ?></b><small><?= est_principal($moi) ? 'Principal' : 'Associé' ?> · <span class="who-on">● en ligne</span></small></div>
    </div>
    <div class="who-bar" aria-hidden="true"><i id="who-bar"></i></div>
    <small class="who-t" id="who-t" aria-live="polite">Déconnexion auto dans 30 min sans activité</small>
    <a class="who-out" href="connexion.php?sortir=1&amp;t=<?= csrf() ?>">Se déconnecter</a>
  </div>
</aside>
<?php endif; ?>
<?php if ($feed): ?>
<aside class="feed" id="feed" aria-label="Fil d'activité">
  <div class="fh">
    <div><b>Activité</b><span class="live"><i></i> En direct</span></div>
    <button type="button" class="fclose" id="fclose" aria-label="Fermer le fil d'activité">✕</button>
  </div>
  <div class="fp" role="group" aria-label="Période">
    <button type="button" data-p="24h" aria-pressed="true">24 h</button>
    <button type="button" data-p="semaine" aria-pressed="false">Semaine</button>
    <button type="button" data-p="mois" aria-pressed="false">Mois</button>
    <button type="button" data-p="annee" aria-pressed="false">Année</button>
  </div>
  <div class="ff" role="group" aria-label="Filtrer l'activité">
    <button type="button" data-t="" aria-pressed="true">Tout</button>
    <button type="button" data-t="commande" aria-pressed="false">Commandes</button>
    <button type="button" data-t="catalogue" aria-pressed="false">Catalogue</button>
  </div>
  <div class="fl" id="flist"><p class="fempty">Chargement…</p></div>
  <button type="button" class="fmore" id="fmore" hidden>Voir plus ancien</button>
</aside>
<button type="button" class="feed-btn" id="feedbtn" aria-controls="feed">Activité <em id="feedn" hidden>0</em></button>
<?php endif; ?>
<main class="<?= $moi ? 'body' : 'solo' ?>">
<?php if ($config && $actif !== 'config'): ?>
  <div class="msg err">La configuration des accès n'est pas terminée. <a href="configuration.php" style="color:inherit">Terminer la configuration</a></div>
<?php endif; ?>
<?php if ($moi && est_principal($moi) && ($pb = reglages_a_corriger())): ?>
  <div class="msg err"><b>Réglages de sécurité à corriger pour le site en ligne (inc/config.php et inc/secrets.php) :</b><ul style="margin:6px 0 0;padding-left:20px"><?php foreach ($pb as $l): ?><li><?= e($l) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<?php if ($f = flash()): ?><div class="msg ok"><?= $f ?></div><?php endif; ?>
<?php
}

function admin_bas(): void { ?>
</main>
<script src="<?= asset('admin/mdp.js', '../') ?>"></script>
<script src="<?= asset('admin/session.js', '../') ?>"></script>
</body>
</html>
<?php }
