<?php
// Page « Promotions » : -X % ou -X FCFA sur une montre ou un coffret, avec dates de début et de fin facultatives.
require __DIR__ . '/_base.php';
$moi = exiger_admin();

$montres = db()->query('SELECT ref, nom, prix FROM produits WHERE actif = 1 ORDER BY cat, prix')->fetchAll();
$coffrets = array_values(array_filter(array_map(fn($c) => coffret_vers_page($c, false), db()->query('SELECT * FROM coffrets WHERE actif = 1 ORDER BY cree_le DESC')->fetchAll())));
// Prix normal de chaque cible (avant promotion)
$cibles = [];
foreach ($montres as $m) $cibles["produit:{$m['ref']}"] = ['nom' => nom_court($m['nom']), 'prix' => (int)$m['prix']];
foreach ($coffrets as $c) $cibles["coffret:{$c['id']}"] = ['nom' => 'Coffret « ' . $c['nom'] . ' »', 'prix' => (int)$c['prix']];

function nom_cible(array $p, array $cibles): string {
    if (isset($cibles["{$p['cible_type']}:{$p['cible_ref']}"])) return $cibles["{$p['cible_type']}:{$p['cible_ref']}"]['nom'];
    return ($p['cible_type'] === 'coffret' ? 'Coffret ' : 'Montre ') . $p['cible_ref'] . ' (plus en ligne)';
}
function texte_remise(array $p): string { return $p['type'] === 'pct' ? "-{$p['valeur']} %" : '-' . fcfa((int)$p['valeur']); }
function date_ok(string $d): bool { $t = DateTime::createFromFormat('!Y-m-d', $d); return $t && $t->format('Y-m-d') === $d; }

$err = [];
$v = ['cible' => '', 'type' => 'pct', 'valeur' => '', 'libelle' => '', 'debut' => '', 'fin' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if (!csrf_ok()) $err[] = 'La page a expiré. Réessayez.';
    elseif (in_array($action, ['basculer', 'supprimer'], true)) {
        $st = db()->prepare('SELECT * FROM promotions WHERE id = ?');
        $st->execute([(int)($_POST['id'] ?? 0)]);
        $p = $st->fetch();
        if (!$p) $err[] = 'Promotion introuvable.';
        else {
            $quoi = texte_remise($p) . ' sur ' . nom_cible($p, $cibles);
            if ($action === 'basculer') {
                db()->prepare('UPDATE promotions SET actif = ? WHERE id = ?')->execute([$p['actif'] ? 0 : 1, $p['id']]);
                journaliser($moi['identifiant'], 'catalogue', $p['actif'] ? 'retiree' : 'remise', $p['cible_ref'], ($p['actif'] ? 'a arrêté la promotion ' : 'a relancé la promotion ') . $quoi);
                $_SESSION['flash_promos'] = ['ok', $p['actif'] ? "Promotion arrêtée : $quoi." : "Promotion relancée : $quoi."];
            } else {
                db()->prepare('DELETE FROM promotions WHERE id = ?')->execute([$p['id']]);
                journaliser($moi['identifiant'], 'catalogue', 'supprimee', $p['cible_ref'], "a supprimé la promotion $quoi");
                $_SESSION['flash_promos'] = ['ok', "Promotion supprimée : $quoi."];
            }
            rediriger('promotions.php');
        }
    } elseif ($action === 'creer') {
        $v = ['cible' => (string)($_POST['cible'] ?? ''), 'type' => (string)($_POST['type'] ?? ''), 'valeur' => trim((string)($_POST['valeur'] ?? '')),
              'libelle' => trim((string)($_POST['libelle'] ?? '')), 'debut' => (string)($_POST['debut'] ?? ''), 'fin' => (string)($_POST['fin'] ?? '')];
        $val = (int)preg_replace('/\D+/', '', $v['valeur']);
        $cible = $cibles[$v['cible']] ?? null;
        if (!$cible) $err[] = 'Choisissez la montre ou le coffret en promotion.';
        if (!in_array($v['type'], ['pct', 'fcfa'], true)) $err[] = 'Choisissez le type de réduction.';
        elseif ($v['type'] === 'pct' && ($val < 1 || $val > 90)) $err[] = 'La réduction doit être entre 1 et 90 %.';
        elseif ($v['type'] === 'fcfa' && ($val < 100 || ($cible && $val >= $cible['prix']))) $err[] = 'La réduction en FCFA doit être inférieure au prix de l\'article.';
        if (mb_strlen($v['libelle']) > 40) $err[] = "L'étiquette est trop longue (40 caractères maximum).";
        if ($v['debut'] !== '' && !date_ok($v['debut'])) $err[] = 'La date de début n\'est pas valide.';
        if ($v['fin'] !== '' && !date_ok($v['fin'])) $err[] = 'La date de fin n\'est pas valide.';
        if (!$err && $v['fin'] !== '' && $v['fin'] < date('Y-m-d')) $err[] = 'La date de fin est déjà passée.';
        if (!$err && $v['debut'] !== '' && $v['fin'] !== '' && $v['fin'] < $v['debut']) $err[] = 'La date de fin doit être après la date de début.';
        if (!$err) {
            [$type, $ref] = explode(':', $v['cible'], 2);
            db()->prepare('INSERT INTO promotions (cible_type, cible_ref, type, valeur, libelle, debut, fin, actif, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)')
                ->execute([$type, $ref, $v['type'], $val, $v['libelle'] ?: null, $v['debut'] ? $v['debut'] . ' 00:00:00' : null, $v['fin'] ? $v['fin'] . ' 23:59:59' : null, now()]);
            $quoi = texte_remise(['type' => $v['type'], 'valeur' => $val]) . ' sur ' . $cible['nom'];
            $apres = prix_apres_promo($cible['prix'], ['type' => $v['type'], 'valeur' => $val]);
            journaliser($moi['identifiant'], 'catalogue', 'ajoutee', $ref, "a créé la promotion $quoi (" . fcfa($apres) . ' au lieu de ' . fcfa($cible['prix']) . ')');
            $_SESSION['flash_promos'] = ['ok', "Promotion créée : $quoi, soit " . fcfa($apres) . ' au lieu de ' . fcfa($cible['prix']) . '.'];
            rediriger('promotions.php');
        }
    }
}

