<?php
// ============================================================
//  MESSAGES REÇUS SUR LE +241 (webhook de Meta)
//  · « MOT DE PASSE » : si le numéro qui écrit a un compte, on lui répond avec un lien sécurisé (30 min).
//    WhatsApp garantit le numéro de l'expéditeur : c'est la preuve que le client est bien le titulaire du compte.
//  · Tout autre message : réponse automatique « écrivez-nous au +33 » (au plus une fois par 24 h et par numéro).
//  Le client écrit le premier : nos réponses sont des messages libres, gratuits, sans modèle à faire valider.
// ============================================================

require_once __DIR__ . '/sms.php';      // url_site() : adresse du site pour le lien

// Message à envoyer au +241 (majuscules, minuscules et accents indifférents)
const WA_MOT_CLE_MDP = 'Changer mot de passe';

// Le webhook est-il configuré (clé secrète Meta renseignée) ?
function wa_entrant_pret(): bool { return WA_APP_SECRET !== '' && WA_CLOUD_TOKEN !== '' && WA_CLOUD_PHONE_ID !== ''; }

// La requête vient-elle vraiment de Meta ? (signature HMAC de tout le contenu avec la clé secrète de l'appli)
function wa_signature_ok(string $corps, string $entete, string $secret = WA_APP_SECRET): bool {
    if ($secret === '' || !str_starts_with($entete, 'sha256=')) return false;
    return hash_equals('sha256=' . hash_hmac('sha256', $corps, $secret), $entete);
}

// « Changer mot de passe », « CHANGER MOT DE PASSE », « changer mon mot de passe », « Changer le mot-de-passe »… -> vrai
// Il faut « changer » ET « mot de passe » : un simple « mot de passe » dans une phrase ne suffit pas.
function wa_demande_mdp(string $texte): bool {
    $t = strtr(mb_strtolower($texte, 'UTF-8'), ['à'=>'a','â'=>'a','ä'=>'a','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e','î'=>'i','ï'=>'i','ô'=>'o','ö'=>'o','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c']);
    $t = trim(preg_replace('/[^a-z0-9]+/', ' ', $t));
    return (bool)preg_match('/\bchanger\b( (mon|le|de|mes))? mot de passe\b/', $t);
}

// Message libre (le client nous a écrit il y a moins de 24 h : autorisé et gratuit)
function wa_envoyer_texte(string $tel, string $texte): bool {
    [, , $err] = wa_graph('POST', rawurlencode(WA_CLOUD_PHONE_ID) . '/messages', [
        'messaging_product' => 'whatsapp', 'to' => preg_replace('/\D+/', '', $tel), 'type' => 'text',
        'text' => ['body' => $texte, 'preview_url' => false],
    ]);
    if ($err) error_log('WhatsApp (réponse automatique) : ' . $err);
    return !$err;
}

// Traite un message reçu. Renvoie ce qui a été fait (pour l'historique et les tests).
// $envoyer : false pendant les tests (on prépare la réponse sans l'envoyer)
function wa_traiter_message(string $de, string $texte, string $idMessage, bool $envoyer = true): array {
    $de = preg_replace('/\D+/', '', $de);
    if ($de === '' || $idMessage === '') return ['quoi' => 'ignore'];
    // Meta renvoie parfois le même message : on ne le traite qu'une fois
    if (trop_de_tentatives('wa-msg:' . $idMessage, 1, 7 * 86400)) return ['quoi' => 'doublon'];
    noter_tentative('wa-msg:' . $idMessage);
    $boutique = tel_lisible(WHATSAPP);

    if (wa_demande_mdp($texte)) {
        if (trop_de_tentatives('wa-mdp:' . $de, 3, 3600)) return ['quoi' => 'trop'];     // 3 liens par heure et par numéro
        noter_tentative('wa-mdp:' . $de);
        $st = db()->prepare('SELECT id, nom, telephone FROM clients WHERE telephone IN (?, ?)');
        $st->execute(variantes_tel($de));
        $c = $st->fetch();
        if (!$c) {
            // Numéro sans compte : on explique les cas possibles, poliment
            $rep = "Bonjour !\n\nNous n'avons trouvé aucun compte " . BOUTIQUE . " associé à ce numéro WhatsApp.\n\n"
                 . "• Vous avez créé votre compte avec un autre numéro ? Envoyez « " . WA_MOT_CLE_MDP . " » depuis ce numéro-là.\n"
                 . (url_site() ? "• Pas encore de compte ? Créez-le en quelques secondes : " . url_site() . "/inscription.php\n" : '')
                 . "• Besoin d'aide ? Écrivez-nous au $boutique : https://wa.me/" . WHATSAPP . "\n\n"
                 . "L'équipe " . BOUTIQUE;
            $r = ['quoi' => 'mdp_inconnu', 'reponse' => $rep];
        } elseif (!url_site()) {
            // Le client existe mais l'adresse du site n'est pas réglée (SITE_URL vide) : on ne peut pas fabriquer le lien
            error_log('WhatsApp entrant : SITE_URL est vide dans inc/secrets.php, impossible d\'envoyer le lien « mot de passe oublié ».');
            $rep = "Bonjour ! Le changement de mot de passe est momentanément indisponible. Écrivez-nous au $boutique : https://wa.me/" . WHATSAPP
                 . " et nous vous aidons tout de suite.\n\nL'équipe " . BOUTIQUE;
            $r = ['quoi' => 'mdp_indisponible', 'reponse' => $rep];
        } else {
            $jeton = bin2hex(random_bytes(32));
            db()->prepare('UPDATE reinitialisations SET utilise = 1 WHERE client_id = ?')->execute([$c['id']]);
            db()->prepare('INSERT INTO reinitialisations (client_id, jeton, expire_le, cree_le) VALUES (?, ?, ?, ?)')
                ->execute([$c['id'], hash('sha256', $jeton), date('Y-m-d H:i:s', time() + 1800), now()]);
            $prenom = explode(' ', trim($c['nom']))[0];
            $rep = "Bonjour $prenom, voici votre lien pour choisir un nouveau mot de passe " . BOUTIQUE . " (valable 30 minutes) :\n"
                 . url_site() . "/reinitialiser.php?t=$jeton\n\nSi vous n'avez rien demandé, ignorez simplement ce message.";
            journaliser('site', 'equipe', 'lien_mdp', null, 'a envoyé automatiquement un lien « mot de passe oublié » à ' . tel_lisible($c['telephone']) . ' (demande reçue sur WhatsApp)');
            $r = ['quoi' => 'mdp_lien', 'reponse' => $rep, 'client' => (int)$c['id']];
        }
    } else {
        // Réponse « écrivez-nous au +33 » une seule fois par 24 h et par numéro (évite les échanges en boucle)
        if (trop_de_tentatives('wa-renvoi:' . $de, 1, 86400)) return ['quoi' => 'deja_renvoye'];
        noter_tentative('wa-renvoi:' . $de);
        $rep = "Bonjour ! Ce numéro envoie uniquement le suivi automatique de vos commandes " . BOUTIQUE . ".\n\n"
             . "Pour nous poser une question, écrivez-nous au $boutique : https://wa.me/" . WHATSAPP . "\n\n"
             . "Mot de passe oublié ? Envoyez « " . WA_MOT_CLE_MDP . " » ici.";
        $r = ['quoi' => 'renvoi', 'reponse' => $rep];
    }
    $r['envoye'] = $envoyer ? wa_envoyer_texte($de, $r['reponse']) : false;
    return $r;
}

