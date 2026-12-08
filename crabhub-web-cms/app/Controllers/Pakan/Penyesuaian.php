<?php

namespace App\Controllers\Pakan;

use App\Controllers\CrabController;
use App\Services\Crab\FeedService;

/**
 * Pakan › Penyesuaian stok: posting stok fisik (validateAdjustment di penyesuaian.js). Selisih dihitung server dari stok
 * saat posting; dokumen POSTED tidak bisa diubah, koreksi = penyesuaian baru.
 *
 *   GET  /pakan/penyesuaian         halaman
 *   GET  /crab/ajax/penyesuaian     data
 *   POST /crab/ajax/penyesuaian     posting penyesuaian
 */
class Penyesuaian extends CrabController
{
    protected string $page  = 'penyesuaian';
    protected string $menu  = 'pakan';
    protected string $title = 'Penyesuaian stok';

    protected array $dataKeys = ['feedStock', 'stockAdjustments'];

    public function adjust()
    {
        return $this->run(function (): array {
            $in = $this->check([
                'itemId'   => ['label' => 'Item pakan', 'rules' => 'required|is_natural_no_zero'],
                'physical' => ['label' => 'Stok fisik', 'rules' => 'required|decimal|greater_than_equal_to[0]|less_than_equal_to[100000]'],
                'reason'   => ['label' => 'Alasan', 'rules' => 'required|in_list[' . implode(',', FeedService::REASONS) . ']'],
                'note'     => self::NOTE,
            ]);
            $note = trim((string) ($in['note'] ?? ''));
            if ($in['reason'] === 'lainnya' && $note === '') {
                self::reject('note', 'Catatan wajib bila alasan Lainnya.');
            }

            return (new FeedService($this->user()))->adjust((int) $in['itemId'], (float) $in['physical'], $in['reason'], $note);
        }, static fn (array $d): string => "Penyesuaian {$d['docNo']} diposting");
    }
}
