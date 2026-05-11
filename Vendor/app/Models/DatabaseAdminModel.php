<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\ResultInterface;
use InvalidArgumentException;
use RuntimeException;

/**
 * Data access for database administration UI (phpMyAdmin-like features).
 */
class DatabaseAdminModel
{
    public function supportsDatabaseManagement(BaseConnection $db): bool
    {
        return in_array($db->DBDriver, ['MySQLi', 'Postgre', 'SQLSRV'], true);
    }

    /**
     * @return list<string>
     */
    public function listDatabases(BaseConnection $db): array
    {
        $driver = $db->DBDriver;
        $names  = [];

        if ($driver === 'MySQLi') {
            $rows = $db->query('SHOW DATABASES')->getResultArray();
            foreach ($rows as $row) {
                $names[] = (string) array_values($row)[0];
            }
        } elseif ($driver === 'Postgre') {
            $rows = $db->query("SELECT datname FROM pg_database WHERE datistemplate = FALSE ORDER BY datname")->getResultArray();
            foreach ($rows as $row) {
                $names[] = (string) ($row['datname'] ?? '');
            }
        } elseif ($driver === 'SQLSRV') {
            $rows = $db->query('SELECT name FROM sys.databases ORDER BY name')->getResultArray();
            foreach ($rows as $row) {
                $names[] = (string) ($row['name'] ?? '');
            }
        } elseif ($driver === 'SQLite3') {
            $rows = $db->query('PRAGMA database_list')->getResultArray();
            foreach ($rows as $row) {
                $name = (string) ($row['name'] ?? '');
                $file = (string) ($row['file'] ?? '');
                $names[] = $file !== '' ? $file : $name;
            }
        }

        $names = array_values(array_filter($names, static fn ($v): bool => $v !== ''));
        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    /**
     * @return list<string>
     */
    public function listTables(BaseConnection $db): array
    {
        $tables = $db->listTables();
        sort($tables);

        return array_values($tables);
    }

    public function createDatabase(BaseConnection $db, string $name): bool|string
    {
        if (! $this->supportsDatabaseManagement($db)) {
            return 'This driver does not support database-level create/drop in this tool.';
        }

        if (! preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            return 'Database name can only contain letters, numbers, and underscore.';
        }

        $id = $db->escapeIdentifiers($name);

        try {
            $ok = $db->query('CREATE DATABASE ' . $id);
        } catch (\Throwable $e) {
            return $e->getMessage();
        }

        return $ok !== false;
    }

    public function dropDatabase(BaseConnection $db, string $name): bool|string
    {
        if (! $this->supportsDatabaseManagement($db)) {
            return 'This driver does not support database-level create/drop in this tool.';
        }

        if (! preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            return 'Database name can only contain letters, numbers, and underscore.';
        }

        $id = $db->escapeIdentifiers($name);

        try {
            $ok = $db->query('DROP DATABASE ' . $id);
        } catch (\Throwable $e) {
            return $e->getMessage();
        }

        return $ok !== false;
    }

    /**
     * Column metadata for forms and coercion.
     * PostgreSQL: reads information_schema (data_type + udt_name) so USER-DEFINED / arrays map to correct coercion.
     * Other drivers: CodeIgniter native getFieldData().
     *
     * Each object includes: name, type (coercion key), nullable, default, max_length, and for Postgre: ui_input, ui_number_step.
     *
     * @return list<object>
     */
    public function getFieldData(BaseConnection $db, string $table): array
    {
        if ($db->DBDriver === 'Postgre') {
            return $this->getPostgreFieldDataWithTypes($db, $table);
        }

        return $db->getFieldData($table);
    }

    /**
     * Resolve which schema holds this table (search_path / public vs current_schema() only).
     */
    private function resolvePostgreTableSchema(BaseConnection $db, string $table): ?string
    {
        try {
            $sql = 'SELECT table_schema
                      FROM information_schema.tables
                     WHERE LOWER(table_name) = LOWER(?)
                       AND table_type = \'BASE TABLE\'
                       AND table_schema NOT IN (\'information_schema\', \'pg_catalog\')
                       AND table_schema = ANY (current_schemas(true))
                  ORDER BY CASE WHEN table_schema = current_schema() THEN 0 ELSE 1 END,
                           table_schema
                     LIMIT 1';
            $row = $db->query($sql, [$table])->getRowArray();
            if ($row === null || $row === []) {
                return null;
            }
            $row = array_change_key_case($row, CASE_LOWER);
            $sch = (string) ($row['table_schema'] ?? '');

            return $sch !== '' ? $sch : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * PostgreSQL column list with resolved logical types for value coercion and HTML inputs.
     *
     * @return list<object>
     */
    private function getPostgreFieldDataWithTypes(BaseConnection $db, string $table): array
    {
        $schema = $this->resolvePostgreTableSchema($db, $table);
        if ($schema === null) {
            try {
                return $db->getFieldData($table);
            } catch (\Throwable) {
                return [];
            }
        }

        $sql = 'SELECT column_name, data_type, udt_name, is_nullable, column_default,
                       character_maximum_length, numeric_precision, numeric_scale, is_generated
                  FROM information_schema.columns
                 WHERE table_schema = ?
                   AND LOWER(table_name) = LOWER(?)
                 ORDER BY ordinal_position';

        try {
            $rows = $db->query($sql, [$schema, $table])->getResultArray();
        } catch (\Throwable) {
            $sql = 'SELECT column_name, data_type, udt_name, is_nullable, column_default,
                           character_maximum_length, numeric_precision, numeric_scale
                      FROM information_schema.columns
                     WHERE table_schema = ?
                       AND LOWER(table_name) = LOWER(?)
                     ORDER BY ordinal_position';
            try {
                $rows = $db->query($sql, [$schema, $table])->getResultArray();
            } catch (\Throwable) {
                try {
                    return $db->getFieldData($table);
                } catch (\Throwable) {
                    return [];
                }
            }
        }

        $out = [];
        foreach ($rows as $row) {
            $row = array_change_key_case($row, CASE_LOWER);
            if (strtoupper((string) ($row['is_generated'] ?? 'NEVER')) === 'ALWAYS') {
                continue;
            }
            $name = (string) ($row['column_name'] ?? '');
            if ($name === '') {
                continue;
            }
            $dataType = strtolower((string) ($row['data_type'] ?? ''));
            $udt      = strtolower((string) ($row['udt_name'] ?? ''));
            $nullable = strtoupper(trim((string) ($row['is_nullable'] ?? ''))) === 'YES';

            $effective = $this->resolvePostgreCoercionType($dataType, $udt);
            $cml       = $row['character_maximum_length'] ?? null;
            $np        = $row['numeric_precision'] ?? null;
            $maxLen    = 0;
            if (is_numeric($cml) && (int) $cml > 0) {
                $maxLen = (int) $cml;
            } elseif (is_numeric($np) && (int) $np > 0) {
                $maxLen = (int) $np;
            }

            [$uiInput, $uiStep] = $this->resolvePostgreFormHints($effective, $maxLen);

            $o              = new \stdClass();
            $o->name        = $name;
            $o->type        = $effective;
            $o->nullable    = $nullable;
            $o->default     = (string) ($row['column_default'] ?? '');
            $o->max_length  = $maxLen;
            $o->data_type   = $dataType;
            $o->udt_name    = $udt;
            $o->ui_input    = $uiInput;
            $o->ui_number_step = $uiStep;

            $out[] = $o;
        }

        return $out;
    }

    /**
     * Map information_schema.data_type + udt_name to a string understood by coerceFieldValuePostgre().
     */
    private function resolvePostgreCoercionType(string $dataType, string $udt): string
    {
        if ($dataType === 'user-defined') {
            return $this->mapPostgresUdtToCoercionType($udt);
        }
        if ($dataType === 'array') {
            return 'array';
        }

        return $dataType;
    }

    private function mapPostgresUdtToCoercionType(string $udt): string
    {
        return match ($udt) {
            'int2' => 'smallint',
            'int4' => 'integer',
            'int8' => 'bigint',
            'float4' => 'real',
            'float8' => 'double precision',
            'bool' => 'boolean',
            'timestamptz' => 'timestamp with time zone',
            'timestamp' => 'timestamp without time zone',
            'timetz' => 'time with time zone',
            'time' => 'time without time zone',
            'date' => 'date',
            'varchar' => 'character varying',
            'bpchar' => 'character',
            'text' => 'text',
            'name' => 'name',
            'citext' => 'citext',
            'json', 'jsonb' => $udt,
            'uuid' => 'uuid',
            'numeric' => 'numeric',
            'interval' => 'interval',
            'bytea' => 'bytea',
            'xml' => 'xml',
            'oid' => 'oid',
            default => 'text',
        };
    }

    /**
     * @return array{0: string, 1: string} ui_input, ui_number_step ('1'|'any'|'')
     */
    private function resolvePostgreFormHints(string $effectiveType, int $maxLen): array
    {
        $t = strtolower($effectiveType);
        if ($this->isPostgreIntegerDataType($t) || in_array($t, ['serial', 'bigserial', 'smallserial'], true)) {
            return ['number', '1'];
        }
        if (in_array($t, ['real', 'double precision', 'float4', 'float8'], true)) {
            return ['number', 'any'];
        }
        if (preg_match('/^(numeric|decimal)(?:\(\s*\d+(?:\s*,\s*\d+)?\s*\))?$/', $t) === 1) {
            return ['number', 'any'];
        }
        if (in_array($t, ['boolean', 'bool'], true)) {
            return ['bool_select', ''];
        }
        if (in_array($t, ['json', 'jsonb', 'xml', 'array', 'interval', 'bytea'], true)) {
            return ['textarea', ''];
        }
        if ($maxLen > 2000) {
            return ['textarea', ''];
        }

        return ['text', ''];
    }

    public function countRows(BaseConnection $db, string $table): int
    {
        $escaped = $db->escapeIdentifiers($table);
        $row     = $db->query("SELECT COUNT(*) AS c FROM {$escaped}")->getRowArray();
        if ($row === null || $row === []) {
            return 0;
        }
        if (isset($row['c'])) {
            return (int) $row['c'];
        }
        if (isset($row['C'])) {
            return (int) $row['C'];
        }

        $v = reset($row);

        return is_numeric($v) ? (int) $v : 0;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function browseRows(BaseConnection $db, string $table, int $limit, int $offset): array
    {
        $limit  = max(1, min(500, $limit));
        $offset = max(0, $offset);

        return $db->table($table)->limit($limit, $offset)->get()->getResultArray();
    }

    /**
     * CSV export (single fetch; capped for safety).
     *
     * @return list<array<string, mixed>>
     */
    public function exportRows(BaseConnection $db, string $table, int $maxRows = 10000): array
    {
        $maxRows = max(1, min(50000, $maxRows));

        return $db->table($table)->limit($maxRows)->get()->getResultArray();
    }

    /**
     * SQL dump for one table (phpMyAdmin-style options; driver-specific DDL where possible).
     *
     * Options (all optional, booleans default false unless noted):
     * - include_structure (bool, default true)
     * - include_data (bool, default true)
     * - drop_table (bool)
     * - if_not_exists (bool)
     * - column_names_in_inserts (bool, default true) — list columns on each INSERT / batch
     * - extended_insert (bool, default true) — batch multiple rows per INSERT
     * - extended_batch_size (int, default 400, clamped 1–2000)
     * - before_data: 'none'|'truncate'|'delete'
     * - transaction_wrap (bool)
     * - header_comments (bool, default true)
     * - disable_foreign_keys (bool) — MySQL SET FOREIGN_KEY_CHECKS
     * - lock_tables (bool) — MySQL LOCK TABLES … WRITE
     * - insert_ignore (bool) — MySQL INSERT IGNORE
     * - replace_into (bool) — MySQL REPLACE INTO (overrides insert_ignore)
     * - max_rows (int, default 10000, clamped 1–50000)
     *
     * @param array<string, mixed> $opts
     */
    public function exportTableSql(BaseConnection $db, string $table, array $opts): string
    {
        $includeStructure = array_key_exists('include_structure', $opts) ? (bool) $opts['include_structure'] : true;
        $includeData      = array_key_exists('include_data', $opts) ? (bool) $opts['include_data'] : true;
        $dropTable        = ! empty($opts['drop_table']);
        $ifNotExists      = ! empty($opts['if_not_exists']);
        $colNamesIns      = array_key_exists('column_names_in_inserts', $opts) ? (bool) $opts['column_names_in_inserts'] : true;
        $extendedInsert   = array_key_exists('extended_insert', $opts) ? (bool) $opts['extended_insert'] : true;
        $batchSize        = max(1, min(2000, (int) ($opts['extended_batch_size'] ?? 400)));
        $beforeData       = strtolower((string) ($opts['before_data'] ?? 'none'));
        if (! in_array($beforeData, ['none', 'truncate', 'delete'], true)) {
            $beforeData = 'none';
        }
        $transactionWrap = ! empty($opts['transaction_wrap']);
        $headerComments    = array_key_exists('header_comments', $opts) ? (bool) $opts['header_comments'] : true;
        $disableFk         = ! empty($opts['disable_foreign_keys']);
        $lockTables        = ! empty($opts['lock_tables']);
        $insertIgnore      = ! empty($opts['insert_ignore']);
        $replaceInto       = ! empty($opts['replace_into']);
        $maxRows           = max(1, min(50000, (int) ($opts['max_rows'] ?? 10000)));

        $tid = $db->escapeIdentifiers($table);
        $out = '';

        if ($headerComments) {
            $out .= '-- phpYourSQL export' . "\n";
            $out .= '-- Host: ' . ($db->hostname ?? '') . '  Driver: ' . $db->DBDriver . "\n";
            $out .= '-- Date: ' . gmdate('Y-m-d H:i:s') . ' UTC' . "\n";
            $out .= '-- Table: ' . $table . "\n\n";
        }

        if ($transactionWrap) {
            if ($db->DBDriver === 'Postgre') {
                $out .= "BEGIN;\n\n";
            } elseif ($db->DBDriver === 'MySQLi') {
                $out .= "SET autocommit=0;\nSTART TRANSACTION;\n\n";
            } elseif ($db->DBDriver === 'SQLite3') {
                $out .= "BEGIN TRANSACTION;\n\n";
            } else {
                $out .= "BEGIN TRANSACTION;\n\n";
            }
        }

        if ($disableFk && $db->DBDriver === 'MySQLi') {
            $out .= "SET FOREIGN_KEY_CHECKS=0;\n\n";
        }

        if ($lockTables && $db->DBDriver === 'MySQLi') {
            $out .= 'LOCK TABLES ' . $tid . ' WRITE;' . "\n\n";
        }

        if ($includeStructure) {
            if ($dropTable) {
                $out .= 'DROP TABLE IF EXISTS ' . $tid . ";\n";
            }
            $ddl = $this->getCreateTableSqlForExport($db, $table);
            if ($ddl !== null && $ddl !== '') {
                if ($ifNotExists) {
                    $ddl = $this->injectCreateTableIfNotExists($ddl, $db->DBDriver);
                }
                $out .= $ddl;
                if (! str_ends_with(rtrim($ddl), ';')) {
                    $out .= ';';
                }
                $out .= "\n\n";
            } else {
                $out .= '-- Could not read native CREATE TABLE for this driver/table; structure section skipped.' . "\n\n";
            }
        }

        if ($includeData) {
            $rows = $this->exportRows($db, $table, $maxRows);
            if ($rows === [] && $beforeData !== 'none') {
                $out .= '-- No rows to export; skipping data / before-data statements.' . "\n";
            } else {
                if ($beforeData === 'truncate') {
                    if ($db->DBDriver === 'Postgre') {
                        $out .= 'TRUNCATE TABLE ' . $tid . " RESTART IDENTITY;\n\n";
                    } elseif ($db->DBDriver === 'SQLite3') {
                        $out .= 'DELETE FROM ' . $tid . ";\n\n";
                    } else {
                        $out .= 'TRUNCATE TABLE ' . $tid . ";\n\n";
                    }
                } elseif ($beforeData === 'delete') {
                    $out .= 'DELETE FROM ' . $tid . ";\n\n";
                }

                if ($rows !== []) {
                    $cols = array_keys($rows[0]);
                    $colList = '';
                    foreach ($cols as $c) {
                        $colList .= ($colList === '' ? '' : ', ') . $db->escapeIdentifiers($c);
                    }
                    $verb = 'INSERT INTO';
                    if ($db->DBDriver === 'MySQLi' && $replaceInto) {
                        $verb = 'REPLACE INTO';
                    } elseif ($db->DBDriver === 'MySQLi' && $insertIgnore) {
                        $verb = 'INSERT IGNORE INTO';
                    }
                    $target = $verb . ' ' . $tid;
                    if ($colNamesIns) {
                        $target .= ' (' . $colList . ')';
                    }

                    if ($extendedInsert) {
                        $chunks = array_chunk($rows, $batchSize);
                        foreach ($chunks as $chunk) {
                            $valuesSql = [];
                            foreach ($chunk as $row) {
                                $cells = [];
                                foreach ($cols as $c) {
                                    $cells[] = $this->sqlExportLiteral($db, $row[$c] ?? null);
                                }
                                $valuesSql[] = '(' . implode(', ', $cells) . ')';
                            }
                            $out .= $target . ' VALUES ' . implode(",\n", $valuesSql) . ";\n";
                        }
                    } else {
                        foreach ($rows as $row) {
                            $cells = [];
                            foreach ($cols as $c) {
                                $cells[] = $this->sqlExportLiteral($db, $row[$c] ?? null);
                            }
                            $out .= $target . ' VALUES (' . implode(', ', $cells) . ");\n";
                        }
                    }
                    $out .= "\n";
                }
            }
        }

        if ($lockTables && $db->DBDriver === 'MySQLi') {
            $out .= "\n" . 'UNLOCK TABLES;' . "\n";
        }

        if ($disableFk && $db->DBDriver === 'MySQLi') {
            $out .= "\n" . 'SET FOREIGN_KEY_CHECKS=1;' . "\n";
        }

        if ($transactionWrap) {
            if ($db->DBDriver === 'Postgre' || $db->DBDriver === 'SQLite3') {
                $out .= "\nCOMMIT;\n";
            } elseif ($db->DBDriver === 'MySQLi') {
                $out .= "\nCOMMIT;\nSET autocommit=1;\n";
            } else {
                $out .= "\nCOMMIT;\n";
            }
        }

        return $out;
    }

    public function sqlExportLiteral(BaseConnection $db, mixed $v): string
    {
        if ($v === null) {
            return 'NULL';
        }
        if (is_bool($v)) {
            if ($db->DBDriver === 'Postgre') {
                return $v ? 'TRUE' : 'FALSE';
            }

            return $v ? '1' : '0';
        }
        if (is_int($v)) {
            return (string) $v;
        }
        if (is_float($v)) {
            if (! is_finite($v)) {
                return 'NULL';
            }
            // avoid locale commas
            return rtrim(rtrim(sprintf('%.15F', $v), '0'), '.') ?: '0';
        }
        if ($v instanceof \DateTimeInterface) {
            if ($db->DBDriver === 'Postgre') {
                return "'" . $v->format('Y-m-d H:i:s.u') . "'::timestamp";
            }

            return "'" . $db->escape($v->format('Y-m-d H:i:s')) . "'";
        }
        if (is_resource($v)) {
            $bin = stream_get_contents($v) ?: '';

            return $this->binarySqlLiteral($db, $bin);
        }
        if (! is_scalar($v)) {
            try {
                $json = json_encode($v, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            } catch (\Throwable) {
                $json = '{}';
            }

            return "'" . $db->escape($json) . "'";
        }
        $s = (string) $v;

        return "'" . $db->escape($s) . "'";
    }

    private function binarySqlLiteral(BaseConnection $db, string $bin): string
    {
        if ($bin === '') {
            return "''";
        }
        if ($db->DBDriver === 'Postgre') {
            return "E'\\\\x" . bin2hex($bin) . "'::bytea";
        }
        if ($db->DBDriver === 'MySQLi') {
            return "0x" . bin2hex($bin);
        }

        return "'" . $db->escape($bin) . "'";
    }

    private function injectCreateTableIfNotExists(string $ddl, string $driver): string
    {
        $ddl = trim($ddl);
        if ($driver === 'MySQLi' || $driver === 'SQLite3') {
            if (preg_match('/^CREATE\s+TABLE\s+(?!IF\s+NOT\s+EXISTS)/i', $ddl)) {
                return preg_replace('/^CREATE\s+TABLE\s+/i', 'CREATE TABLE IF NOT EXISTS ', $ddl, 1) ?? $ddl;
            }

            return $ddl;
        }
        if ($driver === 'Postgre') {
            if (preg_match('/^CREATE\s+TABLE\s+(?!IF\s+NOT\s+EXISTS)/i', $ddl)) {
                return preg_replace('/^CREATE\s+TABLE\s+/i', 'CREATE TABLE IF NOT EXISTS ', $ddl, 1) ?? $ddl;
            }

            return $ddl;
        }

        return $ddl;
    }

    public function getCreateTableSqlForExport(BaseConnection $db, string $table): ?string
    {
        $id = $db->escapeIdentifiers($table);
        try {
            if ($db->DBDriver === 'MySQLi') {
                $row = $db->query('SHOW CREATE TABLE ' . $id)->getRowArray();
                if ($row === null || $row === []) {
                    return null;
                }
                foreach ($row as $k => $val) {
                    if (is_string($val) && (stripos((string) $k, 'Create Table') !== false)) {
                        return trim($val);
                    }
                }

                return null;
            }
            if ($db->DBDriver === 'SQLite3') {
                $row = $db->query('SELECT sql FROM sqlite_master WHERE type = ? AND name = ?', ['table', $table])->getRowArray();
                $sql = $row !== null ? trim((string) ($row['sql'] ?? '')) : '';

                return $sql !== '' ? $sql : null;
            }
            if ($db->DBDriver === 'Postgre') {
                $approx = $this->buildPostgresCreateTableFromInformationSchema($db, $table);

                return $approx !== '' ? $approx : null;
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    /**
     * Best-effort CREATE TABLE for PostgreSQL (not identical to pg_dump).
     */
    private function buildPostgresCreateTableFromInformationSchema(BaseConnection $db, string $table): string
    {
        $schema = $this->resolvePostgreTableSchema($db, $table);
        if ($schema === null) {
            return '';
        }
        $sql = 'SELECT column_name, data_type, udt_name, character_maximum_length, numeric_precision, numeric_scale,
                       is_nullable, column_default, is_generated, is_identity, identity_generation
                  FROM information_schema.columns
                 WHERE table_schema = ? AND LOWER(table_name) = LOWER(?)
                 ORDER BY ordinal_position';
        try {
            $rows = $db->query($sql, [$schema, $table])->getResultArray();
        } catch (\Throwable) {
            $sql = 'SELECT column_name, data_type, udt_name, character_maximum_length, numeric_precision, numeric_scale,
                           is_nullable, column_default, is_generated
                      FROM information_schema.columns
                     WHERE table_schema = ? AND LOWER(table_name) = LOWER(?)
                     ORDER BY ordinal_position';
            try {
                $rows = $db->query($sql, [$schema, $table])->getResultArray();
            } catch (\Throwable) {
                return '';
            }
        }
        if ($rows === []) {
            return '';
        }
        $lines = [];
        foreach ($rows as $r) {
            $r    = array_change_key_case($r, CASE_LOWER);
            $name = (string) ($r['column_name'] ?? '');
            if ($name === '') {
                continue;
            }
            $nId  = $db->escapeIdentifiers($name);
            $type = $this->postgresExportColumnType(
                (string) ($r['data_type'] ?? ''),
                (string) ($r['udt_name'] ?? ''),
                isset($r['character_maximum_length']) ? (int) $r['character_maximum_length'] : null,
                isset($r['numeric_precision']) ? (int) $r['numeric_precision'] : null,
                isset($r['numeric_scale']) ? (int) $r['numeric_scale'] : null,
            );
            $nullSql = (($r['is_nullable'] ?? '') === 'YES') ? '' : ' NOT NULL';
            $def      = '';
            if (($r['is_identity'] ?? '') === 'YES') {
                $idGen = strtoupper((string) ($r['identity_generation'] ?? 'BY DEFAULT'));
                if ($idGen !== 'ALWAYS' && $idGen !== 'BY DEFAULT') {
                    $idGen = 'BY DEFAULT';
                }
                $lines[] = '    ' . $nId . ' ' . $type . ' GENERATED ' . $idGen . ' AS IDENTITY' . $nullSql;
                continue;
            }
            $rawDef = (string) ($r['column_default'] ?? '');
            if ($rawDef !== '' && $rawDef !== 'NULL') {
                $def = ' DEFAULT ' . $rawDef;
            }
            $lines[] = '    ' . $nId . ' ' . $type . $nullSql . $def;
        }
        $tId = $db->escapeIdentifiers($table);

        return 'CREATE TABLE ' . $tId . " (\n" . implode(",\n", $lines) . "\n)";
    }

    private function postgresExportColumnType(
        string $dataType,
        string $udt,
        ?int $charMax,
        ?int $prec,
        ?int $scale,
    ): string {
        $dt = strtolower($dataType);
        $u  = strtolower($udt);
        if ($u === 'varchar' || $dt === 'character varying') {
            return $charMax !== null && $charMax > 0 ? 'VARCHAR(' . $charMax . ')' : 'TEXT';
        }
        if ($u === 'bpchar' || $dt === 'character') {
            return $charMax !== null && $charMax > 0 ? 'CHAR(' . $charMax . ')' : 'CHAR(1)';
        }
        if ($u === 'text' || $dt === 'text') {
            return 'TEXT';
        }
        if ($u === 'int4' || $dt === 'integer') {
            return 'INTEGER';
        }
        if ($u === 'int8' || $dt === 'bigint') {
            return 'BIGINT';
        }
        if ($u === 'int2' || $dt === 'smallint') {
            return 'SMALLINT';
        }
        if ($u === 'bool' || $dt === 'boolean') {
            return 'BOOLEAN';
        }
        if ($u === 'timestamp' || $dt === 'timestamp without time zone') {
            return 'TIMESTAMP';
        }
        if ($u === 'timestamptz' || $dt === 'timestamp with time zone') {
            return 'TIMESTAMPTZ';
        }
        if ($u === 'date') {
            return 'DATE';
        }
        if ($u === 'time') {
            return 'TIME';
        }
        if ($u === 'numeric' || $dt === 'numeric') {
            if ($prec !== null && $prec > 0 && $scale !== null) {
                return 'NUMERIC(' . $prec . ',' . $scale . ')';
            }

            return 'NUMERIC';
        }
        if ($u === 'float8' || $dt === 'double precision') {
            return 'DOUBLE PRECISION';
        }
        if ($u === 'float4' || $dt === 'real') {
            return 'REAL';
        }
        if ($u === 'jsonb') {
            return 'JSONB';
        }
        if ($u === 'json') {
            return 'JSON';
        }
        if ($u === 'uuid') {
            return 'UUID';
        }
        if ($u === 'bytea') {
            return 'BYTEA';
        }

        return strtoupper($udt !== '' ? $udt : $dataType);
    }

    /**
     * AND-combined search filters (phpMyAdmin-style “search” tab).
     *
     * @param list<array{col: string, op: string, val: string}> $conditions
     */
    private function applySearchConditions(BaseConnection $db, BaseBuilder $qb, array $conditions): void
    {
        foreach ($conditions as $c) {
            $col = (string) ($c['col'] ?? '');
            $op  = (string) ($c['op'] ?? '');
            if ($col === '' || $op === '') {
                continue;
            }
            $id = $db->escapeIdentifiers($col);
            switch ($op) {
                case 'null':
                    $qb->where("{$id} IS NULL", null, false);

                    break;
                case 'nnull':
                    $qb->where("{$id} IS NOT NULL", null, false);

                    break;
                case 'eq':
                    $qb->where($col, $c['val'] ?? '');

                    break;
                case 'ne':
                    $qb->where($col . ' !=', $c['val'] ?? '');

                    break;
                case 'lt':
                    $qb->where($col . ' <', $c['val'] ?? '');

                    break;
                case 'gt':
                    $qb->where($col . ' >', $c['val'] ?? '');

                    break;
                case 'lte':
                    $qb->where($col . ' <=', $c['val'] ?? '');

                    break;
                case 'gte':
                    $qb->where($col . ' >=', $c['val'] ?? '');

                    break;
                case 'contains':
                    $qb->like($col, (string) ($c['val'] ?? ''), 'both');

                    break;
                default:
                    break;
            }
        }
    }

    /**
     * @param list<array{col: string, op: string, val: string}> $conditions
     */
    public function countSearchRows(BaseConnection $db, string $table, array $conditions): int
    {
        if ($conditions === []) {
            return 0;
        }
        $qb = $db->table($table);
        $this->applySearchConditions($db, $qb, $conditions);

        return (int) $qb->countAllResults();
    }

    /**
     * @param list<array{col: string, op: string, val: string}> $conditions
     *
     * @return list<array<string, mixed>>
     */
    public function browseSearchRows(BaseConnection $db, string $table, array $conditions, int $limit, int $offset): array
    {
        $limit  = max(1, min(500, $limit));
        $offset = max(0, $offset);
        if ($conditions === []) {
            return [];
        }
        $qb = $db->table($table);
        $this->applySearchConditions($db, $qb, $conditions);

        return $qb->limit($limit, $offset)->get()->getResultArray();
    }

    /**
     * Remove all rows from a table (phpMyAdmin “Empty”).
     */
    public function truncateTable(BaseConnection $db, string $table): bool|string
    {
        $id = $db->escapeIdentifiers($table);
        try {
            if ($db->DBDriver === 'Postgre') {
                $db->query('TRUNCATE TABLE ' . $id . ' RESTART IDENTITY');
            } elseif ($db->DBDriver === 'MySQLi') {
                if ($db->query('TRUNCATE TABLE ' . $id) === false) {
                    return 'TRUNCATE failed.';
                }
            } elseif ($db->DBDriver === 'SQLite3') {
                if ($db->query('DELETE FROM ' . $id) === false) {
                    return 'DELETE failed.';
                }
            } elseif ($db->DBDriver === 'SQLSRV') {
                if ($db->query('TRUNCATE TABLE ' . $id) === false) {
                    return 'TRUNCATE failed.';
                }
            } else {
                if ($db->query('DELETE FROM ' . $id) === false) {
                    return 'DELETE failed.';
                }
            }
        } catch (\Throwable $e) {
            return $e->getMessage();
        }

        return true;
    }

    /**
     * Rename a table (phpMyAdmin “Move / Rename”).
     */
    public function renameTable(BaseConnection $db, string $from, string $to): bool|string
    {
        $f = $db->escapeIdentifiers($from);
        $t = $db->escapeIdentifiers($to);
        try {
            if ($db->DBDriver === 'MySQLi') {
                $db->query('RENAME TABLE ' . $f . ' TO ' . $t);
            } elseif ($db->DBDriver === 'Postgre' || $db->DBDriver === 'SQLite3') {
                $db->query('ALTER TABLE ' . $f . ' RENAME TO ' . $t);
            } elseif ($db->DBDriver === 'SQLSRV') {
                return 'Rename table is not implemented for SQL Server in this tool; use SQL with sp_rename.';
            } else {
                return 'Rename not supported for this driver.';
            }
        } catch (\Throwable $e) {
            return $e->getMessage();
        }

        return true;
    }

    /**
     * Copy table structure + data (phpMyAdmin “Copy table”).
     */
    public function copyTable(BaseConnection $db, string $from, string $to): bool|string
    {
        $fromEsc = $db->escapeIdentifiers($from);
        $toEsc    = $db->escapeIdentifiers($to);
        try {
            if ($db->DBDriver === 'MySQLi') {
                $db->query('CREATE TABLE ' . $toEsc . ' LIKE ' . $fromEsc);
                $db->query('INSERT INTO ' . $toEsc . ' SELECT * FROM ' . $fromEsc);
            } elseif ($db->DBDriver === 'Postgre') {
                try {
                    $db->query('CREATE TABLE ' . $toEsc . ' (LIKE ' . $fromEsc . ' INCLUDING DEFAULTS INCLUDING CONSTRAINTS INCLUDING GENERATED)');
                } catch (\Throwable) {
                    $db->query('CREATE TABLE ' . $toEsc . ' AS SELECT * FROM ' . $fromEsc . ' WHERE FALSE');
                }
                $db->query('INSERT INTO ' . $toEsc . ' SELECT * FROM ' . $fromEsc);
            } elseif ($db->DBDriver === 'SQLite3') {
                $db->query('CREATE TABLE ' . $toEsc . ' AS SELECT * FROM ' . $fromEsc);
            } elseif ($db->DBDriver === 'SQLSRV') {
                return 'Copy table is not implemented for SQL Server in this tool; use SQL (SELECT * INTO …).';
            } else {
                return 'Copy table not supported for this driver.';
            }
        } catch (\Throwable $e) {
            return $e->getMessage();
        }

        return true;
    }

    /**
     * Primary key column names (best-effort per driver).
     *
     * @return list<string>
     */
    public function getPrimaryKeyColumns(BaseConnection $db, string $table): array
    {
        $driver = $db->DBDriver;

        if ($driver === 'MySQLi') {
            $sql = 'SELECT COLUMN_NAME AS k FROM information_schema.statistics
                    WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?';

            return array_column($db->query($sql, [$table, 'PRIMARY'])->getResultArray(), 'k');
        }

        if ($driver === 'Postgre') {
            $schema = $this->resolvePostgreTableSchema($db, $table);
            if ($schema === null) {
                return [];
            }
            $sql = 'SELECT kcu.column_name AS k
                    FROM information_schema.table_constraints tc
                    JOIN information_schema.key_column_usage kcu
                      ON tc.constraint_name = kcu.constraint_name
                     AND tc.table_schema = kcu.table_schema
                    WHERE tc.table_schema = ?
                      AND LOWER(tc.table_name) = LOWER(?)
                      AND tc.constraint_type = ?
                    ORDER BY kcu.ordinal_position';

            $pk = [];
            foreach ($db->query($sql, [$schema, $table, 'PRIMARY KEY'])->getResultArray() as $row) {
                $row = array_change_key_case($row, CASE_LOWER);
                $k   = (string) ($row['k'] ?? '');
                if ($k !== '') {
                    $pk[] = $k;
                }
            }

            return $pk;
        }

        if ($driver === 'SQLite3') {
            $rows = $db->query('PRAGMA table_info(' . $db->escapeIdentifiers($table) . ')')->getResultArray();
            $pk   = [];
            foreach ($rows as $r) {
                if (! empty($r['pk'])) {
                    $pk[] = (string) $r['name'];
                }
            }

            return $pk;
        }

        // Fallback: no PK detection — caller may disable edit/delete or use all fields (not implemented).
        return [];
    }

    /**
     * @param array<string, scalar|null> $pk
     * @return array<string, mixed>|null
     */
    public function getRowByPrimaryKey(BaseConnection $db, string $table, array $pk): ?array
    {
        $pk = $this->normalizePrimaryKeyValues($db, $table, $pk);
        $qb = $db->table($table);
        foreach ($pk as $col => $val) {
            $qb->where($col, $val);
        }
        $row = $qb->limit(1)->get()->getRowArray();

        return $row ?: null;
    }

    /**
     * Map posted keys to real column names (case-insensitive) and coerce values for strict drivers (PostgreSQL).
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function normalizePostedRowForTable(BaseConnection $db, string $table, array $data, bool $forInsert = false): array
    {
        if ($data === []) {
            return [];
        }

        $meta = $this->getFieldData($db, $table);
        $identityLower = [];
        $pkLower         = [];
        if ($forInsert && $db->DBDriver === 'Postgre') {
            foreach ($this->postgresIdentityColumnNames($db, $table) as $n) {
                $identityLower[strtolower((string) $n)] = true;
            }
            foreach ($this->getPrimaryKeyColumns($db, $table) as $pc) {
                $pkLower[strtolower((string) $pc)] = true;
            }
        }

        $byLower = [];
        foreach ($data as $k => $v) {
            $byLower[strtolower((string) $k)] = $v;
        }

        $out = [];
        foreach ($meta as $field) {
            $name = (string) ($field->name ?? '');
            if ($name === '') {
                continue;
            }
            $lk = strtolower($name);
            if (! array_key_exists($lk, $byLower)) {
                continue;
            }
            $coerced = $this->coerceFieldValue($db, $field, $byLower[$lk]);
            if (
                $forInsert
                && $db->DBDriver === 'Postgre'
                && $this->shouldOmitPostgreInsertColumnWhenEmpty($field, $coerced, $identityLower, $pkLower)
            ) {
                continue;
            }
            if (
                $db->DBDriver === 'Postgre'
                && $coerced === ''
                && ! $this->isPostgreCharacterFamilyType(strtolower((string) ($field->type ?? '')))
            ) {
                $nullable = ! empty($field->nullable);
                if ($nullable) {
                    $coerced = null;
                } else {
                    // Omit column: INSERT lets PostgreSQL apply DEFAULT / identity; UPDATE leaves cell unchanged.
                    continue;
                }
            }
            $out[$name] = $coerced;
        }

        return $out;
    }

    /**
     * Types where SQL '' is a valid value for INSERT/UPDATE (quoted empty string is valid for the column).
     * Must match information_schema.data_type forms (often includes length, e.g. character varying(255)).
     */
    private function isPostgreCharacterFamilyType(string $t): bool
    {
        if ($t === '') {
            return false;
        }

        if (in_array($t, ['text', 'name', 'citext'], true)) {
            return true;
        }

        return (bool) preg_match(
            '/^(character varying|varchar)(\s*\(\s*\d+\s*\))?$/',
            $t,
        )
            || (bool) preg_match('/^(character|char|bpchar)(\s*\(\s*\d+\s*\))?$/', $t);
    }

    /**
     * information_schema.columns.data_type values that behave as integers in forms / WHERE clauses.
     */
    private function isPostgreIntegerDataType(string $t): bool
    {
        return in_array(
            $t,
            [
                'integer', 'int4', 'smallint', 'int2', 'bigint', 'int8',
                'serial', 'bigserial', 'smallserial', 'oid',
            ],
            true,
        );
    }

    /**
     * @return list<string>
     */
    private function postgresIdentityColumnNames(BaseConnection $db, string $table): array
    {
        if ($db->DBDriver !== 'Postgre') {
            return [];
        }

        try {
            $schema = $this->resolvePostgreTableSchema($db, $table);
            if ($schema === null) {
                $schema = property_exists($db, 'schema') && is_string($db->schema) && $db->schema !== ''
                    ? $db->schema
                    : 'public';
            }

            $sql = 'SELECT a.attname::text AS column_name
                FROM pg_catalog.pg_attribute a
                INNER JOIN pg_catalog.pg_class c ON c.oid = a.attrelid
                INNER JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
                WHERE n.nspname = ' . $db->escape($schema) . '
                  AND LOWER(c.relname) = LOWER(' . $db->escape($table) . ')
                  AND c.relkind IN (\'r\', \'p\')
                  AND NOT c.relispartition
                  AND a.attnum > 0
                  AND NOT a.attisdropped
                  AND a.attidentity IN (\'a\', \'d\')';

            $r = $db->query($sql);
            if ($r === false) {
                return [];
            }

            $names = [];
            foreach ($r->getResultArray() as $row) {
                $row = array_change_key_case($row, CASE_LOWER);
                $cn = (string) ($row['column_name'] ?? '');
                if ($cn !== '') {
                    $names[] = $cn;
                }
            }

            return array_values(array_filter($names, static fn ($v): bool => $v !== null && $v !== ''));
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * PostgreSQL rejects '' in comparisons to integer (etc.) columns. PK values from the edit form
     * can be empty strings (e.g. hidden input from (string) null). Align with row normalization.
     *
     * @param array<string, scalar|null> $pk
     * @return array<string, scalar|null>
     */
    private function normalizePrimaryKeyValues(BaseConnection $db, string $table, array $pk): array
    {
        if ($db->DBDriver !== 'Postgre' || $pk === []) {
            return $pk;
        }

        $meta = $this->getFieldData($db, $table);
        $byLower = [];
        foreach ($meta as $field) {
            $n = (string) ($field->name ?? '');
            if ($n !== '') {
                $byLower[strtolower($n)] = $field;
            }
        }

        $out = [];
        foreach ($pk as $col => $val) {
            $field = $byLower[strtolower((string) $col)] ?? null;
            if ($field === null) {
                $out[$col] = $val;
                continue;
            }

            $coerced = $this->coerceFieldValue($db, $field, $val);
            $typeLower = strtolower((string) ($field->type ?? ''));

            if ($coerced === '' && ! $this->isPostgreCharacterFamilyType($typeLower)) {
                if (! empty($field->nullable)) {
                    $out[$col] = null;
                } else {
                    throw new InvalidArgumentException(
                        'Primary key "' . (string) $col . '" cannot be empty for this table.',
                    );
                }
            } else {
                $out[$col] = $coerced;
            }
        }

        return $out;
    }

    /**
     * @param array<string, scalar|null> $data
     */
    public function insertRow(BaseConnection $db, string $table, array $data): bool
    {
        $data = $this->normalizePostedRowForTable($db, $table, $data, true);
        if ($data === []) {
            throw new InvalidArgumentException(
                'No data to insert. Leave auto-increment / serial / identity columns blank, or fill at least one other column.',
            );
        }

        $ok = $db->table($table)->insert($data);
        if ($ok === false) {
            $err = $db->error();
            $msg = is_array($err) ? (string) ($err['message'] ?? '') : '';

            throw new RuntimeException($msg !== '' ? $msg : 'INSERT failed.');
        }

        return true;
    }

    /**
     * @param array<string, scalar|null> $pk
     * @param array<string, scalar|null> $data
     */
    public function updateRow(BaseConnection $db, string $table, array $pk, array $data): bool
    {
        if ($pk === [] || $data === []) {
            throw new InvalidArgumentException('Primary key and data required.');
        }

        $pk = $this->normalizePrimaryKeyValues($db, $table, $pk);

        $data = $this->normalizePostedRowForTable($db, $table, $data);
        if ($data === []) {
            throw new InvalidArgumentException('No data to update.');
        }

        $qb = $db->table($table);
        foreach ($pk as $col => $val) {
            $qb->where($col, $val);
        }

        $ok = $qb->update($data);
        if ($ok === false) {
            $err = $db->error();
            $msg = is_array($err) ? (string) ($err['message'] ?? '') : '';

            throw new RuntimeException($msg !== '' ? $msg : 'UPDATE failed.');
        }

        return true;
    }

    /**
     * @param array<string, scalar|null> $pk
     */
    public function deleteRow(BaseConnection $db, string $table, array $pk): bool
    {
        if ($pk === []) {
            throw new InvalidArgumentException('Primary key required.');
        }

        $pk = $this->normalizePrimaryKeyValues($db, $table, $pk);

        $qb = $db->table($table);
        foreach ($pk as $col => $val) {
            $qb->where($col, $val);
        }

        return $qb->delete();
    }

    /**
     * Execute arbitrary SQL. SELECT-like queries return rows; others return affected rows.
     *
     * @return array{type: string, rows?: list<array<string, mixed>>, fields?: list<string>, affected?: int|null, error?: string|null}
     */
    public function executeSql(BaseConnection $db, string $sql): array
    {
        $sql = trim($sql);
        if ($sql === '') {
            return ['type' => 'empty', 'error' => 'Empty SQL.'];
        }

        try {
            $query = $db->query($sql);
        } catch (\Throwable $e) {
            return ['type' => 'error', 'error' => $e->getMessage()];
        }

        if ($query instanceof ResultInterface) {
            return [
                'type'   => 'select',
                'rows'   => $query->getResultArray(),
                'fields' => $query->getFieldNames(),
            ];
        }

        return [
            'type'     => 'command',
            'affected' => $db->affectedRows(),
        ];
    }

    /**
     * MySQL/MariaDB index list (best-effort).
     *
     * @return list<array<string, mixed>>
     */
    public function listIndexes(BaseConnection $db, string $table): array
    {
        if ($db->DBDriver === 'MySQLi') {
            $sql = 'SHOW INDEX FROM ' . $db->escapeIdentifiers($table);

            return $db->query($sql)->getResultArray();
        }

        if ($db->DBDriver === 'Postgre') {
            $schema = $this->resolvePostgreTableSchema($db, $table);
            if ($schema === null) {
                return [];
            }
            $sql = 'SELECT schemaname, tablename, indexname, indexdef
                      FROM pg_indexes
                     WHERE schemaname = ?
                       AND LOWER(tablename) = LOWER(?)
                     ORDER BY indexname';

            try {
                return $db->query($sql, [$schema, $table])->getResultArray();
            } catch (\Throwable) {
                return [];
            }
        }

        return [];
    }

    /**
     * Drop table (destructive).
     */
    public function dropTable(BaseConnection $db, string $table): bool
    {
        $escaped = $db->escapeIdentifiers($table);
        if ($db->DBDriver === 'MySQLi') {
            $db->disableForeignKeyChecks();
        }
        $ok = $db->query('DROP TABLE IF EXISTS ' . $escaped);
        if ($db->DBDriver === 'MySQLi') {
            $db->enableForeignKeyChecks();
        }

        return $ok !== false;
    }

    /**
     * Run CREATE TABLE statement supplied by user (validated to start with CREATE TABLE).
     */
    public function createTableFromDdl(BaseConnection $db, string $ddl): bool|string
    {
        $ddlTrim = trim($ddl);
        if (! preg_match('/^CREATE\s+TABLE(\s+IF\s+NOT\s+EXISTS)?\s+/i', $ddlTrim)) {
            return 'DDL must start with CREATE TABLE or CREATE TABLE IF NOT EXISTS.';
        }

        try {
            $db->query($ddlTrim);
        } catch (\Throwable $e) {
            return $e->getMessage();
        }

        return true;
    }

    /**
     * Allowed type keys for the visual "create table" builder (POST `cols[*][type]`).
     *
     * @return list<string>
     */
    public function createTableBuilderTypeKeys(string $driver): array
    {
        return match ($driver) {
            'Postgre' => [
                'INTEGER', 'BIGINT', 'SMALLINT', 'SERIAL', 'BIGSERIAL', 'VARCHAR', 'CHAR', 'TEXT',
                'TIMESTAMP', 'TIMESTAMPTZ', 'DATE', 'TIME', 'BOOLEAN', 'DECIMAL', 'DOUBLE PRECISION', 'JSON', 'JSONB', 'UUID',
            ],
            'SQLite3' => ['INTEGER', 'TEXT', 'REAL', 'BLOB', 'NUMERIC'],
            'SQLSRV' => [
                'INT', 'BIGINT', 'SMALLINT', 'TINYINT', 'VARCHAR', 'NVARCHAR', 'CHAR', 'NCHAR', 'TEXT', 'NTEXT',
                'DATETIME2', 'DATE', 'TIME', 'BIT', 'DECIMAL', 'FLOAT', 'REAL', 'VARBINARY',
            ],
            default => [
                'INT', 'BIGINT', 'SMALLINT', 'TINYINT', 'VARCHAR', 'CHAR', 'TEXT', 'MEDIUMTEXT', 'LONGTEXT',
                'DATETIME', 'DATE', 'TIMESTAMP', 'TIME', 'BOOLEAN', 'DECIMAL', 'DOUBLE', 'FLOAT', 'JSON', 'BLOB',
            ],
        };
    }

    /**
     * Build CREATE TABLE DDL from the visual builder form.
     *
     * @param list<array{name: string, type: string, length: string, unsigned: bool, nullable: bool, default: string, primary: bool, auto_increment: bool}> $columns
     *
     * @return array{ddl: string}|array{error: string}
     */
    public function buildCreateTableDdlFromColumns(BaseConnection $db, string $table, array $columns): array
    {
        if ($table === '') {
            return ['error' => 'Table name is required.'];
        }
        if (! preg_match('/^[A-Za-z0-9_]+$/', $table)) {
            return ['error' => 'Table name may only contain letters, digits, and underscores.'];
        }
        if ($columns === []) {
            return ['error' => 'Add at least one column with a name and type.'];
        }

        $allowed = $this->createTableBuilderTypeKeys($db->DBDriver);
        $allowedSet = array_fill_keys($allowed, true);

        return match ($db->DBDriver) {
            'Postgre' => $this->buildCreateTableDdlPostgre($db, $table, $columns, $allowedSet),
            'SQLite3' => $this->buildCreateTableDdlSqlite($db, $table, $columns, $allowedSet),
            'SQLSRV' => $this->buildCreateTableDdlSqlsrv($db, $table, $columns, $allowedSet),
            default => $this->buildCreateTableDdlMysql($db, $table, $columns, $allowedSet),
        };
    }

    /**
     * @param array<string, true> $allowedSet
     * @param list<array{name: string, type: string, length: string, unsigned: bool, nullable: bool, default: string, primary: bool, auto_increment: bool}> $columns
     * @return array{ddl: string}|array{error: string}
     */
    private function buildCreateTableDdlMysql(BaseConnection $db, string $table, array $columns, array $allowedSet): array
    {
        $t = $db->escapeIdentifiers($table);
        $parts = [];
        $pkCols = [];

        foreach ($columns as $col) {
            $name = trim((string) ($col['name'] ?? ''));
            $type = trim((string) ($col['type'] ?? ''));
            if ($name === '') {
                continue;
            }
            if (! preg_match('/^[A-Za-z0-9_]+$/', $name)) {
                return ['error' => 'Invalid column name: ' . $name];
            }
            if ($type === '' || ! isset($allowedSet[$type])) {
                return ['error' => 'Invalid or unsupported type for column: ' . $name];
            }

            $id = $db->escapeIdentifiers($name);
            $len = trim((string) ($col['length'] ?? ''));
            $unsigned = ! empty($col['unsigned']);
            $nullable = ! empty($col['nullable']);
            $primary = ! empty($col['primary']);
            $ai = ! empty($col['auto_increment']);
            $defRaw = trim((string) ($col['default'] ?? ''));

            $typeSql = $this->mysqlBuilderTypeSql($type, $len, $unsigned);
            if ($typeSql === null) {
                return ['error' => 'Invalid length for column: ' . $name];
            }

            $nullSql = $nullable ? 'NULL' : 'NOT NULL';
            $defSql = $this->sanitizeMysqlColumnDefault($defRaw, $nullable, $type);
            if ($defSql === false) {
                return ['error' => 'Invalid default value for column: ' . $name];
            }
            $suffix = ($defSql !== '' && ! $ai) ? ' DEFAULT ' . $defSql : '';
            if ($ai && ! in_array($type, ['INT', 'BIGINT', 'SMALLINT', 'TINYINT'], true)) {
                return ['error' => 'AUTO_INCREMENT is only allowed on integer columns: ' . $name];
            }
            if ($ai && $nullable) {
                return ['error' => 'AUTO_INCREMENT column cannot be nullable: ' . $name];
            }
            $aiSql = $ai ? ' AUTO_INCREMENT' : '';

            $parts[] = "{$id} {$typeSql} {$nullSql}{$suffix}{$aiSql}";
            if ($primary) {
                $pkCols[] = $id;
            }
        }

        if ($parts === []) {
            return ['error' => 'Add at least one column with a name and type.'];
        }
        if ($pkCols !== []) {
            $parts[] = 'PRIMARY KEY (' . implode(', ', $pkCols) . ')';
        }

        $ddl = "CREATE TABLE {$t} (\n    " . implode(",\n    ", $parts) . "\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        return ['ddl' => $ddl];
    }

    /**
     * @param array<string, true> $allowedSet
     * @param list<array{name: string, type: string, length: string, unsigned: bool, nullable: bool, default: string, primary: bool, auto_increment: bool}> $columns
     * @return array{ddl: string}|array{error: string}
     */
    private function buildCreateTableDdlPostgre(BaseConnection $db, string $table, array $columns, array $allowedSet): array
    {
        $t = $db->escapeIdentifiers($table);
        $parts = [];
        $pkCols = [];

        foreach ($columns as $col) {
            $name = trim((string) ($col['name'] ?? ''));
            $type = trim((string) ($col['type'] ?? ''));
            if ($name === '') {
                continue;
            }
            if (! preg_match('/^[A-Za-z0-9_]+$/', $name)) {
                return ['error' => 'Invalid column name: ' . $name];
            }
            if ($type === '' || ! isset($allowedSet[$type])) {
                return ['error' => 'Invalid or unsupported type for column: ' . $name];
            }

            $id = $db->escapeIdentifiers($name);
            $len = trim((string) ($col['length'] ?? ''));
            $nullable = ! empty($col['nullable']);
            $primary = ! empty($col['primary']);
            $ai = ! empty($col['auto_increment']);
            $defRaw = trim((string) ($col['default'] ?? ''));

            $typeSql = $this->postgresBuilderTypeSql($type, $len);
            if ($typeSql === null) {
                return ['error' => 'Invalid length for column: ' . $name];
            }

            if (in_array($type, ['SERIAL', 'BIGSERIAL'], true)) {
                $line = "{$id} {$typeSql}";
                $parts[] = $line;
                if ($primary) {
                    $pkCols[] = $id;
                }

                continue;
            }

            if ($ai) {
                if (! $primary) {
                    return ['error' => 'PostgreSQL auto-increment (IDENTITY) requires a primary key for column: ' . $name];
                }
                if (! in_array($type, ['INTEGER', 'BIGINT', 'SMALLINT'], true)) {
                    return ['error' => 'PostgreSQL auto-increment is only allowed for INTEGER, BIGINT, or SMALLINT: ' . $name];
                }
                if ($nullable) {
                    return ['error' => 'IDENTITY column cannot be nullable: ' . $name];
                }
                if ($defRaw !== '') {
                    return ['error' => 'Do not set a default on an IDENTITY column (use SERIAL type or leave default empty): ' . $name];
                }
                $parts[] = "{$id} {$type} GENERATED BY DEFAULT AS IDENTITY NOT NULL";
                $pkCols[] = $id;

                continue;
            }

            $nullSql = $nullable ? 'NULL' : 'NOT NULL';
            $defSql = $this->sanitizePostgresColumnDefault($defRaw, $nullable);
            if ($defSql === false) {
                return ['error' => 'Invalid default value for column: ' . $name];
            }
            $suffix = $defSql !== '' ? ' DEFAULT ' . $defSql : '';
            $parts[] = "{$id} {$typeSql} {$nullSql}{$suffix}";
            if ($primary) {
                $pkCols[] = $id;
            }
        }

        if ($parts === []) {
            return ['error' => 'Add at least one column with a name and type.'];
        }
        if ($pkCols !== []) {
            $parts[] = 'PRIMARY KEY (' . implode(', ', $pkCols) . ')';
        }

        return ['ddl' => "CREATE TABLE {$t} (\n    " . implode(",\n    ", $parts) . "\n)"];
    }

    /**
     * @param array<string, true> $allowedSet
     * @param list<array{name: string, type: string, length: string, unsigned: bool, nullable: bool, default: string, primary: bool, auto_increment: bool}> $columns
     * @return array{ddl: string}|array{error: string}
     */
    private function buildCreateTableDdlSqlite(BaseConnection $db, string $table, array $columns, array $allowedSet): array
    {
        $t = $db->escapeIdentifiers($table);
        $parts = [];
        $pkCols = [];

        foreach ($columns as $col) {
            $name = trim((string) ($col['name'] ?? ''));
            $type = trim((string) ($col['type'] ?? ''));
            if ($name === '') {
                continue;
            }
            if (! preg_match('/^[A-Za-z0-9_]+$/', $name)) {
                return ['error' => 'Invalid column name: ' . $name];
            }
            if ($type === '' || ! isset($allowedSet[$type])) {
                return ['error' => 'Invalid or unsupported type for column: ' . $name];
            }

            $id = $db->escapeIdentifiers($name);
            $nullable = ! empty($col['nullable']);
            $primary = ! empty($col['primary']);
            $ai = ! empty($col['auto_increment']);
            $defRaw = trim((string) ($col['default'] ?? ''));

            $nullSql = $nullable ? 'NULL' : 'NOT NULL';
            $defSql = $this->sanitizeSqliteColumnDefault($defRaw, $nullable);
            if ($defSql === false) {
                return ['error' => 'Invalid default value for column: ' . $name];
            }
            $suffix = $defSql !== '' ? ' DEFAULT ' . $defSql : '';

            if ($type === 'INTEGER' && $primary && $ai) {
                $parts[] = "{$id} INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL{$suffix}";
            } else {
                $parts[] = "{$id} {$type} {$nullSql}{$suffix}";
                if ($primary) {
                    $pkCols[] = $id;
                }
            }
        }

        if ($parts === []) {
            return ['error' => 'Add at least one column with a name and type.'];
        }
        if ($pkCols !== []) {
            $parts[] = 'PRIMARY KEY (' . implode(', ', $pkCols) . ')';
        }

        return ['ddl' => "CREATE TABLE {$t} (\n    " . implode(",\n    ", $parts) . "\n)"];
    }

    /**
     * @param array<string, true> $allowedSet
     * @param list<array{name: string, type: string, length: string, unsigned: bool, nullable: bool, default: string, primary: bool, auto_increment: bool}> $columns
     * @return array{ddl: string}|array{error: string}
     */
    private function buildCreateTableDdlSqlsrv(BaseConnection $db, string $table, array $columns, array $allowedSet): array
    {
        $t = $db->escapeIdentifiers($table);
        $parts = [];
        $pkCols = [];

        foreach ($columns as $col) {
            $name = trim((string) ($col['name'] ?? ''));
            $type = trim((string) ($col['type'] ?? ''));
            if ($name === '') {
                continue;
            }
            if (! preg_match('/^[A-Za-z0-9_]+$/', $name)) {
                return ['error' => 'Invalid column name: ' . $name];
            }
            if ($type === '' || ! isset($allowedSet[$type])) {
                return ['error' => 'Invalid or unsupported type for column: ' . $name];
            }

            $id = $db->escapeIdentifiers($name);
            $len = trim((string) ($col['length'] ?? ''));
            $nullable = ! empty($col['nullable']);
            $primary = ! empty($col['primary']);
            $ai = ! empty($col['auto_increment']);
            $defRaw = trim((string) ($col['default'] ?? ''));

            $typeSql = $this->sqlsrvBuilderTypeSql($type, $len);
            if ($typeSql === null) {
                return ['error' => 'Invalid length for column: ' . $name];
            }

            $nullSql = $nullable ? 'NULL' : 'NOT NULL';
            $defSql = $this->sanitizeSqlsrvColumnDefault($defRaw, $nullable);
            if ($defSql === false) {
                return ['error' => 'Invalid default value for column: ' . $name];
            }
            $hasIdentity = $ai && in_array($type, ['INT', 'BIGINT', 'SMALLINT', 'TINYINT'], true);
            $suffix = ($defSql !== '' && ! $hasIdentity) ? ' DEFAULT ' . $defSql : '';
            $identity = $hasIdentity ? ' IDENTITY(1,1)' : '';

            $parts[] = "{$id} {$typeSql}{$identity} {$nullSql}{$suffix}";
            if ($primary) {
                $pkCols[] = $id;
            }
        }

        if ($parts === []) {
            return ['error' => 'Add at least one column with a name and type.'];
        }
        if ($pkCols !== []) {
            $parts[] = 'PRIMARY KEY (' . implode(', ', $pkCols) . ')';
        }

        return ['ddl' => "CREATE TABLE {$t} (\n    " . implode(",\n    ", $parts) . "\n)"];
    }

    private function mysqlBuilderTypeSql(string $type, string $len, bool $unsigned): ?string
    {
        $u = $unsigned && in_array($type, ['INT', 'BIGINT', 'SMALLINT', 'TINYINT', 'FLOAT', 'DOUBLE'], true) ? ' UNSIGNED' : '';

        if (in_array($type, ['VARCHAR', 'CHAR'], true)) {
            $n = ctype_digit($len) ? (int) $len : 255;
            $n = max(1, min(65535, $n));

            return $type . '(' . $n . ')' . $u;
        }
        if ($type === 'DECIMAL') {
            if (preg_match('/^\d+,\d+$/', $len)) {
                return 'DECIMAL(' . $len . ')' . $u;
            }

            return 'DECIMAL(10,2)' . $u;
        }
        if (in_array($type, ['INT', 'BIGINT', 'SMALLINT', 'TINYINT'], true)) {
            return $type . $u;
        }

        return $type . $u;
    }

    /**
     * @return string|false
     */
    private function sanitizeMysqlColumnDefault(string $defRaw, bool $nullable, string $_type): string|false
    {
        if ($defRaw === '') {
            return '';
        }
        $d = strtoupper($defRaw);
        if ($d === 'NULL') {
            return $nullable ? 'NULL' : false;
        }
        if (preg_match('/^CURRENT_TIMESTAMP(\s+ON\s+UPDATE\s+CURRENT_TIMESTAMP)?$/i', $defRaw, $m)) {
            return $m[0];
        }
        if (preg_match('/^-?\d+(\.\d+)?$/', $defRaw)) {
            return $defRaw;
        }
        if (preg_match('/^\'((?:[^\'\\\\]|\\\\.)*)\'$/', $defRaw)) {
            return $defRaw;
        }

        return false;
    }

    private function postgresBuilderTypeSql(string $type, string $len): ?string
    {
        if (in_array($type, ['SERIAL', 'BIGSERIAL'], true)) {
            return $type;
        }
        if ($type === 'VARCHAR' || $type === 'CHAR') {
            $n = ctype_digit($len) ? (int) $len : 255;
            $n = max(1, min(10485760, $n));

            return $type . '(' . $n . ')';
        }
        if ($type === 'DECIMAL') {
            return preg_match('/^\d+,\d+$/', $len) ? 'DECIMAL(' . $len . ')' : 'DECIMAL(10,2)';
        }

        return $type;
    }

    /**
     * @return string|false
     */
    private function sanitizePostgresColumnDefault(string $defRaw, bool $nullable): string|false
    {
        if ($defRaw === '') {
            return '';
        }
        if (strtoupper($defRaw) === 'NULL') {
            return $nullable ? 'NULL' : false;
        }
        if (preg_match('/^(true|false)$/i', $defRaw)) {
            return strtoupper($defRaw);
        }
        if (preg_match('/^-?\d+(\.\d+)?$/', $defRaw)) {
            return $defRaw;
        }
        if (preg_match('/^CURRENT_TIMESTAMP$/i', $defRaw)) {
            return 'CURRENT_TIMESTAMP';
        }
        if (preg_match('/^\'((?:[^\'\\\\]|\\\\.)*)\'$/', $defRaw)) {
            return $defRaw;
        }

        return false;
    }

    /**
     * @return string|false
     */
    private function sanitizeSqliteColumnDefault(string $defRaw, bool $nullable): string|false
    {
        if ($defRaw === '') {
            return '';
        }
        if (strtoupper($defRaw) === 'NULL') {
            return $nullable ? 'NULL' : false;
        }
        if (preg_match('/^(CURRENT_TIMESTAMP|CURRENT_TIME|CURRENT_DATE)$/i', $defRaw)) {
            return strtoupper($defRaw);
        }
        if (preg_match('/^-?\d+(\.\d+)?$/', $defRaw)) {
            return $defRaw;
        }
        if (preg_match('/^\'((?:[^\'\\\\]|\\\\.)*)\'$/', $defRaw)) {
            return $defRaw;
        }

        return false;
    }

    private function sqlsrvBuilderTypeSql(string $type, string $len): ?string
    {
        if (in_array($type, ['VARCHAR', 'NVARCHAR', 'CHAR', 'NCHAR', 'VARBINARY'], true)) {
            $n = ctype_digit($len) ? (int) $len : 255;
            $n = max(1, min(8000, $n));

            return $type . '(' . $n . ')';
        }
        if ($type === 'DECIMAL') {
            return preg_match('/^\d+,\d+$/', $len) ? 'DECIMAL(' . $len . ')' : 'DECIMAL(10,2)';
        }

        return $type;
    }

    /**
     * @return string|false
     */
    private function sanitizeSqlsrvColumnDefault(string $defRaw, bool $nullable): string|false
    {
        if ($defRaw === '') {
            return '';
        }
        if (strtoupper($defRaw) === 'NULL') {
            return $nullable ? 'NULL' : false;
        }
        if (preg_match('/^-?\d+(\.\d+)?$/', $defRaw)) {
            return $defRaw;
        }
        if (preg_match('/^N\'((?:[^\'\\\\]|\\\\.)*)\'$/', $defRaw) || preg_match('/^\'((?:[^\'\\\\]|\\\\.)*)\'$/', $defRaw)) {
            return $defRaw;
        }

        return false;
    }

    public function supportsColumnAlter(BaseConnection $db): bool
    {
        return in_array($db->DBDriver, ['MySQLi', 'Postgre', 'SQLite3', 'SQLSRV'], true);
    }

    /**
     * @return true|string error message
     */
    public function addColumn(BaseConnection $db, string $table, string $column, string $definition): bool|string
    {
        if (! $this->supportsColumnAlter($db)) {
            return 'Column add/drop/change is not supported for this driver.';
        }
        if (! $this->isSafeSqlIdentifier($table) || ! $this->isSafeSqlIdentifier($column)) {
            return 'Invalid table or column name.';
        }
        $def = $this->sanitizeColumnDefinitionFragment($definition);
        if ($def === null) {
            return 'Invalid or disallowed column definition.';
        }

        $t = $db->escapeIdentifiers($table);
        $c = $db->escapeIdentifiers($column);

        try {
            if ($db->DBDriver === 'SQLite3') {
                $db->query("ALTER TABLE {$t} ADD COLUMN {$c} {$def}");
            } elseif ($db->DBDriver === 'SQLSRV') {
                $db->query("ALTER TABLE {$t} ADD {$c} {$def}");
            } else {
                $db->query("ALTER TABLE {$t} ADD COLUMN {$c} {$def}");
            }
        } catch (\Throwable $e) {
            return $e->getMessage();
        }

        return true;
    }

    /**
     * @return true|string
     */
    public function dropColumn(BaseConnection $db, string $table, string $column): bool|string
    {
        if (! $this->supportsColumnAlter($db)) {
            return 'Column add/drop/change is not supported for this driver.';
        }
        if (! $this->isSafeSqlIdentifier($table) || ! $this->isSafeSqlIdentifier($column)) {
            return 'Invalid table or column name.';
        }

        $t = $db->escapeIdentifiers($table);
        $c = $db->escapeIdentifiers($column);

        try {
            $db->query("ALTER TABLE {$t} DROP COLUMN {$c}");
        } catch (\Throwable $e) {
            return $e->getMessage();
        }

        return true;
    }

    /**
     * Change column type / definition (driver-specific).
     *
     * @return true|string
     */
    public function changeColumn(BaseConnection $db, string $table, string $column, string $newDefinition): bool|string
    {
        if (! $this->supportsColumnAlter($db)) {
            return 'Column add/drop/change is not supported for this driver.';
        }
        if (! $this->isSafeSqlIdentifier($table) || ! $this->isSafeSqlIdentifier($column)) {
            return 'Invalid table or column name.';
        }
        $def = $this->sanitizeColumnDefinitionFragment($newDefinition);
        if ($def === null) {
            return 'Invalid or disallowed column definition.';
        }

        $t = $db->escapeIdentifiers($table);
        $c = $db->escapeIdentifiers($column);

        try {
            if ($db->DBDriver === 'MySQLi') {
                $db->query("ALTER TABLE {$t} MODIFY COLUMN {$c} {$def}");
            } elseif ($db->DBDriver === 'Postgre') {
                $db->query("ALTER TABLE {$t} ALTER COLUMN {$c} TYPE {$def}");
            } elseif ($db->DBDriver === 'SQLSRV') {
                $db->query("ALTER TABLE {$t} ALTER COLUMN {$c} {$def}");
            } else {
                return 'Changing columns on SQLite requires recreating the table; use the SQL tab or a migration.';
            }
        } catch (\Throwable $e) {
            return $e->getMessage();
        }

        return true;
    }

    /**
     * PostgreSQL: omit empty POST for columns that should use server defaults (identity, serial, UUID, …)
     * or empty integer primary-key cells on INSERT (BIGSERIAL often reports as bigint without "serial" in type).
     *
     * @param object{name?: string, type?: string, nullable?: bool, default?: string} $field
     * @param array<string, true> $identityLower lowercased GENERATED … AS IDENTITY column names
     * @param array<string, true> $pkLower       lowercased primary key column names
     */
    private function shouldOmitPostgreInsertColumnWhenEmpty(
        object $field,
        mixed $coerced,
        array $identityLower,
        array $pkLower,
    ): bool {
        if (! $this->isPostgreInsertPlaceholderEmpty($coerced)) {
            return false;
        }

        if ($this->isPostgreEmptyAutoGeneratedColumn($field, $coerced, $identityLower)) {
            return true;
        }

        $lk = strtolower((string) ($field->name ?? ''));
        if ($lk === '' || ! isset($pkLower[$lk])) {
            return false;
        }
        $type = strtolower((string) ($field->type ?? ''));

        return $this->isPostgreIntegerDataType($type);
    }

    /**
     * PostgreSQL: empty POST for columns backed by nextval / serial / identity / random UUID defaults must be
     * omitted from INSERT so the server applies DEFAULT — otherwise '' is sent and breaks integer/uuid columns.
     *
     * @param object{name?: string, type?: string, nullable?: bool, default?: string} $field
     * @param array<string, true>  $identityLower lowercased column names that are GENERATED … AS IDENTITY
     */
    private function isPostgreEmptyAutoGeneratedColumn(object $field, mixed $val, array $identityLower): bool
    {
        if (! $this->isPostgreInsertPlaceholderEmpty($val)) {
            return false;
        }

        $lk = strtolower((string) ($field->name ?? ''));
        if ($lk !== '' && isset($identityLower[$lk])) {
            return true;
        }

        $def  = strtolower((string) ($field->default ?? ''));
        $type = strtolower((string) ($field->type ?? ''));

        if (str_contains($def, 'nextval')) {
            return true;
        }
        if (preg_match('/\b(smallserial|serial|bigserial)\b/', $type) === 1) {
            return true;
        }
        if (preg_match('/gen_random_uuid|uuid_generate_v4/', $def) === 1) {
            return true;
        }

        return false;
    }

    private function isPostgreInsertPlaceholderEmpty(mixed $val): bool
    {
        return $val === null || $val === '';
    }

    /**
     * Flatten single-element POST arrays (e.g. duplicate keys / legacy `name[]`) so scalar columns
     * are not bound as PostgreSQL array text like `{1,2}` for an integer parameter.
     */
    private function unwrapPostedScalar(mixed $v): mixed
    {
        if (! is_array($v)) {
            return $v;
        }
        if ($v === []) {
            return null;
        }
        $first = reset($v);

        return is_array($first) ? $this->unwrapPostedScalar($first) : $first;
    }

    /**
     * @param object{name?: string, type?: string, nullable?: bool} $field
     */
    private function coerceFieldValue(BaseConnection $db, object $field, mixed $v): mixed
    {
        $nullable = ! empty($field->nullable);

        if ($v === null) {
            return null;
        }

        $v = $this->unwrapPostedScalar($v);

        if (is_string($v)) {
            $v = trim($v);
        }

        if ($v === '' && $nullable) {
            return null;
        }

        if ($db->DBDriver === 'Postgre') {
            return $this->coerceFieldValuePostgre(
                strtolower((string) ($field->type ?? '')),
                $v,
                $nullable,
                (string) ($field->name ?? ''),
            );
        }

        $t = strtolower((string) ($field->type ?? ''));
        if (preg_match('/^(tinyint|smallint|mediumint|int|integer|bigint|serial|year|bit)/', $t)) {
            if ($v === '' && $nullable) {
                return null;
            }
            if (is_string($v) && $v !== '' && is_numeric($v) && ! str_contains($v, '.') && ! str_contains($v, ',') && ! str_contains(strtolower($v), 'e')) {
                return (int) $v;
            }
        }

        return $v;
    }

    private function coerceFieldValuePostgre(string $t, mixed $v, bool $nullable, string $columnLabel = ''): mixed
    {
        $colHint = $columnLabel !== '' ? ('Column "' . $columnLabel . '": ') : '';
        // PostgreSQL array columns (information_schema.data_type = ARRAY): keep "{1,2}" text.
        if ($t === 'array') {
            if ($v === '' && $nullable) {
                return null;
            }
            if ($v === '') {
                return $v;
            }

            return $v;
        }

        if ($t === 'json' || $t === 'jsonb') {
            if ($v === '' && $nullable) {
                return null;
            }
            if ($v === '') {
                return $v;
            }

            return $v;
        }
        if ($t === 'uuid') {
            if ($v === '' && $nullable) {
                return null;
            }
            if ($v === '') {
                return $v;
            }

            return $v;
        }

        if ($t === 'interval' || $t === 'bytea' || $t === 'xml') {
            if ($v === '' && $nullable) {
                return null;
            }
            if ($v === '') {
                return $v;
            }

            return $v;
        }

        if ($this->isPostgreIntegerDataType($t)) {
            if ($v === '' && $nullable) {
                return null;
            }
            if ($v === '') {
                return $v;
            }
            if (is_int($v)) {
                return $v;
            }
            if (is_float($v)) {
                if (is_nan($v) || is_infinite($v)) {
                    throw new InvalidArgumentException($colHint . 'Invalid integer value.');
                }
                if (abs($v - round($v)) < 1e-9 && abs($v) <= (float) PHP_INT_MAX) {
                    return (int) round($v);
                }
                throw new InvalidArgumentException($colHint . 'Invalid integer value.');
            }
            if (is_string($v) && $v !== '') {
                if (preg_match('/^\{\s*(-?\d+)\s*\}$/', $v, $m) === 1) {
                    return (int) $m[1];
                }
                $norm = str_replace([',', ' ', "\u{00a0}"], '', $v);
                if (preg_match('/^([+-]?)(\d+)$/', $norm, $m) === 1) {
                    $sign = $m[1] === '-' ? '-' : '';
                    $digits = ltrim($m[2], '0');
                    if ($digits === '') {
                        $digits = '0';
                    }
                    $canonical = $sign . $digits;
                    $asInt = filter_var($canonical, FILTER_VALIDATE_INT);
                    if ($asInt !== false) {
                        return $asInt;
                    }

                    return $canonical;
                }
                if (preg_match('/^([+-]?)(\d+)\.(\d+)$/', $norm, $m) === 1) {
                    $fv = (float) $norm;
                    if (is_finite($fv) && abs($fv - round($fv)) < 1e-9 && abs($fv) <= (float) PHP_INT_MAX) {
                        return (int) round($fv);
                    }
                }
                if (is_numeric($norm) && str_contains(strtolower($norm), 'e')) {
                    $fv = (float) $norm;
                    if (is_finite($fv) && abs($fv - round($fv)) < 1e-9 && abs($fv) <= (float) PHP_INT_MAX) {
                        return (int) round($fv);
                    }
                }

                throw new InvalidArgumentException($colHint . 'Invalid integer value.');
            }

            throw new InvalidArgumentException($colHint . 'Invalid integer value.');
        }

        $floatTypes = ['double precision', 'float8', 'real', 'float4'];
        if (in_array($t, $floatTypes, true)) {
            if ($v === '' && $nullable) {
                return null;
            }
            if ($v === '') {
                return $v;
            }
            if (is_string($v) && is_numeric($v)) {
                return (float) $v;
            }

            return $v;
        }

        if (preg_match('/^(numeric|decimal)(?:\(\s*\d+(?:\s*,\s*\d+)?\s*\))?$/', $t) === 1) {
            if ($v === '' && $nullable) {
                return null;
            }
            if ($v === '') {
                return $v;
            }
            if (is_string($v) && is_numeric($v)) {
                return $v;
            }
            if (is_int($v) || is_float($v)) {
                return $v;
            }

            return $v;
        }

        if (preg_match('/^(timestamp|date|time)(?:\s|\(|$)/', $t) === 1) {
            if ($v === '' && $nullable) {
                return null;
            }
            if ($v === '') {
                return $v;
            }

            return $v;
        }

        $boolTypes = ['boolean', 'bool'];
        if (in_array($t, $boolTypes, true)) {
            if ($v === '' && $nullable) {
                return null;
            }
            if ($v === '') {
                return false;
            }
            if (is_bool($v)) {
                return $v;
            }
            $s = strtolower((string) $v);
            if (in_array($s, ['1', 'true', 't', 'yes', 'on'], true)) {
                return true;
            }
            if (in_array($s, ['0', 'false', 'f', 'no', 'off'], true)) {
                return false;
            }

            return $v;
        }

        return $v;
    }

    private function isSafeSqlIdentifier(string $name): bool
    {
        return $name !== '' && (bool) preg_match('/^[A-Za-z0-9_]+$/', $name);
    }

    /**
     * Single-line column type / full fragment after column name (no semicolons / comments).
     */
    private function sanitizeColumnDefinitionFragment(string $definition): ?string
    {
        $d = trim($definition);
        if ($d === '' || strlen($d) > 2000) {
            return null;
        }
        if (preg_match('/(;|\/\*|\*\/|--|\x00)/', $d)) {
            return null;
        }

        return $d;
    }
}
