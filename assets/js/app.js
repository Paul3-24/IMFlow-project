/* =====================================================================
   IMFlow front-end behaviour (no inline scripts – CSP friendly)
   ===================================================================== */
(function () {
  'use strict';

  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const meta = $('#app-meta');
  const CSRF = meta ? meta.dataset.csrf : ($('input[name=_csrf]') || {}).value;
  const BASE = meta ? meta.dataset.base : (document.body.dataset.base || '');

  /* ---------- Sidebar ---------- */
  $$('[data-sidebar-toggle]').forEach(btn => btn.addEventListener('click', () => {
    if (window.innerWidth < 992) {
      document.body.classList.toggle('sb-open');
    } else {
      document.body.classList.toggle('sb-collapsed');
      try { localStorage.setItem('imflow.sb', document.body.classList.contains('sb-collapsed') ? 'collapsed' : 'open'); } catch (e) {}
    }
  }));
  $$('[data-sidebar-close]').forEach(el => el.addEventListener('click', () => document.body.classList.remove('sb-open')));
  document.addEventListener('keydown', e => { if (e.key === 'Escape') document.body.classList.remove('sb-open'); });

  /* ---------- Password visibility ---------- */
  $$('[data-pw-toggle]').forEach(btn => btn.addEventListener('click', () => {
    const input = document.getElementById(btn.dataset.pwToggle);
    if (!input) return;
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.setAttribute('aria-pressed', String(show));
    btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    btn.innerHTML = '<i class="bi bi-' + (show ? 'eye-slash' : 'eye') + '"></i>';
    input.focus();
  }));

  /* ---------- Password strength meter ---------- */
  $$('[data-pw-meter]').forEach(input => {
    const bar = document.getElementById(input.dataset.pwMeter);
    const label = document.getElementById(input.dataset.pwMeter + '-label');
    const update = () => {
      const v = input.value;
      let s = 0;
      if (v.length >= 8) s++;
      if (/[A-Z]/.test(v) && /[a-z]/.test(v)) s++;
      if (/\d/.test(v)) s++;
      if (/[^A-Za-z0-9]/.test(v) || v.length >= 12) s++;
      const colors = ['#D64545', '#D64545', '#B7791F', '#2F74D0', '#1E9E6A'];
      const names = ['Too weak', 'Weak', 'Fair', 'Good', 'Strong'];
      bar.style.width = (v ? Math.max(1, s) * 25 : 0) + '%';
      bar.style.background = colors[s];
      if (label) label.textContent = v ? names[s] : '';
    };
    input.addEventListener('input', update);
    update();
  });

  /* ---------- Client-side validation (server validates too) ---------- */
  const messageFor = (el) => {
    const v = el.validity;
    const name = (el.dataset.label || (el.labels && el.labels[0] ? el.labels[0].textContent.replace('*', '').trim() : 'This field'));
    if (v.valueMissing) return el.type === 'checkbox' ? 'Please confirm to continue.' : (el.type === 'file' ? 'Please attach a file.' : name + ' is required.');
    if (v.typeMismatch && el.type === 'email') return 'Enter a valid email address.';
    if (v.tooShort) return name + ' must be at least ' + el.minLength + ' characters.';
    if (v.tooLong) return name + ' must be at most ' + el.maxLength + ' characters.';
    if (v.patternMismatch) return el.dataset.patternMsg || 'Please match the requested format.';
    if (v.customError) return el.validationMessage;
    return el.validationMessage;
  };
  const showError = (el) => {
    const wrap = el.closest('.field') || el.parentElement;
    let fb = wrap.querySelector('.invalid-feedback.js');
    if (el.checkValidity()) {
      el.classList.remove('is-invalid');
      const dz = el.closest('.dropzone'); if (dz) dz.classList.remove('is-invalid');
      if (fb) fb.remove();
      return true;
    }
    el.classList.add('is-invalid');
    const dz = el.closest('.dropzone'); if (dz) dz.classList.add('is-invalid');
    if (!fb) {
      // remove server-side message for this field to avoid duplicates
      const srv = wrap.querySelector('.invalid-feedback:not(.js)'); if (srv) srv.remove();
      fb = document.createElement('div');
      fb.className = 'invalid-feedback js d-block';
      wrap.appendChild(fb);
    }
    fb.textContent = messageFor(el);
    return false;
  };
  $$('form[data-validate]').forEach(form => {
    form.setAttribute('novalidate', '');
    const fields = $$('input, select, textarea', form).filter(el => !['hidden', 'submit', 'button'].includes(el.type));
    fields.forEach(el => {
      el.addEventListener('blur', () => { if (el.value || el.classList.contains('is-invalid')) showError(el); });
      el.addEventListener('input', () => { if (el.classList.contains('is-invalid')) showError(el); });
      el.addEventListener('change', () => { if (el.classList.contains('is-invalid') || el.type === 'checkbox' || el.type === 'file') showError(el); });
    });
    // confirm password
    const pw = $('[data-match]', form);
    if (pw) {
      const target = document.getElementById(pw.dataset.match);
      const check = () => pw.setCustomValidity(pw.value && target.value !== pw.value ? 'Passwords do not match.' : '');
      pw.addEventListener('input', check); target.addEventListener('input', check);
    }
    form.addEventListener('submit', e => {
      if (e.submitter && e.submitter.hasAttribute('formnovalidate')) return;
      let ok = true, first = null;
      fields.forEach(el => { if (!showError(el)) { ok = false; first = first || el; } });
      if (!ok) {
        e.preventDefault();
        first.focus({ preventScroll: true });
        first.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return;
      }
      const needsConfirm = (form.dataset.confirm || (e.submitter && e.submitter.dataset.confirm)) && form.dataset.confirmed !== '1';
      const btn = form.querySelector('[type=submit][data-loading]') || (e.submitter && e.submitter.dataset.loading !== undefined ? e.submitter : null);
      if (btn && !needsConfirm) {
        setTimeout(() => { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> ' + (btn.dataset.loading || 'Please wait…'); }, 0);
      }
    });
  });

  /* ---------- Dropzones ---------- */
  $$('.dropzone').forEach(dz => {
    const input = $('input[type=file]', dz);
    const list = document.getElementById(dz.dataset.list);
    const maxMb = parseFloat(dz.dataset.maxMb || '20');
    const maxCount = parseInt(dz.dataset.maxCount || '0', 10);
    const exts = (dz.dataset.ext || '').split(',').filter(Boolean);
    const render = () => {
      if (!list) return;
      list.innerHTML = '';
      let err = '';
      Array.from(input.files).forEach(f => {
        const ext = f.name.split('.').pop().toLowerCase();
        const bad = (exts.length && !exts.includes(ext)) ? 'type not allowed' : (f.size > maxMb * 1048576 ? 'over ' + maxMb + ' MB' : '');
        if (bad) err = f.name + ': ' + bad;
        const li = document.createElement('li');
        li.innerHTML = '<i class="bi bi-' + (bad ? 'x-circle text-danger' : 'check-circle text-success') + '"></i>';
        const span = document.createElement('span');
        span.textContent = f.name + ' · ' + (f.size / 1048576).toFixed(2) + ' MB' + (bad ? ' — ' + bad : '');
        li.appendChild(span);
        list.appendChild(li);
      });
      if (!err && maxCount && input.files.length > maxCount) err = 'Attach at most ' + maxCount + ' files.';
      input.setCustomValidity(err);
    };
    input.addEventListener('change', render);
    ['dragenter', 'dragover'].forEach(ev => dz.addEventListener(ev, () => dz.classList.add('drag')));
    ['dragleave', 'drop'].forEach(ev => dz.addEventListener(ev, () => dz.classList.remove('drag')));
  });

  /* ---------- Demo account quick fill ---------- */
  $$('[data-demo-login]').forEach(btn => btn.addEventListener('click', () => {
    const id = $('#identifier'), pw = $('#password');
    if (id && pw) { id.value = btn.dataset.demoLogin; pw.value = btn.dataset.demoPw; pw.focus(); }
  }));

  /* ---------- Confirm before destructive / irreversible actions ---------- */
  let confirmModal = null;
  const confirmEl = $('#confirmModal');
  document.addEventListener('submit', e => {
    const form = e.target;
    if (e.defaultPrevented) return;
    const msg = form.dataset.confirm || (e.submitter && e.submitter.dataset.confirm);
    if (!msg || form.dataset.confirmed === '1') return;
    e.preventDefault();
    if (!confirmEl || !window.bootstrap) { form.dataset.confirmed = '1'; form.requestSubmit(e.submitter); return; }
    confirmModal = confirmModal || new bootstrap.Modal(confirmEl);
    $('[data-confirm-text]', confirmEl).textContent = msg;
    const ok = $('[data-confirm-ok]', confirmEl);
    const fresh = ok.cloneNode(true); ok.replaceWith(fresh);
    fresh.addEventListener('click', () => {
      confirmModal.hide();
      form.dataset.confirmed = '1';
      if (e.submitter && e.submitter.name) {
        const h = document.createElement('input'); h.type = 'hidden'; h.name = e.submitter.name; h.value = e.submitter.value; form.appendChild(h);
      }
      form.submit();
    });
    confirmModal.show();
  });

  /* ---------- Notifications ---------- */
  const api = (path, body) => fetch(BASE + '/api/' + path, {
    method: body ? 'POST' : 'GET',
    headers: Object.assign({ 'Accept': 'application/json' }, body ? { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF } : {}),
    body: body ? JSON.stringify(body) : undefined,
    credentials: 'same-origin'
  }).then(r => r.json());

  $$('[data-mark-all-read]').forEach(btn => btn.addEventListener('click', () => {
    api('notifications.php', { action: 'mark_all_read' }).then(res => {
      if (!res.ok) return;
      $$('.notif-item.unread').forEach(n => n.classList.remove('unread'));
      $$('[data-unread-count]').forEach(n => n.remove());
      btn.remove();
    });
  }));

  // Poll unread count every 60s
  const bell = $('.app-topbar [aria-label^="Notifications"]');
  if (bell) {
    setInterval(() => {
      if (document.hidden) return;
      api('notifications.php?count=1').then(res => {
        if (!res.ok) return;
        let dot = $('[data-unread-count]', bell);
        if (res.unread > 0) {
          if (!dot) { dot = document.createElement('span'); dot.className = 'dot'; dot.dataset.unreadCount = ''; bell.appendChild(dot); }
          dot.textContent = res.unread > 99 ? '99+' : res.unread;
        } else if (dot) dot.remove();
      }).catch(() => {});
    }, 60000);
  }

  /* ---------- Version diff toggle ---------- */
  $$('[data-only-changes]').forEach(sw => sw.addEventListener('change', () => {
    $$('#diffBox .same').forEach(d => { d.hidden = sw.checked; });
  }));

  /* ---------- Auto-submit filters ---------- */
  $$('form[data-autosubmit] select, form[data-autosubmit] input[type=checkbox]').forEach(s => s.addEventListener('change', () => s.form.submit()));

  /* ---------- Landing: active nav on scroll ---------- */
  const lpLinks = $$('.lp-nav .nav-link[href^="#"]');
  if (lpLinks.length && 'IntersectionObserver' in window) {
    const map = new Map(lpLinks.map(a => [a.getAttribute('href').slice(1), a]));
    const io = new IntersectionObserver(entries => entries.forEach(en => {
      if (en.isIntersecting) { lpLinks.forEach(a => a.classList.remove('active')); const a = map.get(en.target.id); if (a) a.classList.add('active'); }
    }), { rootMargin: '-45% 0px -50% 0px' });
    map.forEach((_, id) => { const s = document.getElementById(id); if (s) io.observe(s); });
    lpLinks.forEach(a => a.addEventListener('click', () => { const c = $('.lp-nav .navbar-collapse.show'); if (c && window.bootstrap) bootstrap.Collapse.getOrCreateInstance(c).hide(); }));
  }

  /* ---------- Count-up numbers ---------- */
  $$('[data-count]').forEach(el => {
    const end = parseInt(el.dataset.count, 10) || 0;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || end === 0) { el.textContent = end.toLocaleString(); return; }
    const io = new IntersectionObserver(([en]) => {
      if (!en.isIntersecting) return; io.disconnect();
      const t0 = performance.now();
      const step = t => { const p = Math.min(1, (t - t0) / 900); el.textContent = Math.round(end * (1 - Math.pow(1 - p, 3))).toLocaleString(); if (p < 1) requestAnimationFrame(step); };
      requestAnimationFrame(step);
    });
    io.observe(el);
  });

  /* ---------- Charts ---------- */
  if (window.Chart) {
    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.color = '#778096';
    Chart.defaults.borderColor = '#E3E6EE';
    Chart.defaults.plugins.legend.labels.usePointStyle = true;
    Chart.defaults.plugins.legend.labels.boxWidth = 8;
    Chart.defaults.plugins.tooltip.backgroundColor = '#0B1738';
    Chart.defaults.plugins.tooltip.padding = 10;
    Chart.defaults.plugins.tooltip.cornerRadius = 8;
    const PALETTE = ['#7955D9', '#0B1738', '#2F74D0', '#1E9E6A', '#B7791F', '#D64545', '#9675EB', '#6B7A99', '#3FB7C6', '#C9A7F5'];
    $$('canvas[data-chart]').forEach(cv => {
      const src = document.getElementById(cv.dataset.chart);
      if (!src) return;
      const cfg = JSON.parse(src.textContent);
      const isRound = cfg.type === 'doughnut' || cfg.type === 'pie';
      cfg.data.datasets.forEach((ds, i) => {
        if (isRound) {
          ds.backgroundColor = ds.backgroundColor || cfg.data.labels.map((_, j) => PALETTE[j % PALETTE.length]);
          ds.borderWidth = 2; ds.borderColor = '#fff'; ds.hoverOffset = 6;
        } else {
          const c = ds.color || PALETTE[i % PALETTE.length];
          ds.backgroundColor = ds.backgroundColor || (cfg.type === 'line' ? c + '22' : c);
          ds.borderColor = ds.borderColor || c;
          if (cfg.type === 'bar') { ds.borderRadius = 6; ds.maxBarThickness = 34; }
          if (cfg.type === 'line') { ds.tension = .35; ds.fill = ds.fill !== undefined ? ds.fill : true; ds.pointRadius = 3; ds.pointBackgroundColor = c; ds.borderWidth = 2.5; }
        }
      });
      cfg.options = Object.assign({ responsive: true, maintainAspectRatio: false }, cfg.options || {});
      if (isRound) {
        cfg.options.cutout = cfg.options.cutout || '68%';
        cfg.options.plugins = Object.assign({ legend: { position: 'bottom' } }, cfg.options.plugins || {});
      } else {
        cfg.options.scales = cfg.options.scales || {
          x: { grid: { display: false }, stacked: !!cfg.stacked },
          y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#EEF0F5' }, border: { display: false }, stacked: !!cfg.stacked }
        };
        cfg.options.plugins = Object.assign({ legend: { display: cfg.data.datasets.length > 1, position: 'bottom' } }, cfg.options.plugins || {});
      }
      new Chart(cv, cfg);
    });
  }

  /* ---------- Bootstrap tooltips ---------- */
  if (window.bootstrap) $$('[data-bs-toggle="tooltip"]').forEach(el => new bootstrap.Tooltip(el));
})();
