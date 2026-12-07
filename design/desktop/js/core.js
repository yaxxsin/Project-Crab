/* CrabHub desktop — inti UI: router, tema, toast, drawer, modal. */
(function () {
  const $ = (s, r = document) => r.querySelector(s);
  const TITLES = { beranda: 'Beranda', budidaya: 'Budidaya', pakan: 'Pakan', analitik: 'Analitik', catatan: 'Catatan', profil: 'Profil' };
  const pages = {};

  CH.$ = $;
  CH.esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  /* ---------- router ---------- */
  CH.router = {
    register(id, page) { pages[id] = page; CH.pages[id] = page; },
    go(id) {
      if (location.hash !== '#' + id) { location.hash = id; return; }
      render();
      $('#view').focus({ preventScroll: true }); // render ulang membuang pemicu; jangan biarkan fokus jatuh ke <body>
    }
  };

  function currentId() {
    const id = location.hash.replace('#', '');
    return TITLES[id] ? id : 'beranda';
  }

  function render() {
    if (document.body.classList.contains('is-login')) return; // dashboard digambar setelah masuk
    const id = currentId();
    document.querySelectorAll('#sidebar nav a').forEach((a) => {
      const on = a.dataset.page === id;
      if (on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
    });
    $('#pageTitle').textContent = TITLES[id];
    document.title = 'CrabHub Owner — ' + TITLES[id];
    const view = $('#view');
    view.innerHTML = '';
    const page = pages[id];
    if (page && page.render) { page.render(view); if (CH.charts) CH.charts.fit(view); }
    else view.innerHTML = '<div class="card empty"><b>Segera</b><span>Menu ini belum dibuat.</span></div>';
    view.scrollTop = 0;
    CH.ui.drawer.close(true);
    CH.ui.modal.close(true);
  }
  window.addEventListener('hashchange', render);

  /* ---------- tema ---------- */
  CH.theme = {
    apply(t) {
      document.documentElement.setAttribute('data-theme', t);
      const b = $('#themeToggle');
      if (b) b.setAttribute('aria-pressed', String(t === 'dark'));
    },
    toggle() {
      const next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      CH.theme.apply(next);
      try { localStorage.setItem('crabhub-owner-theme', next); } catch (e) { /* abaikan */ }
      document.dispatchEvent(new CustomEvent('ch:themechange'));
    }
  };

  /* ---------- toast ---------- */
  let toastTimer;
  CH.ui.toast = function (message) {
    const t = $('#toast');
    t.textContent = message;
    t.classList.add('is-visible');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => t.classList.remove('is-visible'), 2600);
  };

  /* ---------- panel (drawer & modal berbagi logika) ---------- */
  function makePanel(rootSel) {
    let trigger = null;
    const root = () => $(rootSel);
    const api = {
      open(title, bodyHtml, trg) {
        const el = root();
        trigger = trg || document.activeElement;
        $('.panel__title', el).textContent = title;
        $('.panel__body', el).innerHTML = bodyHtml;
        el.hidden = false;
        requestAnimationFrame(() => el.classList.add('is-open'));
        document.body.classList.add('no-scroll');
        document.querySelector('.app').inert = true;
        const first = $('.panel__close', el);
        if (first) first.focus();
        return $('.panel__body', el);
      },
      close(silent) {
        const el = root();
        if (el.hidden) return;
        el.classList.remove('is-open');
        el.hidden = true;
        if (!document.querySelector('.panel-layer:not([hidden])')) {
          document.body.classList.remove('no-scroll');
          document.querySelector('.app').inert = false;
        }
        if (!silent && trigger && document.contains(trigger)) trigger.focus();
        trigger = null;
      },
      isOpen() { return !root().hidden; }
    };
    return api;
  }
  CH.ui.drawer = makePanel('#drawer');
  CH.ui.modal = makePanel('#modal');

  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    if (CH.ui.modal.isOpen()) CH.ui.modal.close();
    else if (CH.ui.drawer.isOpen()) CH.ui.drawer.close();
  });
  document.addEventListener('click', (e) => {
    if (e.target.closest('[data-close-panel]')) {
      const layer = e.target.closest('.panel-layer');
      if (layer && layer.id === 'modal') CH.ui.modal.close(); else CH.ui.drawer.close();
    }
  });

  /* ---------- tab (role=tablist) ---------- */
  // Menghubungkan klik + panah kiri/kanan; panel ditemukan lewat aria-controls dalam root.
  CH.ui.wireTabs = function (root, onSelect) {
    const list = root.querySelector('[role=tablist]');
    const tabs = [...list.querySelectorAll('[role=tab]')];
    const show = (t) => {
      tabs.forEach((x) => {
        const on = x === t;
        x.setAttribute('aria-selected', String(on));
        x.tabIndex = on ? 0 : -1;
        root.querySelector('#' + x.getAttribute('aria-controls')).hidden = !on;
      });
      if (onSelect) onSelect(t.id);
    };
    tabs.forEach((t) => t.addEventListener('click', () => show(t)));
    list.addEventListener('keydown', (e) => {
      if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
      const next = tabs[(tabs.indexOf(document.activeElement) + (e.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length];
      next.focus();
      show(next);
    });
    return show;
  };

  /* ---------- batch switcher ---------- */
  function initBatchSelect() {
    const sel = $('#batchSelect');
    sel.innerHTML = CH.data.batches.map((b) => `<option value="${b.id}">${b.id} · ${b.name}</option>`).join('');
    sel.value = CH.store.batchId;
    sel.addEventListener('change', () => {
      CH.store.batchId = sel.value;
      document.dispatchEvent(new CustomEvent('ch:batchchange', { detail: sel.value }));
      render();
    });
  }

  /* ---------- notifikasi & pencarian ---------- */
  function initTopbar() {
    $('#notifBtn').addEventListener('click', (e) => {
      const items = CH.data.alerts.map((a) => `<div class="alert alert--${a.level}"><b>${CH.esc(a.title)}</b><span>${CH.esc(a.detail)}</span></div>`).join('');
      CH.ui.drawer.open('Notifikasi', `<div class="stack">${items}</div>`, e.currentTarget);
    });
    $('#searchInput').addEventListener('keydown', (e) => {
      if (e.key !== 'Enter') return;
      const q = e.target.value.trim().toUpperCase();
      if (!q) return;
      const apt = CH.data.apartments.find((a) => a.code === q || a.code === 'AP-' + q.padStart(4, '0'));
      if (apt && CH.ui.openApartmentDrawer) CH.ui.openApartmentDrawer(apt.code, e.target);
      else CH.ui.toast('Apartemen "' + e.target.value.trim() + '" tidak ditemukan');
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    let t = 'light';
    try { t = localStorage.getItem('crabhub-owner-theme') || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'); } catch (e) { /* abaikan */ }
    CH.theme.apply(t);
    $('#themeToggle').addEventListener('click', CH.theme.toggle);
    $('.skip').addEventListener('click', (e) => { e.preventDefault(); $('#view').focus(); });
    initBatchSelect();
    initTopbar();
    CH.ui.requireLogin(render);
  });
})();
