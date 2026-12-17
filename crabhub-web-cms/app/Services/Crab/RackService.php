<?php

namespace App\Services\Crab;

/**
 * Budidaya › Rak & box: kode rak unik per tambak (termasuk rak terhapus), kode box AP-0000 tidak pernah dipakai ulang
 * (label QR mungkin sudah tercetak), box karantina ≥ quarantine_min_ratio tambak. Hapus = enabled_flag false.
 */
final class RackService extends TenantService
{
    public const MAX_GENERATE = 200;
    private const CAPACITY    = 90;

    public function add(string $code, bool $quarantine, string $note): array
    {
        return $this->tx(function () use ($code, $quarantine, $note): array {
            $this->lock();
            if ($this->db->query('SELECT 1 FROM crab_racks WHERE company_id = ? AND site_id = ? AND upper(rack_code) = ?', [$this->user['company_id'], $this->user['site_id'], $code])->getRow()) {
                throw new RuleException('RACK_EXISTS', "Kode rak {$code} sudah dipakai.");
            }
            $order = (int) $this->db->query('SELECT coalesce(max(sort_order), 0) AS o FROM crab_racks WHERE company_id = ? AND site_id = ?', [$this->user['company_id'], $this->user['site_id']])->getRow()->o;
            $row   = ['rack_code' => $code, 'rack_name' => $quarantine ? 'Rak Karantina' : "Rak {$code}", 'is_quarantine' => $quarantine,
                'sort_order'      => $order + 10, 'capacity' => self::CAPACITY, 'remarks' => $note === '' ? null : $note];
            $this->db->table('crab_racks')->insert($this->row($row));
            $this->audit('crab_racks', $this->db->insertID(), 'INSERT', null, $row);

            return ['rack' => $code];
        });
    }

    public function note(string $code, string $note): array
    {
        return $this->tx(function () use ($code, $note): array {
            $r = $this->rack($code);
            $this->db->table('crab_racks')->where('rack_id', $r['rack_id'])->update($this->touch(['remarks' => $note === '' ? null : $note]));
            $this->audit('crab_racks', $r['rack_id'], 'UPDATE', ['remarks' => $r['remarks']], ['remarks' => $note]);

            return ['rack' => $r['rack_code']];
        });
    }

    /** Rak beserta box kosongnya; penugasan pekerja di rak ini diakhiri. */
    public function remove(string $code): array
    {
        return $this->tx(function () use ($code): array {
            $this->lock();
            $r     = $this->rack($code);
            $boxes = $this->db->query(
                "SELECT a.apartment_id, EXISTS (SELECT 1 FROM crab_cycles c WHERE c.apartment_id = a.apartment_id AND c.cycle_status IN ('GROWING', 'READY_HARVEST')) AS filled
                 FROM crab_apartments a WHERE a.rack_id = ? AND a.enabled_flag FOR UPDATE",
                [$r['rack_id']],
            )->getResultArray();
            if (in_array('t', array_column($boxes, 'filled'), true)) {
                throw new RuleException('RACK_NOT_EMPTY', 'Masih ada box berisi kepiting di rak ini. Kosongkan atau pindahkan dulu.');
            }
            $n = count($boxes);
            $this->checkQuarantine(-$n, $r['is_quarantine'] === 't' ? -$n : 0);
            if ($n > 0) {
                $this->db->table('crab_apartments')->whereIn('apartment_id', array_column($boxes, 'apartment_id'))->update($this->touch(['enabled_flag' => false, 'apartment_status' => 'INACTIVE']));
            }
            $this->db->table('crab_racks')->where('rack_id', $r['rack_id'])->update($this->touch(['enabled_flag' => false]));
            $this->db->table('crab_rack_assignments')->where('rack_id', $r['rack_id'])->where('end_date', null)->update($this->touch(['end_date' => date('Y-m-d')]));
            $this->recountActiveBatch();
            $this->audit('crab_racks', $r['rack_id'], 'DELETE', ['rack_code' => $r['rack_code'], 'boxes' => $n]);

            return ['rack' => $r['rack_code'], 'boxes' => $n];
        });
    }

