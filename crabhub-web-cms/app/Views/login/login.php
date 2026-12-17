<?php /** @var array $demoAccounts @var string $demoPassword */ $error = session('error'); ?>
<!doctype html>
<html lang="id" data-theme="light">
<head>
  <?= view('app/_partials/head', ['title' => 'Masuk', 'css' => ['login']]) ?>
</head>
<body class="is-login">
  <?= view('app/_partials/icons') ?>
  <div id="login">
    <section class="login-hero" aria-hidden="true">
      <?= view('app/_partials/brand', ['sub' => 'Budidaya kepiting bakau']) ?>
      <div class="login-map"><?php for ($i = 0; $i < 90; $i++): ?><i class="<?= $i % 17 === 5 ? 'e' : ($i % 23 === 7 ? 'r' : ($i === 40 || $i === 67 ? 'a' : '')) ?>"></i><?php endfor ?></div>
      <div>
        <h2>Pantau seluruh apartemen tanpa harus ke tambak.</h2>
        <p>Keterisian, kualitas air, pakan, dan laba per batch dalam satu layar.</p>
      </div>
    </section>
    <main class="login-panel">
      <form class="login-form" id="loginForm" action="<?= site_url('login') ?>" method="post" novalidate>
        <?= csrf_field() ?>
        <div>
          <h1>Masuk</h1>
          <p class="login-form__sub">Gunakan akun tambak Anda.</p>
        </div>
        <p class="login-error" id="loginError" role="alert"<?= $error ? '' : ' hidden' ?>><?= esc($error ?? '') ?></p>
        <div class="field">
          <label for="loginEmail">Email</label>
          <input class="input" id="loginEmail" name="email" type="email" autocomplete="username" inputmode="email" placeholder="nama@tambak.id" value="<?= esc(session('email') ?? '') ?>">
          <span class="field-error" id="eLoginEmail"></span>
        </div>
        <div class="field">
          <label for="loginPassword">Kata sandi</label>
          <div class="login-password">
            <input class="input" id="loginPassword" name="password" type="password" autocomplete="current-password">
            <button type="button" id="loginTogglePassword" aria-pressed="false" aria-label="Tampilkan kata sandi"><svg class="icon"><use href="#i-eye"/></svg></button>
          </div>
          <span class="field-error" id="eLoginPassword"></span>
        </div>
        <button type="button" class="login-forgot" id="loginForgot">Lupa kata sandi?</button>
        <button type="submit" class="btn btn--primary login-submit" id="loginSubmit">Masuk</button>
        <?php if ($demoAccounts): ?>
        <div class="login-demo">
          <span>Development: isi otomatis akun contoh</span>
          <div id="loginDemo" data-password="<?= esc($demoPassword) ?>">
            <?php foreach ($demoAccounts as $a): ?><button type="button" class="chip chip--sm" data-demo="<?= esc($a['email']) ?>"><?= esc($a['roleLabel']) ?></button><?php endforeach ?>
          </div>
        </div>
        <?php endif ?>
      </form>
    </main>
  </div>
  <div id="toast" role="status" aria-live="polite"></div>
  <script src="<?= asset('assets/crab/js/core.js') ?>"></script>
  <script src="<?= asset('assets/crab/js/login.js') ?>"></script>
</body>
</html>
