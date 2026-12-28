<?php
// Page « Visites » : combien de personnes viennent, d'où, et quelles montres elles regardent (voir inc/visites.php).
require __DIR__ . '/_base.php';
require __DIR__ . '/../inc/visites.php';
$moi = exiger_admin();

$jours = ($_GET['p'] ?? '') === '30' ? 30 : 7;
$s = visites_stats($jours);
$nb = fn(int $n) => number_format($n, 0, ',', ' ');
$pct = fn(int $n, int $total) => $total ? round($n * 100 / $total, $n * 100 / $total < 10 ? 1 : 0) : 0;
$pctTxt = fn(int $n, int $total) => str_replace('.', ',', (string)$pct($n, $total)) . ' %';
$dateFr = fn(string $j, bool $court = true) => $court
    ? ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'][(int)date('w', strtotime($j))] . ' ' . date('j', strtotime($j))
    : date('d/m', strtotime($j));
$max = max(1, ...array_values($s['jours']));
$parcours = ['Visites' => $s['total'], 'Ont regardé des montres' => $s['vu'], 'Ont choisi une montre' => $s['choisi'], 'Commandes reçues' => $s['commandes']];
$lien = rtrim(SITE_URL ?: url_site(), '/') . '/?src=';

// Une ligne « nom, nombre, % » avec sa barre
$barre = function (string $nom, int $n, int $total) use ($nb, $pct, $pctTxt): void { ?>
  <div class="vi-l"><div><span><?= e($nom) ?></span><span><?= $nb($n) ?> <small>· <?= $pctTxt($n, $total) ?></small></span></div><i><b style="width:<?= min(100, $pct($n, $total)) ?>%"></b></i></div>
<?php };

