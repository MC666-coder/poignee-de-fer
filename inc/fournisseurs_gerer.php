<?php
// ============================================================
//  GÉRER LES FOURNISSEURS (admin, page Fournisseurs → « Mes fournisseurs ») : modifier ou supprimer.
//  Aucune montre n'est effacée : elles changent de fournisseur, ou sont retirées du site et restent dans l'admin.
// ============================================================
require_once __DIR__ . '/veille.php';
require_once __DIR__ . '/sauvegarde.php';

const FOURN_CONFIRMER = 10;   // au-delà de 10 montres en ligne, il faut écrire le nom du fournisseur pour le supprimer

// « www.exemple.fr/montres » -> [« https://www.exemple.fr », null] ; [null, message] si l'adresse ne va pas
function fourn_site_valide(string $brut): array {
    $u = trim($brut);
    if ($u === '') return [null, null];
    if (!preg_match('#^https?://#i', $u)) $u = 'https://' . $u;
    $h = strtolower((string)parse_url($u, PHP_URL_HOST));
    if (mb_strlen($h) > 190 || !preg_match('/^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/', $h)) return [null, "L'adresse du site n'est pas valide (exemple : https://ocarat.com)."];
    return ['https://' . $h, null];
}

// Le même texte, sans tenir compte des majuscules, des espaces autour ni de la forme de l'apostrophe
function fourn_meme_nom(string $a, string $b): bool {
    $p = fn($t) => mb_strtolower(trim(str_replace(['’', '‘', '`'], "'", $t)));
    return $p($a) === $p($b);
}

// Ce que le script de nuit retient sous le nom du fournisseur (rythme, refus de la nuit) suit le nouveau nom. $apres = null : oublié.
function fourn_suivre_nom(string $avant, ?string $apres): void {
    $r = json_decode(reglage('veille_rythme') ?? '', true) ?: [];
    $ka = mb_strtolower($avant);
    if (isset($r[$ka])) {
        $v = $r[$ka]; unset($r[$ka]);
        if ($apres !== null) $r[mb_strtolower($apres)] = $v;
        reglage('veille_rythme', json_encode($r));
    }
    $n = json_decode(reglage('veille_nuit') ?? '', true) ?: [];
    $change = false;
    if (isset($n['derniere'][$avant])) {
        if ($apres !== null) $n['derniere'][$apres] = $n['derniere'][$avant];
        unset($n['derniere'][$avant]); $change = true;
    }
    if (in_array($avant, $n['bloques'] ?? [], true)) {
        $n['bloques'] = array_values(array_filter(array_map(fn($x) => $x === $avant ? $apres : $x, $n['bloques']), fn($x) => $x !== null));
        $change = true;
    }
    if ($change) reglage('veille_nuit', json_encode($n));
}

// Montres en ligne par fournisseur qui sont dans une commande pas encore terminée : [numéro du fournisseur => nombre de commandes]
function fourn_commandes_en_cours(): array {
    $de = db()->query('SELECT ref, fournisseur_id FROM produits WHERE fournisseur_id IS NOT NULL')->fetchAll(PDO::FETCH_KEY_PAIR);
    $o = [];
    foreach (db()->query("SELECT ref, montres FROM commandes WHERE etat NOT IN ('terminee', 'annulee')") as $c) {
        $refs = array_filter(explode(',', (string)$c['montres'])) ?: [$c['ref']];
        foreach (array_unique(array_filter(array_map(fn($r) => $de[$r] ?? null, $refs))) as $f) $o[(int)$f] = ($o[(int)$f] ?? 0) + 1;
    }
    return $o;
}

// Change le nom, la couleur ou le site. Renvoie la phrase à afficher ; RuntimeException si quelque chose ne va pas.
function fourn_modifier(int $id, string $nom, string $couleur, string $siteBrut, string $admin): string {
    $f = fournisseur($id) ?? throw new RuntimeException("Ce fournisseur n'existe plus. Rechargez la page.");
    $nom = trim(preg_replace('/\s+/u', ' ', $nom) ?? '');
    $couleur = strtoupper(trim($couleur));
    if (strtoupper($f['couleur']) === $couleur && $f['nom'] === $nom) $err = [];
    else {
        $err = verifier_nouveau_fournisseur($nom, $couleur, $id);
        // couleur gardée : elle a déjà été acceptée, on ne la rejuge pas
        if (strtoupper($f['couleur']) === $couleur) $err = array_filter($err, fn($e) => !str_starts_with($e, 'Cette couleur'));
    }
    [$site, $e] = fourn_site_valide($siteBrut);
    if ($e) $err[] = $e;
    $ancienSite = domaine_de((string)$f['site']);
    if (!$e && $site === null && $ancienSite !== '') $err[] = "Laissez l'adresse du site : elle sert à vérifier les liens des montres.";
    if ($site !== null && domaine_de($site) !== $ancienSite) {
        $d = domaine_de($site);
        foreach (fournisseurs() as $x) if ($x['id'] !== $id && domaine_de((string)$x['site']) === $d) $err[] = "Le site $d est déjà celui de « {$x['nom']} ».";
        $st = db()->prepare('SELECT v.lien FROM produits p JOIN veille_montres v ON v.produit_ref = p.ref' . VEILLE_BIN . " WHERE p.fournisseur_id = ? AND p.actif = 1 AND v.lien IS NOT NULL AND v.lien <> ''");
        $st->execute([$id]);
        $n = count(array_filter($st->fetchAll(PDO::FETCH_COLUMN), fn($l) => domaine_de($l) !== $d && !str_ends_with(domaine_de($l), '.' . $d)));
        if ($n) $err[] = "$n montre" . ($n > 1 ? 's ont' : ' a') . " un lien vers $ancienSite : changez d'abord ces liens (onglet Liens), puis l'adresse du site.";
    } elseif ($site !== null) $site = $f['site'];   // même site : on garde l'adresse telle qu'elle est notée
    if ($err) throw new RuntimeException(implode(' ', $err));

    $diff = [];
    if ($nom !== $f['nom']) $diff[] = "nom → « $nom »";
    if ($couleur !== strtoupper($f['couleur'])) $diff[] = 'couleur';
    if ($site !== ($f['site'] ?: null)) $diff[] = 'site → ' . domaine_de((string)$site);
    if (!$diff) return 'Rien à changer pour « ' . $f['nom'] . ' ».';
    try { db()->prepare('UPDATE fournisseurs SET nom = ?, couleur = ?, site = ? WHERE id = ?')->execute([$nom, $couleur, $site, $id]); }
    catch (PDOException) { throw new RuntimeException('Ce nom ou cette couleur est déjà utilisé par un autre fournisseur.'); }
    if ($nom !== $f['nom']) fourn_suivre_nom($f['nom'], $nom);
    journaliser($admin, 'catalogue', 'fournisseur', '', "a modifié le fournisseur « {$f['nom']} » : " . implode(', ', $diff));
    return "Fournisseur « $nom » enregistré.";
}

