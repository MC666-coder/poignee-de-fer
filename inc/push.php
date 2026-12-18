<?php
// ============================================================
//  NOTIFICATIONS PUSH (Web Push) — gratuit, sans service externe payant.
//  Le téléphone reçoit la notification par le service de son navigateur (Google, Apple, Mozilla).
//  Chiffrement de bout en bout (RFC 8291) + signature VAPID (RFC 8292), en PHP pur avec OpenSSL.
// ============================================================

function b64u(string $d): string { return rtrim(strtr(base64_encode($d), '+/', '-_'), '='); }
function b64u_dec(string $d): string { return (string)base64_decode(strtr($d, '-_', '+/') . str_repeat('=', (4 - strlen($d) % 4) % 4)); }

function reglage(string $cle, ?string $valeur = null): ?string {
    if ($valeur !== null) {
        db()->prepare('DELETE FROM reglages WHERE cle = ?')->execute([$cle]);
        db()->prepare('INSERT INTO reglages (cle, valeur) VALUES (?, ?)')->execute([$cle, $valeur]);
        return $valeur;
    }
    $st = db()->prepare('SELECT valeur FROM reglages WHERE cle = ?');
    $st->execute([$cle]);
    $v = $st->fetchColumn();
    return $v === false ? null : $v;
}

// Sous Windows/WAMP, OpenSSL a parfois besoin qu'on lui indique son fichier openssl.cnf
function openssl_cnf(): array {
    $dir = dirname(PHP_BINARY);
    $l = [getenv('OPENSSL_CONF') ?: '', "$dir/extras/ssl/openssl.cnf", "$dir/extras/openssl/openssl.cnf"];
    foreach (glob('C:/wamp64/bin/apache/apache*/conf/openssl.cnf') ?: [] as $f) $l[] = $f;
    return array_values(array_filter($l, fn($f) => $f && is_file($f)));
}
function cle_ec_nouvelle() {
    $opt = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC];
    if ($k = @openssl_pkey_new($opt)) return $k;
    foreach (openssl_cnf() as $cnf) if ($k = @openssl_pkey_new($opt + ['config' => $cnf])) return $k;
    return false;
}
function cle_ec_export($k): ?string {
    if (@openssl_pkey_export($k, $pem)) return $pem;
    foreach (openssl_cnf() as $cnf) if (@openssl_pkey_export($k, $pem, null, ['config' => $cnf])) return $pem;
    return null;
}
function ec_brut(array $details): string {           // point public non compressé : 0x04 || X || Y
    return "\x04" . str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);
}
function ec_pem_depuis_brut(string $brut): string {  // clé publique P-256 brute -> PEM
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $brut;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

// Clés VAPID du site, créées une seule fois et gardées en base
function vapid_cles(): ?array {
    $pem = reglage('vapid_prive');
    $pub = reglage('vapid_public');
    if ($pem && $pub) return ['pem' => $pem, 'pub' => $pub];
    $k = cle_ec_nouvelle();
    if (!$k || !($pem = cle_ec_export($k))) return null;
    $pub = b64u(ec_brut(openssl_pkey_get_details($k)));
    reglage('vapid_prive', $pem);
    reglage('vapid_public', $pub);
    return ['pem' => $pem, 'pub' => $pub];
}

// Signature DER (OpenSSL) -> signature brute r||s de 64 octets (JWT ES256)
function der_vers_brut(string $der): string {
    $p = 2; $out = '';
    for ($i = 0; $i < 2; $i++) {
        $len = ord($der[$p + 1]);
        $v = ltrim(substr($der, $p + 2, $len), "\0");
        $out .= str_pad($v, 32, "\0", STR_PAD_LEFT);
        $p += 2 + $len;
    }
    return $out;
}

function vapid_entete(string $endpoint, array $cles): string {
    $u = parse_url($endpoint);
    $aud = $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
    $jwt = b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])) . '.' . b64u(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => 'mailto:' . EMAIL_BOUTIQUE]));
    openssl_sign($jwt, $sig, $cles['pem'], OPENSSL_ALGO_SHA256);
    return 'vapid t=' . $jwt . '.' . b64u(der_vers_brut($sig)) . ', k=' . $cles['pub'];
}

