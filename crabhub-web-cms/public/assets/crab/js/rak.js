/* CrabHub web — Budidaya › Rak & box: CRUD rak, generate box massal (crab_racks, crab_apartments) */
(function () {
  const { data, esc } = CH;
  const MAX_GENERATE = 200;
  const codeNo = (code) => parseInt(String(code).slice(3), 10) || 0;
  const boxCode = (n) => 'AP-' + String(n).padStart(4, '0');
  const today = () => new Date().toISOString().slice(0, 10);
  const expanded = new Set(); // rak yang daftar box-nya sedang dibuka, bertahan saat render ulang

  const quarantineCodes = (racks) => new Set(racks.filter((r) => r.isQuarantine).map((r) => r.code));
  const quarantineCount = (apartments, racks) => {
    const q = quarantineCodes(racks);
    return apartments.filter((a) => q.has(a.rack)).length;
  };

  /** Validasi rak baru: kode 1–10 karakter huruf besar/angka/tanda hubung, unik (tanpa beda huruf besar-kecil); catatan ≤ 200 karakter. */
  function validateRack(input, racks) {
    const errors = {};
    const code = String(input.code == null ? '' : input.code).trim();
    if (!code) errors.code = 'Kode rak wajib diisi.';
    else if (!/^[A-Z0-9-]{1,10}$/.test(code)) errors.code = 'Kode 1–10 karakter: huruf besar, angka, atau tanda hubung.';
    else if (racks.some((r) => r.code.toUpperCase() === code)) errors.code = 'Kode rak sudah dipakai.';
    if (String(input.note || '').length > 200) errors.note = 'Catatan maksimal 200 karakter.';
    return errors;
  }

  /** Validasi generate box: rak ada, jumlah bulat 1–200, muat di kapasitas rak, dan box karantina tetap ≥ 10% dari total. */
  function validateGenerateBoxes(input, apartments, racks) {
    const errors = {};
    const rack = racks.find((r) => r.code === input.rack);
    if (!rack) errors.rack = 'Pilih rak.';
    const s = String(input.count == null ? '' : input.count).trim();
    const n = /^\d+$/.test(s) ? parseInt(s, 10) : 0;
    if (n < 1 || n > MAX_GENERATE) errors.count = `Masukkan bilangan bulat 1–${MAX_GENERATE}.`;
    if (errors.rack || errors.count) return errors;
    const room = rack.capacity - apartments.filter((a) => a.rack === rack.code).length;
    if (rack.capacity && n > room) return { count: `Rak ${rack.code} hanya muat ${Math.max(0, room)} box lagi.` };
    const total = apartments.length + n;
    const q = quarantineCount(apartments, racks) + (rack.isQuarantine ? n : 0);
    const need = CH.quarantineTarget(total);
    if (q < need) errors.count = `Box karantina jadi ${q} dari ${total} (minimal ${need}). Tambah box di rak karantina dulu.`;
    return errors;
  }
  window.validateRack = CH.validateRack = validateRack;
  window.validateGenerateBoxes = CH.validateGenerateBoxes = validateGenerateBoxes;

  // Nomor box tidak pernah dipakai ulang: penghitung bersama di data.js (CH.highestBoxNo).
  // Generator sendiri karena CH.addBoxes memilih raknya sendiri.
  const highest = () => CH.highestBoxNo();
  const previewCodes = (n) => Array.from({ length: n }, (_, k) => boxCode(highest() + 1 + k));

  const boxesOf = (code) => data.apartments.filter((a) => a.rack === code);
  const keepersOf = (code) => data.workers.filter((w) => w.racks.includes(code)).map((w) => w.name);
  const syncBatchCount = () => {
    const b = data.batches.find((x) => x.status === 'berjalan');
    if (b) b.apartments = data.apartments.length;
  };

  /** Pesan bila rak tidak boleh dihapus; '' bila boleh. */
  function deleteBlocker(rack) {
    const boxes = boxesOf(rack.code);
    if (boxes.some((a) => a.status !== 'kosong')) return 'Masih ada box berisi kepiting di rak ini. Kosongkan atau pindahkan dulu.';
    const total = data.apartments.length - boxes.length;
    if (boxes.length && total < 1) return 'Batch minimal berisi 1 box.';
    const q = quarantineCount(data.apartments, data.racks) - (rack.isQuarantine ? boxes.length : 0);
    if (rack.isQuarantine && boxes.length && q < CH.quarantineTarget(total)) return `Box karantina akan tinggal ${q} dari ${total} (minimal 10%). Tambah box karantina di rak lain dulu.`;
    return '';
  }

  /* ---------- tampilan ---------- */
  function kpis() {
    const total = data.apartments.length;
    const q = quarantineCount(data.apartments, data.racks);
    const need = CH.quarantineTarget(total);
    const empty = data.apartments.filter((a) => a.status === 'kosong').length;
    const qCodes = quarantineCodes(data.racks);
    const emptyProd = data.apartments.filter((a) => a.status === 'kosong' && !qCodes.has(a.rack)).length;
    const prodRacks = data.racks.filter((r) => !r.isQuarantine).length;
    return `
      <div class="card col-3 kpi"><span class="kpi__label">Jumlah rak</span><span class="kpi__value">${data.racks.length}</span><span class="kpi__note">${prodRacks} produksi · ${data.racks.length - prodRacks} karantina</span></div>
      <div class="card col-3 kpi"><span class="kpi__label">Total box</span><span class="kpi__value">${total} <small>box</small></span><span class="kpi__note">Kode terakhir ${boxCode(highest())}</span></div>
      <div class="card col-3 kpi"><span class="kpi__label">Box karantina</span><span class="kpi__value">${q} <small>/ min. ${need}</small></span>
        <span class="row">${q >= need ? '<span class="pill pill--success">Memenuhi ≥ 10%</span>' : '<span class="pill pill--danger">Kurang dari 10%</span>'}</span></div>
      <div class="card col-3 kpi"><span class="kpi__label">Box kosong</span><span class="kpi__value">${empty} <small>box</small></span><span class="kpi__note">${emptyProd} siap tebar di rak produksi</span></div>`;
  }

  function rackRows(owner) {
    return data.racks.map((r) => {
      const boxes = boxesOf(r.code);
      const filled = boxes.filter((a) => a.status !== 'kosong').length;
      const keepers = keepersOf(r.code);
      const open = expanded.has(r.code);
      const id = 'boxes-' + esc(r.code);
      const list = boxes.length
        ? `<div class="rak-boxes">${boxes.map((a) => `<button class="rak-box" data-apt="${esc(a.code)}" aria-label="${esc(a.code)}, ${esc(CH.ui.statusLabel[a.status] || a.status)}"><span class="mono">${esc(a.code)}</span>${CH.ui.statusPill(a.status)}</button>`).join('')}</div>`
        : '<div class="empty"><span>Belum ada box di rak ini.</span></div>';
      return `<tr data-rack="${esc(r.code)}">
          <td><b>Rak ${esc(r.code)}</b>${r.note ? `<div class="field-hint">${esc(r.note)}</div>` : ''}</td>
          <td>${r.isQuarantine ? '<span class="pill pill--amber">Karantina</span>' : '<span class="pill pill--primary">Produksi</span>'}</td>
          <td class="num">${boxes.length}${r.capacity ? ` <span class="muted">/ ${esc(r.capacity)}</span>` : ''}</td>
          <td class="num">${filled} / ${boxes.length - filled}</td>
          <td>${keepers.length ? esc(keepers.join(', ')) : '<span class="muted">—</span>'}</td>
          <td class="num"><div class="row rak-actions">
            <button class="btn btn--sm" data-act="boxes" aria-expanded="${open}" aria-controls="${id}">${open ? 'Tutup box' : 'Lihat box'}</button>
            <button class="btn btn--sm" data-act="note">Ubah catatan</button>
            ${owner ? '<button class="btn btn--sm btn--danger" data-act="delete">Hapus</button>' : ''}</div></td></tr>
        <tr id="${id}" class="rak-detail"${open ? '' : ' hidden'}><td colspan="6">${list}</td></tr>`;
    }).join('');
  }

  /* ---------- modal ---------- */
  const formField = (id, label, control, hint = '') => `<div class="field" style="margin-bottom:12px"><label for="${id}">${label}</label>${control}<span class="field-error" id="e-${id}"></span>${hint ? `<span class="field-hint">${hint}</span>` : ''}</div>`;
  const showErrors = (body, map, errors) => Object.keys(map).forEach((k) => {
    body.querySelector('#e-' + map[k]).textContent = errors[k] || '';
    body.querySelector('#' + map[k]).setAttribute('aria-invalid', String(!!errors[k]));
  });

  function openAddRack(trigger) {
    const body = CH.ui.modal.open('Tambah rak', `<form novalidate>
      ${formField('rCode', 'Kode rak', '<input class="input mono" id="rCode" maxlength="10" autocomplete="off" />', 'Huruf besar, angka, atau tanda hubung (mis. E atau K-2). Tidak bisa diubah setelah dibuat.')}
      <div class="field" style="margin-bottom:12px"><label class="rak-check"><input type="checkbox" id="rQuar" /> Rak karantina (tidak dipakai untuk tebar)</label></div>
      ${formField('rNote', 'Catatan (opsional)', '<textarea class="input rak-textarea" id="rNote" rows="2" maxlength="200"></textarea>')}
      <p class="field-hint">Kapasitas 90 box. Box dibuat lewat Generate box.</p>
      <div class="modal-actions"><button type="button" class="btn" data-cancel>Batal</button><button type="submit" class="btn btn--primary">Tambah rak</button></div></form>`, trigger);
    const code = body.querySelector('#rCode');
    code.addEventListener('input', () => { code.value = code.value.toUpperCase(); });
    body.querySelector('[data-cancel]').onclick = () => CH.ui.modal.close();
    body.querySelector('form').onsubmit = (e) => {
      e.preventDefault();
      const input = { code: code.value.trim().toUpperCase(), isQuarantine: body.querySelector('#rQuar').checked, note: body.querySelector('#rNote').value.trim() };
      const errors = validateRack(input, data.racks);
      showErrors(body, { code: 'rCode', note: 'rNote' }, errors);
      if (Object.keys(errors).length) return;
      // shortcut: hanya di memori; POST ke crab_racks / crab_apartments saat backend ada.
      data.racks.push({ ...input, capacity: 90, createdAt: today() });
      CH.ui.modal.close(true);
      CH.ui.toast(`Rak ${input.code} ditambahkan (contoh)`);
      CH.router.go();
    };
    code.focus();
  }

  function openGenerate(trigger, preset) {
    const options = data.racks.map((r) => `<option value="${esc(r.code)}"${r.code === preset ? ' selected' : ''}>Rak ${esc(r.code)}${r.isQuarantine ? ' (karantina)' : ''} · ${boxesOf(r.code).length}/${esc(r.capacity)}</option>`).join('');
    const body = CH.ui.modal.open('Generate box', `<form novalidate>
      ${formField('gRack', 'Rak', `<select class="select" id="gRack"><option value="">Pilih rak…</option>${options}</select>`)}
      ${formField('gCount', 'Jumlah box', '<input class="input" id="gCount" inputmode="numeric" value="10" />', `1–${MAX_GENERATE} box, status kosong. Box karantina harus tetap minimal 10% dari total.`)}
      <div class="field"><span class="field-hint">Pratinjau kode baru</span><div id="gPreview" class="rak-preview" aria-live="polite"></div></div>
      <div class="modal-actions"><button type="button" class="btn" data-cancel>Batal</button><button type="submit" class="btn btn--primary">Generate</button></div></form>`, trigger);
    const rack = body.querySelector('#gRack'), count = body.querySelector('#gCount'), preview = body.querySelector('#gPreview');
    const drawPreview = () => {
      const s = count.value.trim();
      const n = /^\d+$/.test(s) ? Math.min(parseInt(s, 10), MAX_GENERATE) : 0;
      if (!n) { preview.innerHTML = '<span class="muted">—</span>'; return; }
      const codes = previewCodes(n);
      const shown = codes.slice(0, 12).map((c) => `<span class="chip mono">${c}</span>`).join('');
      preview.innerHTML = `<b class="mono">${codes[0]}${n > 1 ? ' – ' + codes[n - 1] : ''}</b> <span class="muted">(${n} box)</span><div class="row row--wrap">${shown}${n > 12 ? `<span class="muted">… ${n - 12} lagi</span>` : ''}</div>`;
    };
    count.addEventListener('input', drawPreview);
    drawPreview();
    body.querySelector('[data-cancel]').onclick = () => CH.ui.modal.close();
    body.querySelector('form').onsubmit = (e) => {
      e.preventDefault();
      const input = { rack: rack.value, count: count.value };
      const errors = validateGenerateBoxes(input, data.apartments, data.racks);
      showErrors(body, { rack: 'gRack', count: 'gCount' }, errors);
      if (Object.keys(errors).length) return;
      const codes = previewCodes(parseInt(input.count, 10));
      // shortcut: hanya di memori; POST ke crab_racks / crab_apartments saat backend ada.
      data.apartments.push(...codes.map((code) => ({ code, rack: input.rack, status: 'kosong', weightG: null, day: null, lastFeed: null, lastWaterCheck: null, costIdr: 0, revenueIdr: null })));
      syncBatchCount();
      expanded.add(input.rack);
      CH.ui.modal.close(true);
      CH.ui.toast(`${codes.length} box dibuat di Rak ${input.rack} · ${codes[0]}${codes.length > 1 ? ' – ' + codes[codes.length - 1] : ''} (contoh)`);
      CH.router.go();
    };
    (preset ? count : rack).focus();
  }

  function openNote(r, trigger) {
    const body = CH.ui.modal.open('Catatan Rak ' + r.code, `<form novalidate>
      ${formField('nNote', 'Catatan', `<textarea class="input rak-textarea" id="nNote" rows="3" maxlength="200">${esc(r.note || '')}</textarea>`, 'Maksimal 200 karakter.')}
      <div class="modal-actions"><button type="button" class="btn" data-cancel>Batal</button><button type="submit" class="btn btn--primary">Simpan</button></div></form>`, trigger);
    const note = body.querySelector('#nNote');
    body.querySelector('[data-cancel]').onclick = () => CH.ui.modal.close();
    body.querySelector('form').onsubmit = (e) => {
      e.preventDefault();
      const errors = note.value.trim().length > 200 ? { note: 'Catatan maksimal 200 karakter.' } : {};
      showErrors(body, { note: 'nNote' }, errors);
      if (errors.note) return;
      // shortcut: hanya di memori; POST ke crab_racks / crab_apartments saat backend ada.
      r.note = note.value.trim();
      CH.ui.modal.close(true);
      CH.ui.toast(`Catatan Rak ${r.code} disimpan (contoh)`);
      CH.router.go();
    };
    note.focus();
  }

  function openDelete(r, trigger) {
    const blocker = deleteBlocker(r);
    const n = boxesOf(r.code).length;
    const body = CH.ui.modal.open('Hapus Rak ' + r.code, blocker
      ? `<p>${esc(blocker)}</p><div class="modal-actions"><button class="btn" data-cancel>Tutup</button></div>`
      : `<p>Rak ${esc(r.code)}${n ? ` beserta ${n} box kosong` : ''} akan dihapus. Kode box yang terhapus tidak dipakai lagi.</p>
        <div class="modal-actions"><button class="btn" data-cancel>Batal</button><button class="btn btn--danger" data-ok>Hapus rak</button></div>`, trigger);
    body.onclick = (e) => {
      if (e.target.closest('[data-cancel]')) return CH.ui.modal.close();
      if (!e.target.closest('[data-ok]')) return;
      // shortcut: hanya di memori; POST ke crab_racks / crab_apartments saat backend ada.
      CH.highestBoxNo(); // catat nomor tertinggi sebelum box rak ini hilang
      data.apartments.splice(0, data.apartments.length, ...data.apartments.filter((a) => a.rack !== r.code));
      data.racks.splice(data.racks.indexOf(r), 1);
      data.workers.forEach((w) => { w.racks = w.racks.filter((x) => x !== r.code); });
      expanded.delete(r.code);
      syncBatchCount();
      CH.ui.modal.close(true);
      CH.ui.toast(`Rak ${r.code} dihapus (contoh)`);
      CH.router.go();
    };
  }

  /* ---------- halaman ---------- */
  CH.router.register('rak', {
    render(root) {
      const owner = CH.auth.isOwner();
      root.innerHTML = `<div class="grid">${kpis()}
        <div class="card card--flush col-12"><div class="section-head card-pad"><h2>Rak &amp; box</h2>
          ${owner ? '<div class="row"><button class="btn" data-add-rack><svg class="icon"><use href="#i-plus"/></svg>Tambah rak</button><button class="btn btn--primary" data-generate><svg class="icon"><use href="#i-plus"/></svg>Generate box</button></div>' : ''}</div>
          <div class="table-wrap"><table class="table"><thead><tr><th>Rak</th><th>Jenis</th><th class="num">Jumlah box</th><th class="num">Terisi / kosong</th><th>Penanggung jawab</th><th class="num">Aksi</th></tr></thead>
          <tbody>${rackRows(owner)}</tbody></table></div></div></div>`;
      const grid = root.firstElementChild;
      grid.addEventListener('click', (e) => {
        if (e.target.closest('[data-add-rack]')) return openAddRack(e.target.closest('button'));
        if (e.target.closest('[data-generate]')) return openGenerate(e.target.closest('button'));
        const box = e.target.closest('[data-apt]');
        if (box) return CH.ui.openApartmentDrawer(box.dataset.apt, box);
        const btn = e.target.closest('[data-act]');
        if (!btn) return;
        const r = data.racks.find((x) => x.code === btn.closest('[data-rack]').dataset.rack);
        if (btn.dataset.act === 'note') return openNote(r, btn);
        if (btn.dataset.act === 'delete') return openDelete(r, btn);
        const open = !expanded.has(r.code);
        if (open) expanded.add(r.code); else expanded.delete(r.code);
        btn.setAttribute('aria-expanded', String(open));
        btn.textContent = open ? 'Tutup box' : 'Lihat box';
        grid.querySelector('#' + btn.getAttribute('aria-controls')).hidden = !open;
      });
    }
  });
})();
