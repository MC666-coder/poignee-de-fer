<?php
require __DIR__ . '/_base.php';
$moi = exiger_admin();

$clients = db()->query("SELECT c.*, (SELECT COUNT(*) FROM commandes o WHERE o.client_id = c.id AND o.etat <> 'attente') AS nb FROM clients c ORDER BY c.id DESC")->fetchAll();

if (($_GET['export'] ?? '') === 'clients') {
    journaliser($moi['identifiant'], 'equipe', 'export', null, 'a exporté la liste des clients (' . count($clients) . ' clients)');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="clients-poignee-de-fer-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['N°', 'Nom', 'Téléphone', 'E-mail', 'Quartier', 'Ville', 'Inscrit le', 'Commandes'], ';');
    // Protection contre les formules piégées dans Excel (un nom qui commence par = + - @)
    $sur = fn($x) => preg_match('/^[=+\-@\t\r]/', (string)$x) ? "'" . $x : $x;
    foreach ($clients as $c) fputcsv($out, array_map($sur, [$c['id'], $c['nom'], '+' . $c['telephone'], $c['email'], $c['quartier'], $c['ville'], $c['cree_le'], $c['nb']]), ';');
    exit;
}

$journal = db()->query('SELECT * FROM journal_admin ORDER BY id DESC LIMIT 12')->fetchAll();

admin_haut('Tableau de bord', 'bord');
?>
<div class="head">
  <div>
    <h1 class="t">Tableau de bord</h1>
    <p class="lead" style="margin:0"><span class="live" id="live"><i></i> En direct</span> Les changements de votre associé apparaissent ici tout seuls.</p>
  </div>
</div>

<div class="kpis" id="kpis">
  <div class="kpi k-recue"><small>Reçues</small><b data-k="recue">–</b><span>à encaisser</span></div>
  <div class="kpi k-pay"><small>À préparer</small><b data-k="a_preparer">–</b><span>payées ou en traitement</span></div>
  <div class="kpi k-exp"><small>En cours d'expédition</small><b data-k="expedition">–</b><span>en route</span></div>
  <div class="kpi k-ok"><small>Terminées ce mois</small><b data-k="terminee_mois">–</b><span>livrées</span></div>
  <div class="kpi"><small>Encaissé ce mois</small><b data-k="ca_mois">–</b><span>FCFA, passées en « Payée »</span></div>
</div>

<div class="panel valider">
  <div>
    <h2>Une commande est arrivée sur WhatsApp ?</h2>
    <p>Tapez le n° de commande écrit dans le message du client, puis validez : elle passe dans « Commandes reçues ». Elle sera encaissée en la passant en « Payée ».</p>
  </div>
  <form id="f-valider" class="vform" autocomplete="off">
    <input name="numero" id="i-numero" placeholder="CMD-1042" aria-label="Numéro de commande" required>
    <button class="btn gold" type="submit">Valider</button>
  </form>
  <div class="vmsg" id="vmsg" role="status"></div>
  <details class="attente" id="attente">
    <summary>Le client n'a pas donné de numéro ? Voir les demandes récentes (<span data-k="attente">0</span>)</summary>
    <div class="alist" id="alist"></div>
  </details>
</div>

<div class="tabs-m" role="tablist" id="tabs">
  <button role="tab" data-col="recue" aria-selected="true">Reçues <em data-n="recue">0</em></button>
  <button role="tab" data-col="payee" aria-selected="false">Payées <em data-n="payee">0</em></button>
  <button role="tab" data-col="traitement" aria-selected="false">Traitement <em data-n="traitement">0</em></button>
  <button role="tab" data-col="expedition" aria-selected="false">Expédition <em data-n="expedition">0</em></button>
  <button role="tab" data-col="terminee" aria-selected="false">Terminées <em data-n="terminee">0</em></button>