// Chiffrement du message pour un appareil précis (RFC 8291, aes128gcm)
function chiffrer_push(string $message, string $p256dh, string $auth): ?string {
    $ua_pub = b64u_dec($p256dh);
    $secret = b64u_dec($auth);
    if (strlen($ua_pub) !== 65 || strlen($secret) < 16) return null;
    $as = cle_ec_nouvelle();
    if (!$as) return null;
    $as_pub = ec_brut(openssl_pkey_get_details($as));
    $partage = openssl_pkey_derive(openssl_pkey_get_public(ec_pem_depuis_brut($ua_pub)), $as, 32);
    if ($partage === false) return null;
    $ikm = hash_hkdf('sha256', $partage, 32, "WebPush: info\0" . $ua_pub . $as_pub, $secret);
    $sel = random_bytes(16);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $sel);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $sel);
    $chiffre = openssl_encrypt($message . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
    return $sel . pack('N', 4096) . chr(65) . $as_pub . $chiffre . $tag;
}

// Envoi à un appareil. Renvoie le code HTTP (201 = reçu par le service). 404/410 = appareil désinscrit.
function envoyer_push(array $ab, array $donnees, string $urgence = 'normal'): int {
    if (!function_exists('curl_init')) return 0;
    $cles = vapid_cles();
    $corps = $cles ? chiffrer_push(json_encode($donnees, JSON_UNESCAPED_UNICODE), $ab['p256dh'], $ab['auth']) : null;
    if (!$corps) return 0;
    $ch = curl_init($ab['endpoint']);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => $corps, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5,
        CURLOPT_HTTPHEADER => ['Authorization: ' . vapid_entete($ab['endpoint'], $cles), 'Content-Encoding: aes128gcm',
            'Content-Type: application/octet-stream', 'TTL: 86400', 'Urgency: ' . $urgence],
    ]);
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if (in_array($code, [404, 410], true)) db()->prepare('DELETE FROM abonnements_push WHERE id = ?')->execute([$ab['id']]);
    return $code;
}

function heures_calmes(): bool { $h = (int)date('G'); return $h >= 23 || $h < 7; }

// Envoie une notification aux appareils choisis. $categorie : commandes | catalogue | fournisseurs | securite
function notifier(array $abonnes, string $categorie, array $notif): void {
    foreach ($abonnes as $ab) {
        if ($categorie === 'commandes' && !$ab['pref_commandes']) continue;
        if ($categorie === 'catalogue' && !$ab['pref_catalogue']) continue;
        if ($categorie === 'fournisseurs' && empty($ab['pref_fournisseurs'])) continue;
        $n = $notif;
        // heures calmes : la notification arrive sans son ni vibration (la sécurité, elle, sonne toujours)
        if ($categorie !== 'securite' && $ab['calme'] && heures_calmes()) $n['silent'] = true;
        envoyer_push($ab, $n, $categorie === 'securite' ? 'high' : 'normal');
    }
}

function abonnes_sauf(string $identifiant): array {
    $st = db()->prepare('SELECT p.* FROM abonnements_push p JOIN admins a ON a.id = p.admin_id WHERE a.identifiant <> ?');
    $st->execute([$identifiant]);
    return $st->fetchAll();
}
function abonnes_de(string $identifiant): array {
    $st = db()->prepare('SELECT p.* FROM abonnements_push p JOIN admins a ON a.id = p.admin_id WHERE a.identifiant = ?');
    $st->execute([$identifiant]);
    return $st->fetchAll();
}

