<?php
require __DIR__ . '/inc/auth.php';

// Une montre (ref=PF-…), un coffret (ref=CF-…) ou un coffret sur mesure (compose=PF-…,PF-…)
$p = offre((string)($_GET['ref'] ?? ''), (string)($_GET['compose'] ?? ''));
if (!$p) rediriger('index.php#collection');

// Montre (ou montre du coffret) épuisée : on ne prend pas la commande
if (!empty($p['epuise'])) {
    $titre = 'Épuisée — Poignée de Fer';
    require __DIR__ . '/inc/header.php';
    $lesquelles = !empty($p['montres']) ? array_column(array_filter($p['montres'], fn($m) => $m['epuise']), 'court') : [];
    ?>
<main>
  <div class="auth epuise-msg">
    <h1>Victime de son succès</h1>
    <p class="sub"><?= $lesquelles
        ? 'Ce coffret n\'est plus disponible : ' . e(implode(', ', $lesquelles)) . (count($lesquelles) > 1 ? ' sont épuisées.' : ' est épuisée.')
        : '« ' . e($p['nom']) . ' » vient d\'être vendue : il n\'en reste plus pour le moment.' ?></p>
    <p class="sub">Écrivez-nous sur WhatsApp : nous pouvons peut-être la recommander, ou vous proposer un modèle proche.</p>
    <div class="f">
      <a class="btn gold" href="index.php#collection">Voir les autres montres</a>
      <a class="btn ghost" href="<?= e(wa_lien('Bonjour ' . BOUTIQUE . ' 👋 La montre « ' . (!empty($p['montres']) ? $p['nom'] : $p['nom']) . ' » est épuisée sur le site. Pouvez-vous la recommander ?')) ?>" target="_blank" rel="noopener">Nous écrire sur WhatsApp</a>
    </div>
  </div>
</main>
<?php
    require __DIR__ . '/inc/footer.php';
    exit;
}
$cible = isset($p['compose']) ? 'compose=' . rawurlencode($p['compose']) : 'ref=' . rawurlencode($p['id']);

$c = client();
$invite = isset($_GET['invite']);

// On prépare la commande avec son numéro, puis on envoie le client sur WhatsApp.
// Elle n'apparaît dans le tableau de bord qu'une fois le numéro validé par l'équipe.
function creer_commande(array $p, ?array $c, string $tel, string $nom, string $quartier): ?string {
    if (trop_de_tentatives('cmd-ip:' . ip(), 30, 3600)) return null;          // anti-spam : 30 par heure maximum
    noter_tentative('cmd-ip:' . ip());
    db()->prepare("INSERT INTO commandes (client_id, ref, produit, prix, etat, cree_le, maj_le, tel, nom_client, quartier_client, montres) VALUES (?, ?, ?, ?, 'attente', ?, ?, ?, ?, ?, ?)")
        ->execute([$c['id'] ?? null, $p['id'], libelle_commande($p), $p['prix'], now(), now(), $tel, $nom ?: null, $quartier ?: null, implode(',', refs_offre($p))]);
    $id = (int)db()->lastInsertId();
    $numero = numero_commande($id);
    db()->prepare('UPDATE commandes SET numero = ? WHERE id = ?')->execute([$numero, $id]);
    return $numero;
}

function message_commande(array $p, ?string $numero, string $nom, string $tel, string $quartier): string {
    $msg = "Bonjour " . BOUTIQUE . " 👋\nJe souhaite commander :\n";
    if (!empty($p['montres'])) {
        $msg .= '• ' . ($p['type'] === 'sur_mesure' ? 'Coffret sur mesure' : "Coffret « {$p['nom']} » ({$p['theme_label']}, réf. {$p['id']})") . "\n";
        foreach ($p['montres'] as $m) $msg .= "   – {$m['court']} (réf. {$m['id']})\n";
        $msg .= '• Prix du coffret : ' . fcfa($p['prix']) . ' au lieu de ' . fcfa($p['prix_separes']) . "\n";
    } else {
        $msg .= "• {$p['nom']} (réf. {$p['id']})\n• Prix : " . fcfa($p['prix']) . (isset($p['prix_avant']) ? ' (promo, au lieu de ' . fcfa($p['prix_avant']) . ')' : '') . "\n";
    }
    if ($numero) $msg .= "• N° de commande : $numero\n";
    return $msg . "\nNom : $nom\nWhatsApp : " . tel_lisible($tel) . "\nQuartier : " . ($quartier ?: 'à préciser');
}

// Client connecté : tout est déjà connu
if ($c) {
    $numero = creer_commande($p, $c, $c['telephone'], '', '');
    rediriger(wa_lien(message_commande($p, $numero, $c['nom'], $c['telephone'], (string)$c['quartier'])));
}

