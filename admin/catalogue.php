<?php
require __DIR__ . '/_base.php';
require_once __DIR__ . '/../inc/veille.php';
exiger_admin();
$ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';

const DOSSIER_PHOTOS = 'img/produits/';
$err = [];

function trouver(string $ref): ?array {
    $st = db()->prepare('SELECT * FROM produits WHERE ref = ?');
    $st->execute([$ref]);
    return $st->fetch() ?: null;
}
function nouvelle_ref(): string {
    $max = 0;
    foreach (db()->query('SELECT ref FROM produits') as $r) if (preg_match('/^PF-(\d+)$/', $r['ref'], $m)) $max = max($max, (int)$m[1]);
    return sprintf('PF-%02d', $max + 1);
}
function supprimer_photo(?string $img): void {
    if ($img && str_starts_with($img, DOSSIER_PHOTOS)) @unlink(__DIR__ . '/../' . $img);
}

// Format de toutes les photos de montres : carré 1200 × 1200, fond blanc, montre entière et centrée
// (88 % de la hauteur, 80 % de la largeur au plus). Le fond blanc ou transparent autour de la montre est
// d'abord retiré, puis une marge identique est remise : toutes les cartes de la collection ont le même cadrage.
// Une photo sans fond blanc (mise en scène, fond coloré) est simplement posée en entier dans le carré.
function photo_carree(GdImage $src): GdImage {
    $w = imagesx($src); $h = imagesy($src);
    $fond = fn(int $p) => (($p >> 24) & 127) > 100 || ((($p >> 16) & 255) > 242 && (($p >> 8) & 255) > 242 && ($p & 255) > 242);
    $pas = max(1, (int)(max($w, $h) / 400));   // grande photo : on regarde un pixel sur quelques-uns, c'est assez précis
    $x0 = $w; $x1 = -1; $y0 = $h; $y1 = -1;
    for ($y = 0; $y < $h; $y += $pas) for ($x = 0; $x < $w; $x += $pas)
        if (!$fond(imagecolorat($src, $x, $y))) { $x0 = min($x0, $x); $x1 = max($x1, $x); $y0 = min($y0, $y); $y1 = max($y1, $y); }
    if ($x1 < $x0) { $x0 = 0; $y0 = 0; $x1 = $w - 1; $y1 = $h - 1; }   // photo toute blanche : on garde tout
    $x1 = min($w - 1, $x1 + $pas); $y1 = min($h - 1, $y1 + $pas);
    $cw = $x1 - $x0 + 1; $ch = $y1 - $y0 + 1;
    $C = 1200; $k = min(0.88 * $C / $ch, 0.80 * $C / $cw);
    $nw = max(1, (int)round($cw * $k)); $nh = max(1, (int)round($ch * $k));
    $img = imagecreatetruecolor($C, $C);
    imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
    imagealphablending($img, true);   // transparence de la photo d'origine -> blanc
    // ordre : destination x, y · source x, y · taille dans la destination · taille dans la source
    imagecopyresampled($img, $src, (int)(($C - $nw) / 2), (int)(($C - $nh) / 2), $x0, $y0, $nw, $nh, $cw, $ch);
    return $img;
}

// La photo est redessinée pixel par pixel (si GD est disponible) : tout code caché dedans disparaît.
// Elle est mise au format carré ci-dessus, assez léger pour que le site reste rapide sur mobile.
function enregistrer_photo(string $tmp, string $dest, int $type): bool {
    if (!is_uploaded_file($tmp)) return false;
    if (!function_exists('imagecreatefromstring')) return move_uploaded_file($tmp, $dest);
    $src = @imagecreatefromstring((string)file_get_contents($tmp));
    if (!$src) return false;
    $img = photo_carree($src);
    $ok = match ($type) {
        IMAGETYPE_PNG => imagepng($img, $dest, 7),
        IMAGETYPE_WEBP => function_exists('imagewebp') ? imagewebp($img, $dest, 85) : false,
        default => imagejpeg($img, $dest, 85),
    };
    imagedestroy($src); imagedestroy($img);
    return $ok;
}

