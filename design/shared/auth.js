/* CrabHub — login contoh untuk mobile & desktop.
   shortcut: akun dan pemeriksaan sandi di browser hanya untuk prototipe; ganti dengan Better Auth di server. */
window.CRAB_AUTH = (function () {
  const DEMO_PASSWORD = 'crabhub-demo';
  const accounts = [
    { email: 'hendra@muarasari.id', name: 'Hendra Wijaya', first: 'Hendra', initials: 'HW', role: 'owner', roleLabel: 'Owner', title: 'Owner' },
    { email: 'nadia@muarasari.id', name: 'Nadia Rahman', first: 'Nadia', initials: 'NR', role: 'manager', roleLabel: 'Manajer', title: 'Manajer Tambak' },
    { email: 'rudi@muarasari.id', name: 'Rudi Hartono', first: 'Rudi', initials: 'RH', role: 'worker', roleLabel: 'Pekerja', title: 'Pekerja Lapangan' }
  ];
  const memory = {}; // cadangan bila penyimpanan browser diblokir
  const key = (app) => 'crabhub-session-' + app;
  const byEmail = (email) => accounts.find((a) => a.email === String(email).trim().toLowerCase());

  return {
    accounts,
    demoPassword: DEMO_PASSWORD,
    verify: (email, password) => (password === DEMO_PASSWORD ? byEmail(email) || null : null),
    // Sesi hanya menyimpan email, tidak pernah sandi.
    start(app, account) {
      memory[app] = account.email;
      try { localStorage.setItem(key(app), account.email); } catch (e) { /* tetap jalan dari memori */ }
    },
    current(app) {
      let email = memory[app];
      try { email = localStorage.getItem(key(app)) || email; } catch (e) { /* pakai memori */ }
      return email ? byEmail(email) || null : null;
    },
    end(app) {
      delete memory[app];
      try { localStorage.removeItem(key(app)); } catch (e) { /* tidak ada yang perlu dihapus */ }
    }
  };
})();
