<?php
/** @var string $tableName */
/** @var list<array<string, mixed>> $rows */
/** @var array<string, string> $ctxQuery */
/** @var int $page */
/** @var int $perPage */
/** @var int $totalRows */
/** @var list<string> $pkColumns */

$tableName = $tableName ?? '';
$rows      = $rows ?? [];
$ctxQuery  = $ctxQuery ?? [];
$tables    = $tables ?? [];
$page      = (int) ($page ?? 1);
$perPage   = (int) ($perPage ?? 50);
$totalRows = (int) ($totalRows ?? 0);
$pkColumns = $pkColumns ?? [];
$paginationBase        = $paginationBase ?? null;
$embedSearchResultBlock = ! empty($embedSearchResultBlock);

$totalPages = $perPage > 0 ? (int) ceil($totalRows / $perPage) : 1;
if ($totalPages < 1) {
    $totalPages = 1;
}
$browseBase = $tableName !== ''
    ? site_url('database/table/' . rawurlencode($tableName) . '/browse')
    : site_url('database');
$pagerUrlBase = ($paginationBase !== null && $paginationBase !== '') ? (string) $paginationBase : $browseBase;
$isSearchResults = $embedSearchResultBlock;
?>

<?php if (! empty($error)): ?>
    <div class="error"><?= esc($error) ?></div>
<?php endif; ?>

<?php if ($tableName === ''): ?>
    <?= view('database/partials/workspace/pick_table', ['ctxQuery' => $ctxQuery, 'tables' => $tables]) ?>
<?php else: ?>
    <?php if ($embedSearchResultBlock): ?>
        <h3>Matching rows</h3>
    <?php else: ?>
        <h2>Table: <?= esc($tableName) ?></h2>
    <?php endif; ?>

    <?php if ($totalRows === 0): ?>
        <div class="table-empty-msg" role="status"><?= $isSearchResults ? 'No matching rows' : 'Table Empty' ?></div>
    <?php else: ?>
        <?php if (! $embedSearchResultBlock): ?>
            <h3>Rows</h3>
        <?php endif; ?>
        <p class="muted">
            Total: <?= esc((string) $totalRows) ?> · Page <?= esc((string) $page) ?> of <?= esc((string) $totalPages) ?>
            · Per page
            <?php foreach ([25, 50, 100] as $pp): ?>
                <?php
                $q    = $ctxQuery + ['page' => 1, 'per_page' => $pp];
                $url  = $pagerUrlBase . ($q !== [] ? ('?' . http_build_query($q)) : '');
                $here = $perPage === $pp;
                ?>
                <?php if ($here): ?>
                    <strong><?= esc((string) $pp) ?></strong>
                <?php else: ?>
                    <a href="<?= esc($url, 'attr') ?>"><?= esc((string) $pp) ?></a>
                <?php endif; ?>
                <?= $pp !== 100 ? ' · ' : '' ?>
            <?php endforeach; ?>
        </p>

        <div class="pager">
            <?php if ($page > 1): ?>
                <a href="<?= esc($pagerUrlBase . '?' . http_build_query($ctxQuery + ['page' => $page - 1, 'per_page' => $perPage]), 'attr') ?>">← Prev</a>
            <?php endif; ?>
            <?php if ($page < $totalPages): ?>
                <a href="<?= esc($pagerUrlBase . '?' . http_build_query($ctxQuery + ['page' => $page + 1, 'per_page' => $perPage]), 'attr') ?>">Next →</a>
            <?php endif; ?>
        </div>

        <?php
        $hasGrid = $rows !== [] && isset($rows[0]) && is_array($rows[0]);
        ?>
        <?php if (! $hasGrid): ?>
            <p class="muted">No rows on this page.</p>
        <?php else: ?>
            <?php $browseHeaders = array_keys($rows[0]); ?>
            <div style="overflow:auto;">
                <table class="data">
                    <thead>
                    <tr>
                        <?php foreach ($browseHeaders as $header): ?>
                            <th><?= esc((string) $header) ?></th>
                        <?php endforeach; ?>
                        <?php if ($pkColumns !== []): ?>
                            <th class="row-actions">Actions</th>
                        <?php endif; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <?php foreach ($browseHeaders as $h): ?>
                                <?php
                                $value = $row[$h] ?? null;
                                ?>
                                <td><?= esc(is_scalar($value) || $value === null ? (string) $value : json_encode($value)) ?></td>
                            <?php endforeach; ?>
                            <?php if ($pkColumns !== []): ?>
                                <td class="row-actions">
                                    <?php
                                    $pkVals = [];
                                    foreach ($pkColumns as $pc) {
                                        $pkVals[$pc] = $row[$pc] ?? '';
                                    }
                                    $editQs = array_merge($ctxQuery, ['pk' => $pkVals]);
                                    $editUrl = site_url('database/table/' . rawurlencode($tableName) . '/edit') . '?' . http_build_query($editQs);
                                    ?>
                                    <a href="<?= esc($editUrl, 'attr') ?>">Update</a>
                                    <span class="row-actions-sep" aria-hidden="true"> · </span>
                                    <form class="row-actions-form" method="post" action="<?= site_url('database/table/' . rawurlencode($tableName) . '/delete') . ($ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : '') ?>" onsubmit="return confirm('Delete this row?');">
                                        <?= csrf_field() ?>
                                        <?php foreach ($pkVals as $k => $v): ?>
                                            <input type="hidden" name="pk[<?= esc($k, 'attr') ?>]" value="<?= esc((string) $v, 'attr') ?>">
                                        <?php endforeach; ?>
                                        <button type="submit" class="link-like">Delete</button>
                                    </form>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($pkColumns === []): ?>
        <p class="muted">Primary key not detected for this driver/table — row Update/Delete is disabled. You can still use SQL.</p>
    <?php endif; ?>
<?php endif; ?>
