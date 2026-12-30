<?php
// Page « Fournisseurs à vérifier » : surveillance des montres chez leurs fournisseurs.
// Étape 2 : le lien de chaque montre chez son fournisseur (privé : jamais sur le site ni dans le Catalogue).
// Les onglets Prix, Stock et À vérifier arriveront avec le script de nuit.
require __DIR__ . '/_base.php';
require_once __DIR__ . '/../inc/veille.php';
require_once __DIR__ . '/../inc/fournisseurs_gerer.php';
$moi = exiger_admin();

$montres = db()->query('SELECT p.ref, p.nom, p.img, p.cat, p.stock, p.fournisseur_id FROM produits p WHERE p.actif = 1 ORDER BY p.fournisseur_id, p.ref')->fetchAll();
$parRef = array_column($montres, null, 'ref');
$fourn = [];
foreach (fournisseurs() as $f) $fourn[$f['id']] = $f;
$fournisseurDe = fn(array $m) => $m['fournisseur_id'] !== null ? ($fourn[(int)$m['fournisseur_id']] ?? null) : null;

$err = [];
$action = (string)($_POST['action'] ?? '');
const VEILLE_DECISIONS = ['prix_appliquer', 'prix_garder', 'stock_appliquer', 'stock_ignorer', 'verrouiller', 'deverrouiller', 'verif_ok', 'rupture_annuler', 'retirer', 'prix_perso'];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'auto_ruptures') {
    // Interrupteur : ruptures appliquées automatiquement la nuit (avec garde-fou et bouton Annuler)
    if (!csrf_ok()) $err[] = 'La page a expiré. Réessayez.';
    else {
        $on = ($_POST['valeur'] ?? '') === '1';
        reglage('veille_auto_ruptures', $on ? '1' : '0');
        journaliser($moi['identifiant'], 'catalogue', 'modifiee', null, $on ? 'a allumé les ruptures automatiques (fournisseurs)' : 'a éteint les ruptures automatiques (fournisseurs)');
        $_SESSION['flash_veille'] = ['ok', $on ? 'Ruptures automatiques allumées : dès la prochaine nuit, une montre en rupture chez le fournisseur passe en Épuisée (bouton Annuler ici).' : 'Ruptures automatiques éteintes : les ruptures restent des propositions à valider.'];
        rediriger('veille.php?o=stock');
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($action, ['fourn_modifier', 'fourn_supprimer'], true)) {
    // Onglet « Mes fournisseurs » : modifier ou supprimer un fournisseur
    if (!csrf_ok()) $err[] = 'La page a expiré. Réessayez.';
    else {
        $ch = fn(string $k): string => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
        try {
            $_SESSION['flash_veille'] = ['ok', $action === 'fourn_modifier'
                ? fourn_modifier((int)$ch('id'), $ch('nom'), $ch('couleur'), $ch('site'), $moi['identifiant'])
                : fourn_supprimer((int)$ch('id'), $ch('choix'), (int)$ch('vers'), $ch('confirme'), (int)$ch('attendu'), $moi['identifiant'])];
        } catch (RuntimeException $e) { $_SESSION['flash_veille'] = ['err', $e->getMessage()]; }
        rediriger('veille.php?o=fournisseurs');
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($action, VEILLE_DECISIONS, true)) {
    // Décision sur une proposition : rien ne change dans le catalogue sans ce clic
    $retour = in_array((string)($_POST['o'] ?? ''), ['prix', 'stock', 'verifier'], true) ? $_POST['o'] : 'prix';
    if (!csrf_ok()) $err[] = 'La page a expiré. Réessayez.';
    else {
        try { $_SESSION['flash_veille'] = ['ok', veille_decider($action, (string)($_POST['ref'] ?? ''), $moi['identifiant'], isset($_POST['prix']) ? (string)$_POST['prix'] : null)]; }
        catch (RuntimeException $e) { $_SESSION['flash_veille'] = ['err', $e->getMessage()]; }
        rediriger('veille.php?o=' . $retour);
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'verif_selection') {
    // « C'est vérifié » pour toutes les montres cochées de l'onglet À vérifier
    if (!csrf_ok()) $err[] = 'La page a expiré. Réessayez.';
    else {
        $refs = array_values(array_unique(array_filter(array_slice((array)($_POST['refs'] ?? []), 0, 500), 'is_string')));
        $faits = 0; $erreurs = [];
        foreach ($refs as $r) {
            try { veille_decider('verif_ok', $r, $moi['identifiant']); $faits++; }
            catch (RuntimeException $e) { $erreurs[] = "$r : " . $e->getMessage(); }
        }
        if ($faits) journaliser($moi['identifiant'], 'catalogue', 'modifiee', null, "a marqué $faits alerte" . ($faits > 1 ? 's' : '') . ' fournisseur comme vérifiée' . ($faits > 1 ? 's' : ''));
        $_SESSION['flash_veille'] = $faits ? ['ok', "$faits alerte" . ($faits > 1 ? 's retirées' : ' retirée') . ' : ces montres ne reviendront que si le fournisseur change encore quelque chose.'] : ['err', 'Aucune montre sélectionnée.'];
        $_SESSION['flash_veille_err'] = $erreurs;
        rediriger('veille.php?o=verifier');
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'selection') {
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
        rediriger('veille.php?o=liens' . (($_POST['vue'] ?? '') === 'tous' ? '&vue=tous' : ''));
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
            rediriger('veille.php?o=liens' . (($_POST['vue'] ?? '') === 'tous' ? '&vue=tous' : '') . '#m-' . rawurlencode($ref));
        }
    }
}

$flash = $_SESSION['flash_veille'] ?? null;
$err = array_merge($err, $_SESSION['flash_veille_err'] ?? []);
unset($_SESSION['flash_veille'], $_SESSION['flash_veille_err']);
$lignes = veille_lignes();
$avec = count(array_filter($montres, fn($m) => !empty($lignes[$m['ref']]['lien'])));
// Liens manquants = montres en vente sans lien. Une épuisée sans lien est normale (plus vendue chez le fournisseur) :
// elle n'est ni comptée ni rappelée, et revient ici si elle repasse en stock.
$sansLienEpuisee = fn(array $m) => empty($lignes[$m['ref']]['lien']) && (int)$m['stock'] <= 0;
$manquants = count($montres) - $avec - count(array_filter($montres, $sansLienEpuisee));
$vue = ($_GET['vue'] ?? '') === 'tous' ? 'tous' : 'manquants';   // toujours « Manquants » par défaut
$rien = $vue === 'manquants' && !$manquants;   // rien à remplir : pas de liste, pas de recherche
$props = veille_propositions();
$recentes = veille_ruptures_recentes();
$retards = veille_retards();   // montres pas relues depuis plusieurs jours, par fournisseur
$nb = ['prix' => count($props['prix']), 'stock' => count($props['stock']) + count($recentes), 'verifier' => count($props['verifier'])];
$onglets = ['liens' => 'Liens', 'prix' => 'Prix', 'stock' => 'Stock', 'verifier' => 'À vérifier', 'historique' => 'Historique', 'fournisseurs' => 'Mes fournisseurs'];
$o = (string)($_GET['o'] ?? '');
if (!isset($onglets[$o])) { $o = 'liens'; foreach (['prix', 'stock', 'verifier'] as $k) if ($nb[$k]) { $o = $k; break; } }
$dernier = db()->query("SELECT * FROM veille_passages WHERE note IS NULL OR note NOT LIKE 'Essai%' ORDER BY id DESC LIMIT 1")->fetch()
        ?: db()->query('SELECT * FROM veille_passages ORDER BY id DESC LIMIT 1')->fetch();
$lancement = explode(' | ', (string)reglage('veille_lancement'), 2);   // dernier lancement de la tâche Cron : « date | durée | message »
$enCours = $dernier && !$dernier['fin'];   // passage de nuit pas encore fini (il avance par petits lancements)
$actif = $dernier && strtotime($dernier['fin'] ?: $dernier['debut']) > time() - 36 * 3600;
$date_fr = fn(?string $d) => $d ? date('d/m à H\hi', strtotime($d)) : '';
$eur = fn($v) => number_format((float)$v, 2, ',', ' ') . ' €';
$fcfa = fn($v) => number_format((int)$v, 0, ',', ' ') . ' FCFA';

admin_haut('Fournisseurs à vérifier', 'veille');
?>
<div class="vl">
  <div class="vl-top">
    <div><h1 class="t">Fournisseurs à vérifier</h1><p class="lead" style="margin:0">Chaque nuit, le script compare ton catalogue avec les sites des fournisseurs. Il ne change rien tout seul : tu décides ici.</p></div>
    <div class="vl-live"><span class="vl-dot<?= $actif ? '' : ' off' ?>"></span><div><?php if ($dernier): ?><b><?= $enCours ? 'Passage en cours depuis le ' . e($date_fr($dernier['debut'])) : 'Dernier passage : ' . e($date_fr($dernier['fin'])) ?></b><br><?= (int)$dernier['lues'] ?> montre<?= $dernier['lues'] > 1 ? 's' : '' ?> lue<?= $dernier['lues'] > 1 ? 's' : '' ?><?= $dernier['note'] ? ' · ' . e($dernier['note']) : '' ?><?php else: ?><b>Script pas encore lancé</b><br>Aucun passage pour l'instant<?php endif; ?><?php if ($lancement[0] !== ''): ?><br><small>Dernier lancement de la tâche : <?= e($date_fr($lancement[0])) ?> · <?= e($lancement[1] ?? '') ?></small><?php endif; ?></div></div>
  </div>

  <?php if ($flash): ?><div class="msg <?= $flash[0] ?>"><?= e($flash[1]) ?></div><?php endif; ?>
  <?php foreach ($err as $m): ?><div class="msg err"><?= e($m) ?></div><?php endforeach; ?>

  <?php foreach ($o === 'fournisseurs' ? [] : $retards as $nomF => $x): $n = count($x['montres']); ?>
  <details class="vl-retard">
    <summary><i class="vl-pt" style="background:<?= e($x['couleur'] ?? '#888') ?>"></i><span><b><?= e($nomF) ?> : <?= $n ?> montre<?= $n > 1 ? 's' : '' ?> sur <?= $x['total'] ?> pas relue<?= $n > 1 ? 's' : '' ?> depuis plus de <?= VEILLE_RETARD_JOURS ?> jours</b><?php if ($x['max'] !== null): ?> <small>Rythme actuel : <?= $x['max'] ?> par nuit, pour ne pas se faire refuser.</small><?php endif; ?></span><em>Voir la liste</em></summary>
    <p class="vl-aide">Les plus anciennes d'abord. Avant de confirmer une commande, regarde le prix et le stock sur la page du fournisseur.</p>
    <ul>
    <?php foreach ($x['montres'] as $m): ?>
      <li><span class="code-pf"><?= e($m['ref']) ?></span><span class="vl-rn"><?= e(nom_court($m['nom'])) ?></span><small><?= $m['verifie_le'] ? 'Lue le ' . e($date_fr($m['verifie_le'])) : 'Jamais lue' ?></small><a href="<?= e($m['lien']) ?>" target="_blank" rel="noopener noreferrer">Voir ↗</a></li>
    <?php endforeach; ?>
    </ul>
  </details>
  <?php endforeach; ?>

  <?php if ($o === 'fournisseurs'): ?>
  <?php elseif ($o !== 'liens'): ?>
  <div class="vl-kpis">
    <div class="vl-kp<?= $nb['prix'] ? ' a' : ' s' ?>"><b><?= $nb['prix'] ?></b><span>prix à valider</span></div>
    <div class="vl-kp<?= $nb['stock'] ? ' a' : ' s' ?>"><b><?= $nb['stock'] ?></b><span>stocks à mettre à jour</span></div>
    <div class="vl-kp<?= $nb['verifier'] ? ' a' : ' s' ?>"><b><?= $nb['verifier'] ?></b><span>à vérifier</span></div>
    <div class="vl-kp"><b><?= $props['lues'] ?><small> / <?= $avec ?></small></b><span>montres déjà lues</span></div>
  </div>
  <?php else: ?>
  <div class="vl-kpis">
    <div class="vl-kp s"><b><?= $avec ?></b><span>montres avec leur lien</span></div>
    <div class="vl-kp <?= $manquants ? 'a' : 's' ?>"><b><?= $manquants ?></b><span>liens manquants</span></div>
    <?php foreach ($fourn as $f): if (!$f['montres']) continue; $n = count(array_filter($montres, fn($m) => (int)$m['fournisseur_id'] === $f['id'] && !empty($lignes[$m['ref']]['lien']))); ?>
      <div class="vl-kp"><b><?= $n ?><small> / <?= $f['montres'] ?></small></b><span><i class="vl-pt" style="background:<?= e($f['couleur']) ?>"></i><?= e($f['nom']) ?></span></div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <div class="vl-bar">
    <div class="vl-seg" role="tablist" aria-label="Onglets">
      <?php foreach ($onglets as $k => $t): $c = $k === 'liens' ? $manquants : ($nb[$k] ?? 0); ?>
        <a href="veille.php?o=<?= $k ?>" role="tab" class="<?= $o === $k ? 'on' : '' ?>" aria-selected="<?= $o === $k ? 'true' : 'false' ?>"><?= $t ?><?php if ($c): ?><em><?= $c ?></em><?php endif; ?></a>
      <?php endforeach; ?>
    </div>
    <?php if ($o === 'liens'): ?>
    <div class="vl-vue">
      <a href="veille.php?o=liens" class="<?= $vue === 'manquants' ? 'on' : '' ?>">Manquants (<?= $manquants ?>)</a>
      <a href="veille.php?o=liens&amp;vue=tous" class="<?= $vue === 'tous' ? 'on' : '' ?>">Toutes (<?= count($montres) ?>)</a>
    </div>
    <?php endif; ?>
  </div>
<?php if ($o === 'liens'): ?>
  <input type="search" id="vl-cherche"<?= $rien ? ' hidden' : '' ?> class="p-cherche" placeholder="Rechercher : nom, réf PF, fournisseur…" aria-label="Rechercher une montre" autocomplete="off">

  <?php if ($rien): ?><div class="vl-vide"><b>Toutes les montres en vente ont leur lien.</b><span>Une montre ajoutée sans lien apparaîtra ici. Pour voir ou corriger un lien : <a href="veille.php?o=liens&amp;vue=tous">Toutes (<?= count($montres) ?>)</a>.</span></div><?php endif; ?>
  <div class="vl-list" id="vl-list">
    <?php foreach ($montres as $m):
      $l = $lignes[$m['ref']]['lien'] ?? null;
      $epuisee = $sansLienEpuisee($m);
      if ($vue === 'manquants' && ($l || $epuisee)) continue;
      $f = $fournisseurDe($m); ?>
      <form class="vl-row<?= $l ? '' : ($epuisee ? ' epuisee' : ' manque') ?>" method="post" id="m-<?= e($m['ref']) ?>" data-cherche="<?= e($m['nom'] . ' ' . $m['ref'] . ' ' . ($f['nom'] ?? '')) ?>">
        <?= csrf_field() ?><input type="hidden" name="ref" value="<?= e($m['ref']) ?>"><input type="hidden" name="vue" value="<?= $vue ?>">
        <label class="vl-sel" title="Sélectionner"><input type="checkbox" class="vl-coche" aria-label="Sélectionner <?= e($m['ref']) ?>"></label>
        <?php if ($m['img']): ?><img class="vl-ph" src="../<?= e($m['img']) ?>" alt="" loading="lazy"><?php else: ?><span class="vl-ph"></span><?php endif; ?>
        <div class="vl-nm"><b><?= e(nom_court($m['nom'])) ?></b>
          <div class="vl-meta"><span class="code-pf"><?= e($m['ref']) ?></span><?php if ($f): ?><span class="vl-sup"><i class="vl-pt" style="background:<?= e($f['couleur']) ?>"></i><?= e($f['nom']) ?></span><?php else: ?><span class="vl-sup">Sans fournisseur</span><?php endif; ?><?php if ($epuisee): ?><span class="vl-cote">épuisée</span><?php endif; ?></div></div>
        <input class="vl-lien" name="lien" data-ref="<?= e($m['ref']) ?>" data-avant="<?= e($l ?? '') ?>" type="url" inputmode="url" value="<?= e($l ?? '') ?>" placeholder="Coller le lien de la montre chez <?= e($f['nom'] ?? 'le fournisseur') ?>…" aria-label="Lien chez le fournisseur" autocomplete="off" spellcheck="false">
        <div class="vl-acts">
          <button class="sbtn gold" type="submit" name="action" value="lien">Enregistrer</button>
          <?php if ($l): ?><a class="sbtn" href="<?= e($l) ?>" target="_blank" rel="noopener noreferrer">Ouvrir ↗</a>
          <button class="sbtn ghost" type="submit" name="action" value="effacer" data-confirm="Effacer ce lien ?">Effacer</button>
<?php endif; ?>
        </div>
      </form>
    <?php endforeach; ?>
  </div>
  <p class="cf-aucune" id="vl-aucune" hidden>Aucune montre ne correspond à cette recherche.</p>
  <form method="post" id="vl-tout" class="vl-tout"<?= $rien ? ' hidden' : '' ?>>
    <?= csrf_field() ?><input type="hidden" name="action" value="selection"><input type="hidden" name="vue" value="<?= $vue ?>">
    <label class="vl-tous"><input type="checkbox" id="vl-tous"> Tout sélectionner</label>
    <span id="vl-modifs">Aucune montre sélectionnée</span>
    <button class="sbtn gold" type="submit" id="vl-tout-btn" disabled>Enregistrer la sélection</button>
  </form>
  <p class="note">Ces liens restent dans l'admin : ils n'apparaissent ni sur le site, ni dans le Catalogue. Le lien doit mener au site du fournisseur de la montre (<?= e(implode(', ', array_filter(array_map(fn($f) => $f['site'] ? domaine_de($f['site']) : null, $fourn)))) ?>).</p>
<?php elseif ($o === 'fournisseurs'): include __DIR__ . '/_veille_fournisseurs.php';
else: include __DIR__ . '/_veille_onglets.php'; endif; ?>
</div>

<?php if ($o === 'prix' || $o === 'verifier'): ?>
<script nonce="<?= nonce() ?>">
{
  // « Mon prix » : ouvre le panneau sous la carte et calcule le bénéfice pendant la saisie
  const f = n => Math.round(n).toLocaleString("fr-FR").replace(/[\u202f\u00a0]/g, " ") + " FCFA";
  document.querySelectorAll(".vl-mp-btn").forEach(b => {
    const p = document.getElementById(b.getAttribute("aria-controls")); if (!p) return;
    const champ = p.querySelector("input[name=prix]"), sortie = p.querySelector(".vl-benef");
    const cout = +p.dataset.cout;
    const calc = () => {
      const v = parseInt(champ.value, 10);
      if (!v) { sortie.textContent = "Écris ton prix"; sortie.className = "vl-benef ko"; return; }
      const b2 = v - cout;
      sortie.textContent = b2 < 0 ? "Perte de " + f(-b2) : "Bénéfice " + f(b2);
      sortie.className = "vl-benef" + (b2 < 0 ? " ko" : "");
    };
    champ.addEventListener("input", calc); calc();
    b.addEventListener("click", () => {
      const ouvert = p.hidden;
      p.hidden = !ouvert; b.setAttribute("aria-expanded", ouvert); b.classList.toggle("on", ouvert);
      b.closest(".vl-prop").classList.toggle("perso", ouvert);
      if (ouvert) { champ.focus(); champ.select(); }
    });
  });
}
</script>
<?php endif; ?>
<?php if ($o === 'verifier'): ?>
<script nonce="<?= nonce() ?>">
{
  // À vérifier : cocher plusieurs montres (ou « Tout sélectionner ») puis « C'est vérifié pour la sélection » (2 clics pour confirmer)
  const tout = document.getElementById("vl-tout");
  if (tout) {
    const cases = [...document.querySelectorAll("#vl-verif .vl-coche")], tous = document.getElementById("vl-tous"),
          btn = document.getElementById("vl-tout-btn"), info = document.getElementById("vl-modifs");
    let confirme = false;
    const maj = () => {
      const n = cases.filter(c => c.checked).length;
      confirme = false;
      cases.forEach(c => c.closest(".vl-prop").classList.toggle("choisie", c.checked));
      btn.disabled = !n;
      btn.textContent = n ? `C'est vérifié pour la sélection (${n})` : "C'est vérifié pour la sélection";
      info.textContent = n ? `${n} montre${n > 1 ? "s sélectionnées" : " sélectionnée"} sur ${cases.length}` : "Aucune montre sélectionnée";
      tous.checked = n > 0 && n === cases.length;
      tous.indeterminate = n > 0 && n < cases.length;
      tout.classList.toggle("actif", n > 0);
    };
    cases.forEach(c => c.addEventListener("change", maj));
    tous.addEventListener("change", () => { cases.forEach(c => c.checked = tous.checked); maj(); });
    tout.addEventListener("submit", e => {
      const choisies = cases.filter(c => c.checked);
      if (!choisies.length) { e.preventDefault(); return; }
      if (!confirme) {
        e.preventDefault(); confirme = true;
        btn.textContent = `Confirmer : ${choisies.length} alerte${choisies.length > 1 ? "s" : ""} vérifiée${choisies.length > 1 ? "s" : ""} ?`;
        return;
      }
      tout.querySelectorAll("input[name='refs[]']").forEach(x => x.remove());
      choisies.forEach(c => { const h = document.createElement("input"); h.type = "hidden"; h.name = "refs[]"; h.value = c.value; tout.appendChild(h); });
    });
    maj();
  }
}
</script>
<?php endif; ?>
<?php if ($o === 'liens'): ?>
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
<?php endif; ?>
<script src="<?= asset('assets/js/app.js', '../') ?>"></script>
<?php admin_bas();
