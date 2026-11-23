<?php
/*
 * Shared look for the Tenant Management and Subscriptions pages (all cloud instances).
 * Colours follow the 1Gov tokens when they are loaded, else the instance's brand colour (--color-primary), else a neutral green.
 * Include it at the top of a view: include_once __DIR__ . '/_ui.php';
 * Wrap the page in <div class="mt">; use the mt-* classes below.
 */
?>
<style>
.mt, .modal {
  --mt-primary: var(--og-primary, var(--color-primary, #177248));
  --mt-primary-fg: var(--og-primary-foreground, var(--color-primary-text, #fff));
  --mt-fg: var(--og-foreground, #18181b);
  --mt-muted: var(--og-muted, #f4f4f5);
  --mt-muted-fg: var(--og-muted-foreground, #71717a);
  --mt-border: var(--og-border, #e4e4e7);
  --mt-card: var(--og-card, #fff);
  --mt-danger: var(--og-destructive, #dc2626);
  --mt-success: var(--og-success, #16a34a);
  --mt-warning: var(--og-warning, #d97706);
  --mt-info: var(--og-info, #2563eb);
  --mt-radius: var(--og-radius, 10px);
  --mt-radius-lg: var(--og-radius-xl, 14px);
  --mt-shadow: var(--og-shadow-sm, 0 1px 2px rgb(0 0 0 / .05));
  --mt-sm: var(--og-text-sm, .875rem);
  --mt-xs: var(--og-text-xs, .75rem);
}
/* the tokens are on .modal too: Bootstrap dialogs often sit outside the page wrapper */
.mt { display: grid; gap: 1.25rem; color: var(--mt-fg); }
.mt *, .mt *::before, .mt *::after { box-sizing: border-box; }
.mt-card { padding: 1.25rem 1.5rem; border: 1px solid var(--mt-border); border-radius: var(--mt-radius-lg); background: var(--mt-card); box-shadow: var(--mt-shadow); min-width: 0; }
.mt-card--flush { padding: 0; overflow: hidden; }
.mt-card h2, .mt-h2 { display: flex; gap: .5rem; align-items: center; margin: 0 0 1rem; font-size: 1rem; font-weight: 600; line-height: 1.4; color: var(--mt-fg); }
.mt-card h2 svg, .mt-card h2 > i, .mt-h2 svg { width: 1.125rem; height: 1.125rem; color: var(--mt-muted-fg); flex: none; }
.mt-card__head { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; justify-content: space-between; padding: 1rem 1.5rem; border-bottom: 1px solid var(--mt-border); }
.mt-card__head h2 { margin: 0; }
.mt-card__body { padding: 1.25rem 1.5rem; }
.mt-sub { margin: .25rem 0 0; color: var(--mt-muted-fg); font-size: var(--mt-sm); }

/* page header */
.mt-page { display: flex; flex-wrap: wrap; gap: 1rem; align-items: center; justify-content: space-between; }
.mt-page__title { min-width: 0; flex: 1 1 18rem; }
.mt-page__title h1 { margin: 0; font-size: 1.375rem; font-weight: 600; line-height: 1.25; color: var(--mt-fg); }
.mt-page__title p { margin: .25rem 0 0; color: var(--mt-muted-fg); font-size: var(--mt-sm); }
.mt-page__actions { display: flex; flex-wrap: wrap; gap: .5rem; }
.mt-avatar { display: grid; place-items: center; flex: none; width: 3.25rem; height: 3.25rem; border-radius: 12px; background: color-mix(in srgb, var(--mt-primary) 12%, transparent); color: var(--mt-primary); font-size: 1.125rem; font-weight: 600; }
.mt-meta { display: flex; flex-wrap: wrap; gap: .5rem .875rem; align-items: center; margin-top: .375rem; color: var(--mt-muted-fg); font-size: var(--mt-sm); }
.mt-meta a { display: inline-flex; gap: .25rem; align-items: center; color: var(--mt-primary); text-decoration: none; }
.mt-meta a:hover { text-decoration: underline; }
.mt-meta svg, .mt-meta i { width: .875rem; height: .875rem; }

/* buttons */
.mt-btn { display: inline-flex; gap: .375rem; align-items: center; justify-content: center; min-height: 2.5rem; padding: 0 1rem; border: 1px solid var(--mt-border); border-radius: var(--mt-radius); background: var(--mt-card); color: var(--mt-fg); font-size: var(--mt-sm); font-weight: 500; line-height: 1; text-decoration: none; white-space: nowrap; cursor: pointer; transition: background .15s, border-color .15s, color .15s; }
.mt-btn:hover { background: var(--mt-muted); color: var(--mt-fg); text-decoration: none; }
.mt-btn svg, .mt-btn i { width: 1rem; height: 1rem; }
.mt-btn--primary { border-color: var(--mt-primary); background: var(--mt-primary); color: var(--mt-primary-fg); }
.mt-btn--primary:hover { background: color-mix(in srgb, var(--mt-primary) 88%, #000); color: var(--mt-primary-fg); }
.mt-btn--danger { border-color: var(--mt-danger); background: var(--mt-danger); color: #fff; }
.mt-btn--danger:hover { background: color-mix(in srgb, var(--mt-danger) 88%, #000); color: #fff; }
.mt-btn--sm { min-height: 2rem; padding: 0 .75rem; font-size: var(--mt-xs); }
.mt-btn:disabled, .mt-btn[aria-disabled="true"] { opacity: .55; cursor: not-allowed; }
.mt-btn:focus-visible, .mt-icon-btn:focus-visible { outline: 2px solid var(--mt-primary); outline-offset: 2px; }
.mt-icon-btn { display: inline-grid; place-items: center; width: 2rem; height: 2rem; padding: 0; border: 1px solid var(--mt-border); border-radius: var(--mt-radius); background: var(--mt-card); color: var(--mt-fg); line-height: 1; cursor: pointer; text-decoration: none; transition: background .15s, border-color .15s, color .15s; }
.mt-icon-btn svg, .mt-icon-btn i { width: 1rem; height: 1rem; }
.mt-icon-btn:hover { border-color: var(--mt-primary); background: color-mix(in srgb, var(--mt-primary) 8%, transparent); color: var(--mt-primary); }
.mt-icon-btn--danger { color: var(--mt-danger); }
.mt-icon-btn--danger:hover { border-color: var(--mt-danger); background: color-mix(in srgb, var(--mt-danger) 8%, transparent); color: var(--mt-danger); }
.mt-actions { display: inline-flex; gap: .375rem; justify-content: flex-end; white-space: nowrap; }

/* stat tiles */
.mt-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; }
.mt-stat { display: flex; gap: .875rem; align-items: center; }
.mt-stat__icon { display: grid; place-items: center; flex: none; width: 2.5rem; height: 2.5rem; border-radius: var(--mt-radius); background: var(--mt-muted); color: var(--mt-muted-fg); }
.mt-stat__icon svg, .mt-stat__icon i { width: 1.125rem; height: 1.125rem; }
.mt-stat__label { color: var(--mt-muted-fg); font-size: var(--mt-xs); }
.mt-stat__value { font-size: 1.125rem; font-weight: 600; line-height: 1.3; }
.mt-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.25rem; }
.mt-grid--3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }

/* definition rows */
.mt-rows { display: grid; grid-template-columns: max-content 1fr; gap: .625rem 1.5rem; margin: 0; font-size: var(--mt-sm); }
.mt-rows dt { color: var(--mt-muted-fg); font-weight: 400; }
.mt-rows dd { min-width: 0; margin: 0; overflow-wrap: anywhere; }
.mt-rows a { color: var(--mt-primary); }
.mt-empty { margin: 0; padding: .875rem 1rem; border-radius: var(--mt-radius); background: var(--mt-muted); color: var(--mt-muted-fg); font-size: var(--mt-sm); }
.mt-empty--lg { display: grid; justify-items: center; gap: .5rem; padding: 2.5rem 1rem; text-align: center; }
.mt-empty--lg svg, .mt-empty--lg i { width: 2rem; height: 2rem; }
.mt-note { margin: 1rem 0 0; color: var(--mt-muted-fg); font-size: var(--mt-sm); }

/* badges */
.mt-badge { display: inline-flex; gap: .25rem; align-items: center; padding: .125rem .5rem; border-radius: 999px; background: var(--mt-muted); color: var(--mt-fg); font-size: var(--mt-xs); font-weight: 500; line-height: 1.5; white-space: nowrap; }
.mt-badge--mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 400; }
.mt-badge--primary { background: color-mix(in srgb, var(--mt-primary) 12%, transparent); color: var(--mt-primary); }
.mt-badge--success { background: color-mix(in srgb, var(--mt-success) 12%, transparent); color: var(--mt-success); }
.mt-badge--warning { background: color-mix(in srgb, var(--mt-warning) 14%, transparent); color: var(--mt-warning); }
.mt-badge--danger { background: color-mix(in srgb, var(--mt-danger) 12%, transparent); color: var(--mt-danger); }
.mt-badge--info { background: color-mix(in srgb, var(--mt-info) 12%, transparent); color: var(--mt-info); }
.mt-dot { display: inline-block; flex: none; width: .5rem; height: .5rem; margin-right: .375rem; border-radius: 50%; background: var(--mt-success); }
.mt-dot--warning { background: var(--mt-warning); }
.mt-dot--error, .mt-dot--danger { background: var(--mt-danger); }

/* tables */
.mt-table-wrap { overflow-x: auto; }
.mt-table { width: 100%; margin: 0; border-collapse: collapse; font-size: var(--mt-sm); }
.mt-table th { padding: .625rem 1rem; border-bottom: 1px solid var(--mt-border); background: var(--mt-muted); color: var(--mt-muted-fg); font-size: var(--mt-xs); font-weight: 500; text-align: left; text-transform: none; white-space: nowrap; }
.mt-table td { padding: .75rem 1rem; border-bottom: 1px solid var(--mt-border); vertical-align: middle; }
.mt-table tbody tr:last-child td { border-bottom: 0; }
.mt-table tbody tr:hover td { background: color-mix(in srgb, var(--mt-muted) 55%, transparent); }
.mt-table .mt-num { text-align: right; font-variant-numeric: tabular-nums; }
.mt-table .mt-nowrap { white-space: nowrap; }
.mt-table .mt-col-actions { width: 1%; text-align: right; white-space: nowrap; }
.mt-table a { color: var(--mt-primary); }
.mt-strong { font-weight: 500; color: var(--mt-fg); }
.mt-muted { color: var(--mt-muted-fg); font-size: var(--mt-xs); }

/* toolbar */
.mt-toolbar { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; justify-content: space-between; padding: 1rem 1.5rem; border-bottom: 1px solid var(--mt-border); }
.mt-search { position: relative; flex: 1 1 16rem; max-width: 22rem; }
.mt-search svg, .mt-search i { position: absolute; top: 50%; left: .75rem; width: 1rem; height: 1rem; color: var(--mt-muted-fg); transform: translateY(-50%); pointer-events: none; }
.mt-search input { padding-left: 2.25rem !important; }

/* forms */
.mt-form { display: grid; gap: 1rem; }
.mt-field { display: grid; gap: .375rem; align-content: start; min-width: 0; }
.mt-field > label, .mt-label { margin: 0; color: var(--mt-fg); font-size: var(--mt-sm); font-weight: 500; }
.mt-hint { margin: 0; color: var(--mt-muted-fg); font-size: var(--mt-xs); }
input.mt-input, select.mt-input, textarea.mt-input { width: 100%; min-height: 2.5rem; padding: .5rem .75rem; border: 1px solid var(--mt-border); border-radius: var(--mt-radius); background: var(--mt-card); color: var(--mt-fg); font-size: var(--mt-sm); line-height: 1.4; box-shadow: none; }
textarea.mt-input { min-height: 6rem; resize: vertical; }
.mt-input:focus { border-color: var(--mt-primary); outline: none; box-shadow: 0 0 0 3px color-mix(in srgb, var(--mt-primary) 20%, transparent); }
.mt-input-group { display: flex; align-items: stretch; }
.mt-input-group > .mt-addon { display: grid; place-items: center; padding: 0 .75rem; border: 1px solid var(--mt-border); border-right: 0; border-radius: var(--mt-radius) 0 0 var(--mt-radius); background: var(--mt-muted); color: var(--mt-muted-fg); font-size: var(--mt-sm); }
.mt-input-group > .mt-input { border-radius: 0 var(--mt-radius) var(--mt-radius) 0 !important; }
.mt-form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem 1.25rem; }
.mt-form-actions { display: flex; flex-wrap: wrap; gap: .5rem; justify-content: flex-end; padding-top: .25rem; }

/* switch: a styled checkbox; beats the theme's global checkbox rules */
.mt input[type="checkbox"].mt-switch { position: relative !important; left: auto !important; opacity: 1 !important; flex: none; appearance: none; -webkit-appearance: none; width: 2.25rem !important; height: 1.25rem !important; margin: 0 !important; border: 0 !important; border-radius: 999px !important; background: var(--mt-border) !important; cursor: pointer; transition: background .15s; }
.mt input[type="checkbox"].mt-switch::before { content: ""; position: absolute; top: .125rem; left: .125rem; width: 1rem; height: 1rem; border-radius: 50%; background: #fff; box-shadow: 0 1px 2px rgb(0 0 0 / .2); transition: transform .15s; }
.mt input[type="checkbox"].mt-switch::after { display: none !important; }
.mt input[type="checkbox"].mt-switch:checked { background: var(--mt-primary) !important; }
.mt input[type="checkbox"].mt-switch:checked::before { transform: translateX(1rem); }
.mt input[type="checkbox"].mt-switch:disabled { opacity: .6; cursor: not-allowed; }
.mt input[type="checkbox"].mt-switch:focus-visible { outline: 2px solid var(--mt-primary); outline-offset: 2px; }
.mt-toggles { display: grid; grid-template-columns: repeat(auto-fill, minmax(16rem, 1fr)); gap: .75rem; }
.mt-toggle { display: flex; gap: .75rem; align-items: center; justify-content: space-between; margin: 0; padding: .75rem 1rem; border: 1px solid var(--mt-border); border-radius: var(--mt-radius); background: var(--mt-card); cursor: pointer; }
.mt-toggle:has(input:disabled) { background: var(--mt-muted); cursor: default; }
.mt-toggle__text { display: grid; min-width: 0; font-size: var(--mt-sm); font-weight: 500; }
.mt-toggle__text small { color: var(--mt-muted-fg); font-size: var(--mt-xs); font-weight: 400; }

/* danger zone */
.mt-danger { display: flex; flex-wrap: wrap; gap: 1rem; align-items: center; justify-content: space-between; border-color: color-mix(in srgb, var(--mt-danger) 35%, transparent); }
.mt-danger h2 { margin-bottom: .25rem; color: var(--mt-danger); }
.mt-danger h2 svg, .mt-danger h2 i { color: var(--mt-danger); }
.mt-danger p { margin: 0; max-width: 42rem; color: var(--mt-muted-fg); font-size: var(--mt-sm); }

/* people list */
.mt-people { display: grid; gap: .5rem; margin: 0; padding: 0; list-style: none; font-size: var(--mt-sm); }
.mt-people li { display: flex; gap: .75rem; align-items: center; justify-content: space-between; }
.mt-people li > span:first-child { min-width: 0; overflow-wrap: anywhere; }
.mt-people small { display: block; color: var(--mt-muted-fg); }

.mt .visually-hidden { position: absolute !important; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }

@media (max-width: 1100px) { .mt-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); } .mt-grid--3 { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 720px) { .mt-grid, .mt-grid--3, .mt-stats, .mt-form-grid { grid-template-columns: 1fr; } .mt-card { padding: 1rem; } .mt-card__head, .mt-card__body, .mt-toolbar { padding: 1rem; } }
</style>
