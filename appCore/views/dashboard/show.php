<?php
$escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
$hour = (int)date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$displayName = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserName();
// the status total already leaves out the Anonymous account; 'all' is raw and a tenant has no Anonymous to subtract
$statusTotal = max(0, (int)($user_status_stats['total'] ?? 0));
$totalUsers = $statusTotal;
$statusPercentage = static function ($count) use ($statusTotal) {
    $percentage = $statusTotal > 0 ? ((int)$count / $statusTotal) * 100 : 0;
    return $percentage == 0 ? '0%' : number_format($percentage, 1) . '%';
};
$locale = Tangerine365LangManager::getInstance()->getLanguageBrowsercode(Lang::get());
$currentDate = class_exists('IntlDateFormatter')
    ? (new IntlDateFormatter($locale, IntlDateFormatter::FULL, IntlDateFormatter::NONE))->format(new DateTime())
    : date('l, F j, Y');
$serverNow = new DateTime('now', new DateTimeZone(date_default_timezone_get()));
if (class_exists('IntlDateFormatter')) {
    $serverTimeFormatter = new IntlDateFormatter($locale, IntlDateFormatter::MEDIUM, IntlDateFormatter::SHORT, $serverNow->getTimezone()->getName());
    $serverTime = $serverTimeFormatter->format($serverNow);
} else {
    $serverTime = $serverNow->format('M j, Y g:i A');
}
$timezoneAbbreviation = $serverNow->format('T');
if ($timezoneAbbreviation !== '') {
    $serverTime .= ' (' . $timezoneAbbreviation . ')';
}
?>
<main class="admin-dashboard" aria-labelledby="dashboard-title">
    <header class="dashboard-page-header">
        <h1 id="dashboard-title">Dashboard</h1>
        <p><i data-lucide="calendar-days" aria-hidden="true"></i><span><?php echo $escape($currentDate); ?></span></p>
    </header>

    <section class="dashboard-welcome">
        <p class="dashboard-welcome__eyebrow"><?php echo $escape($greeting); ?>,</p>
        <h2>Welcome back, <?php echo $escape($displayName); ?>!</h2>
        <p>Here's an overview of your learning platform.</p>
    </section>

    <section class="dashboard-card dashboard-panel dashboard-quick-actions">
        <header class="dashboard-panel__header">
            <div class="dashboard-title-group"><span class="dashboard-icon"><i data-lucide="zap"></i></span>
                <div><h2>Quick Actions</h2>
                    <p>Frequently used actions</p></div>
            </div>
        </header>
        <nav class="quick-actions" aria-label="Dashboard quick actions">
            <?php if ($permissions['view_user']) { ?><a id="quicklinks_users_status"
                                                        href="ajax.adm_server.php?r=adm/dashboard/user_status_dialog"><i
                        data-lucide="user-round"></i><span>User profile</span></a><?php }
            if ($permissions['add_user'] && !is1GovAccountLocked()) { ?><a id="quicklinks_users_create"
                                                 href="ajax.adm_server.php?r=adm/usermanagement/create"><i
                        data-lucide="user-round-plus"></i><span><?php echo Lang::t('_NEW_USER', 'admin_directory'); ?></span>
                </a><a href="index.php?r=adm/usermanagement/importusers&id=0"><i data-lucide="upload"></i><span>Import users</span></a><?php }
            if ($permissions['mod_user']) { ?><a id="quicklinks_users_chgpwd"
                                                 href="ajax.adm_server.php?r=adm/usermanagement/changepwd"><i
                        data-lucide="key-round"></i><span>Change password</span></a><?php }
            if ($permissions['subscribe']) { ?><a id="quicklinks_courses_subscr"
                                                  href="ajax.adm_server.php?r=alms/subscription/fast_subscribe_dialog"><i
                        data-lucide="library"></i><span>Subscribe course</span></a><?php }
            if ($permissions['add_course']) { ?><a href="index.php?r=alms/course/newcourse"><i
                        data-lucide="book-plus"></i><span><?php echo Lang::t('_NEW_COURSE', 'dashboard'); ?></span>
                </a><?php }
            if ($permissions['add_communications']) { ?><a href="index.php?r=alms/communication/add"><i
                        data-lucide="message-circle"></i><span>Communications</span></a><?php } ?>
            <a id="find_certificate" href="ajax.adm_server.php?r=adm/dashboard/certificate"><i
                        data-lucide="badge-check"></i><span>Generate certificate</span></a>
        </nav>
    </section>

    <section class="dashboard-kpis" aria-label="Overall statistics">
        <?php $kpis = [
                ['users', 'Total Users', $totalUsers, 'All registered users', 'index.php?r=adm/usermanagement/show'],
                ['graduation-cap', 'Total Courses', (int)$course_stats['total'], 'All courses in system', 'index.php?r=alms/course/show&view=all'],
                ['library', 'Total Subscriptions', (int)$course_stats['user_subscription'], 'Total course enrollments', 'index.php?r=alms/course/show&view=subscribed'],
                ['chart-no-axes-column-increasing', 'Course Completions', (int)$course_completions, 'Total completed courses', 'index.php?r=alms/course/show'],
        ];
        foreach ($kpis as $kpi) { ?>
            <a class="dashboard-card dashboard-kpi" href="<?php echo $escape($kpi[4]); ?>">
                <span class="dashboard-icon"><i data-lucide="<?php echo $escape($kpi[0]); ?>"></i></span>
                <span class="dashboard-kpi__label"><?php echo $escape($kpi[1]); ?></span><strong><?php echo number_format($kpi[2]); ?></strong>
                <span class="dashboard-muted"><?php echo $escape($kpi[3]); ?></span><i class="dashboard-kpi__arrow"
                                                                                       data-lucide="chevron-right"></i>
            </a>
        <?php } ?>
    </section>

    <div class="dashboard-grid dashboard-grid--analytics">
        <section class="dashboard-card dashboard-panel">
            <header class="dashboard-panel__header">
                <div class="dashboard-title-group"><span class="dashboard-icon"><i
                                data-lucide="user-round-plus"></i></span>
                    <div><h2><?php echo $by_access ? "User Access Trend" : "User Registration Trend"; ?></h2>
                        <p><?php echo $by_access ? "Users by their last access date in the selected period" : "Registered users during the selected period"; ?></p></div>
                </div>
                <label class="dashboard-period"><span class="sr-only">Registration period</span><select
                            id="registration-period">
                        <option value="7">Last 7 days</option>
                        <option value="30">Last 30 days</option>
                        <option value="183">Last 6 months</option>
                        <option value="365" selected>Last 12 months</option>
                    </select></label></header>
            <div class="dashboard-chart">
                <canvas id="registration-chart" aria-label="<?php echo $by_access ? "User access trend" : "User registration trend"; ?>"></canvas>
            </div>
        </section>
        <section class="dashboard-card dashboard-panel">
            <header class="dashboard-panel__header">
                <div class="dashboard-title-group"><span class="dashboard-icon"><i data-lucide="users"></i></span>
                    <div><h2>User Status</h2>
                        <p>Account status; online presence is shown separately</p></div>
                </div>
            </header>
            <div class="status-layout">
                <div class="status-chart-wrap">
                    <canvas id="user-status-chart" aria-label="User account status distribution"></canvas>
                    <div class="status-chart-center">
                        <strong><?php echo number_format($user_status_stats['total']); ?></strong><span>Users</span>
                    </div>
                </div>
                <ul class="status-legend">
                    <?php foreach ([['active', 'Active'], ['suspended', 'Suspended'], ['inactive', 'Inactive']] as $status) {
                        $statusCount = (int)($user_status_stats[$status[0]] ?? 0); ?>
                        <li><span
                                class="status-dot status-dot--<?php echo $status[0]; ?>"></span><span><?php echo $status[1]; ?></span><span
                                class="status-legend__value"><strong><?php echo number_format($statusCount); ?></strong> <small>(<?php echo $statusPercentage($statusCount); ?>)</small></span>
                        </li><?php } ?>
                    <?php $onlineCount = (int)($user_status_stats['online'] ?? 0); ?>
                    <li class="status-legend__presence"><span class="status-dot status-dot--online"></span><span>Online now</span><span
                                class="status-legend__value"><strong><?php echo number_format($onlineCount); ?></strong> <small>(<?php echo $statusPercentage($onlineCount); ?>)</small></span>
                    </li>
                    <?php $waitingCount = (int)($user_status_stats['waiting'] ?? 0); ?>
                    <li><span class="status-dot status-dot--waiting"></span><span>Waiting approval</span><span
                                class="status-legend__value"><strong><?php echo number_format($waitingCount); ?></strong> <small>(<?php echo $statusPercentage($waitingCount); ?>)</small></span>
                    </li>
                </ul>
            </div>
        </section>
        <section class="dashboard-card dashboard-panel">
            <header class="dashboard-panel__header">
                <div class="dashboard-title-group"><span class="dashboard-icon"><i
                                data-lucide="book-open-check"></i></span>
                    <div><h2>Course Activity</h2>
                        <p>Enrollments, starts and completions</p></div>
                </div>
                <label class="dashboard-period"><span class="sr-only">Course activity period</span><select
                            id="course-period">
                        <option value="7">Last 7 days</option>
                        <option value="30">Last 30 days</option>
                        <option value="183">Last 6 months</option>
                        <option value="365" selected>Last 12 months</option>
                    </select></label></header>
            <div class="dashboard-chart">
                <canvas id="course-activity-chart" aria-label="Course activity chart"></canvas>
            </div>
        </section>
        <section class="dashboard-card dashboard-panel">
            <header class="dashboard-panel__header">
                <div class="dashboard-title-group"><span class="dashboard-icon"><i data-lucide="box"></i></span>
                    <div><h2>Top Courses</h2>
                        <p>Based on enrolled users vs users who have accessed the course</p></div>
                </div>
                <a href="index.php?r=alms/course/show">View all</a></header>
            <?php $accessRateHint = 'Percentage of enrolled users who have accessed the course at least once.'; ?>
            <ol class="top-courses"><?php if (!empty($top_courses)) { ?>
                    <li class="top-courses__head"><span>#</span><span class="top-courses__head-course">Course</span><span><i
                                data-lucide="users" aria-hidden="true"></i>Enrolled</span><span><i data-lucide="play" aria-hidden="true"></i>Accessed</span><span><i
                                data-lucide="triangle" aria-hidden="true"></i>Access Rate<span class="top-courses__hint" tabindex="0" role="img"
                                data-tooltip="<?php echo $escape($accessRateHint); ?>" aria-label="<?php echo $escape($accessRateHint); ?>"><i
                                    data-lucide="info" aria-hidden="true"></i></span></span></li><?php } ?><?php foreach ($top_courses as $index => $course) {
                    $rate = min(100, max(0, (float)$course['access_rate'])); ?>
                    <li><span class="top-courses__rank"><?php echo $index + 1; ?></span><span class="top-courses__icon"><i
                                data-lucide="book-open"></i></span><span
                            class="top-courses__name"><strong title="<?php echo $escape($course['name']); ?>"><?php echo $escape($course['name']); ?></strong><small><?php echo $escape($course['code']); ?></small></span><span
                            class="top-courses__metric top-courses__metric--enrolled"><strong><?php echo number_format($course['enrolled_users']); ?></strong><small>enrolled</small></span><span
                            class="top-courses__metric"><strong><?php echo number_format($course['accessed_users']); ?></strong><small>accessed</small></span><span
                            class="top-courses__progress" title="<?php echo $escape($accessRateHint); ?>"><span class="top-courses__percentage"><?php echo number_format($rate, 1); ?>%</span><span
                                class="top-courses__bar" role="progressbar" aria-label="Access rate" aria-valuemin="0" aria-valuemax="100"
                                aria-valuenow="<?php echo $rate; ?>"><span style="width:<?php echo $rate; ?>%"></span></span></span>
                    </li><?php } ?><?php if (empty($top_courses)) { ?>
                    <li class="dashboard-empty">No course enrollment data is available yet.</li><?php } ?></ol>
        </section>
    </div>

    <div class="dashboard-grid">
        <section class="dashboard-card dashboard-panel">
            <header class="dashboard-panel__header">
                <div class="dashboard-title-group"><span class="dashboard-icon"><i data-lucide="users"></i></span>
                    <div><h2>Recent Users</h2>
                        <p><?php echo $by_access ? "Users who accessed most recently" : "Latest registered users"; ?></p></div>
                </div>
                <a href="index.php?r=adm/usermanagement/show">View all</a></header>
            <div class="dashboard-table-wrap">
                <table class="dashboard-table">
                    <thead>
                    <tr>
                        <th>#</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th><?php echo $by_access ? "Access Date" : "Registration Date"; ?></th>
                        <th>Status</th>
                    </tr>
                    </thead>
                    <tbody><?php foreach ($recent_users as $index => $user) {
                        $name = trim($user['firstname'] . ' ' . $user['lastname']) ?: ltrim($user['userid'], '/'); ?>
                        <tr>
                        <td><?php echo $index + 1; ?></td>
                        <td><strong><?php echo $escape($name); ?></strong></td>
                        <td><?php echo $escape($user['email']); ?></td>
                        <td><?php echo $escape(Format::date($by_access ? $user["lastenter"] : $user["register_date"], "date")); ?></td>
                        <td>
                            <span class="status-badge status-badge--<?php echo $user['valid'] ? 'active' : 'suspended'; ?>"><?php echo $user['valid'] ? 'Active' : 'Suspended'; ?></span>
                        </td></tr><?php } ?><?php if (empty($recent_users)) { ?>
                        <tr>
                            <td colspan="5" class="dashboard-empty">No users are available.</td>
                        </tr><?php } ?></tbody>
                </table>
            </div>
        </section>
        <?php if (!$is_tenant_view) { ?>
        <section class="dashboard-card dashboard-panel">
            <header class="dashboard-panel__header">
                <div class="dashboard-title-group"><span class="dashboard-icon"><i data-lucide="settings"></i></span>
                    <div><h2>System Information</h2>
                        <p>Platform details and environment</p></div>
                </div>
            </header>
            <dl class="system-info">
                <div>
                    <dt>Version</dt>
                    <dd><span><?php echo $escape($installed_version); ?></span><span
                                class="status-badge status-badge--<?php echo $upgrade_trigger ? 'suspended' : 'active'; ?>"><?php echo $upgrade_trigger ? 'Upgrade required' : 'Up to date'; ?></span>
                    </dd>
                </div>
                <div>
                    <dt>Environment</dt>
                    <dd><span><?php echo $escape($system_info['environment']); ?></span></dd>
                </div>
                <div>
                    <dt>Deployment</dt>
                    <dd><span><?php echo $escape($system_info['deployment']); ?></span></dd>
                </div>
                <div>
                    <dt>Database</dt>
                    <dd><span><?php echo $escape($system_info['database']); ?></span><?php if ($upgrade_trigger) { ?><a class="system-info__action" href="../upgrade">Upgrade database</a><?php } ?></dd>
                </div>
                <div>
                    <dt>Server Time</dt>
                    <dd><span><?php echo $escape($serverTime); ?></span></dd>
                </div>
                <?php if ($system_info['active_tenants'] !== null) { ?>
                    <div><dt>Active Tenants</dt><dd><span><?php echo number_format($system_info['active_tenants']); ?></span></dd></div>
                <?php } ?>
            </dl>
            <?php $pg = new PluginManager('licmgr');
            if ($pg::is_plugin_active('LicenseManager')) $pg->run('renderLicenseDetails'); ?>
        </section>
        <?php } elseif (!empty($tenant_info)) { ?>
        <section class="dashboard-card dashboard-panel">
            <header class="dashboard-panel__header">
                <div class="dashboard-title-group"><span class="dashboard-icon"><i data-lucide="building-2"></i></span>
                    <div><h2>Tenant Information</h2>
                        <p>Your organization on the platform</p></div>
                </div>
            </header>
            <dl class="system-info">
                <div>
                    <dt>Organization</dt>
                    <dd><span><?php echo $escape($tenant_info['name']); ?></span><span
                                class="status-badge status-badge--<?php echo $tenant_info['active'] ? 'active' : 'suspended'; ?>"><?php echo $tenant_info['active'] ? 'Active' : 'Inactive'; ?></span>
                    </dd>
                </div>
                <?php if (!empty($tenant_info['code'])) { ?>
                    <div>
                        <dt>Organization Code</dt>
                        <dd><span><?php echo $escape($tenant_info['code']); ?></span></dd>
                    </div>
                <?php } ?>
                <div>
                    <dt>Domain</dt>
                    <dd><span><?php echo $escape($tenant_info['domain']); ?></span></dd>
                </div>
                <?php if (!empty($tenant_info['plan'])) { ?>
                    <div>
                        <dt>Plan</dt>
                        <dd><span><?php echo $escape($tenant_info['plan']['name'] . ($tenant_info['plan']['trial'] ? ' (trial)' : '')); ?></span><?php if (!empty($tenant_info['plan']['ends'])) { ?><span
                                    class="status-badge status-badge--active">Until <?php echo $escape(Format::date($tenant_info['plan']['ends'], 'date')); ?></span><?php } ?></dd>
                    </div>
                <?php } ?>
                <div>
                    <dt>Active Users</dt>
                    <dd><span><?php echo number_format($tenant_info['users']); ?><?php echo $tenant_info['users_limit'] !== null ? ' of ' . number_format($tenant_info['users_limit']) : ''; ?></span></dd>
                </div>
                <?php if (!empty($tenant_info['since'])) { ?>
                    <div>
                        <dt>Member Since</dt>
                        <dd><span><?php echo $escape(Format::date($tenant_info['since'], 'date')); ?></span></dd>
                    </div>
                <?php } ?>
            </dl>
        </section>
        <?php } ?>
    </div>

    <div class="dashboard-reports">
        <section class="dashboard-card dashboard-panel">
            <header class="dashboard-panel__header">
                <div class="dashboard-title-group"><span class="dashboard-icon"><i data-lucide="file-chart-column"></i></span>
                    <div><h2>Reports</h2>
                        <p>Generate and download reports</p></div>
                </div>
            </header>
            <?php if (count($reports)) {
                echo Form::openForm('show_report_created_form', 'index.php?modname=report&amp;op=show_results&amp;of_platform=lms');
                echo '<div class="reports-form">' . Form::getInputDropdown('dropdown', 'report_created_sel', 'idrep', $reports, false, '') . Form::getButton('show_report_created', 'show_report_created', Lang::t('_VIEW', 'standard'), 'forma-button forma-button-v1', '', false) . Form::getButton('export_report_created', 'export_report_created', Lang::t('_EXPORT', 'standard'), 'forma-button', '', false) . '</div>';
                echo Form::closeform();
                $this->widget('dialog', ['id' => 'export_report_dialog', 'dynamicContent' => true, 'ajaxUrl' => 'function() { return "ajax.adm_server.php?r=adm/dashboard/exportformat&id_report="+YAHOO.util.Dom.get("report_created_sel").value; }', 'dynamicAjaxUrl' => true, 'fixedCenter' => false, 'directSubmit' => true, 'hideAfterSubmit' => true, 'callback' => 'Dashboard.exportCallback', 'callEvents' => [['caller' => 'export_report_created', 'event' => 'click']]]);
            } else { ?><p class="dashboard-empty">No saved reports are available.</p><?php } ?>
        </section>
    </div>
