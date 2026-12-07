<?php
// Configuration des 2 accès admin. Une fois terminée, cette page disparaît.
require __DIR__ . '/_base.php';
$moi = exiger_admin();
if (!est_principal($moi)) { flash("Cette page est réservée à l'admin principal."); rediriger('index.php'); }   // comptes admin : réservé à la développeuse
if (equipe_prete()) rediriger('index.php');

$err = '';
$v = ['identifiant' => '', 'email' => ''];

function verifier_acces(array $v, string $mdp, string $mdp2, int $sauf): string {
    if (!preg_match('/^[\w.@-]{3,60}$/u', $v['identifiant'])) return "L'identifiant doit faire au moins 3 caractères (lettres, chiffres, . _ - @).";
    if (strtolower($v['identifiant']) === 'demo') return 'Choisissez un autre identifiant que « demo ».';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) return "L'adresse e-mail n'est pas valide. Elle sert à récupérer le mot de passe.";
    if ($m = mdp_admin_probleme($mdp, $v['identifiant'])) return $m;
    if ($mdp !== $mdp2) return 'Les deux mots de passe ne sont pas identiques.';
    $st = db()->prepare('SELECT 1 FROM admins WHERE (identifiant = ? OR email = ?) AND id <> ?');
    $st->execute([$v['identifiant'], $v['email'], $sauf]);
    return $st->fetch() ? 'Cet identifiant ou cet e-mail est déjà utilisé.' : '';
}

// Étape 1 : remplacer « demo » (ou compléter son propre compte sans e-mail). Étape 2 : l'associé.
$etape = ($moi['identifiant'] === 'demo' || empty($moi['email'])) ? 'moi' : 'associe';
$st = db()->prepare('SELECT id FROM admins WHERE id <> ? ORDER BY id LIMIT 1');
$st->execute([$moi['id']]);
$autre = $st->fetchColumn();   // un éventuel 2e compte déjà créé (sans e-mail) sera complété

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v['identifiant'] = trim($_POST['identifiant'] ?? '');
    $v['email'] = trim($_POST['email'] ?? '');
    $mdp = $_POST['mdp'] ?? '';
    if (!csrf_ok()) $err = 'La page a expiré. Réessayez.';
    elseif (!($err = verifier_acces($v, $mdp, $_POST['mdp2'] ?? '', $etape === 'moi' ? (int)$moi['id'] : (int)$autre))) {
        $h = password_hash($mdp, PASSWORD_DEFAULT);
        if ($etape === 'moi') {
            db()->prepare('UPDATE admins SET identifiant = ?, email = ?, mot_de_passe = ? WHERE id = ?')->execute([$v['identifiant'], $v['email'], $h, $moi['id']]);
            $_SESSION['admin_fp'] = empreinte($h);
            session_regenerate_id(true);
            journaliser($v['identifiant'], 'equipe', 'config', null, 'a créé ses identifiants admin');
            flash('Vos identifiants sont enregistrés. Le compte « demo » n\'existe plus.');
        } elseif ($autre) {
            db()->prepare('UPDATE admins SET identifiant = ?, email = ?, mot_de_passe = ? WHERE id = ?')->execute([$v['identifiant'], $v['email'], $h, $autre]);
        } else {
            db()->prepare('INSERT INTO admins (identifiant, email, mot_de_passe, cree_le) VALUES (?, ?, ?, ?)')->execute([$v['identifiant'], $v['email'], $h, now()]);
        }
        if ($etape !== 'moi') journaliser($moi['identifiant'], 'equipe', 'config', null, "a créé l'accès admin de « {$v['identifiant']} »");
        if (equipe_prete()) {
            flash('Configuration terminée : vos 2 accès sont prêts et cette page de configuration a disparu. En cas d\'oubli, utilisez « Mot de passe oublié » avec votre e-mail.');
            rediriger('index.php');
        }
        rediriger('configuration.php');
    }
}


admin_haut('Configuration', 'config');
?>
<h1 class="t">Configuration des accès</h1>
<p class="lead">Deux accès seulement : le vôtre et celui de votre associé. Une fois les deux créés, cette page disparaît.</p>

<div class="panel" style="max-width:620px">
  <p style="margin:0 0 14px;color:var(--soft)">Étape <?= $etape === 'moi' ? '1' : '2' ?> sur 2</p>
  <?php if ($err): ?><div class="msg err"><?= e($err) ?></div><?php endif; ?>
  <?php if ($etape === 'moi'): ?>
    <h2>Vos identifiants</h2>
    <p style="color:var(--soft);margin:-6px 0 16px">Ils remplacent le compte de démo « demo ».</p>
  <?php else: ?>
    <h2>L'accès de votre associé</h2>
    <p style="color:var(--soft);margin:-6px 0 16px">Il pourra se connecter et récupérer son mot de passe avec son propre e-mail.</p>
  <?php endif; ?>
  <form class="f" method="post">
    <?= csrf_field() ?>
    <div class="two-col">
      <label>Identifiant <input name="identifiant" autocomplete="<?= $etape === 'moi' ? 'username' : 'off' ?>" required value="<?= e($v['identifiant']) ?>"></label>
      <label>E-mail <input name="email" type="email" required value="<?= e($v['email']) ?>"></label>
    </div>
    <div class="two-col">
      <label>Mot de passe <input name="mdp" type="password" autocomplete="new-password" minlength="12" data-regles="admin" required></label>
      <label>Confirmer <input name="mdp2" type="password" autocomplete="new-password" minlength="12" data-regles="admin" required></label>
    </div>
    <p class="opt" style="margin:-8px 0 0;font-size:13px">Au moins 12 caractères, avec des lettres, des chiffres et un caractère spécial (! ? @ # - _ .).</p>
    <button class="btn gold" type="submit"><?= $etape === 'moi' ? 'Enregistrer mes identifiants' : "Créer l'accès de mon associé" ?></button>
  </form>
</div>
<?php admin_bas();
