<?php
/** @var array<string, string> $ctxQuery */
/** @var list<string> $dbNames */
/** @var string $currentDb */

$baseList  = $ctxQuery;
$dbNames   = $dbNames ?? [];
$currentDb = $currentDb ?? '';
$dbCatalogError = $dbCatalogError ?? null;
?>
<aside class="card">
    <h2>Databases</h2>
    <?php if (is_string($dbCatalogError) && $dbCatalogError !== ''): ?>
        <div class="error" style="margin-bottom:10px;font-size:13px;">Could not load database list: <?= esc($dbCatalogError) ?></div>
    <?php endif; ?>
    <?php if ($dbNames === []): ?>
        <p class="muted">No database names available.</p>
    <?php else: ?>
        <ul class="tables">
            <?php foreach ($dbNames as $dbName): ?>
                <?php
                $dbQuery = $baseList;
                unset($dbQuery['table']);
                $dbQuery['db'] = $dbName;
                $dbUrl = site_url('database/select') . '?' . http_build_query($dbQuery);
                $isActiveDb = $dbName === $currentDb;
                ?>
                <li>
                    <a class="<?= $isActiveDb ? 'active' : '' ?>" href="<?= esc($dbUrl, 'attr') ?>">
                        <?= esc($dbName) ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</aside>
