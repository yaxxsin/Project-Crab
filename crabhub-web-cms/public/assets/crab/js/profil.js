/* CrabHub web (dari design/desktop/js) — menu Profil (F-09, F-10) */
(function () {
  const { data, esc } = CH;
  const FIELDS = [
    ['tempMin', 'Suhu minimum (°C)'], ['tempMax', 'Suhu maksimum (°C)'],
    ['salMin', 'Salinitas minimum (ppt)'], ['salMax', 'Salinitas maksimum (ppt)'],
    ['doMin', 'Oksigen terlarut minimum (mg/L)']
  ];
  const toDot = (s) => String(s == null ? '' : s).trim().replace(',', '.');
  /** Kirim aksi; tombol nonaktif selama menunggu, aktif lagi bila server menolak (pesan lewat toast). */
  const send = (btn, method, path, body) => { if (btn) btn.disabled = true; return CH.send(method, path, body).catch(() => { if (btn) btn.disabled = false; }); };

  /** Validasi ambang air: semua angka, min<max untuk suhu & salinitas, DO minimum > 0 (server memeriksa ulang). */
  function validateThresholds(t) {
    const errors = {};
    const num = (k) => {
      const s = toDot(t[k]);
      if (s === '' || !/^-?\d+(\.\d+)?$/.test(s)) { errors[k] = 'Masukkan angka.'; return null; }
      return parseFloat(s);
    };
    const v = {};
    FIELDS.forEach(([k]) => { v[k] = num(k); });
    if (v.tempMin != null && v.tempMax != null && v.tempMin >= v.tempMax) errors.tempMin = 'Minimum harus lebih kecil dari maksimum.';
    if (v.salMin != null && v.salMax != null && v.salMin >= v.salMax) errors.salMin = 'Minimum harus lebih kecil dari maksimum.';
    if (v.doMin != null && v.doMin <= 0) errors.doMin = 'Harus lebih besar dari 0.';
    return { ok: Object.keys(errors).length === 0, errors };
  }
  window.validateThresholds = validateThresholds;
  CH.validateThresholds = validateThresholds;

  const rackChips = (w, canEdit) => CH.racks().map((r) => `<button class="chip chip--sm" data-rack="${esc(r)}" aria-pressed="${w.racks.includes(r)}" ${w.active && canEdit ? '' : 'disabled'} aria-label="Rak ${esc(r)} untuk ${esc(w.name)}">${esc(r)}</button>`).join('');

  function farmCard() {
    const f = data.farm;
    return `<div class="card col-5"><div class="section-head"><h2>Profil tambak</h2>${CH.auth.can('profil.pengaturan', 'E') ? '<button class="btn btn--sm" data-edit-farm>Edit</button>' : ''}</div>
      <div class="stack"><div class="detail-cell"><span>Nama tambak</span><b>${esc(f.name)}</b></div><div class="detail-cell"><span>Pemilik</span><b>${esc(f.owner)}</b></div><div class="detail-cell"><span>Lokasi</span><b>${esc(f.location)}</b></div></div></div>`;
  }

  function thresholdCard() {
    const canEdit = CH.auth.can('profil.pengaturan', 'E');
    const inputs = FIELDS.map(([k, label]) => `<div class="field"><label for="t-${k}">${label}</label><input class="input" id="t-${k}" data-k="${k}" inputmode="decimal" value="${esc(String(data.thresholds[k] ?? '').replace('.', ','))}"${canEdit ? '' : ' disabled'} /><span class="field-error" data-err="${k}"></span></div>`).join('');
    // SOP pakan & cek air: jadwal tetap (PRD §8); pengubahnya menyusul bersama penjadwal tugas di plan mobile.
    return `<div class="card col-7"><div class="section-head"><h2>Ambang kualitas air &amp; SOP</h2></div>
      <form data-thr novalidate><div class="form-grid">${inputs}</div>
        <div class="row row--wrap" style="margin-top:6px"><span class="pill pill--primary">Pakan 1× per hari</span><span class="pill pill--primary">Cek air 1× per minggu</span></div>
        ${canEdit ? '<div class="modal-actions"><button type="submit" class="btn btn--primary">Simpan pengaturan</button></div>' : ''}</form></div>`;
  }

  function workerCard() {
    // Tambah & nonaktifkan akun = "Kelola akun" (profil.akun); manajer tidak punya hak ini (PRD §3).
    const canAdd = CH.auth.can('profil.akun', 'I'), canEdit = CH.auth.can('profil.akun', 'E');
    const rows = data.workers.map((w) => `<tr data-w="${esc(w.id)}" class="${w.active ? '' : 'is-inactive'}"><td><b>${esc(w.name)}</b></td><td>${esc(w.role)}</td><td><div class="row">${rackChips(w, canEdit)}</div></td>
      <td>${w.active ? '<span class="pill pill--success">Aktif</span>' : '<span class="pill">Nonaktif</span>'}</td>
      ${canEdit ? `<td class="num"><button class="btn btn--sm ${w.active ? 'btn--danger' : ''}" data-toggle>${w.active ? 'Nonaktifkan' : 'Aktifkan'}</button></td>` : ''}</tr>`).join('');
    return `<div class="card card--flush col-12"><div class="section-head card-pad"><h2>Pekerja lapangan</h2>${canAdd ? '<button class="btn btn--primary" data-add><svg class="icon"><use href="#i-plus"/></svg>Tambah pekerja</button>' : ''}</div>
      <div class="table-wrap"><table class="table"><thead><tr><th>Nama</th><th>Peran</th><th>Rak tanggung jawab</th><th>Status</th>${canEdit ? '<th class="num">Aksi</th>' : ''}</tr></thead><tbody>${rows}</tbody></table></div></div>`;
  }

  function openEditFarm(trigger) {
    const f = data.farm;
    const body = CH.ui.modal.open('Edit profil tambak', `<form novalidate>
      ${[['fName', 'Nama tambak', f.name, 150], ['fOwner', 'Pemilik', f.owner, 150], ['fLoc', 'Lokasi', f.location, 255]].map(([id, l, v, max]) => `<div class="field" style="margin-bottom:12px"><label for="${id}">${l}</label><input class="input" id="${id}" maxlength="${max}" value="${esc(v)}" /><span class="field-error" data-err="${id}"></span></div>`).join('')}
      <div class="modal-actions"><button type="button" class="btn" data-cancel>Batal</button><button type="submit" class="btn btn--primary">Simpan</button></div></form>`, trigger);
    body.onclick = (e) => { if (e.target.closest('[data-cancel]')) CH.ui.modal.close(); };
    body.onsubmit = (e) => {
      e.preventDefault();
      const vals = { fName: body.querySelector('#fName').value.trim(), fOwner: body.querySelector('#fOwner').value.trim(), fLoc: body.querySelector('#fLoc').value.trim() };
      let ok = true;
      Object.keys(vals).forEach((k) => { const bad = !vals[k]; body.querySelector(`[data-err=${k}]`).textContent = bad ? 'Wajib diisi.' : ''; if (bad) ok = false; });
      if (!ok) return;
      send(e.submitter, 'PATCH', 'profil', { name: vals.fName, owner: vals.fOwner, location: vals.fLoc })
        .then(() => { document.querySelector('.brand__text span').textContent = data.farm.name; });
    };
  }

  function openAddWorker(trigger) {
    const body = CH.ui.modal.open('Tambah pekerja', `<form novalidate>
      <div class="field" style="margin-bottom:12px"><label for="nName">Nama lengkap</label><input class="input" id="nName" maxlength="150" /><span class="field-error" data-err="name"></span></div>
      <div class="field"><label for="nRack">Rak tanggung jawab</label><select class="select" id="nRack">${CH.racks().map((r) => `<option>${esc(r)}</option>`).join('')}</select></div>
      <p class="field-hint" style="margin-top:8px">Akun masuk aplikasi lapangan dibuat bersama aplikasi mobile.</p>
      <div class="modal-actions"><button type="button" class="btn" data-cancel>Batal</button><button type="submit" class="btn btn--primary">Tambah</button></div></form>`, trigger);
    body.onclick = (e) => { if (e.target.closest('[data-cancel]')) CH.ui.modal.close(); };
    body.onsubmit = (e) => {
      e.preventDefault();
      const name = body.querySelector('#nName').value.trim();
      if (!name) { body.querySelector('[data-err=name]').textContent = 'Nama wajib diisi.'; return; }
      send(e.submitter, 'POST', 'peran/pekerja', { name, rack: body.querySelector('#nRack').value });
    };
    body.querySelector('#nName').focus();
  }

  function confirmToggle(w, trigger) {
    const verb = w.active ? 'Nonaktifkan' : 'Aktifkan';
    const body = CH.ui.modal.open(verb + ' pekerja', `<p>${w.active ? `${esc(w.name)} tidak bisa lagi masuk atau mencatat di lapangan. Riwayat tugasnya tetap tersimpan.` : `${esc(w.name)} akan dapat masuk kembali.`}</p>
      <div class="modal-actions"><button class="btn" data-cancel>Batal</button><button class="btn ${w.active ? 'btn--danger' : 'btn--primary'}" data-ok>${verb}</button></div>`, trigger);
    body.onclick = (e) => {
      if (e.target.closest('[data-cancel]')) return CH.ui.modal.close();
      const ok = e.target.closest('[data-ok]');
      if (ok) send(ok, 'PATCH', 'peran/pekerja/' + encodeURIComponent(w.id), { active: !w.active });
    };
  }

  CH.router.register('profil', {
    render(root) {
      root.innerHTML = `<div class="grid">${farmCard()}${thresholdCard()}${workerCard()}</div>`;
      const grid = root.firstElementChild;
      grid.addEventListener('click', (e) => {
        if (e.target.closest('[data-edit-farm]')) return openEditFarm(e.target.closest('button'));
        if (e.target.closest('[data-add]')) return openAddWorker(e.target.closest('button'));
        const tr = e.target.closest('[data-w]');
        if (!tr) return;
        const w = data.workers.find((x) => x.id === tr.dataset.w);
        if (e.target.closest('[data-toggle]')) return confirmToggle(w, e.target.closest('button'));
        const chip = e.target.closest('[data-rack]');
        if (chip) {
          const r = chip.dataset.rack;
          const racks = CH.racks().filter((x) => (x === r) !== w.racks.includes(x)); // urutan rak halaman
          send(chip, 'PATCH', 'peran/pekerja/' + encodeURIComponent(w.id), { racks });
        }
      });
      grid.querySelector('[data-thr]').addEventListener('submit', (e) => {
        e.preventDefault();
        const vals = {};
        grid.querySelectorAll('[data-k]').forEach((i) => { vals[i.dataset.k] = i.value; });
        const res = validateThresholds(vals);
        grid.querySelectorAll('[data-k]').forEach((i) => {
          const msg = res.errors[i.dataset.k] || '';
          grid.querySelector(`[data-err=${i.dataset.k}]`).textContent = msg;
          i.setAttribute('aria-invalid', String(!!msg));
        });
        if (!res.ok) return;
        Object.keys(vals).forEach((k) => { vals[k] = toDot(vals[k]); });
        send(e.submitter, 'PATCH', 'profil/ambang', vals);
      });
    }
  });
})();
