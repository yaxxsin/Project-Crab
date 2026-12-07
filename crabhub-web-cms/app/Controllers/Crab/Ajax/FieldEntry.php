<?php

namespace App\Controllers\Crab\Ajax;

use App\Services\Crab\FieldEntryService;
use App\Services\Crab\RuleException;

/** POST /crab/ajax/input-manual/<jenis> (F-23); aturan sama dengan validateManualEntry di input-manual.js. */
class FieldEntry extends Action
{
    private const LABEL = ['tebar' => 'Tebar', 'bobot' => 'Bobot', 'air' => 'Cek air', 'mortalitas' => 'Mortalitas'];

    public function create(string $type)
    {
        return $this->run(function () use ($type): array {
            $svc = new FieldEntryService($this->user());
            $num = static fn (string $label, int $min, int $max): array => ['label' => $label, 'rules' => "required|decimal|greater_than_equal_to[{$min}]|less_than_equal_to[{$max}]"];
            if ($type === 'air') {
                $in = $this->check(['rack' => ['label' => 'Rak', 'rules' => 'required|max_length[10]'], 'temp' => $num('Suhu', 0, 45),
                    'sal' => $num('Salinitas', 0, 60), 'do' => $num('DO', 0, 20), 'ph' => $num('pH', 0, 14)]);

                return $svc->water($in['rack'], (float) $in['temp'], (float) $in['sal'], (float) $in['do'], (float) $in['ph']);
            }

            $date = ['label' => 'Tanggal', 'rules' => 'required|valid_date[Y-m-d]'];
            $in   = $this->check(['apt' => ['label' => 'Kode apartemen', 'rules' => 'required|max_length[30]']] + match ($type) {
                'tebar'      => ['weightG' => $num('Bobot awal', 20, 300), 'costIdr' => ['label' => 'Biaya bibit', 'rules' => 'required|is_natural_no_zero'], 'date' => $date],
                'bobot'      => ['weightG' => $num('Bobot', 1, 2000), 'date' => $date],
                'mortalitas' => ['cause' => ['label' => 'Penyebab', 'rules' => 'required|in_list[' . implode(',', FieldEntryService::CAUSES) . ']'],
                    'note' => ['label' => 'Catatan', 'rules' => 'permit_empty|max_length[200]']],
            });
            if (isset($in['date']) && $in['date'] > date('Y-m-d')) {
                throw new RuleException('VALIDATION', 'Tanggal tidak boleh di masa depan.', 422, ['date' => 'Tanggal tidak boleh di masa depan.']);
            }
            $note = trim((string) ($in['note'] ?? ''));
            if ($type === 'mortalitas' && $in['cause'] === 'Lainnya' && $note === '') {
                throw new RuleException('VALIDATION', 'Catatan wajib bila penyebab Lainnya.', 422, ['note' => 'Catatan wajib bila penyebab Lainnya.']);
            }

            return match ($type) {
                'tebar'      => $svc->stock($in['apt'], (float) $in['weightG'], (float) $in['costIdr'], $in['date']),
                'bobot'      => $svc->weigh($in['apt'], (float) $in['weightG'], $in['date']),
                'mortalitas' => $svc->death($in['apt'], $in['cause'], $note),
            };
        }, static fn (array $d): string => self::LABEL[$type] . (isset($d['apt']) ? ' ' . $d['apt'] : ' Rak ' . $d['rack']) . ' disimpan'
            . (($d['outOfRange'] ?? false) ? ' · di luar ambang, lihat saran di Beranda' : ''));
    }
}