// Appelé après chaque action enregistrée dans l'historique : prévient l'autre admin
function notifier_action(int $hid, string $admin, string $type, string $action, ?string $cible, string $texte): void {
    if (!vapid_cles()) return;
    $abonnes = abonnes_sauf($admin);
    if (!$abonnes) return;

    // Sécurité : toujours envoyée
    if ($type === 'equipe') {
        $titres = ['export' => "$admin a exporté la liste des clients", 'mdp' => "$admin a changé son mot de passe", 'config' => "$admin a modifié les accès admin"];
        $corps = match ($action) {
            'export' => (preg_match('/\((\d+) clients\)/u', $texte, $m) ? $m[1] . ' clients' : 'Liste des clients') . ' · fichier Excel · ' . date('H:i'),
            'mdp' => 'Avec le lien reçu par e-mail · ' . date('H:i'),
            default => ucfirst(preg_replace('/^a \S+ /u', '', $texte)) . ' · ' . date('H:i'),
        };
        notifier($abonnes, 'securite', ['title' => $titres[$action] ?? "$admin : action de sécurité", 'body' => $corps,
            'tag' => 'pf-secu-' . $hid, 'url' => 'index.php?fil=' . $hid]);
        return;
    }

    // Rafale : les actions de la même personne espacées de moins de 3 minutes sont regroupées en une seule notification
    $st = db()->prepare("SELECT id, cree_le, type, action, cible FROM historique WHERE admin = ? AND type IN ('commande','catalogue') ORDER BY id DESC LIMIT 30");
    $st->execute([$admin]);
    $rafale = []; $prec = null;
    foreach ($st->fetchAll() as $r) {
        $t = strtotime($r['cree_le']);
        if ($prec !== null && $prec - $t > 180) break;
        $rafale[] = $r; $prec = $t;
    }
    $tag = 'pf-' . $admin . '-' . (end($rafale)['id'] ?? $hid);
    $categorie = $type === 'commande' ? 'commandes' : 'catalogue';

    if (count($rafale) >= 2) {
        $compte = [];
        foreach ($rafale as $r) $compte[$r['action']] = ($compte[$r['action']] ?? 0) + 1;
        $bilan = [];
        foreach (BILAN_ORDRE as $act => [$un, $plusieurs]) if (!empty($compte[$act])) $bilan[] = $compte[$act] . ' ' . ($compte[$act] > 1 ? $plusieurs : $un);
        $cibles = array_values(array_unique(array_filter(array_map(fn($r) => $r['cible'], $rafale))));
        $cmd = array_values(array_filter($cibles, fn($c) => str_starts_with($c, 'CMD-')));
        $url = $cmd ? 'index.php?voir=' . implode(',', array_slice($cmd, 0, 20)) : 'catalogue.php?voir=' . implode(',', array_slice($cibles, 0, 20));
        // toutes les catégories touchées doivent être acceptées par l'appareil
        notifier($abonnes, $categorie, ['title' => "$admin a fait " . count($rafale) . ' actions', 'body' => implode(' · ', $bilan),
            'tag' => $tag, 'renotify' => true, 'url' => $url]);
        return;
    }

    $verbes = ['valide' => 'a validé une commande', 'payee' => 'a encaissé une commande', 'traitement' => 'a lancé le traitement d\'une commande', 'expedition' => 'a expédié une commande', 'terminee' => 'a terminé une commande',
        'annulee' => 'a annulé une commande', 'restauree' => 'a restauré une commande', 'retour' => 'a remis une commande à l\'étape d\'avant',
        'ajoutee' => 'a ajouté une montre', 'modifiee' => 'a modifié une montre', 'retiree' => 'a retiré une montre',
        'remise' => 'a remis une montre en ligne', 'supprimee' => 'a supprimé une montre'];
    $titre = "$admin " . ($verbes[$action] ?? 'a fait une action');

    if ($type === 'commande') {
        // pas de nom de client sur l'écran verrouillé : n° de commande, montre, prix
        $c = db()->prepare('SELECT numero, produit, prix FROM commandes WHERE numero = ?');
        $c->execute([$cible]);
        $o = $c->fetch();
        $corps = $o ? "{$o['numero']} · {$o['produit']} · " . fcfa((int)$o['prix']) : (string)$cible;
        $url = 'index.php?voir=' . rawurlencode((string)$cible);
    } else {
        preg_match('/« (.+?) »/u', $texte, $m);
        $nom = $m[1] ?? (string)$cible;
        $corps = match ($action) {
            'ajoutee' => preg_match('/\((.+)\)$/u', $texte, $x) ? "« $nom » · {$x[1]}" : "« $nom »",
            'modifiee' => '« ' . $nom . ' » : ' . (explode(' : ', $texte, 2)[1] ?? ''),
            'retiree' => "« $nom » n'est plus visible sur le site",
            'remise' => "« $nom » est de nouveau en ligne",
            'supprimee' => "« $nom » a été supprimée",
            default => $texte,
        };
        $url = $action === 'supprimee' ? 'index.php?fil=' . $hid : 'catalogue.php?voir=' . rawurlencode((string)$cible);
    }
    notifier($abonnes, $categorie, ['title' => $titre, 'body' => $corps, 'tag' => $tag, 'url' => $url]);
}