$flash = $_SESSION['flash_promos'] ?? null;
unset($_SESSION['flash_promos']);
$liste = db()->query('SELECT * FROM promotions ORDER BY id DESC')->fetchAll();
$en_cours = promos_en_cours();
$STATUTS = ['en_cours' => ['En cours', 'ok'], 'a_venir' => ['À venir', 'wait'], 'terminee' => ['Terminée', 'off'], 'arretee' => ['Arrêtée', 'off']];

admin_haut('Promotions', 'promotions');
?>
<div class="head">
  <div><h1 class="t">Promotions</h1><p class="lead" style="margin:0">Une réduction sur une montre ou un coffret, avec des dates si vous voulez : elle démarre et s'arrête toute seule. L'ancien prix apparaît barré sur le site.</p></div>
  <a class="sbtn" href="../index.php?depuis=promotions#promos">Voir les promos sur le site ↗</a>
</div>
<?php if ($flash): ?><div class="msg <?= $flash[0] ?>"><?= e($flash[1]) ?></div><?php endif; ?>
<?php foreach ($err as $m): ?><div class="msg err"><?= e($m) ?></div><?php endforeach; ?>

<div class="panel">
  <h2>Nouvelle promotion</h2>
  <form class="f" method="post" id="pform">
    <?= csrf_field() ?><input type="hidden" name="action" value="creer">
    <label>Montre ou coffret
      <select name="cible" id="p-cible" required>
        <option value="">Choisir…</option>
        <optgroup label="Montres"><?php foreach ($montres as $m): $k = "produit:{$m['ref']}"; ?><option value="<?= e($k) ?>" data-prix="<?= (int)$m['prix'] ?>" <?= $v['cible'] === $k ? 'selected' : '' ?>><?= e(nom_court($m['nom'])) ?> · <?= fcfa((int)$m['prix']) ?></option><?php endforeach; ?></optgroup>
        <?php if ($coffrets): ?><optgroup label="Coffrets"><?php foreach ($coffrets as $c): $k = "coffret:{$c['id']}"; ?><option value="<?= e($k) ?>" data-prix="<?= (int)$c['prix'] ?>" <?= $v['cible'] === $k ? 'selected' : '' ?>>Coffret « <?= e($c['nom']) ?> » · <?= fcfa((int)$c['prix']) ?></option><?php endforeach; ?></optgroup><?php endif; ?>
      </select>
    </label>
    <div class="two-col">
      <label>Réduction
        <select name="type" id="p-type"><option value="pct" <?= $v['type'] === 'pct' ? 'selected' : '' ?>>En pourcentage (%)</option><option value="fcfa" <?= $v['type'] === 'fcfa' ? 'selected' : '' ?>>En FCFA</option></select>
      </label>
      <label>Montant de la réduction <input name="valeur" id="p-val" inputmode="numeric" required placeholder="15" value="<?= e($v['valeur']) ?>"></label>
    </div>
    <div class="cf-total" id="p-apercu" aria-live="polite"></div>
    <div class="two-col">
      <label>Début <span class="opt">(vide = tout de suite)</span><input type="date" name="debut" value="<?= e($v['debut']) ?>"></label>
      <label>Fin <span class="opt">(vide = jusqu'à ce que vous l'arrêtiez)</span><input type="date" name="fin" value="<?= e($v['fin']) ?>"></label>
    </div>
    <label>Étiquette sur le site <span class="opt">(facultatif, ex. Saint-Valentin ; sinon « -15 % »)</span><input name="libelle" maxlength="40" value="<?= e($v['libelle']) ?>"></label>
    <p class="note" style="margin:0">Une seule promotion par article à la fois : si deux se chevauchent, la plus récente l'emporte. Les coffrets sont calculés sur le prix normal des montres.</p>
    <button class="btn gold" type="submit">Créer la promotion</button>
  </form>
