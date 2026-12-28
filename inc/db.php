<?php
require_once __DIR__ . '/config.php';

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $opt = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];

    try {
        if (DB_DRIVER === 'sqlite') {
            if (!is_dir(dirname(DB_SQLITE))) mkdir(dirname(DB_SQLITE), 0775, true);
            $pdo = new PDO('sqlite:' . DB_SQLITE, null, null, $opt);
            $auto = 'INTEGER PRIMARY KEY AUTOINCREMENT';
            $tail = '';
        } else {
            // Connexion directe à la base (chez l'hébergeur, on n'a pas le droit de créer une base : elle existe déjà)
            try {
                $pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, $opt);
            } catch (PDOException $e) {
                // Sur ton PC uniquement : base absente (erreur 1049) -> on la crée
                if (!(function_exists('en_local') && en_local() && str_contains($e->getMessage(), '1049'))) throw $e;
                $pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4', DB_USER, DB_PASS, $opt);
                $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                $pdo->exec('USE `' . DB_NAME . '`');
            }
            $auto = 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
            $tail = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
        }
    } catch (PDOException $e) {
        http_response_code(500);
        error_log('Poignée de Fer - base : ' . $e->getMessage());
        $local = function_exists('en_local') && en_local();   // détail de l'erreur seulement sur ton PC
        exit('<p style="font:16px sans-serif;padding:24px">Le site est momentanément indisponible. Réessayez dans quelques minutes.'
            . ($local ? '<br><small>Vérifiez que WAMP est lancé (icône verte) et les réglages dans inc/secrets.php. Détail : ' . htmlspecialchars($e->getMessage()) . '</small>' : '') . '</p>');
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS clients (
        id $auto,
        nom VARCHAR(120) NOT NULL,
        telephone VARCHAR(20) NOT NULL UNIQUE,
        email VARCHAR(190) NULL UNIQUE,
        quartier VARCHAR(120) NULL,
        ville VARCHAR(80) NOT NULL DEFAULT 'Libreville',
        mot_de_passe VARCHAR(255) NOT NULL,
        cree_le DATETIME NOT NULL,
        derniere_connexion DATETIME NULL
    )$tail");

    $pdo->exec("CREATE TABLE IF NOT EXISTS commandes (
        id $auto,
        client_id INT NULL,
        ref VARCHAR(20) NOT NULL,
        produit VARCHAR(120) NOT NULL,
        prix INT NOT NULL,
        statut VARCHAR(30) NOT NULL DEFAULT 'Envoyée sur WhatsApp',
        cree_le DATETIME NOT NULL
    )$tail");

    // Suivi des commandes (n° de commande, étape, qui l'a traitée et quand)
    $nouv = [
        'numero' => 'VARCHAR(20) NULL',
        'etat' => "VARCHAR(20) NOT NULL DEFAULT 'attente'",
        'maj_le' => 'DATETIME NULL',
        'par' => 'VARCHAR(60) NULL',
        'valide_le' => 'DATETIME NULL',
        'expedie_le' => 'DATETIME NULL',
        'termine_le' => 'DATETIME NULL',
        // Étapes « Payée » et « En cours de traitement »
        'paye_le' => 'DATETIME NULL',
        'traitement_le' => 'DATETIME NULL',
        // Coordonnées données au moment de commander (indispensables pour les clients sans compte)
        'tel' => 'VARCHAR(20) NULL',
        'nom_client' => 'VARCHAR(120) NULL',
        'quartier_client' => 'VARCHAR(120) NULL',
        // Dernière étape dont le client a été prévenu sur WhatsApp
        'wa_etape' => 'VARCHAR(20) NULL',
        // Stock : montres concernées (« PF-H-001,PF-F-002 ») et stock déjà retiré (1) ou non (0)
        'montres' => 'VARCHAR(255) NULL',
        'stock_retire' => 'TINYINT NOT NULL DEFAULT 0',
    ];
    $migrer = !colonne_existe($pdo, 'commandes', 'etat');
    $sansTel = !colonne_existe($pdo, 'commandes', 'tel');
    foreach ($nouv as $col => $type) if (!colonne_existe($pdo, 'commandes', $col)) $pdo->exec("ALTER TABLE commandes ADD COLUMN $col $type");
    if ($sansTel) {
        // Anciennes commandes passées avec un compte : on reprend le numéro du compte
        $pdo->exec('UPDATE commandes SET tel = (SELECT telephone FROM clients WHERE clients.id = commandes.client_id) WHERE tel IS NULL AND client_id IS NOT NULL');
        // Les étapes déjà franchies avant cette mise à jour ne renvoient pas de message WhatsApp
        $pdo->exec('UPDATE commandes SET wa_etape = etat WHERE wa_etape IS NULL');
    }
    if ($migrer) {
        // Anciennes commandes : on reprend leur ancien statut
        $pdo->exec("UPDATE commandes SET etat = CASE statut
            WHEN 'Confirmée' THEN 'recue' WHEN 'Payée' THEN 'recue' WHEN 'Livrée' THEN 'terminee' WHEN 'Annulée' THEN 'annulee' ELSE 'attente' END,
            maj_le = cree_le");
    }
    $pdo->exec("UPDATE commandes SET numero = " . (DB_DRIVER === 'sqlite' ? "'CMD-' || (1000 + id)" : "CONCAT('CMD-', 1000 + id)") . " WHERE numero IS NULL");

    $pdo->exec("CREATE TABLE IF NOT EXISTS reinitialisations (
        id $auto,
        client_id INT NOT NULL,
        jeton CHAR(64) NOT NULL UNIQUE,
        expire_le DATETIME NOT NULL,
        utilise TINYINT NOT NULL DEFAULT 0,
        cree_le DATETIME NOT NULL
    )$tail");
    // Mot de passe oublié par code WhatsApp : code chiffré et nombre d'essais
    if (!colonne_existe($pdo, 'reinitialisations', 'code_hash')) $pdo->exec('ALTER TABLE reinitialisations ADD COLUMN code_hash VARCHAR(255) NULL');
    if (!colonne_existe($pdo, 'reinitialisations', 'essais')) $pdo->exec('ALTER TABLE reinitialisations ADD COLUMN essais INT NOT NULL DEFAULT 0');

    $pdo->exec("CREATE TABLE IF NOT EXISTS admins (
        id $auto,
        identifiant VARCHAR(60) NOT NULL UNIQUE,
        email VARCHAR(190) NULL,
        mot_de_passe VARCHAR(255) NOT NULL,
        cree_le DATETIME NOT NULL
    )$tail");
    // Mise à jour d'une base créée avant l'ajout de l'e-mail admin
    if (!colonne_existe($pdo, 'admins', 'email')) $pdo->exec('ALTER TABLE admins ADD COLUMN email VARCHAR(190) NULL');
    // Double authentification : clé de l'application, dernier code utilisé, codes de secours (empreintes)
    foreach (['totp_cle' => 'VARCHAR(64) NULL', 'totp_actif' => 'TINYINT NOT NULL DEFAULT 0', 'totp_dernier' => 'BIGINT NOT NULL DEFAULT 0', 'codes_secours' => 'TEXT NULL'] as $col => $type)
        if (!colonne_existe($pdo, 'admins', $col)) $pdo->exec("ALTER TABLE admins ADD COLUMN $col $type");
    // Rôles : « principal » (le développeur : voit tout) et « associe » (gestion de la boutique, sans réglages techniques)
    if (!colonne_existe($pdo, 'admins', 'role')) {
        $pdo->exec("ALTER TABLE admins ADD COLUMN role VARCHAR(12) NOT NULL DEFAULT 'associe'");
        $pdo->exec("UPDATE admins SET role = 'principal' WHERE id = (SELECT m FROM (SELECT MIN(id) m FROM admins) t)");   // le premier compte créé
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS appareils_confiance (
        id $auto,
        admin_id INT NOT NULL,
        jeton CHAR(64) NOT NULL UNIQUE,
        appareil VARCHAR(120) NULL,
        ip VARCHAR(45) NULL,
        cree_le DATETIME NOT NULL,
        vu_le DATETIME NULL,
        expire_le DATETIME NOT NULL
    )$tail");
    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_codes (
        id $auto,
        admin_id INT NOT NULL,
        code CHAR(64) NOT NULL,
        expire_le DATETIME NOT NULL,
        essais TINYINT NOT NULL DEFAULT 0,
        utilise TINYINT NOT NULL DEFAULT 0,
        cree_le DATETIME NOT NULL
    )$tail");
    // Compte de démo « demo / demo » : créé uniquement sur ton PC, jamais sur le site en ligne
    if (function_exists('en_local') && en_local() && !$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn()) {
        $pdo->prepare("INSERT INTO admins (identifiant, mot_de_passe, cree_le, role) VALUES (?, ?, ?, 'principal')")   // le 1er compte devient le développeur
            ->execute(['demo', password_hash('demo', PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_reinit (
        id $auto,
        admin_id INT NOT NULL,
        jeton CHAR(64) NOT NULL UNIQUE,
        expire_le DATETIME NOT NULL,
        utilise TINYINT NOT NULL DEFAULT 0,
        cree_le DATETIME NOT NULL
    )$tail");

    $pdo->exec("CREATE TABLE IF NOT EXISTS tentatives (
        id $auto,
        cle VARCHAR(190) NOT NULL,
        cree_le DATETIME NOT NULL
    )$tail");
    if (DB_DRIVER === 'sqlite') $pdo->exec('CREATE INDEX IF NOT EXISTS idx_tent ON tentatives (cle, cree_le)');
    elseif (!$pdo->query("SHOW INDEX FROM tentatives WHERE Key_name = 'idx_tent'")->fetch()) $pdo->exec('CREATE INDEX idx_tent ON tentatives (cle, cree_le)');

    $pdo->exec("CREATE TABLE IF NOT EXISTS journal_admin (
        id $auto,
        identifiant VARCHAR(190) NOT NULL,
        ip VARCHAR(45) NOT NULL,
        reussi TINYINT NOT NULL,
        cree_le DATETIME NOT NULL
    )$tail");

    $pdo->exec("CREATE TABLE IF NOT EXISTS historique (
        id $auto,
        cree_le DATETIME NOT NULL,
        admin VARCHAR(60) NOT NULL,
        type VARCHAR(20) NOT NULL,
        action VARCHAR(30) NOT NULL,
        cible VARCHAR(40) NULL,
        texte VARCHAR(400) NOT NULL,
        details TEXT NULL
    )$tail");

    $pdo->exec("CREATE TABLE IF NOT EXISTS reglages (
        cle VARCHAR(60) NOT NULL PRIMARY KEY,
        valeur TEXT NOT NULL
    )$tail");

    $pdo->exec("CREATE TABLE IF NOT EXISTS abonnements_push (
        id $auto,
        admin_id INT NOT NULL,
        endpoint TEXT NOT NULL,
        endpoint_hash CHAR(64) NOT NULL UNIQUE,
        p256dh VARCHAR(200) NOT NULL,
        auth VARCHAR(100) NOT NULL,
        appareil VARCHAR(120) NULL,
        pref_commandes TINYINT NOT NULL DEFAULT 1,
        pref_catalogue TINYINT NOT NULL DEFAULT 1,
        calme TINYINT NOT NULL DEFAULT 1,
        cree_le DATETIME NOT NULL
    )$tail");

    $pdo->exec("CREATE TABLE IF NOT EXISTS produits (
        id $auto,
        ref VARCHAR(20) NOT NULL UNIQUE,
        nom VARCHAR(120) NOT NULL,
        cat VARCHAR(10) NOT NULL,
        prix INT NOT NULL,
        description VARCHAR(255) NULL,
        img VARCHAR(190) NULL,
        badge VARCHAR(40) NULL,
        style TEXT NULL,
        actif TINYINT NOT NULL DEFAULT 1,
        cree_le DATETIME NOT NULL
    )$tail");
    // Stock de chaque montre (nombre de pièces disponibles, 1 par défaut)
    if (!colonne_existe($pdo, 'produits', 'stock')) $pdo->exec('ALTER TABLE produits ADD COLUMN stock INT NOT NULL DEFAULT 1');
    // Fournisseurs (visibles seulement dans l'admin) : une pastille de couleur unique chacun
    $pdo->exec("CREATE TABLE IF NOT EXISTS fournisseurs (
        id $auto,
        nom VARCHAR(60) NOT NULL UNIQUE,
        couleur VARCHAR(7) NOT NULL UNIQUE,
        cree_le DATETIME NOT NULL
    )$tail");
    if (!$pdo->query('SELECT COUNT(*) FROM fournisseurs')->fetchColumn()) {
        $ins = $pdo->prepare('INSERT INTO fournisseurs (nom, couleur, cree_le) VALUES (?, ?, ?)');
        $ins->execute(['Montre_outlet', '#EF9F27', date('Y-m-d H:i:s')]);   // orange
        $ins->execute(['WatchClick', '#378ADD', date('Y-m-d H:i:s')]);      // bleu
    }
    // Fournisseur et prix d'achat (€) de chaque montre : jamais affichés sur le site public
    if (!colonne_existe($pdo, 'produits', 'fournisseur_id')) $pdo->exec('ALTER TABLE produits ADD COLUMN fournisseur_id INT NULL');
    // Site web de chaque fournisseur (affiché dans le PDF et l'Excel, pas dans le catalogue)
    if (!colonne_existe($pdo, 'fournisseurs', 'site')) {
        $pdo->exec('ALTER TABLE fournisseurs ADD COLUMN site VARCHAR(255) NULL');
        $maj = $pdo->prepare('UPDATE fournisseurs SET site = ? WHERE nom = ? AND site IS NULL');
        $maj->execute(['https://montres-outlet.com/vente-flash', 'Montre_outlet']);
        $maj->execute(['https://watchclick.com/', 'WatchClick']);
    }
    // Adresses des fournisseurs corrigées (18 déc. 2026) : la page d'accueil de chaque site
    $vieux = ['Montre_outlet' => ['https://montres-outlet.com/vente-flash', 'https://montres-outlet.com'], 'WatchClick' => ['https://watchclick.com/', 'https://watchclick.com']];
    $maj = $pdo->prepare('UPDATE fournisseurs SET site = ? WHERE nom = ? AND site = ?');
    foreach ($vieux as $nom => [$avant, $apres]) $maj->execute([$apres, $nom, $avant]);
    // Sites des fournisseurs ajoutés ensuite, seulement s'ils n'ont pas encore d'adresse
    $site = $pdo->prepare("UPDATE fournisseurs SET site = ? WHERE nom = ? AND (site IS NULL OR site = '')");
    foreach (['OCARAT' => 'https://ocarat.com', 'MONTING' => 'https://www.monting.fr'] as $nom => $url) $site->execute([$url, $nom]);
    // Code modèle du fabricant (ex. MTP-1302PD-7A1VEF) : admin, PDF et Excel seulement, jamais sur le site public
    if (!colonne_existe($pdo, 'produits', 'modele')) $pdo->exec('ALTER TABLE produits ADD COLUMN modele VARCHAR(40) NULL');
    if (!colonne_existe($pdo, 'produits', 'prix_achat')) $pdo->exec('ALTER TABLE produits ADD COLUMN prix_achat DECIMAL(9,2) NULL');
    // Marques (filtre du site) : choisies dans l'admin ; les montres déjà en base sont rangées d'après leur nom
    $pdo->exec("CREATE TABLE IF NOT EXISTS marques (
        id $auto,
        nom VARCHAR(60) NOT NULL UNIQUE,
        cree_le DATETIME NOT NULL
    )$tail");
    if (!colonne_existe($pdo, 'produits', 'marque_id')) {
        $pdo->exec('ALTER TABLE produits ADD COLUMN marque_id INT NULL');
        ranger_marques($pdo);
    }

    // Coffrets cadeaux : 2 montres ou plus du catalogue, prix = somme des montres moins la remise du coffret
    $pdo->exec("CREATE TABLE IF NOT EXISTS coffrets (
        id $auto,
        ref VARCHAR(20) NOT NULL UNIQUE,
        nom VARCHAR(120) NOT NULL,
        theme VARCHAR(40) NOT NULL,
        description VARCHAR(255) NULL,
        remise INT NOT NULL DEFAULT 10,
        badge VARCHAR(40) NULL,
        actif TINYINT NOT NULL DEFAULT 1,
        cree_le DATETIME NOT NULL
    )$tail");
    $pdo->exec("CREATE TABLE IF NOT EXISTS coffret_montres (
        id $auto,
        coffret_id INT NOT NULL,
        produit_ref VARCHAR(20) NOT NULL,
        position INT NOT NULL DEFAULT 0
    )$tail");
    // Promotions sur une montre ou un coffret, avec dates facultatives
    $pdo->exec("CREATE TABLE IF NOT EXISTS promotions (
        id $auto,
        cible_type VARCHAR(10) NOT NULL,
        cible_ref VARCHAR(20) NOT NULL,
        type VARCHAR(5) NOT NULL,
        valeur INT NOT NULL,
        libelle VARCHAR(40) NULL,
        debut DATETIME NULL,
        fin DATETIME NULL,
        actif TINYINT NOT NULL DEFAULT 1,
        cree_le DATETIME NOT NULL
    )$tail");
    // Promotion sur plusieurs montres choisies (cible_type « montres ») : la liste des montres concernées.
    // Une promotion sur toute une marque a cible_type « marque » et cible_ref = marques.id.
    $pdo->exec("CREATE TABLE IF NOT EXISTS promotion_montres (
        id $auto,
        promotion_id INT NOT NULL,
        produit_ref VARCHAR(20) NOT NULL
    )$tail");
    // Surveillance des fournisseurs (admin seulement, jamais sur le site) : lien de chaque montre chez son
    // fournisseur, et plus tard le résultat de la dernière vérification du script de nuit.
    $pdo->exec("CREATE TABLE IF NOT EXISTS veille_montres (
        id $auto,
        produit_ref VARCHAR(20) NOT NULL UNIQUE,
        lien VARCHAR(500) NULL,
        verrou TINYINT NOT NULL DEFAULT 0,
        verifie_le DATETIME NULL,
        etat VARCHAR(20) NULL,
        detail VARCHAR(255) NULL,
        modifie_le DATETIME NULL
    )$tail");
    // Ce que le script de nuit a lu chez le fournisseur (prix en €, disponible ou non, code de réponse du site)
    // prix_ignore / dispo_ignore : proposition refusée (« Garder », « Ignorer ») tant que le fournisseur n'affiche rien de nouveau
    foreach (['prix_fourn' => 'DECIMAL(9,2) NULL', 'dispo_fourn' => 'TINYINT NULL', 'http' => 'INT NULL', 'prix_ignore' => 'DECIMAL(9,2) NULL', 'dispo_ignore' => 'TINYINT NULL'] as $col => $def)
        if (!colonne_existe($pdo, 'veille_montres', $col)) $pdo->exec("ALTER TABLE veille_montres ADD COLUMN $col $def");
    // Historique des changements vus chez les fournisseurs (prix, disponibilité, page disparue)
    $pdo->exec("CREATE TABLE IF NOT EXISTS veille_historique (
        id $auto,
        produit_ref VARCHAR(20) NOT NULL,
        quoi VARCHAR(20) NOT NULL,
        avant VARCHAR(60) NULL,
        apres VARCHAR(60) NULL,
        cree_le DATETIME NOT NULL
    )$tail");
    // nombre de lectures de suite où la page de la montre était introuvable chez le fournisseur
    if (!colonne_existe($pdo, 'veille_montres', 'introuvable_nuits')) $pdo->exec('ALTER TABLE veille_montres ADD COLUMN introuvable_nuits INT NOT NULL DEFAULT 0');
    // Notifications « Fournisseurs » (prix, stock, liens manquants) : choix par appareil, activé par défaut
    if (!colonne_existe($pdo, 'abonnements_push', 'pref_fournisseurs')) $pdo->exec('ALTER TABLE abonnements_push ADD COLUMN pref_fournisseurs TINYINT NOT NULL DEFAULT 1');
    if (!colonne_existe($pdo, 'veille_historique', 'par')) $pdo->exec('ALTER TABLE veille_historique ADD COLUMN par VARCHAR(60) NULL');   // vide = le script
    // Un passage du script : quand, combien de montres lues, problèmes rencontrés
    $pdo->exec("CREATE TABLE IF NOT EXISTS veille_passages (
        id $auto,
        debut DATETIME NOT NULL,
        fin DATETIME NULL,
        lues INT NOT NULL DEFAULT 0,
        changements INT NOT NULL DEFAULT 0,
        erreurs INT NOT NULL DEFAULT 0,
        note VARCHAR(255) NULL
    )$tail");
    // Visites du site : des nombres, jamais d'adresse IP. empreinte et refs sont effacées le lendemain (voir inc/visites.php)
    $pdo->exec("CREATE TABLE IF NOT EXISTS visites (
        id $auto,
        jour DATE NOT NULL,
        empreinte CHAR(64) NULL,
        origine VARCHAR(12) NOT NULL DEFAULT 'direct',
        mobile TINYINT NOT NULL DEFAULT 0,
        a_vu TINYINT NOT NULL DEFAULT 0,
        a_choisi TINYINT NOT NULL DEFAULT 0,
        refs TEXT NULL,
        UNIQUE (jour, empreinte)
    )$tail");
    $pdo->exec("CREATE TABLE IF NOT EXISTS visites_montres (
        jour DATE NOT NULL,
        ref VARCHAR(20) NOT NULL,
        vues INT NOT NULL DEFAULT 0,
        choix INT NOT NULL DEFAULT 0,
        PRIMARY KEY (jour, ref)
    )$tail");
    if (DB_DRIVER !== 'sqlite' && !reglage_brut($pdo, 'schema_theme_40')) {          // thème libre (40 caractères)
        $pdo->exec('ALTER TABLE coffrets MODIFY theme VARCHAR(40) NOT NULL');
        $pdo->prepare('INSERT INTO reglages (cle, valeur) VALUES (?, ?)')->execute(['schema_theme_40', '1']);
    }
    // Le nom d'un coffret commandé (avec ses montres) dépasse 120 caractères
    if (DB_DRIVER !== 'sqlite' && !reglage_brut($pdo, 'schema_produit_255')) {
        $pdo->exec('ALTER TABLE commandes MODIFY produit VARCHAR(255) NOT NULL');
        $pdo->prepare('INSERT INTO reglages (cle, valeur) VALUES (?, ?)')->execute(['schema_produit_255', '1']);
    }

    // Première visite : on reprend les montres de départ
    if (!$pdo->query('SELECT COUNT(*) FROM produits')->fetchColumn()) {
        require_once __DIR__ . '/produits.php';
        $ins = $pdo->prepare('INSERT INTO produits (ref, nom, cat, prix, description, img, badge, style, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach (PRODUITS_DEPART as $i => $p) {
            $style = array_diff_key($p, array_flip(['id', 'nom', 'cat', 'prix', 'desc', 'img', 'badge']));
            $ins->execute([$p['id'], $p['nom'], $p['cat'], $p['prix'], $p['desc'], $p['img'] ?? null, $p['badge'] ?? null, $style ? json_encode($style) : null, date('Y-m-d H:i:s', time() - 100 - $i)]);
        }
    }

    return $pdo;
}

function reglage_brut(PDO $pdo, string $cle): ?string {
    $st = $pdo->prepare('SELECT valeur FROM reglages WHERE cle = ?');
    $st->execute([$cle]);
    $v = $st->fetchColumn();
    return $v === false ? null : $v;
}

// Range une fois les montres existantes dans leur marque, d'après le nom (Casio : Vintage ou Collection)
function ranger_marques(PDO $pdo): void {
    $connues = ['Tommy Hilfiger', 'Michael Kors', 'Daniel Wellington', 'Emporio Armani', 'Hugo Boss', 'Festina', 'Diesel', 'Guess'];
    $ids = [];
    $id = function (string $nom) use ($pdo, &$ids): int {
        if (!isset($ids[$nom])) {
            $st = $pdo->prepare('SELECT id FROM marques WHERE nom = ?'); $st->execute([$nom]);
            $ids[$nom] = (int)($st->fetchColumn() ?: 0);
            if (!$ids[$nom]) { $pdo->prepare('INSERT INTO marques (nom, cree_le) VALUES (?, ?)')->execute([$nom, date('Y-m-d H:i:s')]); $ids[$nom] = (int)$pdo->lastInsertId(); }
        }
        return $ids[$nom];
    };
    $maj = $pdo->prepare('UPDATE produits SET marque_id = ? WHERE id = ?');
    foreach ($pdo->query('SELECT id, nom FROM produits WHERE marque_id IS NULL')->fetchAll() as $p) {
        $n = mb_strtolower($p['nom']);
        $m = null;
        if (str_contains($n, 'casio')) $m = str_contains($n, 'vintage') ? 'Casio Vintage' : 'Casio Collection';
        else foreach ($connues as $c) if (str_contains($n, mb_strtolower($c))) { $m = $c; break; }
        if ($m) $maj->execute([$id($m), $p['id']]);
    }
}

function colonne_existe(PDO $pdo, string $table, string $col): bool {
    if (DB_DRIVER === 'sqlite') {
        foreach ($pdo->query("PRAGMA table_info($table)") as $c) if ($c['name'] === $col) return true;
        return false;
    }
    $st = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
    $st->execute([$col]);
    return (bool)$st->fetch();
}

function now(): string { return date('Y-m-d H:i:s'); }
