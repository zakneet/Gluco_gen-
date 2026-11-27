<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';

use GlucoGen\Services\Auth;

$u = Auth::user();
$demoSeq = 'ATGCGATTCGATCGGTACTTAGCGATCCGATGCTAAGCTATCGGATCCGATGCAGGCTTACCGATAGCTTGCAATCGGACTTAGCCATGCTAGGCATCGTA';
html_head('Génomique, IA explicable et suivi du diabète', 'lp');
?>
<header class="lp-nav">
  <a class="gg-brand" href="<?= e(url('index.php')) ?>"><img src="<?= e(url('assets/images/logo-mark.svg')) ?>" alt="" width="38" height="38"><span>Gluco<em>Gen</em></span></a>
  <nav aria-label="Sections">
    <a href="#plateforme">Plateforme</a>
    <a href="#genomique">Génomique</a>
    <a href="#ia">IA explicable</a>
    <a href="#telemedecine">Téléconsultation</a>
  </nav>
  <?php if ($u): ?>
    <a class="btn btn-gg-light" href="<?= e(url(Auth::homeFor($u['role']))) ?>"><?= icon('layout-dashboard') ?>Mon espace</a>
  <?php else: ?>
    <a class="btn btn-gg-light" href="<?= e(url('login.php')) ?>">Se connecter</a>
  <?php endif; ?>
</header>

<section class="lp-hero">
  <div class="lp-hero-grid">
    <div>
      <h1>
        <span class="seq" aria-hidden="true"><?php foreach (str_split('ATGCGATTCGAT') as $n) echo '<span class="nt-' . $n . '">' . $n . '</span>'; ?></span>
        Relier l’ADN, la glycémie et le suivi médical.
      </h1>
      <p class="lead">GlucoGen réunit dossiers patients, séquences génétiques, analyse IA explicable et téléconsultation pour l’étude du diabète. Chaque résultat expérimental passe par la revue du médecin avant d’atteindre le patient.</p>
      <div class="cta">
        <?php if ($u): ?>
          <a class="btn btn-gg-primary" href="<?= e(url(Auth::homeFor($u['role']))) ?>"><?= icon('layout-dashboard') ?>Ouvrir mon espace</a>
        <?php else: ?>
          <a class="btn btn-gg-primary" href="<?= e(url('login.php')) ?>"><?= icon('log-in') ?>Se connecter</a>
          <a class="btn btn-gg-light" href="<?= e(url('register.php')) ?>"><?= icon('user-plus') ?>Créer un compte patient</a>
        <?php endif; ?>
      </div>
      <p class="lp-note"><?= icon('flask-conical') ?>Prototype académique : données synthétiques et modèle expérimental, sans valeur diagnostique.</p>
    </div>
    <div class="lp-stage" id="lpStage" aria-label="Double hélice d’ADN interactive">
      <div class="gg-float-chip">
        <span class="gg-stat-icon tone-teal"><?= icon('droplet') ?></span>
        <span><small>Glycémie à jeun</small><strong>104 mg/dL</strong></span>
      </div>
      <div class="gg-float-chip">
        <span class="gg-stat-icon tone-rose"><?= icon('dna') ?></span>
        <span><small>TCF7L2 rs7903146</small><strong>Variant simulé</strong></span>
      </div>
      <div class="gg-float-chip hide-sm">
        <span class="gg-stat-icon tone-blue"><?= icon('chart-bar-big') ?></span>
        <span><small>Contribution SHAP, HbA1c</small><strong>+0,21</strong></span>
      </div>
      <div class="gg-float-chip hide-sm">
        <span class="gg-stat-icon tone-amber"><?= icon('video') ?></span>
        <span><small>Consultation en ligne</small><strong>Jeudi 14:30</strong></span>
      </div>
    </div>
  </div>
</section>

