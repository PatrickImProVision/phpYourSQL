<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Login</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; background: #f4f6fa; }
        .wrap { max-width: 760px; margin: 28px auto; background: #fff; border-radius: 10px; padding: 24px; box-shadow: 0 6px 20px rgba(0,0,0,.08); }
        h1 { margin-top: 0; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        label { font-weight: 600; display: block; margin-bottom: 6px; }
        input, select { width: 100%; padding: 10px; border: 1px solid #cfd6e0; border-radius: 8px; box-sizing: border-box; }
        .full { grid-column: 1 / -1; }
        .error { background: #fee; border: 1px solid #f8b3b3; color: #8a1f1f; padding: 10px; border-radius: 8px; margin-bottom: 12px; }
        .ok { background: #ecfff2; border: 1px solid #a6e0bb; color: #175b2d; padding: 10px; border-radius: 8px; margin-bottom: 12px; }
        .actions { margin-top: 16px; }
        button { background: #1744d1; border: 0; color: #fff; padding: 10px 14px; border-radius: 8px; cursor: pointer; }
        small { color: #4a5568; }
    </style>
</head>
<body>
<div class="wrap">
    <h1>Database Login</h1>
    <p>Enter connection details, test connection, then configuration is saved to <code>Config/Database.php</code>.</p>

    <?php if (! empty($message)): ?>
        <div class="ok"><?= esc($message) ?></div>
    <?php endif; ?>

    <?php if (! empty($error)): ?>
        <div class="error"><?= esc($error) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= site_url('database/login') ?>">
        <?= csrf_field() ?>
        <div class="grid">
            <div class="full">
                <label for="driver">Driver</label>
                <select id="driver" name="driver">
                    <?php foreach ($drivers as $key => $label): ?>
                        <option value="<?= esc($key) ?>" <?= ($form['driver'] ?? '') === $key ? 'selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="hostname">Host Name</label>
                <input id="hostname" name="hostname" value="<?= esc($form['hostname'] ?? '') ?>" placeholder="localhost">
            </div>
            <div>
                <label for="port">Host Port</label>
                <input id="port" name="port" value="<?= esc($form['port'] ?? '') ?>" placeholder="3306">
            </div>
            <div>
                <label for="username">Host User</label>
                <input id="username" name="username" value="<?= esc($form['username'] ?? '') ?>" placeholder="root">
            </div>
            <div>
                <label for="password">Host Password</label>
                <input id="password" type="password" name="password" value="<?= esc($form['password'] ?? '') ?>">
            </div>
            <div class="full">
                <label for="database">Host Database Name</label>
                <input id="database" name="database" value="<?= esc($form['database'] ?? '') ?>" placeholder="my_database">
                <small>For SQLite3, enter database file path.</small>
            </div>
        </div>
        <div class="actions">
            <button type="submit" name="action" value="test">Test Connection</button>
            <button type="submit" name="action" value="save">Save Config</button>
        </div>
    </form>
</div>
</body>
</html>
