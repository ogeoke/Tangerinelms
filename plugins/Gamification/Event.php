<?php

defined('IN_FORMA') or exit('Direct access is forbidden.');

/*
 * Dashboard integration (Phase 2, §13 of the planning document) — revised.
 *
 * This file intentionally registers NO event listeners in Phase 2.
 *
 * Investigation findings: the LMS has a modern, per-user configurable
 * dashboard block system (DashboardsettingsAdmController, the
 * `dashboard_layouts` table, appCore/views/dashboardsettings/*.html.twig)
 * but its set of block types could not be confirmed plugin-extensible
 * without a core code change inside this phase's inspection budget, and
 * the learner dashboard content template
 * (appLms/views/home/home-content.html.twig) has no plugin injection
 * point of its own.
 *
 * The only unconditional, per-page-load hooks fired from
 * appLms/index.php are `core.tiga.*` (Tiga's own — off-limits, see
 * project rules), `core.ai.widget` and `knowledge.repository.widget`.
 * The latter two are technically listenable by any plugin (Symfony's
 * EventDispatcher supports multiple independent listeners per event
 * name, so doing so would not break either existing plugin), but both
 * names are scoped to another plugin's feature. Depending on either
 * one would couple this plugin's dashboard widget to an event another
 * team owns and could rename or remove without ever knowing
 * Gamification relied on it — real coupling risk, even without a
 * technical collision.
 *
 * Rather than accept that coupling, Phase 2 ships the compact
 * dashboard widget only as a labelled PREVIEW on the learner Hub page
 * (see Features/appLms/views/gamification/hub.php and
 * src/Support/gamification-view-helpers.php::gmf_dashboard_widget_html()).
 * Real embedding into the actual LMS homepage is deferred to a later
 * phase and requires one of:
 *   (a) confirming the native dashboard-block system is plugin-extensible
 *       and registering a block through it, or
 *   (b) an explicitly-approved new core event trigger in
 *       appLms/index.php (e.g. `Events::trigger('lms.dashboard.widgets')`)
 *       that isn't pre-scoped to another plugin's feature.
 * Either requires approval before any core file is touched, per project
 * rules — not made unilaterally here.
 */
