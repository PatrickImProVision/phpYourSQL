<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Native CLI dump tools (pg_dump, mysqldump, sqlite3).
 * Set explicit paths on hosts where binaries are not on PATH.
 */
class DumpExport extends BaseConfig
{
    /** Master switch; set false on shared hosting that blocks proc_open. */
    public bool $enabled = true;

    /** Empty string = auto-detect on PATH / common locations. */
    public string $pgDumpPath = '';

    public string $mysqlDumpPath = '';

    public string $sqlite3Path = '';

    /** Hard cap for captured stdout (bytes). */
    public int $maxOutputBytes = 104857600;

    /** Wall-clock limit for the dump subprocess (seconds). */
    public int $timeoutSeconds = 3600;
}
