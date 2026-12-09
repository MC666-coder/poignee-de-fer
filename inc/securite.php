<?php
// ============================================================
//  SÉCURITÉ — chargé en premier sur toutes les pages
// ============================================================

// « En local » = sur ton PC (WAMP). On se fie à l'adresse réelle de connexion, impossible à falsifier,
// et jamais à l'en-tête « Host » envoyé par le navigateur (n'importe qui peut y écrire « localhost »).
function en_local(): bool {
    if (PHP_SAPI === 'cli') return true;
    if (defined('MISE_EN_LIGNE') && MISE_EN_LIGNE) return false;
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $boucle = in_array($ip, ['127.0.0.1', '::1'], true) || str_starts_with($ip, '127.');
    // derrière un relais (hébergeur), l'adresse 127.0.0.1 peut être celle du relais : on ne s'y fie pas
    $relais = !empty($_SERVER['HTTP_X_FORWARDED_FOR']) || !empty($_SERVER['HTTP_FORWARDED']) || !empty($_SERVER['HTTP_X_REAL_IP']);
    return $boucle && !$relais;
}
function en_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

// 1. Erreurs : jamais affichées aux visiteurs une fois en ligne (elles révéleraient des chemins et du code)
error_reporting(E_ALL);
ini_set('display_errors', en_local() ? '1' : '0');
ini_set('log_errors', '1');

// 2. HTTPS obligatoire une fois en ligne
if (!en_local() && !en_https() && PHP_SAPI !== 'cli') {
    // l'adresse officielle (SITE_URL) plutôt que l'en-tête Host, pour ne jamais rediriger vers un autre site
    $dest = SITE_URL && str_starts_with(SITE_URL, 'https://')
        ? rtrim(preg_replace('#^(https://[^/]+).*$#', '$1', SITE_URL), '/') . $_SERVER['REQUEST_URI']
        : 'https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    header('Location: ' . $dest, true, 301);
    exit;
}

// Réglages dangereux une fois en ligne (affichés en rouge dans l'admin, voir admin/_base.php)
function reglages_a_corriger(): array {
    if (en_local()) return [];
    $l = [];
    if (!SITE_URL) $l[] = "SITE_URL est vide dans inc/secrets.php : mettez l'adresse officielle du site (ex. https://poigneedefer.com). Sans elle, aucun lien « mot de passe oublié » n'est envoyé.";
    // 3 façons de récupérer un mot de passe client : « Changer mot de passe » envoyé sur WhatsApp (lien automatique),
    // code à 6 chiffres par WhatsApp (modèle validé par Meta), ou code par SMS. Une seule suffit.
    if (!wa_entrant_pret() && !wa_code_pret() && !(SMS_MODE === 'textbee' && TEXTBEE_API_KEY !== '' && TEXTBEE_DEVICE_ID !== '')) $l[] = "Mot de passe oublié des clients : aucun moyen n'est réglé. Remplissez WA_APP_SECRET dans inc/secrets.php et déclarez le webhook chez Meta (Admin → WhatsApp), ou faites valider le modèle « " . WA_MODELE_CODE . " », ou réglez les SMS.";
    if (MAIL_MODE === 'test') $l[] = "MAIL_MODE est encore en « test » : les e-mails admin (mot de passe oublié, alertes de connexion) ne partent pas. Configurez l'envoi SMTP (Gmail ou e-mail de l'hébergeur) dans inc/config.php.";
    if (DB_DRIVER === 'mysql' && (DB_USER === 'root' || DB_PASS === '')) $l[] = "La base de données utilise « root » ou un mot de passe vide : créez un utilisateur MySQL dédié avec un mot de passe solide.";
    return $l;
}

// 3. En-têtes de sécurité
$GLOBALS['CSP_NONCE'] = base64_encode(random_bytes(16));
function nonce(): string { return $GLOBALS['CSP_NONCE']; }

