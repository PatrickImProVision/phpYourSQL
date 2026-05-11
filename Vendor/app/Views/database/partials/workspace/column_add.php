<?php
/** @var string $tableName */
/** @var array<string, string> $ctxQuery */

$tableName = $tableName ?? '';
$ctxQuery  = $ctxQuery ?? [];
$formName  = $formColumnName ?? '';
$formDef   = $formColumnDefinition ?? '';
?>
<?php if (! empty($message)): ?>
    <div class="ok"><?= esc($message) ?></div>
<?php endif; ?>
<?php if (! empty($error)): ?>
    <div class="error"><?= esc($error) ?></div>
<?php endif; ?>

<h2>Add column: <?= esc($tableName) ?></h2>
<p class="muted">Column name: letters, digits, and underscore only. Definition is the SQL fragment after the column name (for example <code>INT NOT NULL</code> on MySQL, <code>TEXT</code> on PostgreSQL).</p>

<form method="post" action="<?= site_url('database/table/' . rawurlencode($tableName) . '/column/add') . ($ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : '') ?>">
    <?= csrf_field() ?>
    <label class="field" for="column_name">Column name</label>
    <input class="inp" id="column_name" name="column_name" value="<?= esc($formName, 'attr') ?>" autocomplete="off" required>

    <label class="field" for="column_definition">Column definition</label>
    <textarea class="inp" id="column_definition" name="column_definition" rows="3" style="width:100%;max-width:640px;"><?= esc($formDef) ?></textarea>

    <p style="margin-top:16px;">
        <button type="submit" class="btn">Add column</button>
        <a class="navbtn" href="<?= esc(site_url('database/table/' . rawurlencode($tableName) . '/structure') . ($ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : ''), 'attr') ?>" style="margin-left:8px;">Cancel</a>
    </p>
</form>
