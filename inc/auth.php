<?php
date_default_timezone_set('Africa/Libreville');
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/securite.php';
require_once __DIR__ . '/produits.php';
require_once __DIR__ . '/commandes.php';
require_once __DIR__ . '/whatsapp.php';
require_once __DIR__ . '/wa_entrant.php';
require_once __DIR__ . '/historique.php';
require_once __DIR__ . '/push.php';
require_once __DIR__ . '/sauvegarde.php';

// Sauvegarde automatique de la base (une fois par 24 h), faite après la page pour ne pas ralentir la visite
if (PHP_SAPI !== 'cli' && random_int(1, 10) === 1) register_shutdown_function('sauvegarde_auto');

function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// Lien vers un fichier CSS/JS avec sa version (date de modification) :
// après une mise à jour, le navigateur télécharge le nouveau fichier au lieu de garder l'ancien en cache.
// $chemin depuis la racine du site (ex. 'assets/css/style.css'), $prefixe = '../' depuis le dossier admin/
function asset(string $chemin, string $prefixe = ''): string {
    $t = @filemtime(__DIR__ . '/../' . $chemin);
    return $prefixe . $chemin . ($t ? '?v=' . $t : '');
}

function csrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf() . '">'; }
function csrf_ok(): bool { return is_string($_POST['csrf'] ?? null) && hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf']); }
function csrf_get_ok(): bool { return is_string($_GET['t'] ?? null) && hash_equals($_SESSION['csrf'] ?? '', $_GET['t']); }

function client(): ?array {
    static $c = false;
    if ($c !== false) return $c;
    $c = null;
    if (!empty($_SESSION['client_id'])) {
        $st = db()->prepare('SELECT * FROM clients WHERE id = ?');
        $st->execute([$_SESSION['client_id']]);
        $c = $st->fetch() ?: null;
        // Mot de passe changé depuis (ex. réinitialisé) : cette session n'est plus valable
        if ($c && ($_SESSION['client_fp'] ?? '') !== empreinte($c['mot_de_passe'])) { $c = null; unset($_SESSION['client_id'], $_SESSION['client_fp']); }
    }
    return $c;
}

function connecter(int $id): void {
    session_regenerate_id(true);
    $_SESSION['client_id'] = $id;
    $st = db()->prepare('SELECT mot_de_passe FROM clients WHERE id = ?');
    $st->execute([$id]);
    $_SESSION['client_fp'] = empreinte((string)$st->fetchColumn());
    db()->prepare('UPDATE clients SET derniere_connexion = ? WHERE id = ?')->execute([now(), $id]);
}

// Indicatifs proposés dans les formulaires : tous les pays (inc/indicatifs.php)
require_once __DIR__ . '/indicatifs.php';

// Numéro au format international sans + (ex. 24177123456)
function normaliser_tel(string $indicatif, string $numero): ?string {
    $indicatif = indicatif_de($indicatif);   // « GA » (menu du site) ou « 241 » (admin) : même résultat
    $n = preg_replace('/\D+/', '', $numero);
    if (str_starts_with(trim($numero), '+') || str_starts_with($n, '00')) {
        $n = ltrim($n, '0');                 // numéro déjà international
    } else {
        if (!isset(INDICATIFS[$indicatif])) return null;
        // le 0 national (« 06… » en France, « 0470… » en Belgique) disparaît après l'indicatif, sauf là où il fait partie du numéro
        if (!in_array($indicatif, INDICATIFS_GARDENT_ZERO, true)) $n = ltrim($n, '0');
        $n = $indicatif . $n;
    }
    return (strlen($n) >= 9 && strlen($n) <= 15) ? $n : null;
}

// Au Gabon, certains écrivent le 0 initial et d'autres non : on accepte les deux formes
function variantes_tel(?string $tel): array {
    if (!$tel) return ['', ''];          // numéro invalide : deux valeurs vides (la requête attend 2 paramètres)
    if (str_starts_with($tel, '2410')) return [$tel, '241' . substr($tel, 4)];
    if (str_starts_with($tel, '241')) return [$tel, '2410' . substr($tel, 3)];
    return [$tel, $tel];
}

function tel_lisible(string $n): string {
    $codes = array_map('strval', array_keys(INDICATIFS));
    usort($codes, fn($a, $b) => strlen($b) <=> strlen($a));   // le plus long d'abord, par sécurité, si un indicatif en prolongeait un autre
    foreach ($codes as $i) {
        if (str_starts_with($n, $i)) {
            $r = substr($n, strlen((string)$i));
            $t = $i == 33 ? 1 : (strlen($r) % 2 ? 3 : 0);
            return '+' . $i . ' ' . ($t ? substr($r, 0, $t) . ' ' : '') . trim(chunk_split(substr($r, $t), 2, ' '));
        }
    }
    return '+' . $n;
}

function fcfa(int $n): string { return number_format($n, 0, ',', ' ') . ' FCFA'; }

function wa_lien(string $texte): string { return 'https://wa.me/' . WHATSAPP . '?text=' . rawurlencode($texte); }

function rediriger(string $url): never { header('Location: ' . $url); exit; }

// Retour après connexion : uniquement des pages du site
function retour_sur(): string {
    $r = $_POST['retour'] ?? $_GET['retour'] ?? '';
    return preg_match('#^[a-z_]+\.php(\?[\w=&%.-]*)?$#i', $r) ? $r : 'compte.php';
}
