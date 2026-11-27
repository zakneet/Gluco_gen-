/* GlucoGen genomic explorer: sequence view, reference comparison, variants, DNA digital twin, gene details. */
import { DnaHelix } from 'gg/dna3d';

const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const COMP = { A: 'T', T: 'A', C: 'G', G: 'C' };
const LINE = 60, BLOCK = 10, MAX_RENDER = 15000;
const ntSpan = (n) => `<span class="nt-${'ATCG'.includes(n) ? n : 'N'}">${esc(n)}</span>`;
const fmt = (n) => Number(n).toLocaleString('fr-FR');

class Explorer {
  constructor(root) {
    this.root = root;
    this.group = root.dataset.explorer;
    this.q = (s) => root.querySelector(s);
    this.twin = null;
    this.wantTwin = false;
    this.selected = null;
    this.region = null;
    this.q('[data-seq-select]').addEventListener('change', (e) => this.load(e.target.value));
    this.q('[data-goto]').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); this.select(parseInt(e.target.value, 10), { scroll: true }); } });
    this.q('[data-goto]').addEventListener('change', (e) => this.select(parseInt(e.target.value, 10), { scroll: true }));
    this.q('[data-reg-apply]').addEventListener('click', () => this.applyRegion());
    this.q('[data-copy-region]').addEventListener('click', () => this.copyRegion());
    this.q('[data-viewer]').addEventListener('click', (e) => { const b = e.target.closest('.b'); if (b) this.select(parseInt(b.dataset.p, 10)); });
    this.q('[data-var-search]').addEventListener('input', () => this.filterVariants());
    this.q('[data-var-filter]').addEventListener('change', () => this.filterVariants());
    this.q('[data-twin-reset]').addEventListener('click', () => this.twin && this.twin.resetView());
    const spin = this.q('[data-twin-spin]');
    spin.addEventListener('click', () => {
      const on = spin.getAttribute('aria-pressed') !== 'true';
      spin.setAttribute('aria-pressed', on);
      spin.innerHTML = `<i data-lucide="${on ? 'pause' : 'play'}" class="gg-icon"></i>Rotation`;
      GG.icons();
      this.twin && this.twin.setAutoRotate(on);
    });
    this.q('[data-twin-slider]').addEventListener('input', (e) => this.twin && this.twin.setWindow(parseInt(e.target.value, 10)));
    document.addEventListener('gg:tab', (e) => {
      if (e.detail.group !== this.group) return;
      if (e.detail.name === 'twin') this.ensureTwin();
    });
    this.load(this.q('[data-seq-select]').value);
  }

  async load(id) {
    this.q('[data-viewer]').innerHTML = '<div class="d-flex justify-content-center py-5"><div class="gg-spinner dark"></div></div>';
    const r = await GG.get('api/sequence.php?id=' + encodeURIComponent(id));
    if (!r.ok) { this.q('[data-viewer]').innerHTML = `<div class="gg-empty"><p>${esc(r.error || 'Chargement impossible.')}</p></div>`; return; }
    this.d = r;
    this.seq = r.sequence.sequence;
    this.varMap = new Map(r.variants.map((v) => [Number(v.position), v]));
    this.selected = null; this.region = null;
    this.renderMeta(); this.renderSequence(); this.renderCompare(); this.renderVariants(); this.renderGene();
    if (this.twin) { this.twin.destroy(); this.twin = null; }
    const twinActive = this.q('[data-pane="twin"]').classList.contains('active');
    if (twinActive || this.wantTwin) this.ensureTwin();
    GG.icons();
  }

  renderMeta() {
    const s = this.d.sequence, g = this.d.gene;
    const originLabel = { fasta: 'Import FASTA', manuel: 'Saisie manuelle', synthetique: 'Synthétique' }[s.origin] || s.origin;
    this.q('[data-seq-meta]').innerHTML =
      (s.synthetic ? '<span class="gg-badge gg-badge-synth"><i data-lucide="flask-conical" class="gg-icon"></i>Séquence simulée</span>' : '<span class="gg-badge gg-badge-blue">Séquence importée</span>') +
      (g ? `<span class="gg-badge gg-badge-teal">${esc(g.symbol)}</span>` : '') + `<span class="gg-badge gg-badge-slate">${esc(originLabel)}</span>`;
    const rows = [['Identifiant', `<span class="gg-mono">${esc(s.identifier)}</span>`], ['Libellé', esc(s.label)], ['Gène', g ? `${esc(g.symbol)} <small class="text-muted d-block">${esc(g.full_name)}</small>` : 'Non associé'],
      ['Longueur', fmt(s.length) + ' pb'], ['Contenu GC', String(s.gc).replace('.', ',') + ' %'], ['Origine', esc(originLabel)]];
    if (s.header) rows.push(['En-tête FASTA', `<span class="gg-mono small" style="word-break:break-all">&gt;${esc(s.header)}</span>`]);
    rows.push(['Ajoutée le', esc(new Date(s.created_at.replace(' ', 'T')).toLocaleDateString('fr-FR'))]);
    if (s.notes) rows.push(['Note', esc(s.notes)]);
    this.q('[data-meta]').innerHTML = rows.map(([k, v]) => `<dt>${k}</dt><dd>${v}</dd>`).join('');
    const total = Object.values(s.composition).reduce((a, b) => a + b, 0) || 1;
    const col = { A: 'var(--nt-a)', T: 'var(--nt-t)', C: 'var(--nt-c)', G: 'var(--nt-g)', N: 'var(--nt-n)' };
    this.q('[data-comp]').innerHTML = Object.entries(s.composition).filter(([, v]) => v > 0).map(([k, v]) => `<span style="width:${(v / total) * 100}%;background:${col[k]}" title="${k} ${v}"></span>`).join('');
    this.q('[data-comp-legend]').innerHTML = Object.entries(s.composition).filter(([k, v]) => v > 0 || k !== 'N').map(([k, v]) => `<span><i style="background:${col[k]}"></i>${k} ${(v / total * 100).toFixed(1).replace('.', ',')} %</span>`).join('');
  }

  renderSequence() {
    const seq = this.seq, n = Math.min(seq.length, MAX_RENDER);
    let html = '';
    for (let i = 0; i < n; i += LINE) {
      html += `<div class="gg-seq-row"><span class="gg-seq-pos">${i + 1}</span><span>`;
      for (let b = i; b < Math.min(i + LINE, n); b += BLOCK) {
        html += '<span class="gg-seq-block">';
        for (let k = b; k < Math.min(b + BLOCK, n); k++) {
          const p = k + 1, nt = seq[k], v = this.varMap.get(p);
          const cls = v ? (v.known ? ' var-known' : ' var') : '';
          html += `<span class="b nt-${'ATCG'.includes(nt) ? nt : 'N'}${cls}" data-p="${p}"${v ? ` title="Position ${p} : ${esc(v.ref_nt)} vers ${esc(v.alt_nt)}"` : ''}>${nt}</span>`;
        }
        html += '</span>';
      }
      html += '</span></div>';
    }
    if (seq.length > n) html += `<p class="text-muted small mt-2">Affichage limité aux ${fmt(n)} premières bases sur ${fmt(seq.length)}.</p>`;
    this.q('[data-viewer]').innerHTML = html;
    this.q('[data-goto]').max = seq.length;
  }

  baseEl(p) { return this.q(`[data-viewer] .b[data-p="${p}"]`); }

  select(pos, opts = {}) {
    if (!pos || pos < 1 || pos > this.seq.length) { GG.toast('Position hors de la séquence (1 à ' + fmt(this.seq.length) + ').', 'warning'); return; }
    this.root.querySelectorAll('.b.focus').forEach((x) => x.classList.remove('focus'));
    const el = this.baseEl(pos);
    if (el) { el.classList.add('focus'); if (opts.scroll !== false) el.scrollIntoView({ block: 'center', inline: 'nearest', behavior: GG.reduceMotion ? 'auto' : 'smooth' }); }
    this.selected = pos;
    const nt = this.seq[pos - 1], ref = this.d.reference ? this.d.reference.sequence[pos - 1] : null, v = this.varMap.get(pos);
    const detail = this.detailHtml(pos, nt, ref, v);
    this.q('[data-pos-detail]').innerHTML = detail;
    this.q('[data-twin-detail]').innerHTML = detail;
    if (this.twin && !opts.fromTwin) this.twin.focusPosition(pos);
    this.root.querySelectorAll('[data-twin-variants] .gg-variant-pick').forEach((b) => b.classList.toggle('active', Number(b.dataset.p) === pos));
  }

  detailHtml(pos, nt, ref, v) {
    const from = Math.max(1, pos - 10), to = Math.min(this.seq.length, pos + 10);
    let ctx = '';
    for (let p = from; p <= to; p++) ctx += p === pos ? `<b style="background:#DBEAFE;border-radius:3px;padding:0 2px">${ntSpan(this.seq[p - 1])}</b>` : ntSpan(this.seq[p - 1]);
    let h = `<dl class="gg-kv"><dt>Position</dt><dd>${fmt(pos)}</dd><dt>Nucléotide</dt><dd>${ntSpan(nt)} <span class="text-muted">brin complémentaire ${ntSpan(COMP[nt] || 'N')}</span></dd>`;
    if (ref) h += `<dt>Référence</dt><dd>${ntSpan(ref)} ${ref === nt ? '<span class="gg-badge gg-badge-slate">identique</span>' : '<span class="gg-badge gg-badge-rose">différent</span>'}</dd>`;
    h += `</dl><div class="gg-mono mt-2" style="font-size:12.5px;letter-spacing:.05em">${from}&nbsp;${ctx}&nbsp;${to}</div>`;
    if (v) {
      h += `<div class="gg-reco ${v.known ? '' : 'ai'} mt-2" style="flex-direction:column;gap:4px">
        <div class="d-flex gap-1 flex-wrap">${v.known ? `<span class="gg-badge gg-badge-rose">${esc(v.rsid)}</span>` : '<span class="gg-badge gg-badge-amber">Sans annotation</span>'}${Number(v.is_synthetic) ? '<span class="gg-badge gg-badge-synth">Simulé</span>' : '<span class="gg-badge gg-badge-blue">Observé</span>'}</div>
        <div><strong>${esc(v.ref_nt)} vers ${esc(v.alt_nt)}</strong>, ${esc(v.variant_type)}${v.zygosity !== 'non_determine' ? ', ' + (v.zygosity === 'homozygote' ? 'homozygote simulé' : 'hétérozygote simulé') : ''}</div>
        <div class="small">${esc(v.annotation || '')}</div>
        ${v.known ? `<div class="small text-muted">${esc(v.known_annotation || '')}</div>` : ''}
        <div class="small text-muted">Source : ${esc(v.source)}</div>
        ${v.ref_url ? `<a class="small" href="${esc(v.ref_url)}" target="_blank" rel="noopener noreferrer">${esc(v.ref_title)} (${esc(v.ref_year || '')})</a>` : ''}
        <div class="small" style="color:#92400E">Une différence de nucléotide ne permet pas, à elle seule, de conclure à une pathogénicité.</div></div>`;
    }
    return h;
  }

  applyRegion() {
    const s = parseInt(this.q('[data-reg-start]').value, 10), e = parseInt(this.q('[data-reg-end]').value, 10);
    if (!s || !e || s > e || e > this.seq.length) { GG.toast('Région invalide.', 'warning'); return; }
    if (e - s > 5000) { GG.toast('Région limitée à 5 000 bases.', 'warning'); return; }
    this.root.querySelectorAll('.b.sel').forEach((x) => x.classList.remove('sel'));
    for (let p = s; p <= e; p++) this.baseEl(p)?.classList.add('sel');
    this.region = [s, e];
    this.baseEl(s)?.scrollIntoView({ block: 'center', behavior: GG.reduceMotion ? 'auto' : 'smooth' });
    if (this.twin) this.twin.setWindow(s);
  }

  async copyRegion() {
    const [s, e] = this.region || [1, this.seq.length];
    const text = this.seq.slice(s - 1, e);
    try { await navigator.clipboard.writeText(text); GG.toast(`Région ${s} à ${e} copiée (${fmt(text.length)} pb).`, 'success'); }
    catch { GG.toast('Copie impossible dans ce navigateur.', 'error'); }
  }

  renderCompare() {
    const box = this.q('[data-compare]');
    const c = this.d.comparison, ref = this.d.reference;
    if (!c || !ref) { box.innerHTML = '<div class="gg-empty"><div class="gg-empty-icon"><i data-lucide="git-compare" class="gg-icon"></i></div><h3>Pas de référence</h3><p>Associez la séquence à un gène du catalogue pour la comparer à sa référence.</p></div>'; return; }
    const stat = (v, l, tone) => `<div class="col-6 col-lg"><div class="gg-card tight h-100"><div class="gg-stat-value" style="font-size:1.5rem${tone ? ';color:' + tone : ''}">${v}</div><div class="gg-stat-label">${l}</div></div></div>`;
    const savedCount = c.differences.filter((d) => this.varMap.has(d.position)).length;
    let h = `<div class="gg-disclaimer info mb-3"><i data-lucide="info" class="gg-icon"></i><span>Comparaison position par position avec « ${esc(ref.label)} »${ref.synthetic ? ', une référence synthétique générée par GlucoGen' : ''}. Les insertions et délétions ne sont pas alignées. Une différence n’est pas une interprétation de pathogénicité.</span></div>`;
    h += '<div class="row g-2 mb-3">' + stat(String(c.identity).replace('.', ',') + ' %', 'Identité') + stat(c.differences.length, 'Différences (SNV)', c.differences.length ? 'var(--gg-rose)' : '') +
      stat(fmt(c.compared_length), 'Bases comparées') + stat((c.length_difference > 0 ? '+' : '') + c.length_difference, 'Écart de longueur') + stat(c.ambiguous, 'Positions ambiguës') + '</div>';
    const span = Math.min(c.compared_length, 3000);
    const diffSet = new Set(c.differences.map((d) => d.position));
    let track = '';
    for (let i = 0; i < span; i += LINE) {
      let r = '', s = '', m = '';
      for (let k = i; k < Math.min(i + LINE, span); k++) {
        const p = k + 1, d = diffSet.has(p);
        r += d ? `<span class="d">${ref.sequence[k]}</span>` : ntSpan(ref.sequence[k]);
        s += d ? `<span class="d">${this.seq[k]}</span>` : ntSpan(this.seq[k]);
        m += d ? '<span style="color:var(--gg-rose)">*</span>' : '<span class="m">|</span>';
      }
      track += `<div class="mb-2"><div class="gg-diff-row"><span class="lbl">Référence ${i + 1}</span>${r}</div><div class="gg-diff-row"><span class="lbl"></span>${m}</div><div class="gg-diff-row"><span class="lbl">Patient</span>${s}</div></div>`;
    }
    h += `<div class="gg-card tight mb-3"><div class="gg-card-head"><h3 class="mb-0">Alignement</h3><span class="sub">${span < c.compared_length ? 'Premières ' + fmt(span) + ' bases' : 'Séquence complète'}</span></div><div class="gg-diff-track">${track}</div></div>`;
    h += '<div class="gg-card tight"><div class="gg-card-head"><h3 class="mb-0">Différences observées</h3>';
    if (this.d.can_edit && c.differences.length && savedCount < c.differences.length) h += '<button class="btn btn-sm btn-gg-primary" data-annotate><i data-lucide="save" class="gg-icon"></i>Enregistrer comme variants</button>';
    h += '</div>';
    if (!c.differences.length) h += '<p class="text-muted mb-0">Aucune substitution par rapport à la référence.</p>';
    else {
      h += '<div class="gg-table-wrap"><table class="gg-table"><thead><tr><th>Position</th><th>Référence</th><th>Observé</th><th>Annotation</th><th>Statut</th><th></th></tr></thead><tbody>';
      c.differences.forEach((d) => {
        const v = this.varMap.get(d.position);
        h += `<tr><td class="gg-mono">${fmt(d.position)}</td><td>${ntSpan(d.ref)}</td><td>${ntSpan(d.alt)}</td><td class="small">${v ? esc(v.annotation) : '<span class="text-muted">Non enregistrée</span>'}${v && v.known ? ` <span class="gg-badge gg-badge-rose">${esc(v.rsid)}</span>` : ''}</td>
          <td>${v ? (Number(v.is_synthetic) ? '<span class="gg-badge gg-badge-synth">Simulé</span>' : '<span class="gg-badge gg-badge-blue">Enregistré</span>') : '<span class="gg-badge gg-badge-slate">Calculé</span>'}</td>
          <td class="text-end"><button class="btn btn-sm btn-gg-ghost" data-show="${d.position}">Voir</button></td></tr>`;
      });
      h += '</tbody></table></div>';
      if (c.truncated) h += '<p class="small text-muted mt-2">Liste limitée aux 500 premières différences.</p>';
    }
    h += '</div>';
    box.innerHTML = h;
    box.querySelectorAll('[data-show]').forEach((b) => b.addEventListener('click', () => this.showInSequence(Number(b.dataset.show))));
    box.querySelector('[data-annotate]')?.addEventListener('click', async (e) => {
      e.target.classList.add('gg-loading-btn');
      const r = await GG.post('api/sequence.php?id=' + this.d.sequence.id, { action: 'annotate' });
      if (r.ok) { GG.toast(r.saved + ' différence(s) enregistrée(s) comme variants observés.', 'success'); this.load(this.d.sequence.id); }
      else { GG.toast(r.error || 'Échec de l’enregistrement.', 'error'); e.target.classList.remove('gg-loading-btn'); }
    });
  }

  showInSequence(pos) {
    this.root.querySelector('[data-gg-tabs] [data-tab="sequence"]').click();
    setTimeout(() => this.select(pos, { scroll: true }), 50);
  }
  showInTwin(pos) {
    this.root.querySelector('[data-gg-tabs] [data-tab="twin"]').click();
    setTimeout(() => this.select(pos, { scroll: false }), 80);
  }

  renderVariants() {
    const vs = this.d.variants, g = this.d.gene;
    const box = this.q('[data-variants]');
    if (!vs.length) { box.innerHTML = '<div class="gg-empty"><div class="gg-empty-icon"><i data-lucide="list-filter" class="gg-icon"></i></div><h3>Aucun variant enregistré</h3><p>Utilisez l’onglet Comparaison pour détecter et enregistrer les différences avec la référence.</p></div>'; return; }
    let h = '<div class="gg-table-wrap"><table class="gg-table" data-var-table><thead><tr><th>Identifiant</th><th>Gène</th><th>Position</th><th>Réf.</th><th>Alt.</th><th>Type</th><th>Annotation</th><th>Source</th><th>Statut</th><th>Référence</th><th></th></tr></thead><tbody>';
    vs.forEach((v) => {
      h += `<tr data-kind="${v.known ? 'known' : 'unknown'}">
        <td class="gg-mono small">${v.known ? esc(v.rsid) : 'VAR-' + v.id}</td><td>${g ? esc(g.symbol) : 'n.d.'}</td><td class="gg-mono">${fmt(v.position)}</td>
        <td>${ntSpan(v.ref_nt)}</td><td>${ntSpan(v.alt_nt)}</td><td class="small">${esc(v.variant_type)}${v.zygosity !== 'non_determine' ? '<br><span class="text-muted">' + (v.zygosity === 'homozygote' ? 'homozygote' : 'hétérozygote') + '</span>' : ''}</td>
        <td class="small" style="min-width:220px">${esc(v.annotation || '')}${v.known && v.protein_change ? `<br><span class="text-muted">${esc(v.known_label)}, ${esc(v.protein_change)}</span>` : ''}</td>
        <td class="small">${esc(v.source)}</td>
        <td>${Number(v.is_synthetic) ? '<span class="gg-badge gg-badge-synth">Simulé</span>' : '<span class="gg-badge gg-badge-blue">Observé</span>'}${v.known ? ' <span class="gg-badge gg-badge-rose">Position référencée</span>' : ''}</td>
        <td class="small">${v.ref_url ? `<a href="${esc(v.ref_url)}" target="_blank" rel="noopener noreferrer">${esc((v.ref_journal || '').split(' ')[0])} ${esc(v.ref_year || '')}</a>` : '<span class="text-muted">Aucune</span>'}</td>
        <td class="text-end text-nowrap"><button class="btn btn-sm btn-gg-ghost" data-seq="${v.position}" title="Voir dans la séquence" aria-label="Voir dans la séquence"><i data-lucide="text" class="gg-icon"></i></button><button class="btn btn-sm btn-gg-ghost" data-3d="${v.position}" title="Voir en 3D" aria-label="Voir en 3D"><i data-lucide="rotate-3d" class="gg-icon"></i></button></td></tr>`;
    });
    h += '</tbody></table><div class="gg-empty gg-var-empty" style="display:none"><p>Aucun variant ne correspond.</p></div></div>';
    h += '<p class="small text-muted mt-2">Les positions « référencées » relient une variation simulée ou observée à un variant documenté du catalogue, à titre pédagogique. Elles ne constituent pas un résultat de génotypage clinique.</p>';
    box.innerHTML = h;
    box.querySelectorAll('[data-seq]').forEach((b) => b.addEventListener('click', () => this.showInSequence(Number(b.dataset.seq))));
    box.querySelectorAll('[data-3d]').forEach((b) => b.addEventListener('click', () => this.showInTwin(Number(b.dataset['3d']))));
  }

  filterVariants() {
    const q = this.q('[data-var-search]').value.trim().toLowerCase(), f = this.q('[data-var-filter]').value;
    let n = 0;
    this.root.querySelectorAll('[data-var-table] tbody tr').forEach((tr) => {
      const ok = (!q || tr.textContent.toLowerCase().includes(q)) && (!f || tr.dataset.kind === f);
      tr.style.display = ok ? '' : 'none'; if (ok) n++;
    });
    const em = this.root.querySelector('.gg-var-empty'); if (em) em.style.display = n ? 'none' : '';
  }

  renderGene() {
    const g = this.d.gene, box = this.q('[data-gene]');
    const twinGene = this.q('[data-twin-gene]');
    if (!g) { box.innerHTML = '<div class="gg-empty"><h3>Aucun gène associé</h3><p>Cette séquence n’est reliée à aucun gène du catalogue.</p></div>'; twinGene.innerHTML = '<span class="text-muted">Non associé</span>'; return; }
    const verif = { reference_publiee: ['Publication évaluée par les pairs', 'teal'], base_de_donnees: ['Base de données de référence', 'blue'], espace_reserve_synthetique: ['Espace réservé synthétique', 'amber'] };
    let h = `<div class="row g-3"><div class="col-lg-7"><div class="gg-card tight h-100"><div class="d-flex justify-content-between flex-wrap gap-2"><div><h2 class="mb-0">${esc(g.symbol)}</h2><div class="text-muted">${esc(g.full_name)}</div></div><span class="gg-badge gg-badge-blue">Donnée de référence scientifique</span></div>
      <dl class="gg-kv mt-3"><dt>Identifiant NCBI Gene</dt><dd><a href="${esc(g.source_url)}" target="_blank" rel="noopener noreferrer">${esc(g.ncbi_gene_id)}</a></dd><dt>Chromosome</dt><dd>${esc(g.chromosome)} (${esc(g.cytoband)})</dd><dt>Source</dt><dd>${esc(g.data_source)}</dd></dl>
      <h3 class="mt-3">Description</h3><p>${esc(g.description)}</p><h3>Associations documentées</h3><p>${esc(g.associated_traits)}</p>
      <div class="gg-disclaimer"><i data-lucide="scale" class="gg-icon"></i><span>Une association statistique observée en population n’est pas un diagnostic individuel. Les séquences et variants de ce dossier sont ${this.d.sequence.synthetic ? 'simulés' : 'à interpréter par le médecin'}.</span></div></div></div>`;
    h += '<div class="col-lg-5"><div class="gg-card tight mb-3"><h3>Variants documentés du catalogue</h3>';
    h += this.d.known_variants.length ? this.d.known_variants.map((v) => `<div class="gg-reco mb-2" style="flex-direction:column;gap:2px"><div class="d-flex gap-1 flex-wrap"><span class="gg-badge gg-badge-rose">${esc(v.rsid)}</span><span class="gg-badge gg-badge-slate">${esc(v.protein_change || v.variant_type)}</span></div><strong>${esc(v.label)}, ${esc(v.ref_allele)} vers ${esc(v.alt_allele)}</strong><span class="small">${esc(v.annotation)}</span>${v.synthetic_position ? `<span class="small text-muted">Position illustrative dans la référence synthétique : ${v.synthetic_position}</span>` : ''}</div>`).join('') : '<p class="text-muted small mb-0">Aucun variant documenté pour ce gène dans le catalogue.</p>';
    h += '</div><div class="gg-card tight"><h3>Références</h3>';
    h += this.d.references.map((r) => `<div class="mb-2"><a href="${esc(r.url)}" target="_blank" rel="noopener noreferrer" class="fw-semibold">${esc(r.title)}</a><div class="small text-muted">${esc(r.authors || '')} ${esc(r.journal || '')}${r.pub_year ? ', ' + r.pub_year : ''}${r.doi ? ', doi:' + esc(r.doi) : ''}</div><span class="gg-badge gg-badge-${verif[r.verification][1]}">${verif[r.verification][0]}</span></div>`).join('') || '<p class="text-muted small">Aucune référence.</p>';
    h += '</div></div></div>';
    box.innerHTML = h;
    twinGene.innerHTML = `<strong>${esc(g.symbol)}</strong>, ${esc(g.full_name)}<div class="text-muted mt-1">Chromosome ${esc(g.chromosome)}, ${esc(g.cytoband)}</div><p class="mt-2 mb-0">${esc(g.description)}</p>`;
  }

  ensureTwin() {
    if (!this.d) { this.wantTwin = true; return; }
    if (this.twin) { this.twin.resize(); return; }
    const host = this.q('[data-twin]');
    const loading = this.q('[data-twin-loading]');
    loading.style.display = 'flex'; loading.style.opacity = '1';
    const tip = this.q('[data-twin-tip]');
    const variants = this.d.variants.map((v) => ({ position: Number(v.position), known: !!v.known, label: v.known ? v.rsid : 'Variation' }));
    const winSize = Math.min(72, this.seq.length);
    requestAnimationFrame(() => {
      try {
        this.twin = new DnaHelix(host, {
          sequence: this.seq, variants, window: winSize, horizontal: true, autoRotate: this.q('[data-twin-spin]').getAttribute('aria-pressed') === 'true',
          onSelect: (pos) => this.select(pos, { fromTwin: true, scroll: false }),
          onHover: (h) => {
            if (!h) { tip.style.display = 'none'; return; }
            const v = this.varMap.get(h.data.position);
            tip.innerHTML = `Position <b>${fmt(h.data.position)}</b>, ${ntSpan(h.data.nt)}${v ? ` <span class="gg-badge ${v.known ? 'gg-badge-rose' : 'gg-badge-amber'}">${esc(v.known ? v.rsid : 'variation')} ${esc(v.ref_nt)} vers ${esc(v.alt_nt)}</span>` : ''}`;
            tip.style.left = h.x + 'px'; tip.style.top = h.y + 'px'; tip.style.display = 'block';
          },
          onRange: (r) => {
            this.q('[data-twin-range]').textContent = `Positions ${fmt(r.from)} à ${fmt(r.to)} sur ${fmt(this.seq.length)}`;
            const sl = this.q('[data-twin-slider]'); sl.max = Math.max(1, this.seq.length - winSize + 1); sl.value = r.from;
          },
        });
        if (this.selected) this.twin.focusPosition(this.selected);
        else if (variants.length) this.twin.setWindow(variants[0].position - Math.floor(winSize / 2));
      } catch (e) {
        console.error(e);
        host.insertAdjacentHTML('beforeend', '<div class="gg-twin-loading">La visualisation 3D nécessite WebGL, indisponible dans ce navigateur.</div>');
      }
      loading.style.opacity = '0'; setTimeout(() => { loading.style.display = 'none'; }, 400);
    });
    const list = this.q('[data-twin-variants]');
    list.innerHTML = variants.length ? this.d.variants.map((v) => `<button class="btn btn-sm btn-gg-ghost justify-content-between gg-variant-pick" data-p="${v.position}"><span class="gg-mono">${fmt(v.position)}</span><span>${esc(v.ref_nt)} vers ${esc(v.alt_nt)}</span>${v.known ? `<span class="gg-badge gg-badge-rose">${esc(v.rsid)}</span>` : '<span class="gg-badge gg-badge-amber">non annotée</span>'}</button>`).join('') : '<span class="small text-muted">Aucun variant enregistré.</span>';
    list.querySelectorAll('.gg-variant-pick').forEach((b) => b.addEventListener('click', () => this.select(Number(b.dataset.p), { scroll: false })));
  }
}

document.querySelectorAll('[data-explorer]').forEach((root) => new Explorer(root));
