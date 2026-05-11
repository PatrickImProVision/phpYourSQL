<style>
    body { font-family: Arial, sans-serif; margin: 0; background: #f5f7fb; color: #222; }
    .top { background: #142a66; color: #fff; padding: 14px 18px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; }
    .top a { color: #fff; text-decoration: none; margin-left: 10px; }
    .main-tabs-wrap { background: #eceff4; border-bottom: 1px solid #c9d6e5; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; padding: 0 14px; }
    .main-tabs { display: flex; flex-wrap: wrap; gap: 0; align-items: stretch; }
    .main-tab { display: inline-block; padding: 11px 18px; color: #1a2d66; text-decoration: none; font-weight: 600; font-size: 14px; border: 1px solid transparent; border-bottom: none; margin-bottom: -1px; border-radius: 8px 8px 0 0; }
    .main-tab:hover { background: #dfe6f5; color: #0a1a4d; }
    .main-tab.on { background: #fff; border-color: #c9d6e5; color: #0a1a4d; border-bottom-color: #fff; position: relative; z-index: 1; }
    .main-tabs-db { font-size: 13px; color: #3d4f6f; padding: 8px 0; max-width: 50%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .wrap { display: grid; grid-template-columns: 240px minmax(0, 1fr); gap: 14px; padding: 14px; max-width: 100%; box-sizing: border-box; }
    .wrap.single { grid-template-columns: 1fr; }
    .card { background: #fff; border-radius: 10px; padding: 12px; box-shadow: 0 3px 12px rgba(0,0,0,.06); }
    h2 { margin-top: 0; }
    ul.tables { list-style: none; padding: 0; margin: 0; max-height: 75vh; overflow: auto; }
    ul.tables li a { display: block; padding: 7px 8px; border-radius: 6px; text-decoration: none; color: #213; }
    ul.tables li a:hover { background: #edf2ff; }
    ul.tables li a.active { background: #dce7ff; font-weight: 700; }
    table.data { width: 100%; border-collapse: collapse; font-size: 14px; }
    table.data th, table.data td { border: 1px solid #dbe2ee; padding: 6px 8px; text-align: left; vertical-align: top; word-break: break-word; }
    table.data th { background: #f0f4fb; }
    .muted { color: #5b667a; font-size: 13px; }
    .error { background: #fee; border: 1px solid #f8b3b3; color: #8a1f1f; padding: 10px; border-radius: 8px; margin-bottom: 10px; }
    .ok { background: #ecfff2; border: 1px solid #a6e0bb; color: #175b2d; padding: 10px; border-radius: 8px; margin-bottom: 10px; }
    .table-empty-msg { margin: 12px 0 16px; padding: 16px 18px; border-radius: 8px; background: #eef2fa; border: 1px solid #c9d6e5; color: #1a2d66; font-size: 15px; font-weight: 600; }
    .navrow { margin-bottom: 14px; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .navbtn { display: inline-block; padding: 8px 12px; border-radius: 8px; background: #edf2ff; color: #1a2d66 !important; text-decoration: none; font-weight: 600; border: 1px solid #c9d6f5; }
    .navbtn.on { background: #1744d1; color: #fff !important; border-color: #1744d1; }
    .pager { margin: 12px 0; display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
    .pager a { color: #1744d1; }
    textarea.sql { width: 100%; min-height: 160px; font-family: Consolas, monospace; font-size: 13px; padding: 10px; border-radius: 8px; border: 1px solid #cfd6e0; box-sizing: border-box; }
    label.field { font-weight: 600; display: block; margin: 10px 0 4px; }
    input.inp, select.inp { width: 100%; max-width: 520px; padding: 8px; border-radius: 8px; border: 1px solid #cfd6e0; box-sizing: border-box; }
    button.btn, .btnlink { background: #1744d1; border: 0; color: #fff; padding: 10px 14px; border-radius: 8px; cursor: pointer; text-decoration: none; display: inline-block; }
    button.btn.danger { background: #b42318; }
    button.btn.secondary { background: #4a5568; }
    .row-actions { white-space: nowrap; }
    .row-actions a { color: #1744d1; text-decoration: none; }
    .row-actions a:hover { text-decoration: underline; }
    .row-actions-sep { color: #94a3b8; user-select: none; }
    .row-actions-form { display: inline; margin: 0; padding: 0; }
    .row-actions button.link-like {
        display: inline;
        margin: 0;
        padding: 0;
        border: 0;
        background: none;
        font: inherit;
        color: #1744d1;
        cursor: pointer;
        text-decoration: none;
    }
    .row-actions button.link-like:hover { text-decoration: underline; color: #0d2f9a; }
    @media (max-width: 1100px) {
        .wrap { grid-template-columns: 220px minmax(0, 1fr); }
    }
    @media (max-width: 860px) {
        .wrap { grid-template-columns: 1fr; }
    }
</style>
