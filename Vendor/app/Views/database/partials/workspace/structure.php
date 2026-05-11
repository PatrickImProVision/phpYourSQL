<?php
/** @var string $tableName */
/** @var list<object> $tableMeta */
/** @var list<array<string, mixed>> $indexes */
/** @var array<string, string> $ctxQuery */

$tableName = $tableName ?? '';
$tableMeta = $tableMeta ?? [];
$indexes   = $indexes ?? [];
$ctxQuery  = $ctxQuery ?? [];
$supportsColumnAlter = $supportsColumnAlter ?? false;
?>

<?php if (! empty($error)): ?>
    <div class="error"><?= esc($error) ?></div>
<?php endif; ?>

<h2>Structure: <?= esc($tableName) ?></h2>
<p>
    <?php if ($supportsColumnAlter): ?>
        <a class="navbtn" href="<?= esc(site_url('database/table/' . rawurlencode($tableName) . '/column/add') . ($ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : ''), 'attr') ?>">Add field</a>
    <?php endif; ?>
    <a class="navbtn" href="<?= esc(site_url('database/table/' . rawurlencode($tableName) . '/drop') . ($ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : ''), 'attr') ?>">Drop table</a>
</p>

<h3>Columns</h3>
<table class="data">
    <thead>
    <tr>
        <th>Name</th>
        <th>Type</th>
        <th>Max Length</th>
        <th>Nullable</th>
        <th>Default</th>
        <?php if ($supportsColumnAlter): ?>
            <th>Actions</th>
        <?php endif; ?>
    </tr>
    </thead>
    <tbody>
    <?php foreach ($tableMeta as $col): ?>
        <?php
        $cname = (string) ($col->name ?? '');
        if ($cname === '') {
            continue;
        }
        ?>
        <tr>
            <td><?= esc($cname) ?></td>
            <td><?= esc(trim((string) ($col->data_type ?? '') . ((isset($col->udt_name) && (string) $col->udt_name !== '') ? ' (' . (string) $col->udt_name . ')' : '') ?: (string) ($col->type ?? ''))) ?></td>
            <td><?= esc((string) ($col->max_length ?? '')) ?></td>
            <td><?= ! empty($col->nullable) ? 'YES' : 'NO' ?></td>
            <td><?= esc((string) ($col->default ?? '')) ?></td>
            <?php if ($supportsColumnAlter): ?>
                <td style="white-space:nowrap;">
                    <a class="navbtn" href="<?= esc(site_url('database/table/' . rawurlencode($tableName) . '/column/' . rawurlencode($cname) . '/edit') . ($ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : ''), 'attr') ?>">Change</a>
                    <?php
                    $dropUrl = site_url('database/table/' . rawurlencode($tableName) . '/column/' . rawurlencode($cname) . '/drop')
                        . ($ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : '');
                    ?>
                    <form method="post" action="<?= esc($dropUrl, 'attr') ?>" style="display:inline-block;margin-left:6px;vertical-align:middle;">
                        <?= csrf_field() ?>
                        <input type="text" name="confirm" value="" placeholder="<?= esc($cname, 'attr') ?>" title="Type column name to confirm" autocomplete="off" class="inp" style="width:7rem;padding:4px 8px;">
                        <button type="submit" class="btn danger" style="padding:4px 10px;">Drop</button>
                    </form>
                </td>
            <?php endif; ?>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<h3>Indexes</h3>
<?php if ($indexes === []): ?>
    <p class="muted">No indexes found for this table (or index metadata is not available for this driver).</p>
<?php else: ?>
    <div style="overflow:auto;">
        <table class="data">
            <thead>
            <tr>
                <?php foreach (array_keys($indexes[0]) as $h): ?>
                    <th><?= esc((string) $h) ?></th>
                <?php endforeach; ?>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($indexes as $ix): ?>
                <tr>
                    <?php foreach ($ix as $cell): ?>
                        <td><?= esc(is_scalar($cell) || $cell === null ? (string) $cell : json_encode($cell)) ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
