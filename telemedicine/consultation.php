<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\Access;
use GlucoGen\Services\AppointmentService;
use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;

$u = Auth::require('patient', 'doctor');
$a = Access::requireAppointment($u, input_int('id'));
$c = AppointmentService::context((int) $a['id']);
$isDoc = $u['role'] === 'doctor';
$open = in_array($c['status'], AppointmentService::OPEN, true);
$canJoin = $c['appt_type'] === 'en_ligne' && $c['meet_url'] && in_array($c['status'], ['confirme', 'reporte'], true);
$recos = Database::all("SELECT * FROM recommendations WHERE patient_id = ? AND origin = 'medecin' " . ($isDoc ? '' : 'AND is_shared = 1 ') . 'AND created_at >= ? ORDER BY created_at DESC LIMIT 5',
    [$c['patient_id'], date('Y-m-d H:i:s', strtotime($c['starts_at']) - 86400)]);
$follow = Database::one('SELECT a.* FROM teleconsultations t JOIN appointments a ON a.id = t.follow_up_appointment_id WHERE t.appointment_id = ?', [$c['id']]);
$back = 'telemedicine/consultation.php?id=' . $c['id'];
$steps = ['en_attente' => 1, 'confirme' => 2, 'reporte' => 2, 'termine' => 3, 'annule' => 0];
$step = $steps[$c['status']] ?? 0;

app_start($u, $c['appt_type'] === 'en_ligne' ? 'Téléconsultation' : 'Rendez-vous', $c['appt_type'] === 'en_ligne' ? 'tele' : 'appointments', 'Rendez-vous n° ' . $c['id']);
?>
<div class="gg-page-head">
  <div>
    <h1><?= e(fr_date($c['starts_at'], true)) ?></h1>
    <p><?= $isDoc ? e($c['p_first'] . ' ' . $c['p_last']) . ' <span class="gg-mono">' . e($c['p_code']) . '</span>' : 'Dr ' . e($c['d_first'] . ' ' . $c['d_last']) ?>, <?= e(mb_strtolower(label('appt_type', $c['appt_type']))) ?>, <?= (int) $c['duration_min'] ?> minutes.</p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <?php if ($isDoc): ?><a class="btn btn-gg-ghost" href="<?= e(url('doctor/patient.php?id=' . $c['patient_id'])) ?>"><?= icon('folder-open') ?>Dossier patient</a><?php endif; ?>
    <?php if ($canJoin): ?><a class="btn btn-join" href="<?= e(url('telemedicine/join.php?id=' . $c['id'])) ?>" target="_blank" rel="noopener noreferrer"><?= icon('video') ?>Rejoindre la consultation</a><?php endif; ?>
  </div>
</div>

<div class="gg-card tight mb-3">
  <div class="gg-step">
    <?php if ($c['status'] === 'annule'): ?><span class="now" style="background:var(--gg-rose)"><?= icon('x') ?>Annulé</span>
    <?php else: foreach (['Demande', 'Confirmation' . ($c['status'] === 'reporte' ? ' (créneau déplacé)' : ''), 'Consultation terminée'] as $i => $lbl):
        $cls = $step > $i + 1 ? 'done' : ($step === $i + 1 ? 'now' : ''); ?>
      <span class="<?= $cls ?>"><?= icon($step > $i + 1 ? 'check' : 'circle') ?><?= e($lbl) ?></span>
    <?php endforeach; endif; ?>
    <span class="ms-auto"><?= status_badge('appt_status', $c['status']) ?></span>
  </div>
</div>

