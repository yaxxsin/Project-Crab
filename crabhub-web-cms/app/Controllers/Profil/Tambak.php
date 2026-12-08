<?php

namespace App\Controllers\Profil;

use App\Controllers\CrabController;
use App\Services\Crab\ProfileService;
use App\Services\Crab\RuleException;

/**
 * Profil › Tambak & pekerja: profil tambak, ambang kualitas air (validateThresholds di profil.js), daftar pekerja.
 * Tambah pekerja, aktif/nonaktif, dan rak pekerja memakai endpoint Peran (hak profil.akun).
 *
 *   GET   /profil                   halaman
 *   GET   /crab/ajax/profil         data
 *   PATCH /crab/ajax/profil         simpan profil tambak
 *   PATCH /crab/ajax/profil/ambang  simpan ambang air
 */
class Tambak extends CrabController
{
    protected string $page  = 'profil';
    protected string $title = 'Profil';

    /** apartments: daftar rak untuk penugasan pekerja. */
    protected array $dataKeys = ['farm', 'thresholds', 'workers', 'apartments'];

    public function update()
    {
        return $this->run(function (): array {
            $in   = $this->input();
            $data = array_map(static fn (string $k): string => trim((string) ($in[$k] ?? '')), ['name' => 'name', 'owner' => 'owner', 'location' => 'location']);
            $this->check([
                'name'     => ['label' => 'Nama tambak', 'rules' => 'required|max_length[150]'],
                'owner'    => ['label' => 'Pemilik', 'rules' => 'required|max_length[150]'],
                'location' => ['label' => 'Lokasi', 'rules' => 'required|max_length[255]'],
            ], $data);

            return (new ProfileService($this->user()))->farm($data['name'], $data['owner'], $data['location']);
        }, 'Profil tambak disimpan');
    }

    public function thresholds()
    {
        return $this->run(function (): array {
            $in = $this->check([
                'tempMin' => self::between('Suhu minimum', 0, 45),
                'tempMax' => self::between('Suhu maksimum', 0, 45),
                'salMin'  => self::between('Salinitas minimum', 0, 60),
                'salMax'  => self::between('Salinitas maksimum', 0, 60),
                'doMin'   => self::between('DO minimum', 0, 20),
            ]);
            $t      = array_map('floatval', array_intersect_key($in, array_flip(['tempMin', 'tempMax', 'salMin', 'salMax', 'doMin'])));
            $errors = array_filter([
                'tempMin' => $t['tempMin'] >= $t['tempMax'] ? 'Minimum harus lebih kecil dari maksimum.' : null,
                'salMin'  => $t['salMin'] >= $t['salMax'] ? 'Minimum harus lebih kecil dari maksimum.' : null,
                'doMin'   => $t['doMin'] <= 0 ? 'Harus lebih besar dari 0.' : null,
            ]);
            if ($errors !== []) {
                throw new RuleException('VALIDATION', reset($errors), 422, $errors);
            }

            return (new ProfileService($this->user()))->thresholds($t);
        }, 'Ambang kualitas air disimpan');
    }
}
