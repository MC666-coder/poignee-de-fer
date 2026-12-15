<?php
// Page « Coffrets » : coffrets cadeaux préparés (2 à 6 montres du catalogue) et remise des coffrets sur mesure.
require __DIR__ . '/_base.php';
$moi = exiger_admin();

function coffret_ligne(string $ref): ?array {
    $st = db()->prepare('SELECT * FROM coffrets WHERE ref = ?');
    $st->execute([$ref]);
    return $st->fetch() ?: null;
}
function nouvelle_ref_coffret(): string {
    $max = 0;
    foreach (db()->query('SELECT ref FROM coffrets') as $r) if (preg_match('/^CF-(\d+)$/', $r['ref'], $m)) $max = max($max, (int)$m[1]);
    return sprintf('CF-%02d', $max + 1);
}
function flash_cf(string $type, string $txt): void { $_SESSION['flash_coffrets'] = [$type, $txt]; }

$montres = db()->query('SELECT ref, nom, cat, prix, img, marque_id FROM produits WHERE actif = 1 ORDER BY cat, prix')->fetchAll();
$marquesEnLigne = array_filter(marques(), fn($m) => $m['montres'] > 0);
$refs_ok = array_column($montres, 'ref');
$err = [];
$v = ['ref' => '', 'nom' => '', 'theme' => '', 'description' => '', 'remise' => 10, 'badge' => '', 'actif' => 1, 'montres' => []];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if (!csrf_ok()) $err[] = 'La page a expiré. Réessayez.';
    elseif ($action === 'remise_sur_mesure') {
        $r = (int)($_POST['remise_sur_mesure'] ?? -1);
        if ($r < 0 || $r > 50) $err[] = 'La remise des coffrets sur mesure doit être entre 0 et 50 %.';
        else {
            $avant = remise_sur_mesure();
            reglage('remise_sur_mesure', (string)$r);
            if ($avant !== $r) journaliser($moi['identifiant'], 'catalogue', 'modifiee', 'SUR-MESURE', "a réglé la remise des coffrets sur mesure à $r % (avant : $avant %)");
            flash_cf('ok', "Les coffrets composés par les clients ont maintenant $r % de remise.");
            rediriger('coffrets.php');
        }
    } elseif (in_array($action, ['basculer', 'supprimer'], true)) {
        $c = coffret_ligne((string)($_POST['ref'] ?? ''));
        if (!$c) $err[] = 'Coffret introuvable.';
        elseif ($action === 'basculer') {
            db()->prepare('UPDATE coffrets SET actif = ? WHERE id = ?')->execute([$c['actif'] ? 0 : 1, $c['id']]);
            journaliser($moi['identifiant'], 'catalogue', $c['actif'] ? 'retiree' : 'remise', $c['ref'], ($c['actif'] ? 'a retiré du site' : 'a remis en ligne') . " le coffret « {$c['nom']} »");
            flash_cf('ok', $c['actif'] ? "« {$c['nom']} » n'est plus visible sur le site." : "« {$c['nom']} » est de nouveau en ligne.");
            rediriger('coffrets.php');
        } else {
            db()->prepare('DELETE FROM coffret_montres WHERE coffret_id = ?')->execute([$c['id']]);
            db()->prepare('DELETE FROM coffrets WHERE id = ?')->execute([$c['id']]);
            db()->prepare("DELETE FROM promotions WHERE cible_type = 'coffret' AND cible_ref = ?")->execute([$c['ref']]);
            journaliser($moi['identifiant'], 'catalogue', 'supprimee', $c['ref'], "a supprimé le coffret « {$c['nom']} »");
            flash_cf('ok', "Le coffret « {$c['nom']} » est supprimé.");
            rediriger('coffrets.php');
        }
    } elseif ($action === 'enregistrer') {
        $v = [
            'ref' => (string)($_POST['ref'] ?? ''), 'nom' => trim((string)($_POST['nom'] ?? '')), 'theme' => trim(preg_replace('/\s+/u', ' ', (string)($_POST['theme'] ?? ''))),
            'description' => trim((string)($_POST['description'] ?? '')), 'remise' => (int)($_POST['remise'] ?? -1),
            'badge' => trim((string)($_POST['badge'] ?? '')), 'actif' => empty($_POST['actif']) ? 0 : 1,
            'montres' => array_values(array_unique(array_intersect(array_map('strval', (array)($_POST['montres'] ?? [])), $refs_ok))),
        ];
        $exist = $v['ref'] !== '' ? coffret_ligne($v['ref']) : null;
        if ($v['ref'] !== '' && !$exist) $err[] = 'Coffret introuvable.';
        if (mb_strlen($v['nom']) < 2 || mb_strlen($v['nom']) > 120) $err[] = 'Donnez un nom au coffret (ex. « Nos deux poignets »).';
        if (mb_strlen($v['theme']) < 2 || mb_strlen($v['theme']) > 40) $err[] = 'Écrivez le thème du coffret (2 à 40 caractères, ex. « Saint-Valentin »).';
        if ($v['remise'] < 0 || $v['remise'] > 50) $err[] = 'La remise doit être entre 0 et 50 %.';
        if (count($v['montres']) < COFFRET_MIN) $err[] = 'Cochez au moins ' . COFFRET_MIN . ' montres.';
        if (count($v['montres']) > COFFRET_MAX) $err[] = COFFRET_MAX . ' montres maximum par coffret.';
        if (mb_strlen($v['description']) > 255) $err[] = 'La description est trop longue (255 caractères maximum).';
        if (mb_strlen($v['badge']) > 40) $err[] = "L'étiquette est trop longue (40 caractères maximum).";
        if (!$err) {
            if ($exist) {
                db()->prepare('UPDATE coffrets SET nom = ?, theme = ?, description = ?, remise = ?, badge = ?, actif = ? WHERE id = ?')
                    ->execute([$v['nom'], $v['theme'], $v['description'] ?: null, $v['remise'], $v['badge'] ?: null, $v['actif'], $exist['id']]);
                $id = (int)$exist['id']; $ref = $exist['ref'];
                db()->prepare('DELETE FROM coffret_montres WHERE coffret_id = ?')->execute([$id]);
            } else {
                $ref = nouvelle_ref_coffret();
                db()->prepare('INSERT INTO coffrets (ref, nom, theme, description, remise, badge, actif, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$ref, $v['nom'], $v['theme'], $v['description'] ?: null, $v['remise'], $v['badge'] ?: null, $v['actif'], now()]);
                $id = (int)db()->lastInsertId();
            }
            $ins = db()->prepare('INSERT INTO coffret_montres (coffret_id, produit_ref, position) VALUES (?, ?, ?)');
            foreach ($v['montres'] as $i => $r) $ins->execute([$id, $r, $i]);
            $o = coffret_vers_page(coffret_ligne($ref), false);
            journaliser($moi['identifiant'], 'catalogue', $exist ? 'modifiee' : 'ajoutee', $ref, ($exist ? 'a modifié' : 'a créé') . " le coffret « {$v['nom']} » (" . count($v['montres']) . ' montres · ' . fcfa($o['prix']) . ')');
            flash_cf('ok', ($exist ? "« {$v['nom']} » est mis à jour" : "« {$v['nom']} » est créé") . ' : ' . fcfa($o['prix']) . ' au lieu de ' . fcfa($o['prix_separes']) . '.');
            rediriger('coffrets.php');
        }
    }
} elseif (isset($_GET['modifier']) && ($c = coffret_ligne((string)$_GET['modifier']))) {
    $st = db()->prepare('SELECT produit_ref FROM coffret_montres WHERE coffret_id = ? ORDER BY position, id');
    $st->execute([$c['id']]);
    $v = ['ref' => $c['ref'], 'nom' => $c['nom'], 'theme' => theme_lisible((string)$c['theme']), 'description' => (string)$c['description'], 'remise' => (int)$c['remise'],
          'badge' => (string)$c['badge'], 'actif' => (int)$c['actif'], 'montres' => $st->fetchAll(PDO::FETCH_COLUMN)];
}

