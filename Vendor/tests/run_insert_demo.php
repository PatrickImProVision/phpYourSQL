<?php

declare(strict_types=1);

/**
 * CLI integration: uses Config\Database::$default (see Database.php) on real PostgreSQL.
 * Ensures table {@see \App\Database\PhpyoursqlDemoTable::TABLE} exists (BIGSERIAL id + TEXT name),
 * truncates, inserts via DatabaseAdminModel::insertRow(), verifies, leaves the table in the DB.
 *
 * From the Vendor folder:
 *   php tests/run_insert_demo.php
 *
 * Or create the same table with Spark: php spark migrate
 */
chdir(dirname(__DIR__));

$_SERVER['CI_ENVIRONMENT'] = 'testing';

require dirname(__DIR__) . '/system/Test/bootstrap.php';

use App\Database\PhpyoursqlDemoTable;
use App\Models\DatabaseAdminModel;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Exceptions\CriticalError;
use Config\Database;

if (! extension_loaded('pgsql')) {
    fwrite(STDERR, "Skip: PostgreSQL requires ext-pgsql (enable in php.ini).\n");
    exit(0);
}

$dbConfig = config(Database::class);

try {
    // Explicit default group: credentials + database from Database::$default in Database.php
    $db = Database::connect('default', false);
    $db->initialize();
} catch (CriticalError | DatabaseException $e) {
    fwrite(STDERR, 'Database error: ' . $e->getMessage() . "\n");
    fwrite(
        STDERR,
        'Hint: check hostname, database "' . ($dbConfig->default['database'] ?? '') . '", and credentials in app/Config/Database.php or .env.',
    );
    fwrite(STDERR, "\n");
    exit(1);
} catch (\Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}

$tableBase = PhpyoursqlDemoTable::TABLE;
$physical  = $db->DBPrefix . $tableBase;
$t         = $db->escapeIdentifiers($physical);

$db->query(PhpyoursqlDemoTable::createTableDdl($db, $physical, true));
$db->query('TRUNCATE TABLE ' . $t . ' RESTART IDENTITY CASCADE');

$model = new DatabaseAdminModel();
$model->insertRow($db, $tableBase, ['name' => 'DemoFromScript']);

$row = $db->table($tableBase)->where('name', 'DemoFromScript')->get()->getRowArray();
if ($row === null || ($row['name'] ?? '') !== 'DemoFromScript' || (int) ($row['id'] ?? 0) !== 1) {
    fwrite(STDERR, "FAIL: row not as expected.\n");
    exit(1);
}

$usedDriver = $db->DBDriver;
$db->close();

echo 'OK: table "' . $tableBase . '" exists on database "' . ($dbConfig->default['database'] ?? '') . '" '
    . '(driver=' . $usedDriver . "). Row left in place for inspection.\n";
