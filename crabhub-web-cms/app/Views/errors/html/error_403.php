<?php /* Dipakai MenuAccessFilter (Fase 4) saat peran tidak punya akses menu. */ ?>
<?= view('errors/html/error_page', [
    'code'    => '403',
    'heading' => 'Akses ditolak',
    'text'    => 'Akun Anda tidak punya akses ke menu ini. Hubungi owner tambak bila perlu.',
], ['debug' => false]) ?>
