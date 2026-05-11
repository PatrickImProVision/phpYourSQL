<?php
/** @var string $tableName */
/** @var list<object> $tableMeta */
/** @var array<string, mixed>|null $row */
/** @var list<string> $pkColumns */
/** @var array<string, scalar|null> $pkValues */
/** @var array<string, string> $ctxQuery */

$tableName = $tableName ?? '';
$tableMeta = $tableMeta ?? [];
$row       = $row ?? null;
$pkColumns = $pkColumns ?? [];
$pkValues  = $pkValues ?? [];
$ctxQuery  = $ctxQuery ?? [];
?>

<?php if (! empty($noPk)): ?>
    <div class="error">No primary key is available for this table on this driver. Use the SQL tab to update rows.</div>
<?php endif; ?>

<?php if (! empty($message)): ?>
    <div class="ok"><?= esc($message) ?></div>
<?php endif; ?>
<?php if (! empty($error)): ?>
    <div class="error"><?= esc($error) ?></div>
<?php endif; ?>

<?php if (empty($noPk) && is_array($row)): ?>
    <h2>Update row: <?= esc($tableName) ?></h2>

    <form method="post" action="<?= site_url('database/table/' . rawurlencode($tableName) . '/edit') . ($ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : '') ?>">
        <?= csrf_field() ?>
        <?php foreach ($pkColumns as $pc): ?>
            <input type="hidden" name="pk_original[<?= esc($pc, 'attr') ?>]" value="<?= esc((string) ($pkValues[$pc] ?? ''), 'attr') ?>">
        <?php endforeach; ?>

        <?php foreach ($tableMeta as $col): ?>
            <?php $nm = (string) ($col->name ?? ''); ?>
            <?php if ($nm === '') {
                continue;
            } ?>
            <?php
            $rawVal = $row[$nm] ?? null;
            if (is_scalar($rawVal) || $rawVal === null) {
                $val = (string) $rawVal;
            } else {
                $enc = json_encode($rawVal, JSON_UNESCAPED_UNICODE);
                $val = is_string($enc) ? $enc : '';
            }
            $ui   = (string) ($col->ui_input ?? 'text');
            $step = (string) ($col->ui_number_step ?? '');
            if ($ui === 'number' && $step === '') {
                $step = 'any';
            }
            $typeHint = trim((string) ($col->type ?? ''));

            $boolSel = '';
            if ($ui === 'bool_select') {
                if ($rawVal === false || $rawVal === 0 || $rawVal === '0' || $rawVal === 'f' || $rawVal === 'F' || $rawVal === 'false' || $rawVal === 'FALSE') {
                    $boolSel = 'f';
                } elseif ($rawVal === true || $rawVal === 1 || $rawVal === '1' || $rawVal === 't' || $rawVal === 'T' || $rawVal === 'true' || $rawVal === 'TRUE') {
                    $boolSel = 't';
                } elseif ($rawVal === null || $rawVal === '') {
                    $boolSel = '';
                } else {
                    $boolSel = strtolower((string) $rawVal) === 'f' ? 'f' : 't';
                }
            }
            ?>
            <label class="field" for="f_<?= esc($nm, 'attr') ?>"><?= esc($nm) ?><?php if ($typeHint !== ''): ?> <span class="muted">(<?= esc($typeHint) ?>)</span><?php endif; ?></label>
            <?php if ($ui === 'bool_select'): ?>
                <select class="inp" id="f_<?= esc($nm, 'attr') ?>" name="data[<?= esc($nm, 'attr') ?>]">
                    <?php if (! empty($col->nullable)): ?>
                        <option value=""<?= $boolSel === '' ? ' selected' : '' ?>>(null)</option>
                    <?php endif; ?>
                    <option value="f"<?= $boolSel === 'f' ? ' selected' : '' ?>>false</option>
                    <option value="t"<?= $boolSel === 't' ? ' selected' : '' ?>>true</option>
                </select>
            <?php elseif ($ui === 'number'): ?>
                <input class="inp" type="number" id="f_<?= esc($nm, 'attr') ?>" name="data[<?= esc($nm, 'attr') ?>]" value="<?= esc($val, 'attr') ?>" step="<?= esc($step, 'attr') ?>">
            <?php elseif ($ui === 'textarea'): ?>
                <textarea class="inp" id="f_<?= esc($nm, 'attr') ?>" name="data[<?= esc($nm, 'attr') ?>]" rows="6" cols="60"><?= esc($val) ?></textarea>
            <?php else: ?>
                <input class="inp" type="text" id="f_<?= esc($nm, 'attr') ?>" name="data[<?= esc($nm, 'attr') ?>]" value="<?= esc($val, 'attr') ?>">
            <?php endif; ?>
        <?php endforeach; ?>
        <p style="margin-top:16px;"><button type="submit" class="btn">Update</button></p>
    </form>
<?php endif; ?>
