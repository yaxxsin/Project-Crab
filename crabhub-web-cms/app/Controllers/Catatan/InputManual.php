<?php

namespace App\Controllers\Catatan;

use App\Controllers\CrabController;
use App\Services\Crab\FieldEntryService;

/**
 * Catatan › Input manual: tebar, bobot, cek air, mortalitas dari web (F-23), entri bersumber `web` (device_id null).
 * Aturan sama dengan validateManualEntry di input-manual.js.
 *
 *   GET  /catatan/input-manual                                   halaman
 *   GET  /crab/ajax/input-manual                                 data
 *   POST /crab/ajax/input-manual/{tebar|bobot|air|mortalitas}    simpan entri
 */
class InputManual extends CrabController
{
    private const LABEL = ['tebar' => 'Tebar', 'bobot' => 'Bobot', 'air' => 'Cek air', 'mortalitas' => 'Mortalitas'];

    protected string $page  = 'input-manual';
    protected string $menu  = 'catatan';
    protected string $title = 'Input manual';

    protected array $dataKeys = ['batches', 'apartments', 'manualEntries', 'thresholds'];

    public function create(string $type)
    {
        return $this->run(fn (): array => $type === 'air' ? $this->water() : $this->boxEntry($type),
            static fn (array $d): string => self::LABEL[$type] . (isset($d['apt']) ? ' ' . $d['apt'] : ' Rak ' . $d['rack']) . ' disimpan'
                . (($d['outOfRange'] ?? false) ? ' · di luar ambang, lihat saran di Beranda' : ''));
    }

    /** Cek air per rak. */
    private function water(): array
    {
        $in = $this->check([
            'rack' => ['label' => 'Rak', 'rules' => 'required|max_length[10]'],
            'temp' => self::between('Suhu', 0, 45),
            'sal'  => self::between('Salinitas', 0, 60),
            'do'   => self::between('DO', 0, 20),
            'ph'   => self::between('pH', 0, 14),
        ]);

        return (new FieldEntryService($this->user()))->water($in['rack'], (float) $in['temp'], (float) $in['sal'], (float) $in['do'], (float) $in['ph']);
    }

    /** Tebar, bobot, atau mortalitas pada satu box. */
    private function boxEntry(string $type): array
    {
        $date = ['label' => 'Tanggal', 'rules' => 'required|valid_date[Y-m-d]'];
        $in   = $this->check(['apt' => ['label' => 'Kode apartemen', 'rules' => 'required|max_length[30]']] + match ($type) {
            'tebar'      => ['weightG' => self::between('Bobot awal', 20, 300), 'costIdr' => ['label' => 'Biaya bibit', 'rules' => 'required|is_natural_no_zero'], 'date' => $date],
            'bobot'      => ['weightG' => self::between('Bobot', 1, 2000), 'date' => $date],
            'mortalitas' => ['cause' => ['label' => 'Penyebab', 'rules' => 'required|in_list[' . implode(',', FieldEntryService::CAUSES) . ']'], 'note' => self::NOTE],
        });
        if (isset($in['date']) && $in['date'] > date('Y-m-d')) {
            self::reject('date', 'Tanggal tidak boleh di masa depan.');
        }
        $note = trim((string) ($in['note'] ?? ''));
        if ($type === 'mortalitas' && $in['cause'] === 'Lainnya' && $note === '') {
            self::reject('note', 'Catatan wajib bila penyebab Lainnya.');
        }

        $svc = new FieldEntryService($this->user());

        return match ($type) {
            'tebar'      => $svc->stock($in['apt'], (float) $in['weightG'], (float) $in['costIdr'], $in['date']),
            'bobot'      => $svc->weigh($in['apt'], (float) $in['weightG'], $in['date']),
            'mortalitas' => $svc->death($in['apt'], $in['cause'], $note),
        };
    }
}
