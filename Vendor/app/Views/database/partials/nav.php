<?php
/** @var string $active browse|sql|structure|field|insert|create|search|operations|edit (Create table) */
/** @var array<string, mixed> $auth */
/** @var array<string, string> $ctxQuery */
/** @var string|null $tableName */

$qBase = $ctxQuery;
$qs    = $qBase !== [] ? ('?' . http_build_query($qBase)) : '';
$btn   = static fn (string $name, string $url, bool $on): string => sprintf(
    '<a class="navbtn%s" href="%s">%s</a>',
    $on ? ' on' : '',
    esc($url, 'attr'),
    esc($name)
);

$sqlUrl    = site_url('database/sql') . $qs;
$createUrl = site_url('database/create-table') . $qs;

$browseUrl = $tableName
    ? site_url('database/table/' . rawurlencode((string) $tableName) . '/browse') . $qs
    : '';
$structureUrl = $tableName ? site_url('database/table/' . rawurlencode($tableName) . '/structure') . $qs : '';
$addColumnUrl = $tableName ? site_url('database/table/' . rawurlencode($tableName) . '/column/add') . $qs : '';
$insertUrl    = $tableName ? site_url('database/table/' . rawurlencode($tableName) . '/insert') . $qs : '';
$exportBase   = $tableName ? site_url('database/table/' . rawurlencode($tableName) . '/export') : '';
$exportUrl    = $exportBase !== '' ? $exportBase . $qs : '';
$exportSqlUrl   = $exportBase !== '' ? $exportBase . ($qs !== '' ? $qs . '&' : '?') . 'export_format=sql&export_delivery=file' : '';
$exportNativeUrl = $exportBase !== '' ? $exportBase . ($qs !== '' ? $qs . '&' : '?') . 'export_format=native&export_delivery=file' : '';
$searchUrl    = $tableName ? site_url('database/table/' . rawurlencode($tableName) . '/search') . $qs : '';
$operationsUrl = $tableName ? site_url('database/table/' . rawurlencode($tableName) . '/operations') . $qs : '';

$hasTable = (string) ($tableName ?? '') !== '';
// Browse + table tools (phpMyAdmin-style) when a table is selected.
$showBrowseNav = $hasTable && in_array($active, ['browse', 'search', 'operations', 'insert', 'structure', 'field', 'edit'], true);
// While listing tables (no table context), hide SQL / Create table here — they remain on the top main tabs where relevant.
$showSqlNav    = $hasTable || ($active === 'sql');
$showCreateNav = $hasTable || ($active === 'create');
$navHasContent = $showSqlNav || $showCreateNav || $hasTable || $showBrowseNav;
?>
<?php if ($navHasContent): ?>
<div class="navrow">
    <?php if ($showBrowseNav && $browseUrl !== ''): ?>
        <?= $btn('Browse', $browseUrl, $active === 'browse') ?>
    <?php endif; ?>
    <?php if ($showSqlNav): ?>
        <?= $btn('SQL', $sqlUrl, $active === 'sql') ?>
    <?php endif; ?>
    <?php if ($showCreateNav): ?>
        <?= $btn('Create table', $createUrl, $active === 'create') ?>
    <?php endif; ?>
    <?php if ($tableName): ?>
        <?= $btn('Structure', $structureUrl, $active === 'structure') ?>
        <?= $btn('Search', $searchUrl, $active === 'search') ?>
        <?= $btn('Operations', $operationsUrl, $active === 'operations') ?>
        <?= $btn('Add field', $addColumnUrl, $active === 'field') ?>
        <?= $btn('Insert', $insertUrl, $active === 'insert') ?>
        <a class="navbtn" href="<?= esc($exportUrl, 'attr') ?>">Export CSV</a>
        <?php if ($exportSqlUrl !== ''): ?>
            <a class="navbtn" href="<?= esc($exportSqlUrl, 'attr') ?>">Export SQL</a>
        <?php endif; ?>
        <?php if ($exportNativeUrl !== ''): ?>
            <a class="navbtn" href="<?= esc($exportNativeUrl, 'attr') ?>">Native dump</a>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php endif; ?>
