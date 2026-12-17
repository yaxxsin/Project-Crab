<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Tabel operasional CrabHub yang dipakai web Fase 1 (ERD §5, K-7): rak & box, batch & siklus, tebar/bobot/mortalitas/
 * karantina, cek air, SOP, biaya. Tabel khusus mobile (tugas, pakan harian, foto, panen, sinkron) menyusul di plan mobile.
 *
 * Entri lapangan punya kolom offline (ERD §1): client_reference_id (default UUID server untuk entri web), device_id
 * (null = entri web, F-23), captured_at, sync_flag.
 */
class CreateCrabTables extends Migration
{
    public function up(): void
    {
        $audit   = CreateFoundationTables::AUDIT;
        $tenant  = 'company_id varchar(10) NOT NULL, site_id varchar(30) NOT NULL';
        $site    = 'FOREIGN KEY (company_id, site_id) REFERENCES hr_organization_units';
        $offline = "client_reference_id varchar(64) NOT NULL UNIQUE DEFAULT gen_random_uuid()::text,
                device_id varchar(100),
                captured_at timestamp NOT NULL,
                sync_flag varchar(10) NOT NULL DEFAULT 'OK' CHECK (sync_flag IN ('OK', 'LATE', 'CONFLICT'))";
        $weight = static fn (string $col, string $null = 'NOT NULL'): string => "{$col} numeric(10,2) {$null} CHECK ({$col} > 0 AND {$col} < 5000)";

        $sql = [
            // capacity & remarks: halaman Rak & box (tambahan ERD, K-9).
            "CREATE TABLE crab_racks (
                rack_id bigserial PRIMARY KEY,
                {$tenant},
                rack_code varchar(20) NOT NULL,
                rack_name varchar(100),
                is_quarantine boolean NOT NULL DEFAULT false,
                sort_order integer NOT NULL DEFAULT 0,
                capacity integer CHECK (capacity > 0),
                remarks varchar(500),
                enabled_flag boolean NOT NULL DEFAULT true,
                {$audit},
                UNIQUE (company_id, site_id, rack_code),
                {$site})",

            // Box fisik dipakai ulang antar batch; kode (isi QR) unik per perusahaan dan tidak dihapus (enabled_flag=false)
            // sehingga tidak pernah dipakai ulang.
            "CREATE TABLE crab_apartments (
                apartment_id bigserial PRIMARY KEY,
                {$tenant},
                rack_id bigint NOT NULL REFERENCES crab_racks,
                apartment_code varchar(30) NOT NULL,
                apartment_number varchar(20),
                apartment_status varchar(30) NOT NULL DEFAULT 'EMPTY' CHECK (apartment_status IN ('EMPTY', 'OCCUPIED', 'QUARANTINE', 'INACTIVE')),
                enabled_flag boolean NOT NULL DEFAULT true,
                {$audit},
                UNIQUE (company_id, apartment_code),
                {$site})",
            'CREATE INDEX idx_crab_apt_rack ON crab_apartments (rack_id, apartment_status)',

