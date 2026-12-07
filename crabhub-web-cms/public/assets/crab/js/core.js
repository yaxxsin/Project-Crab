/* CrabHub web — inti UI: api, format, tema, toast, drawer, modal, tab, topbar.
   Dipindah dari design/desktop/js/core.js; router #hash diganti halaman server (satu URL per menu). */
(function () {
  const CH = (window.CH = window.CH || {});
  CH.pages = CH.pages || {};
  CH.ui = CH.ui || {};
  CH.data = CH.data || {}; // satu objek, diisi dari /crab/ajax/*; modul halaman menyimpan rujukannya saat dimuat
  CH.store = { batchId: null };
  const $ = (s, r = document) => r.querySelector(s);

  CH.$ = $;
  CH.esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  CH.fmt = {
    idr: (n) => 'Rp ' + Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.'),
    g: (n) => (n == null ? '—' : String(+n).replace('.', ',') + ' g'), // +n: nilai dari server tidak pernah jadi HTML
    pct: (n, d = 1) => n.toFixed(d).replace('.', ',') + '%',
    num: (n) => String(Math.round(n * 100) / 100).replace('.', ',')
  };

  /* ---------- api: semua data halaman lewat /crab/ajax/* ---------- */
  CH.api = async function (path, options = {}) {
    const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(options.headers || {}) };
    let body = options.body;
    if (body && typeof body === 'object' && !(body instanceof FormData)) {
      headers['Content-Type'] = 'application/json';
      body = JSON.stringify(body);
    }
    const csrf = document.querySelector('meta[name="X-CSRF-TOKEN"]');
    if (csrf && options.method && options.method !== 'GET') headers['X-CSRF-TOKEN'] = csrf.content;
    let res;
    try {
      res = await fetch(CH.baseUrl + '/crab/ajax/' + path.replace(/^\//, ''), { ...options, headers, body, credentials: 'same-origin' });
    } catch (e) {
      CH.ui.toast('Tidak dapat terhubung ke server');
      throw e;
    }
    if (res.redirected && /\/login$/.test(res.url)) { location.href = res.url; throw new Error('Sesi berakhir'); }
    const data = (res.headers.get('Content-Type') || '').includes('json') ? await res.json() : null;
    if (!res.ok || data === null) {
      CH.ui.toast((data && data.message) || 'Terjadi kesalahan (' + res.status + ')');
      throw new Error('HTTP ' + res.status);
    }
    return data;
  };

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
    if (!t) return;
    t.textContent = message;
    t.classList.add('is-visible');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => t.classList.remove('is-visible'), 2600);
  };

  /* ---------- panel (drawer & modal berbagi logika) ---------- */
  function makePanel(rootSel) {
    let trigger = null;
    const root = () => $(rootSel);
    return {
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
        if (!el || el.hidden) return;
        el.classList.remove('is-open');
        el.hidden = true;
        if (!document.querySelector('.panel-layer:not([hidden])')) {
          document.body.classList.remove('no-scroll');
          document.querySelector('.app').inert = false;
        }
        if (!silent && trigger && document.contains(trigger)) trigger.focus();
        trigger = null;
      },
      isOpen() { return !!root() && !root().hidden; }
    };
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

  /* ---------- halaman: JS menu mendaftar CH.router.register(id, { needsBatch?, render(view) }) ---------- */
  const currentPage = () => ($('#view') || {}).dataset?.page;
  CH.router = {
    register(id, page) { CH.pages[id] = page; },
    // Tanpa argumen atau id halaman ini: gambar ulang; selain itu pindah halaman.
    go(id = currentPage()) {
      if (id === currentPage()) renderPage();
      else location.href = CH.baseUrl + '/' + id;
    }
  };
  // Hak menu dari server (MenuAccess); hanya untuk menyembunyikan tombol, server tetap memeriksa sendiri.
  CH.auth = {
    isOwner: () => !!CH.user && CH.user.role === 'owner',
    /** can('profil.akun', 'I'): flag R/I/E/D pada id menu fnd_menu. */
    can: (menuId, flag = 'R') => !!CH.user && (CH.user.rights?.[menuId] || '').includes(flag)
  };

  /** Data halaman per batch: GET /crab/ajax/<halaman>?batch=<id>. */
  async function loadPage() {
    const id = currentPage();
    if (!CH.pages[id]) return;
    Object.assign(CH.data, await CH.api(id + '?batch=' + encodeURIComponent(CH.store.batchId || '')));
  }

  function renderPage() {
    const view = $('#view');
    const page = view && CH.pages[view.dataset.page];
    if (!page || !page.render) return; // tanpa modul JS: isi server tetap tampil
    view.innerHTML = '';
    if (page.needsBatch && !CH.data.batches.length) { // tambak baru: batch pertama dibuat di Budidaya
      view.innerHTML = `<div class="card empty"><b>Belum ada batch</b><span>${CH.auth.can('budidaya.batch', 'I') ? `Buat batch pertama di <a href="${CH.baseUrl}/budidaya">Budidaya</a>.` : 'Minta pemilik atau manajer tambak membuat batch pertama.'}</span></div>`;
    } else page.render(view);
    if (CH.charts) CH.charts.fit(view);
    CH.ui.drawer.close(true);
    CH.ui.modal.close(true);
  }

  /** Setelah aksi tulis berhasil: ambil ulang data halaman dari server lalu render. */
  CH.reload = () => loadPage().then(renderPage, () => {});

  /** Aksi tulis: POST/PATCH/DELETE ke /crab/ajax/<path>; sukses → toast pesan server + muat ulang halaman. Gagal → toast (CH.api) dan reject. */
  CH.send = async (method, path, body) => {
    const res = await CH.api(path, { method, body });
    CH.ui.toast(res.message);
    await CH.reload();
    return res;
  };

  /* ---------- topbar: batch, notifikasi, pencarian ---------- */
  async function initTopbar() {
    const sel = $('#batchSelect');
    try {
      const data = await CH.api('shell');
      Object.assign(CH.data, data);
    } catch (e) { return; }
    const badge = $('#catatanBadge');
    badge.textContent = CH.data.pendingReviews;
    badge.hidden = !CH.data.pendingReviews;
    let saved = null;
    try { saved = sessionStorage.getItem('crabhub-batch'); } catch (e) { /* abaikan */ }
    const batches = CH.data.batches;
    CH.store.batchId = batches.some((b) => b.id === saved) ? saved : (batches[0] && batches[0].id);
    sel.innerHTML = batches.map((b) => `<option value="${CH.esc(b.id)}">${CH.esc(b.id)} · ${CH.esc(b.name)}</option>`).join('');
    sel.value = CH.store.batchId;
    sel.addEventListener('change', () => {
      CH.store.batchId = sel.value;
      try { sessionStorage.setItem('crabhub-batch', sel.value); } catch (e) { /* abaikan */ }
      document.dispatchEvent(new CustomEvent('ch:batchchange', { detail: sel.value }));
      loadPage().then(renderPage, () => {});
    });
  }

  function wireTopbar() {
    $('#notifBtn').addEventListener('click', (e) => {
      const items = (CH.data.alerts || []).map((a) => `<div class="alert alert--${CH.esc(a.level)}"><b>${CH.esc(a.title)}</b><span>${CH.esc(a.detail)}</span></div>`).join('');
      CH.ui.drawer.open('Notifikasi', `<div class="stack">${items || '<p>Tidak ada notifikasi.</p>'}</div>`, e.currentTarget);
    });
    $('#searchInput').addEventListener('keydown', async (e) => {
      if (e.key !== 'Enter') return;
      const raw = e.target.value.trim();
      if (!raw) return;
      const q = raw.toUpperCase();
      const code = /^\d+$/.test(q) ? 'AP-' + q.padStart(4, '0') : q;
      // Drawer apartemen milik beranda.js (dimuat di semua halaman); halaman tanpa data apartemen memuatnya dulu.
      if (!CH.data.apartments) {
        try { Object.assign(CH.data, await CH.api('apartments?batch=' + encodeURIComponent(CH.store.batchId || ''))); } catch (err) { return; }
      }
      if (CH.data.apartments.some((a) => a.code === code)) CH.ui.openApartmentDrawer(code, e.target);
      else CH.ui.toast('Apartemen "' + raw + '" tidak ditemukan');
    });
  }

  document.addEventListener('DOMContentLoaded', async () => {
    CH.theme.apply(document.documentElement.getAttribute('data-theme') || 'light');
    const toggle = $('#themeToggle');
    if (toggle) toggle.addEventListener('click', CH.theme.toggle);
    if (!$('.app')) return; // halaman login / error: tanpa shell
    $('.skip').addEventListener('click', (e) => { e.preventDefault(); $('#view').focus(); });
    wireTopbar();
    await initTopbar();
    try { await loadPage(); } catch (e) { return; }
    renderPage();
    const apt = new URLSearchParams(location.search).get('apt'); // dari pindaian label QR: /a/<kode> → /beranda?apt=<kode>
    if (apt && CH.data.apartments && CH.ui.openApartmentDrawer) CH.ui.openApartmentDrawer(apt, $('#view'));
  });
})();
