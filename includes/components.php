<?php
declare(strict_types=1);

use GlucoGen\Services\Database;

/** Reusable data loaders and view fragments shared by patient and doctor screens. */

function measurements_for(int $patientId, int $limit = 200): array
{
    return Database::all(
        'SELECT m.*, u.first_name AS rev_first, u.last_name AS rev_last FROM medical_measurements m
         LEFT JOIN users u ON u.id = m.reviewed_by WHERE m.patient_id = ? ORDER BY m.measured_at DESC LIMIT ' . (int) $limit,
        [$patientId]
    );
}

function latest_measure(int $patientId, string $col): ?array
{
    if (!in_array($col, ['glucose_mgdl', 'hba1c', 'bmi', 'weight_kg', 'systolic'], true)) return null;
    return Database::one("SELECT $col AS v, measured_at, review_status, source, diastolic FROM medical_measurements WHERE patient_id = ? AND $col IS NOT NULL ORDER BY measured_at DESC LIMIT 1", [$patientId]);
}

function chart_series(array $rows): array
{
    $rows = array_reverse($rows);
    $out = ['labels' => [], 'glucose' => [], 'hba1c' => [], 'bmi' => [], 'systolic' => [], 'diastolic' => []];
    foreach ($rows as $r) {
        $out['labels'][] = date('d/m/y', strtotime($r['measured_at']));
        $out['glucose'][] = $r['glucose_mgdl'] !== null ? (float) $r['glucose_mgdl'] : null;
        $out['hba1c'][] = $r['hba1c'] !== null ? (float) $r['hba1c'] : null;
        $out['bmi'][] = $r['bmi'] !== null ? (float) $r['bmi'] : null;
        $out['systolic'][] = $r['systolic'] !== null ? (int) $r['systolic'] : null;
        $out['diastolic'][] = $r['diastolic'] !== null ? (int) $r['diastolic'] : null;
    }
    return $out;
}

/** Validates the measurement form. Returns [data, errors]. */
function validate_measurement(array $in): array
{
    $errors = [];
    $ranges = ['glucose_mgdl' => [20, 600, 'Glycémie'], 'hba1c' => [3, 20, 'HbA1c'], 'weight_kg' => [2, 350, 'Poids'], 'height_cm' => [40, 250, 'Taille'],
        'systolic' => [60, 260, 'Pression systolique'], 'diastolic' => [30, 160, 'Pression diastolique']];
    $data = [];
    foreach ($ranges as $k => [$min, $max, $lbl]) {
        $v = input_float($k);
        if ($v !== null && ($v < $min || $v > $max)) {
            $errors[$k] = "$lbl hors plage plausible ($min à $max).";
        }
        $data[$k] = $v;
    }
    if (array_filter($data, fn($x) => $x !== null) === []) {
        $errors['glucose_mgdl'] = 'Renseignez au moins une valeur.';
    }
    if (($data['systolic'] === null) !== ($data['diastolic'] === null)) {
        $errors['systolic'] = 'Indiquez les deux valeurs de tension artérielle.';
    }
    $when = DateTime::createFromFormat('Y-m-d\TH:i', (string) ($in['measured_at'] ?? ''));
    if (!$when) {
        $errors['measured_at'] = 'Date et heure invalides.';
    } elseif ($when > new DateTime('+5 minutes')) {
        $errors['measured_at'] = 'La date de mesure ne peut pas être dans le futur.';
    }
    $data['measured_at'] = $when ? $when->format('Y-m-d H:i:00') : null;
    $data['bmi'] = ($data['weight_kg'] && $data['height_cm']) ? round($data['weight_kg'] / (($data['height_cm'] / 100) ** 2), 1) : null;
    $data['notes'] = mb_substr((string) ($in['notes'] ?? ''), 0, 500) ?: null;
    return [$data, $errors];
}

