<?php
// Onglets Prix, Stock, À vérifier et Historique de la page « Fournisseurs à vérifier » (inclus par veille.php).
// Chaque proposition a ses boutons ; rien ne change dans le catalogue sans un clic.
if (!isset($o, $props)) exit;

$carte = function (array $m, string $centre, string $boutons, string $panneau = '', bool $coche = false) use ($o): string {
    $img = $m['img'] ? '<img class="vl-ph" src="../' . e($m['img']) . '" alt="" loading="lazy">' : '<span class="vl-ph"></span>';
    $case = $coche ? '<input type="checkbox" class="vl-coche" value="' . e($m['ref']) . '" aria-label="Sélectionner ' . e($m['ref']) . '">' : '';
    return '<div class="vl-prop' . ($coche ? ' vl-avec-case' : '') . '" id="m-' . e($m['ref']) . '">' . $case . $img
        . '<div class="vl-nm"><b>' . e(nom_court($m['nom'])) . '</b><div class="vl-meta"><span class="code-pf">' . e($m['ref']) . '</span>'
        . '<span class="vl-sup"><i class="vl-pt" style="background:' . e($m['couleur'] ?? '#888') . '"></i>' . e($m['fournisseur'] ?? '') . '</span>'
        . '<a class="vl-lu" href="' . e($m['lien']) . '" target="_blank" rel="noopener noreferrer">Voir chez le fournisseur ↗</a></div></div>'
        . '<div class="vl-chg">' . $centre . '</div><div class="vl-acts">' . $boutons . '</div>' . $panneau . '</div>';
};
$bouton = fn(string $ref, string $action, string $texte, string $classe = '') =>
    '<form method="post">' . csrf_field() . '<input type="hidden" name="ref" value="' . e($ref) . '"><input type="hidden" name="o" value="' . e($o) . '">'
    . '<button class="sbtn ' . $classe . '" type="submit" name="action" value="' . $action . '">' . $texte . '</button></form>';
// Lignes « Achat ancien → nouveau » et « Vente ancien → nouveau » (onglets Prix et À vérifier)
$lignesPrix = function (array $m) use ($eur, $fcfa): string {
    if ($m['prix_fourn'] === null || $m['prix_achat'] === null) return '';
    $ecart = (float)$m['prix_fourn'] - (float)$m['prix_achat'];
    if (abs($ecart) < 0.01) return '<div class="vl-ligne"><span>Achat</span><b>' . $eur($m['prix_fourn']) . '</b><small>inchangé</small></div>';
    return '<div class="vl-ligne"><span>Achat</span><s>' . $eur($m['prix_achat']) . '</s><i>→</i><b>' . $eur($m['prix_fourn']) . '</b><em class="' . ($ecart < 0 ? 'bas' : 'haut') . '">' . ($ecart > 0 ? '+' : '−') . $eur(abs($ecart)) . '</em></div>'
        . '<div class="vl-ligne"><span>Vente</span><s>' . $fcfa($m['prix']) . '</s><i>→</i><b>' . $fcfa(prix_site_fcfa((float)$m['prix_fourn'])) . '</b><small>avec la formule</small></div>';
};
// « Mon prix » : bouton + petit panneau sous la carte pour mettre son propre prix de vente (bénéfice calculé en direct)
$monPrix = function (array $m) use ($o, $fcfa): array {
    if ($m['prix_fourn'] === null || (float)$m['prix_fourn'] <= 0) return ['', ''];
    $achat = (float)$m['prix_fourn'];
    $cout = (int)round(($achat + frais_achat($achat)) * TAUX_EURO);   // achat + douane et transport, en FCFA
    $formule = prix_site_fcfa($achat);
    $id = 'mp-' . preg_replace('/[^A-Za-z0-9_-]/', '', $m['ref']);
    $btn = '<button class="sbtn vl-mp-btn" type="button" aria-expanded="false" aria-controls="' . $id . '">Mon prix</button>';
    $panneau = '<form method="post" class="vl-perso" id="' . $id . '" hidden data-cout="' . $cout . '" data-formule="' . $formule . '">' . csrf_field()
        . '<input type="hidden" name="ref" value="' . e($m['ref']) . '"><input type="hidden" name="o" value="' . e($o) . '">'
        . '<label>Mon prix de vente <input type="number" name="prix" min="' . $cout . '" step="1" value="' . $formule . '" required inputmode="numeric"> FCFA</label>'
        . '<span class="vl-benef" aria-live="polite"></span>'
        . '<small class="vl-benef-f">au lieu de ' . $fcfa($formule - $cout) . ' avec la formule · achat + frais ' . $fcfa($cout) . '</small>'
        . '<span class="vl-perso-acts"><a class="sbtn ghost" href="catalogue.php?fiche=' . rawurlencode($m['ref']) . '">Fiche complète ↗</a>'
        . '<button class="sbtn gold" type="submit" name="action" value="prix_perso">Enregistrer</button></span></form>';
    return [$btn, $panneau];
};
$lu = fn(array $m) => '<small class="vl-quand">Lu le ' . e($date_fr($m['verifie_le'])) . '</small>';
$vide = fn(string $t) => '<div class="vl-vide"><b>' . $t . '</b><span>' . ($props['lues'] ? "Le script a déjà lu {$props['lues']} montre" . ($props['lues'] > 1 ? 's' : '') . '.' : "Le script n'a encore lu aucune montre.") . '</span></div>';
?>

