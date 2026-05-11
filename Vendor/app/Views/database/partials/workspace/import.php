<?php
/** @var string $importSql */
/** @var array<string, string> $ctxQuery */

$importSql = $importSql ?? '';
$ctxQuery  = $ctxQuery ?? [];
?>
<h2>Import</h2>
<p class="muted">Run SQL from a file and/or the text box. Statements must end with <code>;</code>. Semicolons inside strings can break parsing—use the SQL tab for complex scripts. Max 500 statements, 2 MB file.</p>

<?php if (! empty($message)): ?>
    <div class="ok"><?= esc($message) ?></div>
<?php endif; ?>
<?php if (! empty($error)): ?>
    <div class="error"><?= esc($error) ?></div>
<?php endif; ?>

<form method="post" action="<?= site_url('database/import') . ($ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : '') ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <label class="field" for="import_sql">SQL</label>
    <textarea class="sql" id="import_sql" name="import_sql" rows="12" spellcheck="false"><?= esc($importSql) ?></textarea>

    <label class="field" for="sql_file">SQL file (optional)</label>
    <input class="inp" type="file" id="sql_file" name="sql_file" accept=".sql,.txt,text/plain">

    <p style="margin-top:16px;"><button type="submit" class="btn">Go</button></p>
</form>
