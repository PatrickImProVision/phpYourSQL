<?php
/** @var string $tableName */
/** @var string $columnName */
/** @var string $columnHint */
/** @var array<string, string> $ctxQuery */

$tableName  = $tableName ?? '';
$columnName = $columnName ?? '';
$columnHint = $columnHint ?? '';
$ctxQuery   = $ctxQuery ?? [];
$formDef    = $formNewDefinition ?? '';
?>
<?php if (! empty($message)): ?>
    <div class="ok"><?= esc($message) ?></div>
<?php endif; ?>
<?php if (! empty($error)): ?>
    <div class="error"><?= esc($error) ?></div>
<?php endif; ?>

<h2>Change column: <?= esc($tableName) ?>.<?= esc($columnName) ?></h2>
<?php if ($columnHint !== ''): ?>
    <p class="muted">Current (hint): <?= esc($columnHint) ?></p>
<?php endif; ?>
<p class="muted">Enter the new definition for this column (the part after the column name in <code>ALTER TABLE</code>). On MySQL this is used with <code>MODIFY COLUMN</code>; on PostgreSQL with <code>TYPE</code>. SQLite cannot change columns here—use SQL instead.</p>

<form method="post" action="<?= site_url('database/table/' . rawurlencode($tableName) . '/column/' . rawurlencode($columnName) . '/edit') . ($ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : '') ?>">
    <?= csrf_field() ?>
    <label class="field" for="new_definition">New definition</label>
    <textarea class="inp" id="new_definition" name="new_definition" rows="3" style="width:100%;max-width:640px;" required><?= esc($formDef) ?></textarea>

    <p style="margin-top:16px;">
        <button type="submit" class="btn">Save</button>
        <a class="navbtn" href="<?= esc(site_url('database/table/' . rawurlencode($tableName) . '/structure') . ($ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : ''), 'attr') ?>" style="margin-left:8px;">Cancel</a>
    </p>
</form>
