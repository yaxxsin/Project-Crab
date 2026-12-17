<?php

declare(strict_types=1);

namespace App\Services\Crab;

/**
 * Panen (F-22, F-25): HP mengirim per ekor; server mengelompokkan ke header DRAFT per batch per tanggal.
 * Saat line diterima siklus HARVESTED dan box kosong (PRD §10.4); owner melengkapi pembeli & harga lalu POST.
 */
final class HarvestService extends TenantService
{
    /** @param array $cycle siklus hidup (cycle_id, batch_header_id, apartment_id, client_reference_id) */
    public function addLine(array $cycle, float $weightG, string $grade, string $capturedAt, array $offline): int
    {
        return $this->tx(function () use ($cycle, $weightG, $grade, $capturedAt, $offline): int {
            $date   = substr($capturedAt, 0, 10);
            $header = $this->db->query(
                "SELECT harvest_header_id FROM crab_harvest_headers WHERE batch_header_id = ? AND harvest_date = ? AND document_status = 'DRAFT'
                 ORDER BY harvest_header_id LIMIT 1 FOR UPDATE",
                [$cycle['batch_header_id'], $date],
            )->getRow()?->harvest_header_id;
            if ($header === null) {
                $this->db->table('crab_harvest_headers')->insert($this->row([
                    'harvest_num' => (new DocSequenceService($this->db))->next($this->user['company_id'], 'PNN', date: $date),
                    'batch_header_id' => $cycle['batch_header_id'], 'harvest_date' => $date,
                ]));
                $header = $this->db->insertID();
            }
            $row = [
                'harvest_header_id' => $header, 'cycle_id' => $cycle['cycle_id'], 'apartment_id' => $cycle['apartment_id'], 'weight_g' => $weightG,
                'grade_code' => $grade, 'cycle_client_ref' => $cycle['client_reference_id'], 'captured_at' => $capturedAt,
                'line_num' => (int) $this->db->query('SELECT COALESCE(max(line_num), 0) + 1 AS n FROM crab_harvest_lines WHERE harvest_header_id = ?', [$header])->getRow()->n,
            ] + array_intersect_key($offline, array_flip(['client_reference_id', 'device_id', 'sync_flag']));
            $this->db->table('crab_harvest_lines')->insert($this->row($row));
            $lineId = (int) $this->db->insertID();
            $this->audit('crab_harvest_lines', $lineId, 'INSERT', null, $row);
            $this->db->query(
                'UPDATE crab_harvest_headers h SET total_qty = s.n, total_weight_kg = s.kg, last_update_date = CURRENT_TIMESTAMP, last_updated_by = ?
                 FROM (SELECT count(*) AS n, sum(weight_g) / 1000 AS kg FROM crab_harvest_lines WHERE harvest_header_id = ?) s WHERE h.harvest_header_id = ?',
                [$this->user['user_id'], $header, $header],
            );
            $this->db->table('crab_cycles')->where('cycle_id', $cycle['cycle_id'])->update($this->touch(['cycle_status' => 'HARVESTED', 'end_at' => $capturedAt]));
            $this->db->table('crab_apartments')->where('apartment_id', $cycle['apartment_id'])->update($this->touch(['apartment_status' => 'EMPTY']));

            return $lineId;
        });
    }

    /**
     * Owner melengkapi panen DRAFT lalu POST (F-25): pembeli wajib, harga per kg untuk tiap grade yang ada.
     *
     * @param array{customer: string, driver: ?string, vehicle: ?string, prices: array<string, float>} $data
     *
     * @return array{number: string, total: float}
     */
    public function post(int $headerId, array $data): array
    {
        return $this->tx(function () use ($headerId, $data): array {
            $h = $this->db->query(
                'SELECT * FROM crab_harvest_headers WHERE harvest_header_id = ? AND company_id = ? AND site_id = ? FOR UPDATE',
                [$headerId, $this->user['company_id'], $this->user['site_id']],
            )->getRowArray() ?? throw new RuleException('HARVEST_NOT_FOUND', 'Dokumen panen tidak ditemukan.', 404);
            if ($h['document_status'] !== 'DRAFT') {
                throw new RuleException('DOCUMENT_POSTED', "Panen {$h['harvest_num']} sudah diposting.");
            }
            $grades  = array_column($this->db->query('SELECT DISTINCT grade_code FROM crab_harvest_lines WHERE harvest_header_id = ?', [$headerId])->getResultArray(), 'grade_code');
            $missing = array_diff($grades, array_keys($data['prices']));
            if ($missing !== []) {
                throw new RuleException('VALIDATION', 'Harga per kg wajib untuk grade ' . implode(', ', $missing) . '.', 422, ['prices' => 'Harga tiap grade wajib.']);
            }
            foreach ($grades as $g) {
                $this->db->query(
                    'UPDATE crab_harvest_lines SET unit_price_per_kg = ?, line_amount = round(weight_g / 1000 * ?, 2), last_update_date = CURRENT_TIMESTAMP, last_updated_by = ?
                     WHERE harvest_header_id = ? AND grade_code = ?',
                    [$data['prices'][$g], $data['prices'][$g], $this->user['user_id'], $headerId, $g],
                );
            }
            $t   = $this->db->query('SELECT count(*) AS n, sum(weight_g) / 1000 AS kg, sum(line_amount) AS amount FROM crab_harvest_lines WHERE harvest_header_id = ?', [$headerId])->getRow();
            $new = [
                'customer_name' => $data['customer'], 'driver_name' => $data['driver'], 'vehicle_no' => $data['vehicle'],
                'total_qty' => (int) $t->n, 'total_weight_kg' => (float) $t->kg, 'total_amount' => (float) $t->amount,
                'document_status' => 'POSTED', 'posted_by' => $this->user['user_id'], 'posted_date' => date('Y-m-d H:i:s'),
            ];
            $this->db->table('crab_harvest_headers')->where('harvest_header_id', $headerId)->update($this->touch($new));
            $this->audit('crab_harvest_headers', $headerId, 'POST', ['document_status' => 'DRAFT'], $new + ['prices' => $data['prices']]);

            return ['number' => $h['harvest_num'], 'total' => (float) $t->amount];
        });
    }
}