            "CREATE TABLE crab_rack_assignments (
                id bigserial PRIMARY KEY,
                {$tenant},
                rack_id bigint NOT NULL REFERENCES crab_racks,
                user_id varchar(30) NOT NULL REFERENCES fnd_user,
                start_date date NOT NULL DEFAULT CURRENT_DATE,
                end_date date,
                {$audit},
                CHECK (end_date IS NULL OR end_date >= start_date),
                {$site})",
            'CREATE UNIQUE INDEX ux_crab_rack_assign_active ON crab_rack_assignments (rack_id, user_id) WHERE end_date IS NULL',

            "CREATE TABLE crab_batch_headers_all (
                batch_header_id bigserial PRIMARY KEY,
                {$tenant},
                batch_num varchar(50) NOT NULL,
                batch_name varchar(150) NOT NULL,
                warehouse_id varchar(30) NOT NULL,
                virtual_warehouse_id varchar(30),
                apartment_target integer NOT NULL DEFAULT 360 CHECK (apartment_target BETWEEN 1 AND 9999),
                apartment_count integer NOT NULL DEFAULT 0 CHECK (apartment_count >= 0),
                duration_days integer NOT NULL DEFAULT 30 CHECK (duration_days BETWEEN 1 AND 120),
                feed_time time,
                water_check_weekday smallint CHECK (water_check_weekday BETWEEN 1 AND 7),
                start_date date,
                close_date date,
                document_status varchar(30) NOT NULL DEFAULT 'DRAFT' CHECK (document_status IN ('DRAFT', 'ACTIVE', 'HARVESTING', 'CLOSED', 'CANCELLED')),
                posted_by varchar(30),
                posted_date timestamp,
                {$audit},
                UNIQUE (company_id, batch_num),
                CHECK (close_date IS NULL OR start_date IS NULL OR close_date >= start_date),
                {$site},
                FOREIGN KEY (company_id, warehouse_id) REFERENCES hr_organization_io,
                FOREIGN KEY (company_id, virtual_warehouse_id) REFERENCES hr_organization_io)",
            'CREATE INDEX idx_crab_batch_status ON crab_batch_headers_all (company_id, site_id, document_status)',

            // Satu box hanya di satu batch ACTIVE/HARVESTING: dicek BatchService saat aktivasi (lintas tabel).
            "CREATE TABLE crab_batch_apartments (
                batch_header_id bigint NOT NULL REFERENCES crab_batch_headers_all,
                apartment_id bigint NOT NULL REFERENCES crab_apartments,
                {$audit},
                PRIMARY KEY (batch_header_id, apartment_id))",
            'CREATE INDEX idx_crab_batch_apt_apt ON crab_batch_apartments (apartment_id)',

            // 1 baris = 1 kepiting dari tebar sampai selesai; client_reference_id = milik tebar.
            "CREATE TABLE crab_cycles (
                cycle_id bigserial PRIMARY KEY,
                {$tenant},
                client_reference_id varchar(64) NOT NULL UNIQUE DEFAULT gen_random_uuid()::text,
                batch_header_id bigint NOT NULL REFERENCES crab_batch_headers_all,
                apartment_id bigint NOT NULL REFERENCES crab_apartments,
                start_at timestamp NOT NULL,
                duration_days integer NOT NULL CHECK (duration_days BETWEEN 1 AND 120),
                expected_harvest_date date NOT NULL,
                cycle_status varchar(30) NOT NULL DEFAULT 'GROWING' CHECK (cycle_status IN ('GROWING', 'READY_HARVEST', 'HARVESTED', 'DEAD', 'CANCELLED')),
                end_at timestamp,
                {$audit},
                CHECK ((cycle_status IN ('GROWING', 'READY_HARVEST')) = (end_at IS NULL)),
                {$site})",
            // 1 kepiting per box (PRD §8).
            "CREATE UNIQUE INDEX ux_crab_cycle_active ON crab_cycles (apartment_id) WHERE cycle_status IN ('GROWING', 'READY_HARVEST')",
            'CREATE INDEX idx_crab_cycle_batch ON crab_cycles (batch_header_id, cycle_status)',
            "CREATE INDEX idx_crab_cycle_harvest ON crab_cycles (expected_harvest_date) WHERE cycle_status = 'GROWING'",

            "CREATE TABLE crab_stockings (
                stocking_id bigserial PRIMARY KEY,
                {$tenant},
                stocking_num varchar(50) NOT NULL,
                cycle_id bigint NOT NULL UNIQUE REFERENCES crab_cycles,
                apartment_id bigint NOT NULL REFERENCES crab_apartments,
                batch_header_id bigint NOT NULL REFERENCES crab_batch_headers_all,
                item_id bigint NOT NULL REFERENCES mtl_items_all,
                {$weight('initial_weight_g')},
                seed_grade varchar(10) CHECK (seed_grade IN ('FI', 'BS', 'STI')),
                seed_source varchar(150),
                seed_unit_cost numeric(18,2) NOT NULL DEFAULT 0 CHECK (seed_unit_cost >= 0),
                qr_scanned boolean NOT NULL DEFAULT false,
                document_status varchar(30) NOT NULL DEFAULT 'POSTED' CHECK (document_status IN ('POSTED', 'CANCELLED')),
                posted_by varchar(30),
                posted_date timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
                {$offline},
                {$audit},
                UNIQUE (company_id, stocking_num),
                {$site})",

            "CREATE TABLE crab_apartment_transfers (
                transfer_id bigserial PRIMARY KEY,
                {$tenant},
                cycle_id bigint NOT NULL REFERENCES crab_cycles,
                from_apartment_id bigint NOT NULL REFERENCES crab_apartments,
                to_apartment_id bigint NOT NULL REFERENCES crab_apartments,
                reason varchar(255),
                cycle_client_ref varchar(64),
                {$offline},
                {$audit},
                CHECK (from_apartment_id <> to_apartment_id),
                {$site})",

            "CREATE TABLE crab_weight_samples (
                weight_sample_id bigserial PRIMARY KEY,
                {$tenant},
                cycle_id bigint NOT NULL REFERENCES crab_cycles,
                batch_header_id bigint NOT NULL REFERENCES crab_batch_headers_all,
                {$weight('weight_g')},
                cycle_client_ref varchar(64),
                {$offline},
                {$audit},
                {$site})",
            // Satu timbang per kepiting per hari (ERD §5.2).
            'CREATE UNIQUE INDEX ux_crab_weight_daily ON crab_weight_samples (cycle_id, (captured_at::date))',

            "CREATE TABLE crab_mortalities (
                mortality_id bigserial PRIMARY KEY,
                {$tenant},
                cycle_id bigint NOT NULL UNIQUE REFERENCES crab_cycles,
                batch_header_id bigint NOT NULL REFERENCES crab_batch_headers_all,
                apartment_id bigint NOT NULL REFERENCES crab_apartments,
                cause varchar(255) NOT NULL,
                disposal_method varchar(100),
                {$weight('estimated_weight_g', 'NULL')},
                cycle_client_ref varchar(64),
                {$offline},
                {$audit},
                {$site})",

            "CREATE TABLE crab_water_quality_logs (
                water_log_id bigserial PRIMARY KEY,
                {$tenant},
                batch_header_id bigint NOT NULL REFERENCES crab_batch_headers_all,
                rack_id bigint NOT NULL REFERENCES crab_racks,
                temperature_c numeric(5,2) NOT NULL CHECK (temperature_c BETWEEN 0 AND 50),
                salinity_ppt numeric(5,2) NOT NULL CHECK (salinity_ppt BETWEEN 0 AND 60),
                dissolved_oxygen numeric(5,2) NOT NULL CHECK (dissolved_oxygen BETWEEN 0 AND 30),
                ph numeric(4,2) CHECK (ph BETWEEN 0 AND 14),
                is_out_of_range boolean NOT NULL DEFAULT false,
                action_advice varchar(500),
                iso_week varchar(8) NOT NULL,
                {$offline},
                {$audit},
                UNIQUE (batch_header_id, rack_id, iso_week),
                {$site})",
            'CREATE INDEX idx_crab_water_batch ON crab_water_quality_logs (batch_header_id, rack_id, captured_at)',

            // SOP: template tugas harian/mingguan per tambak (tugas & sub-tugas dibuat scheduler, plan mobile).
            "CREATE TABLE crab_task_templates (
                template_id bigserial PRIMARY KEY,
                {$tenant},
                template_code varchar(30) NOT NULL,
                title varchar(150) NOT NULL,
                description text,
                category varchar(30) NOT NULL CHECK (category IN ('FILTER', 'CLEANING', 'MORTALITY_CHECK', 'FEED_PREP', 'FEEDING', 'WATER_CHECK', 'CLOSING', 'HARVEST', 'OTHER')),
                frequency varchar(10) NOT NULL CHECK (frequency IN ('DAILY', 'WEEKLY', 'ONCE')),
                due_time time,
                requires_photo boolean NOT NULL DEFAULT false,
                subtask_scope varchar(20) NOT NULL DEFAULT 'NONE' CHECK (subtask_scope IN ('NONE', 'PER_RACK', 'CHECKLIST')),
                checklist_items jsonb,
                enabled_flag boolean NOT NULL DEFAULT true,
                {$audit},
                UNIQUE (company_id, site_id, template_code),
                {$site})",

            // Biaya tambahan; bibit & pakan TIDAK di sini (dari crab_stockings & ledger stok). batch null = biaya umum tambak.
            // receipt_evidence_id: FK ke crab_evidences ditambahkan saat tabel itu dibuat (plan mobile).
            "CREATE TABLE crab_cost_details (
                cost_detail_id bigserial PRIMARY KEY,
                {$tenant},
                batch_header_id bigint REFERENCES crab_batch_headers_all,
                cost_category varchar(30) NOT NULL CHECK (cost_category IN ('OPERATIONAL', 'LABOR', 'UTILITY', 'TRANSPORT', 'OTHER')),
                estimated_amount numeric(18,2) CHECK (estimated_amount >= 0),
                actual_amount numeric(18,2) CHECK (actual_amount >= 0),
                cost_date date NOT NULL,
                remarks varchar(500),
                receipt_evidence_id bigint,
                {$audit},
                {$site})",
            'CREATE INDEX idx_crab_cost_batch ON crab_cost_details (batch_header_id, cost_date)',
        ];

        foreach ($sql as $q) {
            $this->db->query($q);
        }
    }

    public function down(): void
    {
        $this->db->query('DROP TABLE IF EXISTS crab_cost_details, crab_task_templates, crab_water_quality_logs, crab_mortalities,
            crab_weight_samples, crab_apartment_transfers, crab_stockings, crab_cycles, crab_batch_apartments,
            crab_batch_headers_all, crab_rack_assignments, crab_apartments, crab_racks CASCADE');
    }
}
