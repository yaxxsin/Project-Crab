/* CrabHub web (dari design/desktop/js) — menu Beranda (F-07) */
(function () {
  const { data, fmt, esc } = CH;
  const STATUS_LABEL = { terisi: 'Terisi', kosong: 'Kosong', 'siap panen': 'Siap panen', 'perlu cek': 'Perlu perhatian' };
  const STATUS_PILL = { terisi: 'pill--info', kosong: '', 'siap panen': 'pill--success', 'perlu cek': 'pill--amber' };
  const MAX_BOXES = 999; // sama dengan batas wizard Buat batch
  const slug = (s) => s.replace(' ', '-');

  CH.ui.statusLabel = STATUS_LABEL;
  CH.ui.statusPill = (s) => `<span class="pill ${STATUS_PILL[s]}">${STATUS_LABEL[s]}</span>`;

  function openAddBoxes(trigger) {
    const room = MAX_BOXES - data.apartments.length;
    const body = CH.ui.modal.open('Tambah box apartemen', `<form novalidate>
      <div class="field"><label for="boxCount">Jumlah box</label><input class="input" id="boxCount" inputmode="numeric" value="1" /><span class="field-error" id="eBox"></span><span class="field-hint">Box baru berstatus kosong dan melanjutkan nomor terakhir; 10% dari total box otomatis menjadi karantina. Sisa kapasitas ${room} box.</span></div>
      <div class="modal-actions"><button type="button" class="btn" data-cancel>Batal</button><button type="submit" class="btn btn--primary">Tambah</button></div></form>`, trigger);
    const input = body.querySelector('#boxCount');
    input.select();
    body.querySelector('[data-cancel]').onclick = () => CH.ui.modal.close();
    body.querySelector('form').onsubmit = (e) => {
      e.preventDefault();
      const raw = input.value.trim();
      const n = /^\d+$/.test(raw) ? parseInt(raw, 10) : 0;
      const bad = n < 1 || n > room;
      input.setAttribute('aria-invalid', String(bad));
      body.querySelector('#eBox').textContent = bad ? `Masukkan bilangan bulat 1–${room}.` : '';
      if (bad) return;
      const added = CH.addBoxes(n);
      CH.router.go('beranda');
      CH.ui.toast(n === 1 ? `${added[0].code} ditambahkan` : `${n} box ditambahkan · ${added[0].code} – ${added[n - 1].code}`);
    };
  }

  CH.ui.openApartmentDrawer = function (code, trigger) {
    const a = data.apartments.find((x) => x.code === code);
    if (!a) return CH.ui.toast('Apartemen tidak ditemukan');
    const filled = a.status !== 'kosong';
    const cell = (k, v) => `<div class="detail-cell"><span>${k}</span><b>${v}</b></div>`;
    const body = `
      <div class="row row--between"><div><p class="eyebrow">Rak ${esc(a.rack)} · ${esc(CH.store.batchId)}</p><h3 class="drawer-code mono">${esc(a.code)}</h3></div>${CH.ui.statusPill(a.status)}</div>
      <div class="detail-grid">
        ${cell('Bobot terakhir', fmt.g(a.weightG))}
        ${cell('Hari pembesaran', filled ? 'Hari ke-' + esc(a.day) + ' / 30' : '—')}
        ${cell('Pakan terakhir', esc(a.lastFeed || '—'))}
        ${cell('Cek air terakhir', esc(a.lastWaterCheck || '—'))}
      </div>
      <div class="section-head" style="margin-top:20px"><h2>Tren bobot</h2><span class="count">${filled ? 'Hari 0–' + esc(a.day) : ''}</span></div>
      ${filled ? CH.charts.boxTrend(a.code, +a.weightG, +a.day) :'<div class="empty"><span>Apartemen kosong — belum ada data bobot.</span></div>'}
      <div class="modal-actions">${filled ? `<button class="btn btn--danger" data-act="move">${a.rack === CH.QUARANTINE ? 'Kembalikan ke rak' : 'Pindah ke karantina'}</button>` : CH.auth.isOwner() ? '<button class="btn btn--danger" data-act="delete">Hapus box</button>' : ''}<button class="btn" data-act="note">Tambah catatan</button><button class="btn btn--primary" data-act="action">Catat tindakan</button></div>`;
    const el = CH.ui.drawer.open('Detail apartemen', body, trigger);
    CH.charts.fit(el);
    el.onclick = (e) => {
      const b = e.target.closest('[data-act]');
      if (!b) return;
      if (b.dataset.act === 'delete') return openDeleteBox(a.code, b);
      if (b.dataset.act === 'move') return moveBox(a);
      CH.ui.toast(b.dataset.act === 'note' ? 'Catatan ditambahkan (contoh)' : 'Tindakan dicatat (contoh)');
    };
  };

  function moveBox(a) {
    const toQuarantine = a.rack !== CH.QUARANTINE;
    const from = a.code;
    const to = toQuarantine ? CH.moveToQuarantine(a) : CH.returnFromQuarantine(a);
    if (!to) return CH.ui.toast(toQuarantine ? 'Rak Karantina penuh: tidak ada box kosong' : 'Tidak ada box produksi yang kosong');
    CH.router.go();
    CH.ui.toast(`Kepiting dipindah dari ${from} ke ${to.code}`);
  }

  function openDeleteBox(code, trigger) {
    const body = CH.ui.modal.open('Hapus box', `<p>Hapus <b class="mono">${esc(code)}</b> dari batch ini? Tindakan ini tidak bisa dibatalkan, dan kodenya tidak akan dipakai lagi.</p>
      <div class="modal-actions"><button class="btn" data-cancel>Batal</button><button class="btn btn--danger" data-ok>Hapus box</button></div>`, trigger);
    body.querySelector('[data-cancel]').onclick = () => CH.ui.modal.close();
    body.querySelector('[data-ok]').onclick = () => {
      const err = CH.removeBox(code);
      if (err) { CH.ui.modal.close(); return CH.ui.toast(err); }
      CH.router.go();
      CH.ui.toast(code + ' dihapus');
    };
  }

  function kpis() {
    const quarantine = data.apartments.filter((a) => a.rack === CH.QUARANTINE);
    const apts = data.apartments.filter((a) => a.rack !== CH.QUARANTINE); // KPI produksi saja
    const occupied = apts.filter((a) => a.status === 'terisi' || a.status === 'perlu cek').length;
    const ready = apts.filter((a) => a.status === 'siap panen').length;
    return `
      <div class="card col-3 kpi"><span class="kpi__label">Apartemen terisi</span><span class="kpi__value">${occupied} <small>/ ${apts.length}</small></span><span class="kpi__note good">Termasuk 3 perlu perhatian · +18 minggu ini</span><span class="kpi__note">Karantina ${quarantine.filter((a) => a.status !== 'kosong').length} / ${quarantine.length} terisi</span></div>
      <div class="card col-3 kpi"><span class="kpi__label">Survival Rate</span><span class="kpi__value">${fmt.pct(94.2)}</span><span class="kpi__note good">Target ≥ 90%</span></div>
      <div class="card col-3 kpi"><span class="kpi__label">FCR</span><span class="kpi__value">2,3</span><span class="kpi__note">Efisien · target 2,0–2,8</span></div>
      <div class="card col-3 kpi"><span class="kpi__label">Siap panen</span><span class="kpi__value">${ready} <small>box</small></span><span class="kpi__note bad">Mulai hari ke-30</span></div>`;
  }

  function carapace() {
    const rackIds = CH.racks();
    const racks = rackIds.map((r) => {
      const inRack = data.apartments.filter((a) => a.rack === r);
      const dots = inRack
        .map((a) => `<button class="dot dot--${esc(slug(a.status))}" tabindex="${a.code === 'AP-0001' ? 0 : -1}" data-code="${esc(a.code)}" aria-label="${esc(a.code)}, ${STATUS_LABEL[a.status]}" title="${esc(a.code)} · ${STATUS_LABEL[a.status]}"></button>`).join('');
      return `<div class="rack${r === CH.QUARANTINE ? ' rack--karantina' : ''}"><div class="rack__head"><b>Rak ${esc(r)}</b><span class="mono">${inRack.length} box</span></div><div class="rack__dots">${dots}</div></div>`;
    }).join('');
    const n = (s) => data.apartments.filter((a) => a.status === s).length;
    const legend = ['terisi', 'kosong', 'siap panen', 'perlu cek'].map((s) => `<span class="legend"><i class="dot dot--${slug(s)}"></i>${STATUS_LABEL[s]} ${n(s)}</span>`).join('');
    return `<div class="card col-8"><div class="section-head"><h2>Peta carapace</h2><div class="row"><span class="count">${data.apartments.length} apartemen · ${rackIds.filter((r) => r !== CH.QUARANTINE).length} rak + karantina</span>${CH.auth.isOwner() ? `<button class="btn btn--sm" data-add-boxes ${data.apartments.length >= MAX_BOXES ? 'disabled' : ''}><svg class="icon"><use href="#i-plus"/></svg>Tambah box</button>` : ''}</div></div><div class="racks">${racks}</div><div class="row row--wrap legend-row">${legend}</div></div>`;
  }

  function alerts() {
    const items = data.alerts.length
      ? data.alerts.map((a) => `<div class="alert alert--${esc(a.level)}"><b>${esc(a.title)}</b><span>${esc(a.detail)}</span><button class="btn btn--sm alert__btn" data-apt="${esc(a.apt)}">Tinjau</button></div>`).join('')
      : '<div class="empty"><b>Tidak ada peringatan</b><span>Semua parameter dalam batas aman.</span></div>';
    return `<div class="card col-4"><div class="section-head"><h2>Peringatan dini</h2><span class="count">${data.alerts.length} aktif</span></div><div class="stack">${items}</div></div>`;
  }

  function compliance() {
    const done = data.tasksToday.filter((t) => t.done).length;
    const rows = data.tasksToday.map((t) => `<tr><td>${esc(t.worker)}</td><td>${esc(t.task)}</td>
      <td>${t.done ? '<span class="pill pill--success"><svg class="icon"><use href="#i-check"/></svg>Selesai</span>' : '<span class="pill pill--amber">Belum</span>'}</td>
      <td>${t.photo === null ? '<span class="muted">Tidak wajib</span>' : t.photo ? '<svg class="icon ok" aria-label="Foto terlampir"><use href="#i-camera"/></svg>' : '<span class="muted" aria-label="Belum ada foto">—</span>'}</td><td class="mono">${esc(t.time)}</td></tr>`).join('');
    return `<div class="card col-12 card--flush"><div class="section-head card-pad"><h2>Kepatuhan tugas hari ini</h2><span class="count">${done} dari ${data.tasksToday.length} selesai</span></div>
      <div class="table-wrap"><table class="table"><thead><tr><th>Pekerja</th><th>Tugas</th><th>Status</th><th>Foto</th><th>Waktu</th></tr></thead><tbody>${rows}</tbody></table></div></div>`;
  }

  function feedStock() {
    const items = data.feedStock;
    const rows = items.map((f) => {
      const daysLeft = Math.floor(f.stock / f.dailyUsage);
      const low = f.stock <= f.minStock;
      const pct = Math.min(100, (f.stock / (f.minStock * 3)) * 100);
      return `<div class="feed-row">
        <div class="feed-info"><b>${esc(f.name)}</b><span class="feed-meta">${fmt.num(f.stock)} ${esc(f.unit)} · ${fmt.idr(f.price)}/${esc(f.unit)}</span></div>
        <div class="feed-bar-wrap"><div class="feed-bar ${low ? 'feed-bar--low' : ''}" style="width:${pct}%"></div></div>
        <div class="feed-days ${low ? 'bad' : ''}">${daysLeft} hari</div>
      </div>`;
    }).join('');
    const totalValue = items.reduce((s, f) => s + f.stock * f.price, 0);
    const lowCount = items.filter((f) => f.stock <= f.minStock).length;
    const badge = lowCount ? `<span class="pill pill--danger">${lowCount} stok rendah</span>` : '<span class="pill pill--success">Aman</span>';
    return `<div class="card col-6"><div class="section-head"><h2>Stok pakan</h2>${badge}</div>
      <div class="feed-list">${rows}</div>
      <div class="feed-footer"><span>Nilai total stok</span><b>${fmt.idr(totalValue)}</b></div></div>`;
  }

  function trend() {
    const { weight, totalDays } = CRAB_TREND;
    const now = weight.current[weight.current.length - 1];
    const svg = CH.charts.line([
      { name: 'Batch ini', points: CH.charts.daily(weight.current) },
      { name: 'Batch Desember', points: CH.charts.daily(weight.previous), muted: true }
    ], { unit: ' g', min: 0, max: 200, step: 50, xMax: totalDays, xTicks: [0, 6, 12, 18, 24, 30], label: `Bobot rata-rata harian, ${weight.current[0]} gram naik ke ${now} gram pada hari ke-18, lebih tinggi dari batch Desember` });
    return `<div class="card col-6"><div class="section-head"><h2>Tren bobot harian</h2><span class="pill pill--success"><svg class="icon"><use href="#i-up"/></svg>+${now - weight.current[weight.current.length - 8]} g · 7 hari</span></div><p class="kpi__label">Rata-rata bobot kepiting</p><p class="kpi__value" style="margin-bottom:8px">${now} <small>g / ekor</small></p>${svg}</div>`;
  }

  CH.router.register('beranda', {
    render(root) {
      const batch = data.batches.find((b) => b.id === CH.store.batchId);
      if (batch.status !== 'berjalan') {
        const note = batch.status === 'selesai' ? 'Batch ini sudah selesai. Lihat hasil akhirnya di menu Analitik.' : 'Batch ini belum dimulai. Atur apartemen dan jadwalnya di menu Budidaya.';
        root.innerHTML = `<div class="grid"><div class="card col-12 kpi"><span class="kpi__label">${esc(batch.id)} · ${esc(batch.name)}</span><span class="kpi__value">${esc(batch.apartments)} <small>apartemen · ${esc(batch.status)}</small></span>${batch.sr ? `<span class="kpi__note good">Survival Rate ${fmt.pct(batch.sr)}</span>` : ''}</div><div class="card col-12 empty"><b>Tidak ada data harian</b><span>${note}</span></div></div>`;
        return;
      }
      root.innerHTML = `<div class="grid">${kpis()}${carapace()}${alerts()}${feedStock()}${trend()}${compliance()}</div>`;
      root.firstElementChild.addEventListener('keydown', (e) => {
        const dot = e.target.closest('.dot[data-code]');
        const step = { ArrowRight: 1, ArrowLeft: -1, ArrowDown: 15, ArrowUp: -15 }[e.key];
        if (!dot || (step === undefined && e.key !== 'Home' && e.key !== 'End')) return;
        e.preventDefault();
        const dots = [...dot.parentElement.children];
        const i = dots.indexOf(dot);
        const j = e.key === 'Home' ? 0 : e.key === 'End' ? dots.length - 1 : Math.max(0, Math.min(dots.length - 1, i + step));
        dot.tabIndex = -1; dots[j].tabIndex = 0; dots[j].focus();
      });
      root.firstElementChild.addEventListener('click', (e) => {
        const dot = e.target.closest('.dot[data-code]');
        if (dot) return CH.ui.openApartmentDrawer(dot.dataset.code, dot);
        const add = e.target.closest('[data-add-boxes]');
        if (add) return openAddBoxes(add);
        const btn = e.target.closest('[data-apt]');
        if (btn) CH.ui.openApartmentDrawer(btn.dataset.apt, btn);
      });
    }
  });
})();
