<?php
// ============================================================
//  DOUBLE AUTHENTIFICATION DE L'ADMIN
//  · code à 6 chiffres d'une application (Google Authenticator, Microsoft Authenticator…) — norme TOTP (RFC 6238)
//  · secours : code à 6 chiffres reçu par e-mail, ou un des 10 codes de secours imprimés
//  · « Se souvenir de cet appareil » pendant 30 jours
// ============================================================
require_once __DIR__ . '/qr.php';

const TOTP_EMETTEUR = 'Poignee de Fer';
const APPAREIL_JOURS = 30;
const APPAREIL_COOKIE = 'PF_APPAREIL';

// ---------- base32 (format des clés des applications d'authentification)
function base32_encoder(string $octets): string {
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; $out = '';
    foreach (str_split($octets) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    foreach (str_split($bits, 5) as $b) $out .= $alpha[bindec(str_pad($b, 5, '0'))];
    return $out;
}
function base32_decoder(string $b32): string {
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; $out = '';
    foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $b32))) as $c) $bits .= str_pad(decbin(strpos($alpha, $c)), 5, '0', STR_PAD_LEFT);
    foreach (str_split($bits, 8) as $b) if (strlen($b) === 8) $out .= chr(bindec($b));
    return $out;
}

// ---------- codes TOTP (30 secondes, 6 chiffres, SHA-1 : réglages par défaut de toutes les applis)
function totp_nouvelle_cle(): string { return base32_encoder(random_bytes(20)); }
function totp_code(string $cle, int $pas, int $chiffres = 6): string {
    $h = hash_hmac('sha1', pack('J', $pas), base32_decoder($cle), true);
    $o = ord($h[19]) & 0xF;
    $n = ((ord($h[$o]) & 0x7F) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string)($n % (10 ** $chiffres)), $chiffres, '0', STR_PAD_LEFT);
}
// Accepte le code actuel, le précédent et le suivant (horloge du téléphone un peu décalée).
// Renvoie le « pas » utilisé, ou null. $dernier = dernier pas déjà utilisé : un code ne sert qu'une fois.
function totp_verifier(string $cle, string $code, int $dernier = 0): ?int {
    if (!preg_match('/^\d{6}$/', $code)) return null;
    $pas = intdiv(time(), 30);
    foreach ([0, -1, 1] as $d) if ($pas + $d > $dernier && hash_equals(totp_code($cle, $pas + $d), $code)) return $pas + $d;
    return null;
}
function totp_lien(string $cle, string $compte): string {
    return 'otpauth://totp/' . rawurlencode(TOTP_EMETTEUR . ':' . $compte) . '?secret=' . $cle . '&issuer=' . rawurlencode(TOTP_EMETTEUR) . '&digits=6&period=30';
}
function cle_lisible(string $cle): string { return trim(chunk_split($cle, 4, ' ')); }

// ---------- codes de secours (10, à usage unique)
function codes_secours_nouveaux(): array {
    $alpha = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $codes = [];
    for ($i = 0; $i < 10; $i++) { $c = ''; for ($j = 0; $j < 8; $j++) $c .= $alpha[random_int(0, 31)]; $codes[] = substr($c, 0, 4) . '-' . substr($c, 4); }
    return $codes;
}
function code_secours_norme(string $c): string { return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $c)); }
function code_secours_hash(string $c): string { return hash('sha256', 'pf-secours|' . code_secours_norme($c)); }

