/* CrabHub web — Pakan › Penyesuaian stok. Dokumen POSTED tidak pernah diedit; koreksi = transaksi ADJUSTMENT baru di buku stok. */
(function () {
  const { data, fmt, esc } = CH;
  const REASONS = { hitung: 'Hitung fisik', rusak: 'Rusak', tumpah: 'Tumpah', kedaluwarsa: 'Kedaluwarsa', lainnya: 'Lainnya' };
  const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  const round = (n) => Math.round(n * 1000) / 1000; // hindari 8.5 - 8.4 = 0.0999…
  const toNum = (s) => {
    const t = String(s == null ? '' : s).trim().replace(',', '.');
    return /^\d+(\.\d+)?$/.test(t) ? parseFloat(t) : null;
  };
  const isoToday = () => { const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };
  const dateLabel = (iso) => { const [y, m, d] = iso.split('-'); return `${+d} ${MONTHS[+m - 1]} ${y}`; };
  const kg = (n) => (n > 0 ? '+' : n < 0 ? '−' : '') + fmt.num(Math.abs(n)) + ' kg';
  const diffPill = (n) => `<span class="pill ${n > 0 ? 'pill--success' : 'pill--danger'}">${kg(n)}</span>`;

  /** Validasi penyesuaian: { itemId, physical, reason, note } → { field: pesan }; objek kosong berarti valid. */
  function validateAdjustment(input, feedStock) {
    const errors = {};
    const v = input || {};
    const item = feedStock.find((f) => f.id === v.itemId);
    const qty = toNum(v.physical);
    if (!item) errors.itemId = 'Pilih item pakan.';
    if (qty == null) errors.physical = 'Masukkan stok fisik (angka ≥ 0).';
    else if (item && round(qty - item.stock) === 0) errors.physical = 'Sama dengan stok sistem; tidak ada selisih.';
    if (!REASONS[v.reason]) errors.reason = 'Pilih alasan.';
    else if (v.reason === 'lainnya' && !String(v.note || '').trim()) errors.note = 'Catatan wajib bila alasan Lainnya.';
    return errors;
  }
  window.validateAdjustment = validateAdjustment;
  CH.validateAdjustment = validateAdjustment;

  const priceOf = (name) => (data.feedStock.find((f) => f.name === name) || { price: 0 }).price;

  function kpis() {
    const month = isoToday().slice(0, 7);
    const list = data.stockAdjustments.filter((s) => s.date.startsWith(month));
    const totalKg = round(list.reduce((s, a) => s + a.qtyKg, 0));
    const value = list.reduce((s, a) => s + a.qtyKg * priceOf(a.item), 0);
    return `
      <div class="card col-4 kpi"><span class="kpi__label">Penyesuaian bulan ini</span><span class="kpi__value">${list.length} <small>dokumen</small></span><span class="kpi__note">${MONTHS[+month.slice(5) - 1]} ${month.slice(0, 4)}</span></div>
      <div class="card col-4 kpi"><span class="kpi__label">Total selisih</span><span class="kpi__value">${kg(totalKg)}</span><span class="kpi__note ${totalKg < 0 ? 'bad' : ''}">${totalKg < 0 ? 'Stok fisik lebih sedikit' : 'Stok fisik sesuai/lebih'}</span></div>
      <div class="card col-4 kpi"><span class="kpi__label">Nilai selisih</span><span class="kpi__value">${value < 0 ? '−' : ''}${fmt.idr(Math.abs(value))}</span><span class="kpi__note">Harga beli terakhir</span></div>`;
  }

  function formCard() {
    const field = (key, label, control, hint) => `<div class="field"><label for="adj-${key}">${label}</label>${control}${hint ? `<span class="field-hint">${hint}</span>` : ''}<span class="field-error" id="adj-${key}-err" data-err="${key}"></span></div>`;
    const attrs = (key) => `id="adj-${key}" name="${key}" aria-describedby="adj-${key}-err"`;
    return `<div class="card col-5"><div class="section-head"><h2>Penyesuaian baru</h2></div>
      <form data-adj novalidate class="stack">
        ${field('itemId', 'Item pakan', `<select class="select" ${attrs('itemId')}><option value="">Pilih item</option>${data.feedStock.map((f) => `<option value="${esc(f.id)}">${esc(f.name)}</option>`).join('')}</select>`)}
        <div class="field"><label for="adj-system">Stok sistem (kg)</label><input class="input" id="adj-system" readonly value="—" /></div>
        ${field('physical', 'Stok fisik (kg)', `<input class="input" type="number" min="0" step="0.1" inputmode="decimal" ${attrs('physical')} />`)}
        <div class="field"><span class="field-hint">Selisih</span><output id="adj-diff" for="adj-itemId adj-physical" aria-live="polite"><b>—</b></output></div>
        ${field('reason', 'Alasan', `<select class="select" ${attrs('reason')}><option value="">Pilih alasan</option>${Object.entries(REASONS).map(([k, l]) => `<option value="${k}">${l}</option>`).join('')}</select>`)}
        ${field('note', 'Catatan', `<textarea class="input" rows="2" style="padding:10px 12px" ${attrs('note')}></textarea>`, 'Wajib bila alasan Lainnya')}
        <div class="modal-actions"><button type="submit" class="btn btn--primary">Posting penyesuaian…</button></div>
      </form></div>`;
  }

  function historyCard() {
    const rows = data.stockAdjustments.map((s) => `<tr><td class="mono">${esc(s.docNo)}</td><td class="mono">${esc(dateLabel(s.date))}</td><td>${esc(s.item)}</td><td class="num">${diffPill(s.qtyKg)}</td>
      <td>${esc(REASONS[s.reason] || s.reason)}${s.note ? `<div class="muted">${esc(s.note)}</div>` : ''}</td><td>${esc(s.by)}</td><td><span class="pill pill--success">${esc(s.status)}</span></td></tr>`).join('');
    return `<div class="card card--flush col-7"><div class="section-head card-pad"><h2>Riwayat penyesuaian</h2><span class="count">${data.stockAdjustments.length} dokumen</span></div>
      <div class="table-wrap"><table class="table"><thead><tr><th>No. dokumen</th><th>Tanggal</th><th>Item</th><th class="num">Selisih</th><th>Alasan</th><th>Oleh</th><th>Status</th></tr></thead><tbody>${rows}</tbody></table></div></div>`;
  }

  function nextDocNo() {
    const year = isoToday().slice(0, 4);
    const max = Math.max(0, ...data.stockAdjustments.filter((s) => s.docNo.startsWith(`ADJ-${year}-`)).map((s) => +s.docNo.slice(-4)));
    return `ADJ-${year}-${String(max + 1).padStart(4, '0')}`;
  }

  // shortcut: hanya di memori; POST /crab/ajax/stock-adjustment saat backend ada.
  function post(item, qty, v) {
    const entry = { id: 's' + Date.now(), docNo: nextDocNo(), item: item.name, qtyKg: round(qty - item.stock), reason: v.reason, note: String(v.note || '').trim(), by: (CH.user && CH.user.name) || 'Anda', date: isoToday(), status: 'POSTED' };
    item.stock = qty;
    data.stockAdjustments.unshift(entry);
    return entry;
  }

  function confirmPost(form, trigger) {
    const v = Object.fromEntries(new FormData(form));
    const errors = validateAdjustment(v, data.feedStock);
    let first = null;
    form.querySelectorAll('[name]').forEach((el) => {
      const msg = errors[el.name] || '';
      form.querySelector(`[data-err="${el.name}"]`).textContent = msg;
      el.setAttribute('aria-invalid', String(!!msg));
      if (msg && !first) first = el;
    });
    if (first) return first.focus();
    const item = data.feedStock.find((f) => f.id === v.itemId);
    const qty = toNum(v.physical);
    const body = CH.ui.modal.open('Posting penyesuaian', `<p><b>${esc(item.name)}</b>: stok sistem ${fmt.num(item.stock)} kg → stok fisik ${fmt.num(qty)} kg (${diffPill(round(qty - item.stock))}).</p>
      <p class="muted" style="margin-top:8px">Setelah POSTED, dokumen tidak bisa diedit atau dihapus. Kesalahan dikoreksi lewat penyesuaian baru.</p>
      <div class="modal-actions"><button class="btn" data-cancel>Batal</button><button class="btn btn--primary" data-ok>Posting</button></div>`, trigger);
    body.onclick = (e) => {
      if (e.target.closest('[data-cancel]')) return CH.ui.modal.close();
      if (!e.target.closest('[data-ok]')) return;
      const entry = post(item, qty, v);
      CH.ui.modal.close(true);
      CH.ui.toast(`Penyesuaian ${entry.docNo} diposting (contoh)`);
      CH.router.go();
    };
  }

  function updateLive(form) {
    const item = data.feedStock.find((f) => f.id === form.elements.itemId.value);
    const qty = toNum(form.elements.physical.value);
    form.querySelector('#adj-system').value = item ? fmt.num(item.stock) : '—';
    form.querySelector('#adj-diff').innerHTML = item && qty != null ? (round(qty - item.stock) ? diffPill(round(qty - item.stock)) : '<b>0 kg</b>') : '<b>—</b>';
  }

  CH.router.register('penyesuaian', {
    render(root) {
      const batch = data.batches.find((b) => b.id === CH.store.batchId);
      const head = `<div class="row row--between row--wrap" style="margin-bottom:20px"><p class="eyebrow">${esc(batch.id)} · ${esc(batch.name)}</p></div>`;
      if (batch.status !== 'berjalan') {
        root.innerHTML = head + `<div class="card empty"><b>Tidak ada penyesuaian stok</b><span>${batch.status === 'selesai' ? 'Batch ini sudah selesai. Lihat riwayat di arsip.' : 'Batch ini belum dimulai. Penyesuaian stok tersedia setelah batch berjalan.'}</span></div>`;
        return;
      }
      root.innerHTML = head + `<div class="grid">${kpis()}${formCard()}${historyCard()}</div>`;
      const form = root.querySelector('[data-adj]');
      form.addEventListener('input', () => updateLive(form));
      form.addEventListener('change', () => updateLive(form));
      form.addEventListener('submit', (e) => { e.preventDefault(); confirmPost(form, e.submitter); });
    }
  });
})();
