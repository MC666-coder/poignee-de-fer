<?php
require __DIR__ . '/inc/auth.php';
require __DIR__ . '/inc/legal.php';
legal_haut('Politique de confidentialité', 'Quelles informations nous gardons sur vous, pourquoi, combien de temps, et comment les faire effacer. En bref : le strict nécessaire pour votre commande, rien de plus.');
?>
<section>
  <h2>Qui est responsable de vos données ?</h2>
  <p><?= responsables_texte() ?>, pour <?= e(BOUTIQUE) ?>. Contact : <a href="mailto:<?= e(EMAIL_BOUTIQUE) ?>"><?= e(EMAIL_BOUTIQUE) ?></a> ou WhatsApp <?= e(tel_lisible(WHATSAPP)) ?>.</p>
</section>

<section>
  <h2>Ce que nous enregistrons</h2>
  <div class="legal-table">
    <table>
      <thead><tr><th>Quand</th><th>Quelles informations</th><th>Pourquoi</th></tr></thead>
      <tbody>
        <tr><td>Vous commandez sans compte</td><td>Nom, numéro WhatsApp, quartier (facultatif), montre ou coffret choisi, prix</td><td>Traiter votre commande et vous envoyer son suivi sur WhatsApp</td></tr>
        <tr><td>Vous créez un compte</td><td>Nom, numéro WhatsApp, quartier, mot de passe (enregistré sous forme chiffrée : personne ne peut le lire, pas même nous)</td><td>Préremplir vos commandes et vous montrer leur suivi dans « Mes commandes »</td></tr>
        <tr><td>Vous oubliez votre mot de passe</td><td>Votre numéro, pour vous envoyer un lien par SMS</td><td>Vous permettre de choisir un nouveau mot de passe</td></tr>
        <tr><td>Vous visitez le site</td><td>Adresse IP, gardée brièvement</td><td>Bloquer les robots et les tentatives de piratage</td></tr>
        <tr><td>Vous regardez nos montres</td><td>Des nombres, sans votre nom : le jour, l'origine de la visite (Instagram, Google…), téléphone ou ordinateur, les montres vues et choisies</td><td>Savoir combien de personnes viennent et quelles montres plaisent</td></tr>
      </tbody>
    </table>
  </div>
  <p>Nous ne demandons jamais vos coordonnées bancaires, ni votre code Mobile Money. Nous ne vendons et ne louons vos informations à personne, et nous ne vous envoyons pas de publicité.</p>
</section>

<section>
  <h2>Qui peut y accéder ?</h2>
  <ul>
    <li><b>Notre équipe</b> (les deux responsables de la boutique), depuis un espace protégé par mot de passe et double vérification.</li>
    <li><b>Nos prestataires</b>, uniquement pour faire fonctionner le service :
      <ul>
        <li>notre hébergeur, <?= e(explode(',', HEBERGEUR)[0]) ?>, en France, qui stocke le site et sa base de données ;</li>
        <li>WhatsApp (Meta), qui transporte les messages de suivi de votre commande ;</li>
        <li>le service d'envoi de SMS, si vous demandez un nouveau mot de passe.</li>
      </ul>
    </li>
  </ul>
  <p>WhatsApp et le service SMS peuvent traiter ces informations hors d'Europe ou du Gabon, selon leurs propres règles de protection.</p>
</section>

<section>
  <h2>Combien de temps ?</h2>
  <ul>
    <li><b>Commande jamais confirmée :</b> effacée automatiquement après 30 jours.</li>
    <li><b>Commande passée :</b> conservée 3 ans, pour le suivi, les échanges et la garantie.</li>
    <li><b>Statistiques de visites :</b> 13 mois au plus.</li>
    <li><b>Compte client :</b> tant que vous l'utilisez ; il est effacé sur simple demande.</li>
  </ul>
</section>

<section>
  <h2>Cookies</h2>
  <p>Le site utilise <b>un seul cookie</b>, indispensable : il vous garde connecté pendant votre visite et protège les formulaires. Le coffret que vous composez est gardé dans votre navigateur le temps de la visite. <b>Aucun cookie publicitaire ni de mesure d'audience</b> : c'est pour cela que nous ne vous affichons pas de bandeau à accepter.</p>
</section>

<section>
  <h2>Statistiques de visites</h2>
  <p>Nous comptons nous-mêmes les visites, sans cookie et sans service extérieur. Pour ne pas compter deux fois la même personne dans la journée, votre adresse IP et le type de votre navigateur sont transformés en une empreinte chiffrée. La clé change chaque jour, et les empreintes sont effacées dès les premières visites du lendemain : il ne reste que des nombres, qui ne permettent pas de vous reconnaître. Votre adresse IP n'est pas enregistrée dans ces statistiques.</p>
  <p>Vous ne voulez pas être compté ? Activez « Ne pas me pister » (<i>Do Not Track</i>) ou <i>Global Privacy Control</i> dans votre navigateur : nous le respectons.</p>
</section>

<section>
  <h2>Vos droits</h2>
  <p>À tout moment, vous pouvez nous demander de <b>voir</b>, <b>corriger</b> ou <b>effacer</b> vos informations, ou refuser qu'elles soient utilisées. Écrivez-nous sur WhatsApp ou par e-mail : nous répondons sous 30 jours au plus tard.</p>
</section>

<section>
  <h2>Sécurité</h2>
  <p>Le site est protégé contre les principales attaques : connexion chiffrée (HTTPS), mots de passe chiffrés, limitation des tentatives, double vérification pour l'équipe. Aucune protection n'est parfaite, mais nous faisons le maximum et vous préviendrions en cas de problème.</p>
</section>
<?php legal_bas();
