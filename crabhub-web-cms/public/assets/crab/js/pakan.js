/* CrabHub web (dari design/desktop/js) — menu Pakan (stok & riwayat pakan) */
(function () {
  const { data, fmt, esc } = CH;

  function kpis(items) {
    const totalKg = items.reduce((s, f) => s + f.stock, 0);
    const totalValue = items.reduce((s, f) => s + f.stock * f.price, 0);
    const dailyTotal = items.reduce((s, f) => s + f.dailyUsage, 0);
    const lowCount = items.filter((f) => f.stock <= f.minStock).length;
    return `
      <div class="card col-3 kpi"><span class="kpi__label">Total stok</span><span class="kpi__value">${fmt.num(totalKg)} <small>kg</small></span><span class="kpi__note">${items.length} jenis pakan</span></div>
      <div class="card col-3 kpi"><span class="kpi__label">Nilai stok</span><span class="kpi__value">${fmt.idr(totalValue)}</span><span class="kpi__note">Harga beli terakhir</span></div>
      <div class="card col-3 kpi"><span class="kpi__label">Pemakaian harian</span><span class="kpi__value">${fmt.num(dailyTotal)} <small>kg/hari</small></span><span class="kpi__note">Rata-rata 7 hari</span></div>
      <div class="card col-3 kpi"><span class="kpi__label">Stok rendah</span><span class="kpi__value">${lowCount} <small>item</small></span><span class="kpi__note ${lowCount ? 'bad' : 'good'}">${lowCount ? 'Perlu restok segera' : 'Semua aman'}</span></div>`;
  }

  function stockCards(items) {
    return items.map((f) => {
      const daysLeft = Math.floor(f.stock / f.dailyUsage);
      const low = f.stock <= f.minStock;
      const pct = Math.min(100, (f.stock / (f.minStock * 3)) * 100);
      return `<div class="card col-6 pakan-card">
        <div class="row row--between"><b>${esc(f.name)}</b>${low ? '<span class="pill pill--danger">Rendah</span>' : '<span class="pill pill--success">Aman</span>'}</div>
        <div class="pakan-meta">${esc(f.type[0].toUpperCase() + f.type.slice(1))} · ${fmt.idr(f.price)}/kg</div>
        <div class="pakan-bar-row">
          <div class="feed-bar-wrap"><div class="feed-bar ${low ? 'feed-bar--low' : ''}" style="width:${pct}%"></div></div>
          <span class="pakan-pct mono">${Math.round(pct)}%</span>
        </div>
        <div class="detail-grid">
          <div class="detail-cell"><span>Stok</span><b>${fmt.num(f.stock)} kg</b></div>
          <div class="detail-cell"><span>Min. stok</span><b>${fmt.num(f.minStock)} kg</b></div>
          <div class="detail-cell"><span>Pakai/hari</span><b>${fmt.num(f.dailyUsage)} kg</b></div>
          <div class="detail-cell"><span>Sisa</span><b class="${low ? 'bad' : ''}">${daysLeft} hari</b></div>
        </div>
        <div class="row row--wrap"><button class="btn btn--sm" data-toast="Stok ${esc(f.name)} diperbarui (contoh)">Perbarui stok</button><button class="btn btn--sm" data-toast="Pembelian ${esc(f.name)} dicatat (contoh)">Catat pembelian</button></div>
      </div>`;
    }).join('');
  }

  function purchaseHistory() {
    const history = [
      { date: '28 Okt 2026', item: 'Pelet Kepiting Premium', qty: 50, price: 28000, total: 1400000, supplier: 'PT Pakan Laut' },
      { date: '25 Okt 2026', item: 'Ikan Rucah Segar', qty: 30, price: 12000, total: 360000, supplier: 'Nelayan Lokal' },
      { date: '22 Okt 2026', item: 'Vitamin & Mineral Mix', qty: 5, price: 85000, total: 425000, supplier: 'CV Aqua Nutrisi' },
      { date: '20 Okt 2026', item: 'Kerang Halus', qty: 20, price: 15000, total: 300000, supplier: 'Nelayan Lokal' },
      { date: '15 Okt 2026', item: 'Pelet Kepiting Premium', qty: 50, price: 28000, total: 1400000, supplier: 'PT Pakan Laut' },
      { date: '10 Okt 2026', item: 'Ikan Rucah Segar', qty: 25, price: 12000, total: 300000, supplier: 'Nelayan Lokal' }
    ];
    const rows = history.map((h) => `<tr><td class="mono">${h.date}</td><td>${esc(h.item)}</td><td class="num">${h.qty} kg</td><td class="num">${fmt.idr(h.price)}</td><td class="num">${fmt.idr(h.total)}</td><td>${esc(h.supplier)}</td></tr>`).join('');
    return `<div class="table-wrap"><table class="table"><thead><tr><th>Tanggal</th><th>Item</th><th class="num">Jumlah</th><th class="num">Harga/kg</th><th class="num">Total</th><th>Pemasok</th></tr></thead><tbody>${rows}</tbody></table></div>`;
  }

  CH.router.register('pakan', {
    render(root) {
      const batch = data.batches.find((b) => b.id === CH.store.batchId);
      const items = data.feedStock;
      const head = `<div class="row row--between row--wrap" style="margin-bottom:20px"><p class="eyebrow">${esc(batch.id)} · ${esc(batch.name)}</p></div>`;
      if (batch.status !== 'berjalan') {
        root.innerHTML = head + `<div class="card empty"><b>Tidak ada data pakan</b><span>${batch.status === 'selesai' ? 'Batch ini sudah selesai. Lihat riwayat di arsip.' : 'Batch ini belum dimulai. Stok pakan akan tercatat setelah batch berjalan.'}</span></div>`;
        return;
      }
      root.innerHTML = head + `<div class="grid">${kpis(items)}
        <div class="section-head col-12 pakan-head"><h2>Stok pakan saat ini</h2><span class="count">${items.length} jenis</span></div>
        ${stockCards(items)}
        <div class="card col-12 card--flush"><div class="section-head card-pad"><h2>Riwayat pembelian</h2><span class="count">6 terakhir</span></div>${purchaseHistory()}</div>
      </div>`;
      root.querySelector('.grid').addEventListener('click', (e) => { const t = e.target.closest('[data-toast]'); if (t) CH.ui.toast(t.dataset.toast); });
    }
  });
})();
