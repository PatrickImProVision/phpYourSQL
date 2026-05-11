<?php

declare(strict_types=1);

/**
 * Batch insert smoke test: Config\Database::$default + {@see \App\Database\PhpyoursqlDemoTable::TABLE}.
 * Uses DatabaseAdminModel::insertRow() for each row, then prints all rows (id, name).
 *
 * From the Vendor folder:
 *   php tests/run_demo_inserts.php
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
    fwrite(STDERR, "Skip: PostgreSQL requires ext-pgsql.\n");
    exit(0);
}

try {
    $db = Database::connect('default', false);
    $db->initialize();
} catch (CriticalError | DatabaseException $e) {
    fwrite(STDERR, 'Database error: ' . $e->getMessage() . "\n");
    exit(1);
}

$tableBase = PhpyoursqlDemoTable::TABLE;
$physical  = $db->DBPrefix . $tableBase;
$t         = $db->escapeIdentifiers($physical);

$db->query(PhpyoursqlDemoTable::createTableDdl($db, $physical, true));
$db->query('TRUNCATE TABLE ' . $t . ' RESTART IDENTITY CASCADE');

$model = new DatabaseAdminModel();

$names = [
    'Alpha',
    'Beta',
    'Gamma',
    'Insert batch ' . gmdate('Y-m-d H:i:s') . ' UTC',
    'O\'Reilly & Co.',
];

foreach ($names as $name) {
    $ok = $model->insertRow($db, $tableBase, ['name' => $name]);
    if (! $ok) {
        fwrite(STDERR, "FAIL: insertRow returned false for name: {$name}\n");
        $err = $db->error();
        if ($err['message'] ?? '') {
            fwrite(STDERR, 'DB message: ' . $err['message'] . "\n");
        }
        exit(1);
    }
}

$rows = $db->table($tableBase)->orderBy('id', 'ASC')->get()->getResultArray();
$db->close();

$dbName = config(Database::class)->default['database'] ?? '';

echo "OK: " . count($rows) . " rows in \"{$tableBase}\" on database \"{$dbName}\".\n";
foreach ($rows as $row) {
    echo '  id=' . (int) ($row['id'] ?? 0) . '  name=' . ($row['name'] ?? '') . "\n";
}
