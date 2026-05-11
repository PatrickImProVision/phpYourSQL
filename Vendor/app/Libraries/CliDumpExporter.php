<?php

declare(strict_types=1);

namespace App\Libraries;

use Config\DumpExport;

/**
 * Runs vendor CLI dump tools with credentials from session auth (no shell interpolation).
 */
class CliDumpExporter
{
    public function __construct(private DumpExport $config)
    {
    }

    /**
     * @param array<string, mixed>   $auth   Session DB config (hostname, port, username, password, database, DBDriver, schema?)
     * @param list<string>           $tables Selected table names (unqualified); empty = full DB where supported
     * @param array<string, mixed>   $opts   Options from readNativeDumpOptionsFromRequest()
     *
     * @return array{ok: true, output: string, binary: string}|array{ok: false, error: string, binary?: string, stderr?: string, exit_code?: int}
     */
    public function run(array $auth, array $tables, array $opts): array
    {
        if (! $this->config->enabled) {
            return ['ok' => false, 'error' => 'Native dump is disabled in app/Config/DumpExport.php ($enabled = false).'];
        }
        if (! $this->procOpenAvailable()) {
            return ['ok' => false, 'error' => 'PHP proc_open is disabled or unavailable; native dump cannot run.'];
        }

        $driver = (string) ($auth['DBDriver'] ?? '');

        return match ($driver) {
            'Postgre' => $this->runPgDump($auth, $tables, $opts),
            'MySQLi'  => $this->runMysqlDump($auth, $tables, $opts),
            'SQLite3' => $this->runSqliteDump($auth, $opts),
            default   => ['ok' => false, 'error' => 'Native CLI dump is only available for PostgreSQL, MySQL/MariaDB, and SQLite.'],
        };
    }

    public function resolveBinary(?string $configured, string $basename): ?string
    {
        if ($configured !== null && $configured !== '' && is_file($configured) && is_executable($configured)) {
            return $configured;
        }
        $candidates = [$basename];
        if (PHP_OS_FAMILY === 'Windows') {
            $candidates[] = $basename . '.exe';
        }
        foreach ($candidates as $name) {
            $found = $this->findExecutableInPath($name);
            if ($found !== null) {
                return $found;
            }
        }
        $dirs = ['/usr/bin', '/usr/local/bin', '/opt/homebrew/bin', 'C:\\Program Files\\PostgreSQL\\16\\bin', 'C:\\Program Files\\PostgreSQL\\15\\bin', 'C:\\Program Files\\PostgreSQL\\14\\bin', 'C:\\xampp\\mysql\\bin', 'C:\\xampp\\sqlite'];
        foreach ($dirs as $dir) {
            foreach ($candidates as $name) {
                $p = $dir . DIRECTORY_SEPARATOR . $name;
                if (is_file($p) && is_executable($p)) {
                    return $p;
                }
            }
        }

        return null;
    }

    private function procOpenAvailable(): bool
    {
        if (! function_exists('proc_open')) {
            return false;
        }
        $df = ini_get('disable_functions');
        if (! is_string($df) || $df === '') {
            return true;
        }

        foreach (array_map('trim', explode(',', $df)) as $fn) {
            if (strtolower($fn) === 'proc_open') {
                return false;
            }
        }

        return true;
    }

