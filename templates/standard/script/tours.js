// Guided tours (Driver.js). Every tour is registered here; the layouts only provide the config below:
//   window.LMS_TOUR = { userId: '123', oneGov: false, driver: 'driver' }
// `driver` is the TOUR_DRIVER environment variable: 'driver' (Driver.js, the default) or 'enjoyhint'. The tour
// definitions below are shared; an adapter near the end turns them into whichever library is configured, so both give
// the learner the same steps, wording, progress count and Skip tour behaviour.
//
// A tour runs on its own the first time a learner opens a page it matches, and only once it was finished or closed
// (a tour interrupted by leaving the page is offered again). "Start Tour" in the sidebar offers the tour for the
// current page or the full tour (sidebar tour plus the page tour). Seen flags are `<id>HintSeen_<userId>`, as the old tours stored them.
// On admin pages (the `.admin-layout` wrapper) the admin tours further down run instead, with the same rules and their own seen flags.
(function () {
    const cfg = window.LMS_TOUR || {};
    const registry = [];

    // ---------------------------------------------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------------------------------------------
    const seenKey = (id) => id + 'HintSeen_' + cfg.userId;
    const isSeen = (id) => {
        try {
            return !!localStorage.getItem(seenKey(id));
        } catch (e) {
            return true;
        }
    };
    const markSeen = (id) => {
        try {
            localStorage.setItem(seenKey(id), 'true');
        } catch (e) { /* storage blocked: the tour simply shows again next time */ }
    };

    const route = () => new URLSearchParams(window.location.search).get('r') || '';
    const onRoute = (part) => route().indexOf(part) !== -1;

    // Repeated elements have hidden copies with no box, and Driver pins the popover to the corner for those.
    // A step resolves to the first copy that is on screen, or is skipped when there is none.
    const visible = (selector, climbTo) => () => {
        const el = Array.from(document.querySelectorAll(selector)).find((e) => {
            const r = e.getBoundingClientRect();
            return r.width > 0 && r.height > 0;
        });
        return el && climbTo ? el.closest(climbTo) || el : el || null;
    };

    // The heading of the section holding the first match, for sections too tall to frame with a popover beside them.
    const sectionHeading = (selector) => () => {
        const section = visible(selector, 'section')();
        return section && section.querySelector('.kr-user-section-heading');
    };

    // The heading of a block too tall to frame with a popover beside it (always the case on a phone), or the block.
    const lead = (selector, climbTo) => () => {
        const block = visible(selector, climbTo)();
        return block && (block.querySelector('h1, h2, h3, h4, h5, .box-title, .box-header, p.text-fade') || block);
    };

    const isDark = () => document.body.classList.contains('dark-skin')
        || document.body.classList.contains('dark')
        || document.documentElement.classList.contains('dark');

    const step = (element, title, description, popover) => ({
        element: element,
        popover: Object.assign({ title: title, description: description }, popover),
    });

    // A step with no element opens as a centred card, used to open and close a tour.
    const note = (title, description) => ({ popover: { title: title, description: description } });

    // ---------------------------------------------------------------------------------------------------------
    // Sidebar and header (runs on every page)
    // ---------------------------------------------------------------------------------------------------------
    const mobile = () => window.innerWidth < 992;
    const openSidebar = () => {
        document.body.classList.remove('sidebar-collapse');
        if (mobile()) document.body.classList.add('sidebar-open');
    };
    const closeSidebar = () => {
        if (!mobile()) return;
        document.body.classList.remove('sidebar-open');
        document.body.classList.add('sidebar-collapse');
    };
    const sidebarIsOpen = () => {
        const sidebar = document.querySelector('.onegov-general-sidebar, .lms-general-sidebar');
        if (!sidebar || document.body.classList.contains('sidebar-collapse')) return false;
        const r = sidebar.getBoundingClientRect();
        return r.width > 0 && r.right > 0;
    };

    // Menu entries exist even while the sidebar is collapsed, so they are found by presence, not by size.
    // The menu is opened once the step starts; the entry is then scrolled into view inside the menu.
    const menuEntry = (selector) => () => {
        const el = document.querySelector(selector);
        if (!el) return null;
        // grouped menus (Courses, Achievements): open the closed group so the item can be shown
        for (let group = el.closest('li.treeview:not(.menu-open)'); group; group = group.parentElement.closest('li.treeview:not(.menu-open)')) {
            group.classList.add('menu-open');
            const sub = group.querySelector(':scope > .treeview-menu');
            if (sub) sub.style.display = 'block';
        }
        const li = el.closest('li');
        return li && getComputedStyle(li).display === 'none' ? null : el;
    };
    const revealInMenu = (selector) => {
        setTimeout(() => {
            const el = document.querySelector(selector);
            if (!el) return;
            for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) {
                if (p.scrollHeight <= p.clientHeight + 1 || getComputedStyle(p).overflowY === 'visible') continue;
                const box = p.getBoundingClientRect();
                const r = el.getBoundingClientRect();
                if (r.top >= box.top && r.bottom <= box.bottom) continue;
                p.scrollTop += (r.top - box.top) - (box.height - r.height) / 2;
            }
        }, 350);
    };
    const menuStep = (selector, title, description) => ({
        element: menuEntry(selector),
        popover: { title: title, description: description, side: 'right' },
        settle: 400,
        onHighlightStarted: () => {
            setTimeout(openSidebar, 0);
            revealInMenu(selector);
        },
        // The sidebar slides in over 300ms, so the popover is placed again once it has settled.
        onHighlighted: (el, s, opts) => opts.driver.refresh(),
    });
    const headerStep = (selector, title, description, oneGov) => ({
        element: visible(selector),
        oneGov: oneGov,
        popover: { title: title, description: description, side: 'bottom', align: 'end' },
        onHighlightStarted: closeSidebar,
    });

    // With the menu closed (mobile or collapsed), the user opens it first so the menu is shown in use.
    const menuToggle = visible('.main-header [data-toggle="push-menu"], .onegov-apps-toggle-box [data-toggle="push-menu"]');
    const openMenuStep = () => ({
        element: menuToggle,
        advanceOnClick: true,
        popover: { title: 'Open the menu', description: 'Click the menu button to open the sidebar.', showButtons: ['previous', 'close'] },
        onHighlightStarted: closeSidebar,
    });

    registry.push({
        id: 'sidebar',
        sidebar: true,
        match: () => !!(document.getElementById('lms-menu') || document.querySelector('.sidebar-menu')),
        steps: () => {
            const steps = [];
            if (menuToggle() && !sidebarIsOpen()) steps.push(openMenuStep());

            steps.push(
                {
                    element: menuEntry('.onegov-general-sidebar, .lms-general-sidebar'),
                    popover: { title: 'Your menu', description: 'Everything you need is in this menu. Here are the places you will use most.', side: 'right' },
                    settle: 400,
                    onHighlightStarted: () => setTimeout(openSidebar, 0),
                    onHighlighted: (el, s, opts) => opts.driver.refresh(),
                },
                menuStep('.sidebar-menu a[href*="dashboard/show"]', 'Dashboard', 'Your overview: progress, certificates, messages, news and your calendar.'),
                menuStep('.sidebar-menu a[href*="mycourses/show"]', 'My Courses', 'The courses you are enrolled in. Pick up where you left off.'),
                menuStep('.sidebar-menu a[href*="catalog/show"]', 'Course Catalogue', 'Browse everything on offer and enrol in new courses.'),
                menuStep('.sidebar-menu a[href*="knowledgerepo/show"]', 'Knowledge Repository', 'Policies, guides and FAQs from your organisation, searchable in one place.'),
                menuStep('.sidebar-menu a[href*="mycertificate/show"]', 'Certificates', 'Download the certificates you have earned.'),
                {
                    element: visible('.navbar-custom-menu'),
                    popover: { title: 'Top bar', description: 'Quick controls for your account and the platform sit here.', side: 'bottom', align: 'end' },
                    onHighlightStarted: closeSidebar,
                },
                headerStep('.view-switch-item', 'Switch view', 'Move between your learner view and the admin area.'),
                headerStep('.custom-language-picker', 'Language', 'Choose the language you want the platform in.'),
                headerStep('.network-menu', 'Connection', 'Shows whether you are online.'),
                headerStep('.theme-toggle-item', 'Theme', 'Choose a light, dark or system theme.'),
                headerStep('.notifications-menu', 'Notifications', 'New alerts and updates appear here.'),
                headerStep('.onegov-app-switcher', 'Your apps', 'Open your 1Gov apps from here.', true),
                headerStep('.full-screen', 'Full screen', 'Hide the browser chrome for fewer distractions.', false),
                headerStep('.user-menu', 'Your account', 'Open your profile and sign out from here.'),
                Object.assign(note('You are all set', 'Replay this tour or the tour for any page whenever you like: open the menu and choose Start Tour under Help & Support.'), {
                    onHighlightStarted: closeSidebar,
                })
            );

            return steps.filter((s) => s.oneGov === undefined || s.oneGov === !!cfg.oneGov);
        },
        onDestroyed: closeSidebar,
    });

    // ---------------------------------------------------------------------------------------------------------
    // Page tours
    // ---------------------------------------------------------------------------------------------------------
    registry.push({
        id: 'dashboard',
        match: () => onRoute('dashboard/show') && !!document.querySelector('.dashboard-welcome'),
        steps: () => [
            step(visible('.dashboard-welcome'), 'Welcome', 'Your learning at a glance. This page brings together everything that needs your attention.'),
            step(visible('.box.pull-up', '.row'), 'Your course counts', 'See how many courses you are subscribed to and how many are in progress.'),
            step(lead('#course_stat_chart', '.box'), 'Completion', 'A breakdown of your courses by status.'),
            step(lead('#time_spent_chart', '.box'), 'Time spent', 'How many hours you have spent learning each day.'),
            step(lead('#certificates-block'), 'Certificates and messages', 'Your latest certificates and recent messages, with links to the full lists.'),
            step(lead('.dashboard-calendar-card'), 'Calendar', 'Course dates and deadlines appear on your calendar.'),
            note('That is the dashboard', 'Use the menu on the left to open your courses or browse the catalogue.'),
        ],
    });

    registry.push({
        id: 'course',
        match: () => !!document.querySelector('#middlearea') && !!document.querySelector('#div_course'),
        steps: () => [
            step(visible('#middlearea'), 'Find a course', 'Filter by category, type or year, search by name, or use the status buttons below to narrow the list.', { side: 'bottom' }),
            step(visible('.js-label-menu-filter'), 'Status filters', 'Switch between open, completed, new and in-progress courses.'),
            step(visible('.course-card .forma-button'), 'Open a course', 'Each card shows your progress and when you last opened it. Use this button to open or continue the course.', { side: 'top' }),
        ],
    });

    registry.push({
        id: 'catalog',
        match: () => onRoute('catalog/show') && !!document.querySelector('#div_course'),
        steps: () => [
            step(visible('.col-sm-3 > *'), 'Categories', 'Pick a category to narrow the catalogue. Open a category to see its sub-categories.', { side: 'right' }),
            step(visible('.course-card .forma-button'), 'Courses', 'Each card is a course. Use its button to subscribe, or to enter if you are already enrolled.', { side: 'top' }),
        ],
    });

    registry.push({
        id: 'knowledge',
        match: () => onRoute('knowledgerepo/show') && !!document.querySelector('.kr-user-home'),
        steps: () => [
            step(visible('.kr-user-search'), 'Search', 'Search policies, guides, FAQs and procedures by keyword.'),
            step(visible('.kr-user-category-grid'), 'Browse by category', 'Open a category to see everything filed under it.', { side: 'top' }),
            step(sectionHeading('.kr-featured-grid'), 'Featured knowledge', 'Articles your organisation wants everyone to read.', { side: 'bottom' }),
            step(sectionHeading('.kr-user-compact-list'), 'Recently updated', 'The latest changes, so you know what is new.', { side: 'bottom' }),
            step(visible('.kr-user-filter-form--explore'), 'Explore', 'Combine a keyword with a type or category to find exactly what you need.', { side: 'top' }),
        ],
    });

    registry.push({
        id: 'certificates',
        match: () => onRoute('mycertificate/show') && !!document.querySelector('#mycertificates'),
        steps: () => [
            step(visible('#mycertificates_filter'), 'Search', 'Find a certificate by course name, code or date.', { side: 'bottom' }),
            step(visible('#mycertificates tbody tr'), 'Your certificates', 'Every course you completed with a certificate is listed here, one per row.', { side: 'top' }),
            step(visible('#mycertificates .forma-button'), 'Download', 'Download a certificate as a PDF or an image.', { side: 'left' }),
        ],
    });

    registry.push({
        id: 'recommendations',
        match: () => onRoute('home/show') && !!document.querySelector('.recommendation-row'),
        steps: () => [
            step(visible('.content .course-card__title'), 'Recently viewed', 'Courses you opened most recently come first. Open one to carry on.', { side: 'bottom' }),
            step(visible('.recommendation-row'), 'Recommended for you', 'Courses related to the ones you have taken, grouped by the course they relate to.', { side: 'top' }),
        ],
    });

    // Inside a course. The learning-object area differs by role: learners get play, tracking and status controls,
    // teachers get tabs, Create new and a row menu.
    registry.push({
        id: 'courseMenu',
        match: () => !!document.querySelector('#corse_menu_button'),
        steps: () => {
            const shared = [
                step(visible('.section-coourse__header'), 'Course details', 'The course name, image and key details.'),
                step(visible('.section-coourse__progress-wrapper'), 'Your progress', 'How much of the course you have completed so far.'),
                step(visible('.lucide-signal'), 'Statistics', 'Open detailed statistics and insights for this course.'),
                step(visible('#corse_menu_button'), 'Course menu', 'Switch between the sections of this course, such as materials, forum and results.'),
            ];
            const student = [
                step(visible('.folderViewContent.folderViewContent--two-third'), 'Learning objects', 'The lessons, documents and tests of this course, in order.', { side: 'top' }),
                step(visible('.folderView__action.fv-is-play'), 'Start learning', 'Play the learning object.'),
                step(visible('.folderView__action.fv-is-tracking'), 'Your tracking', 'See your attempts and results for this object.'),
                step(visible('.folderView__status'), 'Status', 'Shows whether you have passed, attempted or not started it.'),
            ];
            const teacher = [
                step(() => { const tab = visible('.tab-link')(); return tab ? tab.parentElement : null; }, 'Object libraries', 'Switch between My objects, Course objects and Shared objects.'),
                step(visible('.create-object-button'), 'Create new', 'Add a folder or a learning object to this course.'),
                step(visible('.folderView__li'), 'Learning objects', 'Each row is a learning object in the selected folder.', { side: 'top' }),
                step(visible('.folderView__button.fv-is-menu-open'), 'Row menu', 'Play, edit, copy or delete the learning object.'),
            ];
            return shared.concat(document.body.classList.contains('teacher-area') ? teacher : student);
        },
    });

    // ---------------------------------------------------------------------------------------------------------
    // Admin area. The admin layout (.admin-layout) runs these instead of the learner tours. Same format and rules,
    // written for administrators.
    // ---------------------------------------------------------------------------------------------------------
    const adminRegistry = [];
    const isAdminArea = () => !!document.querySelector('.admin-layout');
    const tours = () => (isAdminArea() ? adminRegistry : registry);

    // Tools inside a collapsed admin group are hidden, so the step opens every group above its tool first. Groups
    // nest (group, sub-group, tool). A group's items show when its item has `menu-open`, and `active` highlights it.
    const openAdminGroups = (selector) => {
        const el = document.querySelector(selector);
        for (let li = el && el.closest('li.treeview'); li; li = li.parentElement && li.parentElement.closest('li.treeview')) {
            li.classList.add('menu-open', 'active');
        }
    };
    const adminToolStep = (selector, title, description) => {
        const tool = menuStep(selector, title, description);
        const highlight = tool.onHighlightStarted;
        tool.onHighlightStarted = () => {
            openAdminGroups(selector);
            highlight();
        };
        return tool;
    };

    adminRegistry.push({
        id: 'adminSidebar',
        sidebar: true,
        match: () => !!document.querySelector('.sidebar-menu'),
        // Walks the menu from top to bottom, then across the top bar icons, the same order as the learner tour.
        steps: () => {
            const steps = [];
            if (menuToggle() && !sidebarIsOpen()) steps.push(openMenuStep());

            steps.push(
                {
                    element: menuEntry('.onegov-general-sidebar, .lms-general-sidebar'),
                    popover: { title: 'Admin menu', description: 'Admin tools are grouped by area. Open a group to see its tools.', side: 'right' },
                    settle: 400,
                    onHighlightStarted: () => setTimeout(openSidebar, 0),
                    onHighlighted: (el, s, opts) => opts.driver.refresh(),
                },
                adminToolStep('.sidebar-menu a[href*="adm/usermanagement/show"]', 'Users', 'Find, create and manage user accounts.'),
                adminToolStep('.sidebar-menu a[href*="alms/course/show"]', 'Courses', 'Create, edit and manage courses.'),
                adminToolStep('.sidebar-menu a[href*="modname=certificate"]', 'Certificates', 'Create and manage the certificates awarded to learners.'),
                adminToolStep('.sidebar-menu a[href*="alms/communication/show"]', 'Communications', 'Send messages and announcements to learners.'),
                adminToolStep('.sidebar-menu a[href*="modname=report"]', 'Reports', 'Build, view and export reports.'),
                {
                    element: visible('.navbar-custom-menu'),
                    popover: { title: 'Top bar', description: 'Quick controls for your account and the platform sit here.', side: 'bottom', align: 'end' },
                    onHighlightStarted: closeSidebar,
                },
                headerStep('.view-switch-item', 'Learner view', 'Switch to the learner view, where you take courses and see your own progress.'),
                headerStep('.custom-language-picker', 'Language', 'Choose the language for the platform.'),
                headerStep('.network-menu', 'Connection', 'Shows whether you are online.'),
                headerStep('.theme-toggle-item', 'Theme', 'Choose a light, dark or system theme.'),
                headerStep('.notifications-menu', 'Notifications', 'Alerts about users, courses and reports appear here.'),
                headerStep('.onegov-app-switcher', 'Your apps', 'Open your 1Gov apps from here.', true),
                headerStep('.full-screen', 'Full screen', 'Hide the browser chrome for fewer distractions.', false),
                headerStep('.user-menu', 'Your account', 'Open your profile and sign out from here.'),
                Object.assign(note('You are all set', 'Replay this tour or the tour for any admin page: open the menu and choose Start Tour under Help & Support.'), {
                    onHighlightStarted: closeSidebar,
                })
            );

            return steps.filter((s) => s.oneGov === undefined || s.oneGov === !!cfg.oneGov);
        },
        onDestroyed: closeSidebar,
    });

    adminRegistry.push({
        id: 'adminDashboard',
        match: () => !!document.querySelector('.admin-dashboard'),
        steps: () => [
            step(visible('.dashboard-welcome'), 'Welcome', 'This is the admin dashboard. It shows the whole platform: users, courses, activity and reports.'),
            step(visible('.dashboard-quick-actions'), 'Quick actions', 'Shortcuts for common tasks, such as creating a user, subscribing a learner to a course or generating a certificate.', { side: 'bottom' }),
            step(visible('.dashboard-kpis'), 'Totals', 'Users, courses, subscriptions and completions. Each card opens the list behind it.', { side: 'bottom' }),
            step(lead('#registration-chart', '.dashboard-card'), 'Registrations', 'New user accounts over the period you pick. The dropdown changes the period.'),
            step(lead('#user-status-chart', '.dashboard-card'), 'User status', 'Active, suspended, inactive and waiting-approval accounts. Online presence is shown separately.'),
            step(lead('#course-activity-chart', '.dashboard-card'), 'Course activity', 'Enrollments, courses in progress and completions over the period you pick.'),
            step(lead('.top-courses', 'section'), 'Top courses', 'Enrolled learners compared with the learners who have opened each course. The access rate is the share that has opened it at least once.'),
            step(lead('.dashboard-table-wrap', 'section'), 'Recent users', 'The newest registrations and their status. View all opens the full user list.'),
            step(lead('.system-info', 'section'), 'Platform details', 'The platform version, environment and database. In a shared setup, the organisation details appear here instead.'),
            step(lead('.dashboard-reports .dashboard-panel'), 'Reports', 'Pick a saved report, then view or export it.'),
            note('That is the admin dashboard', 'Use the menu on the left to manage users, courses and reports.'),
        ],
    });

    // ---------------------------------------------------------------------------------------------------------
    // Runner
    // ---------------------------------------------------------------------------------------------------------
    const byId = (id) => tours().find((t) => t.id === id);

    // ---------------------------------------------------------------------------------------------------------
    // Adapters. Each takes the shared steps and resolves with true when the learner skipped or closed the tour,
    // false when it ran to the end.
    // ---------------------------------------------------------------------------------------------------------
    const driverAdapter = {
        available: () => !!(window.driver && window.driver.js),
        start: (steps) => new Promise((resolve) => {
            let skipped = false;
            window.driver.js.driver({
                steps: steps,
                skipMissingElement: true,
                showProgress: true,
                progressText: '{{current}} of {{total}}',
                prevBtnText: 'Back',
                doneBtnText: 'Finish',
                stagePadding: 6,
                overlayOpacity: isDark() ? 0.82 : 0.6,
                // Every step but the last offers "Skip tour", which ends this tour and the ones queued behind it.
                onPopoverRender: (popover, opts) => {
                    if (opts.driver.isLastStep()) return;
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'driver-popover-skip-btn';
                    btn.textContent = 'Skip tour';
                    btn.addEventListener('click', () => {
                        skipped = true;
                        opts.driver.destroy();
                    });
                    popover.progress.after(btn);
                },
                onDestroyed: (el, step, opts) => {
                    // The close button, Escape and a click on the overlay all dismiss the tour like Skip does.
                    skipped = skipped || ['close', 'escape', 'overlay'].indexOf(opts && opts.reason) !== -1;
                    resolve(skipped);
                },
            }).drive();
        }),
    };

    // EnjoyHint targets elements by CSS selector, so each step's element is tagged and addressed by that tag. A step
    // with no element is anchored to a 1px dot at the centre of the screen so its card opens in the middle.
    const enjoyhintAdapter = {
        available: () => typeof window.EnjoyHint === 'function',
        start: (steps) => new Promise((resolve) => {
            const attr = 'data-lms-tour';
            const clean = () => {
                document.querySelectorAll('[' + attr + ']').forEach((e) => e.removeAttribute(attr));
                const dot = document.getElementById('lms-tour-center');
                if (dot) dot.remove();
            };
            clean();
            const dot = document.createElement('div');
            dot.id = 'lms-tour-center';
            dot.style.cssText = 'position:fixed;top:50%;left:50%;width:2px;height:2px;pointer-events:none;';
            document.body.appendChild(dot);

            const total = steps.length;
            const script = steps.map((s, i) => {
                const el = typeof s.element === 'function' ? s.element() : s.element;
                (el || dot).setAttribute(attr, 'step-' + i);
                const p = s.popover || {};
                const last = i === total - 1;
                const step = {
                    selector: '[' + attr + '="step-' + i + '"]',
                    description: (p.title ? '<strong class="lms-tour-title">' + p.title + '</strong>' : '')
                        + '<div class="lms-tour-body">' + (p.description || '') + '</div>'
                        + '<div class="lms-tour-progress">' + (i + 1) + ' of ' + total + '</div>',
                    shape: el ? 'rect' : 'circle',
                    radius: 1,
                    margin: 6,
                    timeout: s.settle || 0,
                    prevButton: { text: 'Back' },
                    onBeforeStart: () => { if (s.onHighlightStarted) s.onHighlightStarted(el, s); },
                };
                if (s.advanceOnClick) {
                    // The learner clicks the highlighted control itself to move on, so no Next button.
                    step.event = 'click';
                    step.showNext = false;
                } else {
                    step.event = 'next';
                    step.event_type = 'next';
                    step.showNext = true;
                }
                if (last) {
                    step.nextButton = { text: 'Finish' };
                    step.showSkip = false;
                }
                return step;
            });

            const finish = (skipped) => {
                clean();
                resolve(skipped);
            };
            const hint = new window.EnjoyHint({
                btnNextText: 'Next',
                btnSkipText: 'Skip tour',
                backgroundColor: isDark() ? 'rgba(0, 0, 0, 0.82)' : 'rgba(0, 0, 0, 0.6)',
                onEnd: () => finish(false),
                onSkip: () => finish(true),
            });
            hint.set(script);
            hint.run();
        }),
    };

    const adapter = () => {
        const order = cfg.driver === 'enjoyhint' ? [enjoyhintAdapter, driverAdapter] : [driverAdapter, enjoyhintAdapter];
        return order.find((a) => a.available()) || null;
    };

    // Resolves with true when the learner skipped or closed the tour, false when it ran to the end or did not apply.
    // Waits for the page to be ready first, so a tour never opens behind a spinner or over another tour.
    const run = (id, force) => new Promise((resolve) => {
        const tour = byId(id);
        if (!tour || !adapter() || typeof window.whenPageReady !== 'function') {
            resolve(false);
            return;
        }
        // A replay is the learner's own click, so it does not wait for the page to settle.
        const whenReady = force ? (cb) => cb() : window.whenPageReady;
        whenReady(() => {
            if ((!force && isSeen(id)) || !tour.match()) {
                resolve(false);
                return;
            }
            // Steps whose target is not on this page are dropped now, so the "n of N" count stays honest.
            const steps = tour.steps().filter((s) => !s.element || s.element());
            if (!steps.length) {
                resolve(false);
                return;
            }
            adapter().start(steps).then((skipped) => {
                markSeen(id);
                if (tour.onDestroyed) tour.onDestroyed();
                resolve(skipped);
            });
        });
    });

    const runAll = async (force, pageOnly) => {
        const list = tours();
        // Sidebar first, then whichever page tours apply. Each waits for the one before it to end.
        for (let i = 0; i < list.length; i++) {
            const tour = list[i];
            if (pageOnly && tour.sidebar) continue;
            if (!(await run(tour.id, force))) continue;
            // Skipped: the tours still queued for this page are not shown either. Replays leave seen flags alone.
            if (!force) list.slice(i + 1).filter((t) => t.match()).forEach((t) => markSeen(t.id));
            break;
        }
    };

    // "Start Tour": a page with its own tour asks which one to run; any other page runs the menu and header tour.
    const replay = () => {
        const hasPageTour = tours().some((t) => !t.sidebar && t.match());
        if (!hasPageTour || !window.Swal) return runAll(true);

        return window.Swal.fire({
            title: 'Start a tour',
            text: 'Take a tour of this page, or of the whole ' + (isAdminArea() ? 'admin area' : 'platform') + ' including the menu and top bar.',
            showDenyButton: true,
            showCancelButton: true,
            confirmButtonColor: getComputedStyle(document.documentElement).getPropertyValue('--color-primary').trim() || '#2e5a27',
            confirmButtonText: 'This page',
            denyButtonText: 'Full tour',
            cancelButtonText: 'Cancel',
        }).then((choice) => {
            if (choice.isConfirmed) return runAll(true, true);
            if (choice.isDenied) return runAll(true);
        });
    };

    window.LmsTour = {
        run: (id) => run(id, true),
        replay: replay,
    };

    if (cfg.userId) {
        const start = () => runAll(false);
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
        else start();
    }
})();
