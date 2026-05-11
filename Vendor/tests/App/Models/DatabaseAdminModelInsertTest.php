<?php

declare(strict_types=1);

namespace Tests\App\Models;

use App\Models\DatabaseAdminModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use App\Database\PhpyoursqlDemoTable;
use Config\Database;

/**
 * PostgreSQL integration tests: Config\Database::$tests (see Database.php; same DB as $default by default).
 * Ensures {@see PhpyoursqlDemoTable::TABLE} exists, truncates between runs; exercises insertRow() and getFieldData().
 */
final class DatabaseAdminModelInsertTest extends CIUnitTestCase
{
    private ?BaseConnection $db = null;

    private DatabaseAdminModel $model;

    /** Logical table name (DBPrefix from connection, usually empty on $default). */
    private string $tableBase = PhpyoursqlDemoTable::TABLE;

    protected function setUp(): void
    {
        parent::setUp();

        if (! extension_loaded('pgsql')) {
            $this->markTestSkipped('ext-pgsql required for PostgreSQL integration tests.');
        }

        $cfg = config(Database::class);
        if (($cfg->tests['DBDriver'] ?? '') !== 'Postgre') {
            $this->markTestSkipped('Config\\Database::$tests must use PostgreSQL for this suite.');
        }

        $db = Database::connect('tests', false);
        $db->initialize();
        $this->db    = $db;
        $this->model = new DatabaseAdminModel();
        $this->ensureFixtureTable();
    }

    protected function tearDown(): void
    {
        if ($this->db !== null) {
            $this->truncateFixtureTable();
            $this->db->close();
        }
        parent::tearDown();
    }

    private function physicalTable(): string
    {
        return $this->db->DBPrefix . $this->tableBase;
    }

    private function ensureFixtureTable(): void
    {
        $t = $this->db->escapeIdentifiers($this->physicalTable());
        $this->db->query(PhpyoursqlDemoTable::createTableDdl($this->db, $this->physicalTable(), true));
        $this->db->query('TRUNCATE TABLE ' . $t . ' RESTART IDENTITY CASCADE');
    }

    private function truncateFixtureTable(): void
    {
        $t = $this->db->escapeIdentifiers($this->physicalTable());
        $this->db->query('TRUNCATE TABLE ' . $t . ' RESTART IDENTITY CASCADE');
    }

    public function testInsertRowWithNameOnlyAutoIncrementsId(): void
    {
        $ok = $this->model->insertRow($this->db, $this->tableBase, [
            'name' => 'Alpha',
        ]);
        $this->assertTrue($ok);

        $row = $this->db->table($this->tableBase)->where('name', 'Alpha')->get()->getRowArray();
        $this->assertIsArray($row);
        $this->assertSame('Alpha', $row['name']);
        $this->assertSame(1, (int) $row['id']);
    }

    public function testInsertMultipleRowsIncrementsId(): void
    {
        $this->assertTrue($this->model->insertRow($this->db, $this->tableBase, ['name' => 'One']));
        $this->assertTrue($this->model->insertRow($this->db, $this->tableBase, ['name' => 'Two']));

        $this->assertSame(2, (int) $this->db->table($this->tableBase)->countAllResults());
        $second = $this->db->table($this->tableBase)->where('name', 'Two')->get()->getRowArray();
        $this->assertIsArray($second);
        $this->assertSame(2, (int) $second['id']);
    }

    public function testGetFieldDataListsColumns(): void
    {
        $meta = $this->model->getFieldData($this->db, $this->tableBase);
        $names = array_map(static fn ($f): string => (string) ($f->name ?? ''), $meta);
        $this->assertContains('id', $names);
        $this->assertContains('name', $names);
    }
}
