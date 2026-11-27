/* GlucoGen shared behaviour */
(function () {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  GG.url = (p) => GG.base + '/' + String(p).replace(/^\//, '');
  GG.reduceMotion = reduceMotion;
  GG.icons = () => { if (window.lucide) window.lucide.createIcons({ attrs: { 'stroke-width': 1.9 } }); };

  GG.post = async (path, data = {}) => {
    const body = new FormData();
    Object.entries(data).forEach(([k, v]) => body.append(k, v));
    body.append('_csrf', GG.csrf);
    const res = await fetch(GG.url(path), { method: 'POST', body, headers: { 'X-CSRF-Token': GG.csrf, 'Accept': 'application/json' }, credentials: 'same-origin' });
    let json = null;
    try { json = await res.json(); } catch (e) { json = { ok: false, error: 'Réponse inattendue du serveur.' }; }
    return json;
  };
  GG.get = async (path) => {
    const res = await fetch(GG.url(path), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
    try { return await res.json(); } catch (e) { return { ok: false, error: 'Réponse inattendue du serveur.' }; }
  };

  GG.toast = (message, type = 'info') => {
    const tones = { success: ['teal', 'circle-check'], error: ['rose', 'circle-alert'], warning: ['amber', 'triangle-alert'], info: ['blue', 'info'] };
    const [tone, ic] = tones[type] || tones.info;
    const el = document.createElement('div');
    el.className = 'gg-toast';
    el.setAttribute('role', 'status');
    el.innerHTML = `<span class="gg-stat-icon tone-${tone}"><i data-lucide="${ic}" class="gg-icon"></i></span><div></div><button class="x" aria-label="Fermer"><i data-lucide="x" class="gg-icon"></i></button>`;
    el.querySelector('div').textContent = message;
    $('#ggToasts').appendChild(el);
    GG.icons();
    armToast(el);
  };
  function armToast(el) {
    const close = () => { el.classList.add('out'); setTimeout(() => el.remove(), 300); };
    el.querySelector('.x')?.addEventListener('click', close);
    setTimeout(close, 6500);
  }

  GG.nucleotideColor = { A: '#0D9488', T: '#E11D48', C: '#2563EB', G: '#D97706', N: '#94A3B8' };
  GG.chartDefaults = () => {
    if (!window.Chart) return;
    Chart.defaults.font.family = '"Instrument Sans", "Segoe UI", sans-serif';
    Chart.defaults.font.size = 12;
    Chart.defaults.color = '#64748B';
    Chart.defaults.borderColor = '#EEF2F6';
    Chart.defaults.plugins.legend.labels.usePointStyle = true;
    Chart.defaults.plugins.legend.labels.boxWidth = 8;
    Chart.defaults.plugins.tooltip.backgroundColor = '#0B1F33';
    Chart.defaults.plugins.tooltip.padding = 10;
    Chart.defaults.plugins.tooltip.cornerRadius = 10;
    Chart.defaults.animation = reduceMotion ? false : { duration: 700 };
  };

  document.addEventListener('DOMContentLoaded', () => {
    GG.icons();
    GG.chartDefaults();
    $$('#ggToasts .gg-toast').forEach(armToast);

    // sidebar on small screens
    const sb = $('#ggSidebar'), bd = $('#ggBackdrop');
    $('#ggBurger')?.addEventListener('click', () => { sb.classList.add('open'); bd.classList.add('show'); });
    bd?.addEventListener('click', () => { sb.classList.remove('open'); bd.classList.remove('show'); });

    // floating quick actions
    const fab = $('#ggFab');
    if (fab) {
      const btn = $('.gg-fab-btn', fab);
      btn.addEventListener('click', () => { const o = fab.classList.toggle('open'); btn.setAttribute('aria-expanded', o); });
      document.addEventListener('click', (e) => { if (!fab.contains(e.target)) { fab.classList.remove('open'); btn.setAttribute('aria-expanded', 'false'); } });
      document.addEventListener('keydown', (e) => { if (e.key === 'Escape') fab.classList.remove('open'); });
    }

    // mark all notifications read
    $$('[data-mark-all-read]').forEach((b) => b.addEventListener('click', async (e) => {
      e.preventDefault(); e.stopPropagation();
      const r = await GG.post('api/notifications.php', { action: 'read_all' });
      if (r.ok) { $$('.gg-notif-item.unread').forEach((x) => x.classList.remove('unread')); $('#ggNotifDot')?.remove(); b.remove(); GG.toast('Notifications marquées comme lues.', 'success'); }
    }));

    // confirmation dialogs for destructive or important actions
    const modalEl = $('#ggConfirm');
    let pending = null;
    if (modalEl && window.bootstrap) {
      const modal = new bootstrap.Modal(modalEl);
      document.addEventListener('submit', (e) => {
        const f = e.target;
        const msg = f.getAttribute('data-confirm') || (e.submitter && e.submitter.getAttribute('data-confirm'));
        if (msg && !f.dataset.confirmed) {
          e.preventDefault();
          pending = { form: f, submitter: e.submitter };
          $('#ggConfirmText').textContent = msg;
          modal.show();
        }
      }, true);
      $('#ggConfirmOk').addEventListener('click', () => {
        if (!pending) return;
        const { form, submitter } = pending;
        form.dataset.confirmed = '1';
        if (submitter && submitter.name) {
          const h = document.createElement('input'); h.type = 'hidden'; h.name = submitter.name; h.value = submitter.value; form.appendChild(h);
        }
        modal.hide();
        form.submit();
      });
    }

    // loading state on submit
    document.addEventListener('submit', (e) => {
      if (e.defaultPrevented) return;
      const b = e.submitter || $('button[type=submit]', e.target);
      if (b && !b.hasAttribute('data-no-loading')) setTimeout(() => { b.classList.add('gg-loading-btn'); }, 0);
    });

    // client side table filtering
    $$('[data-filter-table]').forEach((input) => {
      const table = document.getElementById(input.getAttribute('data-filter-table'));
      if (!table) return;
      const selects = $$(`[data-filter-for="${table.id}"]`);
      const apply = () => {
        const q = input.value.trim().toLowerCase();
        let shown = 0;
        $$('tbody tr', table).forEach((tr) => {
          if (tr.classList.contains('gg-no-filter')) return;
          let ok = !q || tr.textContent.toLowerCase().includes(q);
          selects.forEach((s) => { if (s.value && tr.getAttribute('data-' + s.getAttribute('data-filter-key')) !== s.value) ok = false; });
          tr.style.display = ok ? '' : 'none';
          if (ok) shown++;
        });
        const empty = table.parentElement.querySelector('.gg-filter-empty');
        if (empty) empty.style.display = shown ? 'none' : '';
      };
      input.addEventListener('input', apply);
      selects.forEach((s) => s.addEventListener('change', apply));
    });

    // in page tabs
    $$('[data-gg-tabs]').forEach((tabs) => {
      const buttons = $$('[data-tab]', tabs);
      const activate = (name, push) => {
        buttons.forEach((b) => { const on = b.dataset.tab === name; b.classList.toggle('active', on); b.setAttribute('aria-selected', on); });
        $$('.gg-tab-pane[data-pane-group="' + tabs.dataset.ggTabs + '"]').forEach((p) => p.classList.toggle('active', p.dataset.pane === name));
        if (push) history.replaceState(null, '', '#' + name);
        document.dispatchEvent(new CustomEvent('gg:tab', { detail: { group: tabs.dataset.ggTabs, name } }));
      };
      buttons.forEach((b) => b.addEventListener('click', () => activate(b.dataset.tab, true)));
      const hash = location.hash.replace('#', '');
      if (hash && buttons.some((b) => b.dataset.tab === hash)) activate(hash, false);
      else if (buttons[0]) activate(buttons.find((b) => b.classList.contains('active'))?.dataset.tab || buttons[0].dataset.tab, false);
    });

    // open a modal from the URL hash (e.g. #nouveau)
    const h = location.hash.replace('#', '');
    if (h && window.bootstrap) {
      const m = document.querySelector(`.modal[data-hash="${CSS.escape(h)}"]`);
      if (m) bootstrap.Modal.getOrCreateInstance(m).show();
      const anchor = document.getElementById(h);
      if (anchor && anchor.tagName === 'FORM') { anchor.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'center' }); anchor.querySelector('input,select,textarea')?.focus({ preventScroll: true }); }
    }
  });

  /* Lightweight 2D helix drawn on canvas, used in banners and the auth page. */
  GG.miniHelix = function (canvas, opts = {}) {
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    const colors = ['#0D9488', '#E11D48', '#2563EB', '#D97706'];
    let t = 0, raf;
    const resize = () => { const r = canvas.getBoundingClientRect(); canvas.width = r.width * devicePixelRatio; canvas.height = r.height * devicePixelRatio; };
    resize(); window.addEventListener('resize', resize);
    const draw = () => {
      const w = canvas.width, hgt = canvas.height, dpr = devicePixelRatio;
      ctx.clearRect(0, 0, w, hgt);
      const vertical = opts.vertical !== false;
      const len = vertical ? hgt : w, amp = (vertical ? w : hgt) * (opts.amp || 0.18), mid = (vertical ? w : hgt) * (opts.center || 0.6);
      const step = 22 * dpr;
      for (let s = -step; s < len + step; s += step) {
        const ph = s / (90 * dpr) + t;
        const a = Math.sin(ph) * amp, b = Math.sin(ph + Math.PI) * amp, depth = (Math.cos(ph) + 1) / 2;
        const p1 = vertical ? [mid + a, s] : [s, mid + a], p2 = vertical ? [mid + b, s] : [s, mid + b];
        ctx.strokeStyle = `rgba(203,213,225,${0.12 + depth * 0.25})`; ctx.lineWidth = 1.5 * dpr;
        ctx.beginPath(); ctx.moveTo(...p1); ctx.lineTo(...p2); ctx.stroke();
        const idx = Math.abs(Math.round(s / step)) % 4;
        ctx.fillStyle = colors[idx]; ctx.globalAlpha = 0.45 + depth * 0.55;
        ctx.beginPath(); ctx.arc(...p1, (3 + depth * 3) * dpr, 0, Math.PI * 2); ctx.fill();
        ctx.fillStyle = colors[(idx + 2) % 4]; ctx.globalAlpha = 0.45 + (1 - depth) * 0.55;
        ctx.beginPath(); ctx.arc(...p2, (3 + (1 - depth) * 3) * dpr, 0, Math.PI * 2); ctx.fill();
        ctx.globalAlpha = 1;
      }
      t += 0.012;
      if (!reduceMotion) raf = requestAnimationFrame(draw);
    };
    draw();
    return () => cancelAnimationFrame(raf);
  };
})();
