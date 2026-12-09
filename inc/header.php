<?php
/** @var string $titre  titre de la page */
/** @var bool $accueil  true sur la page d'accueil (en-tête transparent sur la vidéo) */
$c = client();
$accueil = $accueil ?? false;
$base = $accueil ? '' : 'index.php';
?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#22160f">
<meta name="author" content="<?= e(CREATEUR) ?>">
<title><?= e($titre ?? BOUTIQUE) ?></title>
<?php
// Aperçu quand on partage le lien (WhatsApp, Facebook, Instagram…) et description pour Google
$racine = rtrim(SITE_URL ?: url_site(), '/');
$descPage = $description ?? 'Montres pour lui & pour elle à Libreville : Tommy Hilfiger, Festina, Emporio Armani, Diesel… Coffrets cadeaux, commande en 1 clic sur WhatsApp et suivi de livraison.';
$urlPage = $racine . '/' . basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');   // adresse de la page, sans les paramètres
?>
<meta name="description" content="<?= e($descPage) ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= e(BOUTIQUE) ?>">
<meta property="og:locale" content="fr_FR">
<meta property="og:title" content="<?= e($accueil ? BOUTIQUE . ' — Montres pour lui & pour elle · Libreville' : ($titre ?? BOUTIQUE)) ?>">
<meta property="og:description" content="<?= e($descPage) ?>">
<meta property="og:url" content="<?= e($accueil ? $racine . '/' : $urlPage) ?>">
<meta property="og:image" content="<?= e($racine . '/img/partage.jpg') ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="Poignée de Fer : montres pour lui et pour elle à Libreville">
<meta name="twitter:card" content="summary_large_image">
<link rel="canonical" href="<?= e($accueil ? $racine . '/' : $urlPage) ?>">
<?php if ($accueil): // preuve de propriété pour Google Search Console : ne pas supprimer ?>
<meta name="google-site-verification" content="-_0tulG31eFDW7WxtWdgOS4JjcuThQ8mMKSaI1kFWhk">
<?php endif; ?>
<link rel="icon" type="image/png" href="img/icone.png">
<link rel="apple-touch-icon" href="img/icone-apple.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@500;600&family=Manrope:wght@400;500;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('assets/css/style.css') ?>">
<link rel="stylesheet" href="<?= asset('assets/css/theme.css') ?>"><?php // thème Chocolat & Blanc, site officiel uniquement ?>
</head>
<body class="<?= $accueil ? 'home' : 'page' ?><?= !empty($_SESSION['admin']) ? ' vue-admin' : '' ?>">
<div class="sky"></div>
<canvas id="dust" aria-hidden="true"></canvas>

<?php if (!empty($_SESSION['admin'])): ?>
  <?php // Réservé à l'équipe : visible seulement quand un admin est connecté ?>
  <?php $retourAdmin = ['catalogue' => 'catalogue.php', 'coffrets' => 'coffrets.php', 'promotions' => 'promotions.php'][$_GET['depuis'] ?? ''] ?? ''; ?>
  <a class="back-admin" href="admin/<?= $retourAdmin ?>">← Retour à l'admin</a>
<?php elseif (!$accueil): ?>
  <?php // Visiteurs : simple retour à la page précédente (placé en haut de la page par app.js), aucun lien vers l'admin ?>
  <a class="back-page" href="index.php" data-retour><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>Retour</a>
<?php endif; ?>
<header id="hdr" class="<?= $accueil ? '' : 'on' ?>">
  <div class="top">
    <a class="brand" href="index.php" aria-label="<?= e(BOUTIQUE) ?>, accueil">
      <svg viewBox="0 0 40 40" aria-hidden="true"><defs><linearGradient id="lg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#f6d8b8"/><stop offset="1" stop-color="#b9805a"/></linearGradient></defs><circle cx="20" cy="20" r="18.5" fill="none" stroke="url(#lg)" stroke-width="1.6"/><circle cx="20" cy="20" r="14.5" fill="none" stroke="url(#lg)" stroke-width=".6"/><text x="20" y="24.5" text-anchor="middle" font-family="Cinzel,serif" font-size="12" fill="url(#lg)">PF</text></svg>
      <span><b>POIGNÉE DE FER</b><small>Montres · for him &amp; for her</small></span>
    </a>
    <nav>
      <a href="<?= $base ?>#univers">Lui &amp; Elle</a>
      <a href="<?= $base ?>#collection">Collection</a>
      <a href="<?= $base ?>#commander">Commander</a>
    </nav>
    <?php if ($c): ?>
      <a class="acct orders<?= ($page ?? '') === 'commandes' ? ' on' : '' ?>" href="mes-commandes.php"<?= ($page ?? '') === 'commandes' ? ' aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9Zm0 0 8 4.5 8-4.5M12 12v9"/></svg><span class="lbl">Mes commandes</span></a>
      <a class="acct" href="compte.php"><span class="av"><?= e(mb_strtoupper(mb_substr($c['nom'], 0, 1))) ?></span><span class="lbl">Mon compte</span></a>
    <?php else: ?>
      <a class="acct" href="connexion.php"><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.6" d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm-7 8a7 7 0 0 1 14 0"/></svg><span class="lbl">Connexion</span></a>
    <?php endif; ?>
  </div>
</header>
