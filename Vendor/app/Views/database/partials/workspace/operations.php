<?php
/** @var string $tableName */
/** @var array<string, string> $ctxQuery */
/** @var string|null $error */

$tableName = $tableName ?? '';
$ctxQuery  = $ctxQuery ?? [];
$error     = $error ?? null;
$opUrl     = site_url('database/table/' . rawurlencode($tableName) . '/operations')
    . ($ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : '');
?>

<?php if (! empty($error)): ?>
    <div class="error"><?= esc((string) $error) ?></div>
<?php endif; ?>

<h2>Operations: <?= esc($tableName) ?></h2>
<p class="muted">phpMyAdmin-style maintenance: empty all rows, copy the table with data, or rename the table. Destructive actions require explicit confirmation.</p>

<h3>Empty table (TRUNCATE)</h3>
<p class="muted">Removes every row. For PostgreSQL, identity sequences are reset when supported.</p>
<form method="post" action="<?= esc($opUrl, 'attr') ?>" onsubmit="return confirm('Remove ALL rows from <?= esc($tableName, 'js') ?>?');">
    <?= csrf_field() ?>
    <input type="hidden" name="op" value="truncate">
    <label class="field">Type table name <strong><?= esc($tableName) ?></strong> to confirm</label>
    <input class="inp" type="text" name="confirm_truncate" value="" placeholder="<?= esc($tableName, 'attr') ?>" autocomplete="off" style="max-width:20rem;">
    <button type="submit" class="btn danger" style="margin-left:8px;">Empty table</button>
</form>

<h3 style="margin-top:28px;">Copy table</h3>
<p class="muted">Creates a new table with the same rows (structure is reproduced as closely as the database allows).</p>
<form method="post" action="<?= esc($opUrl, 'attr') ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="op" value="copy">
    <label class="field" for="copy_name">New table name</label>
    <input class="inp" id="copy_name" type="text" name="copy_name" required maxlength="64" pattern="[A-Za-z0-9_]+" title="Letters, digits, underscores" placeholder="<?= esc($tableName . '_copy', 'attr') ?>" autocomplete="off" style="max-width:20rem;">
    <button type="submit" class="btn" style="margin-left:8px;">Copy</button>
</form>

<h3 style="margin-top:28px;">Rename / move table</h3>
<p class="muted">Renames this table in the current database (same database only).</p>
<form method="post" action="<?= esc($opUrl, 'attr') ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="op" value="rename">
    <label class="field" for="new_name">New table name</label>
    <input class="inp" id="new_name" type="text" name="new_name" required maxlength="64" pattern="[A-Za-z0-9_]+" title="Letters, digits, underscores" autocomplete="off" style="max-width:20rem;">
    <button type="submit" class="btn" style="margin-left:8px;">Rename</button>
</form>
