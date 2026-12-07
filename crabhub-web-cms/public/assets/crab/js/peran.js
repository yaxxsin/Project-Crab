/* CrabHub web — Profil › Peran & akses: responsibility CRAB_OWNER/MANAGER/WORKER × menu (fnd_resp_role atas fnd_menu, app_id CRAB).
   Matriks hak hanya dibaca (hak bawaan FoundationSeeder, PRD §5). Hak profil.akun: pengguna baru (CH.userForm),
   peran & status akun (PATCH /crab/ajax/peran/akun/<id>). Server memeriksa ulang: owner aktif terakhir, akun sendiri, akun tanpa email. */
(function () {
  const { data, esc } = CH;
  const OWNER = 'CRAB_OWNER';
  const WEB = ['CRAB_OWNER', 'CRAB_MANAGER'];
  const FLAGS = [['R', 'Baca'], ['I', 'Tambah'], ['E', 'Ubah'], ['D', 'Hapus']];
  const FORM_LABEL = { WEB: 'Web (dashboard)', MOB: 'Mobile (lapangan)' };
  let selected = OWNER;

  function roleCards() {
    return data.responsibilities.map((r) => `<button class="card kpi peran-card col-4" data-role="${esc(r.id)}" aria-pressed="${r.id === selected}">
        <span class="kpi__label mono">${esc(r.id)}</span><span class="kpi__value">${esc(r.label)}</span>
        <span class="kpi__note">${esc(r.description)}</span><span class="kpi__note"><b>${r.users.length}</b> pengguna</span></button>`).join('');
  }

  function matrix(role) {
    const full = role.id === OWNER;
    const rows = ['WEB', 'MOB'].map((type) => {
      const menus = data.menus.filter((m) => m.formType === type);
      return `<tr class="peran-group"><th colspan="5" scope="colgroup">${FORM_LABEL[type]}</th></tr>` + menus.map((m) => {
        // Menu induk hanya judul kelompok: hak yang berlaku ada di submenunya (MenuAccess::PAGE_MENU).
        if (menus.some((c) => c.parent === m.id)) return `<tr><th colspan="5" scope="rowgroup"><b>${esc(m.label)}</b></th></tr>`;
        const r = full ? 'RIED' : role.rights[m.id] || '';
        const name = m.parent ? `<span class="peran-child">${esc(m.label)}</span>` : `<b>${esc(m.label)}</b>`;
        const boxes = FLAGS.map(([f, l]) => `<td class="peran-cell"><input type="checkbox" aria-label="${l} ${esc(m.label)}"${r.includes(f) ? ' checked' : ''} disabled /></td>`).join('');
        return `<tr><th scope="row">${name}</th>${boxes}</tr>`;
      }).join('');
    }).join('');
    return `<div class="table-wrap"><table class="table peran-matrix"><thead><tr><th>Menu</th>${FLAGS.map(([, l]) => `<th class="peran-cell">${l}</th>`).join('')}</tr></thead><tbody>${rows}</tbody></table></div>`;
  }

  /** Akun beserta peran aktifnya. */
  const find = (id) => data.responsibilities.flatMap((role) => role.users.map((u) => ({ u, role }))).find((x) => x.u.id === id);

  function usersTable(canEdit) {
    const self = CH.user && CH.user.id;
    let i = 0;
    const rows = data.responsibilities.flatMap((r) => r.users.map((u) => {
      const locked = !canEdit || u.id === self;
      // Akun tanpa email (pekerja dari Tambak & pekerja) tidak bisa masuk web, jadi tidak bisa jadi owner/manajer.
      const opts = data.responsibilities.map((x) => `<option value="${esc(x.id)}"${x.id === r.id ? ' selected' : ''}${!u.email && WEB.includes(x.id) ? ' disabled' : ''}>${esc(x.label)}</option>`).join('');
      return `<tr data-user="${esc(u.id)}" class="${u.active ? '' : 'is-inactive'}"><td><b>${esc(u.name)}</b><br><span class="muted">${u.email ? esc(u.email) : 'Tanpa email · hanya aplikasi mobile'}</span></td>
      <td><label class="sr" for="role-${++i}">Peran ${esc(u.name)}</label><select class="select peran-select" id="role-${i}" data-user-role${locked ? ' disabled' : ''}>${opts}</select></td>
      <td><div class="row">${u.active ? '<span class="pill pill--success">Aktif</span>' : '<span class="pill">Nonaktif</span>'}${locked ? '' : `<button class="btn btn--sm" data-toggle>${u.active ? 'Nonaktifkan' : 'Aktifkan'}</button>`}</div></td></tr>`;
    })).join('');
    return `<div class="table-wrap"><table class="table"><thead><tr><th>Nama</th><th>Peran</th><th>Status</th></tr></thead><tbody>${rows}</tbody></table></div>`;
  }

  /** Konfirmasi lalu PATCH akun; ditolak server → toast pesan server dan modal ditutup. */
  function confirmPatch(title, text, label, danger, u, body, trigger) {
    const box = CH.ui.modal.open(title, `<p>${text}</p><div class="modal-actions"><button class="btn" data-close-panel>Batal</button><button class="btn ${danger ? 'btn--danger' : 'btn--primary'}" data-ok>${label}</button></div>`, trigger);
    const ok = box.querySelector('[data-ok]');
    ok.onclick = () => { ok.disabled = true; CH.send('PATCH', 'peran/akun/' + encodeURIComponent(u.id), body).catch(() => CH.ui.modal.close()); };
  }

  CH.router.register('peran', {
    render(root) {
      const role = data.responsibilities.find((r) => r.id === selected) || data.responsibilities[0];
      selected = role.id;
      const hint = role.id === OWNER ? 'Owner selalu punya akses penuh.' : 'Hak bawaan peran ini.';
      const add = CH.auth.can('profil.akun', 'I') ? '<button class="btn btn--sm btn--primary" data-add-account><svg class="icon"><use href="#i-plus"/></svg>Tambah pengguna</button>' : '';
      root.innerHTML = `<div class="grid">${roleCards()}
        <div class="card card--flush col-12"><div class="section-head card-pad"><div><h2>Hak akses · ${esc(role.label)}</h2><p class="field-hint">${hint}</p></div></div>${matrix(role)}</div>
        <div class="card card--flush col-12"><div class="section-head card-pad"><h2>Pengguna</h2><div class="row"><span class="count">${data.responsibilities.reduce((n, r) => n + r.users.length, 0)} akun</span>${add}</div></div>${usersTable(CH.auth.can('profil.akun', 'E'))}</div></div>`;
      const grid = root.firstElementChild;

      grid.addEventListener('click', (e) => {
        const card = e.target.closest('[data-role]');
        if (card) { selected = card.dataset.role; CH.router.go(); root.querySelector(`[data-role="${selected}"]`).focus(); return; }
        if (e.target.closest('[data-add-account]')) return CH.userForm(e.target.closest('button'), { roles: data.responsibilities.map((r) => [r.id, r.label]), racks: data.racks.map((r) => r.code) });
        const tg = e.target.closest('[data-toggle]');
        if (!tg) return;
        const { u } = find(tg.closest('[data-user]').dataset.user);
        confirmPatch(u.active ? 'Nonaktifkan akun' : 'Aktifkan akun',
          u.active ? `${esc(u.name)} tidak bisa masuk lagi, dan sesinya yang masih terbuka langsung berakhir. Riwayatnya tetap tersimpan.` : `${esc(u.name)} akan bisa masuk kembali.`,
          u.active ? 'Nonaktifkan' : 'Aktifkan', u.active, u, { active: !u.active }, tg);
      });

      grid.addEventListener('change', (e) => {
        const sel = e.target.closest('[data-user-role]');
        if (!sel) return;
        const { u, role: from } = find(sel.closest('[data-user]').dataset.user);
        const to = data.responsibilities.find((r) => r.id === sel.value);
        sel.value = from.id; // tersimpan hanya setelah konfirmasi; sukses → halaman dimuat ulang dari server
        confirmPatch('Ubah peran', `Peran <b>${esc(u.name)}</b> berubah dari ${esc(from.label)} menjadi <b>${esc(to.label)}</b>: ${esc(to.description)} Berlaku langsung.`,
          'Ubah peran', to.id === 'CRAB_WORKER', u, { responsibility: to.id }, sel);
      });
    }
  });
})();
