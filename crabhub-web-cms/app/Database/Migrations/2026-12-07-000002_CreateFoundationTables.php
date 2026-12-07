<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Tabel fondasi (ERD §4): organisasi/tambak/gudang, akun & peran, penomoran dokumen, audit trail.
 * SQL Postgres langsung: CHECK, JSONB, partial unique index, dan trigger tidak bisa lewat Forge.
 */
class CreateFoundationTables extends Migration
{
    /** Kolom audit standar (ERD §1). */
    public const AUDIT = 'creation_date timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
        created_by varchar(30),
        last_update_date timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
        last_updated_by varchar(30)';

    public function up(): void
    {
        $audit = self::AUDIT;
        $sql   = [
            "CREATE TABLE hr_organizations (
                company_id varchar(10) PRIMARY KEY,
                company_name varchar(150) NOT NULL,
                enabled_flag boolean NOT NULL DEFAULT true,
                {$audit})",

            // Tambak. owner_name & location: kartu Profil tambak di web (tambahan ERD, K-9).
            "CREATE TABLE hr_organization_units (
                company_id varchar(10) NOT NULL REFERENCES hr_organizations,
                site_id varchar(30) NOT NULL,
                site_name varchar(150) NOT NULL,
                owner_name varchar(150),
                location varchar(255),
                timezone varchar(50) NOT NULL DEFAULT 'Asia/Jakarta',
                water_thresholds jsonb NOT NULL DEFAULT '{\"tempMin\": 26, \"tempMax\": 32, \"salMin\": 15, \"salMax\": 30, \"doMin\": 4}',
                quarantine_min_ratio numeric(4,3) NOT NULL DEFAULT 0.100 CHECK (quarantine_min_ratio BETWEEN 0 AND 1),
                enabled_flag boolean NOT NULL DEFAULT true,
                {$audit},
                PRIMARY KEY (company_id, site_id))",