</div>

<div class="panel">
  <h2>Promotions (<?= count($liste) ?>)</h2>
  <?php if (!$liste): ?><p class="lead">Aucune promotion pour le moment.</p><?php endif; ?>
  <div class="cf-list">
    <?php foreach ($liste as $p): $s = statut_promo($p); $c = $cibles["{$p['cible_type']}:{$p['cible_ref']}"] ?? null;
      $gagne = $s === 'en_cours' && ($en_cours["{$p['cible_type']}:{$p['cible_ref']}"]['id'] ?? null) != $p['id']; ?>
      <div class="cf-item<?= in_array($s, ['terminee', 'arretee'], true) ? ' off' : '' ?>">
        <span class="chip <?= $STATUTS[$s][1] ?>"><?= $STATUTS[$s][0] ?></span>
        <div class="cf-txt">
          <small><?= e($p['libelle'] ?: texte_remise($p)) ?> · <?= $p['debut'] ? 'du ' . date('d/m/Y', strtotime($p['debut'])) : 'dès la création' ?> <?= $p['fin'] ? 'au ' . date('d/m/Y', strtotime($p['fin'])) : '· sans date de fin' ?></small>
          <b><?= e(texte_remise($p)) ?> sur <?= e(nom_cible($p, $cibles)) ?></b>
          <?php if ($c): ?><span class="cf-prix"><?= fcfa(prix_apres_promo($c['prix'], $p)) ?> <s><?= fcfa($c['prix']) ?></s></span><?php endif; ?>
          <?php if ($gagne): ?><em class="cf-warn">Remplacée par une promotion plus récente sur le même article.</em><?php endif; ?>
        </div>
        <div class="cf-act">
          <?php if ($s !== 'terminee'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="basculer"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="sbtn" type="submit"><?= $p['actif'] ? 'Arrêter' : 'Relancer' ?></button></form><?php endif; ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="supprimer"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="sbtn red" type="submit" data-confirm="Confirmer la suppression">Supprimer</button></form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<script nonce="<?= nonce() ?>">
{
  const cible = document.getElementById("p-cible"), type = document.getElementById("p-type"), val = document.getElementById("p-val"), out = document.getElementById("p-apercu");
  const f = n => n.toLocaleString("fr-FR").replace(/ | /g, " ") + " FCFA";
  const maj = () => {
    const o = cible.selectedOptions[0], prix = o ? +o.dataset.prix || 0 : 0, v = +(val.value.replace(/\D+/g, "")) || 0;
    val.placeholder = type.value === "pct" ? "15" : "10000";
    if (!prix || !v) { out.innerHTML = ""; return; }
    const apres = Math.max(0, Math.round((type.value === "pct" ? prix * (100 - v) / 100 : prix - v) / 100) * 100);
    out.innerHTML = `<b>Prix promo : ${f(apres)}</b><span>au lieu de ${f(prix)}, soit -${Math.round(100 - apres * 100 / prix)} %</span>`;
  };
  [cible, type, val].forEach(el => el.addEventListener("input", maj)); maj();
}
</script>
<script src="<?= asset('assets/js/app.js', '../') ?>"></script>
<?php admin_bas();
