/* CrabHub web — menu Catatan (F-12, F-17, F-25): entri HP yang bentrok, foto bukti, laporan air, panen draft. */
(function () {
  const { data, esc, fmt } = CH;
  const KIND = {
    stocking: 'Tebar', transfer: 'Pindah karantina', weight_sample: 'Timbang', mortality: 'Kematian', harvest: 'Panen',
    stock_transfer: 'Ambil pakan', feeding: 'Kasih pakan', water_log: 'Cek air', water_report: 'Laporan air',
    evidence_meta: 'Foto bukti', task_line: 'Centang tugas', task_complete: 'Selesai tugas'
  };
  const WHY = {
    APARTMENT_OCCUPIED: 'Box sudah terisi saat entri masuk.',
    FEEDING_DUPLICATE: 'Rak ini sudah diberi pakan pada tanggal yang sama.',
    STOCK_INSUFFICIENT: 'Stok pakan batch tidak cukup saat entri masuk.',
    BATCH_CLOSED: 'Batch sudah ditutup sebelum entri masuk.'
  };
  const SOURCE = { TASK: 'Tugas', MORTALITY: 'Kematian', WATER_REPORT: 'Laporan air', HARVEST: 'Panen', TRANSFER: 'Karantina' };
  const WATER = { OPEN: ['Baru', 'pill--danger'], ACKNOWLEDGED: ['Ditindaklanjuti', 'pill--amber'] };
  const when = (s) => (s ? esc(String(s).slice(0, 16).replace('T', ' ')) : '—');
  const canEdit = () => CH.auth.can('catatan.tinjau', 'E');
  const pill = (n) => (n ? ` <span class="pill pill--danger">${n}</span>` : '');
  const card = (title, count, body) => `<div class="card col-12"><div class="section-head"><h2>${title}</h2><span class="count">${count}</span></div>${body}</div>`;
  const empty = (t, s) => `<div class="empty"><b>${t}</b><span>${s}</span></div>`;

  /** Ringkasan isi entri untuk owner (payload apa adanya dari HP; nilai di-escape). */
  function summary(c) {
    const p = c.payload || {};
    const parts = [];
    if (p.apartment_code) parts.push('Box ' + p.apartment_code);
    if (p.to_apartment_code) parts.push('ke ' + p.to_apartment_code);
    if (p.rack_code) parts.push('Rak ' + p.rack_code);
    if (p.qty_kg != null) parts.push(fmt.num(+p.qty_kg) + ' kg');
    if (p.initial_weight_g != null) parts.push(fmt.g(p.initial_weight_g));
    if (p.weight_g != null) parts.push(fmt.g(p.weight_g));
    if (Array.isArray(p.lines)) parts.push(p.lines.length + ' item');
    return esc(parts.join(' · ') || '—');
  }

  function conflictsTab() {
    const list = data.conflicts;
    if (!list.length) return card('Perlu ditinjau', '0 entri', empty('Tidak ada entri yang bentrok', 'Entri dari aplikasi lapangan yang bertabrakan dengan data lain muncul di sini untuk diputuskan.'));
    const rows = list.map((c) => `<tr><td>${when(c.captured_at)}</td><td>${esc(c.worker)}</td><td>${esc(KIND[c.kind] || c.kind)}</td><td>${summary(c)}</td>
      <td><span class="pill pill--amber">${esc(c.error_code)}</span><div class="muted" style="margin-top:4px">${esc(WHY[c.error_code] || c.message || '')}</div></td>
      <td>${canEdit() ? `<button class="btn btn--sm" data-review="${c.id}">Putuskan…</button>` : ''}</td></tr>`).join('');
    return card('Perlu ditinjau', list.length + ' entri', `<div class="table-wrap"><table class="table"><thead><tr><th>Dicatat</th><th>Pekerja</th><th>Jenis</th><th>Isi</th><th>Bentrok</th><th></th></tr></thead><tbody>${rows}</tbody></table></div>`);
  }

  function review(id, trigger) {
    const c = data.conflicts.find((x) => x.id === id);
    const merge = c.error_code === 'FEEDING_DUPLICATE';
    const accept = merge ? 'Ganti dengan entri ini' : 'Terima';
    const body = CH.ui.modal.open('Putuskan entri ' + (KIND[c.kind] || c.kind), `
      <p><b>${esc(c.worker)}</b> · ${when(c.captured_at)} · ${summary(c)}</p>
      <p class="muted" style="margin-top:6px">${esc(WHY[c.error_code] || c.message || '')}</p>
      <p class="muted" style="margin-top:6px">${merge ? 'Ganti: pakan lama dibalik, pakan ini diposting. Gabung: jumlah keduanya diposting sebagai satu catatan.' : 'Terima menjalankan ulang entri dengan aturan yang sama; bila masih bentrok, entri tetap di sini.'}</p>
      <div class="field" style="margin-top:12px"><label for="rv-note">Alasan</label><textarea class="input" id="rv-note" rows="2" maxlength="500" style="padding:10px 12px" aria-describedby="rv-note-err"></textarea><span class="field-hint">Wajib bila ditolak (min. 5 karakter)</span><span class="field-error" id="rv-note-err"></span></div>
      <div class="modal-actions"><button class="btn" data-act="REJECT">Tolak</button>${merge ? '<button class="btn" data-act="MERGE">Gabung</button>' : ''}<button class="btn btn--primary" data-act="ACCEPT">${accept}</button></div>`, trigger);
    body.onclick = (e) => {
      const b = e.target.closest('[data-act]');
      if (!b) return;
      const note = body.querySelector('#rv-note').value.trim();
      if (b.dataset.act === 'REJECT' && note.length < 5) {
        body.querySelector('#rv-note-err').textContent = 'Tulis alasan penolakan (min. 5 karakter).';
        return body.querySelector('#rv-note').focus();
      }
      b.disabled = true;
      CH.send('PATCH', 'catatan/tinjau/' + id, { action: b.dataset.act, note }).catch(() => { b.disabled = false; });
    };
  }

  function galleryTab(filter) {
    const f = filter || {};
    const all = data.evidences;
    const opts = (vals, sel) => [...new Set(vals.filter(Boolean))].sort().map((v) => `<option ${v === sel ? 'selected' : ''}>${esc(v)}</option>`).join('');
    const list = all.filter((e) => (!f.date || String(e.capturedAt).startsWith(f.date)) && (!f.worker || e.worker === f.worker)
      && (!f.rack || e.rack === f.rack) && (!f.task || e.task === f.task));
    const filters = `<form data-gallery class="grid" style="gap:12px;margin-bottom:16px">
      <div class="field col-3"><label for="gf-date">Tanggal</label><input class="input" type="date" id="gf-date" name="date" value="${esc(f.date || '')}" /></div>
      <div class="field col-3"><label for="gf-worker">Pekerja</label><select class="select" id="gf-worker" name="worker"><option value="">Semua</option>${opts(all.map((e) => e.worker), f.worker)}</select></div>
      <div class="field col-3"><label for="gf-rack">Rak</label><select class="select" id="gf-rack" name="rack"><option value="">Semua</option>${opts(all.map((e) => e.rack), f.rack)}</select></div>
      <div class="field col-3"><label for="gf-task">Tugas</label><select class="select" id="gf-task" name="task"><option value="">Semua</option>${opts(all.map((e) => e.task), f.task)}</select></div></form>`;
    const tiles = list.map((e) => `<figure class="card" style="padding:10px;margin:0">
      ${e.status === 'RECEIVED' ? `<a href="${CH.baseUrl}/crab/evidence/${e.id}/view" target="_blank" rel="noopener"><img src="${CH.baseUrl}/crab/evidence/${e.id}/view" alt="Foto ${esc(SOURCE[e.source] || e.source)} ${esc(e.task || '')} oleh ${esc(e.worker)}" loading="lazy" style="width:100%;aspect-ratio:4/3;object-fit:cover;border-radius:8px" /></a>`
        : `<div class="empty" style="aspect-ratio:4/3"><b>Foto belum terkirim</b><span>Menunggu sinyal di HP pekerja</span></div>`}
      <figcaption style="margin-top:8px;font-size:13px"><b>${esc(e.task || SOURCE[e.source] || e.source)}</b>${e.rack ? ' · Rak ' + esc(e.rack) : ''}<div class="muted">${esc(e.worker)} · ${when(e.capturedAt)}</div></figcaption></figure>`).join('');
    return card('Foto bukti', list.length + ' foto', filters + (list.length ? `<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:14px">${tiles}</div>` : empty('Belum ada foto', all.length ? 'Tidak ada foto yang cocok dengan filter.' : 'Foto tugas, kematian, dan laporan air dari aplikasi lapangan tampil di sini.')));
  }

  function waterTab() {
    const list = data.waterReports;
    if (!list.length) return card('Laporan air', '0 laporan', empty('Tidak ada laporan air terbuka', 'Laporan masalah air dari pekerja muncul di sini sampai ditandai selesai.'));
    const rows = list.map((w) => `<tr><td>${when(w.capturedAt)}</td><td>Rak ${esc(w.rack)}</td><td><b>${esc(w.issue)}</b>${w.note ? `<div class="muted">${esc(w.note)}</div>` : ''}</td><td>${esc(w.worker)}</td>
      <td><span class="pill ${WATER[w.status][1]}">${WATER[w.status][0]}</span></td>
      <td>${canEdit() ? `${w.status === 'OPEN' ? `<button class="btn btn--sm" data-water="${w.id}" data-status="ACKNOWLEDGED">Tindak lanjuti</button> ` : ''}<button class="btn btn--sm" data-water="${w.id}" data-status="RESOLVED">Selesai</button>` : ''}</td></tr>`).join('');
    return card('Laporan air', list.length + ' laporan', `<div class="table-wrap"><table class="table"><thead><tr><th>Dicatat</th><th>Rak</th><th>Masalah</th><th>Pekerja</th><th>Status</th><th></th></tr></thead><tbody>${rows}</tbody></table></div>`);
  }

  function harvestTab() {
    const list = data.harvestDrafts;
    if (!list.length) return card('Panen draft', '0 dokumen', empty('Tidak ada panen menunggu posting', 'Panen yang dicatat pekerja di HP terkumpul per batch per tanggal; lengkapi pembeli dan harga lalu posting di sini.'));
    const rows = list.map((h) => `<tr><td>${esc(h.number)}</td><td>${esc(h.date)}</td><td>${esc(h.batch)}</td>
      <td>${h.grades.map((g) => `${esc(g.grade)} ${g.qty} ekor / ${fmt.num(g.kg)} kg`).join('<br>')}</td><td class="num">${h.qty} ekor · ${fmt.num(h.kg)} kg</td>
      <td>${canEdit() ? `<button class="btn btn--sm btn--primary" data-harvest="${h.id}">Posting…</button>` : ''}</td></tr>`).join('');
    return card('Panen draft', list.length + ' dokumen', `<div class="table-wrap"><table class="table"><thead><tr><th>No. dokumen</th><th>Tanggal</th><th>Batch</th><th>Per grade</th><th class="num">Total</th><th></th></tr></thead><tbody>${rows}</tbody></table></div>`);
  }

  function postHarvest(id, trigger) {
    const h = data.harvestDrafts.find((x) => x.id === id);
    const field = (k, label, attrs) => `<div class="field"><label for="hv-${k}">${label}</label><input class="input" id="hv-${k}" name="${k}" ${attrs} aria-describedby="hv-${k}-err" /><span class="field-error" id="hv-${k}-err" data-err="${k}"></span></div>`;
    const body = CH.ui.modal.open('Posting panen ' + h.number, `<form novalidate class="stack" data-hv>
      ${field('customer', 'Pembeli', 'required maxlength="150"')}${field('driver', 'Sopir', 'maxlength="150"')}${field('vehicle', 'No. kendaraan', 'maxlength="30"')}
      ${h.grades.map((g) => field('price-' + g.grade, `Harga ${esc(g.grade)} per kg (Rp) — ${fmt.num(g.kg)} kg`, 'type="number" min="0" step="1" inputmode="numeric" required')).join('')}
      <p class="muted">Setelah POSTED, dokumen panen tidak bisa diedit.</p>
      <div class="modal-actions"><button type="button" class="btn" data-cancel>Batal</button><button type="submit" class="btn btn--primary">Posting</button></div></form>`, trigger);
    const form = body.querySelector('form');
    body.querySelector('[data-cancel]').onclick = () => CH.ui.modal.close();
    form.onsubmit = (e) => {
      e.preventDefault();
      const v = Object.fromEntries(new FormData(form));
      const errors = {};
      if (!String(v.customer).trim()) errors.customer = 'Isi nama pembeli.';
      const prices = {};
      h.grades.forEach((g) => {
        const p = String(v['price-' + g.grade]).trim();
        if (!/^\d+$/.test(p)) errors['price-' + g.grade] = 'Isi harga per kg (angka bulat ≥ 0).';
        else prices[g.grade] = +p;
      });
      let first = null;
      form.querySelectorAll('[name]').forEach((el) => {
        const msg = errors[el.name] || '';
        form.querySelector(`[data-err="${el.name}"]`).textContent = msg;
        el.setAttribute('aria-invalid', String(!!msg));
        if (msg && !first) first = el;
      });
      if (first) return first.focus();
      e.submitter.disabled = true;
      CH.send('PATCH', 'catatan/panen/' + id, { customer: v.customer, driver: v.driver, vehicle: v.vehicle, prices }).catch(() => { e.submitter.disabled = false; });
    };
  }

  let tab = 'tab-review';
  let gallery = {};
  CH.router.register('catatan', {
    render(root) {
      const t = (id, label, n) => `<button class="tab" role="tab" id="${id}" aria-selected="${tab === id}" aria-controls="${id}-panel" ${tab === id ? '' : 'tabindex="-1"'}>${label}${pill(n)}</button>`;
      const p = (id, html) => `<div class="tab-panel" role="tabpanel" id="${id}-panel" aria-labelledby="${id}" ${tab === id ? '' : 'hidden'}><div class="grid">${html}</div></div>`;
      root.innerHTML = `<div class="section-head"><div class="tabs" role="tablist">${t('tab-review', 'Perlu ditinjau', data.conflicts.length)}${t('tab-photo', 'Foto bukti')}${t('tab-water', 'Laporan air', data.waterReports.filter((w) => w.status === 'OPEN').length)}${t('tab-harvest', 'Panen draft', data.harvestDrafts.length)}</div></div>
        ${p('tab-review', conflictsTab())}${p('tab-photo', galleryTab(gallery))}${p('tab-water', waterTab())}${p('tab-harvest', harvestTab())}`;
      CH.ui.wireTabs(root, (id) => { tab = id; });
      const badge = document.querySelector('#catatanBadge'); // badge sidebar ikut berkurang setelah keputusan
      if (badge) { badge.textContent = data.conflicts.length; badge.hidden = !data.conflicts.length; }
      root.onclick = (e) => {
        const r = e.target.closest('[data-review]');
        if (r) return review(+r.dataset.review, r);
        const h = e.target.closest('[data-harvest]');
        if (h) return postHarvest(+h.dataset.harvest, h);
        const w = e.target.closest('[data-water]');
        if (w) {
          w.disabled = true;
          CH.send('PATCH', 'catatan/laporan-air/' + w.dataset.water, { status: w.dataset.status }).catch(() => { w.disabled = false; });
        }
      };
      root.onchange = (e) => {
        const form = e.target.closest('[data-gallery]');
        if (!form) return;
        gallery = Object.fromEntries(new FormData(form));
        root.querySelector('#tab-photo-panel > .grid').innerHTML = galleryTab(gallery);
        root.querySelector('#gf-' + e.target.name).focus();
      };
    }
  });
})();