admin_haut('Visites', 'visites');
?>
<div class="vl vi">
  <div class="vl-top">
    <div><h1 class="t">Visites</h1><p class="lead" style="margin:0">Combien de personnes viennent sur le site, d'où, et ce qu'elles regardent. Ni les robots connus ni l'équipe connectée ne sont comptés.</p></div>
    <nav class="vl-seg" aria-label="Période">
      <?php foreach ([7, 30] as $j): ?><a href="visites.php?p=<?= $j ?>" class="<?= $j === $jours ? 'on' : '' ?>"<?= $j === $jours ? ' aria-current="page"' : '' ?>><?= $j ?> jours</a><?php endforeach; ?>
    </nav>
  </div>

  <?php if (!$s['premier']): ?>
  <div class="vi-c"><h2>Le comptage est en place</h2><p class="vl-aide" style="margin:0">Aucune visite pour l'instant. Les chiffres apparaîtront ici dès qu'un visiteur ouvrira le site. Pour essayer, ouvre le site avec ton téléphone, sans être connecté à l'admin.</p></div>
  <?php else: ?>
  <?php if ($s['premier'] > $s['debut']): ?><p class="vl-aide">Le comptage a commencé le <b><?= date('d/m/Y', strtotime($s['premier'])) ?></b> : les jours d'avant sont vides.</p><?php endif; ?>

  <div class="vl-kpis">
    <div class="vl-kp"><b><?= $nb($s['total']) ?></b><span>visite<?= $s['total'] > 1 ? 's' : '' ?></span><span><?php if ($s['evolution'] === null): ?>pas encore de comparaison<?php else: ?><?= ($s['evolution'] > 0 ? '+' : ($s['evolution'] < 0 ? '−' : '')) . $nb(abs($s['evolution'])) ?> % par rapport aux <?= $jours ?> jours d'avant<?php endif; ?></span></div>
    <div class="vl-kp"><b><?= $nb($s['vues']) ?></b><span>montre<?= $s['vues'] > 1 ? 's' : '' ?> vue<?= $s['vues'] > 1 ? 's' : '' ?></span><span><?= $s['total'] ? str_replace('.', ',', (string)round($s['vues'] / $s['total'], 1)) : 0 ?> par visite</span></div>
    <div class="vl-kp"><b><?= $nb($s['commandes']) ?></b><span>commande<?= $s['commandes'] > 1 ? 's' : '' ?> reçue<?= $s['commandes'] > 1 ? 's' : '' ?></span><span><?= $pctTxt($s['commandes'], $s['total']) ?> des visites</span></div>
    <div class="vl-kp"><b><?= $pctTxt($s['mobile'], $s['total']) ?></b><span>sur téléphone</span><span><?= $nb($s['mobile']) ?> visite<?= $s['mobile'] > 1 ? 's' : '' ?></span></div>
  </div>

  <section class="vi-c">
    <h2>Visites par jour</h2>
    <div class="vi-g n<?= $jours ?>" role="list">
      <?php $i = 0; foreach ($s['jours'] as $j => $n): $i++; $date = $dateFr($j, $jours === 7); ?>
      <div role="listitem" tabindex="0" title="<?= e($date . ' : ' . $n . ' visite' . ($n > 1 ? 's' : '')) ?>" aria-label="<?= e($date . ' : ' . $n . ' visite' . ($n > 1 ? 's' : '')) ?>">
        <em><?= $n ?></em><i style="height:calc((100% - 46px) * <?= round($n / $max, 4) ?>)"></i><small><?= $jours === 7 || ($jours - $i) % 5 === 0 ? e($date) : '' ?></small>
      </div>
      <?php endforeach; ?>
    </div>
  </section>

  <div class="vi-2">
    <section class="vi-c"><h2>D'où ils viennent</h2>
      <?php foreach ($s['origines'] as $o => $n) $barre(VISITES_ORIGINES[$o] ?? 'Autres sites', $n, $s['total']); ?>
      <?php if (!$s['origines']): ?><p class="vl-aide">Aucune visite sur cette période.</p><?php endif; ?>
    </section>
    <section class="vi-c"><h2>Jusqu'à la commande</h2>
      <?php foreach ($parcours as $nom => $n) $barre($nom, $n, $s['total']); ?>
    </section>
  </div>

  <section class="vi-c">
    <h2>Montres les plus vues</h2>
    <p class="vl-aide">Une montre est « vue » quand elle reste au moins une seconde à l'écran, et « choisie » quand le client appuie sur « Choisir » ou la met dans son coffret. Les montres en haut de la collection sont forcément plus vues.</p>
    <?php if ($s['montres']): ?>
    <div class="vi-t" role="table" aria-label="Montres les plus vues">
      <div role="row" class="tete"><span role="columnheader">Montre</span><span role="columnheader">Vues</span><span role="columnheader">Choisies</span><span role="columnheader">Commandes</span></div>
      <?php foreach ($s['montres'] as $m): $p = $m['p']; ?>
      <div role="row">
        <span role="cell" class="vi-m"><?php if (!empty($p['img'])): ?><img class="vl-ph" src="../<?= e($p['img']) ?>" alt="" loading="lazy"><?php else: ?><span class="vl-ph"></span><?php endif; ?>
          <span><a href="catalogue.php?fiche=<?= e(rawurlencode($m['ref'])) ?>"><?= e($p['nom'] ?? 'Montre supprimée') ?></a><small><span class="code-pf"><?= e($m['ref']) ?></span><?php if ($m['a_revoir']): ?> <em>Très vue, peu choisie : regarde son prix et ses photos</em><?php endif; ?></small></span></span>
        <span role="cell"><?= $nb($m['vues']) ?></span><span role="cell"><?= $nb($m['choix']) ?></span><span role="cell"><?= $nb($m['commandes']) ?></span>
      </div>
      <?php endforeach; ?>
    </div>
    <?php else: ?><p class="vl-aide" style="margin:0">Aucune montre vue sur cette période.</p><?php endif; ?>
  </section>
  <?php endif; ?>

  <section class="vi-c">
    <h2>Tes liens à partager</h2>
    <p class="vl-aide">Instagram et WhatsApp ne disent pas toujours d'où vient le visiteur. Avec ces liens, la visite est rangée au bon endroit. Mets le premier dans ta bio Instagram.</p>
    <?php foreach (['instagram', 'whatsapp', 'facebook', 'tiktok'] as $o): ?>
    <div class="vi-lien"><span><?= VISITES_ORIGINES[$o] ?></span><code><?= e($lien . $o) ?></code><button type="button" class="sbtn" data-copier="<?= e($lien . $o) ?>">Copier</button></div>
    <?php endforeach; ?>
  </section>
</div>
<script nonce="<?= nonce() ?>">
document.querySelectorAll("[data-copier]").forEach(b => b.addEventListener("click", async () => {
  try { await navigator.clipboard.writeText(b.dataset.copier); b.textContent = "Copié"; }
  catch (e) { getSelection().selectAllChildren(b.previousElementSibling); b.textContent = "Sélectionné"; }
  setTimeout(() => b.textContent = "Copier", 2000);
}));
</script>
<?php admin_bas();
