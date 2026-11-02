<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/*
 * LMS event integration (Phase 4A, delivery through the event outbox since
 * Phase 4C).
 *
 * Every listener is the same thin call into Tangerine365EventBridge::receive(),
 * which maps the Tangerine365 event through its adapter to a NormalizedEvent and
 * queues it in the event outbox on the LMS connection, inside the LMS's
 * own transaction when one is open; RuleEngine then processes it in this
 * request (outside a transaction, bounded) or in the event worker
 * (tools/process-events.php, run from cron) - see
 * src/Integration/LmsEventDispatcher.php. Nothing here calculates XP or
 * reads rules, and receive() never throws into the LMS action. Poll, quiz
 * and challenge events are not connected yet.
 */
require_once __DIR__ . '/src/bootstrap.php';

foreach (array_keys(\Plugin\Gamification\Integration\Tangerine365\Tangerine365EventBridge::ADAPTERS) as $gamificationTangerine365Event) {
    Events::listen($gamificationTangerine365Event, static function ($event) use ($gamificationTangerine365Event): void {
        \Plugin\Gamification\Integration\Tangerine365\Tangerine365EventBridge::receive($gamificationTangerine365Event, $event);
    }, \Plugin\Gamification\Integration\Tangerine365\Tangerine365EventBridge::PRIORITY);
}
unset($gamificationTangerine365Event);

/*
 * Default configuration for a new Cloud tenant: Tangerine365's core.tenant.created
 * (TenantHelper::createTenant(), admin UI and REST API) fires inside core's
 * tenant-creation transaction; the listener only writes the tenant's
 * "pending" marker there (no transaction, no seeding), and the event worker
 * creates the defaults afterwards (src/Install/TenantDefaultsListener.php).
 */
Events::listen('core.tenant.created', static function ($event): void {
    \Plugin\Gamification\Install\TenantDefaultsListener::onTenantCreated($event);
});

/*
 * Reward notifications on every LMS learner page (Notifications): Tangerine365's
 * existing lms.layout.selecting event, fired once per full learner page
 * before the layout is rendered. The listener never changes the layout; it
 * only adds the toast assets and container (src/Integration/NotificationFeed.php).
 */
Events::listen(\Plugin\Gamification\Integration\NotificationFeed::EVENT, static function ($event): void {
    \Plugin\Gamification\Integration\NotificationFeed::inject();
});

/*
 * Dashboard integration (Phase 2, §13 of the planning document) — revised.
 *
 * No dashboard listener is registered (the LMS event listeners above are
 * the Phase 4A integration and unrelated to the dashboard).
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
