<?php
/** Shell dashboard owner/manager: sidebar + topbar + #view. Data: $page, $title, $menu (menu induk bila sub-halaman). */
$user = session('user');
$menu ??= $page;
// Sub-halaman per menu induk (PRD §5.3); halaman pertama = halaman menu itu sendiri.
$subpages = [
    'budidaya' => ['budidaya' => 'Batch & apartemen', 'budidaya/rak' => 'Rak & box'],
    'pakan'    => ['pakan' => 'Stok & pembelian', 'pakan/penyesuaian' => 'Penyesuaian stok'],
    'catatan'  => ['catatan' => 'Tinjau & bukti', 'catatan/input-manual' => 'Input manual'],
    'profil'   => ['profil' => 'Tambak & pekerja', 'profil/peran' => 'Peran & akses'],
];
$here = uri_string();
$nav = [
    'beranda'  => ['Beranda', 'i-home'],
    'budidaya' => ['Budidaya', 'i-grid'],
    'pakan'    => ['Pakan', 'i-feed'],
    'analitik' => ['Analitik', 'i-chart'],
    'catatan'  => ['Catatan', 'i-note'],
    'profil'   => ['Profil', 'i-user'],
];
// Sembunyikan menu & tab tanpa hak baca (sama dengan MenuAccessFilter di server).
$can = static fn (string $uri): bool => \App\Libraries\MenuAccess::canPage($user['role'], \App\Libraries\MenuAccess::pageForPath($uri) ?? $uri);
$nav = array_filter($nav, $can, ARRAY_FILTER_USE_KEY);
$subpages = array_map(static fn (array $tabs): array => array_filter($tabs, $can, ARRAY_FILTER_USE_KEY), $subpages);
?>
<!doctype html>
<html lang="id" data-theme="light">
<head>
  <?= view('partials/head', ['title' => $title, 'css' => array_unique(['shell', 'beranda', $page])]) ?>
  <link rel="stylesheet" href="<?= asset('assets/vendor/datatables/datatables.min.css') ?>">
</head>
<body>
  <?= view('partials/icons') ?>
  <a class="skip" href="#view">Lewati ke konten</a>

  <div class="app">
    <aside id="sidebar" aria-label="Navigasi utama">
      <?= view('partials/brand') ?>
      <nav>
        <?php foreach ($nav as $slug => [$label, $icon]): ?>
        <a href="<?= site_url($slug) ?>" data-page="<?= $slug ?>" aria-label="<?= $label ?>"<?= $slug === $menu ? ' aria-current="page"' : '' ?>><svg class="icon"><use href="#<?= $icon ?>"/></svg><span><?= $label ?></span><?php if ($slug === 'catatan'): ?><em class="nav-badge" id="catatanBadge" hidden></em><?php endif ?></a>
        <?php endforeach ?>
      </nav>
      <div class="side-foot">
        <button class="theme-toggle" id="themeToggle" aria-pressed="false" aria-label="Mode gelap"><svg class="icon"><use href="#i-moon"/></svg><span>Mode gelap</span></button>
        <form action="<?= site_url('logout') ?>" method="post">
          <?= csrf_field() ?>
          <button class="theme-toggle" id="logoutBtn" aria-label="Keluar"><svg class="icon"><use href="#i-logout"/></svg><span>Keluar</span></button>
        </form>
        <div class="user-card">
          <span class="avatar"><?= esc($user['initials']) ?></span>
          <div><b><?= esc($user['name']) ?></b><span><?= esc($user['roleLabel']) ?></span></div>
        </div>
      </div>
    </aside>

    <div class="main">
      <header id="topbar">
        <h1 id="pageTitle"><?= esc($title) ?></h1>
        <div class="topbar__tools">
          <label class="search"><svg class="icon"><use href="#i-search"/></svg><input id="searchInput" type="search" placeholder="Cari kode apartemen…" aria-label="Cari kode apartemen"></label>
          <label class="batch-select"><span class="sr">Batch</span><select id="batchSelect"></select></label>
          <button class="icon-btn" id="notifBtn" aria-label="Buka notifikasi"><svg class="icon"><use href="#i-bell"/></svg><span class="badge-dot"></span></button>
        </div>
      </header>
      <?php if (count($subpages[$menu] ?? []) > 1): ?>
      <nav class="tabs subnav" aria-label="Sub-menu <?= esc($nav[$menu][0]) ?>">
        <?php foreach ($subpages[$menu] as $uri => $label): ?><a class="tab" href="<?= site_url($uri) ?>"<?= $uri === $here ? ' aria-current="page"' : '' ?>><?= esc($label) ?></a><?php endforeach ?>
      </nav>
      <?php endif ?>
      <?php if (in_array($page, ['catatan', 'analitik'], true)): /* K-10: halaman ini belum memakai data tambak */ ?>
      <div class="alert alert--amber sample-ribbon" role="note"><b>Data contoh</b><span>Isi halaman ini belum diambil dari data tambak Anda.</span></div>
      <?php endif ?>
      <main id="view" tabindex="-1" data-page="<?= $page ?>"><?= $this->renderSection('content') ?></main>
    </div>
  </div>

  <div class="panel-layer panel-layer--drawer" id="drawer" hidden>
    <div class="panel-backdrop" data-close-panel></div>
    <section class="panel" role="dialog" aria-modal="true" aria-labelledby="drawerTitle">
      <header class="panel__head"><h2 class="panel__title" id="drawerTitle"></h2><button class="icon-btn panel__close" data-close-panel aria-label="Tutup"><svg class="icon"><use href="#i-x"/></svg></button></header>
      <div class="panel__body"></div>
    </section>
  </div>

  <div class="panel-layer panel-layer--modal" id="modal" hidden>
    <div class="panel-backdrop" data-close-panel></div>
    <section class="panel" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
      <header class="panel__head"><h2 class="panel__title" id="modalTitle"></h2><button class="icon-btn panel__close" data-close-panel aria-label="Tutup"><svg class="icon"><use href="#i-x"/></svg></button></header>
      <div class="panel__body"></div>
    </section>
  </div>

  <div id="toast" role="status" aria-live="polite"></div>

  <?php $js = static fn ($v): string => json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); // aman di dalam <script> ?>
  <script>window.CH = { baseUrl: <?= $js(rtrim(base_url(), '/')) ?>, user: <?= $js(['id' => $user['user_id'], 'role' => $user['role'], 'name' => $user['name'], 'rights' => \App\Libraries\MenuAccess::rights($user['role'])]) ?>, pages: {}, ui: {} };</script>
  <script src="<?= asset('assets/vendor/jquery/jquery.min.js') ?>"></script>
  <script src="<?= asset('assets/vendor/datatables/datatables.min.js') ?>"></script>
  <script src="<?= asset('assets/crab/js/core.js') ?>"></script>
  <script src="<?= asset('assets/crab/js/charts.js') ?>"></script>
  <script src="<?= asset('assets/crab/js/trend-data.js') ?>"></script>
  <script src="<?= asset('assets/crab/js/data.js') ?>"></script>
  <?php /* beranda.js memuat drawer apartemen yang dipakai pencarian topbar & Budidaya, jadi dimuat di semua halaman. */ ?>
  <script src="<?= asset('assets/crab/js/beranda.js') ?>"></script>
  <?php if ($page !== 'beranda'): ?><script src="<?= asset("assets/crab/js/{$page}.js") ?>"></script><?php endif ?>
  <?= $this->renderSection('scripts') ?>
</body>
</html>
