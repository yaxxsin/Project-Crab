<?php /** @var string $title @var string[] $css berkas tambahan di assets/crab/css */ ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= esc($title) ?> — CrabHub</title>
<?= csrf_meta() ?>
<script {csp-script-nonce}>/* tema dipasang sebelum CSS agar tidak berkedip */try{var t=localStorage.getItem('crabhub-owner-theme')||(matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light');document.documentElement.setAttribute('data-theme',t)}catch(e){}</script>
<link rel="stylesheet" href="<?= asset('assets/vendor/fonts/fonts.css') ?>">
<?php foreach (array_merge(['tokens', 'charts', 'base'], $css ?? []) as $f): if (! is_file(FCPATH . "assets/crab/css/{$f}.css")) continue; ?>
<link rel="stylesheet" href="<?= asset("assets/crab/css/{$f}.css") ?>">
<?php endforeach ?>
