<?php
// ============================================================
//  SUIVI WHATSAPP DES CLIENTS SANS COMPTE
//  Envoi automatique par l'API WhatsApp Cloud de Meta (réglages dans config.php).
//  Sans réglages, ou si l'envoi échoue, l'admin affiche un bouton « Prévenir le client sur WhatsApp ».
// ============================================================

// Les suivis partent d'un numéro réservé à l'API (personne n'y lit les réponses) : chaque message renvoie
// donc vers le numéro de la boutique. Si WHATSAPP change dans config.php, changez-le ici aussi
// puis recréez les modèles chez Meta (un modèle validé ne se modifie pas).
// Le texte de chaque étape : c'est à la fois le modèle envoyé à Meta (avec {{1}} = n° de commande,
// {{2}} = montre, {{3}} = prix) et le message prérempli du bouton manuel « Prévenir le client ».
const WA_TEXTES = [
    'recue'      => "Bonjour,\n\nNous avons bien reçu votre commande {{1}} : {{2}} ({{3}}).\n\nElle sera confirmée dès réception de votre paiement. Nous vous tiendrons informé(e) à chaque étape.\n\nUne question ? Écrivez-nous sur WhatsApp au +33 7 59 17 20 66.\n\nL'équipe Poignée de Fer",
    'payee'      => "Bonjour,\n\nNous avons bien reçu votre paiement : votre commande {{1}} est confirmée.\n\nArticle : {{2}} · {{3}}\n\nNous préparons maintenant votre montre avec le plus grand soin.\n\nUne question ? Écrivez-nous sur WhatsApp au +33 7 59 17 20 66.\n\nL'équipe Poignée de Fer",
    'traitement' => "Bonjour,\n\nVotre commande {{1}} ({{2}} · {{3}}) est en cours de préparation.\n\nNous vous préviendrons dès son expédition.\n\nUne question ? Écrivez-nous sur WhatsApp au +33 7 59 17 20 66.\n\nL'équipe Poignée de Fer",
    'expedition' => "Bonjour,\n\nVotre commande {{1}} ({{2}} · {{3}}) vient d'être expédiée.\n\nElle vous sera livrée très prochainement.\n\nUne question ? Écrivez-nous sur WhatsApp au +33 7 59 17 20 66.\n\nL'équipe Poignée de Fer",
    'terminee'   => "Bonjour,\n\nVotre commande {{1}} ({{2}} · {{3}}) a bien été livrée.\n\nMerci pour votre confiance. Nous espérons que votre montre vous apportera entière satisfaction.\n\nUne question ? Écrivez-nous sur WhatsApp au +33 7 59 17 20 66.\n\nL'équipe Poignée de Fer",
];
// Modèle « code » (catégorie Authentification de Meta) : envoie un code à 6 chiffres au client qui a oublié
// son mot de passe. Texte imposé par Meta : « <code> est votre code de vérification. … » + bouton « Copier le code ».
const WA_MODELE_CODE = 'pf_code_connexion';
const WA_CODE_MINUTES = 10;

// Exemples demandés par Meta pour juger chaque modèle
const WA_EXEMPLES = ['CMD-1042', 'Montre Festina Mademoiselle', '86 000 FCFA'];

// Le message d'une étape avec les vraies valeurs (bouton manuel et aperçu)
function wa_message_etape(array $cmd, string $etat): string {
    $t = WA_TEXTES[$etat] ?? (ETATS_CLIENT[$etat] ?? $etat) . ' — {{1}}';
    return strtr($t, ['{{1}}' => (string)$cmd['numero'], '{{2}}' => (string)$cmd['produit'], '{{3}}' => fcfa((int)$cmd['prix'])]);
}

// ---------- appels à l'API Graph de Meta ----------
function wa_graph(string $methode, string $chemin, ?array $corps = null): array {
    if (WA_CLOUD_TOKEN === '') return [0, [], 'WA_CLOUD_TOKEN est vide dans inc/secrets.php.'];
    if (!function_exists('curl_init')) return [0, [], "L'extension PHP « curl » n'est pas activée."];
    try {
        $ch = curl_init('https://graph.facebook.com/' . rawurlencode(WA_CLOUD_VERSION) . '/' . $chemin);
        $opt = [CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . WA_CLOUD_TOKEN],
                CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 30,
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4];   // IPv4 : évite les blocages de certaines box en IPv6
        if ($methode === 'POST') { $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = json_encode($corps, JSON_UNESCAPED_UNICODE); }
        curl_setopt_array($ch, $opt);
        $rep = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    } catch (Throwable $e) { return [0, [], 'Connexion impossible : ' . $e->getMessage()]; }
    $json = json_decode((string)$rep, true) ?: [];
    if ($code >= 200 && $code < 300) return [$code, $json, null];
    if ($code === 0) return [0, [], "Impossible de joindre Meta (connexion internet lente ou coupée" . ($err ? " : $err" : '') . "). Réessayez dans un instant."];
    $e = $json['error'] ?? [];
    $msg = $err ?: trim(($e['error_user_msg'] ?? $e['message'] ?? 'Réponse inattendue') . (isset($e['error_data']['details']) ? ' — ' . $e['error_data']['details'] : ''));
    return [$code, $json, "Meta a refusé (HTTP $code" . (isset($e['code']) ? ', code ' . $e['code'] : '') . ") : $msg"];
}

