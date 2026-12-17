<?php

namespace App\Controllers\Catatan;

use App\Controllers\CrabController;
use App\Services\Crab\ConflictService;
use App\Services\Crab\FieldEntryService;
use App\Services\Crab\HarvestService;

/**
 * Catatan › Tinjau & bukti (F-12, F-17, F-25): entri HP yang bentrok, foto bukti, laporan air, panen draft.
 *
 *   GET   /catatan                              halaman
 *   GET   /crab/ajax/catatan                    data
 *   PATCH /crab/ajax/catatan/tinjau/{id}        {action: ACCEPT|MERGE|REJECT, note}
 *   PATCH /crab/ajax/catatan/laporan-air/{id}   {status: ACKNOWLEDGED|RESOLVED}
 *   PATCH /crab/ajax/catatan/panen/{id}         {customer, driver?, vehicle?, prices: {FI, BS, STI}} → POSTED
 */
class Tinjau extends CrabController
{
    protected string $page  = 'catatan';
    protected string $title = 'Catatan';

    protected array $dataKeys = ['batches', 'conflicts', 'evidences', 'waterReports', 'harvestDrafts'];

    public function resolve(int $id)
    {
        return $this->run(function () use ($id): array {
            $in = $this->check([
                'action' => ['label' => 'Keputusan', 'rules' => 'required|in_list[' . implode(',', ConflictService::ACTIONS) . ']'],
                'note'   => ['label' => 'Alasan', 'rules' => 'permit_empty|max_length[500]'],
            ]);

            return (new ConflictService($this->user()))->resolve($id, $in['action'], (string) ($in['note'] ?? ''));
        }, static fn (array $d): string => ['ACCEPTED' => 'Entri diterima', 'MERGED' => 'Pakan digabung', 'REJECTED' => 'Entri ditolak'][$d['resolution']]);
    }

    public function waterReport(int $id)
    {
        return $this->run(function () use ($id): array {
            $in = $this->check(['status' => ['label' => 'Status', 'rules' => 'required|in_list[ACKNOWLEDGED,RESOLVED]']]);

            return (new FieldEntryService($this->user()))->waterReportStatus($id, $in['status']);
        }, static fn (array $d): string => $d['status'] === 'RESOLVED' ? 'Laporan air selesai' : 'Laporan air ditindaklanjuti');
    }

    public function harvest(int $id)
    {
        return $this->run(function () use ($id): array {
            $raw = $this->input();
            $in  = $this->check([
                'customer' => ['label' => 'Pembeli', 'rules' => 'required|max_length[150]'],
                'driver'   => ['label' => 'Sopir', 'rules' => 'permit_empty|max_length[150]'],
                'vehicle'  => ['label' => 'No. kendaraan', 'rules' => 'permit_empty|max_length[30]'],
            ]);
            $prices = [];
            foreach ((array) ($raw['prices'] ?? []) as $grade => $p) {
                if (! in_array($grade, ['FI', 'BS', 'STI'], true) || ! is_numeric($p) || $p < 0 || $p > 100000000) {
                    self::reject('prices', 'Harga per kg harus angka 0–100.000.000 untuk grade FI, BS, STI.');
                }
                $prices[$grade] = (float) $p;
            }
            $blank = static fn (mixed $v): ?string => trim((string) $v) === '' ? null : trim((string) $v);

            return (new HarvestService($this->user()))->post($id, ['customer' => trim($in['customer']), 'driver' => $blank($in['driver'] ?? ''), 'vehicle' => $blank($in['vehicle'] ?? ''), 'prices' => $prices]);
        }, static fn (array $d): string => "Panen {$d['number']} diposting");
    }
}
