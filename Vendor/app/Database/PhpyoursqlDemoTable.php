<?php

declare(strict_types=1);

namespace App\Database;

use CodeIgniter\Database\BaseConnection;

/**
 * DDL for {@see self::TABLE}: BIGSERIAL id (auto-increment) + name (TEXT).
 * Used by migrations, CLI demos, and PHPUnit (Config\Database).
 */
final class PhpyoursqlDemoTable
{
    public const TABLE = 'phpyoursql_demo';

    /**
     * @param bool $ifNotExists When true, use CREATE TABLE IF NOT EXISTS.
     */
    public static function createTableDdl(BaseConnection $db, string $physicalTable, bool $ifNotExists = true): string
    {
        if ($db->DBDriver !== 'Postgre') {
            throw new \RuntimeException('phpyoursql_demo DDL expects PostgreSQL; got: ' . $db->DBDriver);
        }

        $t  = $db->escapeIdentifiers($physicalTable);
        $kw = $ifNotExists ? 'CREATE TABLE IF NOT EXISTS ' : 'CREATE TABLE ';

        return $kw . $t . ' ('
            . 'id BIGSERIAL PRIMARY KEY,'
            . 'name TEXT NOT NULL'
            . ')';
    }
}
