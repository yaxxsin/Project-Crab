/* CrabHub web — aturan rak/box bersama di atas CH.data (diisi dari /crab/ajax/*).
   Perubahan rak/box/karantina dikirim ke server (rak.js, beranda.js); di sini hanya pembacaan untuk validasi & tampilan. */
(function () {
  const CH = window.CH;
  const QUARANTINE = 'Karantina';
  // Sama dengan TenantService::quarantineNeed: ceil(total × rasio tambak), sisakan 1 box produksi. toFixed: 30 × 0.1 = 3.0000000000000004 di JS.
  const quarantineTarget = (total) => Math.max(0, Math.min(Math.ceil(+(total * CH.quarantineRatio).toFixed(6)), total - 1));

  CH.QUARANTINE = QUARANTINE;
  CH.quarantineTarget = quarantineTarget;
  CH.quarantinePct = String(+(CH.quarantineRatio * 100).toFixed(1)).replace('.', ',') + '%'; // label rasio, mis. "10%"
  // Bar stok pakan (Beranda, Pakan): penuh = 3× min. stok; tanpa min. stok bar penuh selama masih ada stok.
  CH.feedPct = (f) => (f.minStock > 0 ? Math.min(100, (f.stock / (f.minStock * 3)) * 100) : f.stock > 0 ? 100 : 0);
  // Rak produksi urut abjad, karantina selalu terakhir.
  CH.racks = () => [...new Set(CH.data.apartments.map((a) => a.rack))].sort((a, b) => (a === QUARANTINE) - (b === QUARANTINE) || a.localeCompare(b));
})();
