/* CrabHub web — aturan rak/box bersama di atas CH.data (diisi dari /crab/ajax/*).
   Perubahan rak/box/karantina dikirim ke server (rak.js, beranda.js); di sini hanya pembacaan untuk validasi & tampilan. */
(function () {
  const CH = window.CH;
  const QUARANTINE = 'Karantina';
  // Sama dengan TenantService::quarantineNeed (rasio 10% bawaan tambak): minimal 10%, sisakan 1 box produksi.
  const quarantineTarget = (total) => Math.min(Math.ceil(total * 0.1), total - 1);

  CH.QUARANTINE = QUARANTINE;
  CH.quarantineTarget = quarantineTarget;
  // Rak produksi urut abjad, karantina selalu terakhir.
  CH.racks = () => [...new Set(CH.data.apartments.map((a) => a.rack))].sort((a, b) => (a === QUARANTINE) - (b === QUARANTINE) || a.localeCompare(b));
})();