<section class="lp-section" id="plateforme">
  <div class="lp-inner">
    <h2>Trois espaces, un seul dossier partagé.</h2>
    <p class="intro">Le patient alimente ses mesures, le médecin interprète, l’administrateur gère la plateforme sans lire le contenu clinique. Chaque accès est vérifié côté serveur.</p>
    <div class="lp-roles">
      <article class="lp-role">
        <span class="gg-stat-icon tone-teal mb-3"><?= icon('heart-pulse') ?></span>
        <h3>Patient</h3>
        <p class="text-muted mb-0">Un suivi clair de ses données et de ses rendez-vous.</p>
        <ul>
          <li>Glycémie, HbA1c, IMC et tension en courbes</li>
          <li>Profil génétique et jumeau numérique ADN</li>
          <li>Rapports revus et partagés par son médecin</li>
          <li>Rendez-vous et lien de téléconsultation</li>
        </ul>
      </article>
      <article class="lp-role primary">
        <span class="gg-stat-icon tone-blue mb-3"><?= icon('stethoscope') ?></span>
        <h3>Médecin</h3>
        <p class="mb-0">Un espace clinique intégré pour chaque patient suivi.</p>
        <ul>
          <li>Mesures, séquences, variants et références</li>
          <li>Analyse IA expérimentale avec explications SHAP</li>
          <li>Validation, rejet ou partage des rapports</li>
          <li>Recommandations, agenda et comptes rendus</li>
        </ul>
      </article>
      <article class="lp-role">
        <span class="gg-stat-icon tone-navy mb-3"><?= icon('shield-check') ?></span>
        <h3>Administrateur</h3>
        <p class="text-muted mb-0">La plateforme sous contrôle, sans exposer les dossiers.</p>
        <ul>
          <li>Comptes, activation et affectation médecin</li>
          <li>Génération reproductible des données synthétiques</li>
          <li>Entraînement et métriques du modèle</li>
          <li>Journal d’activité et état des services</li>
        </ul>
      </article>
    </div>
  </div>
</section>

<section class="lp-section mist" id="genomique">
  <div class="lp-inner lp-split">
    <div>
      <h2>Lire une séquence comme un dossier.</h2>
      <p class="intro">Les séquences importées en FASTA ou saisies sont validées, comparées à une référence et reliées aux gènes du catalogue : TCF7L2, PPARG, KCNJ11, SLC30A8.</p>
      <ul class="lp-points">
        <li><span class="gg-stat-icon tone-teal"><?= icon('file-up') ?></span><span><b>Import FASTA contrôlé</b><span>En-tête, alphabet IUPAC, taille et longueur vérifiés avant stockage.</span></span></li>
        <li><span class="gg-stat-icon tone-rose"><?= icon('git-compare') ?></span><span><b>Comparaison à la référence</b><span>Position, nucléotide attendu et observé, annotation si elle existe.</span></span></li>
        <li><span class="gg-stat-icon tone-blue"><?= icon('rotate-3d') ?></span><span><b>Jumeau numérique ADN</b><span>Une double hélice 3D reliée à la séquence et à ses variants.</span></span></li>
      </ul>
    </div>
    <div class="lp-seq-demo">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <span class="gg-mono" style="color:#fff">SEQ-TCF7L2-DEMO</span>
        <span class="gg-badge gg-badge-synth"><?= icon('flask-conical') ?>Simulé</span>
      </div>
      <div class="gg-seq-viewer" aria-label="Exemple de séquence">
        <?php foreach (str_split($demoSeq, 36) as $li => $line): ?>
          <div class="gg-seq-row"><span class="gg-seq-pos"><?= $li * 36 + 1 ?></span><span>
            <?php foreach (str_split($line, 12) as $bi => $block): ?><span class="gg-seq-block"><?php foreach (str_split($block) as $ci => $n):
                $p = $li * 36 + $bi * 12 + $ci + 1; ?><span class="b nt-<?= $n ?><?= in_array($p, [23, 61], true) ? ' var' : '' ?>"><?= $n ?></span><?php endforeach; ?></span><?php endforeach; ?>
          </span></div>
        <?php endforeach; ?>
      </div>
      <div class="gg-legend mt-3" style="color:#B8C9DA">
        <span><i style="background:var(--nt-a)"></i>A</span><span><i style="background:var(--nt-t)"></i>T</span><span><i style="background:var(--nt-c)"></i>C</span><span><i style="background:var(--nt-g)"></i>G</span><span><i style="background:#FDE68A"></i>Variant simulé</span>
      </div>
    </div>
  </div>
</section>