$flash = $_SESSION['flash_coffrets'] ?? null;
unset($_SESSION['flash_coffrets']);
$liste = array_map(fn($c) => coffret_vers_page($c, false) + ['actif' => (int)$c['actif']], db()->query('SELECT * FROM coffrets ORDER BY actif DESC, cree_le DESC, id DESC')->fetchAll());
$promos = promos_en_cours();
// Idées de thèmes : ceux déjà utilisés d'abord, puis les suggestions
$themes = array_values(array_unique(array_merge(array_map(fn($o) => $o['theme_label'], $liste), THEMES_SUGGERES)));

admin_haut('Coffrets', 'coffrets');
?>
<div class="head">
  <div><h1 class="t">Coffrets</h1><p class="lead" style="margin:0">Réunissez 2 montres ou plus du catalogue dans un coffret cadeau. Prix = les montres additionnées, moins la remise du coffret.</p></div>
  <a class="sbtn" href="../index.php?depuis=coffrets#coffrets">Voir les coffrets sur le site ↗</a>
</div>
<?php if ($flash): ?><div class="msg <?= $flash[0] ?>"><?= e($flash[1]) ?></div><?php endif; ?>
<?php foreach ($err as $m): ?><div class="msg err"><?= e($m) ?></div><?php endforeach; ?>

