<footer class="band">
  <div class="cz">POIGNÉE DE FER</div>
  <div>Montres for him &amp; for her · Libreville</div>
  <div class="contacts">
    <a href="mailto:<?= e(EMAIL_BOUTIQUE) ?>"><?= e(EMAIL_BOUTIQUE) ?></a>
    <?php foreach (array_filter([WHATSAPP, WHATSAPP_2]) as $n): ?>
      <a href="https://wa.me/<?= e($n) ?>" target="_blank" rel="noopener">WhatsApp <?= e(tel_lisible($n)) ?></a>
    <?php endforeach; ?>
  </div>
  <nav class="legaux" aria-label="Informations légales">
    <a href="mentions-legales.php">Mentions légales</a>
    <a href="conditions-de-vente.php">Conditions de vente</a>
    <a href="confidentialite.php">Confidentialité</a>
  </nav>
  <div class="signature">
    © <?= date('Y') ?> <?= e(BOUTIQUE) ?> · Tous droits réservés<br>
    Site conçu et réalisé par
    <?php if (CREATEUR_CONTACT): ?><a href="<?= e(CREATEUR_CONTACT) ?>" target="_blank" rel="noopener author"><?= e(CREATEUR) ?></a>
    <?php else: ?><b><?= e(CREATEUR) ?></b><?php endif; ?>
  </div>
</footer>

<?php $page = basename($_SERVER['SCRIPT_NAME']); $cl = client(); ?>
<nav class="tabbar" aria-label="Navigation">
  <a href="index.php#top" class="<?= $page === 'index.php' ? 'on' : '' ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 11.5 12 4l9 7.5M5.5 9.5V20h13V9.5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></svg>Accueil</a>
  <a href="index.php#collection"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="6" fill="none" stroke="currentColor" stroke-width="1.7"/><path d="M9 3h6l1 3H8zM9 21h6l1-3H8zM12 9.5V12l1.8 1.2" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></svg>Montres</a>
  <a href="<?= e(wa_lien('Bonjour ' . BOUTIQUE . ' 👋 J\'ai une question sur vos montres.')) ?>" target="_blank" rel="noopener" class="wa"><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Z"/></svg>WhatsApp</a>
  <?php if ($cl): ?><a href="mes-commandes.php" class="<?= $page === 'mes-commandes.php' ? 'on' : '' ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9Zm0 0 8 4.5 8-4.5M12 12v9"/></svg>Commandes</a><?php endif; ?>
  <a href="<?= $cl ? 'compte.php' : 'connexion.php' ?>" class="<?= in_array($page, ['compte.php', 'connexion.php', 'inscription.php', 'mot-de-passe-oublie.php'], true) ? 'on' : '' ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.7" d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm-7 8a7 7 0 0 1 14 0"/></svg><?= $cl ? 'Mon compte' : 'Connexion' ?></a>
</nav>
<a class="fab" href="<?= e(wa_lien('Bonjour ' . BOUTIQUE . ' 👋 J\'ai une question sur vos montres.')) ?>" target="_blank" rel="noopener" aria-label="Nous écrire sur WhatsApp">
  <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.1-.3-.2-.5-.3Z"/></svg>
</a>
<script src="<?= asset('assets/js/app.js') ?>"></script>
<?php if (empty($_SESSION['admin'])): // visites : l'équipe connectée n'est pas comptée ?>
<script src="<?= asset('assets/js/visites.js') ?>"></script>
<?php endif; ?>
</body>
</html>