            // Gudang fisik tambak & gudang virtual per batch. warehouse_id unik per perusahaan (kunci mtl_onhand_quantities).
            "CREATE TABLE hr_organization_io (
                company_id varchar(10) NOT NULL,
                site_id varchar(30) NOT NULL,
                warehouse_id varchar(30) NOT NULL,
                warehouse_name varchar(150) NOT NULL,
                is_virtual_warehouse boolean NOT NULL DEFAULT false,
                enabled_flag boolean NOT NULL DEFAULT true,
                {$audit},
                PRIMARY KEY (company_id, warehouse_id),
                FOREIGN KEY (company_id, site_id) REFERENCES hr_organization_units)",

            // email_address untuk login web (K-8); kolom lockout untuk LLD §8 (10 gagal → 15 menit).
            "CREATE TABLE fnd_user (
                user_id varchar(30) PRIMARY KEY,
                user_name varchar(150) NOT NULL,
                email_address varchar(150) UNIQUE CHECK (email_address = lower(email_address)),
                user_password varchar(255) NOT NULL,
                enabled_flag boolean NOT NULL DEFAULT true,
                disabled_at timestamp,
                failed_login_count integer NOT NULL DEFAULT 0,
                locked_until timestamp,
                last_login_at timestamp,
                {$audit})",

            "CREATE TABLE fnd_responsibility (
                responsibility_id varchar(30) PRIMARY KEY,
                responsibility_name varchar(100) NOT NULL,
                description varchar(500),
                enabled_flag boolean NOT NULL DEFAULT true,
                {$audit})",

            "CREATE TABLE fnd_resp_groups (
                id bigserial PRIMARY KEY,
                user_id varchar(30) NOT NULL REFERENCES fnd_user,
                responsibility_id varchar(30) NOT NULL REFERENCES fnd_responsibility,
                start_date date NOT NULL DEFAULT CURRENT_DATE,
                end_date date,
                {$audit})",
            // Satu peran aktif per akun: UI web & mobile memakai satu responsibility.
            'CREATE UNIQUE INDEX ux_fnd_resp_groups_active ON fnd_resp_groups (user_id) WHERE end_date IS NULL',

            // Menu web/mobile. Id UI 'budidaya.batch' = menu_id 'budidaya' + sub_menu_id 'batch'; menu induk sub_menu_id ''.
            "CREATE TABLE fnd_menu (
                app_id varchar(10) NOT NULL,
                menu_id varchar(50) NOT NULL,
                sub_menu_id varchar(50) NOT NULL DEFAULT '',
                menu_label varchar(100) NOT NULL,
                form_type varchar(10) NOT NULL CHECK (form_type IN ('WEB', 'MOB')),
                sort_order integer NOT NULL DEFAULT 0,
                enabled_flag boolean NOT NULL DEFAULT true,
                {$audit},
                PRIMARY KEY (app_id, menu_id, sub_menu_id))",

            "CREATE TABLE fnd_resp_role (
                responsibility_id varchar(30) NOT NULL REFERENCES fnd_responsibility,
                app_id varchar(10) NOT NULL,
                menu_id varchar(50) NOT NULL,
                sub_menu_id varchar(50) NOT NULL DEFAULT '',
                flag_read boolean NOT NULL DEFAULT false,
                flag_insert boolean NOT NULL DEFAULT false,
                flag_edit boolean NOT NULL DEFAULT false,
                flag_delete boolean NOT NULL DEFAULT false,
                {$audit},
                PRIMARY KEY (responsibility_id, app_id, menu_id, sub_menu_id),
                FOREIGN KEY (app_id, menu_id, sub_menu_id) REFERENCES fnd_menu)",

            // Akses user ke perusahaan/tambak (isolasi data, K-12) dan ke gudang.
            "CREATE TABLE fnd_user_org (
                id bigserial PRIMARY KEY,
                user_id varchar(30) NOT NULL REFERENCES fnd_user,
                company_id varchar(10) NOT NULL,
                site_id varchar(30) NOT NULL,
                enabled_flag boolean NOT NULL DEFAULT true,
                {$audit},
                UNIQUE (user_id, company_id, site_id),
                FOREIGN KEY (company_id, site_id) REFERENCES hr_organization_units)",

            "CREATE TABLE fnd_user_io (
                id bigserial PRIMARY KEY,
                user_id varchar(30) NOT NULL REFERENCES fnd_user,
                company_id varchar(10) NOT NULL,
                warehouse_id varchar(30) NOT NULL,
                enabled_flag boolean NOT NULL DEFAULT true,
                {$audit},
                UNIQUE (user_id, company_id, warehouse_id),
                FOREIGN KEY (company_id, warehouse_id) REFERENCES hr_organization_io)",

            // Nomor dokumen <PREFIX>/{YY}{SEQ:6}; baris dikunci FOR UPDATE oleh DocSequenceService.
            "CREATE TABLE fnd_doc_sequences (
                company_id varchar(10) NOT NULL REFERENCES hr_organizations,
                site_id varchar(30) NOT NULL DEFAULT '',
                warehouse_id varchar(30) NOT NULL DEFAULT '',
                doc_seq_code varchar(30) NOT NULL,
                doc_seq_year smallint NOT NULL,
                last_number integer NOT NULL DEFAULT 0 CHECK (last_number >= 0),
                {$audit},
                PRIMARY KEY (company_id, site_id, warehouse_id, doc_seq_code, doc_seq_year))",

            "CREATE TABLE fnd_app_setting (
                setting_key varchar(100) PRIMARY KEY,
                setting_value text,
                {$audit})",

            'CREATE TABLE xxt_audit_trail (
                audit_id bigserial PRIMARY KEY,
                company_id varchar(10),
                site_id varchar(30),
                table_name varchar(60) NOT NULL,
                record_id varchar(100),
                action varchar(30) NOT NULL,
                old_values jsonb,
                new_values jsonb,
                user_id varchar(30),
                ip_address varchar(45),
                created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP)',
            'CREATE INDEX idx_xxt_audit_record ON xxt_audit_trail (table_name, record_id)',

            // Tabel append-only (audit trail, ledger stok): UPDATE/DELETE ditolak di level DB.
            "CREATE FUNCTION xxt_reject_change() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION '% bersifat append-only: % ditolak', TG_TABLE_NAME, TG_OP;
            END $$",
            'CREATE TRIGGER trg_xxt_audit_trail_append_only BEFORE UPDATE OR DELETE ON xxt_audit_trail
                FOR EACH ROW EXECUTE FUNCTION xxt_reject_change()',
        ];

        foreach ($sql as $q) {
            $this->db->query($q);
        }
    }

    public function down(): void
    {
        $this->db->query('DROP TABLE IF EXISTS xxt_audit_trail, fnd_app_setting, fnd_doc_sequences, fnd_user_io, fnd_user_org,
            fnd_resp_role, fnd_menu, fnd_resp_groups, fnd_responsibility, fnd_user,
            hr_organization_io, hr_organization_units, hr_organizations CASCADE');
        $this->db->query('DROP FUNCTION IF EXISTS xxt_reject_change()');
    }
}
