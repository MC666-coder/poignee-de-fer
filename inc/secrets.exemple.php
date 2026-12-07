<?php
// ============================================================
//  MODÈLE DE inc/secrets.php (ce fichier-ci va sur Git, il ne contient rien de secret)
//  1. Copiez-le en inc/secrets.php   2. Remplissez les valeurs de CETTE machine.
//  inc/secrets.php n'est jamais mis sur Git (voir .gitignore).
// ============================================================
return [
    // Base de données
    'DB_HOST' => 'localhost',
    'DB_PORT' => 3306,
    'DB_NAME' => 'poignee_de_fer',
    'DB_USER' => 'root',                 // en ligne : l'utilisateur MySQL donné par l'hébergeur
    'DB_PASS' => '',                     // en ligne : son mot de passe (jamais vide)

    // Adresse officielle et mode en ligne
    'SITE_URL' => '',                    // en ligne : 'https://votre-domaine.com' (sans / à la fin)
    'MISE_EN_LIGNE' => false,            // en ligne : true

    // Jeton permanent WhatsApp (utilisateur système Meta)
    'WA_CLOUD_TOKEN' => '',

    // Mot de passe du compte e-mail d'envoi (Gmail : mot de passe d'application)
    'SMTP_MOT_DE_PASSE' => '',

    // SMS textbee.dev
    'TEXTBEE_API_KEY' => '',
    'TEXTBEE_DEVICE_ID' => '',

    // Messages reçus sur le +241 (webhook Meta)
    'WA_APP_SECRET' => '',        // clé secrète de l'appli Meta
    'WA_WEBHOOK_TOKEN' => '',     // mot au hasard, à recopier chez Meta
];
