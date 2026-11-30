<style>
.er-screen { --er-g: var(--color-primary, #43672b); --er-line: var(--theme-border, #e5e7eb); --er-soft: color-mix(in srgb, var(--er-g) 12%, var(--theme-surface, #fff)); }
.er-bar { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin: 0 0 16px; }
.er-bar a { text-decoration: none; }
.er-bar .forma-button { display: inline-flex; align-items: center; gap: 8px; }
.er-bar .forma-button i, .er-bar .forma-button svg { width: 16px; height: 16px; }
.er-box { border: 1px solid var(--er-line); border-radius: 12px; background: var(--theme-surface, #fff); overflow: hidden; margin: 0 0 14px; }
.er-table { width: 100%; border-collapse: collapse; margin: 0; }
.er-table th { text-align: left; font-weight: 600; font-size: 14px; padding: 14px 20px; background: var(--theme-surface-muted, #f3f4f6); border-bottom: 1px solid var(--er-line); color: var(--theme-text, #323338); }
.er-table td { padding: 14px 20px; border-top: 1px solid var(--er-line); vertical-align: middle; font-size: 14px; }
.er-table tbody tr:first-child td { border-top: 0; }
.er-table .er-c1 { width: 24%; }
.er-table .er-c3 { width: 170px; text-align: right; white-space: nowrap; }
.er-name { font-weight: 600; font-size: 14px; }
.er-count { display: block; font-size: 12px; color: var(--theme-text-muted, #6b7280); font-weight: 400; margin-top: 2px; }
.er-pickrow td { background: var(--theme-surface-muted, #f8f9fb); }
.er-tags { display: flex; flex-wrap: wrap; gap: 6px; }
.er-tag { display: inline-flex; align-items: center; gap: 2px; background: var(--er-soft); color: var(--theme-text, #323338); border-radius: 999px; padding: 3px 4px 3px 12px; font-size: 13px; }
.er-tag button { border: 0; background: transparent; cursor: pointer; font-size: 16px; line-height: 1; padding: 0 6px; color: inherit; min-height: 0; }
.er-tag button:hover { color: #b42318; }
.er-none, .er-empty { margin: 0; font-size: 13px; color: var(--theme-text-muted, #6b7280); }
.er-empty { padding: 16px 20px; }
.er-add { border: 1px solid var(--er-g); color: var(--er-g); background: transparent; border-radius: 8px; padding: 6px 14px; font-size: 13px; cursor: pointer; }
.er-add:hover { background: var(--er-soft); }
.er-pick { max-width: 720px; }
.er-search { position: relative; }
.er-search svg { position: absolute; right: 12px; left: auto; top: 50%; margin-top: -9px; width: 18px; height: 18px; color: var(--theme-text-muted, #6b7280); pointer-events: none; }
.er-search input[type=search] { width: 100%; box-sizing: border-box; height: 42px; padding: 6px 40px 6px 12px !important; font-size: 14px; border: 1px solid var(--theme-border, #d0d5dd); border-radius: 8px; background: var(--theme-surface, #fff); outline: 0; box-shadow: none; }
.er-search input[type=search]:focus { border-color: var(--er-g); box-shadow: 0 0 0 3px color-mix(in srgb, var(--er-g) 18%, transparent); }
.er-list { max-height: 220px; overflow: auto; border: 1px solid var(--er-line); border-radius: 8px; margin: 8px 0; }
.er-item { display: flex; align-items: center; gap: 10px; padding: 8px 12px; border-bottom: 1px solid var(--er-line); font-size: 13px; cursor: pointer; margin: 0; font-weight: 400; }
.er-item:last-child { border-bottom: 0; }
.er-item:hover { background: var(--er-soft); }
.er-item input { margin: 0; }
@media (max-width: 767px) {
  .er-table, .er-table tbody, .er-table tr, .er-table td { display: block; width: 100%; box-sizing: border-box; }
  .er-table thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }
  .er-table .er-c1, .er-table .er-c3 { width: 100%; text-align: left; }
  .er-table td { border-top: 0; padding: 8px 16px; }
  .er-table tr.er-datarow { border-top: 1px solid var(--er-line); padding: 6px 0; }
  .er-table tbody tr.er-datarow:first-child { border-top: 0; }
}
.er-foot { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; font-size: 12px; color: var(--theme-text-muted, #6b7280); }
</style>