<div class="panel">
  <h2>Coffrets composés par les clients</h2>
  <p class="lead" style="margin-top:0">Sur le site, chaque montre a un bouton « + Coffret » : le client choisit ses montres (de <?= COFFRET_MIN ?> à <?= COFFRET_MAX ?>) et reçoit cette remise automatiquement.</p>
  <form class="f cf-inline" method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="remise_sur_mesure">
    <label>Remise (%) <input name="remise_sur_mesure" type="number" min="0" max="50" value="<?= remise_sur_mesure() ?>" inputmode="numeric"></label>
    <button class="btn gold" type="submit">Enregistrer</button>
  </form>
</div>

<div class="panel" id="form">
  <h2><?= $v['ref'] ? 'Modifier « ' . e($v['nom']) . ' »' : 'Nouveau coffret' ?></h2>
  <form class="f" method="post" id="cform" action="coffrets.php">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="enregistrer">
    <input type="hidden" name="ref" value="<?= e($v['ref']) ?>">
    <div class="two-col">
      <label>Nom du coffret <input name="nom" maxlength="120" required placeholder="Nos deux poignets" value="<?= e($v['nom']) ?>"></label>
      <label>Thème <span class="opt">(écrivez le vôtre ou choisissez une idée)</span>
        <input name="theme" list="themes" maxlength="40" required placeholder="Saint-Valentin, Meilleurs amis…" value="<?= e($v['theme']) ?>" autocomplete="off">
        <datalist id="themes"><?php foreach ($themes as $t): ?><option value="<?= e($t) ?>"><?php endforeach; ?></datalist>
      </label>
    </div>
    <div>
      <div style="font-size:14px;font-weight:500;margin-bottom:8px">Montres du coffret <span class="opt">(de <?= COFFRET_MIN ?> à <?= COFFRET_MAX ?>)</span></div>
      <div class="p-filtres">
        <input type="search" id="cf-cherche" class="p-cherche" placeholder="Rechercher une montre : nom, référence, pour lui ou pour elle" aria-label="Rechercher une montre" autocomplete="off">
        <select id="cf-marque" class="p-marque" aria-label="Filtrer par marque"><option value="">Toutes les marques</option>
          <?php foreach ($marquesEnLigne as $mq): ?><option value="<?= (int)$mq['id'] ?>"><?= e($mq['nom']) ?> (<?= (int)$mq['montres'] ?>)</option><?php endforeach; ?></select>
      </div>
      <div class="cf-pick" id="cf-pick">
        <?php foreach ($montres as $m): ?>
          <label class="cf-m" data-marque="<?= (int)$m['marque_id'] ?>" data-cherche="<?= e(nom_court($m['nom']) . ' ' . $m['nom'] . ' ' . $m['ref'] . ' ' . (noms_marques()[(int)$m['marque_id']] ?? '') . ' ' . (CATEGORIES[$m['cat']] ?? '')) ?>"><input type="checkbox" name="montres[]" value="<?= e($m['ref']) ?>" data-prix="<?= (int)$m['prix'] ?>" <?= in_array($m['ref'], $v['montres'], true) ? 'checked' : '' ?>>
            <?php if ($m['img']): ?><img src="../<?= e($m['img']) ?>" alt="" loading="lazy"><?php else: ?><span class="noimg"></span><?php endif; ?>
            <span><b><?= e(nom_court($m['nom'])) ?></b><small><span class="code-pf"><?= e($m['ref']) ?></span> <?= e(CATEGORIES[$m['cat']] ?? $m['cat']) ?> · <?= fcfa((int)$m['prix']) ?></small></span>
          </label>
        <?php endforeach; ?>
      </div>
      <p class="cf-aucune" id="cf-aucune" hidden>Aucune montre ne correspond à cette recherche.</p>
    </div>
    <div class="two-col">
      <label>Remise du coffret (%) <input name="remise" id="cf-remise" type="number" min="0" max="50" inputmode="numeric" value="<?= (int)$v['remise'] ?>"></label>
      <div class="cf-total" id="cf-total" aria-live="polite"></div>
    </div>
    <label>Description <span class="opt">(facultatif)</span><textarea name="description" maxlength="255" placeholder="Deux montres assorties, livrées dans leur écrin."><?= e($v['description']) ?></textarea></label>
    <div class="two-col">
      <label>Étiquette <span class="opt">(facultatif, ex. Saint-Valentin)</span><input name="badge" maxlength="40" value="<?= e($v['badge']) ?>"></label>
      <label class="sans" style="align-self:end"><input type="checkbox" name="actif" value="1" style="width:auto;min-height:0" <?= $v['actif'] ? 'checked' : '' ?>> Visible sur le site</label>
    </div>
    <div class="two-col">
      <button class="btn gold" type="submit"><?= $v['ref'] ? 'Enregistrer les modifications' : 'Créer le coffret' ?></button>
      <?php if ($v['ref']): ?><a class="btn ghost" href="coffrets.php">Annuler</a><?php endif; ?>
    </div>
  </form>
