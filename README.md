# Poignée de Fer — Boutique de montres en ligne avec commande et suivi sur WhatsApp

> Site e-commerce **en production** pour une boutique de montres à Libreville (Gabon) : catalogue, coffrets cadeaux, promotions, commande en un clic sur WhatsApp, **suivi automatique des commandes par l'API WhatsApp Cloud de Meta**, gestion du stock et espace admin à deux rôles avec double authentification.

![PHP](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-MariaDB-4479A1?logo=mysql&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-vanilla-F7DF1E?logo=javascript&logoColor=black)
![WhatsApp Cloud API](https://img.shields.io/badge/WhatsApp-Cloud%20API-25D366?logo=whatsapp&logoColor=white)
![PWA](https://img.shields.io/badge/PWA-notifications%20push-5A0FC8?logo=pwa&logoColor=white)
![Statut](https://img.shields.io/badge/statut-en%20ligne-brightgreen)

**En ligne : [poigneedefer.fr](https://poigneedefer.fr)** — projet conçu, développé et mis en production seul, de la base de données au déploiement (hébergement, nom de domaine, HTTPS, intégration Meta).

---

## Sommaire

- [Pourquoi ce projet](#pourquoi-ce-projet)
- [Les points forts](#les-points-forts)
- [Fonctionnalités](#fonctionnalités)
- [Captures d'écran](#captures-décran)
- [Architecture](#architecture)
- [Sécurité](#sécurité)
- [Installation](#installation)
- [Difficultés rencontrées](#difficultés-rencontrées)
- [Feuille de route](#feuille-de-route)
- [Auteur](#auteur)

---

## Pourquoi ce projet

À Libreville, **on achète sur WhatsApp**, pas avec un panier et une carte bancaire. Un site e-commerce classique aurait été hors sujet.

Poignée de Fer part donc de cet usage réel :
- le **client** choisit sa montre ou compose son coffret sur le site, puis la commande part **sur WhatsApp, déjà remplie** (numéro de commande, article, prix) ; pas besoin de compte ;
- l'**équipe** (deux associés) valide la commande dans l'admin, encaisse, prépare, expédie : **à chaque étape, le client reçoit un message WhatsApp automatique** ;
- le **stock**, les coffrets et les promotions se mettent à jour tout seuls sur le site.

---

## Les points forts

| | |
|---|---|
| 💬 **WhatsApp au cœur** | Commande en un clic vers le WhatsApp de la boutique, puis **suivi automatique** par l'API WhatsApp Cloud (5 modèles de messages validés par Meta). **Webhook signé** (HMAC SHA-256) pour les messages reçus et l'état de livraison de chaque message. |
| 🔑 **Mot de passe oublié par WhatsApp** | Le client envoie « Changer mot de passe » au numéro de la boutique : le webhook reconnaît la phrase (majuscules, accents, variantes) et répond avec un **lien sécurisé valable 30 minutes**, seulement au numéro du compte. |
| 🎁 **Coffrets et promotions** | Coffrets de 2 à 6 montres avec remise calculée automatiquement, **coffret sur mesure composé par le client**, promotions en % ou en FCFA avec dates de début et de fin, prix barré. |
| 📦 **Stock fiable** | Le stock baisse quand la commande est **payée**, revient si elle est annulée ; une commande d'article épuisé est refusée. |
| 👥 **Deux rôles admin** | Admin principal (développeur) et associé : l'associé gère la boutique sans accès aux réglages techniques, aux sauvegardes ni aux comptes. |
| 🛡️ **Double authentification** | Google Authenticator (TOTP, implémenté sans bibliothèque), code par e-mail, 10 codes de secours, appareils de confiance, alerte e-mail à chaque connexion. |
| 📱 **Application admin** | Espace admin installable sur téléphone (PWA) avec **notifications push** : chaque associé voit en direct ce que fait l'autre. |
| 🚀 **En production** | Déployé chez LWS : nom de domaine, certificat SSL, HTTPS imposé, sauvegardes automatiques quotidiennes, aperçu de partage (Open Graph), pages légales. |

---

## Fonctionnalités

### Côté client
- **Catalogue** filtrable (homme, femme, coffrets, promotions) avec tri, montres épuisées affichées en dernier (ou masquées)
- **Commande sur WhatsApp** : un numéro de commande unique (`CMD-1042`), message prérempli avec l'article, le prix et le quartier de livraison
- **Coffret sur mesure** : « + Mettre dans mon coffret » sur chaque montre, barre de coffret qui suit le client, remise automatique
- **Compte client facultatif** : commandes préremplies, historique « Mes commandes » avec l'étape en cours
- **Mot de passe oublié** par lien WhatsApp automatique
- Pages **mentions légales, conditions de vente, confidentialité**
- Aperçu soigné quand on partage le lien (WhatsApp, Facebook, Instagram)

### Côté admin
- **Tableau de bord en direct** : commandes par étape (reçue, payée, en préparation, expédiée, livrée), montant encaissé du mois, recherche par numéro de commande
- **Fil d'activité** : qui a fait quoi et quand (non modifiable), filtres 24 h / semaine / mois, notifications push à l'autre associé
- **Catalogue** : ajout de montres avec photo, prix, stock (+ / −), aperçu en direct de la carte
- **Coffrets** et **promotions** avec calcul du prix en direct
- **WhatsApp** : état des modèles chez Meta, envois de test, état de livraison des derniers messages (envoyé, livré, lu, échec avec la raison expliquée)
- **Sauvegardes** : base exportée automatiquement chaque jour (14 gardées), téléchargement, sauvegarde manuelle
- **Sécurité** : double authentification, codes de secours, appareils de confiance

---

## Captures d'écran

> Toutes les données visibles (clients, commandes, coffrets, promotions) sont **fictives**.

### Côté client

| Accueil | La collection |
|---|---|
| ![Accueil](docs/captures/accueil.jpg) | ![Collection](docs/captures/collection.jpg) |
| **Coffrets cadeaux** | **Promotions** |
| ![Coffrets](docs/captures/coffrets.jpg) | ![Promotions](docs/captures/promos.jpg) |
| **Commander (sans compte ou avec)** | **Sur mobile** |
| ![Commander](docs/captures/commander.jpg) | <img src="docs/captures/mobile-collection.jpg" alt="Collection sur mobile" width="260"> |

### Côté admin

| Tableau de bord en direct | Catalogue et stock |
|---|---|
| ![Tableau de bord](docs/captures/admin-tableau.jpg) | ![Catalogue](docs/captures/admin-catalogue.jpg) |
| **Coffrets** | **Promotions** |
| ![Coffrets admin](docs/captures/admin-coffrets.jpg) | ![Promotions admin](docs/captures/admin-promotions.jpg) |

---

## Architecture

```
poignee-de-fer/
├── index.php, commander.php…   Pages publiques (catalogue, commande, compte client, pages légales)
├── api.php                     API JSON du site (catalogue, mes commandes)
├── whatsapp-webhook.php        Webhook Meta : messages reçus et états de livraison (signature vérifiée)
├── admin/                      Espace admin (tableau de bord, catalogue, coffrets, promotions, WhatsApp…)
│   ├── api.php                 API JSON de l'admin (étapes des commandes, stock, fil d'activité)
│   └── sw.js, manifest         Application installable et notifications push
├── inc/
│   ├── db.php                  Connexion PDO et migrations automatiques (16 tables)
│   ├── commandes.php           Étapes des commandes, stock, historique
│   ├── offres.php              Coffrets, coffrets sur mesure, promotions, calcul des prix
│   ├── whatsapp.php            API WhatsApp Cloud (modèles, envois)
│   ├── wa_entrant.php          Messages reçus, mot de passe oublié, suivi de livraison
│   ├── totp.php, mail.php      Double authentification, e-mails HTML (SMTP)
│   ├── sauvegarde.php          Sauvegardes automatiques
│   ├── config.php              Réglages (sur Git, sans aucun secret)
│   └── secrets.php             Mots de passe et jetons (hors Git, différent sur chaque serveur)
└── assets/                     CSS et JavaScript (sans framework)
```

### Le parcours d'une commande

```mermaid
flowchart LR
    A[Le client choisit<br/>une montre ou un coffret] --> B[WhatsApp s'ouvre<br/>message prérempli CMD-1042]
    B --> C[L'équipe tape le n°<br/>dans le tableau de bord]
    C --> D[Reçue]
    D --> E[Payée<br/>le stock baisse]
    E --> F[En préparation]
    F --> G[Expédiée]
    G --> H[Livrée]
    D -. message auto .-> W((WhatsApp<br/>du client))
    E -. message auto .-> W
    F -. message auto .-> W
    G -. message auto .-> W
    H -. message auto .-> W
```

---

## Sécurité

- **Requêtes préparées** partout (PDO), **mots de passe hachés** (`password_hash`)
- **Jetons CSRF** sur tous les formulaires, **CSP avec nonce** contre le XSS, en-têtes de sécurité (`X-Frame-Options`, `nosniff`, `Referrer-Policy`)
- **Anti force brute** : limites par IP et par compte (connexion, codes, commandes, mot de passe oublié)
- **Double authentification admin** obligatoire, déconnexion après inactivité, session invalidée si le mot de passe change
- **Webhook Meta vérifié** par signature HMAC SHA-256 et comparaison à temps constant (`hash_equals`)
- **Secrets hors du code** : `inc/secrets.php` n'est jamais versionné ; fichiers sensibles et dossiers internes bloqués par `.htaccess`
- **HTTPS imposé**, redirection `www` → domaine principal

---

## Installation

Prérequis : PHP 8.1+ (extensions `pdo_mysql`, `curl`, `gd`), MySQL ou MariaDB, Apache avec `mod_rewrite` (WAMP, XAMPP…).

```bash
git clone https://github.com/MC666-coder/poignee-de-fer.git
cd poignee-de-fer
cp inc/secrets.exemple.php inc/secrets.php   # puis renseigner la base de données
```

Ouvrir le site : **les tables se créent toutes seules** à la première visite. En local, un compte admin de démonstration est créé automatiquement (jamais en ligne).

Les envois WhatsApp et les e-mails restent désactivés tant que les jetons ne sont pas renseignés dans `inc/secrets.php` : le site fonctionne sans, avec un bouton « Prévenir le client sur WhatsApp » à la place des messages automatiques.

---

## Difficultés rencontrées

| Problème | Solution |
|---|---|
| Meta refuse le modèle de **code de vérification** (catégorie Authentification) tant que l'entreprise n'est pas vérifiée. | Inversion du sens : c'est **le client qui écrit** à la boutique ; le webhook reconnaît la demande et répond avec un lien sécurisé (réponse libre autorisée dans la fenêtre de 24 h). |
| Deux numéros WhatsApp : un numéro ne peut pas être à la fois sur l'application WhatsApp Business et sur l'API. | Numéro français pour les conversations avec les clients, numéro gabonais dédié à l'API pour les messages automatiques ; chaque message automatique renvoie vers le bon numéro. |
| Site en erreur 500 une fois en ligne, alors que tout marchait en local. | Diagnostic : la connexion lançait `CREATE DATABASE IF NOT EXISTS`, interdit sur un hébergement mutualisé. Connexion directe à la base, création réservée au poste local. |
| Certificat HTTPS émis pour `www` seulement. | Diagnostic avec `openssl s_client` (champ *Subject Alternative Name*), régénération du certificat pour les deux noms. |
| Message accepté par Meta mais jamais reçu par le client. | Enregistrement des **états de livraison** renvoyés par le webhook (envoyé, livré, lu, échec) avec explication des codes d'erreur Meta dans l'admin. |
| Garder le stock juste malgré les retours en arrière (commande payée puis annulée). | Le stock n'est retiré qu'une fois (`stock_retire`) au passage en « Payée » et rendu à l'annulation ou au retour en arrière. |

---

## Feuille de route

- [ ] Tests automatisés (étapes des commandes, calcul des prix, webhook)
- [ ] Code de mot de passe par modèle WhatsApp « Authentification » (après vérification de l'entreprise chez Meta)
- [ ] Adresse e-mail professionnelle sur le domaine (SPF, DKIM)
- [ ] Statistiques de ventes par montre et par mois

---

## Auteur

**MBOUROU Claude Marvine** — développeur full stack PHP
Conception, base de données, back-end, front-end, intégration WhatsApp Cloud API et mise en production.

[GitHub](https://github.com/MC666-coder) · [LinkedIn](https://linkedin.com/in/claude-marvine-mbourou-ab05a12b7)
