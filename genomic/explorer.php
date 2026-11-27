<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';
require dirname(__DIR__) . '/includes/genomics_view.php';

use GlucoGen\Services\Access;
use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;

$u = Auth::require('patient', 'doctor');
$pid = input_int('patient');
$p = Access::requirePatient($u, $pid);
$sequences = sequences_for($pid);
$canEdit = Access::canEditClinical($u, $pid);

app_start($u, 'Explorateur génétique', $u['role'] === 'patient' ? 'genomics' : 'patients', $p['first_name'] . ' ' . $p['last_name']);
?>
<div class="gg-page-head">
  <div>
    <h1>Explorateur génétique</h1>
    <p><?= $u['role'] === 'patient' ? 'Vos séquences, leurs variations et leur représentation en 3D.' : 'Dossier de ' . e($p['first_name'] . ' ' . $p['last_name']) . ' (' . e($p['code']) . ').' ?> <?= $p['is_synthetic'] || array_filter($sequences, fn($s) => $s['is_synthetic']) ? 'Les séquences marquées « Simulé » sont synthétiques et sans valeur biologique.' : '' ?></p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <?php if ($u['role'] === 'doctor'): ?><a class="btn btn-gg-ghost" href="<?= e(url('doctor/patient.php?id=' . $pid)) ?>"><?= icon('folder-open') ?>Dossier clinique</a><?php endif; ?>
    <?php if ($canEdit): ?><button class="btn btn-gg-primary" data-bs-toggle="modal" data-bs-target="#seqModal"><?= icon('plus') ?>Ajouter une séquence</button><?php endif; ?>
  </div>
</div>
<div class="gg-card">
  <?= genomic_explorer($sequences, input_int('seq') ?: null, 'geno') ?>
</div>
<?php
if ($canEdit) echo sequence_modal($pid, 'genomic/explorer.php?patient=' . $pid);
app_end($u, [genomic_explorer_script()]);
