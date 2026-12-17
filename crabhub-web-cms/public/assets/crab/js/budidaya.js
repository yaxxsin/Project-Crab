/* CrabHub web (dari design/desktop/js) — menu Budidaya (F-13, F-15, F-18) */
(function () {
  const { data, fmt, esc } = CH;
  const STATUSES = ['terisi', 'kosong', 'siap panen', 'perlu cek'];

  /** Validasi form batch (sama dengan Budidaya\Batch::create/schedule). name: 1–150 karakter; days: bilangan bulat 15–60; harga bibit ≥ 0 boleh kosong. */
  function validateBatchForm(input) {
    const errors = {};
    const intIn = (v, lo, hi) => {
      const s = String(v == null ? '' : v).trim();
      if (!/^\d+$/.test(s)) return null;
      const n = parseInt(s, 10);
      return n >= lo && n <= hi ? n : null;
    };
    const name = String(input.name == null ? '' : input.name).trim();
    if (!name || name.length > 150) errors.name = 'Nama batch 1–150 karakter.';
    if (intIn(input.days, 15, 60) == null) errors.days = 'Masa pembesaran 15–60 hari.';
    const cost = String(input.seedCost == null ? '' : input.seedCost).trim();
    if (cost !== '' && !(/^\d+(\.\d+)?$/.test(cost) && +cost <= 1000000)) errors.seedCost = 'Harga bibit angka 0–1.000.000.';
    if ('feedTime' in input && input.feedTime && !/^([01]\d|2[0-3]):[0-5]\d$/.test(input.feedTime)) errors.feedTime = 'Jam pakan HH:MM.';
    return { ok: Object.keys(errors).length === 0, errors };
  }
  window.validateBatchForm = validateBatchForm;
  CH.validateBatchForm = validateBatchForm;

  /* ---------- tabel apartemen ---------- */
  const cmp = (key, dir) => (a, b) => {
    const x = a[key], y = b[key];
    if (x == null && y == null) return 0;
    if (x == null) return 1;   // nilai kosong selalu di akhir
    if (y == null) return -1;
    return (x - y) * dir;
  };

  function aptTable(host) {
    const st = { rack: 'all', status: 'all', key: null, dir: 1 };
    const sortBtn = (key, label) => `<button class="th-sort" data-sort="${key}" aria-pressed="${st.key === key}">${label}<svg class="icon"><use href="#i-sort"/></svg></button>`;

    function draw() {
      let rows = data.apartments.filter((a) => (st.rack === 'all' || a.rack === st.rack) && (st.status === 'all' || a.status === st.status));
      if (st.key) rows = rows.slice().sort(cmp(st.key, st.dir));
      const body = rows.length
        ? rows.map((a) => `<tr data-row="${esc(a.code)}" tabindex="0"><td class="mono">${esc(a.code)}</td><td>Rak ${esc(a.rack)}</td><td>${CH.ui.statusPill(a.status)}</td><td class="num">${fmt.g(a.weightG)}</td><td class="num">${a.day == null ? '—' : esc(a.day)}</td><td>${esc(a.lastFeed || '—')}</td><td>${esc(a.lastWaterCheck || '—')}</td></tr>`).join('')
        : '';
      host.innerHTML = `
        <div class="toolbar">
          <div class="row row--wrap" role="group" aria-label="Filter rak">
            <button class="chip" data-rack="all" aria-pressed="${st.rack === 'all'}">Semua rak</button>
            ${CH.racks().map((r) => `<button class="chip" data-rack="${esc(r)}" aria-pressed="${st.rack === r}">Rak ${esc(r)}</button>`).join('')}
          </div>
          <label class="field" style="margin-left:auto"><span class="sr">Status</span>
            <select class="select" data-status aria-label="Filter status"><option value="all">Semua status</option>${STATUSES.map((s) => `<option value="${s}"${st.status === s ? ' selected' : ''}>${CH.ui.statusLabel[s]}</option>`).join('')}</select></label>
          <span class="count mono">${rows.length} apartemen</span>
        </div>
        ${rows.length
          ? `<div class="table-wrap table-scroll"><table class="table"><thead><tr><th>Kode</th><th>Rak</th><th>Status</th><th class="num">${sortBtn('weightG', 'Bobot')}</th><th class="num">${sortBtn('day', 'Hari ke-')}</th><th>Pakan terakhir</th><th>Cek air</th></tr></thead><tbody>${body}</tbody></table></div>`
          : `<div class="empty"><b>Tidak ada apartemen yang cocok</b><span>Ubah filter atau kembali ke semua apartemen.</span><button class="btn btn--sm" data-reset>Reset filter</button></div>`}`;
    }
    draw();
    host.addEventListener('click', (e) => {
      const chip = e.target.closest('[data-rack]');
      const sort = e.target.closest('[data-sort]');
      const row = e.target.closest('[data-row]');
      if (chip) { st.rack = chip.dataset.rack; draw(); }
      else if (sort) { const k = sort.dataset.sort; st.dir = st.key === k ? -st.dir : 1; st.key = k; draw(); }
      else if (e.target.closest('[data-reset]')) { st.rack = 'all'; st.status = 'all'; draw(); }
      else if (row) CH.ui.openApartmentDrawer(row.dataset.row, row);
    });
    host.addEventListener('change', (e) => { if (e.target.matches('[data-status]')) { st.status = e.target.value; draw(); } });
    host.addEventListener('keydown', (e) => {
      const row = e.target.closest('[data-row]');
      if (row && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); CH.ui.openApartmentDrawer(row.dataset.row, row); }
    });
  }

  /* ---------- cetak QR (K-11): label dari server, cetak lewat dialog cetak browser ---------- */
  const labelHtml = (l) => `<div class="qr-label"><img class="qr" src="${esc(l.src)}" alt="" /><span class="mono">${esc(l.code)}</span></div>`;

  /** Isi #qrPrint (di luar .app) lalu buka dialog cetak; CSS @media print hanya menampilkan lembar itu. */
  async function printLabels(labels) {
    let sheet = document.getElementById('qrPrint');
    if (!sheet) {
      sheet = document.createElement('div');
      sheet.id = 'qrPrint';
      sheet.className = 'qr-sheet qr-print';
      document.body.appendChild(sheet);
      window.addEventListener('afterprint', () => { sheet.innerHTML = ''; });
    }
    sheet.innerHTML = labels.map(labelHtml).join('');
    // Tunggu gambar QR selesai didekode; tanpa ini lembar cetak bisa berisi kotak kosong.
    await Promise.all([...sheet.querySelectorAll('img')].map((img) => img.decode().catch(() => {})));
    window.print();
  }

  function qrPreview(host) {
    let page = 0;
    const RACKS = CH.racks();
    const cache = new Map(); // rak → label; isi QR tetap, cukup diambil sekali per halaman
    const load = (rack) => cache.get(rack) || cache.set(rack, CH.api('qr?rack=' + encodeURIComponent(rack)).then((r) => r.labels)).get(rack);
    async function draw() {
      const rack = RACKS[page];
      host.innerHTML = `
        <div class="row row--between row--wrap">
          <div class="row"><button class="btn btn--sm" data-sheet="-1" ${page === 0 ? 'disabled' : ''} aria-label="Lembar sebelumnya">‹ Sebelumnya</button>
            <b>Lembar ${page + 1} dari ${RACKS.length} · Rak ${esc(rack)}</b>
            <button class="btn btn--sm" data-sheet="1" ${page === RACKS.length - 1 ? 'disabled' : ''} aria-label="Lembar berikutnya">Berikutnya ›</button></div>
          <div class="row"><button class="btn btn--sm" data-print><svg class="icon"><use href="#i-print"/></svg>Cetak rak ini</button>
            <button class="btn btn--sm btn--primary" data-print-all><svg class="icon"><use href="#i-print"/></svg>Cetak semua rak</button></div>
        </div>
        <div class="qr-sheet" aria-label="Pratinjau label QR rak ${esc(rack)}" aria-busy="true"><span class="muted">Memuat label…</span></div>`;
      try {
        const labels = await load(rack);
        if (RACKS[page] !== rack) return; // pengguna sudah pindah lembar
        const sheet = host.querySelector('.qr-sheet');
        sheet.innerHTML = labels.map(labelHtml).join('');
        sheet.removeAttribute('aria-busy');
      } catch (e) { cache.delete(rack); }
    }
    draw();
    host.addEventListener('click', async (e) => {
      // data-sheet, bukan data-page: <main id="view" data-page> ikut cocok dengan closest() dan membuat lembar jadi NaN.
      const p = e.target.closest('[data-sheet]');
      if (p) { page = Math.max(0, Math.min(RACKS.length - 1, page + Number(p.dataset.sheet))); return draw(); }
      const one = e.target.closest('[data-print]'), all = e.target.closest('[data-print-all]');
      if (!one && !all) return;
      const btn = one || all;
      btn.disabled = true;
      try { await printLabels(one ? await load(RACKS[page]) : (await CH.api('qr')).labels); } catch (err) { /* pesan lewat toast CH.api */ }
      btn.disabled = false;
    });
  }

  /* ---------- wizard buat batch ---------- */
  const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

  /** Batch baru & batch dimulai mengubah daftar batch di topbar: muat ulang halaman dengan batch itu terpilih. */
  async function batchAction(btn, method, path, body) {
    btn.disabled = true;
    try {
      const res = await CH.api(path, { method, body });
      try { sessionStorage.setItem('crabhub-batch', res.data.batch); } catch (e) { /* abaikan */ }
      location.reload();
    } catch (e) { btn.disabled = false; }
  }

  function openWizard(trigger) {
    const now = new Date();
    const st = { step: 1, name: `Batch ${MONTHS[now.getMonth()]} ${now.getFullYear()}`, days: '30', seedCost: '' };
    const body = CH.ui.modal.open('Buat batch baru', '', trigger);
    const stepper = () => `<ol class="stepper" aria-label="Langkah">${['Nama & masa', 'Box tambak', 'Konfirmasi'].map((s, i) => `<li${st.step === i + 1 ? ' aria-current="step"' : ''}>${i + 1}. ${s}</li>`).join('')}</ol>`;

    function draw() {
      let content = '';
      if (st.step === 1) {
        content = `<form data-form novalidate>
          <div class="field"><label for="wName">Nama batch</label><input class="input" id="wName" maxlength="150" value="${esc(st.name)}" /><span class="field-error" id="eName"></span></div>
          <div class="field" style="margin-top:12px"><label for="wDays">Masa pembesaran (hari)</label><input class="input" id="wDays" inputmode="numeric" value="${esc(st.days)}" /><span class="field-error" id="eDays"></span><span class="field-hint">Default 30 hari; dapat disesuaikan 15–60.</span></div>
          <div class="field" style="margin-top:12px"><label for="wCost">Harga bibit per ekor (Rp)</label><input class="input" id="wCost" inputmode="decimal" value="${esc(st.seedCost)}" /><span class="field-error" id="eCost"></span><span class="field-hint">Dipakai untuk tebar dari aplikasi HP. Boleh diisi nanti.</span></div>
          <div class="modal-actions"><button type="button" class="btn" data-cancel>Batal</button><button type="submit" class="btn btn--primary">Lanjut</button></div></form>`;
      } else if (st.step === 2) {
        const racks = CH.racks().map((r) => [r, data.apartments.filter((a) => a.rack === r).length]);
        content = `<p class="field-hint" style="margin-bottom:10px">Batch memakai semua box tambak saat dimulai. Tambah atau hapus box di Budidaya › Rak &amp; box; box karantina minimal ${CH.quarantinePct}.</p>
          ${racks.length ? `<table class="table"><thead><tr><th>Rak</th><th class="num">Box</th></tr></thead><tbody>${racks.map(([r, n]) => `<tr><td>Rak ${esc(r)}</td><td class="num">${n}</td></tr>`).join('')}</tbody></table>` : '<div class="empty"><span>Belum ada box. Batch bisa dibuat sekarang dan dimulai setelah box dibuat.</span></div>'}
          <div class="modal-actions"><button class="btn" data-back>Kembali</button><button class="btn btn--primary" data-next>Lanjut</button></div>`;
      } else {
        content = `<div class="stack"><div class="detail-grid"><div class="detail-cell"><span>Nama</span><b>${esc(st.name)}</b></div><div class="detail-cell"><span>Masa pembesaran</span><b>${esc(st.days)} hari</b></div></div>
          <p class="field-hint">Batch dibuat sebagai rencana. Mulai batch dari halaman ini setelah batch berjalan sebelumnya selesai.</p></div>
          <div class="modal-actions"><button class="btn" data-back>Kembali</button><button class="btn btn--primary" data-create>Buat batch</button></div>`;
      }
      body.innerHTML = stepper() + content;
      const first = body.querySelector('input');
      if (first) first.focus();
    }

    body.onclick = (e) => {
      if (e.target.closest('[data-cancel]')) CH.ui.modal.close();
      else if (e.target.closest('[data-back]')) { st.step--; draw(); }
      else if (e.target.closest('[data-next]')) { st.step++; draw(); }
      else if (e.target.closest('[data-create]')) batchAction(e.target.closest('[data-create]'), 'POST', 'budidaya', { name: st.name, days: st.days, seedCost: st.seedCost });
    };
    body.onsubmit = (e) => {
      e.preventDefault();
      const name = body.querySelector('#wName').value.trim(), days = body.querySelector('#wDays').value.trim(), seedCost = body.querySelector('#wCost').value.trim();
      const res = validateBatchForm({ name, days, seedCost });
      body.querySelector('#eCost').textContent = res.errors.seedCost || '';
      body.querySelector('#eName').textContent = res.errors.name || '';
      body.querySelector('#eDays').textContent = res.errors.days || '';
      body.querySelector('#wName').setAttribute('aria-invalid', String(!!res.errors.name));
      body.querySelector('#wDays').setAttribute('aria-invalid', String(!!res.errors.days));
      if (!res.ok) return;
      st.name = name; st.days = String(parseInt(days, 10)); st.seedCost = seedCost; st.step = 2; draw();
    };
    draw();
  }

  function openStart(batch, trigger) {
    const body = CH.ui.modal.open('Mulai ' + batch.id, `<p>Mulai <b>${esc(batch.name)}</b> hari ini dengan ${data.apartments.length} box tambak? Batch yang sudah dimulai tidak bisa dikembalikan ke rencana.</p>
      <div class="modal-actions"><button class="btn" data-close-panel>Batal</button><button class="btn btn--primary" data-ok>Mulai batch</button></div>`, trigger);
    body.querySelector('[data-ok]').onclick = (e) => batchAction(e.currentTarget, 'PATCH', 'budidaya/mulai', { batch: batch.id });
  }

  /* ---------- jadwal batch (F-15) ---------- */
  const WEEKDAYS = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
  function openSchedule(batch, trigger) {
    const opts = WEEKDAYS.map((d, i) => `<option value="${i + 1}"${batch.waterWeekday === i + 1 ? ' selected' : ''}>${d}</option>`).join('');
    const body = CH.ui.modal.open('Jadwal ' + batch.id, `<div class="stack">
      <div class="field"><label for="sDays">Masa pembesaran (hari)</label><input class="input" id="sDays" inputmode="numeric" value="${esc(batch.totalDays)}" /><span class="field-error" id="sEDays"></span><span class="field-hint">Kepiting yang sudah ditebar tetap memakai durasi lama.</span></div>
      <div class="field"><label for="sFeed">Jam pakan</label><input class="input" id="sFeed" type="time" value="${esc(batch.feedTime || '')}" /><span class="field-error" id="sEFeed"></span></div>
      <div class="field"><label for="sWater">Hari cek air</label><select class="input" id="sWater">${opts}</select></div>
      <div class="field"><label for="sCost">Harga bibit per ekor (Rp)</label><input class="input" id="sCost" inputmode="decimal" value="${batch.seedCost == null ? '' : esc(batch.seedCost)}" /><span class="field-error" id="sECost"></span></div>
      <p class="field-hint">Tugas mulai besok dibuat ulang dengan jadwal baru.</p></div>
      <div class="modal-actions"><button class="btn" data-close-panel>Batal</button><button class="btn btn--primary" data-ok>Simpan jadwal</button></div>`, trigger);
    body.querySelector('[data-ok]').addEventListener('click', (e) => {
      const v = { days: body.querySelector('#sDays').value.trim(), feedTime: body.querySelector('#sFeed').value, waterWeekday: body.querySelector('#sWater').value, seedCost: body.querySelector('#sCost').value.trim() };
      const res = validateBatchForm({ name: batch.name, ...v });
      body.querySelector('#sEDays').textContent = res.errors.days || '';
      body.querySelector('#sEFeed').textContent = res.errors.feedTime || '';
      body.querySelector('#sECost').textContent = res.errors.seedCost || '';
      if (res.ok) batchAction(e.currentTarget, 'PATCH', 'budidaya/jadwal', { batch: batch.id, ...v });
    });
  }

  /* ---------- halaman ---------- */
  const BATCH_PILL = { berjalan: 'pill--success', selesai: '', direncanakan: 'pill--amber' };

  CH.router.register('budidaya', {
    render(root) {
      const sel = data.batches.find((b) => b.id === CH.store.batchId);
      const batchRows = data.batches.map((b) => `<tr${b.id === sel?.id ? ' class="is-selected"' : ''}><td class="mono">${esc(b.id)}</td><td>${esc(b.name)}${b.status === 'berjalan' && b.seedCost == null ? ' <span class="pill pill--amber">Harga bibit belum diisi</span>' : ''}</td><td><span class="pill ${BATCH_PILL[b.status]}">${esc(b.status[0].toUpperCase() + b.status.slice(1))}</span></td><td class="num">${b.status === 'direncanakan' ? '—' : 'Hari ' + esc(b.day) + ' / ' + esc(b.totalDays)}</td><td class="num">${esc(b.apartments)}</td><td class="num">${b.sr != null ? fmt.pct(b.sr) : '—'}</td></tr>`).join('');
      const running = sel?.status === 'berjalan';
      root.innerHTML = `<div class="grid">
        <div class="card card--flush col-12"><div class="section-head card-pad"><h2>Batch budidaya</h2>${CH.auth.can('budidaya.batch', 'I') ? '<button class="btn btn--primary" data-new><svg class="icon"><use href="#i-plus"/></svg>Buat batch</button>' : ''}</div>
          <div class="table-wrap"><table class="table"><thead><tr><th>Kode</th><th>Nama</th><th>Status</th><th class="num">Progres</th><th class="num">Apartemen</th><th class="num">SR</th></tr></thead><tbody>${batchRows}</tbody></table></div></div>
        <div class="card col-12">
          ${sel && sel.status !== 'selesai' && CH.auth.can('budidaya.batch', 'E') ? `<div class="section-head"><h2>${esc(sel.id)}</h2><button class="btn btn--sm" data-schedule>Ubah jadwal</button></div>` : ''}
          ${running ? `<div class="tabs" role="tablist"><button class="tab" role="tab" id="tab-apt" aria-selected="true" aria-controls="panel-apt">Apartemen</button>${CH.auth.can('budidaya.qr') ? '<button class="tab" role="tab" id="tab-qr" aria-selected="false" aria-controls="panel-qr" tabindex="-1">Cetak QR</button>' : ''}</div>
          <div id="panel-apt" role="tabpanel" aria-labelledby="tab-apt" class="tab-panel"></div><div id="panel-qr" role="tabpanel" aria-labelledby="tab-qr" class="tab-panel" hidden></div>`
            : `<div class="empty"><b>Belum ada apartemen aktif</b><span>${!sel ? 'Belum ada batch. Buat batch pertama untuk mulai budidaya.' : sel.status === 'selesai' ? 'Batch ini sudah selesai.' : 'Batch ini belum dimulai.'}</span>
              ${sel?.status === 'direncanakan' && CH.auth.can('budidaya.batch', 'E') ? '<button class="btn btn--primary" data-start>Mulai batch</button>' : ''}</div>`}
        </div></div>`;
      root.querySelector('[data-new]')?.addEventListener('click', (e) => openWizard(e.currentTarget));
      root.querySelector('[data-start]')?.addEventListener('click', (e) => openStart(sel, e.currentTarget));
      root.querySelector('[data-schedule]')?.addEventListener('click', (e) => openSchedule(sel, e.currentTarget));
      if (!running) return;
      aptTable(root.querySelector('#panel-apt'));
      let qrReady = false; // label QR dibuat server (90 per rak): muat saat tab dibuka saja
      CH.ui.wireTabs(root, (id) => { if (id === 'tab-qr' && !qrReady) { qrReady = true; qrPreview(root.querySelector('#panel-qr')); } });
    }
  });
})();
