<?php
require __DIR__ . '/inc/auth.php';
require __DIR__ . '/inc/legal.php';
legal_haut('Conditions de vente', 'Les règles simples qui encadrent chaque commande passée chez ' . e(BOUTIQUE) . '. En commandant, vous les acceptez.');
?>
<section>
  <h2>1. Le vendeur</h2>
  <p><?= e(BOUTIQUE) ?>, boutique de montres pour homme et femme, tenue par <?= responsables_texte() ?> (<?= e(ADRESSE_BOUTIQUE) ?>). Contact : WhatsApp <?= e(tel_lisible(WHATSAPP)) ?> ou <a href="mailto:<?= e(EMAIL_BOUTIQUE) ?>"><?= e(EMAIL_BOUTIQUE) ?></a>.</p>
</section>

<section>
  <h2>2. Les montres</h2>
  <ul>
    <li>Chaque montre est présentée avec sa photo, sa description et son prix. Les photos sont aussi fidèles que possible ; de légères différences de couleur peuvent exister selon l'écran.</li>
    <li>Les montres sont proposées dans la limite des stocks disponibles. Si une montre n'est plus disponible après votre commande, nous vous prévenons sur WhatsApp et vous proposons un autre modèle ou l'annulation, sans frais.</li>
  </ul>
</section>

<section>
  <h2>3. Les prix</h2>
  <ul>
    <li>Les prix sont indiqués en francs CFA (FCFA), toutes taxes comprises.</li>
    <li>Le prix retenu est celui affiché sur le site au moment de la commande. Il est rappelé dans le message WhatsApp et dans chaque message de suivi.</li>
    <li>Les éventuels frais de livraison vous sont annoncés sur WhatsApp <b>avant</b> le paiement.</li>
  </ul>
</section>

<section>
  <h2>4. Coffrets et promotions</h2>
  <ul>
    <li><b>Coffret :</b> 2 montres ou plus vendues ensemble, avec une remise sur leur prix normal. Le coffret sur mesure, composé par vous, bénéficie de la remise affichée sur le site au moment de la commande.</li>
    <li><b>Promotion :</b> valable pendant les dates affichées et dans la limite des stocks. Le prix barré correspond au prix normal de l'article. Les remises ne se cumulent pas : un coffret est toujours calculé sur le prix normal des montres.</li>
  </ul>
</section>

<section>
  <h2>5. Comment se passe une commande</h2>
  <ol>
    <li>Vous choisissez une montre ou un coffret et appuyez sur « Choisir ».</li>
    <li>Vous indiquez votre numéro WhatsApp (ou vous vous connectez à votre compte). WhatsApp s'ouvre avec votre commande déjà écrite et son numéro (ex. CMD-1042) : il suffit d'envoyer.</li>
    <li>Nous vous répondons pour confirmer la disponibilité, le paiement et la livraison.</li>
    <li><b>La commande est ferme une fois le paiement reçu.</b> Vous recevez alors un message de confirmation, puis un message à chaque étape jusqu'à la livraison.</li>
  </ol>
</section>

<section>
  <h2>6. Paiement</h2>
  <p>Le paiement se fait par Mobile Money ou en espèces, selon ce qui est convenu avec vous sur WhatsApp. Aucun paiement n'est demandé sur le site, et nous ne vous demanderons jamais votre code secret Mobile Money ni vos coordonnées bancaires.</p>
</section>

<section>
  <h2>7. Livraison</h2>
  <ul>
    <li>Nous livrons à Libreville et dans ses environs (Akanda, Owendo…). Pour une autre ville, demandez-nous sur WhatsApp.</li>
    <li>La date et le lieu de livraison sont fixés ensemble sur WhatsApp. Vous êtes prévenu dès l'expédition.</li>
    <li>À la réception, vérifiez la montre devant le livreur et signalez-nous tout problème dans les 48 heures.</li>
  </ul>
</section>

<section>
  <h2>8. Échanges et retours</h2>
  <ul>
    <li><b>Montre défectueuse ou différente de la commande :</b> signalez-le-nous dans les 48 heures suivant la livraison. Nous l'échangeons ou vous remboursons.</li>
    <li><b>Montre qui ne vous convient pas :</b> échange possible sous 7 jours après la livraison, si la montre n'a pas été portée et qu'elle est rendue complète, dans son emballage d'origine. Les frais de retour sont alors à votre charge.</li>
    <li>Pour toute demande, écrivez-nous sur WhatsApp en indiquant votre numéro de commande.</li>
  </ul>
</section>

<section>
  <h2>9. Garantie</h2>
  <p>Les montres sont vendues neuves. En cas de panne due à un défaut de fabrication (hors pile, chocs, eau au-delà de l'étanchéité indiquée, bracelet abîmé par l'usage), contactez-nous : nous étudions chaque cas et vous proposons une solution (réparation, échange ou geste commercial).</p>
</section>

<section>
  <h2>10. Annulation</h2>
  <p>Vous pouvez annuler votre commande sans frais tant qu'elle n'a pas été expédiée : il suffit de nous l'écrire sur WhatsApp. Si vous aviez déjà payé, vous êtes remboursé par le même moyen de paiement.</p>
</section>

<section>
  <h2>11. Vos données</h2>
  <p>Vos informations servent uniquement à traiter et suivre votre commande. Tout est expliqué dans notre <a href="confidentialite.php">politique de confidentialité</a>.</p>
</section>

<section>
  <h2>12. En cas de désaccord</h2>
  <p>Écrivez-nous d'abord : nous cherchons toujours une solution à l'amiable. À défaut, le litige est soumis aux tribunaux compétents de Libreville, selon le droit gabonais.</p>
</section>
<?php legal_bas();
