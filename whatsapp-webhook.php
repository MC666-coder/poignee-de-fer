<?php
// Adresse que Meta appelle quand quelqu'un écrit au +241 (webhook WhatsApp Cloud).
// À déclarer chez Meta : WhatsApp → Configuration → Webhook, URL https://ton-domaine/whatsapp-webhook.php,
// jeton de vérification = WA_WEBHOOK_TOKEN (inc/secrets.php), champ abonné : « messages ».
require __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/wa_entrant.php';
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

// 1) Vérification de l'adresse par Meta (une seule fois, au moment de la configuration)
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $ok = WA_WEBHOOK_TOKEN !== '' && ($_GET['hub_mode'] ?? '') === 'subscribe'
        && hash_equals(WA_WEBHOOK_TOKEN, (string)($_GET['hub_verify_token'] ?? ''));
    if (!$ok) { http_response_code(403); exit('Refusé'); }
    exit(preg_replace('/[^0-9A-Za-z_-]/', '', (string)($_GET['hub_challenge'] ?? '')));
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }

// 2) Message reçu : on vérifie d'abord qu'il vient bien de Meta (signature avec la clé secrète de l'appli)
$corps = (string)file_get_contents('php://input', false, null, 0, 262144);
if (!wa_signature_ok($corps, (string)($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? ''))) { http_response_code(401); exit('Signature invalide'); }

$d = json_decode($corps, true) ?: [];
foreach ($d['entry'] ?? [] as $entree) {
    foreach ($entree['changes'] ?? [] as $chg) {
        $v = $chg['value'] ?? [];
        if (($v['metadata']['phone_number_id'] ?? '') !== WA_CLOUD_PHONE_ID) continue;   // un autre numéro : pas pour nous
        // États de livraison des messages envoyés (envoyé, livré, lu, échec) : visibles dans admin > WhatsApp
        foreach ($v['statuses'] ?? [] as $s) {
            try { wa_noter_statut($s); } catch (Throwable $e) { error_log('Webhook WhatsApp (statut) : ' . $e->getMessage()); }
        }
        foreach ($v['messages'] ?? [] as $m) {
            try {
                $texte = $m['type'] === 'text' ? (string)($m['text']['body'] ?? '')
                       : ($m['type'] === 'button' ? (string)($m['button']['text'] ?? '') : '');
                wa_traiter_message((string)($m['from'] ?? ''), $texte, (string)($m['id'] ?? ''));
            } catch (Throwable $e) { error_log('Webhook WhatsApp : ' . $e->getMessage()); }
        }
    }
}
// Toujours répondre 200 vite : sinon Meta renvoie le message plusieurs fois
http_response_code(200);
echo 'ok';
