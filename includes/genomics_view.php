<?php
declare(strict_types=1);

/**
 * Genomic explorer component: Sequence, Reference comparison, Variants, Digital Twin, Gene details.
 * Data is loaded from api/sequence.php after the server checked access.
 */
function genomic_explorer(array $sequences, ?int $selectedId = null, string $group = 'geno'): string
{
    if (!$sequences) {
        return empty_state('dna', 'Aucune séquence', 'Aucune séquence génétique n’est associée à ce dossier.');
    }
    $selectedId = $selectedId && in_array($selectedId, array_map(fn($s) => (int) $s['id'], $sequences), true) ? $selectedId : (int) $sequences[0]['id'];
    ob_start(); ?>
<div class="gg-explorer" data-explorer="<?= e($group) ?>">
  <div class="d-flex flex-wrap gap-2 align-items-end mb-3">
    <div style="min-width:280px;flex:1;max-width:520px">
      <label class="form-label" for="<?= e($group) ?>-seq">Séquence</label>
      <select class="form-select" id="<?= e($group) ?>-seq" data-seq-select>
        <?php foreach ($sequences as $s): ?>
          <option value="<?= (int) $s['id'] ?>" <?= (int) $s['id'] === $selectedId ? 'selected' : '' ?>><?= e(($s['gene_symbol'] ?? 'Sans gène') . ', ' . $s['identifier'] . ' (' . label('seq_origin', $s['origin']) . ', ' . $s['seq_length'] . ' pb)') ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="d-flex gap-2 flex-wrap" data-seq-meta></div>
  </div>
  <div class="gg-tabs" data-gg-tabs="<?= e($group) ?>" role="tablist">
    <button data-tab="sequence" class="active" role="tab"><?= icon('text') ?>Séquence</button>
    <button data-tab="compare" role="tab"><?= icon('git-compare') ?>Comparaison</button>
    <button data-tab="variants" role="tab"><?= icon('list-filter') ?>Variants</button>
    <button data-tab="twin" role="tab"><?= icon('rotate-3d') ?>Jumeau numérique</button>
    <button data-tab="gene" role="tab"><?= icon('book-open-text') ?>Gène</button>
  </div>

  <div class="gg-tab-pane active" data-pane-group="<?= e($group) ?>" data-pane="sequence">
    <div class="row g-3">
      <div class="col-xl-8">
        <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
          <div class="input-group" style="max-width:260px"><span class="input-group-text"><?= icon('locate') ?></span><input class="form-control" type="number" min="1" placeholder="Aller à la position" data-goto aria-label="Aller à la position"></div>
          <div class="input-group" style="max-width:320px"><span class="input-group-text">Région</span><input class="form-control" type="number" min="1" placeholder="début" data-reg-start aria-label="Début de région"><input class="form-control" type="number" min="1" placeholder="fin" data-reg-end aria-label="Fin de région"><button class="btn btn-gg-ghost" data-reg-apply>Sélectionner</button></div>
          <button class="btn btn-sm btn-gg-ghost" data-copy-region title="Copier la région"><?= icon('copy') ?>Copier</button>
        </div>
        <div class="gg-seq-viewer" data-viewer aria-label="Séquence nucléotidique"><div class="d-flex justify-content-center py-5"><div class="gg-spinner dark"></div></div></div>
        <div class="gg-legend mt-2">
          <span><i style="background:var(--nt-a)"></i>A adénine</span><span><i style="background:var(--nt-t)"></i>T thymine</span><span><i style="background:var(--nt-c)"></i>C cytosine</span><span><i style="background:var(--nt-g)"></i>G guanine</span>
          <span><i style="background:#FBCFE8;box-shadow:inset 0 -2px 0 #E11D48"></i>Position d’un variant référencé</span><span><i style="background:#FDE68A;box-shadow:inset 0 -2px 0 #F59E0B"></i>Variation sans annotation</span>
        </div>
      </div>
      <div class="col-xl-4">
        <div class="gg-card tight mb-3"><h3>Métadonnées</h3><dl class="gg-kv" data-meta></dl></div>
        <div class="gg-card tight mb-3"><h3>Composition</h3><div class="gg-comp-bar mb-2" data-comp></div><div class="gg-legend" data-comp-legend></div></div>
        <div class="gg-card tight"><h3>Position sélectionnée</h3><div data-pos-detail class="small text-muted">Cliquez sur un nucléotide pour afficher ses détails.</div></div>
      </div>
    </div>
  </div>

  <div class="gg-tab-pane" data-pane-group="<?= e($group) ?>" data-pane="compare">
    <div data-compare><div class="d-flex justify-content-center py-5"><div class="gg-spinner dark"></div></div></div>
  </div>

  <div class="gg-tab-pane" data-pane-group="<?= e($group) ?>" data-pane="variants">
    <div class="gg-toolbar">
      <div class="gg-search"><?= icon('search') ?><input class="form-control" placeholder="Position, rsID, annotation…" data-var-search aria-label="Rechercher un variant"></div>
      <select class="form-select" style="max-width:240px" data-var-filter aria-label="Type de variant"><option value="">Tous les variants</option><option value="known">Position référencée (rsID)</option><option value="unknown">Sans annotation</option></select>
    </div>
    <div data-variants></div>
  </div>

  <div class="gg-tab-pane" data-pane-group="<?= e($group) ?>" data-pane="twin">
    <div class="row g-3">
      <div class="col-xl-8">
        <div class="gg-twin" data-twin>
          <div class="gg-twin-loading" data-twin-loading><div class="gg-spinner"></div>Construction de la double hélice…</div>
          <div class="gg-twin-hud">
            <button class="btn btn-sm btn-gg-light" data-twin-reset><?= icon('rotate-ccw') ?>Réinitialiser la vue</button>
            <button class="btn btn-sm btn-gg-light" data-twin-spin aria-pressed="true"><?= icon('pause') ?>Rotation</button>
          </div>
          <div class="gg-twin-tip" data-twin-tip></div>
          <div class="gg-twin-legend"><span><i style="background:#0D9488"></i>A</span><span><i style="background:#E11D48"></i>T</span><span><i style="background:#2563EB"></i>C</span><span><i style="background:#D97706"></i>G</span><span><i style="background:#F43F5E"></i>Variant référencé</span><span><i style="background:#FBBF24"></i>Variation</span></div>
          <div class="gg-twin-caption">Représentation pédagogique stylisée, reliée aux positions de la séquence. Ce n’est pas une structure moléculaire calculée.</div>
        </div>
        <div class="d-flex align-items-center gap-3 mt-2">
          <span class="small text-muted text-nowrap" data-twin-range></span>
          <input type="range" class="form-range" min="1" value="1" data-twin-slider aria-label="Faire défiler la région affichée">
        </div>
      </div>
      <div class="col-xl-4">
        <div class="gg-card tight mb-3"><h3>Région sélectionnée</h3><div data-twin-detail class="small text-muted">Cliquez sur une paire de bases ou un marqueur de variant.</div></div>
        <div class="gg-card tight mb-3"><h3>Variants de la séquence</h3><div data-twin-variants class="d-grid gap-1"></div></div>
        <div class="gg-card tight"><h3>Gène</h3><div data-twin-gene class="small"></div></div>
      </div>
    </div>
  </div>

  <div class="gg-tab-pane" data-pane-group="<?= e($group) ?>" data-pane="gene"><div data-gene></div></div>
</div>
<?php
    return (string) ob_get_clean();
}

