<?php

namespace App\Services\Crab;

/**
 * Entri lapangan dari web (F-23): tebar, bobot sampel, cek air, mortalitas. device_id null = sumber web.
 * Aturan sama dengan alur mobile nanti: box terisi menolak tebar kedua (F-14), satu bobot per kepiting per hari,
 * satu cek air per rak per minggu, air di luar ambang tambak ditandai + saran (F-04).
 */
final class FieldEntryService extends TenantService
{
    public const CAUSES = ['Molting gagal', 'Kualitas air', 'Penyakit', 'Kanibalisme', 'Tidak diketahui', 'Lainnya'];

    /**
     * Tebar ke box kosong produksi (F-14). Web: $capturedAt = tanggal form, $cost dari form. Mobile: $capturedAt = waktu HP,
     * $cost null → harga bibit batch (spec §5.9; belum diisi → 0), $offline = client_reference_id, device_id, sync_flag,
     * seed_grade, seed_source, qr_scanned, batch_header_id (dicocokkan). Batch = batch berjalan yang memuat box.
     *
     * @return array{apt: string, cycle_id: int, stocking_id: int}
     */
    public function stock(string $code, float $weightG, ?float $cost, string $capturedAt, array $offline = []): array
    {
        return $this->tx(function () use ($code, $weightG, $cost, $capturedAt, $offline): array {
            $a = $this->apartment($code);
            if ($a['is_quarantine'] === 't') {
                throw new RuleException('QUARANTINE_BOX', 'Box karantina tidak dipakai untuk tebar.', 422);
            }
            if ($a['cycle'] !== null) {
                throw new RuleException('APARTMENT_OCCUPIED', "Box {$a['apartment_code']} sudah terisi.");
            }
            $batch = $this->db->query(
                "SELECT b.* FROM crab_batch_headers_all b JOIN crab_batch_apartments ba USING (batch_header_id)
                 WHERE ba.apartment_id = ? AND b.company_id = ? AND b.site_id = ? AND b.document_status IN ('ACTIVE', 'HARVESTING')
                 ORDER BY b.start_date DESC LIMIT 1 FOR UPDATE OF b",
                [$a['apartment_id'], $this->user['company_id'], $this->user['site_id']],
            )->getRowArray();
            if ($batch === null || (isset($offline['batch_header_id']) && (int) $offline['batch_header_id'] !== (int) $batch['batch_header_id'])) {
                throw new RuleException('NOT_IN_BATCH', "Box {$a['apartment_code']} bukan bagian batch berjalan.", 422);
            }
            $at = strlen($capturedAt) === 10 ? $this->at($capturedAt) : $capturedAt;
            if (substr($at, 0, 10) < $batch['start_date']) {
                throw new RuleException('DATE_BEFORE_BATCH', 'Tanggal tebar sebelum batch dimulai.', 422);
            }
            $seed = $this->db->query(
                "SELECT item_id FROM mtl_items_all WHERE company_id = ? AND item_category = 'SEED' AND enabled_flag ORDER BY item_id LIMIT 1",
                [$this->user['company_id']],
            )->getRow()->item_id ?? throw new RuleException('NO_SEED_ITEM', 'Item bibit belum ada di master item.');
            $ref = $offline['client_reference_id'] ?? null;

            $this->db->table('crab_cycles')->insert($this->row(array_filter([
                'batch_header_id' => $batch['batch_header_id'], 'apartment_id' => $a['apartment_id'], 'start_at' => $at,
                'duration_days'   => $batch['duration_days'], 'expected_harvest_date' => date('Y-m-d', strtotime(substr($at, 0, 10) . " +{$batch['duration_days']} days")),
                'client_reference_id' => $ref,
            ], static fn ($v): bool => $v !== null)));
            $cycleId = (int) $this->db->insertID();
            $row     = [
                'stocking_num'    => (new DocSequenceService($this->db))->next($this->user['company_id'], 'TBR', date: $at),
                'cycle_id'        => $cycleId, 'apartment_id' => $a['apartment_id'], 'batch_header_id' => $batch['batch_header_id'], 'item_id' => $seed,
                'initial_weight_g' => $weightG, 'seed_unit_cost' => $cost ?? (float) ($batch['seed_unit_cost'] ?? 0), 'posted_by' => $this->user['user_id'], 'captured_at' => $at,
                'client_reference_id' => $ref ?? $this->db->table('crab_cycles')->select('client_reference_id')->where('cycle_id', $cycleId)->get()->getRow()->client_reference_id,
                'seed_grade' => $offline['seed_grade'] ?? null, 'seed_source' => $offline['seed_source'] ?? null, 'qr_scanned' => $offline['qr_scanned'] ?? false,
                'device_id' => $offline['device_id'] ?? null, 'sync_flag' => $offline['sync_flag'] ?? 'OK',
            ];
            $this->db->table('crab_stockings')->insert($this->row($row));
            $stockingId = (int) $this->db->insertID();
            $this->audit('crab_stockings', $stockingId, 'INSERT', null, $row);
            $this->db->table('crab_apartments')->where('apartment_id', $a['apartment_id'])->update($this->touch(['apartment_status' => 'OCCUPIED']));

            return ['apt' => $a['apartment_code'], 'cycle_id' => $cycleId, 'stocking_id' => $stockingId];
        });
    }

