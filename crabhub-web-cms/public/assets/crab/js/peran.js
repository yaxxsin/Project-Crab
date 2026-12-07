/* CrabHub web — Profil › Peran & akses: responsibility CRAB_OWNER/MANAGER/WORKER × menu (fnd_resp_role atas fnd_menu, app_id CRAB) */
(function () {
  const { data, esc } = CH;
  const OWNER = 'CRAB_OWNER';
  const FLAGS = [['R', 'Baca'], ['I', 'Tambah'], ['E', 'Ubah'], ['D', 'Hapus']];
  const FORM_LABEL = { WEB: 'Web (dashboard)', MOB: 'Mobile (lapangan)' };
  let selected = OWNER;

  /** Validasi hak satu peran ({menuId: subset 'RIED'}): Tambah/Ubah/Hapus butuh Baca pada menu yang sama; peran dengan hak WEB wajib punya Baca Beranda. Mengembalikan daftar pesan. */
  function validateRoleRights(rights, menus = data.menus) {
    const messages = [];
    const label = (id) => (menus.find((m) => m.id === id) || { label: id }).label;
    Object.keys(rights).forEach((id) => {
      const r = rights[id] || '';
      const extra = FLAGS.slice(1).filter(([f]) => r.includes(f)).map(([, l]) => l);
      if (extra.length && !r.includes('R')) messages.push(`${label(id)}: ${extra.join('/')} butuh hak Baca.`);
    });
    const web = menus.some((m) => m.formType === 'WEB' && rights[m.id]);
    if (web && !(rights.beranda || '').includes('R')) messages.push('Peran dengan akses web wajib punya hak Baca Beranda.');
    return messages;
  }
  window.validateRoleRights = CH.validateRoleRights = validateRoleRights;

  const roleOf = (name) => data.responsibilities.find((r) => r.users.includes(name));

  function roleCards() {
    return data.responsibilities.map((r) => `<button class="card kpi peran-card col-4" data-role="${esc(r.id)}" aria-pressed="${r.id === selected}">
        <span class="kpi__label mono">${esc(r.id)}</span><span class="kpi__value">${esc(r.label)}</span>
        <span class="kpi__note">${esc(r.description)}</span><span class="kpi__note"><b>${r.users.length}</b> pengguna</span></button>`).join('');
  }

  function matrix(role, editable) {
    const full = role.id === OWNER;
    const rows = ['WEB', 'MOB'].map((type) => {
      const menus = data.menus.filter((m) => m.formType === type);
      return `<tr class="peran-group"><th colspan="5" scope="colgroup">${FORM_LABEL[type]}</th></tr>` + menus.map((m) => {
        const r = full ? 'RIED' : role.rights[m.id] || '';
        const name = m.parent ? `<span class="peran-child">${esc(m.label)}</span>` : `<b>${esc(m.label)}</b>`;
        const boxes = FLAGS.map(([f, l]) => `<td class="peran-cell"><input type="checkbox" data-menu="${esc(m.id)}" data-flag="${f}" aria-label="${l} ${esc(m.label)}"${r.includes(f) ? ' checked' : ''}${editable ? '' : ' disabled'} /></td>`).join('');
        return `<tr><th scope="row">${name}</th>${boxes}</tr>`;
      }).join('');
    }).join('');
    return `<div class="table-wrap"><table class="table peran-matrix"><thead><tr><th>Menu</th>${FLAGS.map(([, l]) => `<th class="peran-cell">${l}</th>`).join('')}</tr></thead><tbody>${rows}</tbody></table></div>`;
  }

  function usersTable(owner) {
    const active = (name) => { const w = data.workers.find((x) => x.name === name); return !w || w.active; };
    let i = 0;
    const rows = data.responsibilities.flatMap((r) => r.users.map((name) => `<tr data-user="${esc(name)}"><td><b>${esc(name)}</b></td>
      <td><label class="sr" for="role-${++i}">Peran ${esc(name)}</label><select class="select peran-select" id="role-${i}" data-user-role${owner ? '' : ' disabled'}>${data.responsibilities.map((x) => `<option value="${esc(x.id)}"${x.id === r.id ? ' selected' : ''}>${esc(x.label)}</option>`).join('')}</select></td>
      <td>${active(name) ? '<span class="pill pill--success">Aktif</span>' : '<span class="pill">Nonaktif</span>'}</td></tr>`)).join('');
    return `<div class="table-wrap"><table class="table"><thead><tr><th>Nama</th><th>Peran</th><th>Status</th></tr></thead><tbody>${rows}</tbody></table></div>`;
  }

  CH.router.register('peran', {
    render(root) {
      const owner = CH.auth.isOwner();
      const role = data.responsibilities.find((r) => r.id === selected) || data.responsibilities[0];
      selected = role.id;
      const editable = owner && role.id !== OWNER;
      const hint = role.id === OWNER ? 'Owner selalu punya akses penuh; tidak bisa diubah.' : owner ? 'Centang hak per menu, lalu simpan.' : 'Hanya owner yang dapat mengubah hak akses.';
      root.innerHTML = `<div class="grid">${roleCards()}
        <div class="card card--flush col-12"><div class="section-head card-pad"><div><h2>Hak akses · ${esc(role.label)}</h2><p class="field-hint">${hint}</p></div>
          ${editable ? '<button class="btn btn--primary" data-save>Simpan perubahan</button>' : ''}</div>
          <div class="card-pad" data-errors role="alert" hidden></div>${matrix(role, editable)}</div>
        <div class="card card--flush col-12"><div class="section-head card-pad"><h2>Pengguna</h2><span class="count">${data.responsibilities.reduce((n, r) => n + r.users.length, 0)} akun</span></div>${usersTable(owner)}</div></div>`;
      const grid = root.firstElementChild;

      grid.addEventListener('click', (e) => {
        const card = e.target.closest('[data-role]');
        if (card) { selected = card.dataset.role; CH.router.go(); return root.querySelector(`[data-role="${selected}"]`).focus(); }
        if (!e.target.closest('[data-save]')) return;
        const rights = {};
        grid.querySelectorAll('[data-menu]:checked').forEach((c) => { rights[c.dataset.menu] = (rights[c.dataset.menu] || '') + c.dataset.flag; });
        const messages = validateRoleRights(rights);
        const box = grid.querySelector('[data-errors]');
        box.hidden = !messages.length;
        box.innerHTML = messages.map((m) => `<div class="alert alert--danger"><span>${esc(m)}</span></div>`).join('');
        const noBeranda = messages.some((m) => m.includes('Baca Beranda'));
        grid.querySelectorAll('[data-menu]').forEach((c) => {
          const r = rights[c.dataset.menu] || '';
          const bad = (/[IED]/.test(r) && !r.includes('R')) || (noBeranda && c.dataset.menu === 'beranda' && c.dataset.flag === 'R');
          c.setAttribute('aria-invalid', String(bad));
        });
        if (messages.length) return;
        // shortcut: hanya di memori; POST ke fnd_resp_role saat backend ada.
        role.rights = rights;
        CH.ui.toast(`Hak akses ${role.label} disimpan (contoh)`);
        CH.router.go();
      });

      grid.addEventListener('change', (e) => {
        const sel = e.target.closest('[data-user-role]');
        if (!sel) return;
        const name = sel.closest('[data-user]').dataset.user;
        const from = roleOf(name), to = data.responsibilities.find((r) => r.id === sel.value);
        if (from.id === OWNER && from.users.length === 1) {
          sel.value = from.id;
          return CH.ui.toast('Tambak harus punya minimal satu owner');
        }
        // shortcut: hanya di memori; POST ke fnd_user_resp saat backend ada.
        from.users = from.users.filter((n) => n !== name);
        to.users.push(name);
        CH.ui.toast(`${name} kini ${to.label} (contoh)`);
        CH.router.go();
      });
    }
  });
})();
