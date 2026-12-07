/* CrabHub web (dari design/desktop/js) — menu Pakan (stok & riwayat pakan) */
(function () {
  const { data, fmt, esc } = CH;

  function kpis(items) {
    const units = [...new Set(items.map((f) => f.unit))];
    const sum = (k) => items.reduce((s, f) => s + f[k], 0);
    // Total jumlah hanya bermakna bila semua pakan satu satuan.
    const total = (k, per = '') => (units.length === 1 ? `${fmt.num(sum(k))} <small>${esc(units[0])}${per}</small>` : '—');
    const totalValue = items.reduce((s, f) => s + f.stock * f.price, 0);
    const lowCount = items.filter((f) => f.stock <= f.minStock).length;
    return `
      <div class="card col-3 kpi"><span class="kpi__label">Total stok</span><span class="kpi__value">${total('stock')}</span><span class="kpi__note">${items.length} jenis pakan</span></div>
      <div class="card col-3 kpi"><span class="kpi__label">Nilai stok</span><span class="kpi__value">${fmt.idr(totalValue)}</span><span class="kpi__note">Harga rata-rata stok</span></div>
      <div class="card col-3 kpi"><span class="kpi__label">Pemakaian harian</span><span class="kpi__value">${total('dailyUsage', '/hari')}</span><span class="kpi__note">Rata-rata 7 hari</span></div>
      <div class="card col-3 kpi"><span class="kpi__label">Stok rendah</span><span class="kpi__value">${lowCount} <small>item</small></span><span class="kpi__note ${lowCount ? 'bad' : 'good'}">${lowCount ? 'Perlu restok segera' : 'Semua aman'}</span></div>`;
  }

  function stockCards(items) {
    return items.map((f) => {
      const daysLeft = f.dailyUsage > 0 ? Math.floor(f.stock / f.dailyUsage) + ' hari' : '—';
      const low = f.stock <= f.minStock;
      const pct = CH.feedPct(f);
      const u = esc(f.unit);
      return `<div class="card col-6 pakan-card">
        <div class="row row--between"><b>${esc(f.name)}</b>${low ? '<span class="pill pill--danger">Rendah</span>' : '<span class="pill pill--success">Aman</span>'}</div>
        <div class="pakan-meta">${f.type ? esc(f.type[0].toUpperCase() + f.type.slice(1)) + ' · ' : ''}${fmt.idr(f.price)}/${u}</div>
        <div class="pakan-bar-row">
          <div class="feed-bar-wrap"><div class="feed-bar ${low ? 'feed-bar--low' : ''}" style="width:${pct}%"></div></div>
          <span class="pakan-pct mono">${Math.round(pct)}%</span>
        </div>
        <div class="detail-grid">
          <div class="detail-cell"><span>Stok</span><b>${fmt.num(f.stock)} ${u}</b></div>
          <div class="detail-cell"><span>Min. stok</span><b>${fmt.num(f.minStock)} ${u}</b></div>
          <div class="detail-cell"><span>Pakai/hari</span><b>${fmt.num(f.dailyUsage)} ${u}</b></div>
          <div class="detail-cell"><span>Sisa</span><b class="${low ? 'bad' : ''}">${daysLeft}</b></div>
        </div>
        <div class="row row--wrap">${CH.auth.can('pakan.penyesuaian', 'I') ? `<a class="btn btn--sm" href="${CH.baseUrl}/pakan/penyesuaian">Perbarui stok</a>` : ''}${CH.auth.can('pakan.stok', 'I') ? `<button class="btn btn--sm" data-buy="${esc(f.id)}">Catat pembelian</button>` : ''}</div>
      </div>`;
    }).join('');
  }

  function purchaseHistory() {
    if (!data.purchases.length) return '<p class="card-pad muted">Belum ada pembelian tercatat.</p>';
    const rows = data.purchases.map((h) => `<tr><td class="mono">${esc(h.docNo)}</td><td class="mono">${esc(h.date)}</td><td>${esc(h.item)}</td><td class="num">${fmt.num(h.qty)} ${esc(h.unit)}</td><td class="num">${fmt.idr(h.price)}</td><td class="num">${fmt.idr(h.qty * h.price)}</td><td>${esc(h.note)}</td></tr>`).join('');
    return `<div class="table-wrap"><table class="table"><thead><tr><th>No. dokumen</th><th>Tanggal</th><th>Item</th><th class="num">Jumlah</th><th class="num">Harga/satuan</th><th class="num">Total</th><th>Pemasok/catatan</th></tr></thead><tbody>${rows}</tbody></table></div>`;
  }

  /** Penerimaan pakan (F-24): POST /crab/ajax/pakan/penerimaan; stok & harga rata-rata dihitung server. */
  function buy(item, trigger) {
    const field = (k, label, attrs) => `<div class="field"><label for="buy-${k}">${label}</label><input class="input" id="buy-${k}" name="${k}" ${attrs} aria-describedby="buy-${k}-err" /><span class="field-error" id="buy-${k}-err" data-err="${k}"></span></div>`;
    const body = CH.ui.modal.open('Catat pembelian · ' + item.name, `<form class="stack" novalidate>
      ${field('qty', `Jumlah (${esc(item.unit)})`, 'inputmode="decimal" required')}${field('price', `Harga per ${esc(item.unit)} (Rp)`, 'inputmode="numeric" required')}${field('note', 'Pemasok / catatan', 'maxlength="200"')}
      <div class="modal-actions"><button type="button" class="btn" data-close-panel>Batal</button><button type="submit" class="btn btn--primary">Posting penerimaan</button></div></form>`, trigger);
    const form = body.querySelector('form');
    form.addEventListener('submit', (e) => {
      e.preventDefault();
      const v = Object.fromEntries(new FormData(form));
      const qty = String(v.qty).trim().replace(',', '.'), price = String(v.price).replace(/[.\s]/g, '');
      const errors = { qty: +qty > 0 ? '' : 'Masukkan jumlah lebih dari 0.', price: /^\d+$/.test(price) && +price > 0 ? '' : 'Masukkan harga lebih dari 0.' };
      Object.entries(errors).forEach(([k, m]) => { form.querySelector(`[data-err="${k}"]`).textContent = m; form.elements[k].setAttribute('aria-invalid', String(!!m)); });
      if (errors.qty || errors.price) return form.elements[errors.qty ? 'qty' : 'price'].focus();
      e.submitter.disabled = true;
      CH.send('POST', 'pakan/penerimaan', { itemId: item.id, qty, price, note: v.note }).catch(() => { e.submitter.disabled = false; });
    });
  }

  // Stok milik gudang tambak, bukan batch: tampil apa pun batch pilihannya (juga sebelum batch pertama).
  CH.router.register('pakan', {
    render(root) {
      const items = data.feedStock;
      root.innerHTML = `<div class="grid">${kpis(items)}
        <div class="section-head col-12 pakan-head"><h2>Stok pakan saat ini</h2><span class="count">${items.length} jenis</span></div>
        ${stockCards(items)}
        <div class="card col-12 card--flush"><div class="section-head card-pad"><h2>Riwayat pembelian</h2><span class="count">${data.purchases.length} terakhir</span></div>${purchaseHistory()}</div>
      </div>`;
      root.querySelector('.grid').addEventListener('click', (e) => { const t = e.target.closest('[data-buy]'); if (t) buy(items.find((f) => f.id === t.dataset.buy), t); });
    }
  });
})();
