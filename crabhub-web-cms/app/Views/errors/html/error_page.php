<?php /** Kerangka halaman galat. Data: $code, $heading, $text. */ ?>
<!doctype html>
<html lang="id" data-theme="light">
<head>
  <?= view('app/_partials/head', ['title' => $heading]) ?>
  <style>.error-page{min-height:100dvh;display:grid;place-items:center;padding:32px}.error-page .card{max-width:440px;text-align:center}.error-page .code{font-family:var(--font-mono);color:var(--text-3)}.error-page .btn{margin-top:16px;display:inline-flex;text-decoration:none}</style>
</head>
<body>
  <main class="error-page">
    <div class="card empty">
      <span class="code"><?= esc($code) ?></span>
      <b><?= esc($heading) ?></b>
      <span><?= esc($text) ?></span>
      <a class="btn btn--primary" href="<?= site_url('beranda') ?>">Kembali ke Beranda</a>
    </div>
  </main>
</body>
</html>