<?php if ($o === 'prix'): ?>
  <p class="vl-aide">Le fournisseur affiche un autre prix que le prix d'achat noté. <b>Appliquer</b> met à jour le prix d'achat et le prix du site avec la formule. <b>Garder</b> laisse tout comme avant (la montre ne reviendra que si le prix change encore).</p>
  <div class="vl-list">
  <?php if (!$props['prix']) echo $vide('Aucun prix à valider.');
  foreach ($props['prix'] as $m):
      $centre = $lignesPrix($m) . $lu($m);
      [$mpBtn, $mpPan] = $monPrix($m);
      echo $carte($m, $centre, $bouton($m['ref'], 'prix_appliquer', 'Appliquer', 'gold') . $mpBtn . $bouton($m['ref'], 'prix_garder', 'Garder', 'ghost'), $mpPan);
  endforeach; ?>
  </div>

<?php elseif ($o === 'stock'): $auto = veille_auto_ruptures(); ?>
  <form method="post" class="vl-inter<?= $auto ? ' on' : '' ?>"><?= csrf_field() ?><input type="hidden" name="valeur" value="<?= $auto ? '0' : '1' ?>">
    <div><b>Ruptures automatiques : <?= $auto ? 'allumées' : 'éteintes' ?></b>
      <span><?= $auto ? "La nuit, une montre en rupture chez le fournisseur passe en Épuisée. Si plus de 20 % des montres lues passent en rupture d'un coup, rien n'est appliqué (garde-fou). Les prix ne changent jamais sans toi." : "Pendant la semaine d'essai, les ruptures restent des propositions. Allume quand tu as confiance dans le script." ?></span></div>
    <button class="sbtn <?= $auto ? 'ghost' : 'gold' ?>" type="submit" name="action" value="auto_ruptures"><?= $auto ? 'Éteindre' : 'Allumer' ?></button>
  </form>
  <?php if ($recentes): ?>
  <h2 class="vl-h2">Appliquées automatiquement (7 derniers jours)</h2>
  <div class="vl-list">
  <?php foreach ($recentes as $m):
      $centre = '<div class="vl-ligne"><span>Fournisseur</span><b class="ko">En rupture</b></div>'
              . '<div class="vl-ligne"><span>Chez nous</span><s>' . (int)$m['avant'] . ' en stock</s><i>→</i><b>Épuisée</b></div><small class="vl-quand">Appliqué le ' . e($date_fr($m['applique_le'])) . ' par le script</small>';
      echo $carte($m, $centre, $bouton($m['ref'], 'rupture_annuler', 'Annuler', 'ghost'));
  endforeach; ?>
  </div>
  <h2 class="vl-h2">À valider</h2>
  <?php endif; ?>
  <p class="vl-aide">La disponibilité chez le fournisseur ne correspond pas à notre stock. <b>Appliquer</b> met la montre en Épuisée (ou la remet en vente avec 1 pièce). <b>Annuler</b> remet le stock et verrouille la montre. <b>Verrouiller</b> sert si tu as la montre en main ou une autre source : son stock ne sera plus touché.</p>
  <div class="vl-list">
  <?php if (!$props['stock']) echo $vide('Aucun stock à mettre à jour.');
  foreach ($props['stock'] as $m):
      $rupture = $m['sens'] === 'rupture';
      $centre = '<div class="vl-ligne"><span>Fournisseur</span><b class="' . ($rupture ? 'ko' : 'okk') . '">' . ($rupture ? 'En rupture' : 'De nouveau en stock') . '</b></div>'
              . '<div class="vl-ligne"><span>Chez nous</span><s>' . ((int)$m['stock'] > 0 ? (int)$m['stock'] . ' en stock' : 'Épuisée') . '</s><i>→</i><b>' . ($rupture ? 'Épuisée' : '1 en stock') . '</b></div>' . $lu($m);
      echo $carte($m, $centre, $bouton($m['ref'], 'stock_appliquer', 'Appliquer', 'gold') . $bouton($m['ref'], 'stock_ignorer', 'Ignorer', 'ghost') . $bouton($m['ref'], 'verrouiller', 'Verrouiller', 'ghost'));
  endforeach; ?>
  </div>

