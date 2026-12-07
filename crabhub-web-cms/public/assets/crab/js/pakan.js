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
        <div class="row row--wrap">${CH.auth.can('pakan.penyesuaian', 'I') ? `<a class="btn btn--sm" href="${CH.baseUrl}/pakan/penyesuaian">Perbarui stok</a>` : ''}${CH.auth.can('pakan.stok', 'I') ? `<button class="btn btn--sm" data-buy="${esc(f.id)}">Catat pembelian</button>` : ''}${CH.auth.can('pakan.stok', 'D') ? `<button class="btn btn--sm btn--danger" data-del="${esc(f.id)}">Hapus</button>` : ''}</div>
      </div>`;
    }).join('');
  }

  function purchaseHistory() {
    if (!data.purchases.length) return '<p class="card-pad muted">Belum ada pembelian tercatat.</p>';
    const rows = data.purchases.map((h) => `<tr><td class="mono">${esc(h.docNo)}</td><td class="mono">${esc(h.date)}</td><td>${esc(h.item)}</td><td class="num">${fmt.num(h.qty)} ${esc(h.unit)}</td><td class="num">${fmt.idr(h.price)}</td><td class="num">${fmt.idr(h.qty * h.price)}</td><td>${esc(h.note)}</td></tr>`).join('');
    return `<div class="table-wrap"><table class="table"><thead><tr><th>No. dokumen</th><th>Tanggal</th><th>Item</th><th class="num">Jumlah</th><th class="num">Harga/satuan</th><th class="num">Total</th><th>Pemasok/catatan</th></tr></thead><tbody>${rows}</tbody></table></div>`;
  }

  const field = (k, label, attrs) => `<div class="field"><label for="pk-${k}">${label}</label><input class="input" id="pk-${k}" name="${k}" ${attrs} aria-describedby="pk-${k}-err" /><span class="field-error" id="pk-${k}-err" data-err="${k}"></span></div>`;
  const actions = (submit) => `<div class="modal-actions"><button type="button" class="btn" data-close-panel>Batal</button><button type="submit" class="btn btn--primary">${submit}</button></div>`;

  /** Tampilkan pesan per field dan fokus ke field salah pertama; true bila semua valid. */
  function validate(form, errors) {
    Object.entries(errors).forEach(([k, m]) => { form.querySelector(`[data-err="${k}"]`).textContent = m; form.elements[k].setAttribute('aria-invalid', String(!!m)); });
    const bad = Object.keys(errors).find((k) => errors[k]);
    if (bad) form.elements[bad].focus();
    return !bad;
  }

  /** Penerimaan pakan (F-24): POST /crab/ajax/pakan/penerimaan; stok & harga rata-rata dihitung server. item null = pilih di form. */
  function buy(item, trigger) {
    const unit = item ? esc(item.unit) : 'satuan';
    const pick = item ? '' : `<div class="field"><label for="pk-itemId">Pakan</label><select class="select" id="pk-itemId" name="itemId">${data.feedStock.map((f) => `<option value="${esc(f.id)}">${esc(f.name)} (${esc(f.unit)})</option>`).join('')}</select></div>`;
    const body = CH.ui.modal.open(item ? 'Catat pembelian · ' + item.name : 'Catat pembelian', `<form class="stack" novalidate>
      ${pick}${field('qty', item ? `Jumlah (${unit})` : 'Jumlah', 'inputmode="decimal" required')}${field('price', `Harga per ${unit} (Rp)`, 'inputmode="numeric" required')}${field('note', 'Pemasok / catatan', 'maxlength="200"')}
      ${actions('Posting penerimaan')}</form>`, trigger);
    const form = body.querySelector('form');
    form.addEventListener('submit', (e) => {
      e.preventDefault();
      const v = Object.fromEntries(new FormData(form));
      const qty = String(v.qty).trim().replace(',', '.'), price = String(v.price).replace(/[.\s]/g, '');
      if (!validate(form, { qty: +qty > 0 ? '' : 'Masukkan jumlah lebih dari 0.', price: /^\d+$/.test(price) && +price > 0 ? '' : 'Masukkan harga lebih dari 0.' })) return;
      const btn = form.querySelector('[type=submit]');
      btn.disabled = true;
      CH.send('POST', 'pakan/penerimaan', { itemId: item ? item.id : v.itemId, qty, price, note: v.note }).catch(() => { btn.disabled = false; });
    });
  }

  /** Jenis pakan baru: POST /crab/ajax/pakan/jenis (aturan sama dengan Feed::addItem: nama 1–150, unik; satuan kg; stok 0). */
  function addType(trigger) {
    const types = [...new Set(data.feedStock.map((f) => f.type).filter(Boolean))];
    const body = CH.ui.modal.open('Tambah jenis pakan', `<form class="stack" novalidate>
      ${field('name', 'Nama pakan', 'maxlength="150" required')}${field('type', 'Jenis (mis. pelet, segar)', 'maxlength="30" list="pk-types"')}
      <datalist id="pk-types">${types.map((t) => `<option value="${esc(t)}"></option>`).join('')}</datalist>
      ${field('minStock', 'Stok minimum (kg)', 'inputmode="decimal" value="0" required')}
      <p class="field-hint">Satuan kg, stok awal 0. Stok di bawah minimum muncul di Peringatan dini.</p>
      ${actions('Simpan')}</form>`, trigger);
    const form = body.querySelector('form');
    form.addEventListener('submit', (e) => {
      e.preventDefault();
      const v = Object.fromEntries(new FormData(form));
      const name = String(v.name).trim(), min = String(v.minStock).trim().replace(',', '.');
      if (!validate(form, { name: name ? '' : 'Masukkan nama pakan.', minStock: /^\d+(\.\d+)?$/.test(min) ? '' : 'Masukkan angka 0 atau lebih.' })) return;
      const btn = form.querySelector('[type=submit]');
      btn.disabled = true;
      CH.send('POST', 'pakan/jenis', { name, type: String(v.type).trim(), minStock: min }).catch(() => { btn.disabled = false; });
    });
  }

  /** Hapus jenis pakan: DELETE /crab/ajax/pakan/jenis/<id>; server juga menolak bila masih ada stok di gudang batch. */
  function remove(f, trigger) {
    const body = CH.ui.modal.open('Hapus ' + f.name, f.stock > 0
      ? `<p>Stok ${esc(f.name)} masih ${fmt.num(f.stock)} ${esc(f.unit)}. Sesuaikan ke 0 dulu sebelum dihapus.</p><div class="modal-actions"><button class="btn" data-close-panel>Tutup</button></div>`
      : `<p>${esc(f.name)} tidak tampil lagi di stok dan pembelian baru. Riwayat pembelian tetap tersimpan.</p>
        <div class="modal-actions"><button class="btn" data-close-panel>Batal</button><button class="btn btn--danger" data-ok>Hapus pakan</button></div>`, trigger);
    const ok = body.querySelector('[data-ok]');
    if (ok) ok.onclick = () => { ok.disabled = true; CH.send('DELETE', 'pakan/jenis/' + encodeURIComponent(f.id)).catch(() => CH.ui.modal.close()); };
  }

  // Stok milik gudang tambak, bukan batch: tampil apa pun batch pilihannya (juga sebelum batch pertama).
  CH.router.register('pakan', {
    render(root) {
      const items = data.feedStock;
      const can = CH.auth.can('pakan.stok', 'I');
      const head = can ? `<button class="btn btn--sm" data-add-type><svg class="icon"><use href="#i-plus"/></svg>Tambah jenis pakan</button>${items.length ? '<button class="btn btn--sm btn--primary" data-buy-any>Catat pembelian</button>' : ''}` : '';
      root.innerHTML = `<div class="grid">${kpis(items)}
        <div class="section-head col-12 pakan-head"><h2>Stok pakan saat ini</h2><div class="row"><span class="count">${items.length} jenis</span>${head}</div></div>
        ${items.length ? stockCards(items) : `<div class="card col-12 empty"><b>Belum ada jenis pakan</b><span>${can ? 'Tambahkan jenis pakan, lalu catat pembelian untuk mengisi stok.' : 'Jenis pakan ditambahkan oleh pemilik atau manajer tambak.'}</span></div>`}
        <div class="card col-12 card--flush"><div class="section-head card-pad"><h2>Riwayat pembelian</h2><span class="count">${data.purchases.length} terakhir</span></div>${purchaseHistory()}</div>
      </div>`;
      root.querySelector('.grid').addEventListener('click', (e) => {
        const t = e.target.closest('[data-buy], [data-buy-any], [data-add-type], [data-del]');
        if (!t) return;
        if (t.matches('[data-add-type]')) addType(t);
        else if (t.dataset.del) remove(items.find((f) => f.id === t.dataset.del), t);
        else buy(t.dataset.buy ? items.find((f) => f.id === t.dataset.buy) : null, t);
      });
    }
  });
})();