function measurement_form(string $action, ?int $patientId = null, array $errors = []): string
{
    ob_start(); ?>
<form method="post" action="<?= e($action) ?>" id="ajout" class="row g-3" novalidate>
  <?= csrf_field() ?><input type="hidden" name="action" value="add_measure">
  <?php if ($patientId): ?><input type="hidden" name="patient_id" value="<?= $patientId ?>"><?php endif; ?>
  <div class="col-md-4"><label class="form-label" for="measured_at">Date et heure</label><input class="form-control" type="datetime-local" id="measured_at" name="measured_at" value="<?= date('Y-m-d\TH:i') ?>" max="<?= date('Y-m-d\TH:i') ?>" required></div>
  <div class="col-md-4"><label class="form-label" for="glucose_mgdl">Glycémie (mg/dL)</label><input class="form-control<?= isset($errors['glucose_mgdl']) ? ' is-invalid' : '' ?>" inputmode="decimal" id="glucose_mgdl" name="glucose_mgdl" placeholder="ex. 105"></div>
  <div class="col-md-4"><label class="form-label" for="hba1c">HbA1c (%)</label><input class="form-control" inputmode="decimal" id="hba1c" name="hba1c" placeholder="ex. 6,1"></div>
  <div class="col-md-3"><label class="form-label" for="weight_kg">Poids (kg)</label><input class="form-control" inputmode="decimal" id="weight_kg" name="weight_kg"></div>
  <div class="col-md-3"><label class="form-label" for="height_cm">Taille (cm)</label><input class="form-control" inputmode="decimal" id="height_cm" name="height_cm"></div>
  <div class="col-md-3"><label class="form-label" for="systolic">Tension systolique</label><input class="form-control" inputmode="numeric" id="systolic" name="systolic" placeholder="mmHg"></div>
  <div class="col-md-3"><label class="form-label" for="diastolic">Tension diastolique</label><input class="form-control" inputmode="numeric" id="diastolic" name="diastolic" placeholder="mmHg"></div>
  <div class="col-12"><label class="form-label" for="notes">Note (facultatif)</label><input class="form-control" id="notes" name="notes" maxlength="500" placeholder="Contexte : à jeun, après repas, appareil utilisé…"></div>
  <div class="col-12 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <span class="form-text">L’IMC est calculé automatiquement à partir du poids et de la taille.</span>
    <button class="btn btn-gg-primary" type="submit"><?= icon('save') ?>Enregistrer la mesure</button>
  </div>
</form>
<?php
    return (string) ob_get_clean();
}