// Crée chez Meta les modèles qui n'existent pas encore. Renvoie [étape => 'créé' | message d'erreur]
function wa_creer_modeles(): array {
    $existants = array_column(wa_statuts_modeles(true)['liste'] ?? [], 'status', 'name');
    $res = [];
    foreach (WA_MODELES as $etat => $nom) {
        if ($nom === '' || !isset(WA_TEXTES[$etat])) continue;
        if (isset($existants[$nom])) { $res[$etat] = 'existe déjà'; continue; }
        [, , $err] = wa_graph('POST', rawurlencode(WA_CLOUD_WABA_ID) . '/message_templates', [
            'name' => $nom, 'language' => WA_CLOUD_LANGUE, 'category' => 'UTILITY',
            'components' => [['type' => 'BODY', 'text' => WA_TEXTES[$etat], 'example' => ['body_text' => [WA_EXEMPLES]]]],
        ]);
        $res[$etat] = $err ?: 'créé';
    }
    // modèle du code « mot de passe oublié »
    if (!isset($existants[WA_MODELE_CODE])) {
        [, , $err] = wa_graph('POST', rawurlencode(WA_CLOUD_WABA_ID) . '/message_templates', [
            'name' => WA_MODELE_CODE, 'language' => WA_CLOUD_LANGUE, 'category' => 'AUTHENTICATION',
            'components' => [
                ['type' => 'BODY', 'add_security_recommendation' => true],
                ['type' => 'FOOTER', 'code_expiration_minutes' => WA_CODE_MINUTES],
                ['type' => 'BUTTONS', 'buttons' => [['type' => 'OTP', 'otp_type' => 'COPY_CODE', 'text' => 'Copier le code']]],
            ],
        ]);
        $res['code'] = $err ?: 'créé';
    } else $res['code'] = 'existe déjà';
    wa_statuts_modeles(true);
    return $res;
}

// Statut des modèles chez Meta (APPROVED, PENDING, REJECTED…), gardé en mémoire 10 minutes
function wa_statuts_modeles(bool $frais = false): array {
    $cache = json_decode((string)reglage('wa_statuts'), true) ?: [];
    if (!$frais && isset($cache['t']) && time() - $cache['t'] < 600) return $cache;
    if (WA_CLOUD_TOKEN === '' || WA_CLOUD_WABA_ID === '') return $cache + ['erreur' => 'WA_CLOUD_TOKEN ou WA_CLOUD_WABA_ID est vide.'];
    [, $json, $err] = wa_graph('GET', rawurlencode(WA_CLOUD_WABA_ID) . '/message_templates?fields=name,status,category,language,rejected_reason&limit=200');
    if ($err) return $cache + ['erreur' => $err];
    $noms = array_merge(array_values(WA_MODELES), [WA_MODELE_CODE]);
    $liste = array_values(array_filter($json['data'] ?? [], fn($m) => in_array($m['name'] ?? '', $noms, true)));
    $cache = ['t' => time(), 'liste' => $liste];
    reglage('wa_statuts', json_encode($cache, JSON_UNESCAPED_UNICODE));
    return $cache;
}
// Le modèle de l'étape est-il utilisable ? (validé par Meta, ou statut encore inconnu : on essaie)
function wa_modele_actif(string $etat): bool {
    $nom = WA_MODELES[$etat] ?? '';
    if ($nom === '') return false;
    $cache = json_decode((string)reglage('wa_statuts'), true) ?: [];
    if (empty($cache['liste'])) return true;
    foreach ($cache['liste'] as $m) if (($m['name'] ?? '') === $nom) return ($m['status'] ?? '') === 'APPROVED';
    return false;
}

// Le modèle du code est-il validé par Meta (et l'API prête) ?
function wa_code_pret(): bool {
    if (WA_CLOUD_TOKEN === '' || WA_CLOUD_PHONE_ID === '' || !function_exists('curl_init')) return false;
    $cache = json_decode((string)reglage('wa_statuts'), true) ?: [];
    foreach ($cache['liste'] ?? [] as $m) if (($m['name'] ?? '') === WA_MODELE_CODE) return ($m['status'] ?? '') === 'APPROVED';
    return false;
}