<?php elseif ($o === 'verifier'): ?>
  <p class="vl-aide">Le script n'a pas pu conclure : page disparue, lien qui mène peut-être à une autre montre, ou prix qui a beaucoup bougé d'un coup. <b>Rien n'a été touché.</b> Ouvre la page chez le fournisseur pour voir, puis corrige le lien (onglet Liens) ou marque l'alerte comme vérifiée. Pour en marquer plusieurs d'un coup, coche-les (ou « Tout sélectionner ») puis <b>C'est vérifié pour la sélection</b>.</p>
  <div class="vl-list" id="vl-verif">
  <?php if (!$props['verifier']) echo $vide('Rien à vérifier.');
  foreach ($props['verifier'] as $m):
      $raison = $m['raison'] ?? $m['detail'];
      $centre = '<div class="vl-ligne"><b class="ko">' . e(['introuvable' => 'Page introuvable', 'erreur' => 'Lecture impossible'][$m['etat']] ?? 'À vérifier') . '</b></div>'
              . '<div class="vl-raison">' . e($raison) . '</div>' . $lignesPrix($m) . $lu($m);
      [$mpBtn, $mpPan] = isset($m['raison']) ? $monPrix($m) : ['', ''];
      $btn = isset($m['raison']) ? $bouton($m['ref'], 'prix_appliquer', 'Appliquer quand même', 'gold') . $mpBtn : '';
      if ($m['etat'] === 'introuvable' && (int)$m['introuvable_nuits'] >= VEILLE_INTROUVABLE_NUITS) {
          $centre .= '<div class="vl-raison">Introuvable ' . (int)$m['introuvable_nuits'] . ' fois de suite : la montre n\'est sans doute plus vendue. Tu peux la retirer du site (c\'est toi qui décides).</div>';
          $btn = $bouton($m['ref'], 'retirer', 'Retirer du site', 'gold'); $mpPan = '';
      }
      echo $carte($m, $centre, $btn . $bouton($m['ref'], 'verif_ok', "C'est vérifié", 'ghost'), $mpPan, true);
  endforeach; ?>
  </div>
  <?php if ($props['verifier']): ?>
  <form method="post" id="vl-tout" class="vl-tout"><?= csrf_field() ?><input type="hidden" name="action" value="verif_selection">
    <label class="vl-tous"><input type="checkbox" id="vl-tous"> Tout sélectionner</label>
    <span id="vl-modifs">Aucune montre sélectionnée</span>
    <button class="sbtn gold" type="submit" id="vl-tout-btn" disabled>C'est vérifié pour la sélection</button>
  </form>
  <?php endif; ?>

