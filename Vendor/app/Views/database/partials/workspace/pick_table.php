<?php
/** @var array<string, string> $ctxQuery */
/** @var list<string> $tables */

$ctxQuery = $ctxQuery ?? [];
$tables   = $tables ?? [];
?>
<h2>Tables</h2>
<p class="muted">Pick a table below to <strong>Browse</strong>, open <strong>Structure</strong> to change columns or keys, <strong>Insert</strong> a row, or <strong>Drop</strong> to remove it. Or use SQL / Create table above.</p>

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
