<?php
/** @var string $table */
/** @var array<string, string> $ctxQuery */

$table    = $table ?? '';
$ctxQuery = $ctxQuery ?? [];
$qs       = $ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : '';

$browseUrl = site_url('database/table/' . rawurlencode($table) . '/browse')
    . ($ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : '');
$insertUrl    = site_url('database/table/' . rawurlencode($table) . '/insert') . $qs;
$structureUrl = site_url('database/table/' . rawurlencode($table) . '/structure') . $qs;
$dropUrl       = site_url('database/table/' . rawurlencode($table) . '/drop') . $qs;
$searchUrl     = site_url('database/table/' . rawurlencode($table) . '/search') . $qs;
$operationsUrl = site_url('database/table/' . rawurlencode($table) . '/operations') . $qs;
$exportBase      = site_url('database/table/' . rawurlencode($table) . '/export');
$exportCsvUrl    = $exportBase . $qs;
$exportSqlUrl    = $exportBase . ($qs !== '' ? $qs . '&' : '?') . 'export_format=sql&export_delivery=file';
$exportNativeUrl = $exportBase . ($qs !== '' ? $qs . '&' : '?') . 'export_format=native&export_delivery=file';
?>
<td class="row-actions">
    <a href="<?= esc($browseUrl, 'attr') ?>">Browse</a>
    <a href="<?= esc($structureUrl, 'attr') ?>" title="Columns, indexes, keys — add, change, or drop fields">Structure</a>
    <a href="<?= esc($searchUrl, 'attr') ?>" title="Search rows (phpMyAdmin-style)">Search</a>
    <a href="<?= esc($operationsUrl, 'attr') ?>" title="Empty, copy, or rename table">Operations</a>
    <a href="<?= esc($insertUrl, 'attr') ?>" title="Add a new row">Insert</a>
    <a href="<?= esc($exportCsvUrl, 'attr') ?>" title="Download CSV">CSV</a>
    <a href="<?= esc($exportSqlUrl, 'attr') ?>" title="Download SQL dump (default options)">SQL</a>
    <a href="<?= esc($exportNativeUrl, 'attr') ?>" title="Native CLI dump (pg_dump / mysqldump / sqlite3)">Native</a>
    <a href="<?= esc($dropUrl, 'attr') ?>" title="Remove this table (confirmation required)">Drop</a>
</td>
