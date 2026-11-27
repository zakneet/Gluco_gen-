<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;

$u = Auth::require('doctor');
$q = mb_substr(trim((string) input('q', '')), 0, 80);
$params = [];
$where = '1=1';
if ($q !== '') {
    $where = '(g.symbol LIKE ? OR g.full_name LIKE ? OR g.description LIKE ? OR g.associated_traits LIKE ? OR EXISTS (SELECT 1 FROM genetic_variants v WHERE v.gene_id = g.id AND (v.rsid LIKE ? OR v.label LIKE ?)))';
    $like = '%' . $q . '%';
    $params = [$like, $like, $like, $like, $like, $like];
}
$genes = Database::all("SELECT g.*, (SELECT COUNT(*) FROM reference_sequences r WHERE r.gene_id = g.id) AS has_ref FROM genes g WHERE $where ORDER BY g.symbol", $params);
$verif = ['reference_publiee' => ['Publication évaluée par les pairs', 'teal'], 'base_de_donnees' => ['Base de données de référence', 'blue'], 'espace_reserve_synthetique' => ['Espace réservé synthétique', 'amber']];

app_start($u, 'Catalogue scientifique', 'catalog', 'Gènes et références du diabète');
?>
<div class="gg-page-head">
  <div><h1>Catalogue scientifique</h1><p>Gènes associés au diabète dans la littérature, avec leurs sources vérifiables. Les associations décrites sont statistiques et ne sont pas des critères diagnostiques.</p></div>
</div>
<div class="d-flex gap-2 flex-wrap mb-3">
  <span class="gg-badge gg-badge-teal">Donnée de référence scientifique</span>
  <span class="gg-badge gg-badge-synth"><?= icon('flask-conical') ?>Donnée synthétique (séquences et positions illustratives)</span>
  <span class="gg-badge gg-badge-exp">Sortie expérimentale du modèle (jamais dans ce catalogue)</span>
</div>
<form class="gg-toolbar" method="get" role="search">
  <div class="gg-search" style="max-width:480px"><?= icon('search') ?><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Gène, rsID, mot-clé (ex. insuline, MODY)" aria-label="Rechercher dans le catalogue"></div>
  <button class="btn btn-gg-navy">Rechercher</button><?php if ($q !== ''): ?><a class="btn btn-gg-ghost" href="?">Effacer</a><?php endif; ?>
</form>
<?php if (!$genes): ?><div class="gg-card"><?= empty_state('search-x', 'Aucun résultat', 'Aucun gène ne correspond à « ' . $q . ' ».') ?></div><?php endif; ?>
<div class="row g-3">
<?php foreach ($genes as $g):
    $variants = Database::all('SELECT * FROM genetic_variants WHERE gene_id = ?', [$g['id']]);
    $refs = Database::all('SELECT * FROM scientific_references WHERE gene_id = ? ORDER BY verification, pub_year', [$g['id']]); ?>
  <div class="col-xl-6"><article class="gg-card h-100">
    <div class="d-flex justify-content-between gap-2 flex-wrap">
      <div><h2 class="mb-0"><?= e($g['symbol']) ?></h2><div class="text-muted"><?= e($g['full_name']) ?></div></div>
      <div class="text-end small"><a href="<?= e($g['source_url']) ?>" target="_blank" rel="noopener noreferrer">NCBI Gene <?= e($g['ncbi_gene_id']) ?></a><div class="text-muted">Chromosome <?= e($g['chromosome']) ?>, <?= e($g['cytoband']) ?></div></div>
    </div>
    <p class="mt-3 mb-2"><?= e($g['description']) ?></p>
    <div class="gg-disclaimer info mb-3"><?= icon('book-open-text') ?><span><?= e($g['associated_traits']) ?></span></div>
    <?php if ($variants): ?><h3>Variants documentés</h3>
      <?php foreach ($variants as $v): ?>
        <div class="gg-reco mb-2" style="flex-direction:column;gap:3px">
          <div class="d-flex gap-1 flex-wrap"><a class="gg-badge gg-badge-rose" href="https://www.ncbi.nlm.nih.gov/snp/<?= e($v['rsid']) ?>" target="_blank" rel="noopener noreferrer"><?= e($v['rsid']) ?></a><span class="gg-badge gg-badge-slate"><?= e($v['protein_change']) ?></span><span class="gg-badge gg-badge-slate"><?= e($v['ref_allele']) ?> vers <?= e($v['alt_allele']) ?></span></div>
          <span class="small"><?= e($v['annotation']) ?></span>
          <?php if ($v['synthetic_position']): ?><span class="small text-muted"><?= icon('flask-conical') ?> Position illustrative <?= (int) $v['synthetic_position'] ?> dans la référence synthétique GlucoGen (variable du modèle : <span class="gg-mono"><?= e($v['feature_key']) ?></span>).</span><?php endif; ?>
        </div>
      <?php endforeach; endif; ?>
    <h3 class="mt-3">Références</h3>
    <?php foreach ($refs as $r): ?>
      <div class="mb-2"><a href="<?= e($r['url']) ?>" target="_blank" rel="noopener noreferrer" class="fw-semibold"><?= e($r['title']) ?></a>
        <div class="small text-muted"><?= e($r['authors']) ?> <?= e($r['journal']) ?><?= $r['pub_year'] ? ', ' . (int) $r['pub_year'] : '' ?><?= $r['doi'] ? ', doi:' . e($r['doi']) : '' ?></div>
        <span class="gg-badge gg-badge-<?= $verif[$r['verification']][1] ?>"><?= $verif[$r['verification']][0] ?></span></div>
    <?php endforeach; ?>
    <div class="small text-muted mt-2"><?= $g['has_ref'] ? 'Une séquence de référence synthétique existe pour ce gène (comparaison et jumeau numérique).' : 'Aucune séquence de référence : gène présent pour information uniquement.' ?></div>
  </article></div>
<?php endforeach; ?>
</div>
<?php app_end($u);
