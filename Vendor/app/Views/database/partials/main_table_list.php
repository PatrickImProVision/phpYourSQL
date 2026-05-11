<?php
/** @var array<string, string> $ctxQuery */
/** @var list<string> $tables */

$ctxQuery = $ctxQuery ?? [];
$tables   = $tables ?? [];

$createTableUrl = site_url('database/create-table');
?>
<h2>Tables</h2>
<p class="muted">Select a table to browse rows, open <strong>Structure</strong> to change columns or keys, <strong>Insert</strong> to add a row, or <strong>Drop</strong> to remove a table (with confirmation). Use the top bar for SQL, or start a new table below.</p>

<div style="margin-bottom: 16px; padding: 14px; border: 1px solid #dbe2ee; border-radius: 10px; background: #fafbff;">
    <h3 style="margin: 0 0 10px 0; font-size: 1rem;">Create table</h3>
    <form method="get" action="<?= esc($createTableUrl, 'attr') ?>" class="quick-create-table">
        <?php foreach ($ctxQuery as $qk => $qv): ?>
            <?php if ((string) $qv === '') {
                continue;
            } ?>
            <input type="hidden" name="<?= esc((string) $qk, 'attr') ?>" value="<?= esc((string) $qv, 'attr') ?>">
        <?php endforeach; ?>
        <div style="display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end;">
            <div>
                <label class="field" for="quick_new_table" style="margin-top:0;">Table name</label>
                <input class="inp" id="quick_new_table" name="new_table" required maxlength="64" pattern="[A-Za-z0-9_]+" title="Letters, digits, and underscores only" placeholder="my_table" autocomplete="off">
            </div>
            <div>
                <label class="field" for="quick_field_count" style="margin-top:0;">Number of fields</label>
                <input class="inp" id="quick_field_count" name="field_count" type="number" min="1" max="25" value="4" required style="max-width: 120px;">
            </div>
            <div>
                <button type="submit" class="btn">Create table</button>
            </div>
        </div>
        <p class="muted" style="margin: 10px 0 0 0; font-size: 12px;">Opens the table designer with this many empty columns. You still set each column name and type there.</p>
    </form>
</div>

<?php if ($tables === []): ?>
    <p class="muted">No tables in this database.</p>
<?php else: ?>
    <table class="data">
        <thead>
        <tr>
            <th>Table</th>
            <th>Actions</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($tables as $t): ?>
            <tr>
                <td><?= esc($t) ?></td>
                <?= view('database/partials/table_row_actions', ['table' => $t, 'ctxQuery' => $ctxQuery]) ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
