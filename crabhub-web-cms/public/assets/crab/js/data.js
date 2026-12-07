/* CrabHub web — aturan rak/box di atas CH.data (diisi dari /crab/ajax/*).
   Dipindah dari design/desktop/js/data.js tanpa data contoh; data contoh kini di app/Data/stub/data.json. */
(function () {
  const CH = window.CH;
  const QUARANTINE = 'Karantina';
  const rackOf = (i) => String.fromCharCode(65 + Math.floor(i / 90)); // 90 box per rak: A, B, C, ...
  const quarantineTarget = (total) => Math.min(Math.ceil(total * 0.1), total - 1); // minimal 10%, sisakan 1 box produksi
  const emptyBox = (code, rack) => ({ code, rack, status: 'kosong', weightG: null, day: null, lastFeed: null, lastWaterCheck: null, costIdr: 0, revenueIdr: null });
  const apts = () => CH.data.apartments;
  const inQuarantine = () => apts().filter((a) => a.rack === QUARANTINE);
  const codeNo = (code) => parseInt(code.slice(3), 10);

  CH.rackOf = rackOf;
  CH.QUARANTINE = QUARANTINE;
  CH.quarantineTarget = quarantineTarget;
  // Rak produksi urut abjad, karantina selalu terakhir.
  CH.racks = () => [...new Set(apts().map((a) => a.rack))].sort((a, b) => (a === QUARANTINE) - (b === QUARANTINE) || a.localeCompare(b));

  // shortcut: perubahan box hanya di memori halaman; ganti dengan POST ke crab_apartments saat backend ada.
  const syncBatchCount = () => {
    const b = CH.data.batches.find((x) => x.status === 'berjalan');
    if (b) b.apartments = apts().length;
  };
  // Nomor box tidak pernah dipakai ulang (label QR box terhapus mungkin sudah tercetak).
  // Mengembalikan nomor tertinggi yang pernah ada sekaligus mencatatnya; panggil sebelum menghapus box.
  // shortcut: hanya diingat di memori halaman; backend memakai sequence/last_no per batch.
  let issuedMax = 0;
  CH.highestBoxNo = () => (issuedMax = Math.max(issuedMax, ...apts().map((a) => codeNo(a.code))));

  CH.addBoxes = (n) => {
    let nextNo = CH.highestBoxNo();
    let production = apts().filter((a) => a.rack !== QUARANTINE).length;
    const needQuarantine = quarantineTarget(apts().length + n) - inQuarantine().length;
    const added = Array.from({ length: n }, (_, k) => emptyBox('AP-' + String(++nextNo).padStart(4, '0'), k < needQuarantine ? QUARANTINE : rackOf(production++)));
    apts().push(...added);
    syncBatchCount();
    return added;
  };
  // Hanya box kosong, batch tetap punya minimal 1 box dan jatah karantina minimal 10%. Mengembalikan pesan bila ditolak.
  CH.removeBox = (code) => {
    const list = apts();
    const i = list.findIndex((a) => a.code === code && a.status === 'kosong');
    if (i < 0 || list.length <= 1) return 'Box tidak bisa dihapus: batch minimal berisi 1 box';
    if (list[i].rack === QUARANTINE && inQuarantine().length - 1 < quarantineTarget(list.length - 1)) return 'Box tidak bisa dihapus: karantina minimal 10% dari total box';
    CH.highestBoxNo();
    list.splice(i, 1);
    syncBatchCount();
    return '';
  };

  const moveCrab = (from, to, status) => {
    ['weightG', 'day', 'lastFeed', 'lastWaterCheck', 'costIdr', 'revenueIdr'].forEach((f) => { to[f] = from[f]; });
    to.status = status;
    Object.assign(from, emptyBox(from.code, from.rack));
    return to;
  };
  // Mengembalikan box tujuan, atau undefined bila tidak ada box kosong.
  CH.moveToQuarantine = (a) => {
    const to = inQuarantine().find((x) => x.status === 'kosong');
    return to && moveCrab(a, to, 'perlu cek');
  };
  CH.returnFromQuarantine = (a) => {
    const to = apts().find((x) => x.rack !== QUARANTINE && x.status === 'kosong');
    return to && moveCrab(a, to, a.day >= 30 ? 'siap panen' : 'terisi');
  };
})();