</div>
<div class="board" id="board">
  <section class="col on" data-col="recue"><div class="ch"><span class="dotc"></span>Commandes reçues <em data-n="recue">0</em></div><div class="cards"></div></section>
  <section class="col" data-col="payee"><div class="ch"><span class="dotc"></span>Payées <em data-n="payee">0</em></div><div class="cards"></div></section>
  <section class="col" data-col="traitement"><div class="ch"><span class="dotc"></span>En cours de traitement <em data-n="traitement">0</em></div><div class="cards"></div></section>
  <section class="col" data-col="expedition"><div class="ch"><span class="dotc"></span>En cours d'expédition <em data-n="expedition">0</em></div><div class="cards"></div></section>
  <section class="col" data-col="terminee"><div class="ch"><span class="dotc"></span>Terminées <em data-n="terminee">0</em></div><div class="cards"></div></section>
</div>
<details class="panel annulees">
  <summary><h2 style="display:inline">Commandes annulées (<span data-n="annulee">0</span>)</h2></summary>
  <div class="cards" id="annulees"></div>
</details>

<div class="panel">
  <div class="head" style="margin-bottom:10px"><h2 style="margin:0">Clients (<?= count($clients) ?>)</h2><a class="sbtn" href="index.php?export=clients">Exporter (Excel)</a></div>
  <div class="scroll">
    <table class="stack"><thead><tr><th>N°</th><th>Nom</th><th>WhatsApp</th><th>Quartier</th><th>E-mail</th><th>Inscrit le</th><th>Commandes</th></tr></thead><tbody>
    <?php foreach ($clients as $c): ?>
      <tr>
        <td><?= (int)$c['id'] ?></td>
        <td><?= e($c['nom']) ?></td>
        <td><a href="https://wa.me/<?= e($c['telephone']) ?>" target="_blank" rel="noopener" style="color:var(--gold2)"><?= e(tel_lisible($c['telephone'])) ?></a></td>
        <td><?= e($c['quartier'] ?: '—') ?></td>
        <td><?= $c['email'] ? '<a href="mailto:' . e($c['email']) . '" style="color:var(--gold2)">' . e($c['email']) . '</a>' : '—' ?></td>
        <td><?= e(date('d/m/Y', strtotime($c['cree_le']))) ?></td>
        <td class="num"><?= (int)$c['nb'] ?></td>
      </tr>
    <?php endforeach; if (!$clients): ?><tr><td colspan="7" style="color:var(--soft)">Aucun client inscrit pour l'instant.</td></tr><?php endif; ?>
    </tbody></table>
  </div>
</div>

<details class="panel">
  <summary><h2 style="display:inline">Sécurité : dernières connexions à l'admin</h2></summary>
  <p style="color:var(--soft);margin:10px 0 12px;font-size:14px">Si vous voyez des échecs que vous ne reconnaissez pas, changez votre mot de passe.</p>
  <div class="scroll">
    <table class="stack"><thead><tr><th>Date</th><th>Identifiant</th><th>Adresse IP</th><th>Résultat</th></tr></thead><tbody>
    <?php foreach ($journal as $j): ?>
      <tr><td><?= e(date('d/m/Y H:i', strtotime($j['cree_le']))) ?></td><td><?= e($j['identifiant']) ?></td><td><?= e($j['ip']) ?></td>
      <td style="color:<?= $j['reussi'] ? 'var(--ok)' : 'var(--err)' ?>"><?= $j['reussi'] ? 'Connexion réussie' : 'Échec' ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
  </div>
</details>

<div class="toasts" id="toasts" aria-live="polite"></div>
<script type="application/json" id="init"><?= json_encode(['tableau' => donnees_tableau(), 'moi' => $moi['identifiant'], 'etats' => ETATS, 'indicatifs' => INDICATIFS], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="<?= asset('assets/js/app.js', '../') ?>"></script>
<script src="<?= asset('admin/admin.js', '../') ?>"></script>
<?php admin_bas();
