/* CrabHub web (dari design/desktop/js) — menu Analitik (F-06, F-08) */
(function () {
  const { data, fmt, esc } = CH;

  /** Laba per apartemen: pendapatan proyeksi − biaya; null bila belum ada pendapatan. */
  function profitOf(a) {
    return a.revenueIdr == null ? null : a.revenueIdr - a.costIdr;
  }
  window.profitOf = profitOf;
  CH.profitOf = profitOf;

  function summary() {
    const occ = data.apartments.filter((a) => a.status !== 'kosong');
    const cost = occ.reduce((s, a) => s + a.costIdr, 0);
    const revenue = occ.reduce((s, a) => s + (a.revenueIdr || 0), 0);
    return { count: occ.length, cost, revenue, profit: revenue - cost, margin: ((revenue - cost) / revenue) * 100, hpp: cost / occ.length };
  }

  function kpis(s) {
    return `
      <div class="card col-3 kpi"><span class="kpi__label">HPP per ekor</span><span class="kpi__value">${fmt.idr(s.hpp)}</span><span class="kpi__note">${s.count} ekor aktif</span></div>
      <div class="card col-3 kpi"><span class="kpi__label">Total biaya</span><span class="kpi__value">${fmt.idr(s.cost)}</span><span class="kpi__note">Bibit, pakan, operasional</span></div>
      <div class="card col-3 kpi"><span class="kpi__label">Margin proyeksi</span><span class="kpi__value">${fmt.pct(s.margin)}</span><span class="kpi__note ${s.margin > 0 ? 'good' : 'bad'}">Jual Rp 150/g</span></div>
      <div class="card col-3 kpi"><span class="kpi__label">Laba proyeksi</span><span class="kpi__value">${fmt.idr(s.profit)}</span><span class="kpi__note ${s.profit > 0 ? 'good' : 'bad'}">Pada panen hari ke-30</span></div>`;
  }

  function profitPill(p) {
    if (p == null) return '<span class="muted">—</span>';
    return p >= 0
      ? `<span class="pill pill--success"><svg class="icon"><use href="#i-up"/></svg>Untung ${fmt.idr(p)}</span>`
      : `<span class="pill pill--danger"><svg class="icon"><use href="#i-down"/></svg>Rugi ${fmt.idr(-p)}</span>`;
  }

  function profitTable(host) {
    const base = data.apartments.filter((a) => a.status !== 'kosong').map((a) => Object.assign({ profit: profitOf(a) }, a));
    const st = { q: '', key: 'profit', dir: -1 };
    host.innerHTML = `
      <div class="toolbar"><label class="search" style="width:260px"><svg class="icon"><use href="#i-search"/></svg><input data-q type="search" placeholder="Cari kode apartemen…" aria-label="Cari kode apartemen" /></label><span class="count mono" data-count></span></div>
      <div class="table-wrap table-scroll"><table class="table"><thead><tr><th>Kode</th><th>Rak</th>
        <th class="num"><button class="th-sort" data-sort="costIdr" aria-pressed="false">Biaya<svg class="icon"><use href="#i-sort"/></svg></button></th>
        <th class="num"><button class="th-sort" data-sort="revenueIdr" aria-pressed="false">Pendapatan proyeksi<svg class="icon"><use href="#i-sort"/></svg></button></th>
        <th><button class="th-sort" data-sort="profit" aria-pressed="true">Laba<svg class="icon"><use href="#i-sort"/></svg></button></th></tr></thead><tbody></tbody></table></div>`;
    const tbody = host.querySelector('tbody');
    function draw() {
      let rows = base.filter((a) => a.code.toLowerCase().includes(st.q.toLowerCase()));
      rows.sort((a, b) => {
        const x = a[st.key], y = b[st.key];
        if (x == null && y == null) return 0;
        if (x == null) return 1;
        if (y == null) return -1;
        return (x - y) * st.dir;
      });
      tbody.innerHTML = rows.length
        ? rows.map((a) => `<tr><td class="mono">${esc(a.code)}</td><td>Rak ${esc(a.rack)}</td><td class="num">${fmt.idr(a.costIdr)}</td><td class="num">${a.revenueIdr == null ? '—' : fmt.idr(a.revenueIdr)}</td><td>${profitPill(a.profit)}</td></tr>`).join('')
        : '<tr><td colspan="5"><div class="empty"><b>Tidak ada apartemen yang cocok</b><span>Periksa kode yang dicari.</span></div></td></tr>';
      host.querySelector('[data-count]').textContent = rows.length + ' apartemen';
      host.querySelectorAll('[data-sort]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.sort === st.key)));
    }
    host.addEventListener('input', (e) => { if (e.target.matches('[data-q]')) { st.q = e.target.value.trim(); draw(); } });
    host.addEventListener('click', (e) => {
      const b = e.target.closest('[data-sort]');
      if (!b) return;
      st.dir = st.key === b.dataset.sort ? -st.dir : -1;
      st.key = b.dataset.sort;
      draw();
    });
    draw();
  }

  CH.router.register('analitik', {
    render(root) {
      const batch = data.batches.find((b) => b.id === CH.store.batchId);
      const head = `<div class="row row--between row--wrap" style="margin-bottom:20px"><p class="eyebrow">${esc(batch.id)} · ${esc(batch.name)}</p>
        <div class="row"><button class="btn" data-toast="Laporan PDF diunduh (contoh)"><svg class="icon"><use href="#i-download"/></svg>Unduh PDF</button>
        <button class="btn" data-toast="Laporan Excel diunduh (contoh)"><svg class="icon"><use href="#i-download"/></svg>Unduh Excel</button></div></div>`;
      if (batch.status !== 'berjalan') {
        root.innerHTML = head + `<div class="card empty"><b>Belum ada data keuangan</b><span>${batch.status === 'selesai' ? 'Laporan akhir batch ini ada di arsip PDF.' : 'Batch ini belum dimulai.'}</span></div>`;
      } else {
        const s = summary();
        const d = CH.charts.donut([
          { label: 'Bibit', value: data.costs.bibit, cls: 'c1' },
          { label: 'Pakan', value: data.costs.pakan, cls: 'c2' },
          { label: 'Operasional', value: data.costs.operasional, cls: 'c3' }
        ], fmt.idr(s.cost).replace('Rp ', 'Rp'));
        const { fcr, sr, totalDays } = CRAB_TREND;
        const dayTicks = [0, 6, 12, 18, 24, 30];
        root.innerHTML = head + `<div class="grid">${kpis(s)}
          <div class="card col-5"><div class="section-head"><h2>Rincian biaya</h2><span class="count">${fmt.idr(s.cost)}</span></div><div class="row donut-row">${d.svg}${d.legend}</div></div>
          <div class="card col-7"><div class="section-head"><h2>FCR kumulatif</h2><span class="pill pill--success">Target 2,0–2,8</span></div>${CH.charts.line([{ name: 'FCR', points: CH.charts.daily(fcr.values, fcr.startDay) }], { min: 1.5, max: 3.5, step: 0.5, xMin: fcr.startDay, xMax: 18, xTicks: [3, 6, 9, 12, 15, 18], band: [2.0, 2.8], label: 'FCR kumulatif harian, turun dari 2,9 ke 2,3 dan masuk rentang target' })}</div>
          <div class="card col-5"><div class="section-head"><h2>Survival Rate harian</h2><span class="pill pill--success">Target ≥ 90%</span></div>${CH.charts.line([{ name: 'Batch ini', points: CH.charts.daily(sr.current) }, { name: 'Batch Desember', points: CH.charts.daily(sr.previous), muted: true }], { width: 380, height: 210, min: 88, max: 100, step: 4, xMax: totalDays, xTicks: dayTicks, band: [90, 100], unit: '%', label: 'Survival Rate harian, turun ke 94,2 persen pada hari ke-18, di atas batch Desember' })}</div>
          <div class="card col-7"><div class="section-head"><h2>Laba per apartemen</h2></div><div id="profitHost"></div></div></div>`;
        profitTable(root.querySelector('#profitHost'));
      }
      root.querySelector('.row--between').addEventListener('click', (e) => { const t = e.target.closest('[data-toast]'); if (t) CH.ui.toast(t.dataset.toast); });
    }
  });
})();
