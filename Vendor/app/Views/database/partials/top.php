<?php
/** @var array<string, mixed> $auth */
?>
<div class="top">
    <div>
        <strong>Database Admin</strong>
        <span class="muted">Driver: <?= esc((string) ($auth['DBDriver'] ?? '')) ?> | DB: <?= esc((string) ($auth['database'] ?? '')) ?></span>
    </div>
    <div>
        <a href="<?= site_url('database/login') ?>">Reconnect</a>
        <a href="<?= site_url('database/logout') ?>">Logout</a>
    </div>
</div>
