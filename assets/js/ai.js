/* =====================================================================
   IMFlow AI Assistant – browser side
   Talks only to IMFlow's own api/ai.php (with the CSRF token). No AI
   provider keys or endpoints are ever present in the browser.
   ===================================================================== */
(function () {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const meta = $('#app-meta');
  if (!meta) return;
  const CSRF = meta.dataset.csrf;
  const BASE = meta.dataset.base || '';
  const API = BASE + '/api/ai.php';

  async function post(url, body) {
    const isForm = body instanceof FormData;
    let res;
    try {
      res = await fetch(url, {
        method: 'POST', credentials: 'same-origin',
        headers: Object.assign({ 'X-CSRF-Token': CSRF, 'Accept': 'application/json' }, isForm ? {} : { 'Content-Type': 'application/json' }),
        body: isForm ? body : JSON.stringify(body)
      });
    } catch (e) {
      throw new Error('Could not reach IMFlow. Check your connection and try again.');
    }
    let data = null;
    try { data = await res.json(); } catch (e) { /* not JSON */ }
    if (!data) throw new Error(res.status === 413 ? 'The file is too large for the server.' : 'The server returned an unexpected response (HTTP ' + res.status + ').');
    if (!data.ok) throw new Error(data.error || 'The AI request failed.');
    return data;
  }

  function showError(scope, msg) {
    const box = $('[data-ai-error]', scope) || $('[data-ai-error]');
    if (!box) { window.alert(msg); return; }
    $('div', box).textContent = msg;
    box.hidden = false;
    box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  function busy(btn, on, label) {
    if (!btn) return;
    if (on) {
      btn.dataset.html = btn.innerHTML;
      btn.disabled = true;
      btn.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span>' + (label || 'Working…') + '</span>';
    } else if (btn.dataset.html) {
      btn.disabled = false;
      btn.innerHTML = btn.dataset.html;
    }
  }

  /* ---------- Source picker: show the pane for the chosen source ---------- */
  $$('[data-ai-source]').forEach(r => r.addEventListener('change', () => {
    const form = r.closest('form');
    const val = $('[data-ai-source]:checked', form)?.value;
    $$('[data-ai-pane]', form).forEach(p => {
      const show = p.dataset.aiPane === val || (val !== 'upload' && p.dataset.aiPane === 'versions');
      p.hidden = !show;
    });
  }));

  /* ---------- Selects that reload the page with a new parameter ---------- */
  $$('[data-autosubmit-nav]').forEach(sel => sel.addEventListener('change', () => {
    const p = sel.dataset.param || 'assignment';
    location.href = sel.dataset.autosubmitNav + '?' + encodeURIComponent(p) + '=' + encodeURIComponent(sel.value);
  }));

  /* ---------- AI forms (analyze, writing, evaluate, revision, verify, insights) ---------- */
  $$('form[data-ai-form]').forEach(form => form.addEventListener('submit', async ev => {
    ev.preventDefault();
    const btn = $('[data-ai-submit]', form);
    const err = $('[data-ai-error]', form) || $('[data-ai-error]');
    if (err) err.hidden = true;
    const consent = $('input[name="confirm"][type="checkbox"]', form);
    if (consent && !consent.disabled && !consent.checked) { showError(form, 'Please confirm that this material may be sent to the AI provider.'); consent.focus(); return; }
    const src = $('[data-ai-source]:checked', form)?.value;
    if (src === 'upload') {
      const f = $('input[type="file"]', form);
      if (f && !f.files.length) { showError(form, 'Choose a PDF or DOCX file to upload.'); return; }
    }
    if (src === 'text') {
      const t = $('textarea[name="text"]', form);
      if (t && t.value.trim().length < 40) { showError(form, 'Paste at least a few sentences (40 characters or more).'); return; }
    }
    const wait = $('[data-ai-wait]', form);
    busy(btn, true, 'Working…');
    if (wait) wait.hidden = false;
    form.dispatchEvent(new CustomEvent('ai:start'));
    try {
      const data = await post(form.dataset.aiForm, new FormData(form));
      form.dispatchEvent(new CustomEvent('ai:done'));
      if (data.redirect) { location.href = data.redirect; return; }
      location.reload();
    } catch (e) {
      form.dispatchEvent(new CustomEvent('ai:fail'));
      showError(form, e.message);
      busy(btn, false);
      if (wait) wait.hidden = true;
    }
  }));

  /* ---------- Suggestion decisions ---------- */
  function updateSummary() {
    const box = $('[data-sugg-summary]');
    if (!box) return;
    const all = $$('[data-sugg]');
    const n = st => all.filter(c => c.dataset.status === st).length;
    box.innerHTML = '<b>' + (n('accepted') + n('modified')) + '</b> accepted · <b>' + n('rejected') + '</b> rejected · <b>' + n('pending') + '</b> to review';
  }
  function applyState(card, s) {
    card.dataset.status = s.status;
    card.className = 'ai-sugg is-' + s.status;
    const badge = $('[data-sugg-status]', card);
    const tones = { accepted: 'success', modified: 'info', rejected: 'secondary', pending: 'purple' };
    badge.className = 'status-badge tone-' + tones[s.status];
    badge.textContent = s.status.charAt(0).toUpperCase() + s.status.slice(1);
    const fin = $('.ai-final', card);
    if (fin) { fin.hidden = s.status !== 'modified'; $('[data-final-text]', fin).textContent = s.final_text || ''; }
    const undo = $('[data-sugg-action="reset"]', card);
    if (undo) undo.hidden = s.status === 'pending';
    $('.ai-edit-box', card).hidden = true;
    updateSummary();
  }
  document.addEventListener('click', async ev => {
    const b = ev.target.closest('[data-sugg-action]');
    if (!b) return;
    const card = b.closest('[data-sugg]');
    const act = b.dataset.suggAction;
    const editBox = $('.ai-edit-box', card);
    if (act === 'edit') { editBox.hidden = false; $('textarea', editBox).focus(); return; }
    if (act === 'cancel-edit') { editBox.hidden = true; return; }
    const decision = act === 'save-edit' ? 'modify' : act;
    const body = { id: card.dataset.sugg, decision };
    if (decision === 'modify') body.text = $('textarea', editBox).value;
    b.disabled = true;
    try {
      const data = await post(API + '?action=suggestion', body);
      applyState(card, data.suggestion);
    } catch (e) {
      window.alert(e.message);
    } finally {
      b.disabled = false;
    }
  });

  /* ---------- Filter chips on result pages ---------- */
  $$('[data-ai-filter]').forEach(bar => bar.addEventListener('click', ev => {
    const chip = ev.target.closest('[data-filter]');
    if (!chip) return;
    $$('[data-filter]', bar).forEach(c => c.classList.toggle('on', c === chip));
    const f = chip.dataset.filter;
    $$('[data-cat]').forEach(el => { el.hidden = f !== '' && el.dataset.cat !== f; });
  }));

  /* ---------- Copy accepted evaluation suggestions into the review draft ---------- */
  $$('[data-ai-apply-review]').forEach(btn => btn.addEventListener('click', async () => {
    busy(btn, true, 'Copying…');
    try {
      const data = await post(API + '?action=apply_review', { analysis_id: btn.dataset.aiApplyReview });
      location.href = data.redirect;
    } catch (e) {
      showError(btn.parentElement, e.message);
      busy(btn, false);
    }
  }));

  /* ---------- Chatbot (widget and full page) ---------- */
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  function initChat(root) {
    const log = $('[data-chat-log]', root);
    const form = $('[data-chat-form]', root);
    const ta = $('textarea', form);
    const isWidget = root.hasAttribute('data-widget');
    const key = 'imflow.chat.' + BASE;
    let conv = root.dataset.conversation || (isWidget ? sessionStorage.getItem(key) : null) || '';

    const add = (who, html, sources) => {
      const m = document.createElement('div');
      m.className = 'ai-msg ' + who;
      m.innerHTML = '<div class="bubble">' + html + '</div>' + (who === 'bot' && sources !== undefined
        ? '<div class="meta"><span class="ai-label"><i class="bi bi-stars"></i>AI suggestion</span>' + (sources || []).map((s, i) => '<span class="src">S' + (i + 1) + ' · ' + esc(s.title) + '</span>').join('') + '</div>' : '');
      log.appendChild(m);
      log.scrollTop = log.scrollHeight;
      return m;
    };
    log.scrollTop = log.scrollHeight;

    async function send(text) {
      text = text.trim();
      if (!text) return;
      const sug = $('[data-chat-suggest]', root);
      if (sug) sug.hidden = true;
      add('me', esc(text).replace(/\n/g, '<br>'));
      ta.value = '';
      ta.style.height = '';
      const typing = add('bot', '<span class="typing"><i></i><i></i><i></i></span>');
      $('button[type="submit"]', form).disabled = true;
      try {
        const d = await post(API + '?action=chat', { message: text, conversation: conv });
        conv = d.conversation;
        if (isWidget) sessionStorage.setItem(key, conv);
        typing.remove();
        add('bot', esc(d.answer).replace(/\n/g, '<br>'), d.sources);
      } catch (e) {
        typing.remove();
        add('bot err', esc(e.message));
      } finally {
        $('button[type="submit"]', form).disabled = false;
        ta.focus();
      }
    }
    form.addEventListener('submit', ev => { ev.preventDefault(); send(ta.value); });
    ta.addEventListener('keydown', ev => { if (ev.key === 'Enter' && !ev.shiftKey) { ev.preventDefault(); send(ta.value); } });
    ta.addEventListener('input', () => { ta.style.height = 'auto'; ta.style.height = Math.min(ta.scrollHeight, 140) + 'px'; });
    $$('[data-chat-q]', root).forEach(b => b.addEventListener('click', () => send(b.textContent)));
    const nw = $('[data-chat-new]', root);
    if (nw) nw.addEventListener('click', () => {
      conv = '';
      sessionStorage.removeItem(key);
      $$('.ai-msg', log).slice(1).forEach(m => m.remove());
    });
  }
  $$('[data-chat]').forEach(initChat);

  const fab = $('[data-chat-open]');
  const panel = $('#aiChatPanel');
  if (fab && panel) {
    const toggle = open => {
      panel.hidden = !open;
      fab.setAttribute('aria-expanded', String(open));
      fab.classList.toggle('open', open);
      if (open) $('textarea', panel).focus();
    };
    fab.addEventListener('click', () => toggle(panel.hidden));
    $('[data-chat-close]', panel).addEventListener('click', () => { toggle(false); fab.focus(); });
    document.addEventListener('keydown', ev => { if (ev.key === 'Escape' && !panel.hidden) { toggle(false); fab.focus(); } });
  }

  /* ---------- AI Document Analyzer: BISU template lookup, options, progress ---------- */
  const az = $('form[data-analyzer]');
  if (az) {
    const typeSel = $('#materialType', az);
    const fileSel = $('#fileId', az);
    const box = $('[data-template-box]', az);
    const reqBox = $('[data-template-reqs]', az);
    const reqBtn = $('[data-toggle-reqs]', az);
    const compare = $('#optCompare', az);
    const aiOpt = $('#optAi', az);
    const writingOpt = $('#optWriting', az);
    const consent = $('input[name="confirm"][type="checkbox"]', az);
    const btnLabel = $('[data-ai-submit] span', az);
    let available = false;
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const source = () => $('[data-ai-source]:checked', az)?.value;

    function syncOptions() {
      const cmp = available && compare.checked;
      compare.disabled = !available;
      if (!available) compare.checked = false;
      aiOpt.disabled = !cmp;
      writingOpt.disabled = writingOpt.dataset.locked === '1' || !cmp || !aiOpt.checked;
      if (consent) consent.disabled = cmp && !aiOpt.checked;
      az.dataset.aiForm = API + '?action=' + (cmp ? 'compare' : 'analyze');
      if (btnLabel) btnLabel.textContent = cmp ? 'Analyze Document' : 'Analyze Document (general analysis)';
      $$('[data-stage-ai]', az).forEach(li => li.hidden = cmp && !aiOpt.checked);
      $$('[data-stage-rules]', az).forEach(li => li.hidden = !cmp);
    }

    function render(t) {
      available = !!(t && t.available);
      if (!t || !t.available) {
        box.innerHTML = '<div class="tpl-unavailable"><i class="bi bi-info-circle"></i><div><b>BISU template comparison is currently unavailable.</b><br>' +
          esc(t && t.message ? t.message : 'Select the material type.') + '</div></div>';
        reqBox.innerHTML = '';
        reqBtn.hidden = true;
        reqBox.hidden = true;
      } else {
        box.innerHTML = '<div class="tpl-card' + (t.is_demo ? ' is-demo' : '') + '"><div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">' +
          '<div><span class="small text-muted d-block">Applicable template for ' + esc(t.material_type) + '</span><b>' + esc(t.template) + '</b>' +
          '<span class="d-block small">Version <b>' + esc(t.version) + '</b>' + (t.published_at ? ' · published ' + esc(t.published_at) : '') + (t.reference ? ' · ' + esc(t.reference) : '') + '</span></div>' +
          (t.is_demo ? '<span class="status-badge tone-warning"><i class="bi bi-cone-striped"></i>Demonstration data</span>' : '<span class="status-badge tone-success"><i class="bi bi-patch-check"></i>Official template</span>') + '</div>' +
          (t.is_demo ? '<p class="small mb-0 mt-2 text-warning-emphasis"><i class="bi bi-exclamation-triangle me-1"></i>Placeholder requirements for trying the feature. They are not official BISU standards, and results do not show BISU compliance.</p>' : '') +
          (t.file_url ? '<a class="small d-inline-block mt-2" href="' + esc(t.file_url) + '"><i class="bi bi-download me-1"></i>Download the template file</a>' : '') + '</div>';
        let html = '<div class="tpl-reqs">', cat = null;
        t.requirements.forEach(r => {
          if (r.category !== cat) { if (cat !== null) html += '</ul>'; cat = r.category; html += '<h4>' + esc(cat) + '</h4><ul>'; }
          html += '<li><b>' + esc(r.name) + '</b>' + (r.required ? '' : ' <span class="chip">Optional</span>') + '<span class="d-block small text-muted">' + esc(r.expected) + '</span><span class="d-block small tpl-how">' + esc(r.how) + '</span></li>';
        });
        reqBox.innerHTML = html + '</ul></div>';
        reqBtn.hidden = false;
      }
      syncOptions();
    }

    async function lookup() {
      const body = {};
      if (source() === 'file' && fileSel && fileSel.value) {
        const opt = fileSel.selectedOptions[0];
        if (opt && opt.dataset.type && typeSel.dataset.userSet !== '1') typeSel.value = opt.dataset.type;
      }
      body.material_type_id = typeSel.value || '';
      if (!body.material_type_id) { render(null); return; }
      box.innerHTML = '<div class="small text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Finding the applicable BISU template…</div>';
      try { render((await post(API + '?action=template_for_type', body)).template); }
      catch (e) { box.innerHTML = '<div class="text-danger small">' + esc(e.message) + '</div>'; available = false; syncOptions(); }
    }

    typeSel.addEventListener('change', () => { typeSel.dataset.userSet = '1'; lookup(); });
    if (fileSel) fileSel.addEventListener('change', () => { typeSel.dataset.userSet = '0'; lookup(); });
    $$('[data-ai-source]', az).forEach(r => r.addEventListener('change', () => { $$('[data-upload-only]', az).forEach(x => x.hidden = source() !== 'upload'); lookup(); }));
    [compare, aiOpt].forEach(c => c.addEventListener('change', syncOptions));
    reqBtn.addEventListener('click', () => {
      reqBox.hidden = !reqBox.hidden;
      reqBtn.setAttribute('aria-expanded', String(!reqBox.hidden));
      $('span', reqBtn).textContent = reqBox.hidden ? 'View template requirements' : 'Hide template requirements';
    });

    // Progress indicator: stages advance while the server works, and complete on the answer
    const prog = $('[data-progress]', az);
    let timer = null;
    az.addEventListener('ai:start', () => {
      const stages = $$('[data-stage]', prog).filter(li => !li.hidden);
      stages.forEach(li => li.className = '');
      prog.hidden = false;
      let i = 0;
      const step = () => { stages.forEach((li, k) => li.className = k < i ? 'done' : (k === i ? 'active' : '')); };
      step();
      timer = setInterval(() => { if (i < stages.length - 1) { i++; step(); } }, 2500);
    });
    az.addEventListener('ai:done', () => { clearInterval(timer); $$('[data-stage]', prog).forEach(li => li.className = 'done'); });
    az.addEventListener('ai:fail', () => { clearInterval(timer); prog.hidden = true; });
    $$('[data-upload-only]', az).forEach(x => x.hidden = source() !== 'upload');
    lookup();
  }

  /* ---------- Report page: print / save as PDF, finding filters ---------- */
  $$('[data-print]').forEach(b => b.addEventListener('click', () => window.print()));
  $$('[data-finding-filter]').forEach(b => b.addEventListener('click', () => {
    const v = b.dataset.findingFilter;
    $$('[data-finding-filter]').forEach(x => x.classList.toggle('active', x === b));
    $$('[data-finding]').forEach(r => { r.hidden = v !== 'all' && r.dataset.finding !== v; });
    $$('[data-finding-group]').forEach(g => { g.hidden = !$$('[data-finding]', g).some(r => !r.hidden); });
  }));

  /* ---------- Template editor: show the parameter fields of the chosen check type ---------- */
  $$('[data-req-form]').forEach(f => {
    const sel = $('select[name="check_type"]', f);
    const cat = $('select[name="category"]', f);
    const sync = () => {
      const opt = sel.selectedOptions[0];
      const fields = (opt?.dataset.fields || '').split(',');
      $$('[data-param]', f).forEach(p => { p.hidden = !fields.includes(p.dataset.param); });
      const help = $('[data-check-help]', f);
      if (help) help.textContent = opt?.dataset.help || '';
    };
    sel.addEventListener('change', () => { if (cat && !f.dataset.editing) cat.value = sel.selectedOptions[0]?.dataset.category || cat.value; sync(); });
    sync();
  });
})();