function measurements_table(array $rows, bool $canReview, string $action = ''): string
{
    if (!$rows) return empty_state('activity', 'Aucune mesure enregistrée', 'Les mesures ajoutées apparaîtront ici avec leur statut de vérification.');
    ob_start(); ?>
<div class="gg-table-wrap"><table class="gg-table" id="measTable">
  <thead><tr><th>Date</th><th>Glycémie</th><th>HbA1c</th><th>IMC</th><th>Tension</th><th>Source</th><th>Vérification</th><?= $canReview ? '<th class="text-end">Revue</th>' : '' ?></tr></thead>
  <tbody>
  <?php foreach ($rows as $m): ?>
    <tr data-source="<?= e($m['source']) ?>">
      <td><strong><?= e(fr_short_date($m['measured_at'], true)) ?></strong><?php if ($m['notes']): ?><small class="d-block text-muted"><?= e(mb_strimwidth($m['notes'], 0, 60, '…')) ?></small><?php endif; ?></td>
      <td><?= $m['glucose_mgdl'] !== null ? num($m['glucose_mgdl'], 0) . ' <small class="text-muted">mg/dL</small>' : '<span class="text-muted">n.d.</span>' ?></td>
      <td><?= $m['hba1c'] !== null ? num($m['hba1c']) . ' %' : '<span class="text-muted">n.d.</span>' ?></td>
      <td><?= $m['bmi'] !== null ? num($m['bmi']) : '<span class="text-muted">n.d.</span>' ?></td>
      <td><?= $m['systolic'] ? (int) $m['systolic'] . '/' . (int) $m['diastolic'] : '<span class="text-muted">n.d.</span>' ?></td>
      <td><?= $m['source'] === 'synthetique' ? synthetic_badge(true) : '<span class="gg-badge gg-badge-slate">' . e(label('meas_source', $m['source'])) . '</span>' ?></td>
      <td><?= $m['source'] === 'synthetique' ? '<span class="gg-badge gg-badge-slate">Jeu synthétique</span>' : status_badge('review', $m['review_status']) ?><?php if ($m['review_note']): ?><small class="d-block text-muted"><?= e($m['review_note']) ?></small><?php endif; ?></td>
      <?php if ($canReview): ?>
      <td class="text-end">
        <?php if ($m['review_status'] !== 'verifie'): ?>
        <form method="post" action="<?= e($action) ?>" class="d-inline-flex gap-1">
          <?= csrf_field() ?><input type="hidden" name="action" value="review_measure"><input type="hidden" name="measure_id" value="<?= (int) $m['id'] ?>">
          <button class="btn btn-sm btn-gg-ghost" name="decision" value="verifie" title="Marquer comme vérifiée"><?= icon('check') ?>Valider</button>
          <button class="btn btn-sm btn-gg-danger" name="decision" value="a_controler" title="Marquer à contrôler"><?= icon('flag') ?></button>
        </form>
        <?php else: ?><span class="text-muted small"><?= $m['rev_first'] ? 'Dr ' . e($m['rev_last']) : 'Import' ?></span><?php endif; ?>
      </td>
      <?php endif; ?>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table><div class="gg-empty gg-filter-empty" style="display:none"><p>Aucune mesure ne correspond au filtre.</p></div></div>
<?php
    return (string) ob_get_clean();
}

/** Chart.js script for the measurement trends. */
function measurement_chart_script(string $canvasId, array $series, string $mode = 'glucose'): string
{
    $json = json_encode($series);
    return "<script>document.addEventListener('DOMContentLoaded',()=>{const el=document.getElementById('$canvasId');if(!el||!window.Chart)return;const s=$json;
const ctx=el.getContext('2d');const g=ctx.createLinearGradient(0,0,0,300);g.addColorStop(0,'rgba(13,148,136,.28)');g.addColorStop(1,'rgba(13,148,136,0)');
const sets={glucose:[{label:'Glycémie (mg/dL)',data:s.glucose,borderColor:'#0D9488',backgroundColor:g,fill:true,tension:.35,spanGaps:true,pointRadius:3,yAxisID:'y'},{label:'HbA1c (%)',data:s.hba1c,borderColor:'#2563EB',backgroundColor:'#2563EB',tension:.35,spanGaps:true,pointRadius:4,pointStyle:'rectRounded',yAxisID:'y1'}],
bp:[{label:'Systolique',data:s.systolic,borderColor:'#E11D48',tension:.3,spanGaps:true,yAxisID:'y'},{label:'Diastolique',data:s.diastolic,borderColor:'#D97706',tension:.3,spanGaps:true,yAxisID:'y'},{label:'IMC',data:s.bmi,borderColor:'#0B1F33',borderDash:[5,4],tension:.3,spanGaps:true,yAxisID:'y1'}]};
const chart=new Chart(el,{type:'line',data:{labels:s.labels,datasets:sets['$mode']},options:{maintainAspectRatio:false,interaction:{mode:'index',intersect:false},
scales:{y:{grid:{color:'#EEF2F6'}},y1:{position:'right',grid:{display:false}},x:{grid:{display:false}}},plugins:{legend:{position:'bottom'}}}});
document.querySelectorAll('[data-chart-mode=\"$canvasId\"]').forEach(b=>b.addEventListener('click',()=>{document.querySelectorAll('[data-chart-mode=\"$canvasId\"]').forEach(x=>x.classList.toggle('active',x===b));chart.data.datasets=sets[b.dataset.mode];chart.update();}));});</script>";
}

