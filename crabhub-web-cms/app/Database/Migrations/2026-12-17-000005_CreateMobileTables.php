<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// Berkas migrasi tidak di-autoload: saat DB lama hanya menjalankan migrasi ini, kelas fondasi belum termuat.
require_once __DIR__ . '/2026-12-07-000002_CreateFoundationTables.php';

/**
 * Tabel aplikasi lapangan (Fase 2 produk, ERD §4/§5.3–§5.5/§5.7): token perangkat & versi aplikasi, log sinkron,
 * tugas & sub-tugas, foto bukti, ambil pakan & pakan harian, laporan air, panen, notifikasi.
 * Tambahan dari spec 2026-12-17: harga bibit per batch, tenant + jam perangkat di crab_sync_logs.
 */
class CreateMobileTables extends Migration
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

        $sql = [
            // Spec §5.9: harga bibit per ekor diisi owner per batch; tebar dari HP menyalinnya.
            'ALTER TABLE crab_batch_headers_all ADD COLUMN seed_unit_cost numeric(18,2) CHECK (seed_unit_cost >= 0)',

            // Token opak per perangkat, hanya hash SHA-256 yang disimpan (LLD §8, S-01).
            "CREATE TABLE fnd_user_tokens (
                token_id bigserial PRIMARY KEY,
                user_id varchar(30) NOT NULL REFERENCES fnd_user,
                device_id varchar(100) NOT NULL,
                token_hash char(64) NOT NULL UNIQUE,
                expires_at timestamp NOT NULL,
                revoked_at timestamp,
                last_used_at timestamp,
                {$audit})",
            'CREATE INDEX idx_fnd_user_tokens_user ON fnd_user_tokens (user_id) WHERE revoked_at IS NULL',

            "CREATE TABLE fnd_mobile_app_versions (
                app_version_id bigserial PRIMARY KEY,
                platform varchar(20) NOT NULL UNIQUE CHECK (platform IN ('ANDROID', 'IOS')),
                min_build_number integer NOT NULL CHECK (min_build_number >= 0),
                latest_build_number integer NOT NULL CHECK (latest_build_number >= min_build_number),
                latest_version_name varchar(30),
                download_url varchar(500),
                release_notes text,
                enabled_flag boolean NOT NULL DEFAULT true,
                {$audit})",

            "CREATE TABLE fnd_mobile_app_version_check_logs (
                id bigserial PRIMARY KEY,
                user_id varchar(30),
                device_id varchar(100),
                platform varchar(20),
                build_number integer,
                update_required boolean NOT NULL,
                checked_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP)",

            "CREATE TABLE crab_device_registrations (
                id bigserial PRIMARY KEY,
                {$tenant},
                device_id varchar(100) NOT NULL UNIQUE,
                user_id varchar(30) NOT NULL REFERENCES fnd_user,
                platform varchar(20),
                app_version varchar(30),
                build_number integer,
                fcm_token varchar(500),
                last_sync_at timestamp,
                clock_skew_sec integer,
                {$audit},
                {$site})",

            // Satu baris per transaksi offline yang final (RETRY_LATER tidak disimpan, spec §5.2).
            "CREATE TABLE crab_sync_logs (
                sync_log_id bigserial PRIMARY KEY,
                {$tenant},
                client_reference_id varchar(64) NOT NULL UNIQUE,
                device_id varchar(100),
                user_id varchar(30) NOT NULL,
                endpoint varchar(150) NOT NULL,
                schema_version smallint NOT NULL,
                payload jsonb NOT NULL,
                captured_at timestamp NOT NULL,
                device_time timestamp,
                received_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
                sync_status varchar(30) NOT NULL CHECK (sync_status IN ('POSTED', 'DUPLICATE', 'CONFLICT', 'FAILED', 'RETRY_LATER')),
                error_code varchar(50),
                message text,
                target_table varchar(60),
                target_id bigint,
                resolution varchar(30) CHECK (resolution IN ('ACCEPTED', 'MERGED', 'REJECTED')),
                resolved_by varchar(30),
                resolved_at timestamp,
                resolution_note varchar(500),
                {$audit},
                {$site})",
            "CREATE INDEX idx_crab_sync_conflict ON crab_sync_logs (company_id, sync_status) WHERE sync_status = 'CONFLICT' AND resolution IS NULL",
            'CREATE INDEX idx_crab_sync_user ON crab_sync_logs (user_id, captured_at)',

            "CREATE TABLE crab_task_headers (
                task_header_id bigserial PRIMARY KEY,
                {$tenant},
                batch_header_id bigint NOT NULL REFERENCES crab_batch_headers_all,
                template_id bigint NOT NULL REFERENCES crab_task_templates,
                due_date date NOT NULL,
                due_time time,
                assigned_to varchar(30) REFERENCES fnd_user,
                task_status varchar(30) NOT NULL DEFAULT 'PENDING' CHECK (task_status IN ('PENDING', 'IN_PROGRESS', 'DONE', 'MISSED')),
                evidence_pending boolean NOT NULL DEFAULT false,
                completed_at timestamp,
                completed_by varchar(30),
                completion_client_ref varchar(64) UNIQUE,
                sync_flag varchar(10) NOT NULL DEFAULT 'OK' CHECK (sync_flag IN ('OK', 'LATE', 'CONFLICT')),
                {$audit},
                UNIQUE (batch_header_id, template_id, due_date),
                {$site})",
            'CREATE INDEX idx_crab_task_due ON crab_task_headers (company_id, site_id, due_date, task_status)',

            // Sub-tugas dibuat scheduler; client_reference_id terisi saat dicentang dari HP.
            "CREATE TABLE crab_task_lines (
                task_line_id bigserial PRIMARY KEY,
                {$tenant},
                task_header_id bigint NOT NULL REFERENCES crab_task_headers ON DELETE CASCADE,
                rack_id bigint REFERENCES crab_racks,
                step_key varchar(50),
                done_at timestamp,
                done_by varchar(30),
                device_id varchar(100),
                client_reference_id varchar(64) UNIQUE,
                {$audit},
                CHECK (rack_id IS NOT NULL OR step_key IS NOT NULL),
                UNIQUE NULLS NOT DISTINCT (task_header_id, rack_id, step_key),
                {$site})",

            "CREATE TABLE crab_evidences (
                evidence_id bigserial PRIMARY KEY,
                {$tenant},
                source_doc_type varchar(30) NOT NULL CHECK (source_doc_type IN ('TASK', 'MORTALITY', 'WATER_REPORT', 'HARVEST', 'TRANSFER')),
                source_doc_id bigint,
                source_client_ref varchar(64),
                evidence_type varchar(30) NOT NULL DEFAULT 'PHOTO' CHECK (evidence_type = 'PHOTO'),
                original_file_name varchar(255),
                stored_file_name varchar(255),
                local_path varchar(500),
                mime_type varchar(100),
                original_size_bytes bigint CHECK (original_size_bytes >= 0),
                stored_size_bytes bigint CHECK (stored_size_bytes >= 0),
                sha256 char(64) NOT NULL,
                upload_status varchar(30) NOT NULL DEFAULT 'META_ONLY' CHECK (upload_status IN ('META_ONLY', 'RECEIVED')),
                gdrive_status varchar(30) CHECK (gdrive_status IN ('PENDING_GDRIVE', 'RETRY', 'UPLOADED', 'FAILED')),
                gdrive_file_id varchar(255),
                gdrive_url varchar(500),
                gdrive_attempt_count integer NOT NULL DEFAULT 0,
                gdrive_last_attempt_at timestamp,
                gdrive_uploaded_at timestamp,
                gdrive_error text,
                {$offline},
                {$audit},
                {$site})",
            'CREATE INDEX idx_crab_evd_source ON crab_evidences (source_doc_type, source_doc_id)',
            "CREATE INDEX idx_crab_evd_gdrive ON crab_evidences (gdrive_status) WHERE gdrive_status IN ('PENDING_GDRIVE', 'RETRY')",
            'ALTER TABLE crab_cost_details ADD CONSTRAINT fk_crab_cost_receipt FOREIGN KEY (receipt_evidence_id) REFERENCES crab_evidences',

            // Ambil pakan gudang tambak → gudang virtual batch (F-19).
            "CREATE TABLE crab_stock_transfer_headers (
                transfer_header_id bigserial PRIMARY KEY,
                {$tenant},
                transfer_num varchar(50) NOT NULL,
                batch_header_id bigint NOT NULL REFERENCES crab_batch_headers_all,
                source_warehouse_id varchar(30) NOT NULL,
                virtual_warehouse_id varchar(30) NOT NULL,
                transfer_date date NOT NULL,
                document_status varchar(30) NOT NULL DEFAULT 'POSTED' CHECK (document_status IN ('DRAFT', 'POSTED', 'CANCELLED')),
                total_qty numeric(18,6) NOT NULL DEFAULT 0,
                total_cost numeric(18,6) NOT NULL DEFAULT 0,
                {$offline},
                {$audit},
                UNIQUE (company_id, transfer_num),
                {$site},
                FOREIGN KEY (company_id, source_warehouse_id) REFERENCES hr_organization_io,
                FOREIGN KEY (company_id, virtual_warehouse_id) REFERENCES hr_organization_io)",
            "CREATE TABLE crab_stock_transfer_lines (
                transfer_line_id bigserial PRIMARY KEY,
                transfer_header_id bigint NOT NULL REFERENCES crab_stock_transfer_headers,
                line_num integer NOT NULL,
                item_id bigint NOT NULL REFERENCES mtl_items_all,
                uom_code varchar(10) NOT NULL REFERENCES mtl_units_of_measure,
                transfer_qty numeric(18,6) NOT NULL CHECK (transfer_qty > 0),
                source_available_qty numeric(18,6),
                unit_cost numeric(18,6),
                total_cost numeric(18,6),
                {$audit},
                UNIQUE (transfer_header_id, line_num))",

            "CREATE TABLE crab_feeding_headers (
                feeding_header_id bigserial PRIMARY KEY,
                {$tenant},
                feeding_num varchar(50) NOT NULL,
                batch_header_id bigint NOT NULL REFERENCES crab_batch_headers_all,
                feeding_date date NOT NULL,
                document_status varchar(30) NOT NULL DEFAULT 'POSTED' CHECK (document_status IN ('POSTED', 'CANCELLED')),
                {$audit},
                UNIQUE (batch_header_id, feeding_date),
                UNIQUE (company_id, feeding_num),
                {$site})",
            "CREATE TABLE crab_feeding_lines (
                feeding_line_id bigserial PRIMARY KEY,
                {$tenant},
                feeding_header_id bigint NOT NULL REFERENCES crab_feeding_headers,
                rack_id bigint NOT NULL REFERENCES crab_racks,
                item_id bigint NOT NULL REFERENCES mtl_items_all,
                feed_qty numeric(18,6) NOT NULL CHECK (feed_qty > 0),
                unit_cost numeric(18,6),
                total_cost numeric(18,6),
                occupied_count integer NOT NULL DEFAULT 0 CHECK (occupied_count >= 0),
                inventory_transaction_id bigint REFERENCES mtl_inventory_transactions,
                {$offline},
                {$audit},
                UNIQUE (feeding_header_id, rack_id),
                {$site})",

            "CREATE TABLE crab_water_reports (
                water_report_id bigserial PRIMARY KEY,
                {$tenant},
                batch_header_id bigint NOT NULL REFERENCES crab_batch_headers_all,
                rack_id bigint NOT NULL REFERENCES crab_racks,
                issue varchar(255) NOT NULL,
                note text,
                report_status varchar(30) NOT NULL DEFAULT 'OPEN' CHECK (report_status IN ('OPEN', 'ACKNOWLEDGED', 'RESOLVED')),
                acknowledged_by varchar(30),
                acknowledged_at timestamp,
                {$offline},
                {$audit},
                {$site})",

            // Panen dari HP = line per ekor ke header DRAFT per batch per tanggal; owner melengkapi lalu POST (F-25).
            "CREATE TABLE crab_harvest_headers (
                harvest_header_id bigserial PRIMARY KEY,
                {$tenant},
                harvest_num varchar(50) NOT NULL,
                batch_header_id bigint NOT NULL REFERENCES crab_batch_headers_all,
                harvest_date date NOT NULL,
                customer_name varchar(150),
                driver_name varchar(150),
                vehicle_no varchar(30),
                total_qty integer NOT NULL DEFAULT 0 CHECK (total_qty >= 0),
                total_weight_kg numeric(18,3) NOT NULL DEFAULT 0,
                total_amount numeric(18,2) NOT NULL DEFAULT 0,
                document_status varchar(30) NOT NULL DEFAULT 'DRAFT' CHECK (document_status IN ('DRAFT', 'POSTED', 'CANCELLED')),
                posted_by varchar(30),
                posted_date timestamp,
                {$audit},
                UNIQUE (company_id, harvest_num),
                {$site})",
            'CREATE INDEX idx_crab_harvest_batch ON crab_harvest_headers (batch_header_id, harvest_date, document_status)',
            "CREATE TABLE crab_harvest_lines (
                harvest_line_id bigserial PRIMARY KEY,
                {$tenant},
                harvest_header_id bigint NOT NULL REFERENCES crab_harvest_headers,
                line_num integer NOT NULL,
                cycle_id bigint NOT NULL UNIQUE REFERENCES crab_cycles,
                apartment_id bigint NOT NULL REFERENCES crab_apartments,
                weight_g numeric(10,2) NOT NULL CHECK (weight_g > 0 AND weight_g < 5000),
                grade_code varchar(10) NOT NULL CHECK (grade_code IN ('FI', 'BS', 'STI')),
                unit_price_per_kg numeric(18,2) CHECK (unit_price_per_kg >= 0),
                line_amount numeric(18,2),
                cycle_client_ref varchar(64),
                {$offline},
                {$audit},
                UNIQUE (harvest_header_id, line_num),
                {$site})",

            "CREATE TABLE crab_notifications (
                notification_id bigserial PRIMARY KEY,
                {$tenant},
                user_id varchar(30) NOT NULL REFERENCES fnd_user,
                notif_type varchar(30) NOT NULL CHECK (notif_type IN ('TASK_REMINDER', 'WATER_ALERT', 'SR_ALERT', 'SYNC_CONFLICT', 'READY_HARVEST', 'EVIDENCE_PENDING', 'SYSTEM')),
                title varchar(150) NOT NULL,
                message text NOT NULL,
                ref_doc_type varchar(30),
                ref_doc_id bigint,
                is_read boolean NOT NULL DEFAULT false,
                push_status varchar(20) NOT NULL DEFAULT 'PENDING' CHECK (push_status IN ('PENDING', 'SENT', 'FAILED', 'SKIPPED')),
                {$audit},
                {$site})",
            'CREATE INDEX idx_crab_notif_user ON crab_notifications (user_id, is_read)',
            "CREATE INDEX idx_crab_notif_push ON crab_notifications (push_status) WHERE push_status = 'PENDING'",
        ];

        foreach ($sql as $q) {
            $this->db->query($q);
        }
    }

    public function down(): void
    {
        $this->db->query('ALTER TABLE crab_cost_details DROP CONSTRAINT IF EXISTS fk_crab_cost_receipt');
        $this->db->query('DROP TABLE IF EXISTS crab_notifications, crab_harvest_lines, crab_harvest_headers, crab_water_reports,
            crab_feeding_lines, crab_feeding_headers, crab_stock_transfer_lines, crab_stock_transfer_headers, crab_evidences,
            crab_task_lines, crab_task_headers, crab_sync_logs, crab_device_registrations, fnd_mobile_app_version_check_logs,
            fnd_mobile_app_versions, fnd_user_tokens CASCADE');
        $this->db->query('ALTER TABLE crab_batch_headers_all DROP COLUMN IF EXISTS seed_unit_cost');
    }
}
