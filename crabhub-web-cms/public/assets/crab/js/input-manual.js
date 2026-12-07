/* CrabHub web — Catatan › Input manual (F-23): tebar, bobot, cek air, mortalitas dari web; entri ditandai sumber `web`. */
(function () {
  const { data, esc } = CH;
  // Sama dengan nilai bawaan FIELDS di profil.js; ganti dengan ambang tersimpan saat backend ada.
  const WATER = { tempMin: 26, tempMax: 32, salMin: 15, salMax: 30, doMin: 4 };
  const CAUSES = ['Molting gagal', 'Kualitas air', 'Penyakit', 'Kanibalisme', 'Tidak diketahui', 'Lainnya'];
  const TYPES = { tebar: 'Tebar', bobot: 'Bobot', air: 'Cek air', mortalitas: 'Mortalitas' };
  const SOURCE = { web: ['pill--primary', 'Web'], mobile: ['pill--info', 'Aplikasi'] };
  const state = { tab: 'tab-tebar' };

  // "12" atau "ap-12" → "AP-0012", sama seperti pencarian topbar.
  const toCode = (s) => {
    const q = String(s == null ? '' : s).trim().toUpperCase().replace(/^AP-?/, '');
    return /^\d+$/.test(q) ? 'AP-' + q.padStart(4, '0') : String(s == null ? '' : s).trim().toUpperCase();
  };
  const toNum = (s) => {
    const t = String(s == null ? '' : s).trim().replace(',', '.');
    return /^-?\d+(\.\d+)?$/.test(t) ? parseFloat(t) : null;
  };
  const today = () => { const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };

  /** Validasi entri manual. Mengembalikan { field: pesan }; objek kosong berarti valid. */
  function validateManualEntry(type, input, apartments) {
    const errors = {};
    const v = input || {};
    const range = (k, min, max, unit) => {
      const n = toNum(v[k]);
      if (n == null) errors[k] = 'Masukkan angka.';
      else if (n < min || n > max) errors[k] = `Harus ${min}–${max}${unit ? ' ' + unit : ''}.`;
      return n;
    };
    const apt = (mustBeEmpty) => {
      const code = toCode(v.apt);
      const a = code && apartments.find((x) => x.code === code);
      if (!code) errors.apt = 'Kode apartemen wajib diisi.';
      else if (!a) errors.apt = `Apartemen ${code} tidak ditemukan.`;
      else if (mustBeEmpty && a.rack === CH.QUARANTINE) errors.apt = 'Box karantina tidak dipakai untuk tebar.';
      else if (mustBeEmpty && a.status !== 'kosong') errors.apt = `${code} sudah terisi.`;
      else if (!mustBeEmpty && a.status === 'kosong') errors.apt = `${code} kosong; belum ada kepiting.`;
    };
    const date = () => {
      const d = String(v.date || '');
      if (!/^\d{4}-\d{2}-\d{2}$/.test(d) || isNaN(Date.parse(d))) errors.date = 'Pilih tanggal.';
      else if (d > today()) errors.date = 'Tanggal tidak boleh di masa depan.';
    };

    if (type === 'tebar') {
      apt(true);
      range('weightG', 20, 300, 'g');
      const cost = String(v.costIdr == null ? '' : v.costIdr).replace(/[.\s]/g, '');
      if (!/^\d+$/.test(cost) || +cost <= 0) errors.costIdr = 'Masukkan biaya lebih dari 0.';
      date();
    } else if (type === 'bobot') {
      apt(false);
      range('weightG', 1, 2000, 'g');
      date();
    } else if (type === 'air') {
      if (!apartments.some((a) => a.rack === v.rack)) errors.rack = 'Pilih rak.';
      range('temp', 0, 45, '°C');
      range('sal', 0, 60, 'ppt');
      range('do', 0, 20, 'mg/L');
      range('ph', 0, 14);
    } else if (type === 'mortalitas') {
      apt(false);
      if (!CAUSES.includes(v.cause)) errors.cause = 'Pilih penyebab.';
      else if (v.cause === 'Lainnya' && !String(v.note || '').trim()) errors.note = 'Catatan wajib bila penyebab Lainnya.';
    } else {
      errors.type = 'Jenis entri tidak dikenal.';
    }
    return errors;
  }
  window.validateManualEntry = validateManualEntry;
  CH.validateManualEntry = validateManualEntry;

  /** Peringatan ambang air (bukan error): daftar teks untuk nilai di luar ambang. */
  function waterWarnings(v) {
    const w = [], t = toNum(v.temp), s = toNum(v.sal), o = toNum(v.do);
    if (t != null && (t < WATER.tempMin || t > WATER.tempMax)) w.push(`Suhu di luar ${WATER.tempMin}–${WATER.tempMax} °C`);
    if (s != null && (s < WATER.salMin || s > WATER.salMax)) w.push(`Salinitas di luar ${WATER.salMin}–${WATER.salMax} ppt`);
    if (o != null && o < WATER.doMin) w.push(`DO di bawah ${WATER.doMin} mg/L`);
    return w;
  }

  /* ---------- form ---------- */
  const options = (list, ph) => `<option value="">${ph}</option>` + list.map((x) => `<option>${esc(x)}</option>`).join('');
  function field(type, key, label, control, hint) {
    const id = `mi-${type}-${key}`;
    return `<div class="field"><label for="${id}">${label}</label>${control(id, `name="${key}" aria-describedby="${id}-err"`)}${hint ? `<span class="field-hint">${hint}</span>` : ''}<span class="field-error" id="${id}-err" data-err="${key}"></span></div>`;
  }
  const text = (attrs) => (id, a) => `<input class="input" id="${id}" ${a} ${attrs} />`;
  const select = (html) => (id, a) => `<select class="select" id="${id}" ${a}>${html}</select>`;
  const aptInput = (list) => text(`list="${list}" autocomplete="off" placeholder="AP-0001"`);
  const dateInput = text(`type="date" max="${today()}" value="${today()}"`);

  function forms() {
    const racks = CH.racks().filter((r) => r !== CH.QUARANTINE);
    const empty = data.apartments.filter((a) => a.status === 'kosong' && a.rack !== CH.QUARANTINE).map((a) => a.code);
    const filled = data.apartments.filter((a) => a.status !== 'kosong').map((a) => a.code);
    const lists = `<datalist id="mi-empty">${empty.map((c) => `<option value="${esc(c)}">`).join('')}</datalist><datalist id="mi-filled">${filled.map((c) => `<option value="${esc(c)}">`).join('')}</datalist>`;
    const body = {
      tebar: [
        field('tebar', 'apt', 'Apartemen kosong', aptInput('mi-empty'), `${empty.length} box kosong di luar karantina`),
        field('tebar', 'weightG', 'Bobot awal (g)', text('inputmode="decimal"'), '20–300 g'),
        field('tebar', 'costIdr', 'Biaya bibit (Rp)', text('inputmode="numeric"')),
        field('tebar', 'date', 'Tanggal tebar', dateInput)
      ],
      bobot: [
        field('bobot', 'apt', 'Apartemen terisi', aptInput('mi-filled')),
        field('bobot', 'weightG', 'Bobot (g)', text('inputmode="decimal"'), '1–2000 g'),
        field('bobot', 'date', 'Tanggal timbang', dateInput)
      ],
      air: [
        field('air', 'rack', 'Rak', select(options(racks, 'Pilih rak'))),
        field('air', 'temp', 'Suhu (°C)', text('inputmode="decimal"'), `Ambang ${WATER.tempMin}–${WATER.tempMax} °C`),
        field('air', 'sal', 'Salinitas (ppt)', text('inputmode="decimal"'), `Ambang ${WATER.salMin}–${WATER.salMax} ppt`),
        field('air', 'do', 'Oksigen terlarut (mg/L)', text('inputmode="decimal"'), `Minimum ${WATER.doMin} mg/L`),
        field('air', 'ph', 'pH', text('inputmode="decimal"'))
      ],
      mortalitas: [
        field('mortalitas', 'apt', 'Apartemen terisi', aptInput('mi-filled')),
        field('mortalitas', 'cause', 'Penyebab', select(options(CAUSES, 'Pilih penyebab'))),
        field('mortalitas', 'note', 'Catatan', (id, a) => `<textarea class="input" id="${id}" ${a} rows="3" style="padding:10px 12px"></textarea>`, 'Wajib bila penyebab Lainnya')
      ]
    };
    return lists + Object.keys(TYPES).map((t) => `<div id="panel-${t}" role="tabpanel" aria-labelledby="tab-${t}" class="tab-panel">
      <form class="card" data-type="${t}" novalidate><div class="form-grid">${body[t].join('')}</div>
        ${t === 'air' ? '<div class="row row--wrap" data-warn aria-live="polite"></div>' : ''}
        <div class="modal-actions"><button type="reset" class="btn">Kosongkan</button><button type="submit" class="btn btn--primary">Simpan ${TYPES[t].toLowerCase()}</button></div></form></div>`).join('');
  }

  function entriesTable() {
    const rows = data.manualEntries.map((m) => {
      const [cls, label] = SOURCE[m.source] || ['', esc(m.source)];
      return `<tr><td class="mono">${esc(m.time)}</td><td>${esc(TYPES[m.type] || m.type)}</td><td class="mono">${esc(m.apt || 'Rak ' + m.rack)}</td><td>${esc(m.summary)}</td><td>${esc(m.by)}</td><td><span class="pill ${cls}">${label}</span></td></tr>`;
    }).join('');
    return `<div class="card card--flush"><div class="section-head card-pad"><h2>Entri terbaru</h2><span class="count">${data.manualEntries.length} entri</span></div>
      <div class="table-wrap"><table class="table"><thead><tr><th>Waktu</th><th>Jenis</th><th>Apartemen/Rak</th><th>Rincian</th><th>Oleh</th><th>Sumber</th></tr></thead><tbody>${rows}</tbody></table></div></div>`;
  }

  /** Terapkan entri valid ke data halaman; mengembalikan ringkasan untuk tabel. */
  // shortcut: hanya di memori; POST /crab/ajax/manual-entry saat backend ada.
  function apply(type, v) {
    const n = (k) => toNum(v[k]);
    const a = v.apt && data.apartments.find((x) => x.code === toCode(v.apt));
    if (type === 'tebar') {
      const cost = +String(v.costIdr).replace(/[.\s]/g, '');
      Object.assign(a, { status: 'terisi', weightG: n('weightG'), day: 0, costIdr: cost });
      return `Tebar bibit ${CH.fmt.num(n('weightG'))} g · ${CH.fmt.idr(cost)}`;
    }
    if (type === 'bobot') { a.weightG = n('weightG'); return `Bobot ${CH.fmt.num(n('weightG'))} g`; }
    if (type === 'air') {
      data.apartments.forEach((x) => { if (x.rack === v.rack) x.lastWaterCheck = 'Hari ini'; });
      return `Suhu ${CH.fmt.num(n('temp'))} °C · Salinitas ${CH.fmt.num(n('sal'))} ppt · DO ${CH.fmt.num(n('do'))} mg/L · pH ${CH.fmt.num(n('ph'))}`;
    }
    Object.assign(a, { status: 'kosong', weightG: null, day: null, lastFeed: null, lastWaterCheck: null, costIdr: 0, revenueIdr: null });
    return `Mati · ${v.cause}${String(v.note || '').trim() ? ' · ' + String(v.note).trim() : ''}`;
  }

  function submit(form) {
    const type = form.dataset.type;
    const v = Object.fromEntries(new FormData(form));
    const errors = validateManualEntry(type, v, data.apartments);
    let first = null;
    form.querySelectorAll('[name]').forEach((el) => {
      const msg = errors[el.name] || '';
      form.querySelector(`[data-err="${el.name}"]`).textContent = msg;
      el.setAttribute('aria-invalid', String(!!msg));
      if (msg && !first) first = el;
    });
    if (first) return first.focus();
    const summary = apply(type, v);
    const now = new Date();
    data.manualEntries.unshift({
      id: 'm' + Date.now(), type, [type === 'air' ? 'rack' : 'apt']: type === 'air' ? v.rack : toCode(v.apt), summary,
      by: (CH.user && CH.user.name) || 'Anda', time: `Hari ini ${String(now.getHours()).padStart(2, '0')}.${String(now.getMinutes()).padStart(2, '0')}`, source: 'web'
    });
    CH.ui.toast(TYPES[type] + ' disimpan (contoh)');
    CH.router.go();
  }

  CH.router.register('input-manual', {
    render(root) {
      const batch = data.batches.find((b) => b.id === CH.store.batchId);
      const head = `<div class="row row--between row--wrap" style="margin-bottom:20px"><p class="eyebrow">${esc(batch.id)} · ${esc(batch.name)}</p></div>`;
      if (batch.status !== 'berjalan') {
        root.innerHTML = head + `<div class="card empty"><b>Input manual tidak tersedia</b><span>${batch.status === 'selesai' ? 'Batch ini sudah selesai. Entri tidak bisa ditambahkan.' : 'Batch ini belum dimulai. Input manual tersedia setelah batch berjalan.'}</span></div>`;
        return;
      }
      root.innerHTML = head + `<div class="stack input-manual">
        <div class="tabs" role="tablist" aria-label="Jenis entri manual">${Object.keys(TYPES).map((t) => `<button class="tab" role="tab" id="tab-${t}" aria-controls="panel-${t}">${TYPES[t]}</button>`).join('')}</div>
        <div>${forms()}</div>
        <p class="muted">Entri dari web ditandai sumber <b>Web</b> dan tampil berdampingan dengan entri aplikasi lapangan.</p>
        ${entriesTable()}</div>`;
      const wrap = root.querySelector('.input-manual');
      wrap.addEventListener('submit', (e) => { e.preventDefault(); submit(e.target); });
      wrap.addEventListener('reset', (e) => {
        e.target.querySelectorAll('[data-err], [data-warn]').forEach((el) => { el.textContent = ''; });
        e.target.querySelectorAll('[aria-invalid]').forEach((el) => el.removeAttribute('aria-invalid'));
      });
      wrap.addEventListener('input', (e) => {
        const form = e.target.closest('form[data-type="air"]');
        if (!form) return;
        form.querySelector('[data-warn]').innerHTML = waterWarnings(Object.fromEntries(new FormData(form))).map((w) => `<span class="pill pill--amber">${esc(w)}</span>`).join('');
      });
      const show = CH.ui.wireTabs(wrap, (id) => { state.tab = id; });
      show(wrap.querySelector('#' + state.tab));
    }
  });
})();
