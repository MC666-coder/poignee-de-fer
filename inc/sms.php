<?php
// textbee est-il prêt à envoyer de vrais SMS ? (mode textbee + clé et appareil renseignés dans inc/secrets.php)
function sms_pret(): bool { return SMS_MODE === 'textbee' && TEXTBEE_API_KEY !== '' && TEXTBEE_DEVICE_ID !== '' && function_exists('curl_init'); }

// Envoi de SMS. Renvoie true si le SMS est parti (ou en mode test).
function envoyer_sms(string $telephone, string $texte): bool {
    if (SMS_MODE === 'test') {
        // Le mode test affiche le SMS à l'écran : permis uniquement sur ton PC, jamais en ligne
        if (!en_local()) { error_log('SMS non envoyé : SMS_MODE est en « test » sur le site en ligne.'); return false; }
        // En local : on garde le dernier SMS pour l'afficher à l'écran
        $_SESSION['sms_test'] = ['a' => tel_lisible($telephone), 'texte' => $texte];
        return true;
    }

    if (SMS_MODE === 'textbee') {
        if (!TEXTBEE_API_KEY || !TEXTBEE_DEVICE_ID || !function_exists('curl_init')) return false;
        $ch = curl_init('https://api.textbee.dev/api/v1/gateway/devices/' . rawurlencode(TEXTBEE_DEVICE_ID) . '/send-sms');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['recipients' => ['+' . $telephone], 'message' => $texte]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-api-key: ' . TEXTBEE_API_KEY],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
        ]);
        curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $code >= 200 && $code < 300;
    }

    return false;
}

// Adresse de la racine du site, pour les liens envoyés par SMS et e-mail (ex. url_site() . '/admin/oublie.php').
// En ligne : uniquement SITE_URL. On ne reprend JAMAIS l'en-tête « Host » du navigateur, falsifiable :
// un pirate pourrait sinon faire envoyer au client un vrai SMS contenant un lien vers son propre site.
// Renvoie '' si l'adresse n'est pas connue de façon sûre : dans ce cas, aucun lien n'est envoyé.
function url_site(): string {
    if (SITE_URL) return rtrim(SITE_URL, '/');
    if (!en_local()) return '';
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    if (str_ends_with($dir, '/admin')) $dir = substr($dir, 0, -6);
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir;
}