</div>

<div class="panel">
  <h2>Coffrets (<?= count($liste) ?>)</h2>
  <?php if (!$liste): ?><p class="lead">Aucun coffret pour le moment. Créez le premier ci-dessus.</p><?php endif; ?>
  <div class="cf-list">
    <?php foreach ($liste as $o): $pr = $promos['coffret:' . $o['id']] ?? null; ?>
      <div class="cf-item<?= $o['actif'] ? '' : ' off' ?>">
        <div class="mosa n<?= max(1, min(4, count($o['montres']))) ?>"><?php foreach (array_slice($o['montres'], 0, 4) as $m): ?><?php if ($m['img']): ?><img src="../<?= e($m['img']) ?>" alt=""><?php else: ?><span></span><?php endif; ?><?php endforeach; ?></div>
        <div class="cf-txt">
          <small><?= e($o['id']) ?> · <?= e($o['theme_label']) ?><?= $o['actif'] ? '' : ' · retiré du site' ?><?= $pr ? ' · en promo' : '' ?></small>
          <b><?= e($o['nom']) ?></b>
          <span><?= e(implode(' + ', array_column($o['montres'], 'court'))) ?></span>
          <?php if (count($o['montres']) < COFFRET_MIN): ?><em class="cf-warn">Moins de <?= COFFRET_MIN ?> montres en ligne : ce coffret est caché du site.</em><?php endif; ?>
          <span class="cf-prix"><?= fcfa($o['prix']) ?> <s><?= fcfa($o['prix_separes']) ?></s> · -<?= $o['remise'] ?> %</span>
        </div>
        <div class="cf-act">
          <a class="sbtn" href="coffrets.php?modifier=<?= e(rawurlencode($o['id'])) ?>#form">Modifier</a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="basculer"><input type="hidden" name="ref" value="<?= e($o['id']) ?>"><button class="sbtn" type="submit"><?= $o['actif'] ? 'Retirer du site' : 'Remettre en ligne' ?></button></form>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="supprimer"><input type="hidden" name="ref" value="<?= e($o['id']) ?>"><button class="sbtn red" type="submit" data-confirm="Confirmer la suppression">Supprimer</button></form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<script nonce="<?= nonce() ?>">
{
  const pick = document.getElementById("cf-pick"), remise = document.getElementById("cf-remise"), out = document.getElementById("cf-total");
  const f = n => n.toLocaleString("fr-FR").replace(/ | /g, " ") + " FCFA";
  const maj = () => {
    const c = [...pick.querySelectorAll("input:checked")];
    const somme = c.reduce((s, i) => s + +i.dataset.prix, 0);
    const r = Math.max(0, Math.min(50, +remise.value || 0));
    const prix = Math.round(somme * (100 - r) / 100 / 500) * 500;
    pick.querySelectorAll("input:not(:checked)").forEach(i => i.disabled = c.length >= <?= COFFRET_MAX ?>);
    out.innerHTML = c.length < <?= COFFRET_MIN ?> ? `<span>Cochez au moins <?= COFFRET_MIN ?> montres (${c.length} choisie${c.length > 1 ? "s" : ""}).</span>`
      : `<span>${c.length} montres · séparément ${f(somme)}</span><b>Prix du coffret : ${f(prix)}</b><span>Le client économise ${f(somme - prix)}</span>`;
  };
  pick.addEventListener("change", maj); remise.addEventListener("input", maj); maj();
  // Recherche dans les montres (sans accents ni majuscules) ; les montres cochées restent toujours visibles
  const plat = t => String(t || "").normalize("NFD").replace(/\p{M}/gu, "").toLowerCase();
  const cherche = document.getElementById("cf-cherche"), marque = document.getElementById("cf-marque"), aucune = document.getElementById("cf-aucune");
  const filtrer = () => {
    const mots = plat(cherche.value).split(/\s+/).filter(Boolean);
    let n = 0;
    pick.querySelectorAll(".cf-m").forEach(l => {
      const ok = l.querySelector("input").checked || ((!marque.value || l.dataset.marque === marque.value) && mots.every(m => plat(l.dataset.cherche).includes(m)));
      l.hidden = !ok; if (ok) n++;
    });
    aucune.hidden = n > 0;
  };
  cherche.addEventListener("input", filtrer); marque.addEventListener("change", filtrer);
}
</script>
<script src="<?= asset('assets/js/app.js', '../') ?>"></script>
<?php admin_bas();