// Lien wa.me vers le +241 avec « MOT DE PASSE » déjà écrit (bouton du site)
function wa_lien_mdp(): string { return 'https://wa.me/' . WA_NUMERO_AUTO . '?text=' . rawurlencode(WA_MOT_CLE_MDP); }

// ---------- États de livraison renvoyés par Meta (envoyé, livré, lu, échec) ----------
// On garde les 30 derniers messages envoyés, pour voir dans admin > WhatsApp pourquoi un message n'arrive pas.
const WA_ETATS_LIVRAISON = ['sent' => 'Envoyé', 'delivered' => 'Livré', 'read' => 'Lu', 'failed' => 'Échec'];
function wa_noter_statut(array $s): void {
    $id = (string)($s['id'] ?? '');
    $etat = (string)($s['status'] ?? '');
    if ($id === '' || !isset(WA_ETATS_LIVRAISON[$etat])) return;
    $liste = json_decode((string)reglage('wa_livraisons'), true) ?: [];
    $ancien = $liste[$id] ?? null;
    // un accusé arrivé en retard (« envoyé » après « lu ») ne fait pas reculer l'état
    $ordre = ['sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 4];
    if ($ancien && $ordre[$ancien['etat']] > $ordre[$etat]) return;
    $err = $s['errors'][0] ?? null;
    unset($liste[$id]);
    $liste[$id] = [
        'etat' => $etat,
        'a' => preg_replace('/\D+/', '', (string)($s['recipient_id'] ?? '')),
        't' => (int)($s['timestamp'] ?? time()),
        'erreur' => $err ? trim(($err['code'] ?? '') . ' · ' . ($err['title'] ?? '') . (isset($err['error_data']['details']) ? ' — ' . $err['error_data']['details'] : ''), ' ·') : null,
    ];
    if (count($liste) > 30) $liste = array_slice($liste, -30, null, true);
    reglage('wa_livraisons', json_encode($liste, JSON_UNESCAPED_UNICODE));
}
// Explication en clair des codes d'échec les plus courants
function wa_explication_echec(?string $erreur): string {
    $code = (int)$erreur;
    return [
        131042 => 'Problème de paiement chez Meta : ajoutez ou vérifiez la carte bancaire (WhatsApp Manager → Paramètres de paiement).',
        131026 => "Message impossible à livrer : ce numéro n'a pas WhatsApp, ou n'a pas accepté les nouvelles conditions de WhatsApp.",
        131047 => 'Plus de 24 h sans message du client : seul un modèle validé peut être envoyé.',
        131049 => 'Meta a choisi de ne pas livrer ce message (limite de messages marketing pour ce client). Réessayez plus tard.',
        131050 => "Le client a bloqué les messages marketing de l'entreprise.",
        131056 => 'Trop de messages envoyés au même numéro en peu de temps.',
        130472 => "Numéro du client intégré à une expérience de Meta : message non livré. Rien à faire de notre côté.",
        131031 => 'Compte WhatsApp Business bloqué ou restreint : voir WhatsApp Manager.',
        132001 => "Modèle introuvable ou pas encore actif dans cette langue.",
        368    => 'Compte temporairement bloqué par Meta pour non-respect des règles.',
    ][$code] ?? '';
}
