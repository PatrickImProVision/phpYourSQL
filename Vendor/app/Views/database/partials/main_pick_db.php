<?php
/** @var array<string, string> $ctxQuery */
/** @var list<string> $dbNames */
/** @var bool $dbMgmtSupported */

$ctxQuery = $ctxQuery ?? [];
$dbNames  = $dbNames ?? [];
$dbCatalogError = $dbCatalogError ?? null;
?>
<h2>Databases</h2>
<p class="muted">Choose a database in the sidebar or below. After selection, tables appear here.</p>

<?php if (is_string($dbCatalogError) && $dbCatalogError !== ''): ?>
    <div class="error" style="margin-bottom:12px;">Could not load the database list (connection or permissions): <?= esc($dbCatalogError) ?></div>
<?php endif; ?>

<?php if ($dbNames === []): ?>
    <p class="muted">No databases found.</p>
<?php else: ?>
    <table class="data">
        <thead>
        <tr>
            <th>Database</th>
            <th>Actions</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($dbNames as $dbName): ?>
            <?php
            $selectQuery = $ctxQuery;
            unset($selectQuery['table']);
            $selectQuery['db'] = $dbName;
            $selectUrl = site_url('database/select') . '?' . http_build_query($selectQuery);
            ?>
            <tr>
                <td><?= esc($dbName) ?></td>
                <td>
                    <a href="<?= esc($selectUrl, 'attr') ?>">Select</a>
                    <?php if (! empty($dbMgmtSupported)): ?>
                        <form method="post" action="<?= site_url('database/drop-db') . ($ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : '') ?>" style="display:inline;" onsubmit="return confirm('Drop database <?= esc($dbName, 'js') ?>? This cannot be undone.');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="database_name" value="<?= esc($dbName, 'attr') ?>">
                            <button type="submit" class="btn secondary" style="padding:4px 8px;font-size:12px;">Drop</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php if (! empty($dbMgmtSupported)): ?>
    <h3 style="margin-top: 20px;">Create database</h3>
    <form method="post" action="<?= site_url('database/create-db') . ($ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : '') ?>">
        <?= csrf_field() ?>
        <label class="field" for="database_name_main">Database name</label>
        <input class="inp" id="database_name_main" name="database_name" value="" placeholder="new_database_name">
        <p style="margin-top: 10px;"><button type="submit" class="btn">Create database</button></p>
    </form>
<?php else: ?>
    <p class="muted" style="margin-top: 16px;">Create/Drop database is not supported for this driver in this module.</p>
<?php endif; ?>
