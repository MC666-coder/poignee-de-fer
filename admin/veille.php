<?php
// Page « Fournisseurs à vérifier » : surveillance des montres chez leurs fournisseurs.
// Étape 2 : le lien de chaque montre chez son fournisseur (privé : jamais sur le site ni dans le Catalogue).
// Les onglets Prix, Stock et À vérifier arriveront avec le script de nuit.
require __DIR__ . '/_base.php';
require_once __DIR__ . '/../inc/veille.php';
$moi = exiger_admin();

$montres = db()->query('SELECT p.ref, p.nom, p.img, p.cat, p.fournisseur_id FROM produits p WHERE p.actif = 1 ORDER BY p.fournisseur_id, p.ref')->fetchAll();
$parRef = array_column($montres, null, 'ref');
$fourn = [];
foreach (fournisseurs() as $f) $fourn[$f['id']] = $f;
$fournisseurDe = fn(array $m) => $m['fournisseur_id'] !== null ? ($fourn[(int)$m['fournisseur_id']] ?? null) : null;

$err = [];
$action = (string)($_POST['action'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'selection') {
    // Enregistrer la sélection : chaque montre cochée, avec le lien écrit à l'écran (vide = effacer)
    if (!csrf_ok()) $err[] = 'La page a expiré. Réessayez.';
    else {
        $avant = veille_lignes();
        $faits = 0; $changes = 0; $erreurs = [];
        foreach (array_slice((array)($_POST['liens'] ?? []), 0, 500, true) as $ref => $brut) {
            $ref = (string)$ref; $m = $parRef[$ref] ?? null;
            if (!$m || !is_string($brut)) continue;
            [$lien, $e] = lien_fournisseur_valide($brut, $fournisseurDe($m));
            if ($e) { $erreurs[] = "$ref " . nom_court($m['nom']) . " : $e"; continue; }
            $ancien = $avant[$ref]['lien'] ?? null;
            if ($lien === null && !$ancien) continue;                   // cochée mais rien à enregistrer
            enregistrer_lien($ref, $lien);
            $faits++;
            if ($lien !== $ancien) $changes++;
        }
        if ($changes) journaliser($moi['identifiant'], 'catalogue', 'modifiee', null, "a modifié $changes lien" . ($changes > 1 ? 's' : '') . ' fournisseur');
        if ($faits) $_SESSION['flash_veille'] = ['ok', "$faits lien" . ($faits > 1 ? 's enregistrés' : ' enregistré') . ($changes ? " (dont $changes modifié" . ($changes > 1 ? 's' : '') . ')' : '') . '.'];
        elseif (!$erreurs) $_SESSION['flash_veille'] = ['ok', 'Aucun lien à enregistrer.'];
        $_SESSION['flash_veille_err'] = $erreurs;
        rediriger('veille.php' . (($_POST['vue'] ?? '') === 'tous' ? '?vue=tous' : ''));
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Boutons d'une seule montre : Enregistrer ou Effacer
    $ref = (string)($_POST['ref'] ?? '');
    $m = $parRef[$ref] ?? null;
    if (!csrf_ok()) $err[] = 'La page a expiré. Réessayez.';
    elseif (!$m) $err[] = 'Montre introuvable.';
    else {
        $effacer = $action === 'effacer';
        [$lien, $e] = $effacer ? [null, null] : lien_fournisseur_valide((string)($_POST['lien'] ?? ''), $fournisseurDe($m));
        if ($e) $err[] = nom_court($m['nom']) . ' : ' . $e;
        elseif (!$effacer && $lien === null) $err[] = 'Collez le lien de la montre chez le fournisseur.';
        else {
            enregistrer_lien($ref, $lien);
            journaliser($moi['identifiant'], 'catalogue', 'modifiee', $ref, ($lien ? 'a enregistré le lien fournisseur de ' : 'a effacé le lien fournisseur de ') . nom_court($m['nom']));
            $_SESSION['flash_veille'] = ['ok', ($lien ? 'Lien enregistré : ' : 'Lien effacé : ') . nom_court($m['nom']) . " ($ref)."];
            rediriger('veille.php' . (($_POST['vue'] ?? '') === 'tous' ? '?vue=tous' : '') . '#m-' . rawurlencode($ref));
        }
    }
}

$flash = $_SESSION['flash_veille'] ?? null;
$err = array_merge($err, $_SESSION['flash_veille_err'] ?? []);
unset($_SESSION['flash_veille'], $_SESSION['flash_veille_err']);
$lignes = veille_lignes();
$avec = count(array_filter($montres, fn($m) => !empty($lignes[$m['ref']]['lien'])));
$manquants = count($montres) - $avec;
$vue = ($_GET['vue'] ?? '') === 'tous' || !$manquants ? 'tous' : 'manquants';

admin_haut('Fournisseurs à vérifier', 'veille');
?>
<div class="vl">
  <div class="vl-top">
    <div><h1 class="t">Fournisseurs à vérifier</h1><p class="lead" style="margin:0">Chaque nuit, le script comparera ton catalogue avec les sites des fournisseurs. Pour ça, chaque montre a besoin de son lien chez son fournisseur.</p></div>
    <div class="vl-live"><span class="vl-dot off"></span><div><b>Script pas encore actif</b><br>Étape 2 sur 7 : les liens</div></div>
  </div>

  <?php if ($flash): ?><div class="msg <?= $flash[0] ?>"><?= e($flash[1]) ?></div><?php endif; ?>
  <?php foreach ($err as $m): ?><div class="msg err"><?= e($m) ?></div><?php endforeach; ?>

  <div class="vl-kpis">
    <div class="vl-kp s"><b><?= $avec ?></b><span>montres avec leur lien</span></div>
    <div class="vl-kp <?= $manquants ? 'a' : 's' ?>"><b><?= $manquants ?></b><span>liens manquants</span></div>
    <?php foreach ($fourn as $f): if (!$f['montres']) continue; $n = count(array_filter($montres, fn($m) => (int)$m['fournisseur_id'] === $f['id'] && !empty($lignes[$m['ref']]['lien']))); ?>
      <div class="vl-kp"><b><?= $n ?><small> / <?= $f['montres'] ?></small></b><span><i class="vl-pt" style="background:<?= e($f['couleur']) ?>"></i><?= e($f['nom']) ?></span></div>
    <?php endforeach; ?>
  </div>

  <div class="vl-bar">
    <div class="vl-seg" role="tablist" aria-label="Onglets">
      <span class="on" role="tab" aria-selected="true">Liens<?php if ($manquants): ?><em><?= $manquants ?></em><?php endif; ?></span>
      <span class="off" title="Arrive avec le script de nuit">Prix</span>
      <span class="off" title="Arrive avec le script de nuit">Stock</span>
      <span class="off" title="Arrive avec le script de nuit">À vérifier</span>
      <span class="off" title="Arrive avec le script de nuit">Historique</span>
    </div>
    <div class="vl-vue">
      <a href="veille.php" class="<?= $vue === 'manquants' ? 'on' : '' ?>">Manquants (<?= $manquants ?>)</a>
      <a href="veille.php?vue=tous" class="<?= $vue === 'tous' ? 'on' : '' ?>">Toutes (<?= count($montres) ?>)</a>
    </div>
  </div>
  <input type="search" id="vl-cherche" class="p-cherche" placeholder="Rechercher : nom, réf PF, fournisseur…" aria-label="Rechercher une montre" autocomplete="off">

  <?php if ($vue === 'manquants' && !$manquants): ?><p class="lead">Toutes les montres ont leur lien.</p><?php endif; ?>
  <div class="vl-list" id="vl-list">
    <?php foreach ($montres as $m):
      $l = $lignes[$m['ref']]['lien'] ?? null;
      if ($vue === 'manquants' && $l) continue;
      $f = $fournisseurDe($m); ?>
      <form class="vl-row<?= $l ? '' : ' manque' ?>" method="post" id="m-<?= e($m['ref']) ?>" data-cherche="<?= e($m['nom'] . ' ' . $m['ref'] . ' ' . ($f['nom'] ?? '')) ?>">
        <?= csrf_field() ?><input type="hidden" name="ref" value="<?= e($m['ref']) ?>"><input type="hidden" name="vue" value="<?= $vue ?>">
        <label class="vl-sel" title="Sélectionner"><input type="checkbox" class="vl-coche" aria-label="Sélectionner <?= e($m['ref']) ?>"></label>
        <?php if ($m['img']): ?><img class="vl-ph" src="../<?= e($m['img']) ?>" alt="" loading="lazy"><?php else: ?><span class="vl-ph"></span><?php endif; ?>
        <div class="vl-nm"><b><?= e(nom_court($m['nom'])) ?></b>
          <div class="vl-meta"><span class="code-pf"><?= e($m['ref']) ?></span><?php if ($f): ?><span class="vl-sup"><i class="vl-pt" style="background:<?= e($f['couleur']) ?>"></i><?= e($f['nom']) ?></span><?php else: ?><span class="vl-sup">Sans fournisseur</span><?php endif; ?></div></div>
        <input class="vl-lien" name="lien" data-ref="<?= e($m['ref']) ?>" data-avant="<?= e($l ?? '') ?>" type="url" inputmode="url" value="<?= e($l ?? '') ?>" placeholder="Coller le lien de la montre chez <?= e($f['nom'] ?? 'le fournisseur') ?>…" aria-label="Lien chez le fournisseur" autocomplete="off" spellcheck="false">
        <div class="vl-acts">
          <button class="sbtn gold" type="submit" name="action" value="lien">Enregistrer</button>
          <?php if ($l): ?><a class="sbtn" href="<?= e($l) ?>" target="_blank" rel="noopener noreferrer">Ouvrir ↗</a>
          <button class="sbtn ghost" type="submit" name="action" value="effacer" data-confirm="Effacer ce lien ?">Effacer</button><?php endif; ?>
        </div>
      </form>
    <?php endforeach; ?>
  </div>
  <p class="cf-aucune" id="vl-aucune" hidden>Aucune montre ne correspond à cette recherche.</p>
  <form method="post" id="vl-tout" class="vl-tout">
    <?= csrf_field() ?><input type="hidden" name="action" value="selection"><input type="hidden" name="vue" value="<?= $vue ?>">
    <label class="vl-tous"><input type="checkbox" id="vl-tous"> Tout sélectionner</label>
    <span id="vl-modifs">Aucune montre sélectionnée</span>
    <button class="sbtn gold" type="submit" id="vl-tout-btn" disabled>Enregistrer la sélection</button>
  </form>
  <p class="note">Ces liens restent dans l'admin : ils n'apparaissent ni sur le site, ni dans le Catalogue. Le lien doit mener au site du fournisseur de la montre (<?= e(implode(', ', array_filter(array_map(fn($f) => $f['site'] ? domaine_de($f['site']) : null, $fourn)))) ?>).</p>
</div>

<script nonce="<?= nonce() ?>">
{
  // Sélection : on coche des montres (ou « Tout sélectionner »), puis « Enregistrer la sélection »
  const lignes = [...document.querySelectorAll("#vl-list .vl-row")], tout = document.getElementById("vl-tout"), btn = document.getElementById("vl-tout-btn"),
        info = document.getElementById("vl-modifs"), tous = document.getElementById("vl-tous");
  const champ = l => l.querySelector(".vl-lien"), coche = l => l.querySelector(".vl-coche");
  const visibles = () => lignes.filter(l => !l.hidden);
  const choisies = () => lignes.filter(l => coche(l).checked);
  const modifiee = l => champ(l).value.trim() !== champ(l).dataset.avant;
  const maj = () => {
    lignes.forEach(l => { l.classList.toggle("modif", modifiee(l)); l.classList.toggle("choisie", coche(l).checked); });
    const n = choisies().length, m = lignes.filter(modifiee).length, v = visibles();
    btn.disabled = !n;
    btn.textContent = n ? `Enregistrer la sélection (${n})` : "Enregistrer la sélection";
    info.textContent = n ? `${n} montre${n > 1 ? "s sélectionnées" : " sélectionnée"}${m ? ` · ${m} lien${m > 1 ? "s modifiés" : " modifié"}` : ""}`
      : (m ? `${m} lien${m > 1 ? "s modifiés" : " modifié"} : cochez pour enregistrer` : "Aucune montre sélectionnée");
    tous.checked = v.length > 0 && v.every(l => coche(l).checked);
    tous.indeterminate = !tous.checked && v.some(l => coche(l).checked);
    tout.classList.toggle("actif", n > 0);
  };
  lignes.forEach(l => {
    champ(l).addEventListener("input", () => { if (modifiee(l)) coche(l).checked = true; maj(); });   // modifier un lien coche la montre
    champ(l).addEventListener("keydown", e => { if (e.key === "Enter") { e.preventDefault(); coche(l).checked = true; maj(); } });
    coche(l).addEventListener("change", maj);
    l.addEventListener("submit", () => tout.dataset.envoi = "1");
  });
  tous.addEventListener("change", () => { visibles().forEach(l => coche(l).checked = tous.checked); maj(); });
  tout.addEventListener("submit", e => {
    tout.querySelectorAll("input[name^=liens]").forEach(x => x.remove());
    const n = choisies();
    if (!n.length) { e.preventDefault(); return; }
    n.forEach(l => { const h = document.createElement("input"); h.type = "hidden"; h.name = `liens[${champ(l).dataset.ref}]`; h.value = champ(l).value.trim(); tout.appendChild(h); });
    tout.dataset.envoi = "1";
  });
  addEventListener("beforeunload", e => { if (lignes.some(modifiee) && !tout.dataset.envoi) e.preventDefault(); });

  const c = document.getElementById("vl-cherche");
  const plat = t => String(t || "").normalize("NFD").replace(/\p{M}/gu, "").toLowerCase();
  c.addEventListener("input", () => {
    const mots = plat(c.value).split(/\s+/).filter(Boolean);
    let n = 0;
    lignes.forEach(r => { const ok = mots.every(m => plat(r.dataset.cherche).includes(m)); r.hidden = !ok; if (ok) n++; });
    document.getElementById("vl-aucune").hidden = n > 0;
    maj();
  });
  maj();
}
</script>
<script src="<?= asset('assets/js/app.js', '../') ?>"></script>
<?php admin_bas();
