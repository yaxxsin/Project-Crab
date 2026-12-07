/* CrabHub — data contoh tren batch (bukan data nyata), dipakai mobile & desktop.
   Indeks array = hari pembesaran. Batch berjalan di hari ke-18 dari 30. */
window.CRAB_TREND = {
  totalDays: 30,
  // Bobot sampel rata-rata (g): naik tidak rata karena kepiting tumbuh saat molting.
  weight: {
    current: [42, 47, 51, 53, 58, 64, 68, 70, 75, 81, 85, 88, 92, 97, 101, 104, 108, 113, 118],
    previous: [40, 43, 46, 49, 52, 54, 58, 62, 64, 67, 71, 74, 76, 80, 84, 88, 92, 97, 102, 107, 112, 116, 122, 127, 131, 137, 142, 147, 152, 158, 164]
  },
  // Survival Rate (%): hanya bisa turun; akhir batch sebelumnya 91,0.
  sr: {
    current: [100, 100, 99.7, 99.7, 99.4, 99.1, 98.8, 98.5, 98.5, 97.9, 97.6, 97.1, 96.8, 96.5, 95.9, 95.6, 95, 94.7, 94.2],
    previous: [100, 99.8, 99.5, 99.2, 98.9, 98.4, 98, 97.6, 97.1, 96.7, 96.2, 95.7, 95.3, 94.8, 94.4, 94, 93.6, 93.2, 92.8, 92.6, 92.5, 92.3, 92.1, 92, 91.8, 91.7, 91.5, 91.4, 91.2, 91.1, 91]
  },
  // FCR kumulatif: baru bermakna setelah beberapa hari pakan, jadi mulai hari ke-3.
  fcr: { startDay: 3, values: [2.9, 3, 2.9, 2.8, 2.8, 2.7, 2.7, 2.6, 2.6, 2.5, 2.5, 2.5, 2.4, 2.4, 2.3, 2.3] }
};