function sequences_for(int $patientId): array
{
    return \GlucoGen\Services\Database::all(
        'SELECT s.id, s.identifier, s.label, s.origin, s.seq_length, s.gc_content, s.is_synthetic, s.created_at, s.gene_id, g.symbol AS gene_symbol,
                (SELECT COUNT(*) FROM sequence_variants v WHERE v.sequence_id = s.id) AS n_var
         FROM patient_sequences s LEFT JOIN genes g ON g.id = s.gene_id WHERE s.patient_id = ? ORDER BY g.symbol, s.created_at DESC',
        [$patientId]
    );
}

function sequence_modal(int $patientId, string $back): string
{
    $genes = \GlucoGen\Services\Database::all('SELECT g.id, g.symbol, g.full_name, (SELECT 1 FROM reference_sequences r WHERE r.gene_id = g.id) AS has_ref FROM genes g ORDER BY g.symbol');
    $geneSelect = static function (string $id, bool $required) use ($genes): string {
        $h = '<select class="form-select" name="gene_id" id="' . $id . '"' . ($required ? ' required' : '') . '>' . ($required ? '' : '<option value="">Aucun gène</option>');
        foreach ($genes as $g) {
            $h .= '<option value="' . (int) $g['id'] . '">' . e($g['symbol'] . ', ' . $g['full_name']) . ($g['has_ref'] ? '' : ' (sans référence)') . '</option>';
        }
        return $h . '</select>';
    };
    $common = csrf_field() . '<input type="hidden" name="patient_id" value="' . $patientId . '"><input type="hidden" name="back" value="' . e($back) . '">';
    ob_start(); ?>
<div class="modal fade" id="seqModal" data-hash="sequence" tabindex="-1" aria-labelledby="seqTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="seqTitle">Ajouter une séquence</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div>
    <div class="modal-body">
      <div class="gg-tabs" data-gg-tabs="seqadd">
        <button type="button" data-tab="fasta" class="active"><?= icon('file-up') ?>Import FASTA</button>
        <button type="button" data-tab="manual"><?= icon('keyboard') ?>Saisie manuelle</button>
        <button type="button" data-tab="synthetic"><?= icon('flask-conical') ?>Synthétique</button>
      </div>
      <form class="gg-tab-pane active row g-3" data-pane-group="seqadd" data-pane="fasta" method="post" enctype="multipart/form-data" action="<?= e(url('genomic/sequence_save.php')) ?>">
        <?= $common ?><input type="hidden" name="mode" value="fasta">
        <div class="col-12"><label class="form-label" for="sq-file">Fichier FASTA</label><input class="form-control" type="file" id="sq-file" name="fasta" accept=".fasta,.fa,.fna,.ffn,.txt,text/plain" required>
          <div class="form-text">Texte brut, 2 Mo maximum. La première ligne doit commencer par « > ». Alphabet IUPAC (A, C, G, T, N…).</div></div>
        <div class="col-md-6"><label class="form-label" for="sq-gene1">Gène ou région</label><?= $geneSelect('sq-gene1', false) ?></div>
        <div class="col-md-6"><label class="form-label" for="sq-label1">Libellé</label><input class="form-control" id="sq-label1" name="label" maxlength="190" placeholder="ex. Amplicon TCF7L2 exon 4"></div>
        <div class="col-12"><label class="form-label" for="sq-notes1">Note</label><input class="form-control" id="sq-notes1" name="notes" maxlength="500"></div>
        <div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" name="compare" value="1" id="cmp1" checked><label class="form-check-label" for="cmp1">Comparer à la référence et enregistrer les différences</label></div>
        <div class="col-12 text-end"><button class="btn btn-gg-primary"><?= icon('upload') ?>Importer</button></div>
      </form>
      <form class="gg-tab-pane row g-3" data-pane-group="seqadd" data-pane="manual" method="post" action="<?= e(url('genomic/sequence_save.php')) ?>">
        <?= $common ?><input type="hidden" name="mode" value="manual">
        <div class="col-12"><label class="form-label" for="sq-seq">Séquence nucléotidique</label><textarea class="form-control gg-seq-input" id="sq-seq" name="sequence" required spellcheck="false" placeholder="ATGCGATTCGATCGGTAC…"></textarea><div class="form-text" data-seq-live>Espaces, retours à la ligne et numéros de position sont ignorés.</div></div>
        <div class="col-md-6"><label class="form-label" for="sq-gene2">Gène ou région</label><?= $geneSelect('sq-gene2', false) ?></div>
        <div class="col-md-6"><label class="form-label" for="sq-label2">Libellé</label><input class="form-control" id="sq-label2" name="label" maxlength="190"></div>
        <div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" name="compare" value="1" id="cmp2" checked><label class="form-check-label" for="cmp2">Comparer à la référence et enregistrer les différences</label></div>
        <div class="col-12 text-end"><button class="btn btn-gg-primary"><?= icon('save') ?>Enregistrer</button></div>
      </form>
      <form class="gg-tab-pane row g-3" data-pane-group="seqadd" data-pane="synthetic" method="post" action="<?= e(url('genomic/sequence_save.php')) ?>">
        <?= $common ?><input type="hidden" name="mode" value="synthetic"><input type="hidden" name="compare" value="1">
        <div class="col-12"><div class="gg-disclaimer"><?= icon('flask-conical') ?><span>Génère une copie de la référence synthétique avec des substitutions aléatoires reproductibles (même graine, même résultat). Les variations produites sont simulées.</span></div></div>
        <div class="col-md-6"><label class="form-label" for="sq-gene3">Gène</label><?= $geneSelect('sq-gene3', true) ?></div>
        <div class="col-md-3"><label class="form-label" for="sq-seed">Graine</label><input class="form-control" type="number" id="sq-seed" name="seed" min="1" max="99999" value="<?= random_int(1, 99999) ?>"></div>
        <div class="col-md-3"><label class="form-label" for="sq-mut">Substitutions</label><input class="form-control" type="number" id="sq-mut" name="mutations" min="0" max="20" value="3"></div>
        <div class="col-12 text-end"><button class="btn btn-gg-primary"><?= icon('sparkles') ?>Générer</button></div>
      </form>
    </div>
  </div></div>
</div>
<script>document.addEventListener("DOMContentLoaded",()=>{const t=document.getElementById("sq-seq"),o=document.querySelector("[data-seq-live]");if(!t)return;t.addEventListener("input",()=>{const s=t.value.toUpperCase().replace(/[\s\d]/g,"");const bad=s.match(/[^ACGTUNRYKMSWBDHV]/);o.textContent=s.length+" nucléotides"+(bad?". Caractère non autorisé : "+bad[0]:"");o.style.color=bad?"#E11D48":"";});});</script>
<?php
    return (string) ob_get_clean();
}

function genomic_explorer_script(): string
{
    return '<script type="module" src="' . e(asset('js/genomics.js')) . '"></script>';
}