<div class="row g-3">
  <div class="col-xl-7">
    <div class="gg-card mb-3">
      <h2>Informations</h2>
      <dl class="gg-kv">
        <dt>Patient</dt><dd><?= e($c['p_first'] . ' ' . $c['p_last']) ?></dd>
        <dt>Médecin</dt><dd>Dr <?= e($c['d_first'] . ' ' . $c['d_last']) ?></dd>
        <dt>Date</dt><dd><?= e(fr_date($c['starts_at'])) ?></dd>
        <dt>Heure</dt><dd><?= e(date('H:i', strtotime($c['starts_at']))) ?></dd>
        <dt>Type</dt><dd><?= e(label('appt_type', $c['appt_type'])) ?><?= $c['is_follow_up'] ? ' <span class="gg-badge gg-badge-blue">Suivi</span>' : '' ?></dd>
        <dt>Motif</dt><dd><?= e($c['reason']) ?></dd>
        <?php if ($c['appt_type'] === 'en_ligne'): ?>
          <dt>Lien Meet</dt><dd><?= $c['meet_url'] ? ($isDoc || $canJoin ? '<span class="gg-mono">' . e($c['meet_url']) . '</span>' : 'Disponible après confirmation') : '<span class="text-muted">Pas encore ajouté par le médecin</span>' ?></dd>
        <?php endif; ?>
        <?php if ($c['reschedule_request']): ?><dt>Demande de report</dt><dd><?= e($c['reschedule_request']) ?></dd><?php endif; ?>
        <?php if ($isDoc && $c['notes']): ?><dt>Notes</dt><dd style="white-space:pre-line"><?= e($c['notes']) ?></dd><?php endif; ?>
      </dl>
    </div>

    <?php if ($c['summary'] || $c['status'] === 'termine'):
        $sum = $c['summary'] ?: Database::value("SELECT content FROM medical_records WHERE patient_id = ? AND record_type = 'consultation' AND title LIKE ? ORDER BY id DESC LIMIT 1", [$c['patient_id'], '%' . fr_short_date($c['starts_at']) . '%']); ?>
    <div class="gg-card mb-3">
      <h2>Compte rendu de consultation</h2>
      <div style="white-space:pre-line"><?= e($sum ?: 'Aucun compte rendu rédigé.') ?></div>
    </div>
    <?php endif; ?>

    <div class="gg-card">
      <div class="gg-card-head"><h2>Recommandations liées</h2><?php if ($isDoc): ?><a class="btn btn-sm btn-gg-ghost" href="<?= e(url('doctor/patient.php?id=' . $c['patient_id'] . '#recommandations')) ?>"><?= icon('plus') ?>Ajouter</a><?php endif; ?></div>
      <?php if (!$recos): echo empty_state('clipboard-check', 'Aucune recommandation', $isDoc ? 'Ajoutez une recommandation depuis le dossier du patient.' : 'Votre médecin pourra partager des recommandations après la consultation.');
      else: foreach ($recos as $r): ?><div class="gg-reco"><div class="flex-grow-1"><?= e($r['content']) ?></div><?= status_badge('reco_status', $r['status']) ?></div><?php endforeach; endif; ?>
    </div>
  </div>

  <div class="col-xl-5">
    <?php if ($isDoc): ?>
      <?php if (in_array($c['status'], ['en_attente', 'reporte'], true)): ?>
      <div class="gg-card mb-3">
        <h3>Confirmer le rendez-vous</h3>
        <form method="post" action="<?= e(url('appointments/action.php')) ?>" class="row g-2">
          <?= csrf_field() ?><input type="hidden" name="action" value="confirm"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
          <?php if ($c['appt_type'] === 'en_ligne'): ?>
            <div class="col-12"><label class="form-label" for="cf-meet">Lien Google Meet</label><input class="form-control" id="cf-meet" name="meet_url" type="url" placeholder="https://meet.google.com/abc-defg-hij" value="<?= e($c['meet_url']) ?>"><div class="form-text">Créez la réunion dans Google Meet puis collez son lien. GlucoGen ne génère pas de lien automatiquement.</div></div>
          <?php endif; ?>
          <div class="col-12"><button class="btn btn-gg-primary w-100"><?= icon('check') ?>Confirmer et notifier le patient</button></div>
        </form>
      </div>
      <?php endif; ?>

      <?php if ($open): ?>
      <div class="gg-card mb-3">
        <h3>Consultation en ligne</h3>
        <form method="post" action="<?= e(url('appointments/action.php')) ?>" class="d-flex gap-2 mb-3">
          <?= csrf_field() ?><input type="hidden" name="action" value="set_type"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
          <select class="form-select" name="appt_type" aria-label="Type de consultation"><option value="presentiel" <?= $c['appt_type'] === 'presentiel' ? 'selected' : '' ?>>Présentiel</option><option value="en_ligne" <?= $c['appt_type'] === 'en_ligne' ? 'selected' : '' ?>>En ligne</option></select>
          <button class="btn btn-gg-ghost">Changer</button>
        </form>
        <?php if ($c['appt_type'] === 'en_ligne'): ?>
        <form method="post" action="<?= e(url('appointments/action.php')) ?>" class="row g-2">
          <?= csrf_field() ?><input type="hidden" name="action" value="set_meet"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
          <div class="col-12"><label class="form-label" for="meet">Lien Google Meet</label><input class="form-control" id="meet" name="meet_url" type="url" placeholder="https://meet.google.com/abc-defg-hij" value="<?= e($c['meet_url']) ?>" required></div>
          <div class="col-12"><button class="btn btn-gg-blue w-100"><?= icon('link') ?><?= $c['meet_url'] ? 'Mettre à jour et partager le lien' : 'Enregistrer et partager le lien' ?></button></div>
          <div class="col-12 form-text">Intégration Google Calendar : <?= config('calendar.google_enabled') ? 'activée' : 'non configurée (saisie manuelle du lien)' ?>.</div>
        </form>
        <?php endif; ?>
      </div>

      <div class="gg-card mb-3">
        <h3>Déplacer ou annuler</h3>
        <form method="post" action="<?= e(url('appointments/action.php')) ?>" class="row g-2 mb-3">
          <?= csrf_field() ?><input type="hidden" name="action" value="reschedule"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
          <div class="col-5"><input class="form-control" type="date" name="date" min="<?= date('Y-m-d') ?>" required aria-label="Nouvelle date"></div>
          <div class="col-3"><input class="form-control" type="time" name="time" step="900" min="07:00" max="20:00" required aria-label="Nouvelle heure"></div>
          <div class="col-4"><select class="form-select" name="duration" aria-label="Durée"><?php foreach ([15, 20, 30, 45, 60] as $d): ?><option value="<?= $d ?>" <?= $d === (int) $c['duration_min'] ? 'selected' : '' ?>><?= $d ?> min</option><?php endforeach; ?></select></div>
          <div class="col-12"><button class="btn btn-gg-ghost w-100"><?= icon('calendar-clock') ?>Déplacer le rendez-vous</button></div>
        </form>
        <form method="post" action="<?= e(url('appointments/action.php')) ?>" class="row g-2" data-confirm="Annuler ce rendez-vous ? Le patient sera notifié.">
          <?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
          <div class="col-12"><input class="form-control" name="cancel_reason" maxlength="300" placeholder="Motif communiqué au patient (facultatif)" aria-label="Motif d’annulation"></div>
          <div class="col-12"><button class="btn btn-gg-danger w-100"><?= icon('x') ?>Annuler le rendez-vous</button></div>
        </form>
      </div>
      <?php endif; ?>

      <?php if (in_array($c['status'], ['confirme', 'reporte'], true)): ?>
      <div class="gg-card mb-3">
        <h3>Clôturer la consultation</h3>
        <form method="post" action="<?= e(url('appointments/action.php')) ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="complete"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
          <label class="form-label" for="summary">Compte rendu</label>
          <textarea class="form-control mb-2" id="summary" name="summary" rows="5" required placeholder="Motif, éléments discutés, conduite à tenir…"></textarea>
          <button class="btn btn-gg-navy w-100"><?= icon('check-check') ?>Marquer comme terminée</button>
        </form>
      </div>
      <?php endif; ?>

      <div class="gg-card mb-3">
        <h3>Notes internes</h3>
        <form method="post" action="<?= e(url('appointments/action.php')) ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="notes"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
          <textarea class="form-control mb-2" name="notes" rows="3" aria-label="Notes internes"><?= e($c['notes']) ?></textarea>
          <button class="btn btn-gg-ghost w-100"><?= icon('save') ?>Enregistrer les notes</button>
        </form>
      </div>

      <div class="gg-card">
        <h3>Rendez-vous de suivi</h3>
        <?php if ($follow): ?>
          <p class="mb-2">Suivi planifié le <strong><?= e(fr_date($follow['starts_at'], true)) ?></strong>.</p>
          <a class="btn btn-sm btn-gg-ghost" href="<?= e(url('telemedicine/consultation.php?id=' . $follow['id'])) ?>">Ouvrir</a>
        <?php else: ?>
        <form method="post" action="<?= e(url('appointments/action.php')) ?>" class="row g-2">
          <?= csrf_field() ?><input type="hidden" name="action" value="follow_up"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
          <div class="col-6"><input class="form-control" type="date" name="date" min="<?= date('Y-m-d') ?>" required aria-label="Date du suivi"></div>
          <div class="col-6"><input class="form-control" type="time" name="time" step="900" min="07:00" max="20:00" value="10:00" required aria-label="Heure du suivi"></div>
          <div class="col-6"><select class="form-select" name="appt_type" aria-label="Type"><option value="presentiel">Présentiel</option><option value="en_ligne">En ligne</option></select></div>
          <div class="col-6"><select class="form-select" name="duration" aria-label="Durée"><option value="20">20 min</option><option value="30" selected>30 min</option><option value="45">45 min</option></select></div>
          <div class="col-12"><button class="btn btn-gg-ghost w-100"><?= icon('calendar-plus') ?>Planifier le suivi</button></div>
        </form>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <div class="gg-card gg-panel-dark mb-3">
        <h3>Votre consultation</h3>
        <?php if ($canJoin): ?>
          <p>Le lien est prêt. Vérifiez votre connexion Internet et connectez-vous quelques minutes avant l’heure prévue.</p>
          <a class="btn btn-join w-100" href="<?= e(url('telemedicine/join.php?id=' . $c['id'])) ?>" target="_blank" rel="noopener noreferrer"><?= icon('video') ?>Rejoindre la consultation</a>
        <?php elseif ($c['appt_type'] === 'en_ligne' && $open): ?>
          <p class="mb-0">Le lien Google Meet apparaîtra ici dès que votre médecin aura confirmé le rendez-vous et ajouté le lien.</p>
        <?php else: ?>
          <p class="mb-0"><?= $c['status'] === 'termine' ? 'Cette consultation est terminée.' : ($c['status'] === 'annule' ? 'Ce rendez-vous a été annulé.' : 'Présentez-vous au cabinet quelques minutes avant l’heure prévue.') ?></p>
        <?php endif; ?>
      </div>
      <?php if ($open && strtotime($c['starts_at']) > time()): ?>
      <div class="gg-card">
        <h3>Modifier</h3>
        <form method="post" action="<?= e(url('patient/appointments.php')) ?>" class="mb-2" data-confirm="Annuler ce rendez-vous ? Votre médecin sera prévenu.">
          <?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
          <button class="btn btn-gg-danger w-100"><?= icon('x') ?>Annuler le rendez-vous</button>
        </form>
        <form method="post" action="<?= e(url('patient/appointments.php')) ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="reschedule"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
          <textarea class="form-control mb-2" name="message" required maxlength="500" placeholder="Vos disponibilités pour un report" aria-label="Disponibilités"></textarea>
          <button class="btn btn-gg-ghost w-100"><?= icon('calendar-clock') ?>Demander un report</button>
        </form>
      </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
<?php app_end($u);
