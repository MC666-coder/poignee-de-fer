<?php
// Fournisseurs des montres et calcul des prix. Réservé à l'admin : rien de tout ça n'apparaît sur le site public.

const TAUX_EURO = 655.957;   // 1 € = 655,957 FCFA (taux fixe)

// Formule de la boutique : prix de vente (€) = achat × 2 + achat × 0,16 + 3 €
// (frais = douane + transport = achat × 0,16 + 3 € ; marge = 100 % du prix d'achat)
function frais_achat(float $achat): float { return round($achat * 0.16 + 3, 2); }
function marge_achat(float $achat): float { return round($achat, 2); }
function vente_euros(float $achat): float { return round($achat * 2 + frais_achat($achat), 2); }
function prix_site_fcfa(float $achat): int { return (int)(round(vente_euros($achat) * TAUX_EURO / 1000) * 1000); }

// Couleurs proposées pour un nouveau fournisseur (orange et bleu sont déjà pris)
const COULEURS_PROPOSEES = ['#1D9E75' => 'Vert', '#7F77DD' => 'Violet', '#D4537E' => 'Rose', '#E24B4A' => 'Rouge',
    '#888780' => 'Gris', '#0F6E56' => 'Vert foncé', '#993C1D' => 'Brun', '#EDCB2F' => 'Jaune', '#26215C' => 'Bleu nuit'];

function fournisseurs(): array {
    $l = db()->query('SELECT f.id, f.nom, f.couleur, f.site, COUNT(p.id) AS montres
                      FROM fournisseurs f LEFT JOIN produits p ON p.fournisseur_id = f.id AND p.actif = 1
                      GROUP BY f.id, f.nom, f.couleur, f.site ORDER BY f.id')->fetchAll();
    foreach ($l as &$f) { $f['id'] = (int)$f['id']; $f['montres'] = (int)$f['montres']; }
    return $l;
}

function fournisseur(int $id): ?array {
    $st = db()->prepare('SELECT * FROM fournisseurs WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

// Écart entre deux couleurs (0 = identiques) : deux pastilles trop proches seraient confondues
function ecart_couleurs(string $a, string $b): float {
    [$r1, $g1, $b1] = sscanf($a, '#%02x%02x%02x');
    [$r2, $g2, $b2] = sscanf($b, '#%02x%02x%02x');
    return sqrt(($r1 - $r2) ** 2 + ($g1 - $g2) ** 2 + ($b1 - $b2) ** 2);
}

// Vérifie un nouveau fournisseur (ou un fournisseur modifié : $sauf = son numéro). Renvoie la liste des erreurs (vide = OK).
function verifier_nouveau_fournisseur(string $nom, string $couleur, ?int $sauf = null): array {
    $err = [];
    if (mb_strlen($nom) < 2 || mb_strlen($nom) > 60) $err[] = 'Donnez un nom au fournisseur (2 à 60 caractères).';
    if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $couleur)) $err[] = 'Choisissez la couleur de la pastille du fournisseur.';
    if ($err) return $err;
    foreach (fournisseurs() as $f) {
        if ($f['id'] === $sauf) continue;
        if (mb_strtolower($f['nom']) === mb_strtolower($nom)) $err[] = "Le fournisseur « {$f['nom']} » existe déjà" . ($sauf === null ? ' : choisissez-le dans la liste.' : ' : choisissez un autre nom.');
        elseif (ecart_couleurs($f['couleur'], $couleur) < 60) $err[] = "Cette couleur est déjà prise (ou trop proche de celle de « {$f['nom']} ») : choisissez-en une autre.";
    }
    return $err;
}

function creer_fournisseur(string $nom, string $couleur): int {
    db()->prepare('INSERT INTO fournisseurs (nom, couleur, cree_le) VALUES (?, ?, ?)')->execute([$nom, strtoupper($couleur), now()]);
    return (int)db()->lastInsertId();
}