// ---------- enregistrement (ajout ou modification), appelé sans recharger la page ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $repondre = fn(array $d) => exit(json_encode($d, JSON_UNESCAPED_UNICODE));
    // Envoi plus gros que la limite du serveur (post_max_size) : PHP vide tout le formulaire
    if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) $repondre(['err' => ['La photo est trop lourde pour le serveur (' . ini_get('post_max_size') . ' maximum). Choisissez une photo plus légère.']]);
    if (!csrf_ok()) $repondre(['err' => ['La page a expiré. Rechargez-la.']]);
    $p = trouver((string)($_POST['ref'] ?? ''));

    $nom = trim((string)($_POST['nom'] ?? ''));
    $cat = (string)($_POST['cat'] ?? '');
    $desc = trim((string)($_POST['description'] ?? ''));
    $badge = trim((string)($_POST['badge'] ?? ''));
    $stock = trim((string)($_POST['stock'] ?? '1'));
    // Code modèle du fabricant : facultatif, jamais montré sur le site public
    $modele = strtoupper(trim(preg_replace('/\s+/', '', (string)($_POST['modele'] ?? ''))));
    if ($modele !== '' && !preg_match('~^[A-Z0-9][A-Z0-9/.-]{1,39}$~', $modele)) $err[] = 'Le code modèle ne doit contenir que des lettres, des chiffres et les signes - / . (ex. MTP-1302PD-7A1VEF).';
    if (!preg_match('/^\d{1,4}$/', $stock)) $err[] = 'Indiquez le stock : le nombre de pièces disponibles (0 = épuisée).';
    $stock = (int)$stock;
    if (mb_strlen($nom) < 2 || mb_strlen($nom) > 120) $err[] = 'Donnez un nom à la montre.';
    if (!isset(CATEGORIES[$cat])) $err[] = 'Choisissez une catégorie : pour lui ou pour elle.';
    if (mb_strlen($desc) > 255) $err[] = 'La description est trop longue (255 caractères maximum).';
    if (mb_strlen($badge) > 40) $err[] = "L'étiquette est trop longue (40 caractères maximum).";

    // Fournisseur (pastille) et prix d'achat : admin seulement
    $achat = trim(str_replace([',', ' ', '€'], ['.', '', ''], (string)($_POST['prix_achat'] ?? '')));
    // Un seul prix à saisir : le prix d'achat en €. Le prix du site (FCFA) en est toujours calculé par la formule.
    $prix = 0;
    if ($achat === '') $err[] = "Indiquez le prix d'achat en euros : le prix du site est calculé avec la formule.";
    elseif (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $achat) || (float)$achat <= 0) $err[] = "Le prix d'achat doit être un montant en euros (ex. 67,80).";
    else { $achat = (float)$achat; $prix = prix_site_fcfa($achat); }
    $fourn_choix = (string)($_POST['fournisseur'] ?? '');
    $fourn_id = null; $nouveau_fourn = null;
    if ($fourn_choix === 'nouveau') {
        $nouveau_fourn = [trim((string)($_POST['fournisseur_nom'] ?? '')), strtoupper(trim((string)($_POST['fournisseur_couleur'] ?? '')))];
        array_push($err, ...verifier_nouveau_fournisseur(...$nouveau_fourn));
    } elseif ($fourn_choix !== '') {
        if (!fournisseur((int)$fourn_choix)) $err[] = "Ce fournisseur n'existe plus. Rechargez la page.";
        else $fourn_id = (int)$fourn_choix;
    } else $err[] = 'Choisissez le fournisseur de la montre (ou ajoutez-en un nouveau).';
    // Marque (filtre du site) : choisie dans la liste, ou nouvelle (si elle existe déjà sous une autre écriture, on reprend l'existante)
    $marque_choix = (string)($_POST['marque'] ?? '');
    $marque_id = null; $nouvelle_marque = null;
    if ($marque_choix === 'nouvelle') {
        $mn = trim(preg_replace('/\s+/u', ' ', (string)($_POST['marque_nom'] ?? '')));
        if (mb_strlen($mn) < 2 || mb_strlen($mn) > 60) $err[] = 'Donnez le nom de la nouvelle marque (2 à 60 caractères).';
        elseif ($ex = marque_existante($mn)) $marque_id = $ex['id'];
        else $nouvelle_marque = $mn;
    } elseif ($marque_choix !== '' && isset(noms_marques()[(int)$marque_choix])) $marque_id = (int)$marque_choix;
    elseif ($marque_choix !== '') $err[] = "Cette marque n'existe plus. Rechargez la page.";
    else $err[] = 'Choisissez la marque de la montre (ou ajoutez-en une nouvelle) : elle sert au filtre du site.';

    $img = $p['img'] ?? null;
    $nouvelle = null;
    $f = $_FILES['photo'] ?? null;
    if (!$err && $f && $f['error'] !== UPLOAD_ERR_NO_FILE) {
        $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
        $info = $f['error'] === UPLOAD_ERR_OK ? @getimagesize($f['tmp_name']) : false;
        if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) $err[] = 'La photo est trop lourde pour le serveur (' . ini_get('upload_max_filesize') . ' maximum). Choisissez une photo plus légère.';
        elseif ($f['error'] !== UPLOAD_ERR_OK) $err[] = "La photo n'a pas été reçue en entier (code {$f['error']}). Réessayez.";
        elseif (!$info || !isset($types[$info[2]])) $err[] = 'La photo doit être une image JPG, PNG ou WEBP.';
        elseif ($f['size'] > 8 * 1024 * 1024) $err[] = 'La photo est trop lourde (8 Mo maximum).';
        else {
            $dir = __DIR__ . '/../' . DOSSIER_PHOTOS;
            if (!is_dir($dir)) mkdir($dir, 0775, true);
            $nouvelle = DOSSIER_PHOTOS . bin2hex(random_bytes(6)) . '.' . $types[$info[2]];
            if (!enregistrer_photo($f['tmp_name'], __DIR__ . '/../' . $nouvelle, $info[2])) { $err[] = "La photo n'a pas pu être enregistrée."; $nouvelle = null; }
        }
    }
    // Lien de la montre chez son fournisseur (facultatif, admin seulement) : le même que dans Fournisseurs → Liens
    $lien_envoye = array_key_exists('lien_fourn', $_POST);
    $lien = null;
    if ($lien_envoye) {
        $fo = $fourn_id ? fournisseur($fourn_id) : null;
        [$lien, $e] = lien_fournisseur_valide((string)$_POST['lien_fourn'], $fo);
        if ($e) $err[] = 'Lien chez le fournisseur : ' . $e;
    }
    if ($err) { if ($nouvelle) supprimer_photo($nouvelle); $repondre(['err' => $err]); }

    if ($nouvelle) { if ($p) supprimer_photo($p['img']); $img = $nouvelle; }
    elseif (!empty($_POST['sans_photo'])) { if ($p) supprimer_photo($p['img']); $img = null; }

    $moi = admin_moi()['identifiant'];
    if ($nouveau_fourn) {
        $fourn_id = creer_fournisseur(...$nouveau_fourn);
        journaliser($moi, 'catalogue', 'fournisseur', '', "a ajouté le fournisseur « {$nouveau_fourn[0]} »");
    }
    if ($nouvelle_marque) {
        $marque_id = creer_marque($nouvelle_marque);
        journaliser($moi, 'catalogue', 'marque', '', "a ajouté la marque « $nouvelle_marque »");
    }
    if ($p) {
        db()->prepare('UPDATE produits SET nom = ?, prix = ?, cat = ?, description = ?, badge = ?, img = ?, stock = ?, fournisseur_id = ?, prix_achat = ?, modele = ?, marque_id = ? WHERE id = ?')
            ->execute([$nom, $prix, $cat, $desc ?: null, $badge ?: null, $img, $stock, $fourn_id, $achat, $modele ?: null, $marque_id, $p['id']]);
        $ref = $p['ref'];
        $msg = "« $nom » est mise à jour.";
        $diff = difference_produit($p, ['nom' => $nom, 'prix' => $prix, 'cat' => $cat, 'description' => $desc ?: null, 'badge' => $badge ?: null, 'img' => $img]);
        if ((string)$p['modele'] !== $modele) $diff[] = 'code modèle → ' . ($modele ?: 'vide');
        if ((int)$p['marque_id'] !== (int)$marque_id) $diff[] = 'marque → ' . (noms_marques()[$marque_id] ?? '?');
        if ((int)$p['stock'] !== $stock) $diff[] = "stock {$p['stock']} → $stock";
        if ((int)$p['fournisseur_id'] !== (int)$fourn_id) $diff[] = 'fournisseur → ' . (fournisseur($fourn_id)['nom'] ?? '?');
        if ((float)$p['prix_achat'] !== (float)$achat) $diff[] = "prix d'achat → " . ($achat === null ? 'vide' : number_format($achat, 2, ',', ' ') . ' €');
        if ($lien_envoye) {
            $l = db()->prepare('SELECT lien FROM veille_montres WHERE produit_ref = ?');
            $l->execute([$ref]);
            $ancien = $l->fetchColumn() ?: null;
            if ($ancien !== $lien) { enregistrer_lien($ref, $lien); $diff[] = $lien ? 'lien fournisseur ' . ($ancien ? 'modifié' : 'ajouté') : 'lien fournisseur effacé'; }
        }
        if ($diff) journaliser($moi, 'catalogue', 'modifiee', $ref, "a modifié « $nom » : " . implode(', ', $diff));
    } else {
        $ref = nouvelle_ref();
        db()->prepare('INSERT INTO produits (ref, nom, cat, prix, description, img, badge, stock, fournisseur_id, prix_achat, modele, marque_id, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$ref, $nom, $cat, $prix, $desc ?: null, $img, $badge ?: null, $stock, $fourn_id, $achat, $modele ?: null, $marque_id, now()]);
        $msg = "« $nom » est ajoutée à la collection, en première position.";
        if ($lien) enregistrer_lien($ref, $lien);
        journaliser($moi, 'catalogue', 'ajoutee', $ref, "a ajouté « $nom » au catalogue (" . CATEGORIES[$cat] . ' · ' . fcfa($prix) . ')');
    }
    $repondre(['ok' => $msg, 'ref' => $ref, 'catalogue' => catalogue_admin()]);
}

