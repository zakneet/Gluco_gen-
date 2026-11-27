<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/app.php';

use GlucoGen\Services\AppointmentService;
use GlucoGen\Services\Auth;
use GlucoGen\Services\Database;
use GlucoGen\Services\EmailTemplates;
use GlucoGen\Services\Mailer;

$u = Auth::require('admin');
if (is_post()) {
    verify_csrf();
    if (input('action') === 'test') {
        [$subject, $html] = EmailTemplates::render('test', ['body' => 'Message de test de la configuration SMTP de GlucoGen.']);
        [$ok, $status] = Mailer::send($u['id'], $u['email'], 'Test SMTP GlucoGen', $html, 'test');
        log_activity('email_test', 'user', $u['id'], ['statut' => $status]);
        flash($ok ? 'success' : ($status === 'smtp_non_configure' ? 'warning' : 'error'),
            $ok ? 'E-mail de test envoyé à ' . $u['email'] . '.' : ($status === 'smtp_non_configure' ? 'SMTP non configuré : créez config/local.php à partir de config/local.example.php.' : 'Échec de l’envoi. Consultez le journal des e-mails.'));
    } elseif (input('action') === 'reminders') {
        $r = AppointmentService::processReminders();
        log_activity('rappels_traites', null, null, $r);
        flash('success', $r['processed'] . ' rappel(s) envoyé(s) pour les rendez-vous des prochaines 24 heures.');
    } elseif (input('action') === 'preview') {
        $tpl = (string) input('template');
        [$subject, $html] = EmailTemplates::render($tpl, ['first_name' => 'Amina', 'doctor' => 'Yasmine Haddad', 'date' => fr_date(date('Y-m-d', strtotime('+2 days'))), 'time' => '14:30',
            'type' => 'En ligne', 'meet_url' => 'https://meet.google.com/abc-defg-hij', 'app_url' => '#', 'content' => 'Exemple de recommandation.']);
        header('Content-Type: text/html; charset=utf-8');
        header('Content-Security-Policy: default-src \'none\'; style-src \'unsafe-inline\'');
        echo $html;
        exit;
    }
    redirect('admin/communications.php');
}
$log = Database::all('SELECT * FROM email_log ORDER BY id DESC LIMIT 50');
$pendingReminders = (int) Database::value("SELECT COUNT(*) FROM appointments WHERE status IN ('confirme','reporte') AND reminder_sent_at IS NULL AND starts_at > NOW() AND starts_at <= DATE_ADD(NOW(), INTERVAL 24 HOUR)");
$notifStats = Database::all('SELECT category, COUNT(*) AS n, SUM(is_read = 0) AS unread FROM notifications GROUP BY category');
$smtp = config('smtp');
app_start($u, 'Notifications et e-mails', 'comms', 'SMTP, rappels et journal');
?>
<div class="gg-page-head"><div><h1>Notifications et e-mails</h1><p>Les notifications internes fonctionnent toujours. Les e-mails partent lorsque le serveur SMTP est configuré dans config/local.php ou par variables d’environnement.</p></div></div>
<div class="row g-3">
  <div class="col-xl-4"><div class="gg-card mb-3">
    <h2>Configuration SMTP</h2>
    <dl class="gg-kv">
      <dt>État</dt><dd><?= Mailer::isConfigured() ? '<span class="gg-badge gg-badge-teal">Configuré</span>' : '<span class="gg-badge gg-badge-amber">Non configuré</span>' ?></dd>
      <dt>Serveur</dt><dd><?= e($smtp['host'] ?: 'n.d.') ?><?= $smtp['host'] ? ':' . (int) $smtp['port'] : '' ?></dd>
      <dt>Chiffrement</dt><dd><?= e(strtoupper($smtp['encryption'])) ?></dd>
      <dt>Expéditeur</dt><dd><?= e($smtp['from_email']) ?></dd>
      <dt>Identifiant</dt><dd><?= $smtp['username'] ? 'Défini' : 'Aucun' ?></dd>
    </dl>
    <p class="small text-muted mt-2">Le mot de passe SMTP n’est jamais affiché ni journalisé.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="test"><button class="btn btn-gg-ghost w-100"><?= icon('send') ?>Envoyer un e-mail de test à <?= e($u['email']) ?></button></form>
  </div>
  <div class="gg-card mb-3">
    <h2>Rappels de rendez-vous</h2>
    <p class="small">Un rappel (notification et e-mail) est envoyé une seule fois pour chaque rendez-vous confirmé dans les 24 heures. <strong><?= $pendingReminders ?></strong> rappel(s) en attente.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="reminders"><button class="btn btn-gg-primary w-100"><?= icon('alarm-clock') ?>Traiter les rappels maintenant</button></form>
    <p class="small text-muted mt-3 mb-1">Planification automatique (Planificateur de tâches Windows, toutes les 15 minutes) :</p>
    <code class="small d-block p-2 rounded" style="background:#F1F5F9;word-break:break-all">C:\xampp\php\php.exe "<?= e(GG_ROOT) ?>\cron\reminders.php"</code>
  </div>
  <div class="gg-card">
    <h2>Modèles d’e-mail</h2>
    <div class="d-grid gap-1">
      <?php foreach (['rdv_confirme' => 'Confirmation de rendez-vous', 'teleconsultation' => 'Consultation en ligne', 'lien_meet' => 'Lien Meet', 'rdv_annule' => 'Annulation', 'rdv_reporte' => 'Report', 'rappel' => 'Rappel', 'rapport_partage' => 'Rapport partagé', 'recommandation' => 'Recommandation'] as $k => $l): ?>
        <form method="post" target="_blank"><?= csrf_field() ?><input type="hidden" name="action" value="preview"><input type="hidden" name="template" value="<?= $k ?>"><button class="btn btn-sm btn-gg-ghost w-100 justify-content-between" data-no-loading><?= e($l) ?><?= icon('external-link') ?></button></form>
      <?php endforeach; ?>
    </div>
  </div></div>
  <div class="col-xl-8">
    <div class="gg-card mb-3"><h2>Notifications internes</h2>
      <div class="row g-2"><?php foreach ($notifStats as $s): ?><div class="col-6 col-md-3"><div class="gg-card tight"><div class="gg-stat-value" style="font-size:1.4rem"><?= (int) $s['n'] ?></div><div class="gg-stat-label"><?= e(label('notif', $s['category'])) ?>, <?= (int) $s['unread'] ?> non lue(s)</div></div></div><?php endforeach; ?>
      <?php if (!$notifStats): ?><p class="text-muted">Aucune notification.</p><?php endif; ?></div>
    </div>
    <div class="gg-card"><h2>Journal des e-mails</h2>
      <?php if (!$log): echo empty_state('mail', 'Aucun e-mail', 'Les envois et tentatives apparaîtront ici.'); else: ?>
      <div class="gg-table-wrap"><table class="gg-table"><thead><tr><th>Date</th><th>Destinataire</th><th>Sujet</th><th>Modèle</th><th>Statut</th></tr></thead><tbody>
        <?php foreach ($log as $l): ?><tr><td class="small"><?= e(fr_short_date($l['created_at'], true)) ?></td><td class="small"><?= e($l['to_email']) ?></td><td class="small"><?= e($l['subject']) ?></td><td class="gg-mono small"><?= e($l['template']) ?></td>
          <td><?= ['envoye' => '<span class="gg-badge gg-badge-teal">Envoyé</span>', 'echec' => '<span class="gg-badge gg-badge-rose" title="' . e($l['error_message']) . '">Échec</span>', 'smtp_non_configure' => '<span class="gg-badge gg-badge-slate">SMTP non configuré</span>'][$l['status']] ?></td></tr><?php endforeach; ?>
      </tbody></table></div><?php endif; ?>
    </div>
  </div>
</div>
<?php app_end($u);
