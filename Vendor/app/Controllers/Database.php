<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\CliDumpExporter;
use App\Libraries\DatabaseConfigWriter;
use App\Models\DatabaseAdminModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database as DatabaseConfig;
use Config\DumpExport;
use Psr\Log\LoggerInterface;
use Throwable;

class Database extends BaseController
{
    private const SESSION_KEY = 'db_admin_auth';

    /** @var list<string> */
    private const TABLE_SEARCH_OPS = ['eq', 'ne', 'lt', 'gt', 'lte', 'gte', 'contains', 'null', 'nnull'];

    protected DatabaseAdminModel $admin;

    private ?CliDumpExporter $cliDumpExporter = null;

    /**
     * @var array<string, int>
     */
    private array $defaultPorts = [
        'MySQLi'  => 3306,
        'Postgre' => 5432,
        'SQLSRV'  => 1433,
        'SQLite3' => 0,
    ];

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->admin = model(DatabaseAdminModel::class);
    }

    private function cliDumper(): CliDumpExporter
    {
        return $this->cliDumpExporter ??= new CliDumpExporter(config(DumpExport::class));
    }

    public function index(): string|RedirectResponse
    {
        $auth = $this->sessionAuth();
        if ($auth === null) {
            return redirect()->to(site_url('database/login'));
        }
        if (($auth['DBDriver'] ?? '') === 'SQLite3') {
            $dbPath = (string) ($auth['database'] ?? '');
            if ($dbPath !== '' && ($auth['_sqlite_catalog_path'] ?? '') === '') {
                $auth['_sqlite_catalog_path'] = $dbPath;
                session()->set(self::SESSION_KEY, $auth);
            }
        }
        $ctx = $this->buildCtxQuery();
        $catalog        = $this->resolveDatabaseCatalog($auth);
        $dbNames        = $catalog['names'];
        $dbCatalogErr   = $catalog['error'];
        $currentDb = (string) ($auth['database'] ?? '');
        $dbMgmtSupported = $this->supportsDatabaseManagement($auth);

        $error     = null;
        $rows      = [];
        $tables    = [];
        $tableName = '';
        $totalRows = 0;
        [$page, $perPage] = $this->readBrowsePagination();
        $pkColumns = [];

        if ($currentDb === '') {
            return view('database/index', [
                'auth'              => $auth,
                'ctxQuery'          => $ctx,
                'dbNames'           => $dbNames,
                'dbCatalogError'    => $dbCatalogErr,
                'currentDb'         => '',
                'dbMgmtSupported'   => $dbMgmtSupported,
                'tables'            => [],
                'tableName'         => '',
                'rows'              => [],
                'error'             => null,
                'totalRows'         => 0,
                'page'              => 1,
                'perPage'           => 50,
                'pkColumns'         => [],
                'activeNav'         => 'browse',
            ]);
        }

        $legacyTable = trim($this->scalarGetCaseInsensitive('table'));
        if ($legacyTable !== '') {
            return redirect()->to($this->browseTableUrl($legacyTable, $ctx));
        }

        try {
            $this->withDb($auth, function (BaseConnection $db) use (&$tables, &$rows, &$totalRows, &$pkColumns, $tableName, $page, $perPage): void {
                $tables = $this->admin->listTables($db);
                if ($tableName === '' || ! in_array($tableName, $tables, true)) {
                    return;
                }
                $totalRows = $this->admin->countRows($db, $tableName);
                $offset    = ($page - 1) * $perPage;
                $rows      = $this->admin->browseRows($db, $tableName, $perPage, $offset);
                $pkColumns = $this->admin->getPrimaryKeyColumns($db, $tableName);
            });
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        return view('database/index', [
            'auth'              => $auth,
            'ctxQuery'          => $ctx,
            'dbNames'           => $dbNames,
            'dbCatalogError'    => null,
            'currentDb'         => $currentDb,
            'dbMgmtSupported'   => $dbMgmtSupported,
            'tables'            => $tables,
            'tableName'         => $tableName,
            'rows'              => $rows,
            'error'             => $error,
            'totalRows'         => $totalRows,
            'page'              => $page,
            'perPage'           => $perPage,
            'pkColumns'         => $pkColumns,
            'activeNav'         => 'browse',
        ]);
    }

    /**
     * Browse rows for one table (canonical URL: database/table/{name}/browse).
     */
    public function tableBrowse(string $table): string|RedirectResponse
    {
        $auth = $this->sessionAuth();
        if ($auth === null) {
            return redirect()->to(site_url('database/login'));
        }
        if (($auth['DBDriver'] ?? '') === 'SQLite3') {
            $dbPath = (string) ($auth['database'] ?? '');
            if ($dbPath !== '' && ($auth['_sqlite_catalog_path'] ?? '') === '') {
                $auth['_sqlite_catalog_path'] = $dbPath;
                session()->set(self::SESSION_KEY, $auth);
            }
        }
        if (($redir = $this->redirectIfNoDatabase($auth)) !== null) {
            return $redir;
        }

        $ctx             = $this->buildCtxQuery();
        $catalog         = $this->resolveDatabaseCatalog($auth);
        $dbNames         = $catalog['names'];
        $dbCatalogErr    = $catalog['error'];
        $currentDb       = (string) ($auth['database'] ?? '');
        $dbMgmtSupported = $this->supportsDatabaseManagement($auth);

        $tableName = $table;
        $error     = null;
        $rows      = [];
        $tables    = [];
        $totalRows = 0;
        [$page, $perPage] = $this->readBrowsePagination();
        $pkColumns = [];

        try {
            $this->withDb($auth, function (BaseConnection $db) use (&$tables, &$rows, &$totalRows, &$pkColumns, $tableName, $page, $perPage): void {
                $tables = $this->admin->listTables($db);
                if ($tableName === '' || ! in_array($tableName, $tables, true)) {
                    return;
                }
                $totalRows = $this->admin->countRows($db, $tableName);
                $offset    = ($page - 1) * $perPage;
                $rows      = $this->admin->browseRows($db, $tableName, $perPage, $offset);
                $pkColumns = $this->admin->getPrimaryKeyColumns($db, $tableName);
            });
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        return view('database/index', [
            'auth'              => $auth,
            'ctxQuery'          => $ctx,
            'dbNames'           => $dbNames,
            'dbCatalogError'    => null,
            'currentDb'         => $currentDb,
            'dbMgmtSupported'   => $dbMgmtSupported,
            'tables'            => $tables,
            'tableName'         => $tableName,
            'rows'              => $rows,
            'error'             => $error,
            'totalRows'         => $totalRows,
            'page'              => $page,
            'perPage'           => $perPage,
            'pkColumns'         => $pkColumns,
            'activeNav'         => 'browse',
        ]);
    }

    public function tableSearch(string $table): string|RedirectResponse
    {
        $auth = $this->sessionAuth();
        if ($auth === null) {
            return redirect()->to(site_url('database/login'));
        }
        if (($redir = $this->redirectIfNoDatabase($auth)) !== null) {
            return $redir;
        }
        $ctx     = $this->buildCtxQuery();
        $dbNames = $this->listDatabaseNames($auth);
        $tables  = [];
        $meta    = [];
        $error   = null;

        try {
            $this->withDb($auth, function (BaseConnection $db) use ($table, &$tables, &$meta): void {
                $tables = $this->admin->listTables($db);
                $this->assertTableList($table, $tables);
                $meta = $this->admin->getFieldData($db, $table);
            });
        } catch (PageNotFoundException $e) {
            throw $e;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        $allowedCols = $this->columnNamesFromMeta($meta);

        if (strtoupper($this->request->getMethod()) === 'POST' && $error === null) {
            $built = $this->parseSearchCriteriaFromPost($allowedCols);
            if ($built === []) {
                session()->setFlashdata('database_flash', 'Choose at least one column and operator to search.');

                return redirect()->to(
                    site_url('database/table/' . rawurlencode($table) . '/search')
                    . ($ctx !== [] ? ('?' . http_build_query(array_diff_key($ctx, ['sq' => '']))) : ''),
                );
            }
            $ctxOut         = $this->buildCtxQuery();
            $ctxOut['sq']   = $this->packTableSearchConditions($built);
            $ctxOut['page'] = '1';

            return redirect()->to(site_url('database/table/' . rawurlencode($table) . '/search') . '?' . http_build_query($ctxOut));
        }

        $conditions = [];
        $sq         = (string) ($ctx['sq'] ?? '');
        if ($sq !== '' && $error === null) {
            $conditions = $this->unpackTableSearchConditions($sq, $allowedCols);
        }

        [$page, $perPage] = $this->readBrowsePagination();
        $rows      = [];
        $totalRows = 0;
        $pkColumns = [];

        if ($conditions !== [] && $error === null) {
            try {
                $this->withDb($auth, function (BaseConnection $db) use ($table, $conditions, $page, $perPage, &$rows, &$totalRows, &$pkColumns): void {
                    $totalRows = $this->admin->countSearchRows($db, $table, $conditions);
                    $offset    = ($page - 1) * $perPage;
                    $rows      = $this->admin->browseSearchRows($db, $table, $conditions, $perPage, $offset);
                    $pkColumns = $this->admin->getPrimaryKeyColumns($db, $table);
                });
            } catch (Throwable $e) {
                $error     = $e->getMessage();
                $rows      = [];
                $totalRows = 0;
            }
        }

        $searchBase = site_url('database/table/' . rawurlencode($table) . '/search');

        return $this->workspaceView([
            'pageTitle'        => 'Search',
            'auth'             => $auth,
            'dbNames'          => $dbNames,
            'currentDb'        => (string) ($auth['database'] ?? ''),
            'ctxQuery'         => $ctx,
            'tables'           => $tables,
            'tableName'        => $table,
            'tableMeta'        => $meta,
            'error'            => $error,
            'activeNav'        => 'search',
            'workspacePanel'   => 'search',
            'searchConditions' => $conditions,
            'searchRan'        => $conditions !== [] && $error === null,
            'rows'             => $rows,
            'totalRows'        => $totalRows,
            'page'             => $page,
            'perPage'          => $perPage,
            'pkColumns'        => $pkColumns,
            'paginationBase'   => $searchBase,
        ]);
    }

    public function tableOperations(string $table): string|RedirectResponse
    {
        $auth = $this->sessionAuth();
        if ($auth === null) {
            return redirect()->to(site_url('database/login'));
        }
        if (($redir = $this->redirectIfNoDatabase($auth)) !== null) {
            return $redir;
        }
        $ctx     = $this->buildCtxQuery();
        $dbNames = $this->listDatabaseNames($auth);
        $tables  = [];
        $error   = null;

        try {
            $this->withDb($auth, function (BaseConnection $db) use ($table, &$tables): void {
                $tables = $this->admin->listTables($db);
                $this->assertTableList($table, $tables);
            });
        } catch (PageNotFoundException $e) {
            throw $e;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        if (strtoupper($this->request->getMethod()) === 'POST' && $error === null) {
            $op = strtolower($this->scalarPostCaseInsensitive('op'));
            if ($op === 'truncate') {
                $confirm = $this->scalarPostCaseInsensitive('confirm_truncate');
                if ($confirm !== $table) {
                    $error = 'To empty the table, type the table name in the confirmation field.';
                } else {
                    $result = null;
                    try {
                        $this->withDb($auth, function (BaseConnection $db) use ($table, &$result): void {
                            $result = $this->admin->truncateTable($db, $table);
                        });
                    } catch (Throwable $e) {
                        $result = $e->getMessage();
                    }
                    if ($result === true) {
                        session()->setFlashdata('database_flash', 'Table emptied (all rows removed).');

                        return redirect()->to($this->browseTableUrl($table, $ctx));
                    }
                    $error = is_string($result) ? $result : 'Truncate failed.';
                }
            } elseif ($op === 'rename') {
                $newName = trim($this->scalarPostCaseInsensitive('new_name'));
                if (! $this->isSqlIdentifier($newName)) {
                    $error = 'New table name must be letters, digits, and underscores only.';
                } elseif (in_array($newName, $tables, true)) {
                    $error = 'A table with that name already exists.';
                } elseif ($newName === $table) {
                    $error = 'Choose a different name than the current table.';
                } else {
                    $result = null;
                    try {
                        $this->withDb($auth, function (BaseConnection $db) use ($table, $newName, &$result): void {
                            $result = $this->admin->renameTable($db, $table, $newName);
                        });
                    } catch (Throwable $e) {
                        $result = $e->getMessage();
                    }
                    if ($result === true) {
                        session()->setFlashdata('database_flash', 'Table renamed to ' . $newName . '.');

                        return redirect()->to(site_url('database/table/' . rawurlencode($newName) . '/structure') . ($ctx !== [] ? ('?' . http_build_query(array_diff_key($ctx, ['sq' => '']))) : ''));
                    }
                    $error = is_string($result) ? $result : 'Rename failed.';
                }
            } elseif ($op === 'copy') {
                $copyName = trim($this->scalarPostCaseInsensitive('copy_name'));
                if (! $this->isSqlIdentifier($copyName)) {
                    $error = 'Copy table name must be letters, digits, and underscores only.';
                } elseif (in_array($copyName, $tables, true)) {
                    $error = 'A table with that name already exists.';
                } else {
                    $result = null;
                    try {
                        $this->withDb($auth, function (BaseConnection $db) use ($table, $copyName, &$result): void {
                            $result = $this->admin->copyTable($db, $table, $copyName);
                        });
                    } catch (Throwable $e) {
                        $result = $e->getMessage();
                    }
                    if ($result === true) {
                        session()->setFlashdata('database_flash', 'Table copied to ' . $copyName . '.');

                        return redirect()->to(site_url('database/table/' . rawurlencode($copyName) . '/structure') . ($ctx !== [] ? ('?' . http_build_query(array_diff_key($ctx, ['sq' => '']))) : ''));
                    }
                    $error = is_string($result) ? $result : 'Copy failed.';
                }
            } else {
                $error = 'Unknown operation.';
            }
        }

        return $this->workspaceView([
            'pageTitle'      => 'Operations',
            'auth'           => $auth,
            'dbNames'        => $dbNames,
            'currentDb'      => (string) ($auth['database'] ?? ''),
            'ctxQuery'       => $ctx,
            'tables'         => $tables,
            'tableName'      => $table,
            'error'          => $error,
            'activeNav'      => 'operations',
            'workspacePanel' => 'operations',
        ]);
    }

    public function sql(): string|RedirectResponse
    {
        $auth = $this->sessionAuth();
        if ($auth === null) {
            return redirect()->to(site_url('database/login'));
        }
        if (($redir = $this->redirectIfNoDatabase($auth)) !== null) {
            return $redir;
        }
        $ctx  = $this->buildCtxQuery();
        $dbNames = $this->listDatabaseNames($auth);
        $sql  = $this->scalarPostThenGetCaseInsensitive('sql');
        $result = null;
        $error  = null;

        if (strtoupper($this->request->getMethod()) === 'POST') {
            try {
                $this->withDb($auth, function (BaseConnection $db) use ($sql, &$result): void {
                    $result = $this->admin->executeSql($db, $sql);
                });
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        $tables = [];
        try {
            $this->withDb($auth, function (BaseConnection $db) use (&$tables): void {
                $tables = $this->admin->listTables($db);
            });
        } catch (Throwable) {
            $tables = [];
        }

        return $this->workspaceView([
            'pageTitle'      => 'SQL',
            'auth'           => $auth,
            'dbNames'        => $dbNames,
            'currentDb'      => (string) ($auth['database'] ?? ''),
            'ctxQuery'       => $ctx,
            'tables'         => $tables,
            'tableName'      => '',
            'sql'            => $sql,
            'result'         => $result,
            'error'          => $error,
            'activeNav'      => 'sql',
            'workspacePanel' => 'sql',
        ]);
    }

    public function exportDatabase(): string|RedirectResponse|ResponseInterface
    {
        $auth = $this->sessionAuth();
        if ($auth === null) {
            return redirect()->to(site_url('database/login'));
        }
        if (($redir = $this->redirectIfNoDatabase($auth)) !== null) {
            return $redir;
        }
        $ctx     = $this->buildCtxQuery();
        $dbNames = $this->listDatabaseNames($auth);
        $tables  = [];
        try {
            $this->withDb($auth, function (BaseConnection $db) use (&$tables): void {
                $tables = $this->admin->listTables($db);
            });
        } catch (Throwable) {
            $tables = [];
        }

        if (strtoupper($this->request->getMethod()) === 'POST') {
            $selected = $this->request->getPost('tables');
            if (! is_array($selected)) {
                $selected = [];
            }
            $selected = array_values(
                array_unique(
                    array_filter(
                        array_map(static fn ($t): string => trim((string) $t), $selected),
                        fn (string $t): bool => $t !== '' && $this->isSqlIdentifier($t),
                    ),
                ),
            );
            $allowedSet = array_flip($tables);
            $selected   = array_values(array_filter($selected, static fn (string $t): bool => isset($allowedSet[$t])));

            if ($selected === []) {
                session()->setFlashdata('database_flash', 'Select at least one table to export.');

                return redirect()->to(site_url('database/export') . ($ctx !== [] ? ('?' . http_build_query($ctx)) : ''));
            }

            $driver   = (string) ($auth['DBDriver'] ?? '');
            $format   = $this->readExportFormatFromRequest();
            $sqlOpts  = $this->readSqlExportOptionsFromRequest($driver, count($selected));
            $csvMax   = max(1, min(50000, (int) $this->scalarPostThenGetCaseInsensitive('csv_max_rows') ?: 10000));
            $multiSql = ! empty($this->scalarPostThenGetCaseInsensitive('sql_multi_separate_files'));

            if (count($selected) === 1) {
                return $this->tableExportResponse($auth, $selected[0], $ctx, $format, $sqlOpts, $csvMax);
            }

            if ($format === 'native') {
                @set_time_limit(0);
                $nativeOpts = $this->readNativeDumpOptionsFromRequest();
                $result     = $this->cliDumper()->run($auth, $selected, $nativeOpts);
                if (! ($result['ok'] ?? false)) {
                    $msg = (string) ($result['error'] ?? 'Native dump failed.');
                    if (! empty($result['stderr'])) {
                        $msg .= ' ' . substr((string) $result['stderr'], 0, 800);
                    }
                    session()->setFlashdata('database_flash', $msg);

                    return redirect()->to(site_url('database/export') . ($ctx !== [] ? ('?' . http_build_query($ctx)) : ''));
                }

                return $this->respondSqlExportPayload(
                    (string) ($result['output'] ?? ''),
                    'native_dump_' . gmdate('Y-m-d_His') . 'Z.sql',
                    $nativeOpts,
                );
            }

            if ($format === 'sql' && $multiSql && class_exists(\ZipArchive::class)) {
                $zipPath = tempnam(sys_get_temp_dir(), 'pysex');
                if ($zipPath === false) {
                    session()->setFlashdata('database_flash', 'Could not create a temporary file for export.');

                    return redirect()->to(site_url('database/export') . ($ctx !== [] ? ('?' . http_build_query($ctx)) : ''));
                }
                unlink($zipPath);
                $zipPath .= '.zip';
                try {
                    $this->withDb($auth, function (BaseConnection $db) use ($selected, $sqlOpts, $zipPath): void {
                        $zip = new \ZipArchive();
                        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                            throw new \RuntimeException('Could not open zip archive.');
                        }
                        try {
                            foreach ($selected as $t) {
                                $sql = $this->admin->exportTableSql($db, $t, $sqlOpts);
                                $fn  = (preg_replace('/[^a-zA-Z0-9_-]+/', '_', $t) ?: 'table') . '.sql';
                                $zip->addFromString($fn, $sql);
                            }
                        } finally {
                            $zip->close();
                        }
                    });
                } catch (Throwable $e) {
                    @unlink($zipPath);
                    session()->setFlashdata('database_flash', 'Export failed: ' . $e->getMessage());

                    return redirect()->to(site_url('database/export') . ($ctx !== [] ? ('?' . http_build_query($ctx)) : ''));
                }
                $binary = is_readable($zipPath) ? (string) file_get_contents($zipPath) : '';
                @unlink($zipPath);
                if ($binary === '') {
                    session()->setFlashdata('database_flash', 'Export produced an empty archive.');

                    return redirect()->to(site_url('database/export') . ($ctx !== [] ? ('?' . http_build_query($ctx)) : ''));
                }

                return $this->response->download('tables_sql_export_' . gmdate('Y-m-d_His') . 'Z.zip', $binary);
            }

            if ($format === 'sql') {
                $sqlBody = '';
                try {
                    $this->withDb($auth, function (BaseConnection $db) use ($selected, $sqlOpts, &$sqlBody): void {
                        foreach ($selected as $t) {
                            $sqlBody .= '-- --------------------------------------------------------' . "\n";
                            $sqlBody .= '-- Table ' . $t . "\n";
                            $sqlBody .= '-- --------------------------------------------------------' . "\n\n";
                            $sqlBody .= $this->admin->exportTableSql($db, $t, $sqlOpts);
                            $sqlBody .= "\n\n";
                        }
                    });
                } catch (Throwable $e) {
                    session()->setFlashdata('database_flash', 'SQL export failed: ' . $e->getMessage());

                    return redirect()->to(site_url('database/export') . ($ctx !== [] ? ('?' . http_build_query($ctx)) : ''));
                }

                return $this->respondSqlExportPayload($sqlBody, 'database_export_' . gmdate('Y-m-d_His') . 'Z.sql', $sqlOpts);
            }

            if (! class_exists(\ZipArchive::class)) {
                session()->setFlashdata(
                    'database_flash',
                    'Exporting multiple tables as CSV requires the PHP zip extension (php_zip), or choose SQL format for a single combined .sql file.',
                );

                return redirect()->to(site_url('database/export') . ($ctx !== [] ? ('?' . http_build_query($ctx)) : ''));
            }

            $zipPath = tempnam(sys_get_temp_dir(), 'pysex');
            if ($zipPath === false) {
                session()->setFlashdata('database_flash', 'Could not create a temporary file for export.');

                return redirect()->to(site_url('database/export') . ($ctx !== [] ? ('?' . http_build_query($ctx)) : ''));
            }
            unlink($zipPath);
            $zipPath .= '.zip';

            try {
                $this->withDb($auth, function (BaseConnection $db) use ($selected, $zipPath, $csvMax): void {
                    $zip = new \ZipArchive();
                    if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                        throw new \RuntimeException('Could not open zip archive.');
                    }
                    try {
                        foreach ($selected as $t) {
                            $csv = $this->tableCsvString($db, $t, $csvMax);
                            $fn  = (preg_replace('/[^a-zA-Z0-9_-]+/', '_', $t) ?: 'table') . '.csv';
                            $zip->addFromString($fn, $csv);
                        }
                    } finally {
                        $zip->close();
                    }
                });
            } catch (Throwable $e) {
                @unlink($zipPath);
                session()->setFlashdata('database_flash', 'Export failed: ' . $e->getMessage());

                return redirect()->to(site_url('database/export') . ($ctx !== [] ? ('?' . http_build_query($ctx)) : ''));
            }

            $binary = is_readable($zipPath) ? (string) file_get_contents($zipPath) : '';
            @unlink($zipPath);
            if ($binary === '') {
                session()->setFlashdata('database_flash', 'Export produced an empty archive.');

                return redirect()->to(site_url('database/export') . ($ctx !== [] ? ('?' . http_build_query($ctx)) : ''));
            }

            $zipName = 'tables_export_' . gmdate('Y-m-d_His') . 'Z.zip';

            return $this->response->download($zipName, $binary);
        }

        return $this->workspaceView([
            'pageTitle'        => 'Export',
            'auth'             => $auth,
            'dbNames'          => $dbNames,
            'currentDb'        => (string) ($auth['database'] ?? ''),
            'ctxQuery'         => $ctx,
            'tables'           => $tables,
            'tableName'        => '',
            'activeNav'        => 'browse',
            'workspacePanel'   => 'export_db',
            'exportDriver'     => (string) ($auth['DBDriver'] ?? ''),
        ]);
    }

    public function import(): string|RedirectResponse
    {
        $auth = $this->sessionAuth();
        if ($auth === null) {
            return redirect()->to(site_url('database/login'));
        }
        if (($redir = $this->redirectIfNoDatabase($auth)) !== null) {
            return $redir;
        }
        $ctx      = $this->buildCtxQuery();
        $dbNames  = $this->listDatabaseNames($auth);
        $tables   = [];
        $error    = null;
        $message  = null;
        $sqlDraft = $this->scalarPostCaseInsensitive('import_sql');

        try {
            $this->withDb($auth, function (BaseConnection $db) use (&$tables): void {
                $tables = $this->admin->listTables($db);
            });
        } catch (Throwable) {
            $tables = [];
        }

        if (strtoupper($this->request->getMethod()) === 'POST') {
            $bundle = $sqlDraft;
            $file   = $this->request->getFile('sql_file');
            if ($file !== null && $file->isValid() && ! $file->hasMoved()) {
                $tmp = $file->getTempName();
                if (is_string($tmp) && $tmp !== '' && is_readable($tmp)) {
                    $extra = (string) file_get_contents($tmp);
                    if (strlen($extra) > 2_000_000) {
                        $error = 'SQL file is too large (max 2 MB).';
                    } else {
                        $bundle = trim($bundle . "\n\n" . $extra);
                    }
                }
            }

            if ($error === null && trim($bundle) === '') {
                $error = 'Paste SQL or upload a .sql file.';
            }

            if ($error === null) {
                $parts = preg_split('/;\s*\R?/', str_replace("\r\n", "\n", $bundle)) ?: [];
                $ran   = 0;
                $cap   = 500;
                $last = null;
                foreach ($parts as $stmt) {
                    $stmt = trim((string) $stmt);
                    if ($stmt === '' || str_starts_with($stmt, '--')) {
                        continue;
                    }
                    if ($ran >= $cap) {
                        $error = 'Stopped after ' . $cap . ' statements (safety limit).';

                        break;
                    }
                    try {
                        $this->withDb($auth, function (BaseConnection $db) use ($stmt, &$last): void {
                            $last = $this->admin->executeSql($db, $stmt);
                        });
                    } catch (Throwable $e) {
                        $error = $e->getMessage();

                        break;
                    }
                    if (! is_array($last)) {
                        $error = 'Unexpected result.';

                        break;
                    }
                    if (($last['type'] ?? '') === 'error') {
                        $error = (string) ($last['error'] ?? 'Statement failed.');

                        break;
                    }
                    $ran++;
                }
                if ($error === null && $ran === 0) {
                    $error = 'No executable statements found (semicolon-separated).';
                }
                if ($error === null) {
                    $message = 'Executed ' . $ran . ' statement(s).';
                    $sqlDraft = '';
                }
            }
        }

        return $this->workspaceView([
            'pageTitle'        => 'Import',
            'auth'             => $auth,
            'dbNames'          => $dbNames,
            'currentDb'        => (string) ($auth['database'] ?? ''),
            'ctxQuery'         => $ctx,
            'tables'           => $tables,
            'tableName'        => '',
            'importSql'        => $sqlDraft,
            'error'            => $error,
            'message'          => $message,
            'activeNav'        => 'browse',
            'workspacePanel'   => 'import',
        ]);
    }

    public function createTable(): string|RedirectResponse
    {
        $auth = $this->sessionAuth();
        if ($auth === null) {
            return redirect()->to(site_url('database/login'));
        }
        if (($redir = $this->redirectIfNoDatabase($auth)) !== null) {
            return $redir;
        }
        $ctx  = $this->buildCtxQuery();
        $dbNames = $this->listDatabaseNames($auth);
        $driver  = (string) ($auth['DBDriver'] ?? 'MySQLi');
        $typeKeys = $this->admin->createTableBuilderTypeKeys($driver);

        $tableNameBuild = trim($this->scalarPostCaseInsensitive('table_name'));
        $err            = null;

        $defaultRow = [
            'name' => '', 'type' => $driver === 'Postgre' ? 'INTEGER' : ($driver === 'SQLite3' ? 'TEXT' : 'INT'),
            'length' => '', 'unsigned' => false, 'nullable' => false, 'default' => '',
            'primary' => false, 'auto_increment' => false,
        ];

        // Row count for the visual builder: quick GET (?field_count=) or hidden field on POST so submits do not reset to 15 rows.
        $builderMinRows = 15;
        if (strtoupper($this->request->getMethod()) === 'GET') {
            $quickName = trim($this->scalarGetCaseInsensitive('new_table'));
            $quickCount = max(0, (int) $this->scalarGetCaseInsensitive('field_count'));
            if ($quickName !== '' && ! $this->isSqlIdentifier($quickName)) {
                $quickName = '';
            }
            if ($quickName !== '' && $quickCount >= 1) {
                $tableNameBuild = $quickName;
                $builderMinRows = max(1, min(25, $quickCount));
            }
        }

        $builderRows = [];
        if (strtoupper($this->request->getMethod()) === 'POST') {
            $action       = $this->scalarPostCaseInsensitive('create_action');
            $postedRows   = $this->parseCreateTableBuilderRowsFromPost();
            $postedMin    = max(0, (int) $this->scalarPostCaseInsensitive('builder_min_rows'));
            $rowCount     = max(1, count($postedRows));
            if ($postedMin >= 1 && $postedMin <= 25) {
                $padTarget = max($postedMin, $rowCount);
            } else {
                // Legacy forms without hidden field, or invalid: keep at least 15 spare rows.
                $padTarget = max(15, $rowCount);
            }
            $builderMinRows = $padTarget;
            $builderRows    = $this->padBuilderRows($postedRows, $defaultRow, $padTarget);
            $tableNameBuild = trim($this->scalarPostCaseInsensitive('table_name'));

            if ($action === 'ddl') {
                $err = 'Use the SQL tab to run CREATE TABLE or other DDL. This page only builds tables from the field list below.';
            } elseif ($action === 'visual' || $action === '') {
                $orphanErr = $this->validateBuilderRowsNoOrphanOptions($postedRows);
                if ($orphanErr !== null) {
                    $err = $orphanErr;
                } elseif ($tableNameBuild === '') {
                    $err = 'Table name is required.';
                } elseif (! $this->isSqlIdentifier($tableNameBuild)) {
                    $err = 'Table name may only contain letters, digits, and underscores.';
                } elseif (! $this->hasNonEmptyBuilderColumnName($postedRows)) {
                    $err = 'Add at least one column with a name.';
                } else {
                    $created = false;
                    try {
                        $this->withDb($auth, function (BaseConnection $db) use ($tableNameBuild, $postedRows, &$err, &$created): void {
                            $built = $this->admin->buildCreateTableDdlFromColumns($db, $tableNameBuild, $postedRows);
                            if (isset($built['error'])) {
                                $err = $built['error'];

                                return;
                            }
                            $out = $this->admin->createTableFromDdl($db, $built['ddl']);
                            if ($out === true) {
                                $created = true;
                            } else {
                                $err = is_string($out) ? $out : 'CREATE TABLE failed.';
                            }
                        });
                    } catch (Throwable $e) {
                        $err = $e->getMessage();
                    }
                    if ($created && $err === null) {
                        session()->setFlashdata(
                            'database_flash',
                            'Table created: ' . $tableNameBuild,
                        );
                        $url = site_url('database');
                        if ($ctx !== []) {
                            $url .= '?' . http_build_query($ctx);
                        }

                        return redirect()->to($url);
                    }
                }
            } else {
                $err = 'Invalid form submission.';
            }
        } else {
            $builderRows = $this->padBuilderRows([], $defaultRow, $builderMinRows);
        }

        $tables = [];
        try {
            $this->withDb($auth, function (BaseConnection $db) use (&$tables): void {
                $tables = $this->admin->listTables($db);
            });
        } catch (Throwable) {
            $tables = [];
        }

        return $this->workspaceView([
            'pageTitle'        => 'Create table',
            'auth'             => $auth,
            'dbNames'          => $dbNames,
            'currentDb'        => (string) ($auth['database'] ?? ''),
            'ctxQuery'         => $ctx,
            'dbDriver'         => $driver,
            'builderTypeKeys'  => $typeKeys,
            'builderRows'      => $builderRows,
            'builderTableName' => $tableNameBuild,
            'builderMinRows'   => $builderMinRows,
            'message'          => null,
            'error'            => $err,
            'activeNav'        => 'create',
            'tableName'        => '',
            'tables'           => $tables,
            'workspacePanel'   => 'create_table',
        ]);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed>     $defaultRow
     * @return list<array<string, mixed>>
     */
    private function padBuilderRows(array $rows, array $defaultRow, int $minRows): array
    {
        $out = array_values($rows);
        $cap = 25;
        if (count($out) > $cap) {
            $out = array_slice($out, 0, $cap);
        }
        $target = max($minRows, count($out));
        while (count($out) < $target) {
            $out[] = $defaultRow;
        }

        return $out;
    }

    /**
     * @return list<array{name: string, type: string, length: string, unsigned: bool, nullable: bool, default: string, primary: bool, auto_increment: bool}>
     */
    private function parseCreateTableBuilderRowsFromPost(): array
    {
        $raw = $this->postArrayCaseInsensitive('cols');
        if (! is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }
            $out[] = [
                'name'           => trim((string) ($row['name'] ?? '')),
                'type'           => trim((string) ($row['type'] ?? '')),
                'length'         => trim((string) ($row['length'] ?? '')),
                'unsigned'       => ! empty($row['unsigned']),
                'nullable'       => ! empty($row['nullable']),
                'default'        => trim((string) ($row['default'] ?? '')),
                'primary'        => ! empty($row['primary']),
                'auto_increment' => ! empty($row['auto_increment']),
            ];
        }

        return $out;
    }

    private function isSqlIdentifier(string $name): bool
    {
        return $name !== '' && (bool) preg_match('/^[A-Za-z0-9_]+$/', $name);
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function hasNonEmptyBuilderColumnName(array $rows): bool
    {
        foreach ($rows as $row) {
            if (trim((string) ($row['name'] ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Rows with no column name must not carry type options (avoids silent ignore).
     *
     * @param list<array<string, mixed>> $rows
     */
    private function validateBuilderRowsNoOrphanOptions(array $rows): ?string
    {
        foreach ($rows as $idx => $row) {
            $n = trim((string) ($row['name'] ?? ''));
            if ($n !== '') {
                continue;
            }
            $rowNum = (int) $idx + 1;
            if (! empty($row['primary']) || ! empty($row['auto_increment']) || ! empty($row['unsigned'])) {
                return 'Rows without a column name cannot use Primary key, Auto Increment, or Unsigned. Clear those options on row ' . $rowNum . '.';
            }
            if (trim((string) ($row['default'] ?? '')) !== '') {
                return 'Rows without a column name cannot have a Default value. Clear the default on row ' . $rowNum . '.';
            }
            if (trim((string) ($row['length'] ?? '')) !== '') {
                return 'Rows without a column name cannot have a Length. Clear the length on row ' . $rowNum . '.';
            }
        }

        return null;
    }

    public function tableStructure(string $table): string|RedirectResponse
    {
        $auth = $this->sessionAuth();
        if ($auth === null) {
            return redirect()->to(site_url('database/login'));
        }
        if (($redir = $this->redirectIfNoDatabase($auth)) !== null) {
            return $redir;
        }
        $ctx  = $this->buildCtxQuery();
        $dbNames = $this->listDatabaseNames($auth);

        $tables = [];
        $meta   = [];
        $indexes = [];
        $error  = null;

        $supportsColumnAlter = false;

        try {
            $this->withDb($auth, function (BaseConnection $db) use ($table, &$tables, &$meta, &$indexes, &$supportsColumnAlter): void {
                $tables = $this->admin->listTables($db);
                $this->assertTableList($table, $tables);
                $meta    = $this->admin->getFieldData($db, $table);
                $indexes = $this->admin->listIndexes($db, $table);
                $supportsColumnAlter = $this->admin->supportsColumnAlter($db);
            });
        } catch (PageNotFoundException $e) {
            throw $e;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        return $this->workspaceView([
            'pageTitle'             => 'Structure',
            'auth'                  => $auth,
            'dbNames'               => $dbNames,
            'currentDb'             => (string) ($auth['database'] ?? ''),
            'ctxQuery'              => $ctx,
            'tables'                => $tables,
            'tableName'             => $table,
            'tableMeta'             => $meta,
            'indexes'               => $indexes,
            'error'                 => $error,
            'activeNav'             => 'structure',
            'workspacePanel'        => 'structure',
            'supportsColumnAlter'   => $supportsColumnAlter,
        ]);
    }

    public function tableColumnAdd(string $table): string|RedirectResponse
    {
        $auth = $this->sessionAuth();
        if ($auth === null) {
            return redirect()->to(site_url('database/login'));
        }
        if (($redir = $this->redirectIfNoDatabase($auth)) !== null) {
            return $redir;
        }
        $ctx      = $this->buildCtxQuery();
        $dbNames  = $this->listDatabaseNames($auth);
        $tables   = [];
        $error    = null;
        $msg      = null;
        $supports = false;

        try {
            $this->withDb($auth, function (BaseConnection $db) use ($table, &$tables, &$supports): void {
                $tables   = $this->admin->listTables($db);
                $this->assertTableList($table, $tables);
                $supports = $this->admin->supportsColumnAlter($db);
            });
        } catch (PageNotFoundException $e) {
            throw $e;
        } catch (Throwable $e) {
            return $this->workspaceView([
                'pageTitle'             => 'Add column',
                'auth'                  => $auth,
                'dbNames'               => $dbNames,
                'currentDb'             => (string) ($auth['database'] ?? ''),
                'ctxQuery'              => $ctx,
                'tables'                => [],
                'tableName'             => $table,
                'error'                 => $e->getMessage(),
                'message'               => null,
                'activeNav'             => 'field',
                'workspacePanel'        => 'column_add',
                'supportsColumnAlter'   => false,
                'formColumnName'        => '',
                'formColumnDefinition'  => '',
            ]);
        }

        if (! $supports) {
            session()->setFlashdata('database_flash', 'Column add/drop/change is not supported for this driver.');

            return $this->redirectToTableStructure($table, $ctx);
        }

        $formName = '';
        $formDef  = '';

        if (strtoupper($this->request->getMethod()) === 'POST') {
            $formName = trim($this->scalarPostCaseInsensitive('column_name'));
            $formDef  = trim($this->scalarPostCaseInsensitive('column_definition'));
            $result   = '';
            try {
                $this->withDb($auth, function (BaseConnection $db) use ($table, $formName, $formDef, &$result): void {
                    $r = $this->admin->addColumn($db, $table, $formName, $formDef);
                    $result = $r === true ? '' : (string) $r;
                });
            } catch (Throwable $e) {
                $result = $e->getMessage();
            }
            if ($result === '') {
                return $this->redirectToTableStructure($table, $ctx, 'Column added.');
            }
            $error = $result !== '' ? $result : 'Could not add column.';
        }

        return $this->workspaceView([
            'pageTitle'             => 'Add column',
            'auth'                  => $auth,
            'dbNames'               => $dbNames,
            'currentDb'             => (string) ($auth['database'] ?? ''),
            'ctxQuery'              => $ctx,
            'tables'                => $tables,
            'tableName'             => $table,
            'error'                 => $error,
            'message'               => $msg,
            'activeNav'             => 'field',
            'workspacePanel'        => 'column_add',
            'supportsColumnAlter'   => $supports,
            'formColumnName'        => $formName,
            'formColumnDefinition'  => $formDef,
        ]);
    }

    public function tableColumnEdit(string $table, string $column): string|RedirectResponse
    {
        $auth = $this->sessionAuth();
        if ($auth === null) {
            return redirect()->to(site_url('database/login'));
        }
        if (($redir = $this->redirectIfNoDatabase($auth)) !== null) {
            return $redir;
        }
        $ctx     = $this->buildCtxQuery();
        $dbNames = $this->listDatabaseNames($auth);
        $tables  = [];
        $meta    = [];
        $error   = null;
        $msg     = null;
        $supports = false;

        try {
            $this->withDb($auth, function (BaseConnection $db) use ($table, &$tables, &$meta, &$supports): void {
                $tables   = $this->admin->listTables($db);
                $this->assertTableList($table, $tables);
                $meta     = $this->admin->getFieldData($db, $table);
                $supports = $this->admin->supportsColumnAlter($db);
            });
            $this->assertColumnInMeta($column, $meta);
        } catch (PageNotFoundException $e) {
            throw $e;
        } catch (Throwable $e) {
            return $this->workspaceView([
                'pageTitle'             => 'Change column',
                'auth'                  => $auth,
                'dbNames'               => $dbNames,
                'currentDb'             => (string) ($auth['database'] ?? ''),
                'ctxQuery'              => $ctx,
                'tables'                => [],
                'tableName'             => $table,
                'columnName'            => $column,
                'columnHint'            => '',
                'error'                 => $e->getMessage(),
                'message'               => null,
                'activeNav'             => 'field',
                'workspacePanel'        => 'column_edit',
                'supportsColumnAlter'   => false,
                'formNewDefinition'     => '',
            ]);
        }

        if (! $supports) {
            session()->setFlashdata('database_flash', 'Column add/drop/change is not supported for this driver.');

            return $this->redirectToTableStructure($table, $ctx);
        }

        $columnHint = $this->columnDefinitionHintFromMeta($meta, $column);
        $formDef     = '';

        if (strtoupper($this->request->getMethod()) === 'POST') {
            $formDef = trim($this->scalarPostCaseInsensitive('new_definition'));
            $result  = '';
            try {
                $this->withDb($auth, function (BaseConnection $db) use ($table, $column, $formDef, &$result): void {
                    $r = $this->admin->changeColumn($db, $table, $column, $formDef);
                    $result = $r === true ? '' : (string) $r;
                });
            } catch (Throwable $e) {
                $result = $e->getMessage();
            }
            if ($result === '') {
                return $this->redirectToTableStructure($table, $ctx, 'Column updated.');
            }
            $error = $result !== '' ? $result : 'Could not change column.';
        }

        return $this->workspaceView([
            'pageTitle'             => 'Change column',
            'auth'                  => $auth,
            'dbNames'               => $dbNames,
            'currentDb'             => (string) ($auth['database'] ?? ''),
            'ctxQuery'              => $ctx,
            'tables'                => $tables,
            'tableName'             => $table,
            'columnName'            => $column,
            'columnHint'            => $columnHint,
            'error'                 => $error,
            'message'               => $msg,
            'activeNav'             => 'field',
            'workspacePanel'        => 'column_edit',
            'supportsColumnAlter'   => $supports,
            'formNewDefinition'     => $formDef,
        ]);
    }

    public function tableColumnDrop(string $table, string $column): RedirectResponse
    {
        $auth = $this->sessionAuth();
        if ($auth === null) {
            return redirect()->to(site_url('database/login'));
        }
        if (($redir = $this->redirectIfNoDatabase($auth)) !== null) {
            return $redir;
        }
        $ctx = $this->buildCtxQuery();

        if (strtoupper($this->request->getMethod()) !== 'POST') {
            return $this->redirectToTableStructure($table, $ctx);
        }

        $supports = false;
        $meta     = [];
        $tables    = [];

        try {
            $this->withDb($auth, function (BaseConnection $db) use ($table, &$tables, &$meta, &$supports): void {
                $tables   = $this->admin->listTables($db);
                $this->assertTableList($table, $tables);
                $meta     = $this->admin->getFieldData($db, $table);
                $supports = $this->admin->supportsColumnAlter($db);
            });
            $this->assertColumnInMeta($column, $meta);
        } catch (PageNotFoundException $e) {
            throw $e;
        } catch (Throwable) {
            session()->setFlashdata('database_flash', 'Could not drop column.');

            return $this->redirectToTableStructure($table, $ctx);
        }

        if (! $supports) {
            session()->setFlashdata('database_flash', 'Column drop is not supported for this driver.');

            return $this->redirectToTableStructure($table, $ctx);
        }

        $confirm = $this->scalarPostCaseInsensitive('confirm');
        if ($confirm !== $column) {
            session()->setFlashdata('database_flash', 'Confirmation must match the column name exactly.');

            return $this->redirectToTableStructure($table, $ctx);
        }

        $result = '';
        try {
            $this->withDb($auth, function (BaseConnection $db) use ($table, $column, &$result): void {
                $r = $this->admin->dropColumn($db, $table, $column);
                $result = $r === true ? '' : (string) $r;
            });
        } catch (Throwable $e) {
            $result = $e->getMessage();
        }

        if ($result === '') {
            return $this->redirectToTableStructure($table, $ctx, 'Column dropped.');
        }

        session()->setFlashdata('database_flash', $result);

        return $this->redirectToTableStructure($table, $ctx);
    }

    public function tableInsert(string $table): string|RedirectResponse
    {
        $auth = $this->sessionAuth();
        if ($auth === null) {
            return redirect()->to(site_url('database/login'));
        }
        if (($redir = $this->redirectIfNoDatabase($auth)) !== null) {
            return $redir;
        }
        $ctx  = $this->buildCtxQuery();
        $dbNames = $this->listDatabaseNames($auth);

        $tables = [];
        $meta   = [];
        $error  = null;
        $msg    = null;

        try {
            $this->withDb($auth, function (BaseConnection $db) use ($table, &$tables, &$meta): void {
                $tables = $this->admin->listTables($db);
                $this->assertTableList($table, $tables);
                $meta = $this->admin->getFieldData($db, $table);
            });
        } catch (PageNotFoundException $e) {
            throw $e;
        } catch (Throwable $e) {
            return $this->workspaceView([
                'pageTitle'      => 'Insert row',
                'auth'           => $auth,
                'ctxQuery'       => $ctx,
                'dbNames'        => $dbNames,
                'currentDb'      => (string) ($auth['database'] ?? ''),
                'tables'         => [],
                'tableName'      => $table,
                'tableMeta'      => [],
                'error'          => $e->getMessage(),
                'message'        => null,
                'activeNav'      => 'insert',
                'workspacePanel' => 'insert',
            ]);
        }

        $columns = $this->columnNamesFromMeta($meta);

        if (strtoupper($this->request->getMethod()) === 'POST') {
            $data = $this->postedAssoc('data', $columns);
            try {
                $this->withDb($auth, function (BaseConnection $db) use ($table, $data): void {
                    $this->admin->insertRow($db, $table, $data);
                });
                session()->setFlashdata('database_flash', 'Row inserted.');

                $url = site_url('database/table/' . rawurlencode($table) . '/insert');
                if ($ctx !== []) {
                    $url .= '?' . http_build_query($ctx);
                }

                return redirect()->to($url);
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        return $this->workspaceView([
            'pageTitle'      => 'Insert row',
            'auth'           => $auth,
            'dbNames'        => $dbNames,
            'currentDb'      => (string) ($auth['database'] ?? ''),
            'ctxQuery'       => $ctx,
            'tables'         => $tables,
            'tableName'      => $table,
            'tableMeta'      => $meta,
            'error'          => $error,
            'message'        => $msg,
            'activeNav'      => 'insert',
            'workspacePanel' => 'insert',
        ]);
    }

    public function tableEdit(string $table): string|RedirectResponse
    {
        $auth = $this->sessionAuth();
        if ($auth === null) {
            return redirect()->to(site_url('database/login'));
        }
        if (($redir = $this->redirectIfNoDatabase($auth)) !== null) {
            return $redir;
        }
        $ctx  = $this->buildCtxQuery();
        $dbNames = $this->listDatabaseNames($auth);

        $tables    = [];
        $meta      = [];
        $row       = null;
        $pkColumns = [];
        $error     = null;
        $msg       = null;

        try {
            $this->withDb($auth, function (BaseConnection $db) use ($table, &$tables, &$meta, &$pkColumns): void {
                $tables    = $this->admin->listTables($db);
                $this->assertTableList($table, $tables);
                $meta      = $this->admin->getFieldData($db, $table);
                $pkColumns = $this->admin->getPrimaryKeyColumns($db, $table);
            });
        } catch (PageNotFoundException $e) {
            throw $e;
        } catch (Throwable $e) {
            return $this->workspaceView([
                'pageTitle'      => 'Update row',
                'auth'           => $auth,
                'ctxQuery'       => $ctx,
                'dbNames'        => $dbNames,
                'currentDb'      => (string) ($auth['database'] ?? ''),
                'tables'         => [],
                'tableName'      => $table,
                'tableMeta'      => [],
                'row'            => null,
                'pkColumns'      => [],
                'pkValues'       => [],
                'error'          => $e->getMessage(),
                'message'        => null,
                'activeNav'      => 'browse',
                'noPk'           => false,
                'workspacePanel' => 'edit',
            ]);
        }

        if ($pkColumns === []) {
            return $this->workspaceView([
                'pageTitle'      => 'Update row',
                'auth'           => $auth,
                'ctxQuery'       => $ctx,
                'dbNames'        => $dbNames,
                'currentDb'      => (string) ($auth['database'] ?? ''),
                'tables'         => $tables,
                'tableName'      => $table,
                'tableMeta'      => $meta,
                'row'            => null,
                'pkColumns'      => [],
                'pkValues'       => [],
                'error'          => null,
                'message'        => null,
                'activeNav'      => 'browse',
                'noPk'           => true,
                'workspacePanel' => 'edit',
            ]);
        }

        $pkArr = $this->getArrayCaseInsensitive('pk');
        $pk    = $this->normalizePk($pkArr, $pkColumns);

        if (strtoupper($this->request->getMethod()) === 'POST') {
            $pkPost = $this->postArrayCaseInsensitive('pk_original');
            $pk     = $pkPost !== null ? $this->normalizePk($pkPost, $pkColumns) : null;
            $columns = $this->columnNamesFromMeta($meta);
            $data    = $this->postedAssoc('data', $columns);
            if ($pk === null) {
                $error = 'Missing primary key.';
            } else {
                try {
                    $this->withDb($auth, function (BaseConnection $db) use ($table, $pk, $data, &$error): void {
                        if ($data === []) {
                            $error = 'Nothing to update.';
                            return;
                        }
                        $this->admin->updateRow($db, $table, $pk, $data);
                    });
                    if ($error === null) {
                        session()->setFlashdata('database_flash', 'Row updated.');
                        $qs = array_merge($ctx, ['pk' => $pk]);

                        return redirect()->to(
                            site_url('database/table/' . rawurlencode($table) . '/edit') . '?' . http_build_query($qs),
                        );
                    }
                } catch (Throwable $e) {
                    $error = $e->getMessage();
                }
            }
        }

        if ($pk !== null && $error === null && $msg === null && strtoupper($this->request->getMethod()) !== 'POST') {
            try {
                $this->withDb($auth, function (BaseConnection $db) use ($table, $pk, &$row): void {
                    $row = $this->admin->getRowByPrimaryKey($db, $table, $pk);
                });
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        if ($pk !== null && $error !== null && strtoupper($this->request->getMethod()) === 'POST') {
            try {
                $this->withDb($auth, function (BaseConnection $db) use ($table, $pk, &$row): void {
                    $row = $this->admin->getRowByPrimaryKey($db, $table, $pk);
                });
            } catch (Throwable) {
                // keep existing error message
            }
        }

        if ($pk !== null && $row === null && strtoupper($this->request->getMethod()) !== 'POST') {
            $error = $error ?? 'Row not found.';
        }

        return $this->workspaceView([
            'pageTitle'      => 'Update row',
            'auth'           => $auth,
            'dbNames'        => $dbNames,
            'currentDb'      => (string) ($auth['database'] ?? ''),
            'ctxQuery'       => $ctx,
            'tables'         => $tables,
            'tableName'      => $table,
            'tableMeta'      => $meta,
            'row'            => $row,
            'pkColumns'      => $pkColumns,
            'pkValues'       => $pk ?? [],
            'error'          => $error,
            'message'        => $msg,
            'activeNav'      => 'browse',
            'noPk'           => false,
            'workspacePanel' => 'edit',
        ]);
    }

    public function rowDelete(string $table): RedirectResponse
    {
        $auth = $this->sessionAuth();
        if ($auth === null) {
            return redirect()->to(site_url('database/login'));
        }
        if (($redir = $this->redirectIfNoDatabase($auth)) !== null) {
            return $redir;
        }
        $ctx  = $this->buildCtxQuery();
        $qs   = http_build_query($ctx);

        $pkColumns = [];
        $tables    = [];
        try {
            $this->withDb($auth, function (BaseConnection $db) use ($table, &$tables, &$pkColumns): void {
                $tables    = $this->admin->listTables($db);
                $this->assertTableList($table, $tables);
                $pkColumns = $this->admin->getPrimaryKeyColumns($db, $table);
            });
        } catch (Throwable) {
            return redirect()->to(site_url('database') . ($qs !== '' ? ('?' . $qs) : ''));
        }

        $pkPost = $this->postArrayCaseInsensitive('pk');
        $pk     = $pkPost !== null ? $this->normalizePk($pkPost, $pkColumns) : null;
        if ($pk === null || $pkColumns === []) {
            session()->setFlashdata('database_flash', 'Invalid delete request.');

            return redirect()->back();
        }

        try {
            $this->withDb($auth, function (BaseConnection $db) use ($table, $pk): void {
                $this->admin->deleteRow($db, $table, $pk);
            });
        } catch (Throwable) {
            // ignore
        }

        return redirect()->to($this->browseTableUrl($table, $ctx));
    }

    public function tableExport(string $table): ResponseInterface|RedirectResponse
    {
        $auth = $this->sessionAuth();
        if ($auth === null) {
            return redirect()->to(site_url('database/login'));
        }
        if (($redir = $this->redirectIfNoDatabase($auth)) !== null) {
            return $redir;
        }
        $ctx     = $this->buildCtxQuery();
        $driver  = (string) ($auth['DBDriver'] ?? '');
        $format  = $this->readExportFormatFromRequest();
        $sqlOpts = $this->readSqlExportOptionsFromRequest($driver, 1);
        $csvMax  = max(1, min(50000, (int) $this->scalarPostThenGetCaseInsensitive('csv_max_rows') ?: 10000));

        return $this->tableExportResponse($auth, $table, $ctx, $format, $sqlOpts, $csvMax);
    }

    /**
     * @param array<string, mixed> $sqlOpts
     */
    private function tableExportResponse(
        array $auth,
        string $table,
        array $ctx,
        string $format,
        array $sqlOpts,
        int $csvMax,
    ): ResponseInterface|RedirectResponse {
        $safeName = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $table) ?: 'export';

        try {
            if ($format === 'native') {
                @set_time_limit(0);
                $this->withDb($auth, function (BaseConnection $db) use ($table): void {
                    $tables = $this->admin->listTables($db);
                    $this->assertTableList($table, $tables);
                });
                $nativeOpts = $this->readNativeDumpOptionsFromRequest();
                $result      = $this->cliDumper()->run($auth, [$table], $nativeOpts);
                if (! ($result['ok'] ?? false)) {
                    $msg = (string) ($result['error'] ?? 'Native dump failed.');
                    if (! empty($result['stderr'])) {
                        $msg .= ' ' . substr((string) $result['stderr'], 0, 800);
                    }
                    session()->setFlashdata('database_flash', $msg);

                    return redirect()->to($this->browseTableUrl($table, $ctx));
                }

                return $this->respondSqlExportPayload(
                    (string) ($result['output'] ?? ''),
                    $safeName . '_native.sql',
                    $nativeOpts,
                );
            }

            if ($format === 'sql') {
                $sql = '';
                $this->withDb($auth, function (BaseConnection $db) use ($table, $sqlOpts, &$sql): void {
                    $tables = $this->admin->listTables($db);
                    $this->assertTableList($table, $tables);
                    $sql = $this->admin->exportTableSql($db, $table, $sqlOpts);
                });

                return $this->respondSqlExportPayload($sql, $safeName . '.sql', $sqlOpts);
            }

            $csv = '';
            $this->withDb($auth, function (BaseConnection $db) use ($table, $csvMax, &$csv): void {
                $tables = $this->admin->listTables($db);
                $this->assertTableList($table, $tables);
                $csv = $this->tableCsvString($db, $table, $csvMax);
            });
        } catch (PageNotFoundException $e) {
            throw $e;
        } catch (Throwable) {
            return redirect()->to(site_url('database') . ($ctx !== [] ? ('?' . http_build_query($ctx)) : ''));
        }

        return $this->response->download($safeName . '.csv', $csv);
    }

    private function readExportFormatFromRequest(): string
    {
        $f = strtolower(trim($this->scalarPostThenGetCaseInsensitive('export_format')));
        if ($f === '') {
            $f = strtolower(trim($this->scalarPostThenGetCaseInsensitive('format')));
        }

        return in_array($f, ['sql', 'csv', 'native'], true) ? $f : 'csv';
    }

    private function readExportDeliveryFromRequest(): string
    {
        $delivery = strtolower(trim($this->scalarPostThenGetCaseInsensitive('export_delivery')));
        if ($delivery === '') {
            $delivery = strtolower(trim($this->scalarPostThenGetCaseInsensitive('delivery')));
        }
        if ($delivery === '') {
            $delivery = 'file';
        }
        if (! in_array($delivery, ['file', 'view'], true)) {
            $delivery = 'file';
        }

        return $delivery;
    }

    /**
     * Options for pg_dump / mysqldump / sqlite3 .dump
     *
     * @return array<string, mixed>
     */
    private function readNativeDumpOptionsFromRequest(): array
    {
        $delivery = $this->readExportDeliveryFromRequest();
        $contents  = strtolower(trim($this->scalarPostThenGetCaseInsensitive('dump_contents')));
        if (! in_array($contents, ['both', 'schema', 'data'], true)) {
            $contents = 'both';
        }

        return [
            'dump_schema_only'            => $contents === 'schema',
            'dump_data_only'              => $contents === 'data',
            'pg_no_owner'                 => $this->boolFromRequest('dump_pg_no_owner', false),
            'pg_no_acl'                   => $this->boolFromRequest('dump_pg_no_acl', false),
            'dump_column_inserts'         => $this->boolFromRequest('dump_column_inserts', false),
            'dump_single_transaction'     => $this->boolFromRequest('dump_mysql_single_tx', true),
            'dump_routines'               => $this->boolFromRequest('dump_mysql_routines', true),
            'dump_triggers'               => $this->boolFromRequest('dump_mysql_triggers', true),
            'dump_events'                 => $this->boolFromRequest('dump_mysql_events', false),
            'dump_hex_blob'               => $this->boolFromRequest('dump_mysql_hex_blob', false),
            'dump_complete_insert'        => $this->boolFromRequest('dump_mysql_complete_insert', false),
            'dump_skip_extended_insert'   => $this->boolFromRequest('dump_mysql_skip_extended_insert', false),
            'dump_skip_comments'          => $this->boolFromRequest('dump_mysql_skip_comments', false),
            'gzip'                        => $this->boolFromRequest('compress_gzip', false),
            'inline_view'                 => $delivery === 'view',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function readSqlExportOptionsFromRequest(string $driver, int $selectedTableCount = 1): array
    {
        $mysql = $driver === 'MySQLi';
        $multi = $selectedTableCount > 1;

        $delivery = $this->readExportDeliveryFromRequest();

        $contents = strtolower(trim($this->scalarPostThenGetCaseInsensitive('sql_export_contents')));
        if (in_array($contents, ['both', 'schema', 'data'], true)) {
            $includeStructure = $contents !== 'data';
            $includeData       = $contents !== 'schema';
        } else {
            $includeStructure = $this->boolFromRequest('sql_include_structure', true);
            $includeData      = $this->boolFromRequest('sql_include_data', true);
        }

        $opts = [
            'include_structure'       => $includeStructure,
            'include_data'            => $includeData,
            'drop_table'              => $this->boolFromRequest('sql_drop_table', false),
            'if_not_exists'           => $this->boolFromRequest('sql_if_not_exists', false),
            'column_names_in_inserts' => $this->boolFromRequest('sql_column_names', true),
            'extended_insert'         => $this->boolFromRequest('sql_extended_insert', true),
            'extended_batch_size'     => max(1, min(2000, (int) $this->scalarPostThenGetCaseInsensitive('sql_batch_size') ?: 400)),
            'before_data'             => strtolower(trim($this->scalarPostThenGetCaseInsensitive('sql_before_data') ?: 'none')),
            'transaction_wrap'        => $this->boolFromRequest('sql_transaction', false),
            'header_comments'         => $this->boolFromRequest('sql_header_comments', true),
            'disable_foreign_keys'    => $mysql && $this->boolFromRequest('sql_disable_fk', false),
            'lock_tables'             => $mysql && ! $multi && $this->boolFromRequest('sql_lock_tables', false),
            'insert_ignore'           => $mysql && $this->boolFromRequest('sql_insert_ignore', false),
            'replace_into'            => $mysql && $this->boolFromRequest('sql_replace_into', false),
            'max_rows'                => max(1, min(50000, (int) $this->scalarPostThenGetCaseInsensitive('sql_max_rows') ?: 10000)),
            'gzip'                    => $this->boolFromRequest('compress_gzip', false),
            'inline_view'             => $delivery === 'view',
        ];
        if (! in_array($opts['before_data'], ['none', 'truncate', 'delete'], true)) {
            $opts['before_data'] = 'none';
        }

        return $opts;
    }

    private function boolFromRequest(string $key, bool $default): bool
    {
        $v = $this->scalarPostThenGetCaseInsensitive($key);
        if ($v === '') {
            return $default;
        }
        if ($v === '0') {
            return false;
        }

        return $v === '1' || strtolower($v) === 'true' || strtolower($v) === 'yes' || strtolower($v) === 'on';
    }

    /**
     * @param array<string, mixed> $sqlOpts
     */
    private function respondSqlExportPayload(string $sql, string $filename, array $sqlOpts): ResponseInterface
    {
        $useGzip = ! empty($sqlOpts['gzip']) && function_exists('gzencode');
        $inline  = ! empty($sqlOpts['inline_view']);

        if ($inline) {
            $disp = 'inline; filename="' . str_replace(['"', "\r", "\n"], '', basename($filename)) . '"';

            return $this->response
                ->setStatusCode(200)
                ->setContentType('text/plain', 'UTF-8')
                ->setHeader('Content-Disposition', $disp)
                ->setBody($sql);
        }

        $body = $useGzip ? (string) gzencode($sql, 9) : $sql;
        $name = $useGzip ? (preg_replace('/\\.sql$/i', '.sql.gz', $filename) ?: $filename . '.gz') : $filename;

        return $this->response->download($name, $body);
    }

    /**
     * CSV body for one table (header + rows, up to export cap in model).
     */
    private function tableCsvString(BaseConnection $db, string $table, int $maxRows = 10000): string
    {
        $rows    = $this->admin->exportRows($db, $table, $maxRows);
        $headers = [];
        if ($rows === []) {
            foreach ($this->admin->getFieldData($db, $table) as $f) {
                $headers[] = (string) ($f->name ?? '');
            }
            $headers = array_values(array_filter($headers, static fn ($h) => $h !== ''));
        }

        $fh = fopen('php://memory', 'rb+');
        if ($fh === false) {
            return '';
        }
        if ($rows !== []) {
            fputcsv($fh, array_keys($rows[0]));
            foreach ($rows as $r) {
                $line = [];
                foreach ($rows[0] as $k => $_) {
                    $v      = $r[$k] ?? '';
                    $line[] = is_scalar($v) || $v === null ? (string) $v : json_encode($v);
                }
                fputcsv($fh, $line);
            }
        } elseif ($headers !== []) {
            fputcsv($fh, $headers);
        }
        rewind($fh);
        $csv = stream_get_contents($fh) ?: '';
        fclose($fh);

        return $csv;
    }

    public function tableDrop(string $table): string|RedirectResponse
    {
        $auth = $this->sessionAuth();
        if ($auth === null) {
            return redirect()->to(site_url('database/login'));
        }
        if (($redir = $this->redirectIfNoDatabase($auth)) !== null) {
            return $redir;
        }
        $ctx  = $this->buildCtxQuery();
        $dbNames = $this->listDatabaseNames($auth);
        $tables = [];
        $error  = null;

        try {
            $this->withDb($auth, function (BaseConnection $db) use ($table, &$tables): void {
                $tables = $this->admin->listTables($db);
                $this->assertTableList($table, $tables);
            });
        } catch (PageNotFoundException $e) {
            throw $e;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        if (strtoupper($this->request->getMethod()) === 'POST' && $error === null) {
            $confirm = $this->scalarPostCaseInsensitive('confirm');
            if ($confirm === $table) {
                try {
                    $this->withDb($auth, function (BaseConnection $db) use ($table): void {
                        $this->admin->dropTable($db, $table);
                    });

                    return redirect()->to(site_url('database') . ($ctx !== [] ? ('?' . http_build_query($ctx)) : ''));
                } catch (Throwable $e) {
                    $error = $e->getMessage();
                }
            } else {
                $error = 'Confirmation must match table name exactly.';
            }
        }

        return $this->workspaceView([
            'pageTitle'      => 'Drop table',
            'auth'           => $auth,
            'dbNames'        => $dbNames,
            'currentDb'      => (string) ($auth['database'] ?? ''),
            'ctxQuery'       => $ctx,
            'tables'         => $tables,
            'tableName'      => $table,
            'error'          => $error,
            'activeNav'      => 'structure',
            'workspacePanel' => 'drop',
        ]);
    }

    public function login(): string|RedirectResponse
    {
        $request = $this->request;
        $session = session();

        $drivers = $this->drivers();
        $initial = $this->defaultFormValues();
        $flash   = $session->getFlashdata('database_flash');
        $message = is_string($flash) ? $flash : null;
        $error   = null;

        if (strtoupper($request->getMethod()) !== 'POST') {
            return view('database/login', [
                'drivers' => $drivers,
                'form'    => $initial,
                'error'   => null,
                'message' => $message,
            ]);
        }

        $form = [
            'driver'   => $this->scalarPostCaseInsensitive('driver'),
            'hostname' => $this->scalarPostCaseInsensitive('hostname'),
            'port'     => $this->scalarPostCaseInsensitive('port'),
            'username' => $this->scalarPostCaseInsensitive('username'),
            'password' => $this->scalarPostCaseInsensitive('password'),
            'database' => $this->scalarPostCaseInsensitive('database'),
        ];

        if (! in_array($form['driver'], array_keys($drivers), true)) {
            $error = 'Please select a supported driver.';
        } elseif ($form['driver'] !== 'SQLite3') {
            if ($form['hostname'] === '' || $form['username'] === '' || $form['database'] === '') {
                $error = 'Host, user, and database name are required.';
            }
            if ($error === null && $form['port'] !== '' && ! ctype_digit($form['port'])) {
                $error = 'Port must be numeric.';
            }
        } elseif ($form['database'] === '') {
            $error = 'For SQLite3, database should be a file path.';
        }

        if ($error !== null) {
            return view('database/login', [
                'drivers' => $drivers,
                'form'    => $form,
                'error'   => $error,
                'message' => $message,
            ]);
        }

        $config = $this->buildConfig($form);
        $action = $this->scalarPostCaseInsensitive('action');

        try {
            $db = db_connect($config, false);
            $db->initialize();
            $db->close();
        } catch (Throwable $e) {
            return view('database/login', [
                'drivers' => $drivers,
                'form'    => $form,
                'error'   => 'Connection failed: ' . $e->getMessage(),
                'message' => $message,
            ]);
        }

        if ($action === 'test') {
            return view('database/login', [
                'drivers' => $drivers,
                'form'    => $form,
                'error'   => null,
                'message' => 'Connection successful. You can now save this configuration.',
            ]);
        }

        if ($action !== 'save') {
            return view('database/login', [
                'drivers' => $drivers,
                'form'    => $form,
                'error'   => 'Unknown action.',
                'message' => $message,
            ]);
        }

        try {
            (new DatabaseConfigWriter())->writeDefaultGroup($config);
            $session->setFlashdata('database_flash', 'Connection success. Config/Database.php updated.');
        } catch (Throwable $e) {
            return view('database/login', [
                'drivers' => $drivers,
                'form'    => $form,
                'error'   => 'Connected, but failed to write Config/Database.php: ' . $e->getMessage(),
                'message' => $message,
            ]);
        }

        if (($config['DBDriver'] ?? '') === 'SQLite3' && ($config['database'] ?? '') !== '') {
            $config['_sqlite_catalog_path'] = (string) $config['database'];
        }

        $session->set(self::SESSION_KEY, $config);

        return redirect()->to(site_url('database'));
    }

    public function logout(): RedirectResponse
    {
        session()->remove(self::SESSION_KEY);
        session()->setFlashdata('database_flash', 'Logged out.');

        return redirect()->to(site_url('database/login'));
    }

    public function selectDatabase(): RedirectResponse
    {
        $auth = $this->sessionAuth();
        if ($auth === null) {
            return redirect()->to(site_url('database/login'));
        }

        $dbName = trim($this->scalarGetCaseInsensitive('db'));

        if ($dbName === '') {
            $auth['database'] = '';
            session()->set(self::SESSION_KEY, $auth);
            session()->setFlashdata('database_flash', 'Database selection cleared.');

            return redirect()->to(site_url('database'));
        }

        $allowed = $this->listDatabaseNames($auth);
        if (! in_array($dbName, $allowed, true)) {
            session()->setFlashdata('database_flash', 'Invalid database selected.');

            return redirect()->to(site_url('database'));
        }

        $auth['database'] = $dbName;
        session()->set(self::SESSION_KEY, $auth);
        session()->setFlashdata('database_flash', 'Switched database to: ' . $dbName);

        return redirect()->to(site_url('database'));
    }

    public function createDatabase(): RedirectResponse
    {
        $auth = $this->sessionAuth();
        if ($auth === null) {
            return redirect()->to(site_url('database/login'));
        }

        $dbName = trim($this->scalarPostCaseInsensitive('database_name'));

        if ($dbName === '') {
            session()->setFlashdata('database_flash', 'Database name is required.');

            return redirect()->to(site_url('database'));
        }

        if (! $this->supportsDatabaseManagement($auth)) {
            session()->setFlashdata('database_flash', 'Database create/drop is not supported for this driver.');

            return redirect()->to(site_url('database'));
        }

        $result = null;
        try {
            $this->withDb($this->authForCatalogOperations($auth), function (BaseConnection $db) use ($dbName, &$result): void {
                $result = $this->admin->createDatabase($db, $dbName);
            });
        } catch (Throwable $e) {
            $result = $e->getMessage();
        }

        if ($result === true) {
            session()->setFlashdata('database_flash', 'Database created: ' . $dbName);
        } else {
            session()->setFlashdata('database_flash', 'Create failed: ' . (string) $result);
        }

        return redirect()->to(site_url('database'));
    }

    public function dropDatabase(): RedirectResponse
    {
        $auth = $this->sessionAuth();
        if ($auth === null) {
            return redirect()->to(site_url('database/login'));
        }

        $dbName = trim($this->scalarPostCaseInsensitive('database_name'));

        if ($dbName === '') {
            session()->setFlashdata('database_flash', 'Database name is required.');

            return redirect()->to(site_url('database'));
        }

        if (! $this->supportsDatabaseManagement($auth)) {
            session()->setFlashdata('database_flash', 'Database create/drop is not supported for this driver.');

            return redirect()->to(site_url('database'));
        }

        $result = null;
        try {
            $this->withDb($this->authForCatalogOperations($auth), function (BaseConnection $db) use ($dbName, &$result): void {
                $result = $this->admin->dropDatabase($db, $dbName);
            });
        } catch (Throwable $e) {
            $result = $e->getMessage();
        }

        if ($result === true) {
            session()->setFlashdata('database_flash', 'Database dropped: ' . $dbName);
            if ((string) ($auth['database'] ?? '') === $dbName) {
                $auth['database'] = '';
                session()->set(self::SESSION_KEY, $auth);
            }
        } else {
            session()->setFlashdata('database_flash', 'Drop failed: ' . (string) $result);
        }

        return redirect()->to(site_url('database'));
    }

    /**
     * Unified shell for browse + SQL + table tools (second UI mode).
     *
     * @param array<string, mixed> $data
     */
    private function workspaceView(array $data): string
    {
        if (! array_key_exists('mainTab', $data)) {
            $data['mainTab'] = $this->inferMainTab();
        }

        return view('database/workspace', $data);
    }

    /**
     * phpMyAdmin-style top tabs (Databases, SQL, Export, Import).
     */
    private function inferMainTab(): string
    {
        $m = strtolower((string) service('router')->methodName());

        return match ($m) {
            'sql' => 'sql',
            'exportdatabase' => 'export',
            'import' => 'import',
            default => 'databases',
        };
    }

    private function redirectIfNoDatabase(array $auth): ?RedirectResponse
    {
        if (($auth['database'] ?? '') !== '') {
            return null;
        }

        return redirect()->to(site_url('database'));
    }

    /**
     * @param callable(BaseConnection): void $fn
     */
    private function withDb(array $auth, callable $fn): void
    {
        $connection = $this->connectFromAuth($auth);
        try {
            $fn($connection);
        } finally {
            $connection->close();
        }
    }

    /**
     * Query-string state for links (Host/Port/Name are not used — connection lives in session).
     *
     * @return array<string, string>
     */
    private function buildCtxQuery(): array
    {
        $g = $this->getQueryParamsLowered();
        $q = [];
        foreach (['page', 'per_page', 'sq'] as $k) {
            $v = (string) ($g[$k] ?? '');
            if ($v !== '') {
                $q[$k] = $v;
            }
        }

        return $q;
    }

    /**
     * @param list<array{col: string, op: string, val: string}> $conditions
     */
    private function packTableSearchConditions(array $conditions): string
    {
        try {
            $json = json_encode($conditions, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return '';
        }

        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    /**
     * @param list<string> $allowedColumns
     *
     * @return list<array{col: string, op: string, val: string}>
     */
    private function unpackTableSearchConditions(string $packed, array $allowedColumns): array
    {
        if ($packed === '') {
            return [];
        }
        $b = strtr($packed, '-_', '+/');
        $pad = strlen($b) % 4;
        if ($pad) {
            $b .= str_repeat('=', 4 - $pad);
        }
        $dec = base64_decode($b, true);
        if ($dec === false || strlen($dec) > 8000) {
            return [];
        }
        try {
            $arr = json_decode($dec, true, 48, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return [];
        }
        if (! is_array($arr)) {
            return [];
        }
        $allowed = array_flip($allowedColumns);
        $out     = [];
        foreach ($arr as $row) {
            if (! is_array($row)) {
                continue;
            }
            $col = (string) ($row['col'] ?? '');
            $op  = (string) ($row['op'] ?? '');
            $val = (string) ($row['val'] ?? '');
            if ($col === '' || $op === '' || ! isset($allowed[$col]) || ! in_array($op, self::TABLE_SEARCH_OPS, true)) {
                continue;
            }
            if (in_array($op, ['null', 'nnull'], true)) {
                $out[] = ['col' => $col, 'op' => $op, 'val' => ''];

                continue;
            }
            if ($op === 'contains' && $val === '') {
                continue;
            }
            $out[] = ['col' => $col, 'op' => $op, 'val' => $val];
        }

        return $out;
    }

    /**
     * @param list<string> $allowedCols
     *
     * @return list<array{col: string, op: string, val: string}>
     */
    private function parseSearchCriteriaFromPost(array $allowedCols): array
    {
        $raw = $this->postArrayCaseInsensitive('criteria');
        if (! is_array($raw)) {
            return [];
        }
        $allowed = array_flip($allowedCols);
        $out     = [];
        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }
            $col = trim((string) ($row['col'] ?? ''));
            $op  = trim((string) ($row['op'] ?? ''));
            $val = (string) ($row['val'] ?? '');
            if ($col === '' || $op === '' || ! isset($allowed[$col]) || ! in_array($op, self::TABLE_SEARCH_OPS, true)) {
                continue;
            }
            if (in_array($op, ['null', 'nnull'], true)) {
                $out[] = ['col' => $col, 'op' => $op, 'val' => ''];

                continue;
            }
            if ($op === 'contains' && $val === '') {
                continue;
            }
            $out[] = ['col' => $col, 'op' => $op, 'val' => $val];
        }

        return $out;
    }

    /**
     * Query string with lowercase keys (last wins if the same name appears with different casing).
     *
     * @return array<string, mixed>
     */
    private function getQueryParamsLowered(): array
    {
        $out = [];
        foreach ($this->request->getGet() as $k => $v) {
            $out[strtolower((string) $k)] = $v;
        }

        return $out;
    }

    /**
     * @return array{0: int, 1: int} page (>=1), perPage (clamped)
     */
    private function readBrowsePagination(): array
    {
        $g = $this->getQueryParamsLowered();
        $page    = max(1, (int) ($g['page'] ?? 0));
        $perPage = max(10, min(200, (int) ($g['per_page'] ?? '') ?: 50));

        return [$page, $perPage];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function postArrayCaseInsensitive(string $key): ?array
    {
        $want = strtolower($key);
        $sources = [$this->request->getPost(), service('superglobals')->getPostArray()];
        foreach ($sources as $src) {
            if (! is_array($src)) {
                continue;
            }
            foreach ($src as $k => $v) {
                if (strtolower((string) $k) === $want && is_array($v)) {
                    return $v;
                }
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function getArrayCaseInsensitive(string $key): ?array
    {
        $want = strtolower($key);
        foreach ($this->request->getGet() as $k => $v) {
            if (strtolower((string) $k) === $want && is_array($v)) {
                return $v;
            }
        }

        return null;
    }

    private function scalarPostThenGetCaseInsensitive(string $key): string
    {
        $want = strtolower($key);
        foreach ($this->request->getPost() as $k => $v) {
            if (strtolower((string) $k) !== $want || is_array($v)) {
                continue;
            }

            return (string) $v;
        }
        foreach ($this->request->getGet() as $k => $v) {
            if (strtolower((string) $k) !== $want || is_array($v)) {
                continue;
            }

            return (string) $v;
        }

        return '';
    }

    private function scalarGetCaseInsensitive(string $key): string
    {
        $want = strtolower($key);
        foreach ($this->request->getGet() as $k => $v) {
            if (strtolower((string) $k) !== $want || is_array($v)) {
                continue;
            }

            return (string) $v;
        }

        return '';
    }

    private function scalarPostCaseInsensitive(string $key): string
    {
        $want = strtolower($key);
        foreach ($this->request->getPost() as $k => $v) {
            if (strtolower((string) $k) !== $want || is_array($v)) {
                continue;
            }

            return (string) $v;
        }

        return '';
    }

    /**
     * @param array<string, string> $query
     */
    private function browseTableUrl(string $table, array $query = []): string
    {
        $url = site_url('database/table/' . rawurlencode($table) . '/browse');
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        return $url;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function sessionAuth(): ?array
    {
        $auth = session()->get(self::SESSION_KEY);

        return is_array($auth) ? $auth : null;
    }

    /**
     * @param list<string> $tables
     */
    private function assertTableList(string $table, array $tables): void
    {
        if ($table === '' || ! in_array($table, $tables, true)) {
            throw PageNotFoundException::forPageNotFound('Table not found.');
        }
    }

    /**
     * @param list<object> $meta
     */
    private function assertColumnInMeta(string $column, array $meta): void
    {
        $names = $this->columnNamesFromMeta($meta);
        if ($column === '' || ! in_array($column, $names, true)) {
            throw PageNotFoundException::forPageNotFound('Column not found.');
        }
    }

    private function redirectToTableStructure(string $table, array $ctx, ?string $flash = null): RedirectResponse
    {
        if ($flash !== null && $flash !== '') {
            session()->setFlashdata('database_flash', $flash);
        }
        $qs = $ctx !== [] ? ('?' . http_build_query($ctx)) : '';

        return redirect()->to(site_url('database/table/' . rawurlencode($table) . '/structure') . $qs);
    }

    /**
     * Human-readable hint for the "change column" form (not executed as SQL).
     *
     * @param list<object> $meta
     */
    private function columnDefinitionHintFromMeta(array $meta, string $column): string
    {
        foreach ($meta as $f) {
            if ((string) ($f->name ?? '') !== $column) {
                continue;
            }
            $type = trim((string) ($f->type ?? ''));
            $ml   = (string) ($f->max_length ?? '');
            $null = ! empty($f->nullable) ? 'NULL' : 'NOT NULL';
            $def  = (string) ($f->default ?? '');
            $parts = array_filter([$type, $ml !== '' && $ml !== '0' ? 'max ' . $ml : '', $null, $def !== '' ? 'default ' . $def : '']);

            return implode(', ', $parts);
        }

        return '';
    }

    /**
     * @param list<object> $meta
     * @return list<string>
     */
    private function columnNamesFromMeta(array $meta): array
    {
        $names = [];
        foreach ($meta as $f) {
            $n = (string) ($f->name ?? '');
            if ($n !== '') {
                $names[] = $n;
            }
        }

        return $names;
    }

    /**
     * @param array<string, mixed>|null $input
     * @param list<string>              $pkColumns
     * @return array<string, scalar|null>|null
     */
    private function normalizePk(?array $input, array $pkColumns): ?array
    {
        if ($input === null || $pkColumns === []) {
            return null;
        }
        $inLower = [];
        foreach ($input as $k => $v) {
            $inLower[strtolower((string) $k)] = $v;
        }
        $pk = [];
        foreach ($pkColumns as $col) {
            $lk = strtolower($col);
            if (! array_key_exists($lk, $inLower)) {
                return null;
            }
            $val = $inLower[$lk];
            $pk[$col] = is_scalar($val) || $val === null ? $val : null;
        }

        return $pk;
    }

    /**
     * @param list<string> $allowed
     * @return array<string, mixed>
     */
    private function postedAssoc(string $key, array $allowed): array
    {
        $raw = $this->request->getPost($key);
        if (! is_array($raw)) {
            $raw = $this->postArrayCaseInsensitive($key);
        }
        if (! is_array($raw)) {
            return [];
        }
        $rawLower = [];
        foreach ($raw as $rk => $rv) {
            $rawLower[strtolower((string) $rk)] = $rv;
        }
        $out = [];
        foreach ($allowed as $col) {
            $lk = strtolower($col);
            if (! array_key_exists($lk, $rawLower)) {
                continue;
            }
            $out[$col] = $this->unwrapPostedScalar($rawLower[$lk]);
        }

        return $out;
    }

    /**
     * Flatten single-element POST arrays so scalar columns bind correctly (same logic as DatabaseAdminModel).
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
     * @param array<string, mixed> $auth
     */
    private function connectFromAuth(array $auth): BaseConnection
    {
        $db = db_connect($auth, false);
        $db->initialize();

        return $db;
    }

    /**
     * When the UI has no default database selected, some drivers cannot open a connection
     * (Postgre omits dbname, SQLite needs a file path). Use a maintenance catalog for listing only.
     *
     * @param array<string, mixed> $auth
     * @return array<string, mixed>
     */
    private function authForCatalogOperations(array $auth): array
    {
        $a = $auth;
        if (($a['database'] ?? '') !== '') {
            return $a;
        }

        $driver = (string) ($a['DBDriver'] ?? '');

        if ($driver === 'Postgre') {
            $a['database'] = 'postgres';
        } elseif ($driver === 'SQLSRV') {
            $a['database'] = 'master';
        } elseif ($driver === 'MySQLi') {
            $a['database'] = 'information_schema';
        } elseif ($driver === 'SQLite3') {
            $path = (string) ($a['_sqlite_catalog_path'] ?? '');
            if ($path !== '') {
                $a['database'] = $path;
            }
        }

        return $a;
    }

    /**
     * @param array<string, mixed> $auth
     *
     * @return array{names: list<string>, error: ?string}
     */
    private function resolveDatabaseCatalog(array $auth): array
    {
        try {
            $names = [];
            $this->withDb($this->authForCatalogOperations($auth), function (BaseConnection $db) use (&$names): void {
                $names = $this->admin->listDatabases($db);
            });

            return ['names' => $names, 'error' => null];
        } catch (Throwable $e) {
            return ['names' => [], 'error' => $e->getMessage()];
        }
    }

    /**
     * @param array<string, mixed> $auth
     * @return list<string>
     */
    private function listDatabaseNames(array $auth): array
    {
        return $this->resolveDatabaseCatalog($auth)['names'];
    }

    /**
     * @param array<string, mixed> $auth
     */
    private function supportsDatabaseManagement(array $auth): bool
    {
        $supported = false;

        try {
            $this->withDb($this->authForCatalogOperations($auth), function (BaseConnection $db) use (&$supported): void {
                $supported = $this->admin->supportsDatabaseManagement($db);
            });
        } catch (Throwable) {
            $supported = false;
        }

        return $supported;
    }

    /**
     * @return array<string, string>
     */
    private function drivers(): array
    {
        return [
            'MySQLi'  => 'MySQLi',
            'Postgre' => 'PostgreSQL',
            'SQLSRV'  => 'SQL Server',
            'SQLite3' => 'SQLite3',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function defaultFormValues(): array
    {
        $defaults = config(DatabaseConfig::class)->default;
        $driver   = (string) ($defaults['DBDriver'] ?? 'MySQLi');

        $port = (string) ($defaults['port'] ?? ($this->defaultPorts[$driver] ?? 3306));
        if ($driver === 'SQLite3') {
            $port = '';
        }

        return [
            'driver'   => $driver,
            'hostname' => (string) ($defaults['hostname'] ?? 'localhost'),
            'port'     => $port,
            'username' => (string) ($defaults['username'] ?? ''),
            'password' => (string) ($defaults['password'] ?? ''),
            'database' => (string) ($defaults['database'] ?? ''),
        ];
    }

    /**
     * @param array<string, string> $form
     * @return array<string, mixed>
     */
    private function buildConfig(array $form): array
    {
        $driver   = $form['driver'];
        $defaults = config(DatabaseConfig::class)->default;
        $port     = $form['port'] !== '' ? (int) $form['port'] : ($this->defaultPorts[$driver] ?? 0);

        $config = [
            'DSN'          => '',
            'hostname'     => $form['hostname'],
            'username'     => $form['username'],
            'password'     => $form['password'],
            'database'     => $form['database'],
            'DBDriver'     => $driver,
            'DBPrefix'     => '',
            'pConnect'     => false,
            'DBDebug'      => true,
            'charset'      => 'utf8',
            'DBCollat'     => '',
            'swapPre'      => '',
            'encrypt'      => false,
            'compress'     => false,
            'strictOn'     => false,
            'failover'     => [],
            'port'         => $port,
            'numberNative' => false,
            'foundRows'    => false,
            'dateFormat'   => $defaults['dateFormat'] ?? [
                'date'     => 'Y-m-d',
                'datetime' => 'Y-m-d H:i:s',
                'time'     => 'H:i:s',
            ],
        ];

        if ($driver === 'MySQLi') {
            $config['charset']  = 'utf8mb4';
            $config['DBCollat'] = 'utf8mb4_general_ci';
        } elseif ($driver === 'Postgre') {
            $config['port']   = $port > 0 ? $port : 5432;
            $config['schema'] = 'public';
        } elseif ($driver === 'SQLSRV') {
            $config['port']    = $port > 0 ? $port : 1433;
            $config['charset'] = 'UTF-8';
            $config['encrypt'] = false;
        } elseif ($driver === 'SQLite3') {
            $config = [
                'database'    => $form['database'],
                'DBDriver'    => 'SQLite3',
                'DBPrefix'    => '',
                'DBDebug'     => true,
                'swapPre'     => '',
                'failover'    => [],
                'foreignKeys' => true,
                'busyTimeout' => 1000,
                'synchronous' => null,
                'dateFormat'  => $defaults['dateFormat'] ?? [
                    'date'     => 'Y-m-d',
                    'datetime' => 'Y-m-d H:i:s',
                    'time'     => 'H:i:s',
                ],
            ];
        }

        return $config;
    }
}
