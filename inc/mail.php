<?php
// ============================================================
//  ENVOI D'E-MAILS (SMTP) — Gmail, e-mail pro de l'hébergeur, ou tout autre serveur.
//  Réglages dans inc/config.php : MAIL_MODE, SMTP_HOTE, SMTP_PORT, SMTP_SECURITE…
//  Port 465 = connexion chiffrée directe (SSL). Port 587 = connexion qui passe en chiffré (STARTTLS).
// ============================================================

// Dernière erreur d'envoi, lisible (affichée par le bouton « e-mail de test » de l'admin)
function mail_derniere_erreur(?string $e = null): ?string {
    static $err = null;
    if (func_num_args()) $err = $e;
    return $err;
}

// Renvoie true si l'e-mail est parti (ou en mode test sur ton PC).
// $html (facultatif) : version mise en page ; $texte reste la version simple pour les messageries basiques.
function envoyer_mail(string $a, string $sujet, string $texte, ?string $html = null): bool {
    mail_derniere_erreur(null);
    if (MAIL_MODE === 'test') {
        // Le mode test affiche l'e-mail à l'écran : permis uniquement sur ton PC, jamais en ligne
        if (!en_local()) { mail_derniere_erreur('MAIL_MODE est en « test » sur le site en ligne.'); error_log('E-mail non envoyé : MAIL_MODE est en « test » sur le site en ligne.'); return false; }
        $_SESSION['mail_test'] = ['a' => $a, 'sujet' => $sujet, 'texte' => $texte, 'html' => $html];
        if ($html) @file_put_contents(sys_get_temp_dir() . '/poignee_dernier_mail.html', $html);
        return true;
    }
    if (!in_array(MAIL_MODE, ['smtp', 'gmail'], true)) { mail_derniere_erreur('MAIL_MODE doit valoir « test » ou « smtp ».'); return false; }
    if (SMTP_MOT_DE_PASSE === '') { mail_derniere_erreur('SMTP_MOT_DE_PASSE est vide dans inc/secrets.php.'); return false; }
    if (!filter_var($a, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $a)) { mail_derniere_erreur('Adresse du destinataire invalide.'); return false; }

    $ok = smtp_envoyer($a, $sujet, $texte, $html);
    if (!$ok) error_log('E-mail non envoyé : ' . mail_derniere_erreur());
    return $ok;
}

function smtp_envoyer(string $a, string $sujet, string $texte, ?string $html): bool {
    $ssl = SMTP_SECURITE === 'ssl';
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => SMTP_HOTE]]);
    $s = @stream_socket_client(($ssl ? 'ssl://' : 'tcp://') . SMTP_HOTE . ':' . SMTP_PORT, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$s) { mail_derniere_erreur('Connexion impossible à ' . SMTP_HOTE . ':' . SMTP_PORT . " ($errstr). Le port est peut-être bloqué par l'hébergeur : essayez l'autre (465 ↔ 587)."); return false; }
    stream_set_timeout($s, 15);

    $derniere = '';
    $lire = function () use ($s, &$derniere): string {
        $rep = '';
        while (($l = fgets($s, 515)) !== false) { $rep .= $l; if (isset($l[3]) && $l[3] === ' ') break; }
        return $derniere = trim($rep);
    };
    $cmd = function (string $c, string $attendu, string $etape) use ($s, $lire, &$derniere): bool {
        fwrite($s, $c . "\r\n");
        if (str_starts_with($lire(), $attendu)) return true;
        mail_derniere_erreur("Le serveur e-mail a refusé l'étape « $etape » : " . mb_substr($derniere, 0, 200));
        return false;
    };
    $nom = parse_url(defined('SITE_URL') && SITE_URL ? SITE_URL : 'http://localhost', PHP_URL_HOST) ?: 'localhost';

    $ok = str_starts_with($lire(), '220') || (mail_derniere_erreur('Le serveur e-mail ne répond pas correctement.') && false);
    $ok = $ok && $cmd("EHLO $nom", '250', 'présentation');
    if ($ok && !$ssl) {
        // port 587 : on demande à passer en connexion chiffrée avant d'envoyer le mot de passe
        $ok = $cmd('STARTTLS', '220', 'passage en chiffré')
            && (@stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT : 0))
                || (mail_derniere_erreur('Le chiffrement TLS a échoué.') && false))
            && $cmd("EHLO $nom", '250', 'présentation (chiffrée)');
    }
    $ok = $ok && $cmd('AUTH LOGIN', '334', 'connexion')
        && $cmd(base64_encode(SMTP_UTILISATEUR), '334', 'identifiant')
        && $cmd(base64_encode(str_replace(' ', '', SMTP_MOT_DE_PASSE)), '235', 'mot de passe (vérifiez l\'identifiant et le mot de passe ; pour Gmail, un mot de passe d\'application)');

    if ($ok) {
        $entete = '=?UTF-8?B?' . base64_encode(BOUTIQUE) . '?=';
        $bord = 'pf-' . bin2hex(random_bytes(8));
        $domaine = substr(strrchr(MAIL_EXPEDITEUR, '@'), 1) ?: 'localhost';
        $corps = "From: $entete <" . MAIL_EXPEDITEUR . ">\r\n"
            . "To: <$a>\r\n"
            . 'Subject: =?UTF-8?B?' . base64_encode($sujet) . "?=\r\n"
            . 'Date: ' . date('r') . "\r\n"
            . 'Message-ID: <' . bin2hex(random_bytes(12)) . "@$domaine>\r\n"
            . "MIME-Version: 1.0\r\n"
            . ($html
                ? "Content-Type: multipart/alternative; boundary=\"$bord\"\r\n\r\n"
                  . "--$bord\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($texte))
                  . "--$bord\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html))
                  . "--$bord--"
                : "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($texte)));
        $ok = $cmd('MAIL FROM:<' . MAIL_EXPEDITEUR . '>', '250', 'expéditeur')
            && $cmd("RCPT TO:<$a>", '25', 'destinataire')
            && $cmd('DATA', '354', 'contenu')
            && $cmd($corps . "\r\n.", '250', 'envoi');
    }
    @fwrite($s, "QUIT\r\n");
    fclose($s);
    return $ok;
}
