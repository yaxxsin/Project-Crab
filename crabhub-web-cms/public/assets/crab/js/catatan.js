/* CrabHub web (dari design/desktop/js) — menu Catatan (F-12, F-17) */
(function () {
  const { data, esc } = CH;
  const RESOLUTION = { terima: 'Diterima', gabung: 'Digabungkan', tolak: 'Ditolak' };
  const SYNC = {
    tersinkron: ['pill--success', 'Sudah tersinkron'],
    menunggu: ['pill--amber', 'Menunggu terkirim'],
    perangkat: ['pill--primary', 'Tersimpan di perangkat'],
    bentrok: ['pill--danger', 'Bentrok'],
    gagal: ['pill--danger', 'Gagal']
  };
  const state = { tab: 'tab-review', worker: 'all', date: 'all' };

  /** Selesaikan entri bentrok. 'tolak' wajib beralasan. Mengembalikan true bila berhasil. */
  function resolveConflict(id, action, reason) {
    const c = data.conflicts.find((x) => x.id === id);
    if (!c || !RESOLUTION[action]) return false;
    if (action === 'tolak' && !String(reason == null ? '' : reason).trim()) return false;
    c.status = 'selesai';
    c.resolution = action;
    c.note = action === 'tolak' ? String(reason).trim() : '';
    return true;
  }
  window.resolveConflict = resolveConflict;
  CH.resolveConflict = resolveConflict;

  const pending = () => (data.conflicts || []).filter((c) => c.status === 'baru');

  function updateBadge() {
    const b = document.getElementById('catatanBadge');
    const n = pending().length;
    b.textContent = n;
    b.hidden = n === 0;
  }
  // Hitungan awal badge datang dari /crab/ajax/shell (core.js); di sini diperbarui setelah entri ditinjau.

  function reviewPanel() {
    const open = pending();
    const done = data.conflicts.filter((c) => c.status === 'selesai');
    const card = (c) => `<article class="card conflict" data-id="${esc(c.id)}">
      <div class="row row--between row--wrap"><div><b class="mono">${esc(c.apt)}</b> <span class="muted">· ${esc(c.worker)}</span></div><span class="pill pill--danger">Perlu ditinjau</span></div>
      <p class="conflict__entry">${esc(c.entry)}</p><p class="muted">${esc(c.reason)}</p>
      <div class="row row--wrap" style="margin-top:12px"><button class="btn btn--sm btn--primary" data-act="terima">Terima</button><button class="btn btn--sm" data-act="gabung">Gabungkan</button><button class="btn btn--sm btn--danger" data-act="tolak">Tolak…</button></div></article>`;
    const doneRows = done.map((c) => `<tr><td class="mono">${esc(c.apt)}</td><td>${esc(c.entry)}</td><td><span class="pill pill--success">${RESOLUTION[c.resolution]}</span></td><td class="muted">${esc(c.note || '—')}</td></tr>`).join('');
    return `<div class="stack">${open.length ? open.map(card).join('') : '<div class="card empty"><b>Semua entri sudah ditinjau</b><span>Tidak ada entri bentrok yang menunggu keputusan.</span></div>'}</div>
      ${done.length ? `<div class="section-head" style="margin-top:24px"><h2>Selesai</h2><span class="count">${done.length} entri</span></div><div class="card card--flush"><div class="table-wrap"><table class="table"><thead><tr><th>Apartemen</th><th>Entri</th><th>Keputusan</th><th>Alasan</th></tr></thead><tbody>${doneRows}</tbody></table></div></div>` : ''}`;
  }

  function photoPanel() {
    const workers = [...new Set(data.photos.map((p) => p.worker))];
    const dates = [...new Set(data.photos.map((p) => p.date))];
    const list = data.photos.filter((p) => (state.worker === 'all' || p.worker === state.worker) && (state.date === 'all' || p.date === state.date));
    const tiles = list.map((p, i) => `<button class="photo" data-photo="${esc(p.id)}" aria-label="Foto ${esc(p.task)} ${esc(p.apt)}, ${esc(p.worker)}"><span class="photo__img photo__img--${i % 4}"><svg class="icon"><use href="#i-camera"/></svg></span><span class="photo__meta"><b>${esc(p.task)}</b><span class="mono">${esc(p.apt)}</span><span>${esc(p.worker)} · ${esc(p.time)}</span></span></button>`).join('');
    return `<div class="toolbar"><label class="field"><span class="sr">Pekerja</span><select class="select" data-f="worker" aria-label="Filter pekerja"><option value="all">Semua pekerja</option>${workers.map((w) => `<option${state.worker === w ? ' selected' : ''}>${esc(w)}</option>`).join('')}</select></label>
      <label class="field"><span class="sr">Tanggal</span><select class="select" data-f="date" aria-label="Filter tanggal"><option value="all">Semua tanggal</option>${dates.map((d) => `<option${state.date === d ? ' selected' : ''}>${esc(d)}</option>`).join('')}</select></label><span class="count mono" style="margin-left:auto">${list.length} foto</span></div>
      ${list.length ? `<div class="photo-grid">${tiles}</div>` : '<div class="card empty" style="margin-top:14px"><b>Tidak ada foto</b><span>Ubah filter pekerja atau tanggal.</span></div>'}`;
  }

  function activityPanel() {
    const rows = data.activity.map((a) => { const [cls, label] = SYNC[a.sync] || ['', esc(a.sync)]; return `<tr><td class="mono">${esc(a.time)}</td><td>${esc(a.worker)}</td><td>${esc(a.action)}</td><td><span class="pill ${cls}">${label}</span></td></tr>`; }).join('');
    return `<div class="card card--flush"><div class="table-wrap"><table class="table"><thead><tr><th>Waktu</th><th>Pekerja</th><th>Aktivitas</th><th>Status sinkronisasi</th></tr></thead><tbody>${rows}</tbody></table></div></div>`;
  }

  function openRejectModal(id, trigger) {
    const c = data.conflicts.find((x) => x.id === id);
    const body = CH.ui.modal.open('Tolak entri', `<form novalidate><p class="muted">${esc(c.apt)} · ${esc(c.entry)}</p>
      <div class="field" style="margin-top:12px"><label for="rReason">Alasan penolakan</label><textarea class="input" id="rReason" rows="3" style="padding:10px 12px"></textarea><span class="field-error" id="rErr"></span></div>
      <div class="modal-actions"><button type="button" class="btn" data-cancel>Batal</button><button type="submit" class="btn btn--danger">Tolak entri</button></div></form>`, trigger);
    body.onclick = (e) => { if (e.target.closest('[data-cancel]')) CH.ui.modal.close(); };
    body.onsubmit = (e) => {
      e.preventDefault();
      const reason = body.querySelector('#rReason').value;
      if (!resolveConflict(id, 'tolak', reason)) {
        body.querySelector('#rErr').textContent = 'Alasan wajib diisi.';
        body.querySelector('#rReason').setAttribute('aria-invalid', 'true');
        return;
      }
      CH.ui.modal.close(true);
      CH.ui.toast('Entri ditolak (contoh)');
      CH.router.go('catatan');
    };
    body.querySelector('#rReason').focus();
  }

  function openPhoto(id, trigger) {
    const p = data.photos.find((x) => x.id === id);
    CH.ui.modal.open('Foto bukti', `<div class="photo__big"><svg class="icon"><use href="#i-camera"/></svg></div>
      <div class="detail-grid"><div class="detail-cell"><span>Tugas</span><b>${esc(p.task)}</b></div><div class="detail-cell"><span>Apartemen</span><b class="mono">${esc(p.apt)}</b></div><div class="detail-cell"><span>Pekerja</span><b>${esc(p.worker)}</b></div><div class="detail-cell"><span>Waktu (otomatis)</span><b>${esc(p.date)} · ${esc(p.time)}</b></div></div>`, trigger);
  }

  CH.router.register('catatan', {
    render(root) {
      const batch = data.batches.find((b) => b.id === CH.store.batchId);
      if (batch.status !== 'berjalan') {
        updateBadge();
        root.innerHTML = `<div class="row row--between row--wrap" style="margin-bottom:20px"><p class="eyebrow">${esc(batch.id)} · ${esc(batch.name)}</p></div>
          <div class="card empty"><b>Tidak ada catatan</b><span>${batch.status === 'selesai' ? 'Batch ini sudah selesai. Catatan tersimpan di arsip.' : 'Batch ini belum dimulai. Catatan akan muncul setelah batch berjalan.'}</span></div>`;
        return;
      }
      updateBadge();
      const n = pending().length;
      root.innerHTML = `<div class="row row--between row--wrap" style="margin-bottom:20px"><p class="eyebrow">${esc(batch.id)} · ${esc(batch.name)}</p></div>
        <div class="tabs" role="tablist" aria-label="Catatan lapangan">
          <button class="tab" role="tab" id="tab-review" aria-controls="panel-review">Perlu ditinjau${n ? ` <span class="pill pill--danger">${n}</span>` : ''}</button>
          <button class="tab" role="tab" id="tab-photo" aria-controls="panel-photo">Foto bukti</button>
          <button class="tab" role="tab" id="tab-activity" aria-controls="panel-activity">Aktivitas</button></div>
        <div id="panel-review" role="tabpanel" aria-labelledby="tab-review" class="tab-panel"></div>
        <div id="panel-photo" role="tabpanel" aria-labelledby="tab-photo" class="tab-panel"></div>
        <div id="panel-activity" role="tabpanel" aria-labelledby="tab-activity" class="tab-panel"></div>`;
      const review = root.querySelector('#panel-review'), photo = root.querySelector('#panel-photo');
      review.innerHTML = reviewPanel();
      photo.innerHTML = photoPanel();
      root.querySelector('#panel-activity').innerHTML = activityPanel();

      review.addEventListener('click', (e) => {
        const b = e.target.closest('[data-act]');
        if (!b) return;
        const id = b.closest('[data-id]').dataset.id;
        if (b.dataset.act === 'tolak') return openRejectModal(id, b);
        resolveConflict(id, b.dataset.act);
        CH.ui.toast('Entri ' + RESOLUTION[b.dataset.act].toLowerCase() + ' (contoh)');
        CH.router.go('catatan');
      });
      photo.addEventListener('click', (e) => { const t = e.target.closest('[data-photo]'); if (t) openPhoto(t.dataset.photo, t); });
      photo.addEventListener('change', (e) => {
        const f = e.target.dataset.f;
        if (!f) return;
        state[f] = e.target.value;
        photo.innerHTML = photoPanel();
      });

      const show = CH.ui.wireTabs(root, (id) => { state.tab = id; });
      show(root.querySelector('#' + state.tab));
    }
  });
})();
