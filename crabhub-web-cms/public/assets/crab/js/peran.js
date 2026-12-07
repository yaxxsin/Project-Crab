/* CrabHub web — Profil › Peran & akses: responsibility CRAB_OWNER/MANAGER/WORKER × menu (fnd_resp_role atas fnd_menu, app_id CRAB).
   Matriks hak hanya dibaca (hak bawaan FoundationSeeder); yang bisa diubah: peran tiap akun (PATCH /crab/ajax/peran/akun/<id>). */
(function () {
  const { data, esc } = CH;
  const OWNER = 'CRAB_OWNER';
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
        const r = full ? 'RIED' : role.rights[m.id] || '';
        const name = m.parent ? `<span class="peran-child">${esc(m.label)}</span>` : `<b>${esc(m.label)}</b>`;
        const boxes = FLAGS.map(([f, l]) => `<td class="peran-cell"><input type="checkbox" aria-label="${l} ${esc(m.label)}"${r.includes(f) ? ' checked' : ''} disabled /></td>`).join('');
        return `<tr><th scope="row">${name}</th>${boxes}</tr>`;
      }).join('');
    }).join('');
    return `<div class="table-wrap"><table class="table peran-matrix"><thead><tr><th>Menu</th>${FLAGS.map(([, l]) => `<th class="peran-cell">${l}</th>`).join('')}</tr></thead><tbody>${rows}</tbody></table></div>`;
  }

  function usersTable(canEdit) {
    const active = (id) => { const w = data.workers.find((x) => x.id === id); return !w || w.active; };
    const self = CH.user && CH.user.id;
    let i = 0;
    const rows = data.responsibilities.flatMap((r) => r.users.map((u) => `<tr data-user="${esc(u.id)}" data-role-id="${esc(r.id)}"><td><b>${esc(u.name)}</b></td>
      <td><label class="sr" for="role-${++i}">Peran ${esc(u.name)}</label><select class="select peran-select" id="role-${i}" data-user-role${canEdit && u.id !== self ? '' : ' disabled'}>${data.responsibilities.map((x) => `<option value="${esc(x.id)}"${x.id === r.id ? ' selected' : ''}>${esc(x.label)}</option>`).join('')}</select></td>
      <td>${active(u.id) ? '<span class="pill pill--success">Aktif</span>' : '<span class="pill">Nonaktif</span>'}</td></tr>`)).join('');
    return `<div class="table-wrap"><table class="table"><thead><tr><th>Nama</th><th>Peran</th><th>Status</th></tr></thead><tbody>${rows}</tbody></table></div>`;
  }

  CH.router.register('peran', {
    render(root) {
      const role = data.responsibilities.find((r) => r.id === selected) || data.responsibilities[0];
      selected = role.id;
      const hint = role.id === OWNER ? 'Owner selalu punya akses penuh.' : 'Hak bawaan peran ini.';
      root.innerHTML = `<div class="grid">${roleCards()}
        <div class="card card--flush col-12"><div class="section-head card-pad"><div><h2>Hak akses · ${esc(role.label)}</h2><p class="field-hint">${hint}</p></div></div>${matrix(role)}</div>
        <div class="card card--flush col-12"><div class="section-head card-pad"><h2>Pengguna</h2><span class="count">${data.responsibilities.reduce((n, r) => n + r.users.length, 0)} akun</span></div>${usersTable(CH.auth.can('profil.akun', 'E'))}</div></div>`;
      const grid = root.firstElementChild;

      grid.addEventListener('click', (e) => {
        const card = e.target.closest('[data-role]');
        if (card) { selected = card.dataset.role; CH.router.go(); root.querySelector(`[data-role="${selected}"]`).focus(); }
      });

      grid.addEventListener('change', (e) => {
        const sel = e.target.closest('[data-user-role]');
        if (!sel) return;
        const tr = sel.closest('[data-user]');
        const from = data.responsibilities.find((r) => r.id === tr.dataset.roleId);
        if (from.id === OWNER && from.users.length === 1) {
          sel.value = from.id;
          return CH.ui.toast('Tambak harus punya minimal satu owner');
        }
        sel.disabled = true;
        CH.send('PATCH', 'peran/akun/' + encodeURIComponent(tr.dataset.user), { responsibility: sel.value }).catch(() => { sel.value = from.id; sel.disabled = false; });
      });
    }
  });
})();
