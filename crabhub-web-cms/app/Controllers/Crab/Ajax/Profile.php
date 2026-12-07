<?php

namespace App\Controllers\Crab\Ajax;

use App\Services\Crab\ProfileService;
use App\Services\Crab\RuleException;

/** PATCH /crab/ajax/profil (profil tambak) dan /crab/ajax/profil/ambang (validateThresholds di profil.js). */
class Profile extends Action
{
    public function update()
    {
        return $this->run(function (): array {
            $in   = $this->input();
            $data = array_map(static fn (string $k): string => trim((string) ($in[$k] ?? '')), ['name' => 'name', 'owner' => 'owner', 'location' => 'location']);
            $this->check(['name' => ['label' => 'Nama tambak', 'rules' => 'required|max_length[150]'], 'owner' => ['label' => 'Pemilik', 'rules' => 'required|max_length[150]'],
                'location'       => ['label' => 'Lokasi', 'rules' => 'required|max_length[255]']], $data);

            return (new ProfileService($this->user()))->farm($data['name'], $data['owner'], $data['location']);
        }, 'Profil tambak disimpan');
    }

    public function thresholds()
    {
        return $this->run(function (): array {
            $num = static fn (string $label, int $min, int $max): array => ['label' => $label, 'rules' => "required|decimal|greater_than_equal_to[{$min}]|less_than_equal_to[{$max}]"];
            $in  = $this->check(['tempMin' => $num('Suhu minimum', 0, 45), 'tempMax' => $num('Suhu maksimum', 0, 45), 'salMin' => $num('Salinitas minimum', 0, 60),
                'salMax'                   => $num('Salinitas maksimum', 0, 60), 'doMin' => $num('DO minimum', 0, 20)]);
            $t = array_map('floatval', array_intersect_key($in, array_flip(['tempMin', 'tempMax', 'salMin', 'salMax', 'doMin'])));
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
