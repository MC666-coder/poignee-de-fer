<?php
// Page « Promotions » : -X % ou -X FCFA sur une ou plusieurs montres, sur toute une marque ou sur un coffret,
// avec dates de début et de fin facultatives.
require __DIR__ . '/_base.php';
$moi = exiger_admin();

$montres = db()->query('SELECT ref, nom, cat, prix, img, marque_id FROM produits WHERE actif = 1 ORDER BY marque_id IS NULL, cat, prix')->fetchAll();
$parRef = array_column($montres, null, 'ref');
$coffrets = array_values(array_filter(array_map(fn($c) => coffret_vers_page($c, false), db()->query('SELECT * FROM coffrets WHERE actif = 1 ORDER BY cree_le DESC')->fetchAll())));
// Marques qui ont des montres en ligne, avec leur nombre de montres et leur fourchette de prix
$marques = [];
foreach (marques() as $m) {
    $prix = array_map(fn($x) => (int)$x['prix'], array_filter($montres, fn($x) => (int)$x['marque_id'] === $m['id']));
    if ($prix) $marques[$m['id']] = ['nom' => $m['nom'], 'n' => count($prix), 'min' => min($prix), 'max' => max($prix)];
}
// Prix normal de chaque cible (avant promotion)
$cibles = [];
foreach ($montres as $m) $cibles["produit:{$m['ref']}"] = ['nom' => nom_court($m['nom']), 'prix' => (int)$m['prix']];
foreach ($coffrets as $c) $cibles["coffret:{$c['id']}"] = ['nom' => 'Coffret « ' . $c['nom'] . ' »', 'prix' => (int)$c['prix']];

function nom_cible(array $p, array $cibles): string {
    global $marques;
    if ($p['cible_type'] === 'marque') return 'toutes les ' . ($marques[(int)$p['cible_ref']]['nom'] ?? noms_marques()[(int)$p['cible_ref']] ?? 'montres (marque supprimée)');
    if ($p['cible_type'] === 'montres') { $n = count(montres_des_promos()[(int)$p['id']] ?? []); return "$n montre" . ($n > 1 ? 's' : ''); }
    if (isset($cibles["{$p['cible_type']}:{$p['cible_ref']}"])) return $cibles["{$p['cible_type']}:{$p['cible_ref']}"]['nom'];
    return ($p['cible_type'] === 'coffret' ? 'Coffret ' : 'Montre ') . $p['cible_ref'] . ' (plus en ligne)';
}
function texte_remise(array $p): string { return $p['type'] === 'pct' ? "-{$p['valeur']} %" : '-' . fcfa((int)$p['valeur']); }
function date_ok(string $d): bool { $t = DateTime::createFromFormat('!Y-m-d', $d); return $t && $t->format('Y-m-d') === $d; }