admin_haut('Catalogue', 'catalogue');
?>
<div class="head">
  <div><h1 class="t">Catalogue</h1><p class="lead" style="margin:0"><span class="live"><i></i> En direct</span> Ajoutez, modifiez ou retirez les montres : le site se met à jour tout seul.</p></div>
  <a class="sbtn" href="../index.php?depuis=catalogue#collection">Voir la collection ↗</a>
</div>

<div id="cat-app">
<div class="cat-grid">
  <div class="panel" id="form">
    <h2 id="ftitre">Ajouter une montre</h2>
    <div class="vmsg" id="fmsg" role="status"></div>
    <form class="f" id="pform" enctype="multipart/form-data" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="ref" value="">
      <div class="two-col">
        <label>Nom de la montre <input name="nom" maxlength="120" placeholder="Casio Collection – Acier, cadran blanc"></label>
        <label>Prix d'achat (€) <input name="prix_achat" inputmode="decimal" placeholder="67,80"></label>
      </div>
      <div class="hint-code" id="hint-code" hidden></div>
      <div class="two-col marque-l">
        <label>Marque <span class="opt">(filtre du site)</span>
          <select name="marque" id="i-marque"></select></label>
        <label id="marque-nouv" hidden>Nom de la nouvelle marque
          <input name="marque_nom" maxlength="60" placeholder="Seiko" autocomplete="off"></label>
      </div>
      <div class="marque-note" id="marque-note" hidden></div>
      <div class="calc" id="calc-prix" aria-live="polite"></div>
      <fieldset class="fourn-box">
        <legend>Fournisseur <span class="opt">(visible seulement dans l'admin)</span></legend>
        <div class="fourn-chips" id="fourn-chips"></div>
        <div class="fourn-nouv" id="fourn-nouv" hidden>
          <label>Nom du nouveau fournisseur <input name="fournisseur_nom" maxlength="60" placeholder="Chrono24"></label>
          <div style="font-size:14px;font-weight:500;margin:4px 0 8px">Couleur de sa pastille <span class="opt">(une couleur par fournisseur)</span></div>
          <div class="fourn-sw" id="fourn-sw"></div>
          <input type="hidden" name="fournisseur_couleur" value="">
        </div>
        <div class="modele-lien">
          <label class="modele-l">Code modèle du fabricant <span class="opt">(pour commander · jamais affiché sur le site)</span>
            <input name="modele" maxlength="40" placeholder="MTP-1302PD-7A1VEF" autocapitalize="characters" spellcheck="false"></label>
          <label class="modele-l lien-l">Lien de la montre chez le fournisseur <span class="opt">(facultatif · jamais affiché sur le site)</span>
            <input name="lien_fourn" id="i-lien" type="url" inputmode="url" maxlength="500" placeholder="Coller le lien de la montre chez le fournisseur…" autocomplete="off" spellcheck="false">
            <span class="lien-msg" id="lien-msg" aria-live="polite"></span></label>
        </div>
      </fieldset>
      <label>Stock <span class="opt">(nombre de pièces disponibles ; 0 = épuisée)</span> <input name="stock" type="number" min="0" max="9999" inputmode="numeric" value="1" style="max-width:160px"></label>
      <div>
        <div style="font-size:14px;font-weight:500;margin-bottom:8px">Catégorie</div>
        <div class="cats">
          <?php foreach (CATEGORIES as $k => $l): if ($k === 'duo') continue; ?>
            <label><input type="radio" name="cat" value="<?= $k ?>" <?= $k === 'homme' ? 'checked' : '' ?>><?= e($l) ?></label>
          <?php endforeach; ?>
        </div>
      </div>
      <label>Photo <span class="opt">(JPG, PNG ou WEBP, carrée de préférence)</span>
        <input type="file" name="photo" id="i-photo" accept="image/jpeg,image/png,image/webp">
      </label>
      <label id="sans-wrap" class="sans" hidden><input type="checkbox" name="sans_photo" value="1" id="i-sans" style="width:auto;min-height:0"> Retirer la photo actuelle</label>
      <label>Description <span class="opt">(facultatif)</span>
        <textarea name="description" maxlength="255" placeholder="Cadran bleu, boîtier acier, bracelet cuir."></textarea>
      </label>
      <label>Étiquette <span class="opt">(facultatif, ex. Nouveau, Promo, Idée cadeau)</span>
        <input name="badge" maxlength="40">
      </label>
      <div class="two-col">
        <button class="btn gold" type="submit" id="fbtn">Ajouter au catalogue</button>
        <button class="btn ghost" type="button" id="fannuler" hidden>Annuler</button>
      </div>
    </form>
  </div>

  <div class="preview">
    <div class="lbl">Aperçu dans la collection</div>
    <div id="apercu"></div>
  </div>
</div>

<div class="panel">
  <div class="head" style="margin-bottom:10px"><h2 style="margin:0">Montres (<span id="pcount">0</span>)</h2>
    <a class="sbtn" href="catalogue_excel.php" download title="Toutes les montres, fournisseurs, prix d'achat, frais, marge, prix et stock : fabriqué à l'instant, donc toujours à jour">Télécharger le fichier Excel (.xlsx)</a></div>
  <div class="p-onglets" id="p-onglets" role="tablist" aria-label="Afficher">
    <button type="button" role="tab" class="on" data-o="" aria-selected="true">Toutes <em id="o-toutes">0</em></button>
    <button type="button" role="tab" data-o="epuisees" aria-selected="false">Épuisées <em id="o-epuisees">0</em></button>
  </div>
  <div class="fourn-legende" id="fourn-legende" aria-label="Fournisseurs : cliquez pour filtrer"></div>
  <div class="p-filtres">
    <input type="search" id="p-cherche" class="p-cherche" placeholder="Rechercher une montre : nom, référence, marque ou fournisseur" aria-label="Rechercher une montre" autocomplete="off">
    <select id="p-marque" class="p-marque" aria-label="Filtrer par marque"></select>
  </div>
  <div class="stock-bar">
    <span id="stock-resume" aria-live="polite"></span>
    <label class="sans"><input type="checkbox" id="epuisees-vis" style="width:auto;min-height:0"> Laisser les montres épuisées visibles sur le site (mention « Épuisée »)</label>
  </div>
  <div class="prods" id="plist"></div>
  <div class="voir-plus" id="p-plus"></div>
</div>
</div>

<div class="toasts" id="toasts" aria-live="polite"></div>
<script type="application/json" id="cat-init"><?= json_encode(['catalogue' => catalogue_admin(), 'style' => STYLE_DEFAUT, 'couleurs' => COULEURS_PROPOSEES], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="<?= asset('assets/js/app.js', '../') ?>"></script>
<script src="<?= asset('admin/admin.js', '../') ?>"></script>
<?php admin_bas();
