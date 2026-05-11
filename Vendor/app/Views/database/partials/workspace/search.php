<?php
/** @var string $tableName */
/** @var list<object> $tableMeta */
/** @var array<string, string> $ctxQuery */
/** @var bool $searchRan */
/** @var list<array{col: string, op: string, val: string}> $searchConditions */
/** @var list<array<string, mixed>> $rows */
/** @var int $totalRows */
/** @var int $page */
/** @var int $perPage */
/** @var list<string> $pkColumns */
/** @var string|null $error */

$tableName        = $tableName ?? '';
$tableMeta        = $tableMeta ?? [];
$ctxQuery         = $ctxQuery ?? [];
$searchRan        = (bool) ($searchRan ?? false);
$searchConditions = $searchConditions ?? [];
$rows             = $rows ?? [];
$totalRows        = (int) ($totalRows ?? 0);
$page             = (int) ($page ?? 1);
$perPage          = (int) ($perPage ?? 50);
$pkColumns        = $pkColumns ?? [];
$error            = $error ?? null;
$paginationBase   = $paginationBase ?? null;

$searchUrl = site_url('database/table/' . rawurlencode($tableName) . '/search');
$qs        = $ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : '';
$clearCtx  = array_diff_key($ctxQuery, ['sq' => '']);
$clearHref = $searchUrl . ($clearCtx !== [] ? ('?' . http_build_query($clearCtx)) : '');

$opLabels = [
    ''         => '— operator —',
    'contains' => 'Contains',
    'eq'       => '=',
    'ne'       => '≠',
    'lt'       => '<',
    'gt'       => '>',
    'lte'      => '≤',
    'gte'      => '≥',
    'null'     => 'IS NULL',
    'nnull'    => 'IS NOT NULL',
];

$criteriaRows = $searchConditions;
$nRows        = max(6, count($criteriaRows) + 1);
while (count($criteriaRows) < $nRows) {
    $criteriaRows[] = ['col' => '', 'op' => '', 'val' => ''];
}
?>

<?php if (! empty($error)): ?>
    <div class="error"><?= esc((string) $error) ?></div>
<?php endif; ?>

<h2>Search: <?= esc($tableName) ?></h2>
<p class="muted">Combine criteria with <strong>AND</strong> (same idea as phpMyAdmin’s Search tab). Submit to run; results stay in the URL so you can paginate or bookmark. <a href="<?= esc($clearHref, 'attr') ?>">Clear search</a></p>

<form method="post" action="<?= esc($searchUrl . $qs, 'attr') ?>">
    <?= csrf_field() ?>
    <table class="data">
        <thead>
        <tr>
            <th>Column</th>
            <th>Operator</th>
            <th>Value</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($criteriaRows as $i => $cr): ?>
            <?php
            $selCol = (string) ($cr['col'] ?? '');
            $selOp  = (string) ($cr['op'] ?? '');
            $selVal = (string) ($cr['val'] ?? '');
            ?>
            <tr>
                <td>
                    <select class="inp" name="criteria[<?= (int) $i ?>][col]" style="min-width:12rem;">
                        <option value="">— column —</option>
                        <?php foreach ($tableMeta as $f): ?>
                            <?php
                            $cname = (string) ($f->name ?? '');
                            if ($cname === '') {
                                continue;
                            }
                            ?>
                            <option value="<?= esc($cname, 'attr') ?>"<?= $cname === $selCol ? ' selected' : '' ?>><?= esc($cname) ?></option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td>
                    <select class="inp" name="criteria[<?= (int) $i ?>][op]" style="min-width:10rem;">
                        <?php foreach ($opLabels as $ov => $olab): ?>
                            <option value="<?= esc($ov, 'attr') ?>"<?= $ov === $selOp ? ' selected' : '' ?>><?= esc($olab) ?></option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td>
                    <input class="inp" type="text" name="criteria[<?= (int) $i ?>][val]" value="<?= esc($selVal, 'attr') ?>" style="min-width:14rem;" placeholder="(value, not used for IS NULL)" autocomplete="off">
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p style="margin-top:12px;">
        <button type="submit" class="btn">Search</button>
    </p>
</form>

<?php if ($searchRan): ?>
    <?php
    $tables = $tables ?? [];
    ?>
    <?= view('database/partials/workspace/browse', [
        'tableName'              => $tableName,
        'rows'                   => $rows,
        'ctxQuery'               => $ctxQuery,
        'page'                   => $page,
        'perPage'                => $perPage,
        'totalRows'              => $totalRows,
        'pkColumns'              => $pkColumns,
        'error'                  => null,
        'tables'                 => $tables,
        'paginationBase'         => $paginationBase,
        'embedSearchResultBlock' => true,
    ]) ?>
<?php endif; ?>