$err = [];
$v = ['mode' => 'montres', 'montres' => [], 'marque' => '', 'coffret' => '', 'type' => 'pct', 'valeur' => '', 'libelle' => '', 'debut' => '', 'fin' => ''];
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
                db()->prepare('DELETE FROM promotion_montres WHERE promotion_id = ?')->execute([$p['id']]);
                journaliser($moi['identifiant'], 'catalogue', 'supprimee', $p['cible_ref'], "a supprimé la promotion $quoi");
                $_SESSION['flash_promos'] = ['ok', "Promotion supprimée : $quoi."];
            }
            rediriger('promotions.php');
        }
    } elseif ($action === 'creer') {
        $v = ['mode' => (string)($_POST['mode'] ?? ''), 'montres' => array_values(array_unique(array_map('strval', (array)($_POST['montres'] ?? [])))),
              'marque' => (string)($_POST['marque'] ?? ''), 'coffret' => (string)($_POST['coffret'] ?? ''),
              'type' => (string)($_POST['type'] ?? ''), 'valeur' => trim((string)($_POST['valeur'] ?? '')),
              'libelle' => trim((string)($_POST['libelle'] ?? '')), 'debut' => (string)($_POST['debut'] ?? ''), 'fin' => (string)($_POST['fin'] ?? '')];
        $val = (int)preg_replace('/\D+/', '', $v['valeur']);
        // Ce qui est en promotion : type et référence enregistrés, nom lisible, prix (le plus bas sert à vérifier une remise en FCFA)
        $cType = $cRef = $cNom = null; $prixMin = 0; $exemple = null; $refs = [];
        if ($v['mode'] === 'montres') {
            $refs = array_values(array_filter($v['montres'], fn($r) => isset($parRef[$r])));
            if (!$refs) $err[] = 'Cochez au moins une montre en promotion.';
            elseif (count($refs) > 200) $err[] = 'Trop de montres d\'un coup : choisissez plutôt « Toute une marque ».';
            elseif (count($refs) === 1) { $cType = 'produit'; $cRef = $refs[0]; $cNom = nom_court($parRef[$refs[0]]['nom']); }
            else { $cType = 'montres'; $cRef = (string)count($refs); $cNom = count($refs) . ' montres'; }
            if ($refs) { $prixMin = min(array_map(fn($r) => (int)$parRef[$r]['prix'], $refs)); $exemple = $parRef[$refs[0]]; }
        } elseif ($v['mode'] === 'marque') {
            $mq = $marques[(int)$v['marque']] ?? null;
            if (!$mq) $err[] = 'Choisissez la marque en promotion.';
            else { $cType = 'marque'; $cRef = (string)(int)$v['marque']; $cNom = 'toutes les ' . $mq['nom'] . " ({$mq['n']} montres)"; $prixMin = $mq['min']; }
        } elseif ($v['mode'] === 'coffret') {
            $c = $cibles['coffret:' . $v['coffret']] ?? null;
            if (!$c) $err[] = 'Choisissez le coffret en promotion.';
            else { $cType = 'coffret'; $cRef = $v['coffret']; $cNom = $c['nom']; $prixMin = $c['prix']; }
        } else $err[] = 'Choisissez ce qui est en promotion : des montres, une marque ou un coffret.';
        if (!in_array($v['type'], ['pct', 'fcfa'], true)) $err[] = 'Choisissez le type de réduction.';
        elseif ($v['type'] === 'pct' && ($val < 1 || $val > 90)) $err[] = 'La réduction doit être entre 1 et 90 %.';
        elseif ($v['type'] === 'fcfa' && ($val < 100 || ($prixMin && $val >= $prixMin))) $err[] = 'La réduction en FCFA doit être inférieure au prix de chaque article concerné (le moins cher : ' . fcfa($prixMin) . ').';
        if (mb_strlen($v['libelle']) > 40) $err[] = "L'étiquette est trop longue (40 caractères maximum).";
        if ($v['debut'] !== '' && !date_ok($v['debut'])) $err[] = 'La date de début n\'est pas valide.';
        if ($v['fin'] !== '' && !date_ok($v['fin'])) $err[] = 'La date de fin n\'est pas valide.';
        if (!$err && $v['fin'] !== '' && $v['fin'] < date('Y-m-d')) $err[] = 'La date de fin est déjà passée.';
        if (!$err && $v['debut'] !== '' && $v['fin'] !== '' && $v['fin'] < $v['debut']) $err[] = 'La date de fin doit être après la date de début.';
        if (!$err) {
            db()->prepare('INSERT INTO promotions (cible_type, cible_ref, type, valeur, libelle, debut, fin, actif, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)')
                ->execute([$cType, $cRef, $v['type'], $val, $v['libelle'] ?: null, $v['debut'] ? $v['debut'] . ' 00:00:00' : null, $v['fin'] ? $v['fin'] . ' 23:59:59' : null, now()]);
            $pid = (int)db()->lastInsertId();
            if ($cType === 'montres') {
                $ins = db()->prepare('INSERT INTO promotion_montres (promotion_id, produit_ref) VALUES (?, ?)');
                foreach ($refs as $r) $ins->execute([$pid, $r]);
            }
            $remise = ['type' => $v['type'], 'valeur' => $val];
            $quoi = texte_remise($remise) . ' sur ' . $cNom;
            if ($cType === 'marque') $detail = 'de ' . fcfa(prix_apres_promo($mq['min'], $remise)) . ' à ' . fcfa(prix_apres_promo($mq['max'], $remise));
            else { $px = $exemple ? (int)$exemple['prix'] : $prixMin; $detail = ($exemple && $cType === 'montres' ? 'ex. ' . nom_court($exemple['nom']) . ' : ' : '') . fcfa(prix_apres_promo($px, $remise)) . ' au lieu de ' . fcfa($px); }
            journaliser($moi['identifiant'], 'catalogue', 'ajoutee', $cType === 'montres' ? implode(',', array_slice($refs, 0, 4)) : $cRef, "a créé la promotion $quoi ($detail)");
            $_SESSION['flash_promos'] = ['ok', "Promotion créée : $quoi ($detail)."];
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
  <div><h1 class="t">Promotions</h1><p class="lead" style="margin:0">Une réduction sur des montres choisies, sur toute une marque ou sur un coffret, avec des dates si vous voulez : elle démarre et s'arrête toute seule. L'ancien prix apparaît barré sur le site.</p></div>
  <a class="sbtn" href="../index.php?depuis=promotions#promos">Voir les promos sur le site ↗</a>
</div>
<?php if ($flash): ?><div class="msg <?= $flash[0] ?>"><?= e($flash[1]) ?></div><?php endif; ?>
<?php foreach ($err as $m): ?><div class="msg err"><?= e($m) ?></div><?php endforeach; ?>

<div class="panel">
  <h2>Nouvelle promotion</h2>
  <form class="f" method="post" id="pform">
    <?= csrf_field() ?><input type="hidden" name="action" value="creer">
    <div>
      <div style="font-size:14px;font-weight:500;margin-bottom:8px">Sur quoi ?</div>
      <div class="pr-modes" id="pr-modes" role="radiogroup" aria-label="Ce qui est en promotion">
        <?php foreach (['montres' => 'Des montres', 'marque' => 'Toute une marque', 'coffret' => 'Un coffret'] as $k => $l): ?>
          <label><input type="radio" name="mode" value="<?= $k ?>" <?= $v['mode'] === $k ? 'checked' : '' ?>><?= $l ?></label>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="pr-bloc" data-mode="montres">
      <div style="font-size:14px;font-weight:500;margin-bottom:8px">Montres en promotion <span class="opt" id="pr-nb"></span></div>
      <div class="p-filtres">
        <input type="search" id="pr-cherche" class="p-cherche" placeholder="Rechercher : nom, référence, couleur…" aria-label="Rechercher une montre" autocomplete="off">
        <select id="pr-marque" class="p-marque" aria-label="Filtrer par marque"><option value="">Toutes les marques</option>
          <?php foreach ($marques as $id => $m): ?><option value="<?= $id ?>"><?= e($m['nom']) ?> (<?= $m['n'] ?>)</option><?php endforeach; ?></select>
      </div>
      <div class="cf-pick" id="pr-pick">
        <?php foreach ($montres as $m): ?>
          <label class="cf-m" data-marque="<?= (int)$m['marque_id'] ?>" data-cherche="<?= e($m['nom'] . ' ' . $m['ref'] . ' ' . ($marques[(int)$m['marque_id']]['nom'] ?? '') . ' ' . (CATEGORIES[$m['cat']] ?? '')) ?>"><input type="checkbox" name="montres[]" value="<?= e($m['ref']) ?>" data-prix="<?= (int)$m['prix'] ?>" data-nom="<?= e(nom_court($m['nom'])) ?>" <?= in_array($m['ref'], $v['montres'], true) ? 'checked' : '' ?>>
            <?php if ($m['img']): ?><img src="../<?= e($m['img']) ?>" alt="" loading="lazy"><?php else: ?><span class="noimg"></span><?php endif; ?>
            <span><b><?= e(nom_court($m['nom'])) ?></b><small><span class="code-pf"><?= e($m['ref']) ?></span> <?= e(CATEGORIES[$m['cat']] ?? $m['cat']) ?> · <i class="pr-px" data-prix="<?= (int)$m['prix'] ?>"><?= fcfa((int)$m['prix']) ?></i></small></span>
          </label>
        <?php endforeach; ?>
      </div>
      <p class="cf-aucune" id="pr-aucune" hidden>Aucune montre ne correspond à cette recherche.</p>
    </div>

    <div class="pr-bloc" data-mode="marque">
      <div style="font-size:14px;font-weight:500;margin-bottom:8px">Marque en promotion</div>
      <div class="fourn-chips pr-marques">
        <?php foreach ($marques as $id => $m): ?>
          <label><input type="radio" name="marque" value="<?= $id ?>" data-n="<?= $m['n'] ?>" data-min="<?= $m['min'] ?>" data-max="<?= $m['max'] ?>" data-nom="<?= e($m['nom']) ?>" <?= $v['marque'] === (string)$id ? 'checked' : '' ?>><?= e($m['nom']) ?> <em><?= $m['n'] ?></em></label>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="pr-bloc" data-mode="coffret">
      <?php if ($coffrets): ?>
        <label>Coffret en promotion
          <select name="coffret" id="pr-coffret"><option value="">Choisir…</option>
            <?php foreach ($coffrets as $c): ?><option value="<?= e($c['id']) ?>" data-prix="<?= (int)$c['prix'] ?>" <?= $v['coffret'] === $c['id'] ? 'selected' : '' ?>>Coffret « <?= e($c['nom']) ?> » · <?= fcfa((int)$c['prix']) ?></option><?php endforeach; ?>
          </select></label>
      <?php else: ?><p class="lead" style="margin:0">Aucun coffret en ligne pour le moment. Créez-en un dans la page Coffrets.</p><?php endif; ?>
    </div>

    <div class="two-col">
      <label>Réduction
        <select name="type" id="p-type"><option value="pct" <?= $v['type'] === 'pct' ? 'selected' : '' ?>>En pourcentage (%)</option><option value="fcfa" <?= $v['type'] === 'fcfa' ? 'selected' : '' ?>>En FCFA</option></select>
      </label>
      <label>Montant de la réduction <input name="valeur" id="p-val" inputmode="numeric" required placeholder="15" value="<?= e($v['valeur']) ?>"></label>
    </div>
    <div class="pr-res" id="p-apercu" aria-live="polite" hidden></div>
    <div class="two-col">
      <label>Début <span class="opt">(vide = tout de suite)</span><input type="date" name="debut" value="<?= e($v['debut']) ?>"></label>
      <label>Fin <span class="opt">(vide = jusqu'à ce que vous l'arrêtiez)</span><input type="date" name="fin" value="<?= e($v['fin']) ?>"></label>
    </div>
    <label>Étiquette sur le site <span class="opt">(facultatif, ex. Saint-Valentin ; sinon « -15 % »)</span><input name="libelle" maxlength="40" value="<?= e($v['libelle']) ?>"></label>
    <p class="note" style="margin:0">Une montre qui a sa propre promotion la garde, même si sa marque est aussi en promotion. Entre deux promotions du même genre, la plus récente l'emporte. Les montres ajoutées à une marque en promotion en profitent aussitôt. Les coffrets sont calculés sur le prix normal des montres.</p>
    <button class="btn gold" type="submit">Créer la promotion</button>
  </form>
</div>

<div class="panel">
  <h2>Promotions (<?= count($liste) ?>)</h2>
  <?php if (!$liste): ?><p class="lead">Aucune promotion pour le moment.</p><?php endif; ?>
  <div class="cf-list">
    <?php foreach ($liste as $p): $s = statut_promo($p); $c = $cibles["{$p['cible_type']}:{$p['cible_ref']}"] ?? null;
      $gagne = $s === 'en_cours' && in_array($p['cible_type'], ['produit', 'coffret'], true) && ($en_cours["{$p['cible_type']}:{$p['cible_ref']}"]['id'] ?? null) != $p['id'];
      $etiq = ''; $detail = ''; $note = '';
      if ($p['cible_type'] === 'montres') {
          $refs = montres_des_promos()[(int)$p['id']] ?? [];
          $etiq = '<span class="pr-tag mt">Montres</span>';
          $detail = implode(' · ', array_map(fn($r) => '<span class="code-pf">' . e($r) . '</span> ' . e(isset($parRef[$r]) ? nom_court($parRef[$r]['nom']) : 'plus en ligne'), array_slice($refs, 0, 4))) . (count($refs) > 4 ? ' · +' . (count($refs) - 4) : '');
          if ($s === 'en_cours') { $hors = count(array_filter($refs, fn($r) => ($en_cours["produit:$r"]['id'] ?? null) != $p['id'])); if ($hors) $note = "$hors montre" . ($hors > 1 ? 's ont' : ' a') . ' une promotion plus récente.'; }
      } elseif ($p['cible_type'] === 'marque') {
          $mq = $marques[(int)$p['cible_ref']] ?? null;
          $etiq = '<span class="pr-tag mq">Marque · ' . ($mq ? $mq['n'] . ' montres' : 'aucune montre en ligne') . '</span>';
          if ($mq) $detail = fcfa(prix_apres_promo($mq['min'], $p)) . ' à ' . fcfa(prix_apres_promo($mq['max'], $p)) . ' au lieu de ' . fcfa($mq['min']) . ' à ' . fcfa($mq['max']);
          if ($s === 'en_cours' && $mq) {
              if (($en_cours['marque:' . (int)$p['cible_ref']]['id'] ?? null) != $p['id']) $note = 'Remplacée par une promotion plus récente sur la même marque.';
              else { $propres = count(array_filter($montres, fn($m) => (int)$m['marque_id'] === (int)$p['cible_ref'] && isset($en_cours["produit:{$m['ref']}"]))); if ($propres) $note = "$propres montre" . ($propres > 1 ? 's gardent leur' : ' garde sa') . ' propre promotion.'; }
          }
      } ?>
      <div class="cf-item<?= in_array($s, ['terminee', 'arretee'], true) ? ' off' : '' ?>">
        <span class="chip <?= $STATUTS[$s][1] ?>"><?= $STATUTS[$s][0] ?></span>
        <div class="cf-txt">
          <small><?= e($p['libelle'] ?: texte_remise($p)) ?> · <?= $p['debut'] ? 'du ' . date('d/m/Y', strtotime($p['debut'])) : 'dès la création' ?> <?= $p['fin'] ? 'au ' . date('d/m/Y', strtotime($p['fin'])) : '· sans date de fin' ?></small>
          <b><?= e(texte_remise($p)) ?> sur <?= e(nom_cible($p, $cibles)) ?> <?= $etiq ?></b>
          <?php if ($c): ?><span class="cf-prix"><?= fcfa(prix_apres_promo($c['prix'], $p)) ?> <s><?= fcfa($c['prix']) ?></s></span><?php endif; ?>
          <?php if ($detail): ?><span><?= $detail ?></span><?php endif; ?>
          <?php if ($gagne): ?><em class="cf-warn">Remplacée par une promotion plus récente sur le même article.</em><?php endif; ?>
          <?php if ($note): ?><em class="pr-note"><?= e($note) ?></em><?php endif; ?>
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
  const form = document.getElementById("pform"), type = document.getElementById("p-type"), val = document.getElementById("p-val"), out = document.getElementById("p-apercu");
  const pick = document.getElementById("pr-pick"), nb = document.getElementById("pr-nb");
  const f = n => n.toLocaleString("fr-FR").replace(/ | /g, " ") + " FCFA";
  const remise = prix => { const v = +(val.value.replace(/\D+/g, "")) || 0; return v ? Math.max(0, Math.round((type.value === "pct" ? prix * (100 - v) / 100 : prix - v) / 100) * 100) : prix; };
  const mode = () => (form.querySelector("input[name=mode]:checked") || {}).value || "montres";
  const maj = () => {
    const m = mode(), v = +(val.value.replace(/\D+/g, "")) || 0;
    document.querySelectorAll(".pr-bloc").forEach(b => b.hidden = b.dataset.mode !== m);
    val.placeholder = type.value === "pct" ? "15" : "10000";
    // prix remisés affichés dans la liste des montres cochées
    const coches = [...pick.querySelectorAll("input:checked")];
    nb.textContent = coches.length ? `· ${coches.length} choisie${coches.length > 1 ? "s" : ""}` : "";
    pick.querySelectorAll(".pr-px").forEach(i => {
      const p = +i.dataset.prix, on = i.closest("label").querySelector("input").checked && v;
      i.innerHTML = on && remise(p) < p ? `<b class="pr-new">${f(remise(p))}</b> <s>${f(p)}</s>` : f(p);
    });
    let html = "";
    if (v) {
      if (m === "montres" && coches.length) {
        const ex = coches[0], p = +ex.dataset.prix;
        html = `✓ <b>${coches.length} montre${coches.length > 1 ? "s" : ""}</b> à ${type.value === "pct" ? "-" + v + " %" : "-" + f(v)} · ${coches.length > 1 ? "par exemple " : ""}${ex.dataset.nom} : <b>${f(remise(p))}</b> au lieu de ${f(p)}.`;
      } else if (m === "marque") {
        const r = form.querySelector("input[name=marque]:checked");
        if (r) html = `✓ <b>${r.dataset.n} montres ${r.dataset.nom}</b> à ${type.value === "pct" ? "-" + v + " %" : "-" + f(v)}.<br>Prix de ${f(remise(+r.dataset.min))} à ${f(remise(+r.dataset.max))} au lieu de ${f(+r.dataset.min)} à ${f(+r.dataset.max)}. Les ${r.dataset.nom} ajoutées pendant la promotion en profitent aussi.`;
      } else if (m === "coffret") {
        const o = document.getElementById("pr-coffret")?.selectedOptions[0], p = o ? +o.dataset.prix || 0 : 0;
        if (p) html = `✓ <b>Prix promo : ${f(remise(p))}</b> au lieu de ${f(p)}, soit -${Math.round(100 - remise(p) * 100 / p)} %.`;
      }
    }
    out.hidden = !html; out.innerHTML = html;
  };
  form.addEventListener("input", maj); form.addEventListener("change", maj); maj();
  // Recherche et filtre par marque (les montres cochées restent toujours visibles)
  const plat = t => String(t || "").normalize("NFD").replace(/\p{M}/gu, "").toLowerCase();
  const cherche = document.getElementById("pr-cherche"), marque = document.getElementById("pr-marque"), aucune = document.getElementById("pr-aucune");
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
