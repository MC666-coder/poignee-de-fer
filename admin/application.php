<?php
// Installer l'espace admin comme une application + régler les notifications de cet appareil
require __DIR__ . '/_base.php';
exiger_admin();
admin_haut('Application', 'application');
?>
<div id="app-page">
<h1 class="t">L'application PF Admin</h1>
<p class="lead">Le même tableau de bord, sur l'écran d'accueil de ton téléphone, avec les notifications des actions de ton associé.</p>

<div class="app-grid">
  <section class="panel">
    <div class="app-h"><img src="icons/icon-192.png" alt="" width="56" height="56"><div><h2 style="margin:0">1. Installer l'application</h2><p class="app-etat" id="inst-etat">Vérification…</p></div></div>

    <div id="inst-android" hidden>
      <button type="button" class="btn gold" id="inst-btn">Installer PF Admin</button>
    </div>
    <div id="inst-ios" hidden>
      <ol class="app-steps">
        <li>Ouvre cette page dans <b>Safari</b>.</li>
        <li>Touche le bouton <b>Partager</b> (le carré avec une flèche vers le haut).</li>
        <li>Choisis <b>« Sur l'écran d'accueil »</b>, puis <b>Ajouter</b>.</li>
        <li>Ouvre PF Admin depuis l'icône dorée, puis reviens ici pour activer les notifications.</li>
      </ol>
    </div>
    <div id="inst-autre" hidden>
      <ol class="app-steps">
        <li>Sur <b>Android</b> (Chrome) : menu <b>⋮</b> en haut à droite, puis <b>« Installer l'application »</b> ou <b>« Ajouter à l'écran d'accueil »</b>.</li>
        <li>Sur <b>ordinateur</b> (Chrome ou Edge) : l'icône d'installation au bout de la barre d'adresse.</li>
      </ol>
    </div>
  </section>

  <section class="panel">
    <h2>2. Notifications sur cet appareil</h2>
    <p class="app-etat" id="notif-etat">Vérification…</p>
    <div class="app-actions">
      <button type="button" class="btn gold" id="notif-on" hidden>Activer les notifications</button>
      <button type="button" class="btn ghost" id="notif-test" hidden>Envoyer une notification de test</button>
      <button type="button" class="btn ghost" id="notif-off" hidden>Désactiver sur cet appareil</button>
    </div>
    <div class="app-prefs" id="prefs">
      <h3>Ce que je veux recevoir</h3>
      <label class="sw"><input type="checkbox" id="p-commandes" checked><span><b>Commandes</b><small>validée, expédiée, terminée, annulée…</small></span></label>
      <label class="sw"><input type="checkbox" id="p-catalogue" checked><span><b>Catalogue</b><small>montre ajoutée, modifiée, retirée…</small></span></label>
      <label class="sw"><input type="checkbox" id="p-fournisseurs" checked><span><b>Fournisseurs</b><small>prix et stocks à valider, rappels toutes les heures, alertes avant la vérification, liens manquants</small></span></label>
      <label class="sw"><input type="checkbox" checked disabled><span><b>Sécurité</b><small>connexion à ton compte, export des clients, mot de passe : toujours actif</small></span></label>
      <label class="sw"><input type="checkbox" id="p-calme" checked><span><b>Heures calmes (23 h – 7 h)</b><small>les notifications arrivent sans son ni vibration, sauf la sécurité</small></span></label>
    </div>
  </section>
</div>

<section class="panel">
  <h2>Mes appareils qui reçoivent les notifications</h2>
  <div class="list" id="appareils"><p style="color:var(--soft);margin:0">Chargement…</p></div>
</section>

<section class="panel app-info">
  <h2>Bon à savoir</h2>
  <ul>
    <li>Tu ne reçois que les actions de <b>ton associé</b>, jamais les tiennes.</li>
    <li>Plusieurs actions d'affilée sont regroupées en une seule notification, comme sur WhatsApp.</li>
    <li>Sur l'écran verrouillé, il n'y a ni nom ni numéro de client : seulement le n° de commande, la montre et le prix.</li>
    <li>En touchant une notification, l'appli s'ouvre sur la commande ou la montre concernée, allumée en doré.</li>
    <li>Les notifications ne marchent que quand le site est <b>en ligne en HTTPS</b> (pas avec WAMP en local sur le téléphone).</li>
  </ul>
</section>
</div>
<div class="toasts" id="toasts" aria-live="polite"></div>
<script src="<?= asset('assets/js/app.js', '../') ?>"></script>
<script src="<?= asset('admin/admin.js', '../') ?>"></script>
<?php admin_bas();
