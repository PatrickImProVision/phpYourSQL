<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database</title>
    <?= view('database/partials/styles') ?>
</head>
<body>
<?= view('database/partials/top', ['auth' => $auth]) ?>
<?php
$flash     = session()->getFlashdata('database_flash');
$currentDb = $currentDb ?? '';
$tableNav  = ($tableName ?? '') !== '' ? $tableName : null;
?>
<?= view('database/partials/main_tabs', [
    'mainTab'   => 'databases',
    'currentDb' => $currentDb,
    'ctxQuery'  => $ctxQuery ?? [],
]) ?>


<div class="wrap">
    <?= view('database/partials/sidebar_databases', [
        'ctxQuery'         => $ctxQuery,
        'dbNames'          => $dbNames ?? [],
        'currentDb'        => $currentDb,
        'dbCatalogError'   => $dbCatalogError ?? null,
    ]) ?>

    <main class="card">
        <?php if (is_string($flash) && $flash !== ''): ?>
            <div class="ok"><?= esc($flash) ?></div>
        <?php endif; ?>

        <?php if ($currentDb === ''): ?>
            <?= view('database/partials/main_pick_db', [
                'ctxQuery'          => $ctxQuery,
                'dbNames'           => $dbNames ?? [],
                'dbMgmtSupported'   => $dbMgmtSupported ?? false,
                'dbCatalogError'    => $dbCatalogError ?? null,
            ]) ?>
        <?php else: ?>
            <?= view('database/partials/nav', [
                'active'    => $activeNav ?? 'browse',
                'auth'      => $auth,
                'ctxQuery'  => $ctxQuery,
                'tableName' => $tableNav,
            ]) ?>

            <?php if (($tableName ?? '') === ''): ?>
                <?= view('database/partials/main_table_list', [
                    'ctxQuery' => $ctxQuery,
                    'tables'   => $tables ?? [],
                ]) ?>
            <?php else: ?>
                <?= view('database/partials/workspace/browse', [
                    'tableName' => $tableName,
                    'rows'      => $rows ?? [],
                    'ctxQuery'  => $ctxQuery,
                    'page'      => $page ?? 1,
                    'perPage'   => $perPage ?? 50,
                    'totalRows' => $totalRows ?? 0,
                    'pkColumns' => $pkColumns ?? [],
                    'error'     => $error ?? null,
                ]) ?>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</div>
</body>
</html>
