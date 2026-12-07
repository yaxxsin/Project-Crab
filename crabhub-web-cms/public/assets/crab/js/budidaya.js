/* CrabHub web (dari design/desktop/js) — menu Budidaya (F-13, F-15, F-18) */
(function () {
  const { data, fmt, esc } = CH;
  const STATUSES = ['terisi', 'kosong', 'siap panen', 'perlu cek'];

  /** Validasi form batch. count: bilangan bulat 1–999; days: bilangan bulat 15–60. */
  function validateBatchForm(input) {
    const errors = {};
    const intIn = (v, lo, hi) => {
      const s = String(v == null ? '' : v).trim();
      if (!/^\d+$/.test(s)) return null;
      const n = parseInt(s, 10);
      return n >= lo && n <= hi ? n : null;
    };
    if (intIn(input.count, 1, 999) == null) errors.count = 'Masukkan bilangan bulat 1–999.';
    if (intIn(input.days, 15, 60) == null) errors.days = 'Masa pembesaran 15–60 hari.';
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

  /* ---------- cetak QR ---------- */
  function qrSvg(code) {
    let h = 2166136261;
    for (const c of code) h = Math.imul(h ^ c.charCodeAt(0), 16777619) >>> 0;
    let cells = '';
    const n = 9;
    for (let y = 0; y < n; y++) for (let x = 0; x < n; x++) {
      const finder = (x < 3 && y < 3) || (x > 5 && y < 3) || (x < 3 && y > 5);
      h = (Math.imul(h, 1103515245) + 12345) >>> 0;
      if (finder || (h >>> 16) & 1) cells += `<rect x="${x}" y="${y}" width="1" height="1"/>`;
    }
    return `<svg viewBox="0 0 ${n} ${n}" class="qr" aria-hidden="true">${cells}</svg>`;
  }

  function qrPreview(host) {
    let page = 0;
    const RACKS = CH.racks();
    function draw() {
      const rack = RACKS[page];
      const labels = data.apartments.filter((a) => a.rack === rack).map((a) => `<div class="qr-label">${qrSvg(a.code)}<span class="mono">${esc(a.code)}</span></div>`).join('');
      host.innerHTML = `
        <div class="row row--between row--wrap">
          <div class="row"><button class="btn btn--sm" data-page="-1" ${page === 0 ? 'disabled' : ''} aria-label="Lembar sebelumnya">‹ Sebelumnya</button>
            <b>Lembar ${page + 1} dari ${RACKS.length} · Rak ${esc(rack)}</b>
            <button class="btn btn--sm" data-page="1" ${page === RACKS.length - 1 ? 'disabled' : ''} aria-label="Lembar berikutnya">Berikutnya ›</button></div>
          <div class="row"><button class="btn btn--sm" data-toast="Lembar dikirim ke printer (contoh)"><svg class="icon"><use href="#i-print"/></svg>Cetak</button>
            <button class="btn btn--sm btn--primary" data-toast="Label QR satu batch diunduh (contoh)"><svg class="icon"><use href="#i-download"/></svg>Unduh semua</button></div>
        </div>
        <div class="qr-sheet" aria-label="Pratinjau label QR rak ${esc(rack)}">${labels}</div>`;
    }
    draw();
    host.addEventListener('click', (e) => {
      const p = e.target.closest('[data-page]');
      const t = e.target.closest('[data-toast]');
      if (p) { page = Math.max(0, Math.min(RACKS.length - 1, page + Number(p.dataset.page))); draw(); }
      else if (t) CH.ui.toast(t.dataset.toast);
    });
  }

  /* ---------- wizard buat batch ---------- */
  function rackPlan(count) {
    const quarantine = CH.quarantineTarget(count);
    const production = count - quarantine;
    const plan = [];
    for (let from = 1; from <= production; from += 90) {
      const to = Math.min(from + 89, production);
      plan.push({ rack: CH.rackOf(from - 1), n: to - from + 1, from, to });
    }
    if (quarantine) plan.push({ rack: CH.QUARANTINE, n: quarantine, from: production + 1, to: count });
    return plan;
  }
  CH.rackPlan = rackPlan;

  function openWizard(trigger) {
    const st = { step: 1, count: '360', days: '30', submitted: false };
    const body = CH.ui.modal.open('Buat batch baru', '', trigger);
    const stepper = () => `<ol class="stepper" aria-label="Langkah">${['Jumlah & masa', 'Penomoran rak', 'Konfirmasi'].map((s, i) => `<li${st.step === i + 1 ? ' aria-current="step"' : ''}>${i + 1}. ${s}</li>`).join('')}</ol>`;

    function draw() {
      let content = '';
      if (st.step === 1) {
        content = `<form data-form novalidate>
          <div class="field"><label for="wCount">Jumlah apartemen</label><input class="input" id="wCount" inputmode="numeric" value="${esc(st.count)}" /><span class="field-error" id="eCount"></span><span class="field-hint">Default 360; boleh kurang atau lebih (1–999).</span></div>
          <div class="field" style="margin-top:12px"><label for="wDays">Masa pembesaran (hari)</label><input class="input" id="wDays" inputmode="numeric" value="${esc(st.days)}" /><span class="field-error" id="eDays"></span><span class="field-hint">Default 30 hari; dapat disesuaikan 15–60.</span></div>
          <div class="modal-actions"><button type="button" class="btn" data-cancel>Batal</button><button type="submit" class="btn btn--primary">Lanjut</button></div></form>`;
      } else if (st.step === 2) {
        const plan = rackPlan(parseInt(st.count, 10));
        content = `<p class="field-hint" style="margin-bottom:10px">Penomoran dan label rak dibuat otomatis; 10% box menjadi Rak Karantina untuk memisahkan kepiting sakit.</p>
          <table class="table"><thead><tr><th>Rak</th><th class="num">Box</th><th>Rentang kode</th></tr></thead><tbody>${plan.map((r) => `<tr><td>Rak ${r.rack}</td><td class="num">${r.n}</td><td class="mono">AP-${String(r.from).padStart(4, '0')} – AP-${String(r.to).padStart(4, '0')}</td></tr>`).join('')}</tbody></table>
          <div class="modal-actions"><button class="btn" data-back>Kembali</button><button class="btn btn--primary" data-next>Lanjut</button></div>`;
      } else {
        content = `<div class="stack"><div class="detail-grid"><div class="detail-cell"><span>Apartemen</span><b>${st.count}</b></div><div class="detail-cell"><span>Masa pembesaran</span><b>${st.days} hari</b></div></div>
          <p class="field-hint">Setelah dibuat, kode QR dapat dicetak di tab Cetak QR dan jadwal pakan harian serta cek air mingguan dibuat otomatis.</p></div>
          <div class="modal-actions"><button class="btn" data-back>Kembali</button><button class="btn btn--primary" data-create ${st.submitted ? 'disabled' : ''}>Buat batch</button></div>`;
      }
      body.innerHTML = stepper() + content;
      const first = body.querySelector('input');
      if (first) first.focus();
    }

    body.onclick = (e) => {
      if (e.target.closest('[data-cancel]')) CH.ui.modal.close();
      else if (e.target.closest('[data-back]')) { st.step--; draw(); }
      else if (e.target.closest('[data-next]')) { st.step++; draw(); }
      else if (e.target.closest('[data-create]')) {
        if (st.submitted) return;
        st.submitted = true;
        e.target.closest('[data-create]').disabled = true;
        CH.ui.modal.close();
        CH.ui.toast('Batch dibuat (contoh)');
      }
    };
    body.onsubmit = (e) => {
      e.preventDefault();
      const count = body.querySelector('#wCount').value, days = body.querySelector('#wDays').value;
      const res = validateBatchForm({ count, days });
      body.querySelector('#eCount').textContent = res.errors.count || '';
      body.querySelector('#eDays').textContent = res.errors.days || '';
      body.querySelector('#wCount').setAttribute('aria-invalid', String(!!res.errors.count));
      body.querySelector('#wDays').setAttribute('aria-invalid', String(!!res.errors.days));
      if (!res.ok) return;
      st.count = String(parseInt(count, 10)); st.days = String(parseInt(days, 10)); st.step = 2; draw();
    };
    draw();
  }

  /* ---------- halaman ---------- */
  const BATCH_PILL = { berjalan: 'pill--success', selesai: '', direncanakan: 'pill--amber' };

  CH.router.register('budidaya', {
    render(root) {
      const sel = data.batches.find((b) => b.id === CH.store.batchId);
      const batchRows = data.batches.map((b) => `<tr${b.id === sel.id ? ' class="is-selected"' : ''}><td class="mono">${esc(b.id)}</td><td>${esc(b.name)}</td><td><span class="pill ${BATCH_PILL[b.status]}">${esc(b.status[0].toUpperCase() + b.status.slice(1))}</span></td><td class="num">${b.status === 'direncanakan' ? '—' : 'Hari ' + esc(b.day) + ' / ' + esc(b.totalDays)}</td><td class="num">${esc(b.apartments)}</td><td class="num">${b.sr ? fmt.pct(b.sr) : '—'}</td></tr>`).join('');
      const running = sel.status === 'berjalan';
      root.innerHTML = `<div class="grid">
        <div class="card card--flush col-12"><div class="section-head card-pad"><h2>Batch budidaya</h2><button class="btn btn--primary" data-new><svg class="icon"><use href="#i-plus"/></svg>Buat batch</button></div>
          <div class="table-wrap"><table class="table"><thead><tr><th>Kode</th><th>Nama</th><th>Status</th><th class="num">Progres</th><th class="num">Apartemen</th><th class="num">SR</th></tr></thead><tbody>${batchRows}</tbody></table></div></div>
        <div class="card col-12">
          ${running ? `<div class="tabs" role="tablist"><button class="tab" role="tab" id="tab-apt" aria-selected="true" aria-controls="panel-apt">Apartemen</button><button class="tab" role="tab" id="tab-qr" aria-selected="false" aria-controls="panel-qr" tabindex="-1">Cetak QR</button></div>
          <div id="panel-apt" role="tabpanel" aria-labelledby="tab-apt" class="tab-panel"></div><div id="panel-qr" role="tabpanel" aria-labelledby="tab-qr" class="tab-panel" hidden></div>`
            : `<div class="empty"><b>Belum ada apartemen aktif</b><span>${sel.status === 'selesai' ? 'Batch ini sudah selesai.' : 'Batch ini belum dimulai. Gunakan Buat batch untuk menyiapkan apartemen.'}</span></div>`}
        </div></div>`;
      root.querySelector('[data-new]').addEventListener('click', (e) => openWizard(e.currentTarget));
      if (!running) return;
      aptTable(root.querySelector('#panel-apt'));
      qrPreview(root.querySelector('#panel-qr'));
      CH.ui.wireTabs(root);
    }
  });
})();