</main>

<?php
if ($permissions['view_user']) $this->widget('dialog', ['id' => 'status_user_dialog', 'width' => '900px', 'dynamicContent' => true, 'ajaxUrl' => 'this.href', 'dynamicAjaxUrl' => true, 'constrainToViewport' => false, 'callback' => 'Dashboard.userStatusCallback', 'renderEvent' => 'Dashboard.userStatusRenderEvent', 'confirmOnly' => true, 'fixedCenter' => false, 'callEvents' => [['caller' => 'quicklinks_users_status', 'event' => 'click']]]);
if ($permissions['mod_user']) $this->widget('dialog', ['id' => 'chgpwd_user_dialog', 'dynamicContent' => true, 'constrainToViewport' => false, 'ajaxUrl' => 'this.href', 'dynamicAjaxUrl' => true, 'fixedCenter' => false, 'callback' => 'Dashboard.changePasswordCallback', 'renderEvent' => 'Dashboard.changePasswordRenderEvent', 'callEvents' => [['caller' => 'quicklinks_users_chgpwd', 'event' => 'click']]]);
if ($permissions['add_user']) {
    $this->widget('dialog', ['id' => 'create_user_dialog', 'dynamicContent' => true, 'ajaxUrl' => 'this.href', 'dynamicAjaxUrl' => true, 'fixedCenter' => false, 'constrainToViewport' => false, 'renderEvent' => 'Dashboard.createUserRenderEvent', 'callback' => 'Dashboard.createUserCallback', 'callEvents' => [['caller' => 'quicklinks_users_create', 'event' => 'click']]]);
    $this->widget('tree', ['id' => 'createuser_orgchart_tree', 'ajaxUrl' => 'ajax.adm_server.php?r=adm/usermanagement/gettreedata_create', 'treeClass' => 'DialogOrgFolderTree', 'treeFile' => Tangerine365\lib\Get::rel_path('adm') . '/views/usermanagement/orgchartfoldertree.js', 'initialSelectedNode' => 0, 'show' => 'tree', 'useCheckboxes' => 'true', 'initialSelectorData' => [0], 'setSelectedNodeOnServer' => false, 'hiddenSelection' => 'orgchart_hidden_selection', 'runtime' => true, 'languages' => ['_ROOT' => Tangerine365\lib\Get::sett('title_organigram_chart', Lang::t('_ORG_CHART', 'organization_chart')), '_LOADING' => Lang::t('_LOADING', 'standard')]]);
}
if ($permissions['subscribe']) $this->widget('dialog', ['id' => 'subscr_course_dialog', 'dynamicContent' => true, 'ajaxUrl' => 'this.href', 'dynamicAjaxUrl' => true, 'fixedCenter' => false, 'callback' => 'Dashboard.subscribeToCourseCallback', 'renderEvent' => 'Dashboard.subscribeToCourseRenderEvent', 'callEvents' => [['caller' => 'quicklinks_courses_subscr', 'event' => 'click']]]);
$this->widget('dialog', ['id' => 'certificate_dialog', 'width' => '700px', 'dynamicContent' => true, 'ajaxUrl' => 'this.href', 'dynamicAjaxUrl' => true, 'fixedCenter' => false, 'constrainToViewport' => true, 'callback' => 'Dashboard.certificateCallback', 'renderEvent' => 'Dashboard.certificateRenderEvent', 'callEvents' => [['caller' => 'find_certificate', 'event' => 'click']]]);
?>
<script>
    (function () {
        var labels =<?php echo $userdata_registrations_js['x_axis']; ?>,
            registrations =<?php echo $userdata_registrations_js['y_axis']; ?>,
            subscriptions =<?php echo $coursedata_subscriptions_js['y_axis']; ?>,
            starts =<?php echo $coursedata_startattendings_js['y_axis']; ?>,
            completions =<?php echo $coursedata_completed_js['y_axis']; ?>,
            primary = getComputedStyle(document.documentElement).getPropertyValue('--color-primary').trim() || '#2563eb',
            charts = {};

        function tail(v, d) {
            return v.slice(Math.max(0, v.length - d));
        }

        function chartData(values, days) {
            var visibleLabels = tail(labels, days);
            var visibleValues = tail(values, days);
            if (days <= 30) {
                return {labels: visibleLabels, values: visibleValues};
            }

            var buckets = {};
            visibleLabels.forEach(function (label, index) {
                var key = label.substring(0, 7);
                if (!buckets[key]) buckets[key] = 0;
                buckets[key] += Number(visibleValues[index] || 0);
            });

            var monthKeys = Object.keys(buckets);
            return {
                labels: monthKeys.map(function (key) {
                    var parts = key.split('-');
                    return new Date(Number(parts[0]), Number(parts[1]) - 1, 1)
                        .toLocaleDateString(undefined, {month: 'short', year: 'numeric'});
                }),
                values: monthKeys.map(function (key) {
                    return buckets[key];
                }),
                monthKeys: monthKeys
            };
        }

        function primaryTint(alpha) {
            var context = document.createElement('canvas').getContext('2d');
            context.fillStyle = primary;
            var normalized = context.fillStyle;
            if (/^#[0-9a-f]{6}$/i.test(normalized)) {
                var value = parseInt(normalized.substring(1), 16);
                return 'rgba(' + ((value >> 16) & 255) + ',' + ((value >> 8) & 255) + ',' + (value & 255) + ',' + alpha + ')';
            }
            if (/^rgb\(/i.test(normalized)) {
                return normalized.replace(/^rgb\((.*)\)$/i, 'rgba($1,' + alpha + ')');
            }
            return normalized;
        }

        function opts(isMonthly) {
            var showEveryMonth = isMonthly && window.matchMedia('(min-width: 1200px)').matches;
            var bodyStyles = getComputedStyle(document.body);
            var chartText = bodyStyles.getPropertyValue('--theme-chart-text').trim() || '#758197';
            var chartGrid = bodyStyles.getPropertyValue('--theme-chart-grid').trim() || '#edf0f4';
            var chartLegendText = bodyStyles.getPropertyValue('--theme-chart-text').trim() || '#52627d';

            return {
                responsive: true,
                maintainAspectRatio: false,
                animation: {duration: matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 300},
                legend: {
                    display: true,
                    position: 'bottom',
                    align: 'center',
                    labels: {
                        usePointStyle: true,
                        boxWidth: 10,
                        fontSize: 10,
                        fontColor: chartLegendText,
                        padding: 20
                    }
                },
                scales: {
                    xAxes: [{
                        ticks: {
                            fontColor: chartText,
                            fontSize: 9,
                            maxRotation: 0,
                            minRotation: 0,
                            autoSkip: !showEveryMonth,
                            maxTicksLimit: 12
                        },
                        gridLines: {color: chartGrid, zeroLineColor: chartGrid}
                    }],
                    yAxes: [{
                        ticks: {beginAtZero: true, precision: 0, fontColor: chartText},
                        gridLines: {color: chartGrid, zeroLineColor: chartGrid}
                    }]
                }
            };
        }

        function reg(d) {
            var data = chartData(registrations, d);
            if (charts.r) charts.r.destroy();
            charts.r = new Chart(document.getElementById('registration-chart'), {
                type: 'line',
                data: {
                    labels: data.labels,
                    datasets: [{
                        label: <?php echo json_encode($by_access ? "Users" : "Registrations"); ?>,
                        data: data.values,
                        borderColor: primary,
                        backgroundColor: primaryTint(.08),
                        borderWidth: 2,
                        pointBackgroundColor: '#fff',
                        pointBorderColor: primary,
                        pointRadius: data.labels.length <= 12 ? 3 : 2,
                        pointStyle: 'circle',
                        fill: true,
                        lineTension: .25
                    }]
                },
                options: opts(d > 30)
            });
        }

        function courses(d) {
            var enrollmentData = chartData(subscriptions, d);
            var startData = chartData(starts, d);
            var completionData = chartData(completions, d);
            if (charts.c) charts.c.destroy();
            charts.c = new Chart(document.getElementById('course-activity-chart'), {
                type: 'bar',
                data: {
                    labels: enrollmentData.labels,
                    datasets: [{
                        label: 'Enrollments',
                        data: enrollmentData.values,
                        backgroundColor: primary,
                        pointStyle: 'circle'
                    }, {
                        label: 'In progress',
                        data: startData.values,
                        backgroundColor: '#f59e0b',
                        pointStyle: 'circle'
                    }, {
                        label: 'Completed',
                        data: completionData.values,
                        backgroundColor: '#22b573',
                        pointStyle: 'circle'
                    }]
                },
                options: opts(d > 30)
            });
        }

        new Chart(document.getElementById('user-status-chart'), {
            type: 'doughnut',
            data: {
                labels: ['Active', 'Suspended', 'Inactive', 'Waiting approval'],
                datasets: [{
                    data: [<?php echo (int)($user_status_stats['active'] ?? 0); ?>,<?php echo (int)($user_status_stats['suspended'] ?? 0); ?>,<?php echo (int)($user_status_stats['inactive'] ?? 0); ?>,<?php echo (int)($user_status_stats['waiting'] ?? 0); ?>],
                    backgroundColor: ['#22b573', '#ef4444', '#94a3b8', '#f59e0b'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutoutPercentage: 72,
                legend: {display: false},
                animation: {duration: matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 300}
            }
        });
        reg(365);
        courses(365);
        document.getElementById('registration-period').onchange = function () {
            reg(parseInt(this.value, 10));
        };
        document.getElementById('course-period').onchange = function () {
            courses(parseInt(this.value, 10));
        };

        document.addEventListener('forma:themechange', function () {
            primary = getComputedStyle(document.documentElement).getPropertyValue('--color-primary').trim() || '#2563eb';
            var regDays = parseInt(document.getElementById('registration-period').value, 10) || 365;
            var courseDays = parseInt(document.getElementById('course-period').value, 10) || 365;
            reg(regDays);
            courses(courseDays);
        });
    })();
</script>
