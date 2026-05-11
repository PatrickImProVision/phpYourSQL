<?php
/** @var string $sql */
/** @var array<string, mixed>|null $result */
/** @var array<string, string> $ctxQuery */

$sql    = $sql ?? '';
$result = $result ?? null;
$ctxQuery = $ctxQuery ?? [];
?>

<?php if (! empty($error)): ?>
    <div class="error"><?= esc($error) ?></div>
<?php endif; ?>

<h2>SQL</h2>
<p class="muted">Runs in the connected database. SELECT results appear below; other statements report affected rows.</p>

<form method="post" action="<?= site_url('database/sql') . ($ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : '') ?>">
    <?= csrf_field() ?>
    <textarea class="sql" name="sql" spellcheck="false"><?= esc($sql) ?></textarea>
    <p><button type="submit" class="btn">Execute</button></p>
</form>

<?php if (is_array($result)): ?>
    <?php if (($result['type'] ?? '') === 'error'): ?>
        <div class="error"><?= esc((string) ($result['error'] ?? 'Error')) ?></div>
    <?php elseif (($result['type'] ?? '') === 'empty'): ?>
        <div class="error"><?= esc((string) ($result['error'] ?? '')) ?></div>
    <?php elseif (($result['type'] ?? '') === 'select'): ?>
        <h3>Result</h3>
        <?php $resRows = $result['rows'] ?? []; ?>
        <?php if ($resRows === []): ?>
            <p class="muted">0 rows.</p>
        <?php else: ?>
            <div style="overflow:auto;">
                <table class="data">
                    <thead>
                    <tr>
                        <?php foreach (array_keys($resRows[0]) as $h): ?>
                            <th><?= esc((string) $h) ?></th>
                        <?php endforeach; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($resRows as $r): ?>
                        <tr>
                            <?php foreach ($r as $cell): ?>
                                <td><?= esc(is_scalar($cell) || $cell === null ? (string) $cell : json_encode($cell)) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php elseif (($result['type'] ?? '') === 'command'): ?>
        <div class="ok">Statement executed. Affected rows: <?= esc((string) ($result['affected'] ?? '?')) ?></div>
    <?php endif; ?>
<?php endif; ?>
