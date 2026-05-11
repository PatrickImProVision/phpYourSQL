<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\PhpyoursqlDemoTable;
use CodeIgniter\Database\Migration;

/**
 * Creates {@see PhpyoursqlDemoTable::TABLE}: BIGSERIAL id + name (TEXT).
 * Uses {@see \Config\Database::$default}. Run from Vendor folder: php spark migrate
 */
class CreatePhpyoursqlDemoTable extends Migration
{
    public function up(): void
    {
        if ($this->db->DBDriver !== 'Postgre') {
            return;
        }

        $physical = ($this->db->DBPrefix ?? '') . PhpyoursqlDemoTable::TABLE;
        $this->db->query(PhpyoursqlDemoTable::createTableDdl($this->db, $physical, true));
    }

    public function down(): void
    {
        if ($this->db->DBDriver !== 'Postgre') {
            return;
        }

        $physical = ($this->db->DBPrefix ?? '') . PhpyoursqlDemoTable::TABLE;
        $t        = $this->db->escapeIdentifiers($physical);
        $this->db->query('DROP TABLE IF EXISTS ' . $t . ' CASCADE');
    }
}