// ---------- appareils de confiance (cookie aléatoire, seule son empreinte est gardée en base)
function appareil_de_confiance(int $adminId): bool {
    $j = $_COOKIE[APPAREIL_COOKIE] ?? '';
    if (!is_string($j) || !preg_match('/^[a-f0-9]{64}$/', $j)) return false;
    $st = db()->prepare('SELECT id FROM appareils_confiance WHERE admin_id = ? AND jeton = ? AND expire_le > ?');
    $st->execute([$adminId, hash('sha256', $j), now()]);
    $id = $st->fetchColumn();
    if ($id) db()->prepare('UPDATE appareils_confiance SET vu_le = ? WHERE id = ?')->execute([now(), $id]);
    return (bool)$id;
}
function memoriser_appareil(int $adminId): void {
    $j = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO appareils_confiance (admin_id, jeton, appareil, ip, cree_le, vu_le, expire_le) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$adminId, hash('sha256', $j), appareil_lisible((string)($_SERVER['HTTP_USER_AGENT'] ?? '')), ip(), now(), now(), date('Y-m-d H:i:s', time() + APPAREIL_JOURS * 86400)]);
    setcookie(APPAREIL_COOKIE, $j, ['expires' => time() + APPAREIL_JOURS * 86400, 'path' => admin_chemin_cookie(), 'httponly' => true, 'samesite' => 'Strict', 'secure' => en_https()]);
}
function oublier_appareils(int $adminId): void {
    db()->prepare('DELETE FROM appareils_confiance WHERE admin_id = ?')->execute([$adminId]);
}
// le cookie n'est envoyé qu'aux pages de l'admin
function admin_chemin_cookie(): string {
    $d = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/admin/x.php')), '/');
    return ($d === '' ? '' : $d) . '/';
}

// ---------- code de secours par e-mail (6 chiffres, 10 minutes, 5 essais)
function envoyer_code_mail(array $a): bool {
    if (empty($a['email'])) return false;
    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    db()->prepare('UPDATE admin_codes SET utilise = 1 WHERE admin_id = ?')->execute([$a['id']]);
    db()->prepare('INSERT INTO admin_codes (admin_id, code, expire_le, essais, utilise, cree_le) VALUES (?, ?, ?, 0, 0, ?)')
        ->execute([$a['id'], hash('sha256', 'pf-code|' . $a['id'] . '|' . $code), date('Y-m-d H:i:s', time() + 600), now()]);
    $nom = $a['identifiant'];
    $texte = "Bonjour $nom,\n\nVous êtes en train de vous connecter à votre espace admin " . BOUTIQUE . ". Voici votre code de connexion :\n\n    $code\n\n"
        . "Il est valable 10 minutes. Ne le communiquez à personne : l'équipe ne vous le demandera jamais.\n\n"
        . "Ce n'est pas vous ? Quelqu'un connaît votre mot de passe : changez-le tout de suite et prévenez votre associé.\n\n"
        . "À très vite,\nL'équipe " . BOUTIQUE;
    $html = mail_gabarit('Votre code de connexion',
        '<p style="margin:0 0 12px">Bonjour <strong>' . mail_h($nom) . '</strong>,</p>'
        . '<p style="margin:0">Vous êtes en train de vous connecter à votre espace admin ' . mail_h(BOUTIQUE) . '. Voici votre code :</p>'
        . '<p style="margin:20px 0;font:700 36px/1.2 Consolas,Menlo,monospace;letter-spacing:10px;color:#22160f;background:#f8f0e5;border:1px solid #ead8c2;border-radius:12px;padding:18px;text-align:center">' . $code . '</p>'
        . mail_note('Il est valable <strong>10 minutes</strong>. Ne le communiquez à personne : l\'équipe ne vous le demandera jamais.')
        . mail_alerte('<strong>Ce n\'est pas vous ?</strong> Quelqu\'un connaît votre mot de passe. Changez-le tout de suite et prévenez votre associé.'));
    return envoyer_mail($a['email'], 'Votre code de connexion : ' . $code . ' — ' . BOUTIQUE, $texte, $html);
}
function verifier_code_mail(int $adminId, string $code): bool {
    $st = db()->prepare('SELECT * FROM admin_codes WHERE admin_id = ? AND utilise = 0 AND expire_le > ? ORDER BY id DESC LIMIT 1');
    $st->execute([$adminId, now()]);
    $r = $st->fetch();
    if (!$r) return false;
    if ((int)$r['essais'] >= 5) { db()->prepare('UPDATE admin_codes SET utilise = 1 WHERE id = ?')->execute([$r['id']]); return false; }
    db()->prepare('UPDATE admin_codes SET essais = essais + 1 WHERE id = ?')->execute([$r['id']]);
    if (!preg_match('/^\d{6}$/', $code) || !hash_equals($r['code'], hash('sha256', 'pf-code|' . $adminId . '|' . $code))) return false;
    db()->prepare('UPDATE admin_codes SET utilise = 1 WHERE id = ?')->execute([$r['id']]);
    return true;
}