// Envoie un code à 6 chiffres sur WhatsApp. true = parti.
function wa_envoyer_code(string $tel, string $code): bool {
    $tel = preg_replace('/\D+/', '', $tel);
    if ($tel === '' || !wa_code_pret()) return false;
    [, , $err] = wa_graph('POST', rawurlencode(WA_CLOUD_PHONE_ID) . '/messages', [
        'messaging_product' => 'whatsapp', 'to' => $tel, 'type' => 'template',
        'template' => ['name' => WA_MODELE_CODE, 'language' => ['code' => WA_CLOUD_LANGUE], 'components' => [
            ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $code]]],
            ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $code]]],
        ]],
    ]);
    if ($err) error_log('WhatsApp (code mot de passe) : ' . $err);
    return !$err;
}

// Lien wa.me vers le client avec le message prérempli.
// Sans numéro : WhatsApp s'ouvre et demande de choisir la conversation.
function wa_lien_client(?string $tel, string $texte): string {
    return 'https://wa.me/' . preg_replace('/\D+/', '', (string)$tel) . '?text=' . rawurlencode($texte);
}

function wa_api_prete(string $etat): bool {
    return WA_CLOUD_TOKEN !== '' && WA_CLOUD_PHONE_ID !== '' && wa_modele_actif($etat) && function_exists('curl_init');
}

// Envoi d'un modèle (template) à un numéro. Renvoie ['ok' => bool, 'id' => id du message, 'erreur' => explication].
// $params : textes qui remplacent {{1}}, {{2}}, {{3}} du modèle.
function wa_envoyer_modele(string $tel, string $modele, array $params = [], string $langue = WA_CLOUD_LANGUE): array {
    $tel = preg_replace('/\D+/', '', $tel);
    if ($tel === '') return ['ok' => false, 'erreur' => 'Numéro du destinataire manquant.'];
    if (WA_CLOUD_TOKEN === '' || WA_CLOUD_PHONE_ID === '') return ['ok' => false, 'erreur' => 'WA_CLOUD_TOKEN ou WA_CLOUD_PHONE_ID est vide dans inc/config.php.'];
    if (!function_exists('curl_init')) return ['ok' => false, 'erreur' => "L'extension PHP « curl » n'est pas activée sur ce serveur."];
    $tpl = ['name' => $modele, 'language' => ['code' => $langue]];
    if ($params) $tpl['components'] = [['type' => 'body', 'parameters' => array_map(fn($t) => ['type' => 'text', 'text' => (string)$t], array_values($params))]];
    $corps = ['messaging_product' => 'whatsapp', 'to' => $tel, 'type' => 'template', 'template' => $tpl];
    try {
        $ch = curl_init('https://graph.facebook.com/' . rawurlencode(WA_CLOUD_VERSION) . '/' . rawurlencode(WA_CLOUD_PHONE_ID) . '/messages');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($corps, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . WA_CLOUD_TOKEN],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        ]);
        $rep = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
    } catch (Throwable $e) {
        return ['ok' => false, 'erreur' => 'Connexion impossible : ' . $e->getMessage()];
    }
    $json = json_decode((string)$rep, true) ?: [];
    if ($code >= 200 && $code < 300) return ['ok' => true, 'id' => $json['messages'][0]['id'] ?? null];
    if ($code === 0) return ['ok' => false, 'erreur' => 'Impossible de joindre Meta (connexion internet lente ou coupée' . ($err ? " : $err" : '') . ').'];
    $e = $json['error'] ?? [];
    $msg = $err ?: trim(($e['message'] ?? 'Réponse inattendue') . (isset($e['error_data']['details']) ? ' — ' . $e['error_data']['details'] : ''));
    return ['ok' => false, 'erreur' => "Meta a refusé (HTTP $code" . (isset($e['code']) ? ', code ' . $e['code'] : '') . ") : $msg"];
}

// Envoie le modèle de l'étape au client. true = parti. Ne bloque jamais l'action en cas de panne.
function wa_envoyer_etape(array $cmd, string $etat): bool {
    $tel = preg_replace('/\D+/', '', (string)($cmd['tel'] ?? ''));
    if ($tel === '' || !isset(WA_TEXTES[$etat]) || !wa_api_prete($etat)) return false;
    $r = wa_envoyer_modele($tel, WA_MODELES[$etat], [$cmd['numero'], $cmd['produit'], fcfa((int)$cmd['prix'])]);
    if (!$r['ok']) error_log("WhatsApp Cloud ({$cmd['numero']}, $etat) : " . $r['erreur']);
    return $r['ok'];
}
