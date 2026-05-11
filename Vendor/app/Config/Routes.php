<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */
$routes->get('/', static function () {
    return redirect()->to(site_url('database'));
});
$routes->match(['get', 'post'], 'database/login', 'Database::login');
$routes->get('database/logout', 'Database::logout');
$routes->get('database/select', 'Database::selectDatabase');
$routes->post('database/create-db', 'Database::createDatabase');
$routes->post('database/drop-db', 'Database::dropDatabase');
$routes->get('database', 'Database::index');
$routes->get('Database/Index', 'Database::index');

$routes->match(['get', 'post'], 'database/sql', 'Database::sql');
$routes->match(['get', 'post'], 'database/export', 'Database::exportDatabase');
$routes->match(['get', 'post'], 'database/import', 'Database::import');
$routes->match(['get', 'post'], 'database/create-table', 'Database::createTable');
$routes->get('database/table/(:segment)/browse', 'Database::tableBrowse/$1');
$routes->match(['get', 'post'], 'database/table/(:segment)/search', 'Database::tableSearch/$1');
$routes->match(['get', 'post'], 'database/table/(:segment)/operations', 'Database::tableOperations/$1');
$routes->get('database/table/(:segment)/structure', 'Database::tableStructure/$1');
$routes->match(['get', 'post'], 'database/table/(:segment)/column/add', 'Database::tableColumnAdd/$1');
$routes->match(['get', 'post'], 'database/table/(:segment)/column/(:segment)/edit', 'Database::tableColumnEdit/$1/$2');
$routes->post('database/table/(:segment)/column/(:segment)/drop', 'Database::tableColumnDrop/$1/$2');
$routes->match(['get', 'post'], 'database/table/(:segment)/insert', 'Database::tableInsert/$1');
$routes->match(['get', 'post'], 'database/table/(:segment)/edit', 'Database::tableEdit/$1');
$routes->post('database/table/(:segment)/delete', 'Database::rowDelete/$1');
$routes->match(['get', 'post'], 'database/table/(:segment)/export', 'Database::tableExport/$1');
$routes->match(['get', 'post'], 'database/table/(:segment)/drop', 'Database::tableDrop/$1');
