<?php
/** @var string $tableName */
/** @var array<string, string> $ctxQuery */

$tableName = $tableName ?? '';
$ctxQuery  = $ctxQuery ?? [];
?>

<?php if (! empty($error)): ?>
    <div class="error"><?= esc($error) ?></div>
<?php endif; ?>

<h2>Drop table</h2>
<p>This permanently removes <strong><?= esc($tableName) ?></strong> and all of its data.</p>

<form method="post" action="<?= site_url('database/table/' . rawurlencode($tableName) . '/drop') . ($ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : '') ?>">
    <?= csrf_field() ?>
    <label class="field" for="confirm">Type the table name to confirm</label>
    <input class="inp" id="confirm" name="confirm" value="" autocomplete="off">
    <p style="margin-top:16px;">
        <button type="submit" class="btn danger">Drop table</button>
        <a class="navbtn" href="<?= esc(site_url('database/table/' . rawurlencode($tableName) . '/structure') . ($ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : ''), 'attr') ?>" style="margin-left:8px;">Cancel</a>
    </p>
</form>
