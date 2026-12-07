/* CrabHub web (dari design/desktop/js) — menu Beranda (F-07) */
(function () {
  const { data, fmt, esc } = CH;
  const STATUS_LABEL = { terisi: 'Terisi', kosong: 'Kosong', 'siap panen': 'Siap panen', 'perlu cek': 'Perlu perhatian' };
  const STATUS_PILL = { terisi: 'pill--info', kosong: '', 'siap panen': 'pill--success', 'perlu cek': 'pill--amber' };
  const slug = (s) => s.replace(' ', '-');

  CH.ui.statusLabel = STATUS_LABEL;
  CH.ui.statusPill = (s) => `<span class="pill ${STATUS_PILL[s]}">${STATUS_LABEL[s]}</span>`;

  CH.ui.openApartmentDrawer = function (code, trigger) {
    const a = data.apartments.find((x) => x.code === code);
    if (!a) return CH.ui.toast('Apartemen tidak ditemukan');
    const filled = a.status !== 'kosong';
    const batch = data.batches.find((b) => b.id === CH.store.batchId);
    const cell = (k, v) => `<div class="detail-cell"><span>${k}</span><b>${v}</b></div>`;
    const body = `
      <div class="row row--between"><div><p class="eyebrow">Rak ${esc(a.rack)} · ${esc(CH.store.batchId)}</p><h3 class="drawer-code mono">${esc(a.code)}</h3></div>${CH.ui.statusPill(a.status)}</div>
      <div class="detail-grid">
        ${cell('Bobot terakhir', fmt.g(a.weightG))}
        ${cell('Hari pembesaran', filled ? 'Hari ke-' + esc(a.day) + (batch ? ' / ' + esc(batch.totalDays) : '') : '—')}
        ${cell('Pakan terakhir', esc(a.lastFeed || '—'))}
        ${cell('Cek air terakhir', esc(a.lastWaterCheck || '—'))}
      </div>
      <div class="modal-actions">${filled
        ? (CH.auth.can('budidaya.batch', 'E') ? `<button class="btn btn--danger" data-act="move">${a.rack === CH.QUARANTINE ? 'Kembalikan ke rak' : 'Pindah ke karantina'}</button>` : '')
        : (CH.auth.can('budidaya.rak', 'D') ? '<button class="btn btn--danger" data-act="delete">Hapus box</button>' : '')}</div>`;
    const el = CH.ui.drawer.open('Detail apartemen', body, trigger);
    el.onclick = (e) => {
      const b = e.target.closest('[data-act]');
      if (!b) return;
      if (b.dataset.act === 'delete') return openDeleteBox(a.code, b);
      // Arah ditentukan server dari jenis rak box ini; tujuan = box kosong pertama di rak seberang.
      b.disabled = true;
      CH.send('PATCH', 'budidaya/karantina', { apt: a.code }).catch(() => { b.disabled = false; });
    };
  };

  function openDeleteBox(code, trigger) {
    const body = CH.ui.modal.open('Hapus box', `<p>Hapus <b class="mono">${esc(code)}</b> dari batch ini? Tindakan ini tidak bisa dibatalkan, dan kodenya tidak akan dipakai lagi.</p>
      <div class="modal-actions"><button class="btn" data-cancel>Batal</button><button class="btn btn--danger" data-ok>Hapus box</button></div>`, trigger);
    body.querySelector('[data-cancel]').onclick = () => CH.ui.modal.close();
    body.querySelector('[data-ok]').onclick = (e) => {
      e.currentTarget.disabled = true;
      CH.send('DELETE', 'rak/box/' + encodeURIComponent(code)).catch(() => CH.ui.modal.close()); // aturan ditolak: pesan server di toast
    };
  }

  function kpis() {
    const quarantine = data.apartments.filter((a) => a.rack === CH.QUARANTINE);
    const apts = data.apartments.filter((a) => a.rack !== CH.QUARANTINE); // KPI produksi saja
    const occupied = apts.filter((a) => a.status === 'terisi' || a.status === 'perlu cek').length;
    const ready = apts.filter((a) => a.status === 'siap panen').length;
    const batch = data.batches.find((b) => b.id === CH.store.batchId);
    return `
      <div class="card col-3 kpi"><span class="kpi__label">Apartemen terisi</span><span class="kpi__value">${occupied} <small>/ ${apts.length}</small></span><span class="kpi__note">Karantina ${quarantine.filter((a) => a.status !== 'kosong').length} / ${quarantine.length} terisi</span></div>
      <div class="card col-3 kpi"><span class="kpi__label">Survival Rate</span><span class="kpi__value">${batch && batch.sr != null ? fmt.pct(batch.sr) : '—'}</span><span class="kpi__note good">Target ≥ 90%</span></div>
      <div class="card col-3 kpi"><span class="kpi__label">FCR</span><span class="kpi__value">—</span><span class="kpi__note">Dihitung saat panen · target 2,0–2,8</span></div>
      <div class="card col-3 kpi"><span class="kpi__label">Siap panen</span><span class="kpi__value">${ready} <small>box</small></span><span class="kpi__note bad">${batch ? 'Mulai hari ke-' + esc(batch.totalDays) : ''}</span></div>`;
  }

  function carapace() {
    const rackIds = CH.racks();
    const racks = rackIds.map((r) => {
      const inRack = data.apartments.filter((a) => a.rack === r);
      const dots = inRack
        .map((a, i) => `<button class="dot dot--${esc(slug(a.status))}" tabindex="${i ? -1 : 0}" data-code="${esc(a.code)}" aria-label="${esc(a.code)}, ${STATUS_LABEL[a.status]}" title="${esc(a.code)} · ${STATUS_LABEL[a.status]}"></button>`).join('');
      return `<div class="rack${r === CH.QUARANTINE ? ' rack--karantina' : ''}"><div class="rack__head"><b>Rak ${esc(r)}</b><span class="mono">${inRack.length} box</span></div><div class="rack__dots">${dots}</div></div>`;
    }).join('');
    const n = (s) => data.apartments.filter((a) => a.status === s).length;
    const legend = ['terisi', 'kosong', 'siap panen', 'perlu cek'].map((s) => `<span class="legend"><i class="dot dot--${slug(s)}"></i>${STATUS_LABEL[s]} ${n(s)}</span>`).join('');
    return `<div class="card col-8"><div class="section-head"><h2>Peta carapace</h2><div class="row"><span class="count">${data.apartments.length} apartemen · ${rackIds.filter((r) => r !== CH.QUARANTINE).length} rak + karantina</span>${CH.auth.can('budidaya.rak', 'I') ? `<a class="btn btn--sm" href="${CH.baseUrl}/budidaya/rak"><svg class="icon"><use href="#i-plus"/></svg>Tambah box</a>` : ''}</div></div><div class="racks">${racks}</div><div class="row row--wrap legend-row">${legend}</div></div>`;
  }

  function alerts() {
    const items = data.alerts.length
      ? data.alerts.map((a) => `<div class="alert alert--${esc(a.level)}"><b>${esc(a.title)}</b><span>${esc(a.detail)}</span>${a.apt ? `<button class="btn btn--sm alert__btn" data-apt="${esc(a.apt)}">Tinjau</button>` : ''}</div>`).join('')
      : '<div class="empty"><b>Tidak ada peringatan</b><span>Semua parameter dalam batas aman.</span></div>';
    return `<div class="card col-4"><div class="section-head"><h2>Peringatan dini</h2><span class="count">${data.alerts.length} aktif</span></div><div class="stack">${items}</div></div>`;
  }

  function compliance() {
    if (!data.tasksToday.length) return '<div class="card col-12 empty"><b>Belum ada tugas tercatat hari ini</b><span>Kepatuhan tugas tampil setelah pekerja mencatat tugas harian di aplikasi mobile.</span></div>';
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
      const daysLeft = f.dailyUsage > 0 ? Math.floor(f.stock / f.dailyUsage) + ' hari' : '—';
      const low = f.stock <= f.minStock;
      const pct = CH.feedPct(f);
      return `<div class="feed-row">
        <div class="feed-info"><b>${esc(f.name)}</b><span class="feed-meta">${fmt.num(f.stock)} ${esc(f.unit)} · ${fmt.idr(f.price)}/${esc(f.unit)}</span></div>
        <div class="feed-bar-wrap"><div class="feed-bar ${low ? 'feed-bar--low' : ''}" style="width:${pct}%"></div></div>
        <div class="feed-days ${low ? 'bad' : ''}">${daysLeft}</div>
      </div>`;
    }).join('');
    const totalValue = items.reduce((s, f) => s + f.stock * f.price, 0);
    const lowCount = items.filter((f) => f.stock <= f.minStock).length;
    const badge = lowCount ? `<span class="pill pill--danger">${lowCount} stok rendah</span>` : '<span class="pill pill--success">Aman</span>';
    const link = CH.auth.can('pakan.stok') ? `<a class="btn btn--sm" href="${CH.baseUrl}/pakan">Lihat pakan</a>` : '';
    return `<div class="card col-6"><div class="section-head"><h2>Stok pakan</h2><div class="row">${badge}${link}</div></div>
      <div class="feed-list">${rows}</div>
      <div class="feed-footer"><span>Nilai total stok</span><b>${fmt.idr(totalValue)}</b></div></div>`;
  }

  /** Rata-rata bobot sampel per hari penimbangan (mingguan, PRD) dari server (data.weightTrend: [[hari, gram]]). */
  function trend(batch) {
    const pts = data.weightTrend;
    if (!pts.length) return '<div class="card col-6 empty"><b>Belum ada sampel bobot</b><span>Tren bobot tampil setelah bobot sampel dicatat di Input manual atau aplikasi lapangan.</span></div>';
    const [firstDay, first] = pts[0];
    const [lastDay, now] = pts[pts.length - 1];
    const week = pts.slice().reverse().find((p) => p[0] <= lastDay - 7); // titik terdekat ≥ 7 hari sebelumnya
    const diff = week ? now - week[1] : null;
    const max = Math.max(50, Math.ceil((Math.max(...pts.map((p) => p[1])) * 1.2) / 50) * 50);
    const xMax = Math.max(batch.totalDays, lastDay); // batch yang melewati masa pembesaran tetap tergambar utuh
    const svg = CH.charts.line([{ name: 'Batch ini', points: pts }], {
      unit: ' g', min: 0, max, step: 50, xMax, xTicks: [0, 1, 2, 3, 4, 5].map((i) => Math.round((xMax * i) / 5)),
      label: `Bobot rata-rata sampel mingguan, ${fmt.num(first)} gram pada hari ke-${firstDay} menjadi ${fmt.num(now)} gram pada hari ke-${lastDay}`
    });
    const pill = diff === null ? '' : diff >= 0
      ? `<span class="pill pill--success"><svg class="icon"><use href="#i-up"/></svg>+${fmt.num(diff)} g · 7 hari</span>`
      : `<span class="pill pill--danger">${fmt.num(diff)} g · 7 hari</span>`;
    return `<div class="card col-6"><div class="section-head"><h2>Tren bobot</h2>${pill}</div><p class="kpi__label">Rata-rata sampel mingguan · hari ke-${lastDay}</p><p class="kpi__value" style="margin-bottom:8px">${fmt.num(now)} <small>g / ekor</small></p>${svg}</div>`;
  }

  CH.router.register('beranda', {
    needsBatch: true,
    render(root) {
      const batch = data.batches.find((b) => b.id === CH.store.batchId);
      if (batch.status !== 'berjalan') {
        const note = batch.status === 'selesai' ? 'Batch ini sudah selesai. Lihat hasil akhirnya di menu Analitik.' : 'Batch ini belum dimulai. Atur apartemen dan jadwalnya di menu Budidaya.';
        root.innerHTML = `<div class="grid"><div class="card col-12 kpi"><span class="kpi__label">${esc(batch.id)} · ${esc(batch.name)}</span><span class="kpi__value">${esc(batch.apartments)} <small>apartemen · ${esc(batch.status)}</small></span>${batch.sr != null ? `<span class="kpi__note good">Survival Rate ${fmt.pct(batch.sr)}</span>` : ''}</div><div class="card col-12 empty"><b>Tidak ada data harian</b><span>${note}</span></div></div>`;
        return;
      }
      root.innerHTML = `<div class="grid">${kpis()}${carapace()}${alerts()}${feedStock()}${trend(batch)}${compliance()}</div>`;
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
        const btn = e.target.closest('[data-apt]');
        if (btn) CH.ui.openApartmentDrawer(btn.dataset.apt, btn);
      });
    }
  });
})();
