<?php
// ============================================================
//  SAUVEGARDES DE LA BASE DE DONNÉES
//  · Une sauvegarde automatique par jour (déclenchée par une visite du site), en plus de celles de l'hébergeur.
//  · Fichiers .sql.gz rangés dans data/sauvegardes/ (dossier fermé au public par data/.htaccess).
//  · On garde les 14 dernières. Téléchargement et sauvegarde immédiate : Admin → Sauvegardes.
//  · Restauration : phpMyAdmin → la base → Importer → choisir le fichier .sql.gz.
// ============================================================

const SAUVEGARDE_DOSSIER = __DIR__ . '/../data/sauvegardes';
const SAUVEGARDE_GARDER = 14;          // nombre de fichiers conservés
const SAUVEGARDE_INTERVALLE = 86400;   // une sauvegarde automatique toutes les 24 h

// Fabrique le fichier SQL complet (structure + données) de toutes les tables
function sauvegarde_sql(): string {
    $pdo = db();
    $sql = "-- Sauvegarde " . BOUTIQUE . " du " . date('d/m/Y à H:i:s') . "\n"
         . "-- Restauration : phpMyAdmin → base « " . DB_NAME . " » → Importer ce fichier.\n\n"
         . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n";
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
        $create = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1];
        $sql .= "DROP TABLE IF EXISTS `$t`;\n$create;\n";
        $st = $pdo->query("SELECT * FROM `$t`");
        $lot = [];
        while ($r = $st->fetch(PDO::FETCH_NUM)) {
            $lot[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $r)) . ')';
            if (count($lot) === 200) { $sql .= "INSERT INTO `$t` VALUES\n" . implode(",\n", $lot) . ";\n"; $lot = []; }
        }
        if ($lot) $sql .= "INSERT INTO `$t` VALUES\n" . implode(",\n", $lot) . ";\n";
        $sql .= "\n";
    }
    return $sql . "SET FOREIGN_KEY_CHECKS = 1;\n";
}

// Crée une sauvegarde maintenant. Renvoie le nom du fichier, ou null si impossible.
function sauvegarde_creer(): ?string {
    if (DB_DRIVER !== 'mysql') return null;
    if (!is_dir(SAUVEGARDE_DOSSIER) && !mkdir(SAUVEGARDE_DOSSIER, 0770, true)) return null;
    $nom = 'poignee-' . date('Y-m-d_His') . '.sql.gz';
    $gz = gzencode(sauvegarde_sql(), 6);
    if ($gz === false || file_put_contents(SAUVEGARDE_DOSSIER . '/' . $nom, $gz, LOCK_EX) === false) return null;
    reglage('sauvegarde_derniere', (string)time());
    // on ne garde que les plus récentes
    foreach (array_slice(sauvegardes_liste(), SAUVEGARDE_GARDER) as $vieille) @unlink(SAUVEGARDE_DOSSIER . '/' . $vieille['nom']);
    return $nom;
}

// Sauvegarde automatique : au plus une fois par 24 h. Ne bloque jamais le site en cas de souci.
function sauvegarde_auto(): void {
    try {
        if (DB_DRIVER !== 'mysql') return;
        if (time() - (int)reglage('sauvegarde_derniere') < SAUVEGARDE_INTERVALLE) return;
        reglage('sauvegarde_derniere', (string)time());          // réservé tout de suite : une seule visite s'en charge
        if (!sauvegarde_creer()) error_log('Poignée de Fer : la sauvegarde automatique a échoué.');
    } catch (Throwable $e) {
        error_log('Poignée de Fer : sauvegarde automatique impossible : ' . $e->getMessage());
    }
}

// Fichiers de sauvegarde, du plus récent au plus ancien
function sauvegardes_liste(): array {
    $l = [];
    foreach (glob(SAUVEGARDE_DOSSIER . '/poignee-*.sql.gz') ?: [] as $f) $l[] = ['nom' => basename($f), 'taille' => filesize($f), 'date' => filemtime($f)];
    usort($l, fn($a, $b) => $b['date'] <=> $a['date']);
    return $l;
}

// Chemin d'une sauvegarde à partir de son nom (refuse tout autre fichier)
function sauvegarde_chemin(string $nom): ?string {
    if (!preg_match('/^poignee-\d{4}-\d{2}-\d{2}_\d{6}\.sql\.gz$/', $nom)) return null;
    $f = SAUVEGARDE_DOSSIER . '/' . $nom;
    return is_file($f) ? $f : null;
}