function appointment_row(array $a, string $role): string
{
    $ts = strtotime($a['starts_at']);
    $who = $role === 'doctor' ? e($a['p_first'] . ' ' . $a['p_last']) : 'Dr ' . e($a['d_first'] . ' ' . $a['d_last']);
    $months = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    $join = ($a['appt_type'] === 'en_ligne' && !empty($a['meet_url']) && in_array($a['status'], ['confirme', 'reporte'], true))
        ? '<a class="btn btn-sm btn-join" href="' . e(url('telemedicine/join.php?id=' . $a['id'])) . '" target="_blank" rel="noopener noreferrer">' . icon('video') . 'Rejoindre</a>' : '';
    return '<li><div class="gg-date-tile"><b>' . date('j', $ts) . '</b><span>' . $months[(int) date('n', $ts) - 1] . '</span></div>'
        . '<div class="flex-grow-1"><div class="t">' . $who . '</div><div class="d">' . date('H:i', $ts) . ', ' . e(label('appt_type', $a['appt_type'])) . '. ' . e(mb_strimwidth($a['reason'], 0, 60, '…')) . '</div></div>'
        . '<div class="d-flex flex-column align-items-end gap-1">' . status_badge('appt_status', $a['status']) . $join . '</div></li>';
}

function appointments_query(string $where, array $params, string $order = 'a.starts_at ASC', int $limit = 100): array
{
    return Database::all(
        "SELECT a.*, p.first_name AS p_first, p.last_name AS p_last, p.code AS p_code, du.first_name AS d_first, du.last_name AS d_last,
                t.meet_url, t.summary, t.completed_at
         FROM appointments a JOIN patients p ON p.id = a.patient_id JOIN doctors d ON d.id = a.doctor_id JOIN users du ON du.id = d.user_id
         LEFT JOIN teleconsultations t ON t.appointment_id = a.id WHERE $where ORDER BY $order LIMIT " . (int) $limit,
        $params
    );
}

function month_calendar(array $appts, string $month, string $role): string
{
    $first = new DateTime($month . '-01');
    $start = (clone $first)->modify('monday this week');
    if ($start > $first) $start->modify('-7 days');
    $byDay = [];
    foreach ($appts as $a) {
        $byDay[substr($a['starts_at'], 0, 10)][] = $a;
    }
    $html = '<div class="gg-cal" role="grid">';
    foreach (['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'] as $d) $html .= '<div class="gg-cal-h">' . $d . '</div>';
    $cur = clone $start;
    for ($i = 0; $i < 42; $i++) {
        $key = $cur->format('Y-m-d');
        $cls = 'gg-cal-d' . ($cur->format('m') !== $first->format('m') ? ' out' : '') . ($key === date('Y-m-d') ? ' today' : '');
        $html .= '<div class="' . $cls . '"><span class="n">' . $cur->format('j') . '</span>';
        foreach ($byDay[$key] ?? [] as $a) {
            $who = $role === 'doctor' ? $a['p_first'] . ' ' . mb_substr($a['p_last'], 0, 1) . '.' : 'Dr ' . $a['d_last'];
            $html .= '<a class="gg-cal-ev ' . e($a['appt_type']) . ' st-' . e($a['status']) . '" href="' . e(url('telemedicine/consultation.php?id=' . $a['id'])) . '" title="' . e(label('appt_status', $a['status']) . ', ' . $who) . '">'
                . date('H:i', strtotime($a['starts_at'])) . ' ' . e($who) . '</a>';
        }
        $html .= '</div>';
        $cur->modify('+1 day');
        if ($i >= 34 && $cur->format('m') !== $first->format('m') && $cur->format('N') === '1') break;
    }
    return $html . '</div>';
}
