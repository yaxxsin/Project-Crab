/* CrabHub web — menu Catatan (F-12, F-17). Entri sinkron, bentrok & foto bukti menunggu aplikasi lapangan (plan mobile). */
(function () {
  const { data, esc } = CH;

  CH.router.register('catatan', {
    render(root) {
      const batch = data.batches.find((b) => b.id === CH.store.batchId);
      const manual = CH.auth.can('catatan.manual') ? ` Entri dari web ada di <a href="${CH.baseUrl}/catatan/input-manual">Input manual</a>.` : '';
      root.innerHTML = `${batch ? `<p class="eyebrow" style="margin-bottom:20px">${esc(batch.id)} · ${esc(batch.name)}</p>` : ''}
        <div class="card empty"><b>Belum ada catatan dari aplikasi lapangan</b><span>Entri yang perlu ditinjau, foto bukti, dan aktivitas pekerja tampil di sini setelah pekerja memakai aplikasi mobile.${manual}</span></div>`;
    }
  });
})();
