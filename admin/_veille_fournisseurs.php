<?php
// Onglet « Mes fournisseurs » de la page Fournisseurs (inclus par veille.php) : modifier ou supprimer un fournisseur.
if (!isset($o, $fourn, $montres)) exit;
$enCommande = fourn_commandes_en_cours();
$masquees = db()->query('SELECT fournisseur_id, COUNT(*) FROM produits WHERE actif = 0 AND fournisseur_id IS NOT NULL GROUP BY fournisseur_id')->fetchAll(PDO::FETCH_KEY_PAIR);
$pl = fn(int $n, string $mot = 'montre') => $n . ' ' . $mot . ($n > 1 ? 's' : '');
?>
<p class="vl-aide">Modifie un nom, une couleur ou un site, ou supprime un fournisseur dont tu ne veux plus. Pour en ajouter un : <a href="catalogue.php">Catalogue</a>, en ajoutant une montre.</p>
<div class="vl-list">
<?php foreach ($fourn as $f):
  $n = $f['montres'];
  $liens = count(array_filter($montres, fn($m) => (int)$m['fournisseur_id'] === $f['id'] && !empty($lignes[$m['ref']]['lien'])));
  $manuel = reglage_lecture($f['nom'])['mode'] === 'manuel'; ?>
  <div class="vl-fo" id="f-<?= $f['id'] ?>">
    <i class="vl-pt" style="background:<?= e($f['couleur']) ?>"></i>
    <div class="vl-fo-n"><b><?= e($f['nom']) ?></b><small><?= $pl($n) ?><?= $f['site'] ? ' · ' . e(domaine_de($f['site'])) : '' ?></small></div>
    <span class="vl-fo-e<?= $manuel || !$liens ? '' : ' ok' ?>"><?= $manuel ? 'À vérifier à la main' : ($liens ? 'Lu chaque nuit · ' . $pl($liens, 'lien') : ($n ? 'Aucun lien : pas lu la nuit' : 'Vide')) ?></span>
    <div class="vl-acts"><button class="sbtn" type="button" data-ouvre="mod-<?= $f['id'] ?>" aria-label="Modifier <?= e($f['nom']) ?>">Modifier</button><button class="sbtn red" type="button" data-ouvre="sup-<?= $f['id'] ?>" aria-label="Supprimer <?= e($f['nom']) ?>">Supprimer</button></div>
  </div>

  <dialog class="vl-dlg" id="mod-<?= $f['id'] ?>" aria-labelledby="mt-<?= $f['id'] ?>">
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="fourn_modifier"><input type="hidden" name="id" value="<?= $f['id'] ?>">
      <h2 id="mt-<?= $f['id'] ?>">Modifier <?= e($f['nom']) ?></h2>
      <label>Nom <input name="nom" value="<?= e($f['nom']) ?>" minlength="2" maxlength="60" required autocomplete="off"></label>
      <label>Site <input name="site" value="<?= e($f['site'] ?? '') ?>" maxlength="250" placeholder="https://…" inputmode="url" autocomplete="off" spellcheck="false"></label>
      <fieldset><legend>Couleur de sa pastille</legend><div class="vl-coul">
        <label title="Couleur actuelle"><input type="radio" name="couleur" value="<?= e($f['couleur']) ?>" checked><i style="background:<?= e($f['couleur']) ?>"></i><span class="sr-only">Couleur actuelle</span></label>
        <?php foreach (COULEURS_PROPOSEES as $c => $t):
          if (strcasecmp($c, $f['couleur']) === 0) continue;
          foreach ($fourn as $x) if ($x['id'] !== $f['id'] && ecart_couleurs($x['couleur'], $c) < 60) continue 2; ?>
        <label title="<?= e($t) ?>"><input type="radio" name="couleur" value="<?= $c ?>"><i style="background:<?= $c ?>"></i><span class="sr-only"><?= e($t) ?></span></label>
        <?php endforeach; ?>
      </div></fieldset>
      <p class="vl-dlg-p">Changer le nom ne change ni les montres, ni leurs liens, ni la vérification de nuit.</p>
      <div class="vl-dlg-b"><button class="sbtn gold" type="submit">Enregistrer</button><button class="sbtn" type="button" data-ferme>Annuler</button></div>
    </form>
  </dialog>

  <dialog class="vl-dlg" id="sup-<?= $f['id'] ?>" aria-labelledby="st-<?= $f['id'] ?>">
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="fourn_supprimer"><input type="hidden" name="id" value="<?= $f['id'] ?>"><input type="hidden" name="attendu" value="<?= $n ?>">
      <h2 id="st-<?= $f['id'] ?>"><?= $n ? e($f['nom']) . ' a encore ' . $pl($n) : 'Supprimer ' . e($f['nom']) . ' ?' ?></h2>
      <?php if (count($fourn) < 2): ?>
      <p class="vl-dlg-p">C'est ton seul fournisseur. Ajoute d'abord le nouveau, puis supprime celui-ci.</p>
      <div class="vl-dlg-b"><button class="sbtn" type="button" data-ferme>Fermer</button></div>
      <?php else: ?>
      <?php if (!$n): ?>
      <p class="vl-dlg-p">Aucune montre en ligne ne l'utilise. Il disparaît de la liste et sa couleur redevient libre.</p>
      <?php else: ?>
      <p class="vl-dlg-p">Que faire de <?= $n > 1 ? 'ces montres' : 'cette montre' ?> avant de le supprimer ?</p>
      <label class="vl-choix"><input type="radio" name="choix" value="deplacer" required><span><b><?= $n > 1 ? 'Les envoyer' : "L'envoyer" ?> chez un autre fournisseur</b>
        <select name="vers" aria-label="Fournisseur qui reçoit les montres"><?php foreach ($fourn as $x): if ($x['id'] === $f['id']) continue; ?><option value="<?= $x['id'] ?>"><?= e($x['nom']) ?></option><?php endforeach; ?></select>
        <small><?= $n > 1 ? 'Leurs liens actuels seront effacés' : 'Son lien actuel sera effacé' ?> : il faudra coller <?= $n > 1 ? 'les nouveaux' : 'le nouveau' ?>. Les prix et le stock ne changent pas.</small></span></label>
      <label class="vl-choix"><input type="radio" name="choix" value="retirer" required><span><b><?= $n > 1 ? 'Les retirer' : 'La retirer' ?> du site</b><small><?= $n > 1 ? 'Elles restent' : 'Elle reste' ?> dans le Catalogue, sans fournisseur. Tu peux <?= $n > 1 ? 'les' : 'la' ?> remettre en ligne plus tard.</small></span></label>
      <?php if (!empty($enCommande[$f['id']])): ?><p class="vl-dlg-p att"><b><?= $pl($enCommande[$f['id']], 'commande') ?> en cours</b> avec ses montres : note bien chez qui les acheter avant de supprimer.</p><?php endif; ?>
      <?php if ($n > FOURN_CONFIRMER): ?><label>Pour confirmer, écris « <?= e($f['nom']) ?> » <input name="confirme" required autocomplete="off" spellcheck="false"></label><?php endif; ?>
      <?php endif; ?>
      <?php if (!empty($masquees[$f['id']])): ?><p class="vl-dlg-p"><?= $pl((int)$masquees[$f['id']]) ?> déjà hors du site n'<?= $masquees[$f['id']] > 1 ? 'auront' : 'aura' ?> plus de fournisseur.</p><?php endif; ?>
      <div class="vl-dlg-b"><button class="sbtn vl-suppr" type="submit">Supprimer</button><button class="sbtn" type="button" data-ferme>Annuler</button></div>
      <?php endif; ?>
    </form>
  </dialog>
<?php endforeach; ?>
</div>
<script nonce="<?= nonce() ?>">
document.querySelectorAll("[data-ouvre]").forEach(b => b.addEventListener("click", () => {
  const d = document.getElementById(b.dataset.ouvre);
  d.querySelector("form").reset(); d.showModal();
}));
document.querySelectorAll(".vl-dlg").forEach(d => {
  d.addEventListener("click", ev => { if (ev.target === d || ev.target.closest("[data-ferme]")) d.close(); });
  const vers = d.querySelector("select[name=vers]");   // choisir un fournisseur coche « envoyer »
  if (vers) vers.addEventListener("change", () => { d.querySelector("input[value=deplacer]").checked = true; });
  // un double clic ne doit pas envoyer deux fois
  d.querySelector("form").addEventListener("submit", ev => { const b = ev.target.querySelector("[type=submit]"); if (b) b.disabled = true; });
});
</script>
