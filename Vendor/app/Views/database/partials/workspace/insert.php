<?php
/** @var string $tableName */
/** @var list<object> $tableMeta */
/** @var array<string, string> $ctxQuery */

$tableName = $tableName ?? '';
$tableMeta = $tableMeta ?? [];
$ctxQuery  = $ctxQuery ?? [];
?>

<?php if (! empty($message)): ?>
    <div class="ok"><?= esc($message) ?></div>
<?php endif; ?>
<?php if (! empty($error)): ?>
    <div class="error"><?= esc($error) ?></div>
<?php endif; ?>

<h2>Insert into <?= esc($tableName) ?></h2>
<p class="muted">For auto-increment, serial, identity, or UUID-default columns, leave the field blank so the database applies its default.</p>

<form method="post" action="<?= site_url('database/table/' . rawurlencode($tableName) . '/insert') . ($ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : '') ?>">
    <?= csrf_field() ?>
    <?php foreach ($tableMeta as $col): ?>
        <?php $nm = (string) ($col->name ?? ''); ?>
        <?php if ($nm === '') {
            continue;
        } ?>
        <?php
        $ui   = (string) ($col->ui_input ?? 'text');
        $step = (string) ($col->ui_number_step ?? '');
        if ($ui === 'number' && $step === '') {
            $step = 'any';
        }
        $typeHint = trim((string) ($col->type ?? ''));
        ?>
        <label class="field" for="f_<?= esc($nm, 'attr') ?>"><?= esc($nm) ?><?php if ($typeHint !== ''): ?> <span class="muted">(<?= esc($typeHint) ?>)</span><?php endif; ?></label>
        <?php if ($ui === 'bool_select'): ?>
            <select class="inp" id="f_<?= esc($nm, 'attr') ?>" name="data[<?= esc($nm, 'attr') ?>]">
                <?php if (! empty($col->nullable)): ?>
                    <option value="" selected>(null)</option>
                <?php endif; ?>
                <option value="f"<?= empty($col->nullable) ? ' selected' : '' ?>>false</option>
                <option value="t">true</option>
            </select>
        <?php elseif ($ui === 'number'): ?>
            <input class="inp" type="number" id="f_<?= esc($nm, 'attr') ?>" name="data[<?= esc($nm, 'attr') ?>]" value="" step="<?= esc($step, 'attr') ?>">
        <?php elseif ($ui === 'textarea'): ?>
            <textarea class="inp" id="f_<?= esc($nm, 'attr') ?>" name="data[<?= esc($nm, 'attr') ?>]" rows="6" cols="60"></textarea>
        <?php else: ?>
            <input class="inp" type="text" id="f_<?= esc($nm, 'attr') ?>" name="data[<?= esc($nm, 'attr') ?>]" value="">
        <?php endif; ?>
    <?php endforeach; ?>
    <p style="margin-top:16px;"><button type="submit" class="btn">Insert row</button></p>
</form>
