<?php
require __DIR__ . '/inc/auth.php';
$titre = 'Poignée de Fer — Montres';
$accueil = true;
require __DIR__ . '/inc/header.php';
$c = client();
?>
<section class="hero" id="top">
  <video autoplay muted loop playsinline preload="auto" poster="img/poster.jpg" aria-hidden="true">
    <source src="media/pub-loop.mp4" type="video/mp4">
  </video>
  <div class="shade"></div>
  <div class="hcopy">
    <div class="kick">Livraison à Libreville</div>
    <h1>Poignée de Fer</h1>
    <div class="rule"></div>
    <p>Pour lui, l'élégance qui a de la poigne. Pour elle aussi. Choisissez votre montre, on s'occupe du reste sur WhatsApp.</p>
    <div class="ctas">
      <a class="btn gold" href="#collection">Découvrir la collection</a>
      <?php if ($c): ?>
        <a class="btn ghost" href="compte.php">Bonjour <?= e(explode(' ', $c['nom'])[0]) ?></a>
      <?php else: ?>
        <a class="btn ghost" href="inscription.php">Créer mon compte</a>
      <?php endif; ?>
    </div>
  </div>
  <div class="scrollhint" aria-hidden="true"></div>
</section>

<section class="band" id="univers">
  <div class="wrap">
    <div class="sec-t"><h2>Deux univers</h2><p>Une montre pour chaque poignet.</p></div>
    <div class="duo">
      <a class="door" href="#collection" data-go="homme"><img src="img/hilfiger.jpg" alt="Montre homme cadran bleu et or rose"><div><h3>Pour lui</h3><span>Voir les montres homme →</span></div></a>
      <a class="door" href="#collection" data-go="femme"><img src="img/festina.jpg" alt="Montre femme acier cadran nacré"><div><h3>Pour elle</h3><span>Voir les montres femme →</span></div></a>
    </div>
  </div>
</section>

<section class="band" id="collection" style="padding-top:0">
  <div class="wrap">
    <div class="sec-t"><h2>La collection</h2><p>Appuyez sur « Choisir » : votre commande part directement sur WhatsApp.</p></div>
    <?php if (!$c): ?>
      <div class="welcome">Avec un compte, vos commandes sont préremplies avec votre nom et votre quartier. <a href="inscription.php">Créer mon compte</a></div>
    <?php endif; ?>
    <div class="cherche" role="search">
      <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="m15.5 15.5 5 5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
      <input type="search" id="q" placeholder="Rechercher une montre : nom, marque, couleur, réf…" aria-label="Rechercher une montre" autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="search" maxlength="60" data-wa="<?= e(WHATSAPP) ?>">
      <button type="button" id="q-x" aria-label="Effacer la recherche" hidden>✕</button>
    </div>
    <div class="bar" role="group" aria-label="Filtrer la collection">
      <button data-f="tous" aria-pressed="true">Toutes</button>
      <button data-f="homme" aria-pressed="false">Homme</button>
      <button data-f="femme" aria-pressed="false">Femme</button>
      <button data-f="coffrets" aria-pressed="false">Coffrets</button>
      <button data-f="promos" aria-pressed="false">Promos</button>
      <select id="sort" aria-label="Trier par prix"><option value="">Trier</option><option value="asc">Prix croissant</option><option value="desc">Prix décroissant</option></select>
    </div>
    <div class="marques" id="marques" role="group" aria-label="Filtrer par marque" hidden></div>
    <p class="r-info" id="r-info" aria-live="polite" hidden></p>
    <div class="grid" id="grid"></div>
  </div>
</section>

<section class="band" id="commander">
  <div class="wrap">
    <div class="sec-t"><h2>Commander</h2><p>Trois étapes, c'est tout.</p></div>
    <div class="steps">
      <div class="step"><div class="n">I</div><h3>Choisissez</h3><p>Trouvez la montre qui vous plaît, appuyez sur « Choisir » et indiquez votre numéro WhatsApp (ou connectez-vous à votre compte).</p></div>
      <div class="step"><div class="n">II</div><h3>Envoyez</h3><p>WhatsApp s'ouvre avec votre commande et son numéro déjà écrits. Il suffit d'envoyer.</p></div>
      <div class="step"><div class="n">III</div><h3>Suivez</h3><p>On confirme avec vous le paiement, puis vous recevez un message WhatsApp à chaque étape, jusqu'à la livraison à Libreville.</p></div>
    </div>
  </div>
</section>

<script nonce="<?= nonce() ?>"><?php $cp = catalogue_public(); ?>window.PRODUITS = <?= json_encode($cp['produits'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>; window.COFFRETS = <?= json_encode($cp['coffrets'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>; window.REMISE_SM = <?= (int)$cp['remise_sur_mesure'] ?>; window.PRODUITS_V = <?= json_encode($cp['v']) ?>;</script>
<?php require __DIR__ . '/inc/footer.php'; ?>
