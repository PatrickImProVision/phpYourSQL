<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($pageTitle ?? 'Database') ?></title>
    <?= view('database/partials/styles') ?>
</head>
<body>
<?= view('database/partials/top', ['auth' => $auth]) ?>
<?= view('database/partials/main_tabs', [
    'mainTab'   => $mainTab ?? 'databases',
    'currentDb' => $currentDb ?? '',
    'ctxQuery'  => $ctxQuery ?? [],
]) ?>

<?php
$tableNav = ($tableName ?? '') !== '' ? $tableName : null;
$flash      = session()->getFlashdata('database_flash');
$allowed    = ['pick_table', 'browse', 'sql', 'create_table', 'structure', 'column_add', 'column_edit', 'insert', 'edit', 'drop', 'export_db', 'import', 'search', 'operations'];
$panel      = $workspacePanel ?? 'browse';
if (! in_array($panel, $allowed, true)) {
    $panel = 'pick_table';
}
$panelVars = get_defined_vars();
?>

<div class="wrap">
    <?= view('database/partials/sidebar_databases', ['ctxQuery' => $ctxQuery, 'dbNames' => $dbNames ?? [], 'currentDb' => $currentDb ?? '']) ?>

    <main class="card">
        <?= view('database/partials/nav', [
            'active'    => $activeNav ?? 'browse',
            'auth'      => $auth,
            'ctxQuery'  => $ctxQuery,
            'tableName' => $tableNav,
        ]) ?>

        <?php if (is_string($flash) && $flash !== ''): ?>
            <div class="ok"><?= esc($flash) ?></div>
        <?php endif; ?>

        <?= view('database/partials/workspace/' . $panel, $panelVars) ?>
    </main>
</div>
</body>
</html>
