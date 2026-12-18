<?php
// Échanges en direct avec le tableau de bord et le catalogue (sans recharger la page)
require __DIR__ . '/_base.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function repondre(array $d, int $code = 200): never {
    http_response_code($code);
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

$moi = admin_moi();
if (!$moi) repondre(['err' => 'Session expirée. Reconnectez-vous.', 'deconnecte' => true], 401);
// Minuteur du badge de connexion : POST = l'admin vient d'agir (la session repart à 30 min) ; GET = simple lecture
if (($_GET['action'] ?? $_POST['action'] ?? '') === 'session') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_ok()) repondre(['err' => 'La page a expiré. Rechargez-la.'], 403);
    repondre(['reste' => admin_reste()]);
}
// tant que la double authentification n'est pas activée, l'API reste fermée (seule la page Sécurité est permise)
if (!$moi['totp_actif'] && double_auth_requise($moi)) repondre(['err' => 'Activez d\'abord la double authentification (page Sécurité).'], 403);

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post && !csrf_ok()) repondre(['err' => 'La page a expiré. Rechargez-la.'], 403);

switch ($action) {
    case 'tableau':
        repondre(donnees_tableau());

    case 'valider':
        if (!$post) break;
        $r = valider_numero((string)($_POST['numero'] ?? ''), $moi['identifiant'], $wa);
        repondre($r + ['wa' => $wa, 'tableau' => donnees_tableau()]);

    case 'etat':
        if (!$post) break;
        $err = changer_etat((int)($_POST['id'] ?? 0), (string)($_POST['etat'] ?? ''), $moi['identifiant'], $wa);
        repondre(($err ? ['err' => $err] : ['ok' => true, 'wa' => $wa]) + ['tableau' => donnees_tableau()]);

    // Le client sans compte a été prévenu à la main (bouton « Prévenir le client sur WhatsApp »)
    case 'wa_fait':
        if (!$post) break;
        db()->prepare('UPDATE commandes SET wa_etape = etat WHERE id = ? AND etat = ?')->execute([(int)($_POST['id'] ?? 0), (string)($_POST['etat'] ?? '')]);
        repondre(['ok' => true, 'tableau' => donnees_tableau()]);

    // Numéro WhatsApp d'un client sans compte (ajouté ou corrigé depuis la carte)
    case 'tel':
        if (!$post) break;
        $st = db()->prepare('SELECT id, numero, client_id FROM commandes WHERE id = ?');
        $st->execute([(int)($_POST['id'] ?? 0)]);
        $c = $st->fetch();
        $saisie = trim((string)($_POST['tel'] ?? ''));
        $tel = normaliser_tel((string)($_POST['indicatif'] ?? '241'), $saisie);
        if (!$c || $c['client_id']) repondre(['err' => 'Commande introuvable.', 'tableau' => donnees_tableau()], 400);
        if (!$tel) repondre(['err' => 'Ce numéro ne semble pas valide (ex. +241 77 12 34 56).', 'tableau' => donnees_tableau()], 400);
        db()->prepare('UPDATE commandes SET tel = ? WHERE id = ?')->execute([$tel, $c['id']]);
        journaliser($moi['identifiant'], 'commande', 'tel', $c['numero'], "a enregistré le WhatsApp du client de {$c['numero']} (" . tel_lisible($tel) . ')');
        repondre(['ok' => true, 'tableau' => donnees_tableau()]);

    case 'catalogue':
        repondre(catalogue_admin());

    // Stock : +1 / -1 depuis la liste du catalogue
    case 'stock':
        if (!$post) break;
        $st = db()->prepare('SELECT * FROM produits WHERE ref = ?');
        $st->execute([(string)($_POST['ref'] ?? '')]);
        $p = $st->fetch();
        if (!$p) repondre(['err' => 'Montre introuvable.'] + catalogue_admin(), 400);
        $n = max(0, min(9999, (int)$p['stock'] + ((int)($_POST['delta'] ?? 0) >= 0 ? 1 : -1)));
        if ($n !== (int)$p['stock']) {
            db()->prepare('UPDATE produits SET stock = ? WHERE id = ?')->execute([$n, $p['id']]);
            journaliser($moi['identifiant'], 'catalogue', $n === 0 ? 'epuisee' : 'stock', $p['ref'], $n === 0 ? "a marqué « {$p['nom']} » épuisée (stock 0)" : "a mis le stock de « {$p['nom']} » à $n pièce" . ($n > 1 ? 's' : ''));
        }
        repondre(['ok' => true] + catalogue_admin());

    // Montres épuisées : visibles avec « Épuisée » (1) ou masquées du site (0)
    case 'reglage_epuisees':
        if (!$post) break;
        $vis = !empty($_POST['visibles']);
        reglage('epuisees_visibles', $vis ? '1' : '0');
        journaliser($moi['identifiant'], 'catalogue', 'modifiee', null, $vis ? 'affiche les montres épuisées sur le site (mention « Épuisée »)' : 'masque les montres épuisées sur le site');
        repondre(['ok' => true] + catalogue_admin());

    case 'produit_actif':
        if (!$post) break;
        $st = db()->prepare('SELECT * FROM produits WHERE ref = ?');
        $st->execute([(string)($_POST['ref'] ?? '')]);
        $p = $st->fetch();
        $actif = !empty($_POST['actif']) ? 1 : 0;
        if ($p && (int)$p['actif'] !== $actif) {
            db()->prepare('UPDATE produits SET actif = ? WHERE id = ?')->execute([$actif, $p['id']]);
            journaliser($moi['identifiant'], 'catalogue', $actif ? 'remise' : 'retiree', $p['ref'], $actif ? "a remis « {$p['nom']} » en ligne" : "a retiré « {$p['nom']} » du catalogue (" . fcfa((int)$p['prix']) . ')');
        }
        repondre(['ok' => true] + catalogue_admin());

    // ---------- application & notifications ----------
    case 'push_cle':
        $c = vapid_cles();
        repondre($c ? ['cle' => $c['pub']] : ['err' => "Les notifications ne peuvent pas être préparées sur ce serveur (OpenSSL)."], $c ? 200 : 500);

    case 'push_abonner':
        if (!$post) break;
        $ep = (string)($_POST['endpoint'] ?? '');
        // seulement les services de notification des navigateurs (Google, Apple, Mozilla, Microsoft) :
        // le serveur ne doit jamais envoyer de requêtes vers une adresse choisie librement
        $hote = strtolower((string)parse_url($ep, PHP_URL_HOST));
        $permis = preg_match('/(^|\.)(fcm\.googleapis\.com|android\.googleapis\.com|push\.apple\.com|push\.services\.mozilla\.com|notify\.windows\.com)$/', $hote);
        if (!preg_match('#^https://[^\s]{10,}$#', $ep) || strlen($ep) > 1000 || !$permis) repondre(['err' => 'Abonnement invalide.'], 400);
        $h = hash('sha256', $ep);
        db()->prepare('DELETE FROM abonnements_push WHERE endpoint_hash = ?')->execute([$h]);
        db()->prepare('INSERT INTO abonnements_push (admin_id, endpoint, endpoint_hash, p256dh, auth, appareil, pref_commandes, pref_catalogue, pref_fournisseurs, calme, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$moi['id'], $ep, $h, substr((string)($_POST['p256dh'] ?? ''), 0, 200), substr((string)($_POST['auth'] ?? ''), 0, 100),
                appareil_lisible((string)($_SERVER['HTTP_USER_AGENT'] ?? '')), (int)!empty($_POST['commandes']), (int)!empty($_POST['catalogue']), (int)!empty($_POST['fournisseurs']), (int)!empty($_POST['calme']), now()]);
        repondre(['ok' => true]);

    case 'push_prefs':
        if (!$post) break;
        db()->prepare('UPDATE abonnements_push SET pref_commandes = ?, pref_catalogue = ?, pref_fournisseurs = ?, calme = ? WHERE endpoint_hash = ? AND admin_id = ?')
            ->execute([(int)!empty($_POST['commandes']), (int)!empty($_POST['catalogue']), (int)!empty($_POST['fournisseurs']), (int)!empty($_POST['calme']), hash('sha256', (string)($_POST['endpoint'] ?? '')), $moi['id']]);
        repondre(['ok' => true]);

    case 'push_desabonner':
        if (!$post) break;
        if (!empty($_POST['id'])) db()->prepare('DELETE FROM abonnements_push WHERE id = ? AND admin_id = ?')->execute([(int)$_POST['id'], $moi['id']]);
        else db()->prepare('DELETE FROM abonnements_push WHERE endpoint_hash = ? AND admin_id = ?')->execute([hash('sha256', (string)($_POST['endpoint'] ?? '')), $moi['id']]);
        repondre(['ok' => true]);

    case 'push_test':
        if (!$post) break;
        $st = db()->prepare('SELECT * FROM abonnements_push WHERE endpoint_hash = ? AND admin_id = ?');
        $st->execute([hash('sha256', (string)($_POST['endpoint'] ?? '')), $moi['id']]);
        $ab = $st->fetch();
        if (!$ab) repondre(['err' => "Cet appareil n'est pas abonné."], 400);
        $code = envoyer_push($ab, ['title' => 'Les notifications marchent', 'body' => 'Tu recevras ici les actions de ton associé · Poignée de Fer', 'tag' => 'pf-test', 'url' => 'index.php']);
        repondre($code >= 200 && $code < 300 ? ['ok' => true] : ['err' => "L'envoi a échoué (code $code). Vérifie que le site est en ligne en HTTPS."]);

    case 'push_liste':
        $st = db()->prepare('SELECT id, appareil, cree_le, endpoint_hash, pref_commandes, pref_catalogue, pref_fournisseurs, calme FROM abonnements_push WHERE admin_id = ? ORDER BY id DESC');
        $st->execute([$moi['id']]);
        repondre(['appareils' => $st->fetchAll()]);

    case 'histo_groupes':
        $mode = (string)($_GET['mode'] ?? '24h');
        if (!in_array($mode, ['24h', 'semaine', 'mois', 'annee'], true)) $mode = '24h';
        $type = (string)($_GET['type'] ?? '');
        $g = groupes_historique($mode, $type);
        $top = (int)db()->query("SELECT COALESCE(MAX(id),0) FROM historique")->fetchColumn();
        repondre(['groupes' => $g, 'top' => $top, 'moi' => $moi['identifiant'], 'v' => md5(json_encode($g))]);

    case 'histo_items':
        $mode = (string)($_GET['mode'] ?? '24h');
        $items = items_groupe($mode, (string)($_GET['cle'] ?? ''), (string)($_GET['type'] ?? ''), isset($_GET['avant']) ? (int)$_GET['avant'] : null);
        repondre(['items' => $items]);

    case 'historique':
        $apres = isset($_GET['apres']) ? (int)$_GET['apres'] : null;
        $avant = isset($_GET['avant']) ? (int)$_GET['avant'] : null;
        $periode = (string)($_GET['periode'] ?? '24h');
        repondre(['items' => lire_historique($apres, $avant, isset(PERIODES[$periode]) ? $periode : '24h'), 'moi' => $moi['identifiant']]);

    case 'produit_supprimer':
        if (!$post) break;
        $st = db()->prepare('SELECT * FROM produits WHERE ref = ? AND actif = 0');
        $st->execute([(string)($_POST['ref'] ?? '')]);
        if ($p = $st->fetch()) {
            db()->prepare('DELETE FROM produits WHERE id = ?')->execute([$p['id']]);
            journaliser($moi['identifiant'], 'catalogue', 'supprimee', $p['ref'], "a supprimé définitivement « {$p['nom']} »");
            if ($p['img'] && str_starts_with($p['img'], 'img/produits/')) @unlink(__DIR__ . '/../' . $p['img']);
            repondre(['ok' => true] + catalogue_admin());
        }
        repondre(['err' => 'Retirez d\'abord la montre du catalogue avant de la supprimer.'] + catalogue_admin(), 400);
}
repondre(['err' => 'Action inconnue.'], 400);
