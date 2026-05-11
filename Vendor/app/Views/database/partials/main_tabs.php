<?php
/** @var string $mainTab databases|sql|export|import */
/** @var string $currentDb */
/** @var array<string, string> $ctxQuery */

$mainTab   = $mainTab ?? 'databases';
$ctxQuery  = $ctxQuery ?? [];
$currentDb = $currentDb ?? '';

$qs = $ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : '';

$databasesUrl = site_url('database') . $qs;
$sqlUrl       = site_url('database/sql') . $qs;
$exportUrl    = site_url('database/export') . $qs;
$importUrl    = site_url('database/import') . $qs;

$tab = static function (string $id, string $label, string $url, bool $on): string {
    return sprintf(
        '<a class="main-tab%s" href="%s">%s</a>',
        $on ? ' on' : '',
        esc($url, 'attr'),
        esc($label)
    );
};
?>
<div class="main-tabs-wrap">
    <nav class="main-tabs" aria-label="Main menu">
        <?= $tab('databases', 'Databases', $databasesUrl, $mainTab === 'databases') ?>
        <?= $tab('sql', 'SQL', $sqlUrl, $mainTab === 'sql') ?>
        <?= $tab('export', 'Export', $exportUrl, $mainTab === 'export') ?>
        <?= $tab('import', 'Import', $importUrl, $mainTab === 'import') ?>
    </nav>
    <?php if ($currentDb !== ''): ?>
        <div class="main-tabs-db"><?= esc($currentDb) ?></div>
    <?php endif; ?>
</div>
