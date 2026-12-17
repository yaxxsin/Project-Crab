<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Tabel sesi web untuk Session DatabaseHandler (LLD §2, S-09). Skema Postgres sesuai dokumentasi CI4. */
class CreateCiSessions extends Migration
{
    public function up(): void
    {
        $this->db->query('CREATE TABLE ci_sessions (
            id varchar(128) NOT NULL PRIMARY KEY,
            ip_address inet NOT NULL,
            "timestamp" timestamptz DEFAULT CURRENT_TIMESTAMP NOT NULL,
            data bytea DEFAULT \'\' NOT NULL
        )');
        $this->db->query('CREATE INDEX ci_sessions_timestamp ON ci_sessions ("timestamp")');
    }

    public function down(): void
    {
        $this->forge->dropTable('ci_sessions', true);
    }
}