if (!headers_sent()) {
    header_remove('X-Powered-By');
    header("Content-Security-Policy: default-src 'self'; "
        . "script-src 'self' 'nonce-" . nonce() . "'; "
        . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
        . "font-src 'self' https://fonts.gstatic.com; "
        . "img-src 'self' data: blob:; media-src 'self'; connect-src 'self'; "
        . "object-src 'none'; base-uri 'self'; frame-ancestors 'none'; "
        . "form-action 'self' https://wa.me https://api.whatsapp.com"
        . (en_https() ? '; upgrade-insecure-requests' : ''));
    header('X-Frame-Options: DENY');                       // impossible d'afficher le site dans un cadre piégé
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    if (en_https()) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

// 4. Sessions durcies
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');
session_name('PDF_SESSION');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => en_https()]);
session_start();

// 5. Anti force brute : on compte les tentatives en base (par adresse IP et par compte)
function ip(): string { return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45); }

function trop_de_tentatives(string $cle, int $max, int $secondes): bool {
    $st = db()->prepare('SELECT COUNT(*) FROM tentatives WHERE cle = ? AND cree_le > ?');
    $st->execute([substr($cle, 0, 190), date('Y-m-d H:i:s', time() - $secondes)]);
    return (int)$st->fetchColumn() >= $max;
}
function noter_tentative(string ...$cles): void {
    $st = db()->prepare('INSERT INTO tentatives (cle, cree_le) VALUES (?, ?)');
    foreach ($cles as $c) $st->execute([substr($c, 0, 190), now()]);
    if (random_int(1, 50) === 1) db()->prepare('DELETE FROM tentatives WHERE cree_le < ?')->execute([date('Y-m-d H:i:s', time() - 86400)]);
}
function effacer_tentatives(string ...$cles): void {
    $st = db()->prepare('DELETE FROM tentatives WHERE cle = ?');
    foreach ($cles as $c) $st->execute([substr($c, 0, 190)]);
}

// 6. Mots de passe trop faciles refusés
function mdp_probleme(string $mdp, int $min = 8): ?string {
    if (strlen($mdp) < $min) return "Le mot de passe doit faire au moins $min caractères.";
    if (strlen($mdp) > 200) return 'Le mot de passe est trop long.';
    $faibles = ['12345678', '123456789', '1234567890', '00000000', '11111111', '87654321', 'password', 'motdepasse', 'azertyuiop', 'azerty123', 'qwertyuiop', 'abcdefgh', 'poigneedefer', 'libreville', 'gabon241', 'iloveyou'];
    if (in_array(strtolower($mdp), $faibles, true) || preg_match('/^(.)\1+$/', $mdp)) return 'Ce mot de passe est trop facile à deviner. Choisissez-en un autre.';
    if (!preg_match('/\d/', $mdp) || !preg_match('/\pL/u', $mdp)) return 'Le mot de passe doit contenir au moins une lettre et un chiffre.';
    return null;
}

// Mots de passe ADMIN : plus exigeants (12 caractères, lettres, chiffres ET caractère spécial)
const MDP_ADMIN_MIN = 12;
function mdp_admin_probleme(string $mdp, string $identifiant = ''): ?string {
    if (mb_strlen($mdp) < MDP_ADMIN_MIN) return 'Le mot de passe doit faire au moins ' . MDP_ADMIN_MIN . ' caractères.';
    if ($m = mdp_probleme($mdp, MDP_ADMIN_MIN)) return $m;
    if (!preg_match('/[^\pL\pN\s]/u', $mdp)) return 'Le mot de passe doit contenir au moins un caractère spécial (par exemple ! ? @ # - _ .).';
    $bas = mb_strtolower($mdp);
    foreach (array_filter(['poignee', 'poignée', 'admin', 'motdepasse', 'password', mb_strtolower($identifiant)], fn($x) => mb_strlen($x) >= 3) as $mot)
        if (str_contains($bas, $mot)) return 'Le mot de passe ne doit pas contenir « ' . $mot . ' » : choisissez quelque chose de moins prévisible.';
    return null;
}

// Empreinte du mot de passe gardée en session : si le mot de passe change, les autres sessions sont coupées
function empreinte(string $hash): string { return substr(hash('sha256', $hash), 0, 20); }
