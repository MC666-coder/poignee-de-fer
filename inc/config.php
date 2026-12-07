<?php
// ============================================================
//  POIGNÉE DE FER — RÉGLAGES DU SITE
//  Ce fichier va sur Git : il ne contient AUCUN secret.
//  Mots de passe, jeton WhatsApp, base de données, adresse du site : dans inc/secrets.php
//  (jamais sur Git ; copiez inc/secrets.exemple.php en inc/secrets.php et remplissez-le).
// ============================================================

$SECRETS = is_file(__DIR__ . '/secrets.php') ? (require __DIR__ . '/secrets.php') : [];
function secret_conf(array $s, string $k, $defaut) { return array_key_exists($k, $s) ? $s[$k] : $defaut; }

// WhatsApp Business où se font les ventes : indicatif sans le +, sans espaces.
// Numéro de la boutique (discussions avec les clients) : +33 7 59 17 20 66 = 33759172066
// Les messages automatiques partent d'un autre numéro, le +241 05 35 95 83, relié à l'API de Meta (voir plus bas).
const WHATSAPP = '33759172066';

// Deuxième numéro WhatsApp (à ajouter plus tard, même format). Vide = non affiché.
const WHATSAPP_2 = '';

const BOUTIQUE = 'Poignée de Fer';

// Signature du créateur du site (bas de chaque page + balise « author »).
// CREATEUR_CONTACT : lien pour vous joindre (ex. 'mailto:contact@domaine.com' ou un lien LinkedIn). Vide = nom seul.
const CREATEUR = 'MBOUROU Claude Marvine';
const CREATEUR_CONTACT = '';
const EMAIL_BOUTIQUE = 'poigneedefer241@gmail.com';

// ---- Pages légales (mentions légales, conditions de vente, confidentialité) ----
// Responsables du site et de la boutique (éditeurs), au format « NOM Prénom(s) ».
const RESPONSABLES = ['MBOUROU Claude Marvine', 'MOUNDOUNGA MBADINGA Glen Yowan'];
// Statut officiel. Vide = activité en cours de déclaration. Une fois déclarée, ex. :
// 'Micro-entreprise, SIRET 123 456 789 00012' ou 'Entreprise individuelle, RCCM GA-LBV-2027-A-00000'
const STATUT_JURIDIQUE = '';
const ADRESSE_BOUTIQUE = 'Libreville, Gabon';     // adresse complète à indiquer dès la déclaration
const HEBERGEUR = "LWS (Ligne Web Services), 10 rue Penthièvre, 75008 Paris, France · www.lws.fr";
const LEGAL_MAJ = '2026-12-07';                    // date de dernière mise à jour des pages légales

// Base de données MySQL de WAMP (réglages par défaut de WAMP).
// La base et les tables sont créées automatiquement à la première visite.
const DB_DRIVER = 'mysql';          // 'mysql' (WAMP) ou 'sqlite' (tests)
define('DB_HOST', secret_conf($SECRETS, 'DB_HOST', 'localhost'));
define('DB_PORT', (int)secret_conf($SECRETS, 'DB_PORT', 3306));             // mettez 3307 si votre WAMP utilise MariaDB sur 3307
define('DB_NAME', secret_conf($SECRETS, 'DB_NAME', 'poignee_de_fer'));
define('DB_USER', secret_conf($SECRETS, 'DB_USER', 'root'));
define('DB_PASS', secret_conf($SECRETS, 'DB_PASS', ''));
const DB_SQLITE = __DIR__ . '/../data/poignee.sqlite';

// Adresse officielle du site, utilisée dans les liens envoyés par SMS et par e-mail.
// OBLIGATOIRE une fois en ligne, par ex. 'https://poigneedefer.com' (sans / à la fin).
// Vide = seulement sur ton PC ; en ligne, aucun lien « mot de passe oublié » ne part tant qu'elle est vide.
define('SITE_URL', secret_conf($SECRETS, 'SITE_URL', ''));

// Mettez true sur le serveur en ligne : le site ne se considère alors jamais « en local »
// (mode test des SMS/e-mails coupé, erreurs jamais affichées, compte « demo » refusé).
define('MISE_EN_LIGNE', (bool)secret_conf($SECRETS, 'MISE_EN_LIGNE', false));

// ---- SMS clients (mot de passe oublié) — GRATUIT avec textbee.dev ----
// Votre téléphone Android envoie les SMS lui-même (avec son forfait). Gratuit jusqu'à 300 SMS/mois.
// 1. Créez un compte sur https://textbee.dev   2. Installez l'appli textbee sur le téléphone Android
// 3. Recopiez la clé API et l'identifiant de l'appareil dans inc/secrets.php, puis mettez SMS_MODE = 'textbee'.
// 'test' : aucun SMS n'est envoyé, le lien s'affiche à l'écran (pour essayer en local).
const SMS_MODE = 'textbee';         // 'test' ou 'textbee' (tant que la clé est vide dans secrets.php, rien ne part)
define('TEXTBEE_API_KEY', secret_conf($SECRETS, 'TEXTBEE_API_KEY', ''));
define('TEXTBEE_DEVICE_ID', secret_conf($SECRETS, 'TEXTBEE_DEVICE_ID', ''));