<section class="lp-section" id="ia">
  <div class="lp-inner lp-split rev">
    <div class="gg-card" style="box-shadow:var(--gg-shadow-float)">
      <div class="gg-card-head"><div><h3>Contributions à la prédiction</h3><span class="sub">Aperçu illustratif, valeurs fictives</span></div><span class="gg-badge gg-badge-exp">Expérimental</span></div>
      <div class="gg-chart-box sm"><canvas id="lpShap" aria-label="Graphique de contributions SHAP illustratif"></canvas></div>
    </div>
    <div>
      <h2>Une IA qui montre son raisonnement.</h2>
      <p class="intro">Un Random Forest entraîné sur un jeu synthétique reproductible, comparé à une régression logistique. Chaque prédiction est accompagnée de ses valeurs SHAP et de ses limites.</p>
      <ul class="lp-points">
        <li><span class="gg-stat-icon tone-blue"><?= icon('brain-circuit') ?></span><span><b>Métriques calculées, jamais saisies</b><span>Exactitude, précision, rappel, F1 et matrice de confusion à chaque entraînement.</span></span></li>
        <li><span class="gg-stat-icon tone-amber"><?= icon('scale') ?></span><span><b>Corrélation n’est pas causalité</b><span>Les contributions décrivent le modèle, pas la biologie du patient.</span></span></li>
        <li><span class="gg-stat-icon tone-teal"><?= icon('user-check') ?></span><span><b>Le médecin décide</b><span>Rien n’est partagé avec le patient sans revue et approbation.</span></span></li>
      </ul>
    </div>
  </div>
</section>

<section class="lp-section mist" id="telemedecine">
  <div class="lp-inner lp-split">
    <div>
      <h2>La consultation en ligne, sans détour.</h2>
      <p class="intro">Le médecin confirme le rendez-vous et ajoute le lien Google Meet. Le patient reçoit une notification, un e-mail si le serveur SMTP est configuré, puis un rappel la veille.</p>
    </div>
    <div class="d-flex justify-content-center">
      <div class="lp-meet">
        <div class="lp-meet-float"><?= icon('alarm-clock') ?> Rappel envoyé 24 h avant</div>
        <div class="d-flex gap-3 align-items-center mb-3">
          <span class="gg-avatar lg">YH</span>
          <div><h3 class="mb-0">Dr Yasmine Haddad</h3><span class="text-muted small">Endocrinologie et diabétologie</span></div>
        </div>
        <dl class="gg-kv mb-3">
          <dt>Date</dt><dd>Jeudi, 14:30</dd>
          <dt>Type</dt><dd>Consultation en ligne</dd>
          <dt>Statut</dt><dd><?= status_badge('appt_status', 'confirme') ?></dd>
        </dl>
        <span class="btn btn-join w-100" aria-disabled="true"><?= icon('video') ?>Rejoindre la consultation</span>
      </div>
    </div>
  </div>
</section>

<section class="lp-section">
  <div class="lp-inner">
    <div class="lp-cta">
      <div>
        <h2>Prêt à explorer GlucoGen ?</h2>
        <p class="mb-0">Des comptes de démonstration fictifs sont disponibles sur la page de connexion.</p>
      </div>
      <div class="d-flex gap-2 flex-wrap">
        <a class="btn btn-gg-primary" href="<?= e(url('login.php')) ?>"><?= icon('log-in') ?>Se connecter</a>
        <a class="btn btn-gg-light" href="<?= e(url('register.php')) ?>">Créer un compte patient</a>
      </div>
    </div>
  </div>
</section>

<footer class="lp-foot">
  <span>GlucoGen, prototype académique de santé numérique. Ne remplace pas un avis médical.</span>
  <span>Références génétiques : NCBI Gene, dbSNP et publications citées dans le catalogue.</span>
</footer>
<?php
render_toasts_and_confirm();
html_scripts([
    '<script type="module">import { DnaHelix } from ' . json_encode(asset('js/dna3d.js'), JSON_UNESCAPED_SLASHES) . ';
const stage = document.getElementById("lpStage");
const s = "ATGCGATTCGATCGGTACTTAGCGATCCGATGCTAAGCTATCGGATCCGATGCAGGCTTACCGATAGCTTGCAATCGGA";
try { new DnaHelix(stage, { sequence: s, window: 64, interactive: false, horizontal: false, variants: [{ position: 23, known: true }, { position: 47 }], compact: true }); } catch (e) { console.warn(e); }
</script>',
    '<script>document.addEventListener("DOMContentLoaded",()=>{const c=document.getElementById("lpShap");if(!c||!window.Chart)return;
const d=[["HbA1c",.21],["Glycémie",.16],["IMC",.09],["TCF7L2 rs7903146",.05],["Âge",.04],["PPARG rs1801282",-.03],["Pression systolique",-.02]];
new Chart(c,{type:"bar",data:{labels:d.map(x=>x[0]),datasets:[{data:d.map(x=>x[1]),backgroundColor:d.map(x=>x[1]>=0?"#0D9488":"#2563EB"),borderRadius:6,barThickness:16}]},
options:{indexAxis:"y",maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{x:{grid:{color:"#EEF2F6"}},y:{grid:{display:false}}}}});});</script>',
]);