    /** $n box kosong baru di rak, melanjutkan nomor tertinggi perusahaan; ikut batch berjalan. */
    public function generate(string $code, int $n): array
    {
        return $this->tx(function () use ($code, $n): array {
            $this->lock();
            $r    = $this->rack($code);
            $room = (int) $r['capacity'] - (int) $this->db->query('SELECT count(*) AS n FROM crab_apartments WHERE rack_id = ? AND enabled_flag', [$r['rack_id']])->getRow()->n;
            if ($r['capacity'] !== null && $n > $room) {
                throw new RuleException('RACK_FULL', "Rak {$r['rack_code']} hanya muat " . max(0, $room) . ' box lagi.');
            }
            $this->checkQuarantine($n, $r['is_quarantine'] === 't' ? $n : 0);
            $last  = (int) $this->db->query("SELECT coalesce(max(substring(apartment_code FROM 4)::int), 0) AS n FROM crab_apartments WHERE company_id = ? AND apartment_code ~ '^AP-[0-9]+$'", [$this->user['company_id']])->getRow()->n;
            $codes = array_map(static fn (int $k): string => sprintf('AP-%04d', $last + $k), range(1, $n));
            $this->db->table('crab_apartments')->insertBatch(array_map(fn (string $c): array => $this->row(['rack_id' => $r['rack_id'], 'apartment_code' => $c, 'apartment_number' => substr($c, 3)]), $codes));
            $this->db->query(
                "INSERT INTO crab_batch_apartments (batch_header_id, apartment_id, created_by, last_updated_by)
                 SELECT b.batch_header_id, a.apartment_id, ?, ? FROM crab_apartments a
                 JOIN crab_batch_headers_all b ON b.company_id = a.company_id AND b.site_id = a.site_id AND b.document_status IN ('ACTIVE', 'HARVESTING')
                 WHERE a.company_id = ? AND a.apartment_code IN ?",
                [$this->user['user_id'], $this->user['user_id'], $this->user['company_id'], $codes],
            );
            $this->recountActiveBatch();
            $this->audit('crab_racks', $r['rack_id'], 'GENERATE_BOXES', null, ['from' => $codes[0], 'to' => end($codes), 'count' => $n]);

            return ['rack' => $r['rack_code'], 'from' => $codes[0], 'to' => end($codes), 'count' => $n];
        });
    }

    /** Hanya box kosong; kodenya tidak dipakai lagi. */
    public function removeBox(string $code): array
    {
        return $this->tx(function () use ($code): array {
            $this->lock();
            $a = $this->apartment($code);
            if ($a['cycle'] !== null) {
                throw new RuleException('APARTMENT_OCCUPIED', "{$a['apartment_code']} masih berisi kepiting. Pindahkan atau catat panen/mati dulu.");
            }
            $this->checkQuarantine(-1, $a['is_quarantine'] === 't' ? -1 : 0);
            $this->db->table('crab_apartments')->where('apartment_id', $a['apartment_id'])->update($this->touch(['enabled_flag' => false, 'apartment_status' => 'INACTIVE']));
            $this->recountActiveBatch();
            $this->audit('crab_apartments', $a['apartment_id'], 'DELETE', ['apartment_code' => $a['apartment_code'], 'rack' => $a['rack_code']]);

            return ['apt' => $a['apartment_code']];
        });
    }

    /** Setelah box bertambah/berkurang $dTotal (di karantina $dQuarantine): batch minimal 1 box, karantina ≥ kebutuhan. */
    private function checkQuarantine(int $dTotal, int $dQuarantine): void
    {
        $c = $this->db->query(
            'SELECT count(*) AS total, count(*) FILTER (WHERE r.is_quarantine) AS q FROM crab_apartments a JOIN crab_racks r ON r.rack_id = a.rack_id
             WHERE a.company_id = ? AND a.site_id = ? AND a.enabled_flag',
            [$this->user['company_id'], $this->user['site_id']],
        )->getRow();
        $total = (int) $c->total + $dTotal;
        $q     = (int) $c->q + $dQuarantine;
        if ($dTotal < 0 && $total < 1) {
            throw new RuleException('MIN_ONE_BOX', 'Batch minimal berisi 1 box.');
        }
        $need = $this->quarantineNeed($total);
        if ($q < $need) {
            throw new RuleException('QUARANTINE_RATIO', "Box karantina jadi {$q} dari {$total} (minimal {$need}). Tambah box di rak karantina dulu.");
        }
    }

    private function recountActiveBatch(): void
    {
        $this->db->query(
            "UPDATE crab_batch_headers_all b SET apartment_count = (SELECT count(*) FROM crab_batch_apartments ba JOIN crab_apartments a ON a.apartment_id = ba.apartment_id
                 WHERE ba.batch_header_id = b.batch_header_id AND a.enabled_flag), last_update_date = CURRENT_TIMESTAMP, last_updated_by = ?
             WHERE company_id = ? AND site_id = ? AND document_status IN ('ACTIVE', 'HARVESTING')",
            [$this->user['user_id'], $this->user['company_id'], $this->user['site_id']],
        );
    }
}