// ---- E-mails de l'admin (codes de connexion, alertes, mot de passe oublié) ----
// MAIL_MODE : 'test' = rien ne part, l'e-mail s'affiche à l'écran (sur ton PC uniquement)
//             'smtp' = envoi réel par le serveur e-mail choisi ci-dessous
// Recopie l'une de ces configurations selon ton cas (vérifie le port chez ton hébergeur) :
//   · Gmail de la boutique   : SMTP_HOTE = 'smtp.gmail.com',      port 465 + 'ssl'  (ou 587 + 'tls')
//                              mot de passe = « mot de passe d'application » Google (16 lettres) :
//                              Compte Google > Sécurité > Validation en 2 étapes > Mots de passe des applications
//   · Hostinger (e-mail pro) : SMTP_HOTE = 'smtp.hostinger.com',  port 465 + 'ssl'  (ou 587 + 'tls')
//   · LWS (e-mail pro)       : SMTP_HOTE = 'mail.ton-domaine.com', port 465 + 'ssl' (ou 587 + 'tls')
//   · InfinityFree (gratuit) : seul le port 587 est ouvert → 587 + 'tls' (avec Gmail par exemple)
const MAIL_MODE = 'test';                  // 'test' ou 'smtp'
const SMTP_HOTE = 'smtp.gmail.com';        // serveur d'envoi
const SMTP_PORT = 465;                     // 465 (SSL direct) ou 587 (STARTTLS)
const SMTP_SECURITE = 'ssl';               // 'ssl' avec 465, 'tls' avec 587
const SMTP_UTILISATEUR = EMAIL_BOUTIQUE;   // identifiant du compte e-mail (souvent l'adresse complète)
define('SMTP_MOT_DE_PASSE', secret_conf($SECRETS, 'SMTP_MOT_DE_PASSE', ''));              // mot de passe du compte (Gmail : mot de passe d'application)
const MAIL_EXPEDITEUR = EMAIL_BOUTIQUE;    // adresse qui apparaît comme expéditeur (en général = SMTP_UTILISATEUR)

// ---- Suivi WhatsApp des clients sans compte (API WhatsApp Cloud de Meta) ----
// Tant que ces réglages sont vides, rien n'est envoyé automatiquement : après chaque changement
// d'étape, l'admin affiche un bouton « Prévenir le client sur WhatsApp » (message déjà écrit).
// 1. Sur https://developers.facebook.com : créez une appli « Business » et ajoutez le produit WhatsApp
// 2. Recopiez le jeton d'accès permanent (utilisateur système) et l'ID du numéro de téléphone
// 3. Recopiez l'ID du compte WhatsApp Business (WA_CLOUD_WABA_ID), puis dans l'admin, page « WhatsApp » :
//    bouton « Créer les 5 modèles chez Meta » (textes dans inc/whatsapp.php). Une étape dont le modèle
//    n'est pas encore validé par Meta reste en mode bouton « Prévenir le client sur WhatsApp ».
define('WA_CLOUD_TOKEN', secret_conf($SECRETS, 'WA_CLOUD_TOKEN', ''));   // jeton permanent : dans inc/secrets.php
// Messages REÇUS sur le +241 (webhook Meta) : mot de passe oublié par WhatsApp et renvoi vers le +33.
// Adresse à donner à Meta : https://ton-domaine/whatsapp-webhook.php (WhatsApp → Configuration → Webhook, champ « messages »)
define('WA_APP_SECRET', secret_conf($SECRETS, 'WA_APP_SECRET', ''));        // clé secrète de l'appli Meta : dans inc/secrets.php
define('WA_WEBHOOK_TOKEN', secret_conf($SECRETS, 'WA_WEBHOOK_TOKEN', ''));  // jeton de vérification : dans inc/secrets.php
const WA_NUMERO_AUTO = '24105359583';   // le numéro relié à l'API (+241 05 35 95 83), auquel le client écrit « MOT DE PASSE »
const WA_CLOUD_PHONE_ID = '1494306240432525';   // +241 05 35 95 83 (numéro réservé à l'API)
const WA_CLOUD_VERSION  = 'v23.0';   // version de l'API Graph de Meta (à remonter quand Meta l'annonce)
const WA_CLOUD_LANGUE   = 'fr';
const WA_CLOUD_WABA_ID  = '2896859027365084';   // ID du compte WhatsApp Business (pas secret)
// Noms des modèles chez Meta (un par étape). Vide = cette étape reste en mode bouton.
const WA_MODELES = [
    'recue'      => 'pf_commande_recue',
    'payee'      => 'pf_commande_confirmee',
    'traitement' => 'pf_commande_traitement',
    'expedition' => 'pf_commande_expediee',
    'terminee'   => 'pf_commande_livree',
];

// Espace admin (dossier admin/) : 2 comptes maximum (vous et votre associé).
// Compte de démo créé automatiquement : identifiant « demo », mot de passe « demo ».
const ADMIN_MAX = 2;

unset($SECRETS);
