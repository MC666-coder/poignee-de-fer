<?php
// ============================================================
//  HISTORIQUE DES ACTIONS (lecture seule : rien ne peut être effacé)
//  type   : commande | catalogue | equipe
//  action : code court qui donne la couleur dans le fil (valide, expedition, terminee, annulee, ...)
// ============================================================

function journaliser(string $admin, string $type, string $action, ?string $cible, string $texte, ?array $details = null): void {
    db()->prepare('INSERT INTO historique (cree_le, admin, type, action, cible, texte, details) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([now(), mb_substr($admin, 0, 60), $type, $action, $cible ? mb_substr($cible, 0, 40) : null, mb_substr($texte, 0, 400), $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null]);
    $hid = (int)db()->lastInsertId();
    // Prévenir l'autre admin sur son téléphone (une panne d'envoi ne bloque jamais l'action)
    try { notifier_action($hid, $admin, $type, $action, $cible, $texte); } catch (Throwable $e) { error_log('Push : ' . $e->getMessage()); }
}

const PERIODES = ['24h' => 86400, 'semaine' => 7 * 86400, 'mois' => 30 * 86400, 'annee' => 365 * 86400];

// Lecture pour le fil : les plus récents d'abord, sur la période choisie (les connexions n'y figurent pas).
// $apres = nouveautés depuis un id, $avant = plus anciens qu'un id (bouton « Voir plus ancien »)
function lire_historique(?int $apres = null, ?int $avant = null, string $periode = '24h', int $limite = 60): array {
    $depuis = date('Y-m-d H:i:s', time() - (PERIODES[$periode] ?? PERIODES['24h']));
    $where = "action <> 'connexion'";
    $p = [];
    if ($apres !== null) { $where .= ' AND id > ?'; $p[] = $apres; }
    else {
        $where .= ' AND cree_le >= ?'; $p[] = $depuis;
        if ($avant !== null) { $where .= ' AND id < ?'; $p[] = $avant; }
    }
    $st = db()->prepare("SELECT * FROM historique WHERE $where ORDER BY id DESC LIMIT " . ($apres !== null ? 200 : (int)$limite));
    $st->execute($p);
    return array_map(fn($r) => [
        'id' => (int)$r['id'], 'quand' => $r['cree_le'], 'admin' => $r['admin'], 'type' => $r['type'],
        'action' => $r['action'], 'cible' => $r['cible'], 'texte' => $r['texte'],
    ], $st->fetchAll());
}

// ---------- Regroupement du fil par période ----------
const MOIS_FR = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const MOMENTS = [0 => ['la nuit', '0 h – 6 h'], 1 => ['le matin', '6 h – 12 h'], 2 => ["l'après-midi", '12 h – 18 h'], 3 => ['le soir', '18 h – minuit']];
const BILAN_ORDRE = [
    'valide' => ['validée', 'validées'], 'payee' => ['encaissée', 'encaissées'], 'traitement' => ['mise en traitement', 'mises en traitement'], 'expedition' => ['expédiée', 'expédiées'], 'terminee' => ['terminée', 'terminées'],
    'annulee' => ['annulée', 'annulées'], 'ajoutee' => ['montre ajoutée', 'montres ajoutées'], 'modifiee' => ['montre modifiée', 'montres modifiées'],
    'retiree' => ['montre retirée', 'montres retirées'], 'remise' => ['montre remise en ligne', 'montres remises en ligne'],
    'epuisee' => ['montre épuisée', 'montres épuisées'], 'stock' => ['stock mis à jour', 'stocks mis à jour'],
];

function filtre_type_sql(string $type): string {
    return in_array($type, ['commande', 'catalogue', 'equipe'], true) ? " AND type = '$type'" : '';
}

// Clé du groupe d'une date, selon la période
function cle_groupe(string $mode, int $t): string {
    return match ($mode) {
        'annee' => date('Y', $t),
        'mois' => date('Y-m', $t),
        'semaine' => date('o-\WW', $t),
        default => date('Y-m-d', $t) . '#' . intdiv((int)date('G', $t), 6),
    };
}

// Début et fin (exclue) d'un groupe à partir de sa clé
function bornes_groupe(string $mode, string $cle): ?array {
    if ($mode === 'annee' && preg_match('/^\d{4}$/', $cle)) return [strtotime("$cle-01-01"), strtotime(($cle + 1) . '-01-01')];
    if ($mode === 'mois' && preg_match('/^\d{4}-\d{2}$/', $cle)) { $d = strtotime("$cle-01"); return [$d, strtotime('+1 month', $d)]; }
    if ($mode === 'semaine' && preg_match('/^(\d{4})-W(\d{2})$/', $cle, $m)) { $d = strtotime("{$m[1]}W{$m[2]}"); return [$d, strtotime('+7 days', $d)]; }
    if ($mode === '24h' && preg_match('/^(\d{4}-\d{2}-\d{2})#([0-3])$/', $cle, $m)) {
        $d = strtotime($m[1]) + $m[2] * 6 * 3600;
        return [max($d, time() - 86400), min($d + 6 * 3600, time() + 60)];
    }
    return null;
}

function titre_groupe(string $mode, string $cle): array {
    [$debut, $fin] = bornes_groupe($mode, $cle);
    if ($mode === 'annee') return [$cle, ''];
    if ($mode === 'mois') return [ucfirst(MOIS_FR[(int)date('n', $debut) - 1]) . ' ' . date('Y', $debut), ''];
    if ($mode === 'semaine') {
        $dim = $fin - 86400;
        $j = fn($t) => (date('j', $t) === '1' ? '1er' : date('j', $t));
        $sous = date('n', $debut) === date('n', $dim)
            ? $j($debut) . ' – ' . $j($dim) . ' ' . MOIS_FR[(int)date('n', $dim) - 1]
            : $j($debut) . ' ' . MOIS_FR[(int)date('n', $debut) - 1] . ' – ' . $j($dim) . ' ' . MOIS_FR[(int)date('n', $dim) - 1];
        return ['Semaine ' . (int)date('W', $debut) . ' · ' . date('o', $debut), $sous];
    }
    // 24 h : ce soir, cet après-midi, hier soir…
    [$jour, $slot] = explode('#', $cle);
    $auj = $jour === date('Y-m-d');
    $noms = $auj ? ['Cette nuit', 'Ce matin', 'Cet après-midi', 'Ce soir'] : ['Hier, dans la nuit', 'Hier matin', 'Hier après-midi', 'Hier soir'];
    $sous = MOMENTS[(int)$slot][1];
    if ($auj && (int)$slot === intdiv((int)date('G'), 6)) $sous = explode(' – ', $sous)[0] . ' – maintenant';
    return [$noms[(int)$slot], $sous];
}

// Les groupes (titre, nombre d'actions, mini bilan) pour une période et un filtre
function groupes_historique(string $mode, string $type = ''): array {
    $where = "action <> 'connexion'" . filtre_type_sql($type);
    if ($mode === '24h') $where .= " AND cree_le >= '" . date('Y-m-d H:i:s', time() - 86400) . "'";
    $g = [];
    foreach (db()->query("SELECT cree_le, action FROM historique WHERE $where ORDER BY id DESC") as $r) {
        $cle = cle_groupe($mode, strtotime($r['cree_le']));
        $g[$cle] ??= ['n' => 0, 'b' => []];
        $g[$cle]['n']++;
        $g[$cle]['b'][$r['action']] = ($g[$cle]['b'][$r['action']] ?? 0) + 1;
    }
    $out = [];
    foreach ($g as $cle => $v) {
        [$titre, $sous] = titre_groupe($mode, (string)$cle);
        $bilan = [];
        foreach (BILAN_ORDRE as $act => [$un, $plusieurs]) {
            $n = $v['b'][$act] ?? 0;
            if ($n) $bilan[] = $n . ' ' . ($n > 1 ? $plusieurs : $un);
        }
        $out[] = ['cle' => (string)$cle, 'titre' => $titre, 'sous' => $sous, 'n' => $v['n'], 'bilan' => $bilan];
    }
    return $out;
}

// Les actions d'un groupe, 50 par 50
function items_groupe(string $mode, string $cle, string $type = '', ?int $avant = null): array {
    $b = bornes_groupe($mode, $cle);
    if (!$b) return [];
    $where = "action <> 'connexion' AND cree_le >= ? AND cree_le < ?" . filtre_type_sql($type);
    $p = [date('Y-m-d H:i:s', $b[0]), date('Y-m-d H:i:s', $b[1])];
    if ($avant) { $where .= ' AND id < ?'; $p[] = $avant; }
    $st = db()->prepare("SELECT * FROM historique WHERE $where ORDER BY id DESC LIMIT 50");
    $st->execute($p);
    return array_map(fn($r) => [
        'id' => (int)$r['id'], 'quand' => $r['cree_le'], 'admin' => $r['admin'], 'type' => $r['type'],
        'action' => $r['action'], 'cible' => $r['cible'], 'texte' => $r['texte'],
    ], $st->fetchAll());
}

// Comparaison avant / après d'une montre modifiée, en mots simples
function difference_produit(array $avant, array $apres): array {
    $ch = [];
    if ($avant['nom'] !== $apres['nom']) $ch[] = "nom « {$avant['nom']} » → « {$apres['nom']} »";
    if ((int)$avant['prix'] !== (int)$apres['prix']) $ch[] = 'prix ' . number_format((int)$avant['prix'], 0, ',', ' ') . ' → ' . fcfa((int)$apres['prix']);
    if ($avant['cat'] !== $apres['cat']) $ch[] = 'catégorie ' . (CATEGORIES[$avant['cat']] ?? $avant['cat']) . ' → ' . (CATEGORIES[$apres['cat']] ?? $apres['cat']);
    if ((string)$avant['description'] !== (string)$apres['description']) $ch[] = 'description changée';
    if ((string)$avant['badge'] !== (string)$apres['badge']) $ch[] = $apres['badge'] ? "étiquette « {$apres['badge']} »" : 'étiquette retirée';
    if ((string)$avant['img'] !== (string)$apres['img']) $ch[] = $apres['img'] ? 'nouvelle photo' : 'photo retirée';
    return $ch;
}