<?php else: // historique
  $hist = db()->query('SELECT h.*, p.nom FROM veille_historique h LEFT JOIN produits p ON p.ref = h.produit_ref' . VEILLE_BIN . ' ORDER BY h.id DESC LIMIT 150')->fetchAll();
  $passages = db()->query('SELECT * FROM veille_passages ORDER BY id DESC LIMIT 10')->fetchAll();
  $quoi = ['prix' => 'Prix changé chez le fournisseur', 'dispo' => 'Disponibilité changée chez le fournisseur', 'introuvable' => 'Page disparue chez le fournisseur',
           'prix_applique' => 'Prix appliqué', 'prix_garde' => 'Prix gardé', 'prix_perso' => 'Mon prix appliqué', 'stock_applique' => 'Stock appliqué', 'stock_ignore' => 'Stock ignoré',
           'verrouiller' => 'Verrouillée', 'rupture_auto' => 'Rupture appliquée automatiquement', 'rupture_annulee' => 'Rupture annulée (verrouillée)', 'retiree' => 'Retirée du site', 'deverrouiller' => 'Déverrouillée', 'verifie' => 'Alerte vérifiée'];
  $val = function (string $q, $v) use ($eur): string {
      if ($v === null || $v === '') return '';
      if ($q === 'prix' || $q === 'prix_garde') return $eur($v);
      if ($q === 'dispo') return $v ? 'en stock' : 'en rupture';
      if (in_array($q, ['rupture_auto', 'rupture_annulee'], true)) return (int)$v > 0 ? "$v en stock" : 'Épuisée';
      if ($q === 'stock_applique') return (int)$v > 0 ? "$v en stock" : 'Épuisée';
      if ($q === 'stock_ignore') return (int)$v > 0 ? "$v" : '0';
      return (string)$v;
  }; ?>
  <p class="vl-aide">Tout est noté : ce que le script a vu chez les fournisseurs, et ce que l'équipe a appliqué ou refusé.</p>
  <div class="vl-histo">
    <?php if (!$hist): ?><div class="vl-vide"><b>Rien pour l'instant.</b><span>Les changements apparaîtront ici dès la deuxième lecture d'une montre.</span></div><?php endif; ?>
    <?php foreach ($hist as $h): $a = $val($h['quoi'], $h['avant']); $b = $val($h['quoi'], $h['apres']); ?>
      <div class="vl-h"><span class="vl-hd"><?= e($date_fr($h['cree_le'])) ?></span>
        <span><span class="code-pf"><?= e($h['produit_ref']) ?></span> <?= e(nom_court((string)$h['nom'])) ?></span>
        <span><b><?= e($quoi[$h['quoi']] ?? $h['quoi']) ?></b><?= $a !== '' || $b !== '' ? ' : ' . e($a) . ($b !== '' ? ' → ' . e($b) : '') : '' ?></span>
        <span class="vl-par"><?= $h['par'] ? e($h['par']) : 'Script' ?></span></div>
    <?php endforeach; ?>
  </div>
  <h2 class="vl-h2">Derniers passages du script</h2>
  <div class="vl-histo">
    <?php if (!$passages): ?><div class="vl-vide"><b>Aucun passage.</b><span>Le script n'a pas encore tourné.</span></div><?php endif; ?>
    <?php foreach ($passages as $p): ?>
      <div class="vl-h"><span class="vl-hd"><?= e($date_fr($p['debut'])) ?></span>
        <span><?= (int)$p['lues'] ?> montre<?= $p['lues'] > 1 ? 's' : '' ?> lue<?= $p['lues'] > 1 ? 's' : '' ?></span>
        <span><?= (int)$p['changements'] ?> changement<?= $p['changements'] > 1 ? 's' : '' ?><?= $p['erreurs'] ? ' · ' . (int)$p['erreurs'] . ' problème' . ($p['erreurs'] > 1 ? 's' : '') : '' ?><?= $p['note'] ? ' · ' . e($p['note']) : '' ?></span>
        <span class="vl-par"><?= !$p['fin'] ? 'En cours' : (str_starts_with((string)$p['note'], 'Interrompu') ? 'Interrompu' : 'Terminé') ?></span></div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
