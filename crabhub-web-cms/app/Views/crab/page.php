<?= $this->extend('layouts/app') ?>
<?php /* Isi diganti modul JS halaman (assets/crab/js/<page>.js) setelah data /crab/ajax/<page> termuat. */ ?>
<?= $this->section('content') ?>
<div class="card empty"><b>Memuat…</b><span>Mengambil data <?= esc($title) ?>.</span></div>
<?= $this->endSection() ?>
