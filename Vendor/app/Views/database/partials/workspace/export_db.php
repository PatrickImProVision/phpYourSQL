<?php
/** @var list<string> $tables */
/** @var array<string, string> $ctxQuery */
/** @var string $exportDriver */

$tables        = $tables ?? [];
$ctxQuery      = $ctxQuery ?? [];
$exportDriver  = $exportDriver ?? '';
$exportAction  = site_url('database/export') . ($ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : '');
$isMysql       = $exportDriver === 'MySQLi';
$isPostgres    = $exportDriver === 'Postgre';
$isSqlite      = $exportDriver === 'SQLite3';
?>
<h2>Export</h2>
<p class="muted">Formats: <strong>CSV</strong>, in-app <strong>SQL</strong> (structure only, data only, or both), or <strong>Native dump</strong> (<code>pg_dump</code>, <code>mysqldump</code>, or <code>sqlite3 .dump</code>) for a vendor-accurate text dump. Native requires the client binary on the server, <code>proc_open</code> enabled, and is configurable in <code>app/Config/DumpExport.php</code>. SQL/Native can be viewed in the browser or downloaded; gzip is optional. Multiple tables as in-app SQL default to one combined file; native multi-table passes table filters to the CLI where supported. SQLite native always dumps the <strong>whole database file</strong>.</p>

<?php if ($tables === []): ?>
    <p class="muted">No tables in this database.</p>