    public function weigh(string $code, float $weightG, string $date): array
    {
        return $this->tx(function () use ($code, $weightG, $date): array {
            $c = $this->liveCycle($code);
            if ($date < substr($c['start_at'], 0, 10)) {
                throw new RuleException('DATE_BEFORE_STOCKING', 'Tanggal sebelum kepiting ditebar.', 422);
            }
            $at = $this->at($date);
            if ($this->db->query('SELECT 1 FROM crab_weight_samples WHERE cycle_id = ? AND captured_at::date = ?', [$c['cycle_id'], $date])->getRow()) {
                throw new RuleException('WEIGHT_EXISTS', "Bobot {$c['apartment_code']} untuk tanggal itu sudah dicatat.");
            }
            $row = ['cycle_id' => $c['cycle_id'], 'batch_header_id' => $c['batch_header_id'], 'weight_g' => $weightG,
                'cycle_client_ref' => $c['client_reference_id'], 'captured_at' => $at];
            $this->db->table('crab_weight_samples')->insert($this->row($row));
            $this->audit('crab_weight_samples', $this->db->insertID(), 'INSERT', null, $row);

            return ['apt' => $c['apartment_code']];
        });
    }

    /** @return array{rack: string, outOfRange: bool} */
    public function water(string $rackCode, float $temp, float $sal, float $do, float $ph): array
    {
        return $this->tx(function () use ($rackCode, $temp, $sal, $do, $ph): array {
            $batch = $this->activeBatch();
            $rack  = $this->rack($rackCode);
            $t     = json_decode($this->db->query(
                'SELECT water_thresholds FROM hr_organization_units WHERE company_id = ? AND site_id = ?',
                [$this->user['company_id'], $this->user['site_id']],
            )->getRow()->water_thresholds, true);
            $issues = array_keys(array_filter([
                'suhu'      => $temp < $t['tempMin'] || $temp > $t['tempMax'],
                'salinitas' => $sal < $t['salMin'] || $sal > $t['salMax'],
                'DO'        => $do < $t['doMin'],
            ]));
            $now  = date('Y-m-d H:i:s');
            $week = date('o-\WW');
            if ($this->db->table('crab_water_quality_logs')->where(['batch_header_id' => $batch['batch_header_id'], 'rack_id' => $rack['rack_id'], 'iso_week' => $week])->countAllResults() > 0) {
                throw new RuleException('WATER_CHECK_EXISTS', "Cek air Rak {$rackCode} minggu ini sudah dicatat.");
            }
            $row = [
                'batch_header_id' => $batch['batch_header_id'], 'rack_id' => $rack['rack_id'], 'temperature_c' => $temp, 'salinity_ppt' => $sal,
                'dissolved_oxygen' => $do, 'ph' => $ph, 'is_out_of_range' => $issues !== [], 'iso_week' => $week, 'captured_at' => $now,
                'action_advice'   => $issues === [] ? null : 'Di luar ambang: ' . implode(', ', $issues) . '. Periksa aerasi dan sirkulasi air, lalu cek ulang dalam 2 jam.',
            ];
            $this->db->table('crab_water_quality_logs')->insert($this->row($row));
            $this->audit('crab_water_quality_logs', $this->db->insertID(), 'INSERT', null, $row);

            return ['rack' => $rackCode, 'outOfRange' => $issues !== []];
        });
    }

    public function death(string $code, string $cause, string $note): array
    {
        return $this->tx(function () use ($code, $cause, $note): array {
            $c   = $this->liveCycle($code);
            $now = date('Y-m-d H:i:s');
            $row = [
                'cycle_id' => $c['cycle_id'], 'batch_header_id' => $c['batch_header_id'], 'apartment_id' => $c['apartment_id'],
                'cause'    => $note === '' ? $cause : "{$cause} · {$note}", 'cycle_client_ref' => $c['client_reference_id'], 'captured_at' => $now,
                'estimated_weight_g' => $this->db->query(
                    'SELECT COALESCE((SELECT weight_g FROM crab_weight_samples WHERE cycle_id = ? ORDER BY captured_at DESC LIMIT 1),
                                     (SELECT initial_weight_g FROM crab_stockings WHERE cycle_id = ?)) AS w',
                    [$c['cycle_id'], $c['cycle_id']],
                )->getRow()->w,
            ];
            $this->db->table('crab_mortalities')->insert($this->row($row));
            $this->audit('crab_mortalities', $this->db->insertID(), 'INSERT', null, $row);
            $this->db->table('crab_cycles')->where('cycle_id', $c['cycle_id'])->update($this->touch(['cycle_status' => 'DEAD', 'end_at' => $now]));
            $this->db->table('crab_apartments')->where('apartment_id', $c['apartment_id'])->update($this->touch(['apartment_status' => 'EMPTY']));

            return ['apt' => $c['apartment_code']];
        });
    }

    /** Siklus hidup di box; box kosong → 409. */
    private function liveCycle(string $code): array
    {
        $a = $this->apartment($code);

        return $a['cycle'] === null
            ? throw new RuleException('APARTMENT_EMPTY', "Box {$a['apartment_code']} kosong; belum ada kepiting.")
            : $a['cycle'] + ['apartment_code' => $a['apartment_code']];
    }

    /** Waktu entri: hari ini = sekarang; tanggal lampau = tengah hari (tanggal dipilih di form, jam tidak). */
    private function at(string $date): string
    {
        return $date === date('Y-m-d') ? date('Y-m-d H:i:s') : "{$date} 12:00:00";
    }
}