    private function findExecutableInPath(string $name): ?string
    {
        $path = getenv('PATH');
        if (! is_string($path) || $path === '') {
            return null;
        }
        $sep = PHP_OS_FAMILY === 'Windows' ? ';' : ':';
        foreach (explode($sep, $path) as $dir) {
            $dir = trim($dir);
            if ($dir === '') {
                continue;
            }
            $p = $dir . DIRECTORY_SEPARATOR . $name;
            if (is_file($p) && is_executable($p)) {
                return $p;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $auth
     * @param list<string>         $tables
     * @param array<string, mixed> $opts
     *
     * @return array{ok: true, output: string, binary: string}|array{ok: false, error: string, binary?: string, stderr?: string, exit_code?: int}
     */
    private function runPgDump(array $auth, array $tables, array $opts): array
    {
        $bin = $this->resolveBinary($this->config->pgDumpPath !== '' ? $this->config->pgDumpPath : null, 'pg_dump');
        if ($bin === null) {
            return ['ok' => false, 'error' => 'pg_dump executable not found. Install PostgreSQL client tools or set $pgDumpPath in app/Config/DumpExport.php.'];
        }

        $host = (string) ($auth['hostname'] ?? '127.0.0.1');
        $port = (int) ($auth['port'] ?? 5432);
        $user = (string) ($auth['username'] ?? '');
        $db   = (string) ($auth['database'] ?? '');
        $pass = (string) ($auth['password'] ?? '');
        if ($db === '' || $user === '') {
            return ['ok' => false, 'error' => 'Database and username are required for pg_dump.'];
        }

        $schema = trim((string) ($auth['schema'] ?? 'public'));
        if ($schema === '') {
            $schema = 'public';
        }

        $cmd = [$bin, '--format=p', '--encoding=UTF8'];
        if (! empty($opts['pg_no_owner'])) {
            $cmd[] = '--no-owner';
        }
        if (! empty($opts['pg_no_acl'])) {
            $cmd[] = '--no-acl';
        }
        if (! empty($opts['dump_column_inserts'])) {
            $cmd[] = '--column-inserts';
        }
        if (! empty($opts['dump_schema_only'])) {
            $cmd[] = '--schema-only';
        } else        if (! empty($opts['dump_data_only'])) {
            $cmd[] = '--data-only';
        }

        $cmd[] = '-h';
        $cmd[] = $host;
        $cmd[] = '-p';
        $cmd[] = (string) $port;
        $cmd[] = '-U';
        $cmd[] = $user;
        $cmd[] = '-d';
        $cmd[] = $db;

        foreach ($tables as $t) {
            $t = trim($t);
            if ($t === '' || ! preg_match('/^[A-Za-z0-9_]+$/', $t)) {
                continue;
            }
            $cmd[] = '-t';
            $cmd[] = $schema . '.' . $t;
        }

        $env                   = $this->inheritEnvironment();
        $env['PGPASSWORD']     = $pass;
        $env['PGCLIENTENCODING'] = 'UTF8';

        return $this->spawnCapture($cmd, $env, $bin);
    }

    /**
     * @param array<string, mixed> $auth
     * @param list<string>         $tables
     * @param array<string, mixed> $opts
     *
     * @return array{ok: true, output: string, binary: string}|array{ok: false, error: string, binary?: string, stderr?: string, exit_code?: int}
     */
    private function runMysqlDump(array $auth, array $tables, array $opts): array
    {
        $bin = $this->resolveBinary($this->config->mysqlDumpPath !== '' ? $this->config->mysqlDumpPath : null, 'mysqldump');
        if ($bin === null) {
            return ['ok' => false, 'error' => 'mysqldump executable not found. Install MySQL client tools or set $mysqlDumpPath in app/Config/DumpExport.php.'];
        }

        $host = (string) ($auth['hostname'] ?? '127.0.0.1');
        $port = (int) ($auth['port'] ?? 3306);
        $user = (string) ($auth['username'] ?? '');
        $db   = (string) ($auth['database'] ?? '');
        $pass = (string) ($auth['password'] ?? '');
        if ($db === '' || $user === '') {
            return ['ok' => false, 'error' => 'Database and username are required for mysqldump.'];
        }

        $cnf = $this->writeMysqlDefaultsFile($host, $port, $user, $pass);
        if ($cnf === null) {
            return ['ok' => false, 'error' => 'Could not write temporary defaults file for mysqldump.'];
        }

        try {
            $cmd = [$bin, '--defaults-extra-file=' . $cnf, '--default-character-set=utf8mb4'];
            if (! empty($opts['dump_single_transaction'])) {
                $cmd[] = '--single-transaction';
            }
            if (! empty($opts['dump_routines'])) {
                $cmd[] = '--routines';
            }
            if (! empty($opts['dump_triggers'])) {
                $cmd[] = '--triggers';
            }
            if (! empty($opts['dump_events'])) {
                $cmd[] = '--events';
            }
            if (! empty($opts['dump_hex_blob'])) {
                $cmd[] = '--hex-blob';
            }
            if (! empty($opts['dump_complete_insert'])) {
                $cmd[] = '--complete-insert';
            }
            if (! empty($opts['dump_skip_extended_insert'])) {
                $cmd[] = '--skip-extended-insert';
            }
            if (! empty($opts['dump_skip_comments'])) {
                $cmd[] = '--skip-comments';
            }
            if (! empty($opts['dump_schema_only'])) {
                $cmd[] = '--no-data';
            } elseif (! empty($opts['dump_data_only'])) {
                $cmd[] = '--no-create-info';
            }

            $cmd[] = $db;
            foreach ($tables as $t) {
                $t = trim($t);
                if ($t === '' || ! preg_match('/^[A-Za-z0-9_]+$/', $t)) {
                    continue;
                }
                $cmd[] = $t;
            }

            return $this->spawnCapture($cmd, null, $bin);
        } finally {
            @unlink($cnf);
        }
    }

    /**
     * @param array<string, mixed> $auth
     * @param array<string, mixed> $opts
     *
     * @return array{ok: true, output: string, binary: string}|array{ok: false, error: string, binary?: string, stderr?: string, exit_code?: int}
     */
    private function runSqliteDump(array $auth, array $opts): array
    {
        $bin = $this->resolveBinary($this->config->sqlite3Path !== '' ? $this->config->sqlite3Path : null, 'sqlite3');
        if ($bin === null) {
            return ['ok' => false, 'error' => 'sqlite3 executable not found. Install SQLite CLI or set $sqlite3Path in app/Config/DumpExport.php.'];
        }

        $path = (string) ($auth['database'] ?? '');
        if ($path === '' || ! is_readable($path)) {
            return ['ok' => false, 'error' => 'SQLite database file is missing or not readable for sqlite3 .dump.'];
        }

        $cmd = [$bin, $path, '.dump'];

        return $this->spawnCapture($cmd, null, $bin);
    }

    /**
     * @return array<string, string>
     */
    private function inheritEnvironment(): array
    {
        $out = [];
        foreach ($_SERVER as $k => $v) {
            if (is_string($v) && is_string($k) && $k !== '') {
                $out[$k] = $v;
            }
        }

        return $out;
    }

    private function writeMysqlDefaultsFile(string $host, int $port, string $user, string $pass): ?string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pysqldump_');
        if ($tmp === false) {
            return null;
        }
        $ini = "[client]\n"
            . 'host=' . $this->iniLineValue($host) . "\n"
            . 'port=' . $port . "\n"
            . 'user=' . $this->iniLineValue($user) . "\n"
            . 'password=' . $this->iniLineValue($pass) . "\n";
        if (file_put_contents($tmp, $ini, LOCK_EX) === false) {
            @unlink($tmp);

            return null;
        }
        @chmod($tmp, 0600);

        return $tmp;
    }

    private function iniLineValue(string $s): string
    {
        if ($s === '') {
            return '""';
        }
        if (strpbrk($s, " \t\n\r\"'#;=") !== false) {
            return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $s) . '"';
        }

        return $s;
    }

    /**
     * @param list<string>               $cmd
     * @param array<string, string>|null $env null = inherit current environment
     *
     * @return array{ok: true, output: string, binary: string}|array{ok: false, error: string, binary: string, stderr?: string, exit_code?: int}
     */
    private function spawnCapture(array $cmd, ?array $env, string $binaryLabel): array
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $proc = @proc_open($cmd, $descriptors, $pipes, null, $env, ['bypass_shell' => true]);
        if (! is_resource($proc)) {
            return ['ok' => false, 'error' => 'Could not start dump process.', 'binary' => $binaryLabel];
        }
        fclose($pipes[0]);

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        $maxOut  = max(1024, $this->config->maxOutputBytes);
        $timeout = max(1, $this->config->timeoutSeconds);
        $deadline = microtime(true) + $timeout;

        while (true) {
            if (microtime(true) > $deadline) {
                proc_terminate($proc, 9);
                proc_close($proc);

                return ['ok' => false, 'error' => 'Dump timed out after ' . $timeout . ' seconds.', 'binary' => $binaryLabel, 'stderr' => $stderr];
            }
            $read = [$pipes[1], $pipes[2]];
            $w = null;
            $e = null;
            $n = @stream_select($read, $w, $e, 1);
            if ($n === false) {
                break;
            }
            foreach ($read as $pipe) {
                $chunk = stream_get_contents($pipe, 65536);
                if ($chunk === false || $chunk === '') {
                    continue;
                }
                if ($pipe === $pipes[1]) {
                    $stdout .= $chunk;
                    if (strlen($stdout) > $maxOut) {
                        proc_terminate($proc, 9);
                        proc_close($proc);

                        return ['ok' => false, 'error' => 'Dump output exceeded max size (' . $maxOut . ' bytes). Raise $maxOutputBytes in DumpExport config or narrow tables.', 'binary' => $binaryLabel];
                    }
                } else {
                    $stderr .= $chunk;
                }
            }
            $status = proc_get_status($proc);
            if (! $status['running']) {
                break;
            }
        }

        while (($chunk = stream_get_contents($pipes[1], 65536)) !== false && $chunk !== '') {
            $stdout .= $chunk;
            if (strlen($stdout) > $maxOut) {
                proc_terminate($proc, 9);
                proc_close($proc);

                return ['ok' => false, 'error' => 'Dump output exceeded max size (' . $maxOut . ' bytes).', 'binary' => $binaryLabel];
            }
        }
        while (($chunk = stream_get_contents($pipes[2], 65536)) !== false && $chunk !== '') {
            $stderr .= $chunk;
        }

        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);

        if ($code !== 0) {
            return [
                'ok'         => false,
                'error'      => 'Dump process exited with code ' . $code . '.',
                'binary'     => $binaryLabel,
                'stderr'     => $stderr,
                'exit_code'  => $code,
            ];
        }

        return ['ok' => true, 'output' => $stdout, 'binary' => $binaryLabel];
    }
}
