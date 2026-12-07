/* CrabHub desktop — data contoh (bukan data nyata). Namespace global CH. */
window.CH = window.CH || {};
CH.pages = CH.pages || {};
CH.ui = CH.ui || {};

(function () {
  // PRNG berbiji agar data sama setiap muat ulang
  let seed = 20260111;
  const rnd = () => ((seed = (seed * 1664525 + 1013904223) % 4294967296) / 4294967296);
  const rackOf = (i) => String.fromCharCode(65 + Math.floor(i / 90)); // 90 box per rak: A, B, C, ...
  const QUARANTINE = 'Karantina';
  const quarantineTarget = (total) => Math.min(Math.ceil(total * 0.1), total - 1); // minimal 10%, sisakan 1 box produksi
  const emptyBox = (i, rack) => ({ code: 'AP-' + String(i + 1).padStart(4, '0'), rack, status: 'kosong', weightG: null, day: null, lastFeed: null, lastWaterCheck: null, costIdr: 0, revenueIdr: null });

  // 324 box produksi (11 kosong, 6 siap panen, 3 perlu cek, sisanya terisi) + 36 box karantina (2 terisi kepiting sakit)
  const emptyIdx = new Set([4, 31, 47, 88, 95, 120, 144, 178, 190, 233, 289, 341]);
  const harvestIdx = new Set([12, 77, 150, 211, 262, 318]);
  const checkIdx = new Set([208, 214, 221]);
  const PRICE_PER_G = 150; // Rp per gram (proyeksi jual)
  const feedTimes = ['06.05', '06.12', '06.20', '06.31', '06.44'];
  const waterDays = ['Sen', 'Sel', 'Rab', 'Kam'];

  const apartments = [];
  for (let i = 0; i < 360; i++) {
    const rack = i >= 324 ? QUARANTINE : rackOf(i);
    const { code } = emptyBox(i, rack);
    let status = 'terisi';
    if (emptyIdx.has(i)) status = 'kosong';
    else if (harvestIdx.has(i)) status = 'siap panen';
    else if (checkIdx.has(i)) status = 'perlu cek';
    if (i >= 324) status = i < 326 ? 'perlu cek' : 'kosong';
    if (status === 'kosong') {
      apartments.push(emptyBox(i, rack));
      continue;
    }
    const day = status === 'siap panen' ? 30 : 8 + Math.floor(rnd() * 11); // 8..18
    const noise = Math.round((rnd() - 0.5) * 24);
    const weightG = Math.round(42 + day * 4.5 + noise) + (status === 'perlu cek' ? -22 : 0);
    const projected = weightG + (30 - day) * 4.8;
    const costIdr = Math.round(5000 + day * 700 + 1200);
    apartments.push({
      code, rack, status, weightG, day,
      lastFeed: 'Hari ini ' + feedTimes[Math.floor(rnd() * feedTimes.length)],
      lastWaterCheck: waterDays[Math.floor(rnd() * waterDays.length)],
      costIdr,
      revenueIdr: Math.round(projected * PRICE_PER_G)
    });
  }

  const costs = apartments.reduce((a, p) => {
    if (p.status === 'kosong') return a;
    a.bibit += 5000; a.pakan += p.day * 700; a.operasional += 1200;
    return a;
  }, { bibit: 0, pakan: 0, operasional: 0 });

  CH.data = {
    farm: { name: 'Muara Sari', owner: 'Hendra Wijaya', location: 'Tarakan, Kalimantan Utara' },
    batches: [
      { id: 'B-2026-01', name: 'Batch Januari', status: 'berjalan', day: 18, totalDays: 30, apartments: 360, sr: 94.2 },
      { id: 'B-2025-12', name: 'Batch Desember', status: 'selesai', day: 30, totalDays: 30, apartments: 340, sr: 91.0 },
      { id: 'B-2026-02', name: 'Batch Februari', status: 'direncanakan', day: 0, totalDays: 30, apartments: 360, sr: null }
    ],
    apartments,
    alerts: [
      { id: 'a1', level: 'danger', title: 'Oksigen rendah di Rak C-03', detail: '3 apartemen di bawah 4 mg/L sejak 06.40.', apt: 'AP-0208' },
      { id: 'a2', level: 'amber', title: 'Pakan Rak B belum dicatat', detail: 'Belum dicatat sampai 09.30; pengingat terkirim.', apt: 'AP-0120' },
      { id: 'a3', level: 'amber', title: '6 apartemen siap panen', detail: 'Mencapai hari ke-30; jadwalkan panen.', apt: 'AP-0013' }
    ],
    workers: [
      { id: 'w1', name: 'Rudi Hartono', role: 'Pekerja lapangan', racks: ['A'], active: true },
      { id: 'w2', name: 'Siti Aminah', role: 'Pekerja lapangan', racks: ['B'], active: true },
      { id: 'w3', name: 'Andi Pratama', role: 'Pekerja lapangan', racks: ['C'], active: true },
      { id: 'w4', name: 'Dewi Lestari', role: 'Pekerja lapangan', racks: ['D'], active: true }
    ],
    tasksToday: [
      { worker: 'Rudi Hartono', task: 'Mengganti filter · Semua rak', done: true, photo: true, time: '06.25' },
      { worker: 'Siti Aminah', task: 'Cleaning sisa pakan & drain · Semua rak', done: true, photo: true, time: '06.55' },
      { worker: 'Rudi Hartono', task: 'Cek mortality pagi', done: true, photo: null, time: '07.10' },
      { worker: 'Siti Aminah', task: 'Prepare pakan', done: true, photo: null, time: '07.30' },
      { worker: 'Rudi Hartono', task: 'Kasih pakan · 3 dari 5 rak', done: false, photo: false, time: '—' },
      { worker: '—', task: 'Cek mortality sore', done: false, photo: null, time: '—' },
      { worker: '—', task: 'Closingan', done: false, photo: null, time: '—' }
    ],
    costs,
    feedStock: [
      { id: 'f1', name: 'Pelet Kepiting Premium', type: 'pelet', unit: 'kg', stock: 42, dailyUsage: 3.2, minStock: 15, price: 28000 },
      { id: 'f2', name: 'Ikan Rucah Segar', type: 'segar', unit: 'kg', stock: 8.5, dailyUsage: 5.0, minStock: 10, price: 12000 },
      { id: 'f3', name: 'Vitamin & Mineral Mix', type: 'suplemen', unit: 'kg', stock: 3.2, dailyUsage: 0.4, minStock: 1, price: 85000 },
      { id: 'f4', name: 'Kerang Halus', type: 'segar', unit: 'kg', stock: 5.0, dailyUsage: 1.8, minStock: 5, price: 15000 }
    ],
    conflicts: [
      { id: 'c1', apt: 'AP-0120', worker: 'Siti Aminah', entry: 'Tebar bibit 68 g', reason: 'Apartemen sudah terisi oleh perangkat lain (Rudi, 07.12).', status: 'baru' },
      { id: 'c2', apt: 'AP-0145', worker: 'Rudi Hartono', entry: 'Pakan 12 g', reason: 'Pakan hari ini sudah tercatat 11 g.', status: 'baru' },
      { id: 'c3', apt: 'AP-0233', worker: 'Dewi Lestari', entry: 'Bobot sampel 131 g', reason: 'Selisih >20% dari bobot minggu lalu (96 g).', status: 'baru' },
      { id: 'c4', apt: 'AP-0089', worker: 'Andi Pratama', entry: 'Cek air DO 3,1 mg/L', reason: 'Dicatat 7 hari offline; terkirim terlambat.', status: 'baru' },
      { id: 'c5', apt: 'AP-0301', worker: 'Siti Aminah', entry: 'Foto bukti sortir', reason: 'Foto kedua untuk tugas yang sama.', status: 'baru' }
    ],
    photos: Array.from({ length: 12 }, (_, i) => ({
      id: 'p' + (i + 1),
      worker: ['Rudi Hartono', 'Siti Aminah', 'Andi Pratama', 'Dewi Lestari'][i % 4],
      task: ['Pakan pagi', 'Cek air', 'Sortir box'][i % 3],
      apt: 'AP-' + String(20 + i * 17).padStart(4, '0'),
      date: i < 6 ? 'Hari ini' : 'Kemarin',
      time: ['06.12', '09.02', '13.05', '16.31'][i % 4]
    })),
    activity: [
      ['06.12', 'Rudi Hartono', 'Pakan pagi · Rak A', 'tersinkron'],
      ['06.20', 'Rudi Hartono', 'Foto bukti pakan', 'tersinkron'],
      ['07.12', 'Rudi Hartono', 'Tebar bibit AP-0120', 'tersinkron'],
      ['07.40', 'Siti Aminah', 'Tebar bibit AP-0120', 'bentrok'],
      ['08.05', 'Andi Pratama', 'Bobot sampel AP-0233', 'menunggu'],
      ['08.30', 'Dewi Lestari', 'Sortir box Rak D', 'perangkat'],
      ['09.02', 'Andi Pratama', 'Cek air Rak C', 'tersinkron'],
      ['09.15', 'Siti Aminah', 'Pakan Rak B', 'gagal'],
      ['09.40', 'Rudi Hartono', 'Cek air AP-0089', 'menunggu'],
      ['10.05', 'Dewi Lestari', 'Foto bukti sortir', 'perangkat'],
      ['10.30', 'Andi Pratama', 'Pakan Rak C', 'tersinkron'],
      ['11.02', 'Siti Aminah', 'Bobot sampel AP-0145', 'tersinkron'],
      ['11.40', 'Rudi Hartono', 'Catatan apartemen AP-0012', 'tersinkron'],
      ['12.10', 'Dewi Lestari', 'Pakan Rak D', 'menunggu'],
      ['12.45', 'Andi Pratama', 'Foto bukti air', 'tersinkron']
    ].map(([time, worker, action, sync]) => ({ time, worker, action, sync }))
  };

  CH.fmt = {
    idr: (n) => 'Rp ' + Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.'),
    g: (n) => (n == null ? '—' : n + ' g'),
    pct: (n, d = 1) => n.toFixed(d).replace('.', ',') + '%',
    num: (n) => String(Math.round(n * 100) / 100).replace('.', ',')
  };

  CH.store = { batchId: CH.data.batches[0].id };

  CH.rackOf = rackOf;
  CH.QUARANTINE = QUARANTINE;
  CH.quarantineTarget = quarantineTarget;
  const inQuarantine = () => apartments.filter((a) => a.rack === QUARANTINE);
  // Rak produksi urut abjad, karantina selalu terakhir.
  CH.racks = () => [...new Set(apartments.map((a) => a.rack))].sort((a, b) => (a === QUARANTINE) - (b === QUARANTINE) || a.localeCompare(b));
  // shortcut: hanya di memori, hilang saat dimuat ulang; simpan ke crab_apartments saat backend ada
  const syncBatchCount = () => { CH.data.batches.find((b) => b.status === 'berjalan').apartments = apartments.length; };
  let nextIndex = apartments.length; // nomor tidak dipakai ulang: label QR box terhapus mungkin sudah tercetak
  let nextProductionIndex = 324;
  CH.addBoxes = (n) => {
    const needQuarantine = quarantineTarget(apartments.length + n) - inQuarantine().length;
    const added = Array.from({ length: n }, (_, k) => emptyBox(nextIndex++, k < needQuarantine ? QUARANTINE : rackOf(nextProductionIndex++)));
    apartments.push(...added);
    syncBatchCount();
    return added;
  };
  // Hanya box kosong, batch tetap punya minimal 1 box dan jatah karantina minimal 10%. Mengembalikan pesan bila ditolak.
  CH.removeBox = (code) => {
    const i = apartments.findIndex((a) => a.code === code && a.status === 'kosong');
    if (i < 0 || apartments.length <= 1) return 'Box tidak bisa dihapus: batch minimal berisi 1 box';
    if (apartments[i].rack === QUARANTINE && inQuarantine().length - 1 < quarantineTarget(apartments.length - 1)) return 'Box tidak bisa dihapus: karantina minimal 10% dari total box';
    apartments.splice(i, 1);
    syncBatchCount();
    return '';
  };

  const moveCrab = (from, to, status) => {
    ['weightG', 'day', 'lastFeed', 'lastWaterCheck', 'costIdr', 'revenueIdr'].forEach((f) => { to[f] = from[f]; });
    to.status = status;
    Object.assign(from, emptyBox(0, from.rack), { code: from.code });
    return to;
  };
  // Mengembalikan box tujuan, atau undefined bila tidak ada box kosong.
  CH.moveToQuarantine = (a) => {
    const to = inQuarantine().find((x) => x.status === 'kosong');
    return to && moveCrab(a, to, 'perlu cek');
  };
  CH.returnFromQuarantine = (a) => {
    const to = apartments.find((x) => x.rack !== QUARANTINE && x.status === 'kosong');
    return to && moveCrab(a, to, a.day >= 30 ? 'siap panen' : 'terisi');
  };
})();
