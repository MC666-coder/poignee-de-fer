<?php
// ============================================================
//  SURVEILLANCE DES FOURNISSEURS (admin seulement)
//  Chaque montre a son lien chez son fournisseur, rangé dans la table veille_montres.
//  Ces liens ne sont jamais envoyés au site public ni au Catalogue de l'admin.
// ============================================================
require_once __DIR__ . '/fournisseurs.php';

// « https://www.watchclick.com/… » -> « watchclick.com »
function domaine_de(string $url): string {
    $h = strtolower((string)parse_url($url, PHP_URL_HOST));
    return preg_replace('/^www\./', '', $h);
}

// Vérifie et nettoie un lien collé dans l'admin. Renvoie [lien propre, null] ou [null, message d'erreur].
// Le lien doit être en https et mener au site du fournisseur de la montre.
function lien_fournisseur_valide(string $brut, ?array $fournisseur): array {
    $u = trim($brut);
    if ($u === '') return [null, null];
    if (mb_strlen($u) > 500) return [null, 'Le lien est trop long.'];
    if (!preg_match('#^https://#i', $u)) return [null, 'Le lien doit commencer par https://'];
    $parts = parse_url($u);
    if (!$parts || empty($parts['host']) || empty($parts['path']) || $parts['path'] === '/') return [null, "Ce lien ne mène pas à la page d'une montre."];
    if ($fournisseur && !empty($fournisseur['site'])) {
        $attendu = domaine_de($fournisseur['site']);
        $donne = domaine_de($u);
        if ($attendu && $donne !== $attendu && !str_ends_with($donne, '.' . $attendu))
            return [null, "Ce lien n'est pas sur le site de {$fournisseur['nom']} ($attendu)."];
    }
    // on garde l'adresse sans les paramètres de suivi (?utm=…, #…)
    $propre = 'https://' . strtolower($parts['host']) . $parts['path'];
    return [$propre, null];
}

// Liens enregistrés : réf PF => ligne veille_montres
function veille_lignes(): array {
    $l = [];
    foreach (db()->query('SELECT * FROM veille_montres') as $r) $l[$r['produit_ref']] = $r;
    return $l;
}

function enregistrer_lien(string $ref, ?string $lien): void {
    $st = db()->prepare('SELECT id FROM veille_montres WHERE produit_ref = ?');
    $st->execute([$ref]);
    if ($id = $st->fetchColumn()) db()->prepare('UPDATE veille_montres SET lien = ?, modifie_le = ? WHERE id = ?')->execute([$lien, now(), $id]);
    else db()->prepare('INSERT INTO veille_montres (produit_ref, lien, modifie_le) VALUES (?, ?, ?)')->execute([$ref, $lien, now()]);
}
