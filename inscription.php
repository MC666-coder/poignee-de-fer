<?php
require __DIR__ . '/inc/auth.php';
if (client()) rediriger('compte.php');

$err = [];
$v = ['nom' => '', 'indicatif' => '241', 'numero' => '', 'email' => '', 'quartier' => ''];
$retour = retour_sur();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($v as $k => $_) $v[$k] = trim($_POST[$k] ?? $v[$k]);
    $mdp = $_POST['mdp'] ?? '';
    $mdp2 = $_POST['mdp2'] ?? '';
    $tel = normaliser_tel($v['indicatif'], $v['numero']);

    if (!csrf_ok()) $err[] = 'La page a expiré. Réessayez.';
    if (!empty($_POST['site_web'])) $err[] = 'Inscription refusée.';                 // champ piège invisible : rempli = robot
    // chaque essai compte (pas seulement les inscriptions réussies) : on ne peut pas tester
    // à l'infini quels numéros sont déjà clients
    if (trop_de_tentatives('inscr-ip:' . ip(), 5, 3600) || trop_de_tentatives('inscr-essai:' . ip(), 20, 3600)) $err[] = 'Trop d\'essais depuis cette connexion. Réessayez dans une heure.';
    noter_tentative('inscr-essai:' . ip());
    if (mb_strlen($v['nom']) > 120 || mb_strlen($v['quartier']) > 120 || strlen($v['email']) > 190) $err[] = 'Un des champs est trop long.';
    if (mb_strlen($v['nom']) < 2) $err[] = 'Indiquez votre nom.';
    if (!$tel) $err[] = 'Ce numéro de téléphone ne semble pas valide.';
    if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $err[] = "Cette adresse e-mail n'est pas valide.";
    if ($m = mdp_probleme($mdp)) $err[] = $m;
    if ($mdp !== $mdp2) $err[] = 'Les deux mots de passe ne sont pas identiques.';

    if (!$err) {
        $st = db()->prepare('SELECT telephone, email FROM clients WHERE telephone IN (?, ?) OR (email IS NOT NULL AND email = ?)');
        $st->execute([...variantes_tel($tel), $v['email'] ?: null]);
        if ($d = $st->fetch()) {
            $err[] = in_array($d['telephone'], variantes_tel($tel), true)
                ? 'Un compte existe déjà avec ce numéro. <a href="connexion.php?retour=' . e(rawurlencode($retour)) . '">Se connecter</a>'
                : 'Un compte existe déjà avec cette adresse e-mail.';
        }
    }

    if (!$err) {
        db()->prepare('INSERT INTO clients (nom, telephone, email, quartier, mot_de_passe, cree_le) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$v['nom'], $tel, $v['email'] ?: null, $v['quartier'] ?: null, password_hash($mdp, PASSWORD_DEFAULT), now()]);
        $nouveau = (int)db()->lastInsertId();      // à lire tout de suite, avant toute autre écriture en base
        noter_tentative('inscr-ip:' . ip());
        connecter($nouveau);
        $_SESSION['flash'] = 'Bienvenue chez Poignée de Fer, votre compte est créé.';
        rediriger($retour);
    }
}

$titre = 'Créer mon compte — Poignée de Fer';
require __DIR__ . '/inc/header.php';
?>
<main>
  <div class="auth">
    <h1>Créer mon compte</h1>
    <p class="sub">30 secondes, et vos prochaines commandes partent en un clic.</p>
    <ul class="why">
      <li>Commande WhatsApp préremplie avec vos infos</li>
      <li>Historique de vos commandes</li>
      <li>Nouveautés et offres réservées aux clients</li>
    </ul>
    <?php foreach ($err as $m): ?><div class="msg err"><?= $m ?></div><?php endforeach; ?>
    <form class="f" method="post" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="retour" value="<?= e($retour) ?>">
      <div class="hp" aria-hidden="true"><label>Ne pas remplir <input name="site_web" tabindex="-1" autocomplete="off"></label></div>
      <label>Nom et prénom
        <input name="nom" autocomplete="name" required value="<?= e($v['nom']) ?>">
      </label>
      <label>Numéro WhatsApp
        <div class="tel">
          <select name="indicatif" aria-label="Indicatif du pays">
            <?php foreach (INDICATIFS as $k => $l): ?><option value="<?= $k ?>" <?= $v['indicatif'] == $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
          </select>
          <input name="numero" type="tel" inputmode="tel" autocomplete="tel-national" placeholder="77 12 34 56" required value="<?= e($v['numero']) ?>">
        </div>
      </label>
      <div class="two-col">
        <label>Quartier <span class="opt">(facultatif)</span>
          <input name="quartier" placeholder="Louis, Akanda…" value="<?= e($v['quartier']) ?>">
        </label>
        <label>E-mail <span class="opt">(facultatif)</span>
          <input name="email" type="email" autocomplete="email" value="<?= e($v['email']) ?>">
        </label>
      </div>
      <div class="two-col">
        <label>Mot de passe
          <input name="mdp" type="password" autocomplete="new-password" minlength="8" required>
        </label>
        <label>Confirmer
          <input name="mdp2" type="password" autocomplete="new-password" minlength="8" required>
        </label>
      </div>
      <p class="opt" style="margin:-8px 0 0;font-size:13px">Au moins 8 caractères, avec des lettres et des chiffres.</p>
      <button class="btn gold" type="submit">Créer mon compte</button>
      <p class="note legal-ok" style="margin-top:0">En créant votre compte, vous acceptez nos <a href="conditions-de-vente.php" target="_blank">conditions de vente</a> et notre <a href="confidentialite.php" target="_blank">politique de confidentialité</a>.</p>
    </form>
    <p class="alt">Déjà client ? <a href="connexion.php?retour=<?= e(rawurlencode($retour)) ?>">Se connecter</a></p>
  </div>
</main>
<?php require __DIR__ . '/inc/footer.php'; ?>
