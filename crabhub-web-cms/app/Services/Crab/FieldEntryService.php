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
            if ($batch === null) {
                $closed = $this->db->query(
                    "SELECT b.batch_num FROM crab_batch_headers_all b JOIN crab_batch_apartments ba USING (batch_header_id)
                     WHERE ba.apartment_id = ? AND b.document_status = 'CLOSED' AND b.close_date >= ?::date ORDER BY b.close_date DESC LIMIT 1",
                    [$a['apartment_id'], substr($capturedAt, 0, 10)],
                )->getRow();
                if ($closed !== null) {
                    throw new RuleException('BATCH_CLOSED', "Batch {$closed->batch_num} sudah ditutup; tebar menunggu ditinjau pemilik.");
                }
            }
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

    /**
     * Bobot sampel; satu per kepiting per hari. Web: $capturedAt = tanggal form. Mobile: waktu HP + $offline
     * (client_reference_id, device_id, sync_flag).
     *
     * @return array{apt: string, id: int}
     */
    public function weigh(string $code, float $weightG, string $capturedAt, array $offline = []): array
    {
        return $this->tx(function () use ($code, $weightG, $capturedAt, $offline): array {
            $c    = $this->liveCycle($code);
            $at   = strlen($capturedAt) === 10 ? $this->at($capturedAt) : $capturedAt;
            $date = substr($at, 0, 10);
            if ($date < substr($c['start_at'], 0, 10)) {
                throw new RuleException('DATE_BEFORE_STOCKING', 'Tanggal sebelum kepiting ditebar.', 422);
            }
            if ($this->db->query('SELECT 1 FROM crab_weight_samples WHERE cycle_id = ? AND captured_at::date = ?', [$c['cycle_id'], $date])->getRow()) {
                throw new RuleException('WEIGHT_EXISTS', "Bobot {$c['apartment_code']} untuk tanggal itu sudah dicatat.");
            }
            $row = ['cycle_id' => $c['cycle_id'], 'batch_header_id' => $c['batch_header_id'], 'weight_g' => $weightG,
                'cycle_client_ref' => $c['client_reference_id'], 'captured_at' => $at] + self::offlineCols($offline);
            $this->db->table('crab_weight_samples')->insert($this->row($row));
            $id = (int) $this->db->insertID();
            $this->audit('crab_weight_samples', $id, 'INSERT', null, $row);

            return ['apt' => $c['apartment_code'], 'id' => $id];
        });
    }

    /**
     * Pindah kepiting antara box produksi dan box karantina batch yang sama (F-21); riwayat siklus tetap, box asal kosong.
     *
     * @return array{from: string, to: string, id: int}
     */
    public function transfer(string $fromCode, string $toCode, ?string $reason, string $capturedAt, array $offline = []): array
    {
        return $this->tx(function () use ($fromCode, $toCode, $reason, $capturedAt, $offline): array {
            $c    = $this->liveCycle($fromCode);
            $from = $this->apartment($fromCode);
            $to   = $this->apartment($toCode);
            if ($from['is_quarantine'] === $to['is_quarantine']) {
                throw new RuleException('QUARANTINE_ONLY', 'Pindah hanya dari box produksi ke box karantina, atau sebaliknya.', 422);
            }
            if ($to['cycle'] !== null) {
                throw new RuleException('APARTMENT_OCCUPIED', "Box {$to['apartment_code']} sudah terisi.");
            }
            if ($this->db->table('crab_batch_apartments')->where(['batch_header_id' => $c['batch_header_id'], 'apartment_id' => $to['apartment_id']])->countAllResults() === 0) {
                throw new RuleException('NOT_IN_BATCH', "Box {$to['apartment_code']} bukan bagian batch kepiting ini.", 422);
            }
            $toQuarantine = $to['is_quarantine'] === 't';
            $row          = [
                'cycle_id' => $c['cycle_id'], 'from_apartment_id' => $from['apartment_id'], 'to_apartment_id' => $to['apartment_id'],
                'reason'   => $reason ?? ($toQuarantine ? 'Pindah ke karantina' : 'Kembali dari karantina'),
                'cycle_client_ref' => $c['client_reference_id'], 'captured_at' => $capturedAt,
            ] + self::offlineCols($offline);
            $this->db->table('crab_apartment_transfers')->insert($this->row($row));
            $id = (int) $this->db->insertID();
            $this->audit('crab_apartment_transfers', $id, 'INSERT', null, $row);
            $this->db->table('crab_cycles')->where('cycle_id', $c['cycle_id'])->update($this->touch(['apartment_id' => $to['apartment_id']]));
            $this->db->table('crab_apartments')->where('apartment_id', $from['apartment_id'])->update($this->touch(['apartment_status' => 'EMPTY']));
            $this->db->table('crab_apartments')->where('apartment_id', $to['apartment_id'])->update($this->touch(['apartment_status' => $toQuarantine ? 'QUARANTINE' : 'OCCUPIED']));

            return ['from' => $from['apartment_code'], 'to' => $to['apartment_code'], 'id' => $id];
        });
    }

    /** @return array{rack: string, outOfRange: bool} */
    /**
     * Cek air mingguan per rak (F-19). Web: waktu sekarang. Mobile: $capturedAt + $offline; minggu ISO dari captured_at.
     * Di luar ambang tambak → is_out_of_range, saran tindakan, notifikasi owner & manajer.
     *
     * @return array{rack: string, outOfRange: bool, id: int}
     */
    public function water(string $rackCode, float $temp, float $sal, float $do, ?float $ph, ?string $capturedAt = null, array $offline = [], ?array $batch = null): array
    {
        return $this->tx(function () use ($rackCode, $temp, $sal, $do, $ph, $capturedAt, $offline, $batch): array {
            $batch ??= $this->activeBatch();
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
            $now  = $capturedAt ?? date('Y-m-d H:i:s');
            $week = date('o-\WW', strtotime($now));
            if ($this->db->table('crab_water_quality_logs')->where(['batch_header_id' => $batch['batch_header_id'], 'rack_id' => $rack['rack_id'], 'iso_week' => $week])->countAllResults() > 0) {
                throw new RuleException('WATER_CHECK_EXISTS', "Cek air Rak {$rack['rack_code']} minggu ini sudah dicatat.");
            }
            $row = [
                'batch_header_id' => $batch['batch_header_id'], 'rack_id' => $rack['rack_id'], 'temperature_c' => $temp, 'salinity_ppt' => $sal,
                'dissolved_oxygen' => $do, 'ph' => $ph, 'is_out_of_range' => $issues !== [], 'iso_week' => $week, 'captured_at' => $now,
                'action_advice'   => $issues === [] ? null : 'Di luar ambang: ' . implode(', ', $issues) . '. Periksa aerasi dan sirkulasi air, lalu cek ulang dalam 2 jam.',
            ] + self::offlineCols($offline);
            $this->db->table('crab_water_quality_logs')->insert($this->row($row));
            $id = (int) $this->db->insertID();
            $this->audit('crab_water_quality_logs', $id, 'INSERT', null, $row);
            if ($issues !== []) {
                (new NotificationService($this->user, $this->db))->notifyManagers('WATER_ALERT', "Air Rak {$rack['rack_code']} di luar ambang", $row['action_advice'], 'WATER_LOG', $id);
            }

            return ['rack' => $rack['rack_code'], 'outOfRange' => $issues !== [], 'id' => $id];
        });
    }

    /** Laporan masalah air dari pekerja → OPEN + notifikasi owner & manajer. @return int water_report_id */
    public function waterReport(array $batch, string $rackCode, string $issue, ?string $note, string $capturedAt, array $offline): int
    {
        return $this->tx(function () use ($batch, $rackCode, $issue, $note, $capturedAt, $offline): int {
            $rack = $this->rack($rackCode);
            $row  = ['batch_header_id' => $batch['batch_header_id'], 'rack_id' => $rack['rack_id'], 'issue' => $issue, 'note' => $note, 'captured_at' => $capturedAt] + self::offlineCols($offline);
            $this->db->table('crab_water_reports')->insert($this->row($row));
            $id = (int) $this->db->insertID();
            $this->audit('crab_water_reports', $id, 'INSERT', null, $row);
            (new NotificationService($this->user, $this->db))->notifyManagers('WATER_ALERT', "Laporan air Rak {$rack['rack_code']}", $note === null ? $issue : "{$issue} · {$note}", 'WATER_REPORT', $id);

            return $id;
        });
    }

    /** Owner/manajer menindaklanjuti laporan air: OPEN → ACKNOWLEDGED → RESOLVED. */
    public function waterReportStatus(int $id, string $status): array
    {
        return $this->tx(function () use ($id, $status): array {
            $r = $this->db->query('SELECT * FROM crab_water_reports WHERE water_report_id = ? AND company_id = ? AND site_id = ? FOR UPDATE', [$id, $this->user['company_id'], $this->user['site_id']])
                ->getRowArray() ?? throw new RuleException('WATER_REPORT_NOT_FOUND', 'Laporan air tidak ditemukan.', 404);
            if ($r['report_status'] === 'RESOLVED') {
                throw new RuleException('WATER_REPORT_CLOSED', 'Laporan ini sudah selesai.');
            }
            $new = ['report_status' => $status] + ($r['acknowledged_by'] === null ? ['acknowledged_by' => $this->user['user_id'], 'acknowledged_at' => date('Y-m-d H:i:s')] : []);
            $this->db->table('crab_water_reports')->where('water_report_id', $id)->update($this->touch($new));
            $this->audit('crab_water_reports', $id, 'UPDATE', ['report_status' => $r['report_status']], $new);

            return ['id' => $id, 'status' => $status];
        });
    }

    /**
     * Kematian; box kembali kosong. Mobile: $capturedAt + $offline (juga disposal_method, estimated_weight_g).
     *
     * @return array{apt: string, id: int}
     */
    public function death(string $code, string $cause, string $note, ?string $capturedAt = null, array $offline = []): array
    {
        return $this->tx(function () use ($code, $cause, $note, $capturedAt, $offline): array {
            $c   = $this->liveCycle($code);
            $now = $capturedAt ?? date('Y-m-d H:i:s');
            $row = [
                'cycle_id' => $c['cycle_id'], 'batch_header_id' => $c['batch_header_id'], 'apartment_id' => $c['apartment_id'],
                'cause'    => $note === '' ? $cause : "{$cause} · {$note}", 'cycle_client_ref' => $c['client_reference_id'], 'captured_at' => $now,
                'disposal_method' => $offline['disposal_method'] ?? null,
                'estimated_weight_g' => $offline['estimated_weight_g'] ?? $this->db->query(
                    'SELECT COALESCE((SELECT weight_g FROM crab_weight_samples WHERE cycle_id = ? ORDER BY captured_at DESC LIMIT 1),
                                     (SELECT initial_weight_g FROM crab_stockings WHERE cycle_id = ?)) AS w',
                    [$c['cycle_id'], $c['cycle_id']],
                )->getRow()->w,
            ] + self::offlineCols($offline);
            $this->db->table('crab_mortalities')->insert($this->row($row));
            $id = (int) $this->db->insertID();
            $this->audit('crab_mortalities', $id, 'INSERT', null, $row);
            $this->db->table('crab_cycles')->where('cycle_id', $c['cycle_id'])->update($this->touch(['cycle_status' => 'DEAD', 'end_at' => $now]));
            $this->db->table('crab_apartments')->where('apartment_id', $c['apartment_id'])->update($this->touch(['apartment_status' => 'EMPTY']));

            return ['apt' => $c['apartment_code'], 'id' => $id];
        });
    }

    /** Kolom offline yang diisi bila ada (entri web: client_reference_id default UUID, device_id null). */
    private static function offlineCols(array $offline): array
    {
        return array_filter(array_intersect_key($offline, array_flip(['client_reference_id', 'device_id', 'sync_flag'])), static fn ($v): bool => $v !== null);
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
