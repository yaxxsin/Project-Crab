/* CrabHub web — menu Analitik (F-06, F-08). HPP, FCR, SR & laba per box menunggu modul analitik (Fase 3 produk). */
(function () {
  const { data, esc } = CH;

  CH.router.register('analitik', {
    render(root) {
      const batch = data.batches.find((b) => b.id === CH.store.batchId);
      root.innerHTML = `${batch ? `<p class="eyebrow" style="margin-bottom:20px">${esc(batch.id)} · ${esc(batch.name)}</p>` : ''}
        <div class="card empty"><b>Analitik belum tersedia</b><span>HPP, FCR, survival rate, dan laba per box dihitung dari catatan pakan, panen, dan kematian. Angkanya tampil di sini setelah data itu masuk dari aplikasi lapangan.</span></div>`;
    }
  });
})();