// Supprime un fournisseur. $choix : « deplacer » (vers $vers) ou « retirer », obligatoire s'il a des montres en ligne.
// $attendu = nombre de montres affiché dans la fenêtre : s'il a changé entre-temps, on ne supprime rien.
function fourn_supprimer(int $id, string $choix, int $vers, string $confirme, int $attendu, string $admin): string {
    $f = fournisseur($id) ?? throw new RuntimeException("Ce fournisseur n'existe plus. Rechargez la page.");
    if ((int)db()->query('SELECT COUNT(*) FROM fournisseurs')->fetchColumn() < 2) throw new RuntimeException('Gardez au moins un fournisseur : ajoutez le nouveau avant de supprimer celui-ci.');
    $st = db()->prepare('SELECT ref FROM produits WHERE fournisseur_id = ? AND actif = 1');
    $st->execute([$id]);
    $refs = $st->fetchAll(PDO::FETCH_COLUMN);
    $n = count($refs);
    if ($n !== $attendu) throw new RuntimeException("Le nombre de montres de « {$f['nom']} » vient de changer ($n maintenant). Rien n'a été supprimé : vérifiez et recommencez.");
    $cible = null;
    if ($n) {
        if (!in_array($choix, ['deplacer', 'retirer'], true)) throw new RuntimeException("Choisissez quoi faire des montres de « {$f['nom']} ».");
        if ($choix === 'deplacer' && ($vers === $id || !($cible = fournisseur($vers)))) throw new RuntimeException('Choisissez le fournisseur qui reçoit les montres.');
        if ($n > FOURN_CONFIRMER && !fourn_meme_nom($confirme, $f['nom'])) throw new RuntimeException("Pour confirmer, écrivez exactement le nom du fournisseur : {$f['nom']}. Rien n'a été supprimé.");
        if (DB_DRIVER === 'mysql' && !sauvegarde_creer()) throw new RuntimeException("La sauvegarde faite avant la suppression a échoué. Rien n'a été supprimé.");
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($cible) {
            // les liens et les relevés de l'ancien fournisseur ne valent plus rien : la montre passe dans « Liens manquants »
            $vide = $pdo->prepare('UPDATE veille_montres SET lien = NULL, verifie_le = NULL, etat = NULL, detail = NULL, http = NULL, prix_fourn = NULL, dispo_fourn = NULL,
                prix_ignore = NULL, dispo_ignore = NULL, introuvable_nuits = 0, modifie_le = ? WHERE produit_ref = ?');
            $met = $pdo->prepare('UPDATE produits SET fournisseur_id = ? WHERE ref = ? AND fournisseur_id = ?');
            foreach ($refs as $r) { $met->execute([$cible['id'], $r, $id]); $vide->execute([now(), $r]); }
        } elseif ($n) $pdo->prepare('UPDATE produits SET actif = 0 WHERE fournisseur_id = ?')->execute([$id]);
        $pdo->prepare('UPDATE produits SET fournisseur_id = NULL WHERE fournisseur_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM fournisseurs WHERE id = ?')->execute([$id]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('Suppression fournisseur : ' . $e->getMessage());
        throw new RuntimeException("La suppression n'a pas marché. Rien n'a été changé.");
    }
    fourn_suivre_nom($f['nom'], null);
    $s = $n > 1 ? 's' : '';
    $suite = !$n ? '' : ($cible ? " ($n montre$s envoyée$s chez « {$cible['nom']} »)" : " ($n montre$s retirée$s du site)");
    journaliser($admin, 'catalogue', 'fournisseur', '', "a supprimé le fournisseur « {$f['nom']} »$suite");
    return "Fournisseur « {$f['nom']} » supprimé$suite." . ($cible ? ' Collez maintenant ' . ($n > 1 ? 'leurs nouveaux liens' : 'son nouveau lien') . ' dans l\'onglet Liens → Toutes.' : '') . ($n ? ' Une sauvegarde a été faite juste avant.' : '');
}
