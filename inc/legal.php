<?php
// Mise en page commune des pages légales (mentions légales, conditions de vente, confidentialité)
const PAGES_LEGALES = [
    'mentions-legales.php' => 'Mentions légales',
    'conditions-de-vente.php' => 'Conditions de vente',
    'confidentialite.php' => 'Confidentialité',
];

function legal_haut(string $titre, string $intro): void {
    $titrePage = $titre;
    $titre = $titrePage . ' — ' . BOUTIQUE;          // utilisé par header.php
    require __DIR__ . '/header.php';
    $titre = $titrePage;
    $ici = basename($_SERVER['SCRIPT_NAME']); ?>
<main class="legal">
  <div class="legal-in">
    <nav class="legal-nav" aria-label="Pages légales">
      <?php foreach (PAGES_LEGALES as $f => $l): ?><a href="<?= $f ?>"<?= $f === $ici ? ' aria-current="page"' : '' ?>><?= e($l) ?></a><?php endforeach; ?>
    </nav>
    <h1><?= e($titre) ?></h1>
    <p class="legal-maj">Dernière mise à jour : <?= e(date('d/m/Y', strtotime(LEGAL_MAJ))) ?></p>
    <p class="legal-intro"><?= $intro ?></p>
<?php }

function legal_bas(): void { ?>
  </div>
</main>
<?php require __DIR__ . '/footer.php';
}

// « MBOUROU Claude Marvine et MOUNDOUNGA MBADINGA Glen Yowan »
function responsables_texte(): string {
    $r = array_map('e', RESPONSABLES);
    return count($r) > 1 ? implode(', ', array_slice($r, 0, -1)) . ' et ' . end($r) : ($r[0] ?? '');
}