// Client sans compte : on demande son numéro WhatsApp pour le prévenir de chaque étape
$err = [];
$v = $_SESSION['invite'] ?? ['nom' => '', 'indicatif' => '241', 'numero' => '', 'quartier' => ''];
if ($invite && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $v = ['nom' => trim((string)($_POST['nom'] ?? '')), 'indicatif' => (string)($_POST['indicatif'] ?? '241'),
          'numero' => trim((string)($_POST['numero'] ?? '')), 'quartier' => trim((string)($_POST['quartier'] ?? ''))];
    $tel = normaliser_tel($v['indicatif'], $v['numero']);
    if (!csrf_ok()) $err[] = 'La page a expiré. Réessayez.';
    if (mb_strlen($v['nom']) < 2 || mb_strlen($v['nom']) > 120) $err[] = 'Indiquez votre nom.';
    if (!$tel) $err[] = 'Ce numéro WhatsApp ne semble pas valide.';
    if (mb_strlen($v['quartier']) > 120) $err[] = 'Le quartier est trop long.';
    if (!empty($_POST['site_web'])) $err[] = 'Réessayez.';            // robot
    if (!$err) {
        $_SESSION['invite'] = $v;                                     // pré-rempli pour la prochaine commande
        $numero = creer_commande($p, null, $tel, $v['nom'], $v['quartier']);
        rediriger(wa_lien(message_commande($p, $numero, $v['nom'], $tel, $v['quartier'])));
    }
}

$retour = 'commander.php?' . $cible;
$titre = 'Commander ' . $p['nom'] . ' — Poignée de Fer';
require __DIR__ . '/inc/header.php';
?>
<main>
  <div class="auth">
    <?php if ($invite): ?>
      <h1>Votre numéro WhatsApp</h1>
      <p class="sub">On vous enverra chaque étape de votre commande jusqu'à la livraison.</p>
    <?php else: ?>
      <h1>Presque fini</h1>
      <p class="sub">Connectez-vous pour que votre commande parte déjà remplie.</p>
    <?php endif; ?>
    <div class="prod">
      <?php if (!empty($p['montres'])): ?><div class="mosa n<?= min(4, count($p['montres'])) ?>"><?php foreach (array_slice($p['montres'], 0, 4) as $m): ?><?php if ($m['img']): ?><img src="<?= e($m['img']) ?>" alt=""><?php else: ?><span></span><?php endif; ?><?php endforeach; ?></div>
      <?php elseif (!empty($p['img'])): ?><img src="<?= e($p['img']) ?>" alt=""><?php else: ?><div class="ph"></div><?php endif; ?>
      <div><b><?= e(empty($p['montres']) ? $p['nom'] : libelle_commande($p)) ?></b><span><?= fcfa($p['prix']) ?><?php if (isset($p['prix_avant']) || isset($p['prix_separes'])): ?> <s><?= fcfa($p['prix_separes'] ?? $p['prix_avant']) ?></s><?php endif; ?></span></div>
    </div>
    <?php foreach ($err as $m): ?><div class="msg err"><?= e($m) ?></div><?php endforeach; ?>

    <?php if ($invite): ?>
      <form class="f" method="post" action="commander.php?<?= e($cible) ?>&amp;invite=1">
        <?= csrf_field() ?>
        <div class="hp" aria-hidden="true"><label>Ne pas remplir <input name="site_web" tabindex="-1" autocomplete="off"></label></div>
        <label>Numéro WhatsApp
          <div class="tel">
            <select name="indicatif" aria-label="Indicatif du pays">
              <?= options_indicatifs((string)$v['indicatif']) ?>
            </select>
            <input name="numero" type="tel" inputmode="tel" autocomplete="tel-national" placeholder="77 12 34 56" required value="<?= e($v['numero']) ?>">
          </div>
          <small class="note-tel">Numéro de n'importe quel pays · livraison à Libreville et environs</small>
        </label>
        <label>Votre nom <input name="nom" autocomplete="name" required maxlength="120" value="<?= e($v['nom']) ?>"></label>
        <label>Quartier <span class="opt">(facultatif)</span><input name="quartier" maxlength="120" placeholder="Louis, Akanda, Nzeng-Ayong…" value="<?= e($v['quartier']) ?>"></label>
        <button class="btn wa" type="submit"><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.1-.3-.2-.5-.3Z"/></svg>Continuer sur WhatsApp</button>
        <p class="note">Votre numéro sert uniquement au suivi de cette commande.
          <a href="inscription.php?retour=<?= e(rawurlencode($retour)) ?>" style="color:var(--gold2)">Créer un compte</a> pour suivre vos commandes sur le site.</p>
        <p class="note legal-ok">En continuant, vous acceptez nos <a href="conditions-de-vente.php" target="_blank">conditions de vente</a> et notre <a href="confidentialite.php" target="_blank">politique de confidentialité</a>.</p>
      </form>
    <?php else: ?>
      <div class="f">
        <a class="btn gold" href="connexion.php?retour=<?= e(rawurlencode($retour)) ?>">Se connecter</a>
        <a class="btn ghost" href="inscription.php?retour=<?= e(rawurlencode($retour)) ?>">Créer mon compte</a>
        <div class="or">ou</div>
        <a class="btn wa" href="commander.php?<?= e($cible) ?>&amp;invite=1"><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.1-.3-.2-.5-.3Z"/></svg>Commander sans compte</a>
      </div>
    <?php endif; ?>
  </div>
</main>
<?php require __DIR__ . '/inc/footer.php'; ?>
