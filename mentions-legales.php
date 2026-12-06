<?php
require __DIR__ . '/inc/auth.php';
require __DIR__ . '/inc/legal.php';
legal_haut('Mentions légales', 'Qui se cache derrière ' . e(BOUTIQUE) . ', qui héberge le site et comment nous joindre.');
?>
<section>
  <h2>Éditeur du site</h2>
  <p>Le site <?= e(BOUTIQUE) ?> est édité par <b><?= responsables_texte() ?></b>, responsables de la boutique et de la publication.</p>
  <ul>
    <li><b>Statut :</b> <?= STATUT_JURIDIQUE ? e(STATUT_JURIDIQUE) : 'activité commerciale en cours de déclaration' ?></li>
    <li><b>Adresse :</b> <?= e(ADRESSE_BOUTIQUE) ?></li>
    <li><b>E-mail :</b> <a href="mailto:<?= e(EMAIL_BOUTIQUE) ?>"><?= e(EMAIL_BOUTIQUE) ?></a></li>
    <li><b>WhatsApp :</b> <a href="https://wa.me/<?= e(WHATSAPP) ?>" target="_blank" rel="noopener"><?= e(tel_lisible(WHATSAPP)) ?></a></li>
  </ul>
</section>

<section>
  <h2>Hébergement</h2>
  <p>Le site est hébergé par <?= e(HEBERGEUR) ?>.</p>
</section>

<section>
  <h2>Conception du site</h2>
  <p>Site conçu et réalisé par <b><?= e(CREATEUR) ?></b>.</p>
</section>

<section>
  <h2>Propriété intellectuelle</h2>
  <p>Le nom <?= e(BOUTIQUE) ?>, le logo, les textes, la mise en page et le code du site sont protégés. Toute reproduction, même partielle, sans autorisation écrite est interdite.</p>
  <p>Les marques de montres citées (Tommy Hilfiger, Festina, Emporio Armani, Diesel, Daniel Wellington…) appartiennent à leurs propriétaires respectifs. Elles sont mentionnées uniquement pour décrire les produits vendus.</p>
</section>

<section>
  <h2>Données personnelles</h2>
  <p>Ce que nous faisons de vos informations (nom, numéro WhatsApp, quartier) est expliqué dans notre <a href="confidentialite.php">politique de confidentialité</a>.</p>
</section>

<section>
  <h2>Nous contacter</h2>
  <p>Une question, une remarque ou une demande concernant le site : écrivez-nous sur WhatsApp ou par e-mail, nous répondons au plus vite.</p>
</section>
<?php legal_bas();