<?php else: ?>
    <form method="post" action="<?= esc($exportAction, 'attr') ?>" id="export-tables-form">
        <?= csrf_field() ?>

        <fieldset style="margin:14px 0;padding:12px 14px;border:1px solid #dbe2ee;border-radius:10px;">
            <legend style="font-weight:700;">Format &amp; delivery</legend>
            <label class="field" style="display:inline-block;margin-right:18px;">
                <input type="radio" name="export_format" value="csv" checked id="export_fmt_csv">
                CSV (spreadsheet)
            </label>
            <label class="field" style="display:inline-block;margin-right:18px;">
                <input type="radio" name="export_format" value="sql" id="export_fmt_sql">
                SQL (structure and/or data)
            </label>
            <label class="field" style="display:inline-block;margin-right:18px;">
                <input type="radio" name="export_format" value="native" id="export_fmt_native">
                Native dump (CLI)
            </label>
            <div id="export-delivery-block" style="margin-top:10px;display:none;">
                <span class="field" style="font-weight:600;margin-right:12px;">File / browser:</span>
                <label style="margin-right:14px;"><input type="radio" name="export_delivery" value="file" checked> Download file</label>
                <label><input type="radio" name="export_delivery" value="view"> View as text (in browser)</label>
                <label style="margin-left:18px;">
                    <input type="checkbox" name="compress_gzip" value="1">
                    Gzip file (<code>.sql.gz</code>, download only)
                </label>
            </div>
            <div style="margin-top:10px;">
                <label class="field" for="csv_max_rows">Max rows per table (CSV)</label>
                <input class="inp" type="number" name="csv_max_rows" id="csv_max_rows" value="10000" min="1" max="50000" style="width:7rem;">
                <span id="sql-max-rows-wrap">
                    <label class="field" for="sql_max_rows" style="margin-left:16px;">Max rows per table (SQL data)</label>
                    <input class="inp" type="number" name="sql_max_rows" id="sql_max_rows" value="10000" min="1" max="50000" style="width:7rem;">
                </span>
            </div>
        </fieldset>

        <fieldset id="export-sql-options" style="margin:14px 0;padding:12px 14px;border:1px solid #dbe2ee;border-radius:10px;display:none;">
            <legend style="font-weight:700;">SQL dump options</legend>
            <p style="margin:0 0 10px 0;font-size:13px;" class="muted">Choose what to export, then tune details (phpMyAdmin-style).</p>
            <p style="margin:0 0 12px 0;">
                <span class="field" style="font-weight:600;margin-right:10px;">Export</span>
                <label style="margin-right:14px;"><input type="radio" name="sql_export_contents" value="both" id="sql_export_both" checked> Structure + data</label>
                <label style="margin-right:14px;"><input type="radio" name="sql_export_contents" value="schema" id="sql_export_schema"> Structure only</label>
                <label><input type="radio" name="sql_export_contents" value="data" id="sql_export_data"> Data only</label>
            </p>
            <div id="sql-general-options" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:8px 20px;margin-bottom:10px;">
                <label><input type="hidden" name="sql_header_comments" value="0"><input type="checkbox" name="sql_header_comments" value="1" checked> Header comments (date, driver)</label>
                <label><input type="hidden" name="sql_transaction" value="0"><input type="checkbox" name="sql_transaction" value="1"> Wrap in transaction (BEGIN/COMMIT)</label>
            </div>
            <div id="sql-structure-options" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:8px 20px;">
                <label><input type="checkbox" name="sql_drop_table" value="1"> Add <code>DROP TABLE IF EXISTS</code></label>
                <label><input type="checkbox" name="sql_if_not_exists" value="1"> <code>CREATE TABLE IF NOT EXISTS</code></label>
            </div>
            <div id="sql-data-only-block" style="margin-top:12px;">
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:8px 20px;">
                    <label><input type="hidden" name="sql_column_names" value="0"><input type="checkbox" name="sql_column_names" value="1" checked> Column names in INSERTs</label>
                    <label><input type="hidden" name="sql_extended_insert" value="0"><input type="checkbox" name="sql_extended_insert" value="1" checked> Extended inserts (batched VALUES)</label>
                </div>
                <p style="margin:12px 0 6px;">
                    <label class="field" for="sql_before_data">Before inserting data</label>
                    <select class="inp" name="sql_before_data" id="sql_before_data" style="min-width:12rem;">
                        <option value="none" selected>None</option>
                        <option value="truncate">TRUNCATE table</option>
                        <option value="delete">DELETE FROM table</option>
                    </select>
                    <label class="field" for="sql_batch_size" style="margin-left:16px;">Insert batch size</label>
                    <input class="inp" type="number" name="sql_batch_size" id="sql_batch_size" value="400" min="1" max="2000" style="width:5rem;" title="Rows per INSERT when extended inserts are on">
                </p>
                <?php if ($isMysql): ?>
                    <p style="margin:8px 0;font-size:13px;font-weight:600;">MySQL / MariaDB (data)</p>
                    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:6px;">
                        <label><input type="hidden" name="sql_disable_fk" value="0"><input type="checkbox" name="sql_disable_fk" value="1"> Disable foreign key checks</label>
                        <label><input type="hidden" name="sql_lock_tables" value="0"><input type="checkbox" name="sql_lock_tables" value="1"> LOCK TABLES (single table only)</label>
                        <label><input type="hidden" name="sql_insert_ignore" value="0"><input type="checkbox" name="sql_insert_ignore" value="1"> INSERT IGNORE</label>
                        <label><input type="hidden" name="sql_replace_into" value="0"><input type="checkbox" name="sql_replace_into" value="1"> REPLACE INTO</label>
                    </div>
                <?php else: ?>
                    <?php foreach (['sql_disable_fk', 'sql_lock_tables', 'sql_insert_ignore', 'sql_replace_into'] as $h): ?>
                        <input type="hidden" name="<?= esc($h, 'attr') ?>" value="0">
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <p style="margin:14px 0 6px;" class="muted" id="export-multi-sql-hint">
                <label>
                    <input type="checkbox" name="sql_multi_separate_files" value="1" id="sql_multi_separate_files">
                    Multiple tables: one <code>.sql</code> file per table inside a <strong>ZIP</strong> (instead of one combined file). Requires PHP <code>zip</code>.
                </label>
            </p>
        </fieldset>

        <fieldset id="export-native-options" style="margin:14px 0;padding:12px 14px;border:1px solid #dbe2ee;border-radius:10px;display:none;">
            <legend style="font-weight:700;">Native CLI options</legend>
            <p style="margin:0 0 10px 0;font-size:13px;" class="muted">Maps to the real tool’s flags. Requires PHP <code>proc_open</code> and the binary on PATH (or set paths in <code>DumpExport</code> config).</p>
            <p style="margin:8px 0;">
                <span class="field" style="font-weight:600;">Contents</span>
                <label style="margin-left:10px;"><input type="radio" name="dump_contents" value="both" checked> Schema + data</label>
                <label style="margin-left:10px;"><input type="radio" name="dump_contents" value="schema"> Schema only</label>
                <label style="margin-left:10px;"><input type="radio" name="dump_contents" value="data"> Data only</label>
            </p>
            <?php if ($isPostgres): ?>
                <p style="margin:8px 0;font-size:13px;font-weight:600;">PostgreSQL (pg_dump)</p>
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:6px;">
                    <label><input type="checkbox" name="dump_pg_no_owner" value="1"> <code>--no-owner</code></label>
                    <label><input type="checkbox" name="dump_pg_no_acl" value="1"> <code>--no-acl</code></label>
                    <label><input type="checkbox" name="dump_column_inserts" value="1"> <code>--column-inserts</code> (INSERTs instead of COPY)</label>
                </div>
            <?php else: ?>
                <input type="hidden" name="dump_pg_no_owner" value="0">
                <input type="hidden" name="dump_pg_no_acl" value="0">
                <input type="hidden" name="dump_column_inserts" value="0">
            <?php endif; ?>
            <?php if ($isMysql): ?>
                <p style="margin:12px 0 6px;font-size:13px;font-weight:600;">MySQL / MariaDB (mysqldump)</p>
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:6px;">
                    <label><input type="hidden" name="dump_mysql_single_tx" value="0"><input type="checkbox" name="dump_mysql_single_tx" value="1" checked> <code>--single-transaction</code></label>
                    <label><input type="hidden" name="dump_mysql_routines" value="0"><input type="checkbox" name="dump_mysql_routines" value="1" checked> <code>--routines</code></label>
                    <label><input type="hidden" name="dump_mysql_triggers" value="0"><input type="checkbox" name="dump_mysql_triggers" value="1" checked> <code>--triggers</code></label>
                    <label><input type="checkbox" name="dump_mysql_events" value="1"> <code>--events</code></label>
                    <label><input type="checkbox" name="dump_mysql_hex_blob" value="1"> <code>--hex-blob</code></label>
                    <label><input type="checkbox" name="dump_mysql_complete_insert" value="1"> <code>--complete-insert</code></label>
                    <label><input type="checkbox" name="dump_mysql_skip_extended_insert" value="1"> <code>--skip-extended-insert</code></label>
                    <label><input type="checkbox" name="dump_mysql_skip_comments" value="1"> <code>--skip-comments</code></label>
                </div>
            <?php else: ?>
                <?php foreach (['dump_mysql_single_tx', 'dump_mysql_routines', 'dump_mysql_triggers', 'dump_mysql_events', 'dump_mysql_hex_blob', 'dump_mysql_complete_insert', 'dump_mysql_skip_extended_insert', 'dump_mysql_skip_comments'] as $h): ?>
                    <input type="hidden" name="<?= esc($h, 'attr') ?>" value="0">
                <?php endforeach; ?>
            <?php endif; ?>
            <?php if ($isSqlite): ?>
                <p class="muted" style="margin-top:10px;">Native SQLite runs <code>sqlite3 &lt;file&gt; .dump</code> — table checkboxes are ignored for this mode.</p>
            <?php endif; ?>
        </fieldset>

        <p style="margin: 12px 0;">
            <button type="submit" class="btn">Export selected</button>
            <label style="margin-left: 14px; font-weight: 600;">
                <input type="checkbox" id="export-select-all" title="Select or clear all tables">
                Select all
            </label>
        </p>
        <table class="data">
            <thead>
            <tr>
                <th style="width:48px;text-align:center;">Export</th>
                <th>Table</th>
                <th>Quick export</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($tables as $t): ?>
                <?php
                $baseTableUrl = site_url('database/table/' . rawurlencode($t) . '/export');
                $qs          = $ctxQuery !== [] ? ('?' . http_build_query($ctxQuery)) : '';
                $csvUrl      = $baseTableUrl . $qs;
                $sqlUrl      = $baseTableUrl . ($qs !== '' ? $qs . '&' : '?') . 'export_format=sql&export_delivery=file';
                $nativeUrl   = $baseTableUrl . ($qs !== '' ? $qs . '&' : '?') . 'export_format=native&export_delivery=file';
                ?>
                <tr>
                    <td style="text-align:center;">
                        <input type="checkbox" name="tables[]" value="<?= esc($t, 'attr') ?>">
                    </td>
                    <td><?= esc($t) ?></td>
                    <td>
                        <a class="navbtn" href="<?= esc($csvUrl, 'attr') ?>">CSV</a>
                        <a class="navbtn" href="<?= esc($sqlUrl, 'attr') ?>">SQL</a>
                        <a class="navbtn" href="<?= esc($nativeUrl, 'attr') ?>">Native</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </form>
    <script>
        (function () {
            var all = document.getElementById('export-select-all');
            if (all) {
                all.addEventListener('change', function () {
                    document.querySelectorAll('#export-tables-form input[name="tables[]"]').forEach(function (cb) {
                        cb.checked = all.checked;
                    });
                });
            }
            var rCsv = document.getElementById('export_fmt_csv');
            var rSql = document.getElementById('export_fmt_sql');
            var rNat = document.getElementById('export_fmt_native');
            var sqlOpts = document.getElementById('export-sql-options');
            var natOpts = document.getElementById('export-native-options');
            var delBlock = document.getElementById('export-delivery-block');
            var sqlMaxWrap = document.getElementById('sql-max-rows-wrap');
            var sqlStruct = document.getElementById('sql-structure-options');
            var sqlDataBlk = document.getElementById('sql-data-only-block');
            function sqlContentsSync() {
                var schema = document.getElementById('sql_export_schema');
                var dataOnly = document.getElementById('sql_export_data');
                var st = schema && schema.checked;
                var dt = dataOnly && dataOnly.checked;
                if (sqlDataBlk) sqlDataBlk.style.display = st ? 'none' : 'block';
                if (sqlStruct) sqlStruct.style.display = dt ? 'none' : 'block';
                if (sqlMaxWrap) sqlMaxWrap.style.display = (rSql && rSql.checked && !st) ? 'inline' : 'none';
            }
            function sync() {
                var sql = rSql && rSql.checked;
                var nat = rNat && rNat.checked;
                if (sqlOpts) sqlOpts.style.display = sql ? 'block' : 'none';
                if (natOpts) natOpts.style.display = nat ? 'block' : 'none';
                if (delBlock) delBlock.style.display = (sql || nat) ? 'block' : 'none';
                if (!sql && sqlMaxWrap) sqlMaxWrap.style.display = 'none';
                sqlContentsSync();
            }
            ['sql_export_both', 'sql_export_schema', 'sql_export_data'].forEach(function (id) {
                var el = document.getElementById(id);
                if (el) el.addEventListener('change', sqlContentsSync);
            });
            if (rCsv) rCsv.addEventListener('change', sync);
            if (rSql) rSql.addEventListener('change', sync);
            if (rNat) rNat.addEventListener('change', sync);
            sync();
        })();
    </script>
<?php endif; ?>
