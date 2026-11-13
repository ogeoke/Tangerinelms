# 1Gov theme for the LMS

The LMS presentation layer for the 1Gov instance ("Gov Knowledge"), built so the LMS looks like
one more application in the 1Gov family next to **Gov ECMS** and **Gov Mail**. It changes styling
and three Twig partials only: no controllers, models, routes, permissions or database objects.

## 1. Where it comes from

Measured from the live apps on govtest.convergenceondemand.com (November 2026), not guessed:

- **Gov ECMS** (`/ecms`) is the primary reference. Next.js + shadcn/ui on Tailwind, **Geist**
  (variable 100-900), and `html { font-size: 15px }`, so every rem in its design is 15px-based.
- **Gov Mail** (`/mail`) uses the same palette and shell with small drift: 14px root,
  `--radius: 0.8rem`, primary `#147C46`. Where the two differ, ECMS wins (approved decision).

## 2. Design tokens (`css/1gov-tokens.css`)

All tokens are custom properties on `body.theme-1gov`, prefixed `--og-`.

### Colour

| Token | Light | Dark | ECMS source |
|---|---|---|---|
| `--og-background` | `#FAFAFA` | `#171717` | `--background` |
| `--og-foreground` | `#171717` | `#F5F5F5` | `--foreground` |
| `--og-card` / `--og-popover` | `#FAFAFA` | `#1F1F1F` | `--card` |
| `--og-primary` | `#177248` | `#168853` | `--primary` (hsl 152.37 66.62% 26.83%) |
| `--og-primary-soft` | primary at 10% | primary at 18% | active nav, selected rows |
| `--og-primary-text` | `#177248` | `#34D399` | primary used as text (dark keeps 4.5:1) |
| `--og-secondary` / `--og-muted` | `#EDEDED` | `#2E2E2E` | `--secondary`, `--muted` |
| `--og-secondary-foreground` | `#333333` | `#E6E6E6` | |
| `--og-muted-foreground` | `#737373` | `#8C8C8C` | |
| `--og-accent` | `#E6E6E6` | `#383838` | hover surfaces |
| `--og-border` / `--og-input` | `#D9D9D9` | `#333333` | `--border`, `--input` |
| `--og-ring` | `#A6A6A6` | `#737373` | focus ring |
| `--og-sidebar` | `#F5F5F5` | `#1C1C1C` | `--sidebar-background` |
| `--og-success` | `#248F4F` | `#39AC67` | |
| `--og-warning` | `#F59F0A` | `#EEA62B` | |
| `--og-destructive` | `#EF4444` | `#DA3E3E` | |
| `--og-info` | `#3C83F6` | `#5593F7` | |
| `--og-chart-1..5` | `#177248 #26BF79 #EC9C13 #E05269 #8C4DCB` | | `--chart-1..5` |
| `--og-gradient-*` | emerald, blue, orange, amber | | ECMS stat cards |

### Type, shape, size

| Token | Value | Use |
|---|---|---|
| `--og-font-sans` | Geist (self-hosted, `fonts/`) | everything |
| `--og-font-mono` | Geist Mono | code |
| `--og-text-xs / sm / base / lg / xl / 2xl` | 11.25 / 13.125 / 15 / 16.875 / 18.75 / 22.5px | captions, body and controls, titles, greeting, stat values |
| weights | 400 body, 500 labels/buttons/nav, 600 card titles, 700 page titles, 800 greeting | |
| `--og-radius` | 0.625rem (9.375px) | buttons, inputs, menus |
| `--og-radius-md` / `-sm` | radius - 2px / - 4px | nav items, badges |
| `--og-radius-xl` | 0.75rem | cards, panels, stat cards |
| `--og-radius-dialog` | 1rem | dialogs |
| `--og-control-h` | 2rem (30px) | buttons, inputs, selects, header icon buttons |
| `--og-nav-item-h` | 30px | sidebar items |
| `--og-header-h` | 3.25rem (~49px, 52px with its border) | top bar |
| `--og-rail-w` / `--og-sidebar-w` | 62px / 232px | app rail / module sidebar |
| `--og-sidebar-w-mobile` | 18rem (270px) | off-canvas drawer below 992px |
| `--og-icon` | 1rem (15px) | Lucide icons |
| shadows | none on surfaces; `--og-shadow-popover` on menus, popovers, toasts | |

Breakpoints are Tailwind's: 640 / 768 / 1024 / 1280 / 1536px, plus the LMS shell's 992px drawer switch.

## 3. Layout

- **App rail** (62px): 1Gov apps from `Util_get1GovToggles()`, a 12px/600 muted label under each logo,
  the current app tinted.
- **Module sidebar** (232px, `#F5F5F5`): logo on top, sentence-case group labels (11.25px/500 at
  70% opacity), 30px items with 15px icons and 7.5px insets. Active item: green text on a 10% green
  tint. Submenus indent behind a 1px rule. Log out is red.
- **Top bar** (3.25rem, page background, 1px bottom border): tenant badge (the tenant's
  organisation name, as ECMS shows "GOVTEST"), view switch, network status, theme, notifications,
  apps, profile. Icon buttons are 30px outline squares 8px apart.
- **Content** on `#FAFAFA`: page header (breadcrumb, 15px/700 title, actions) on the page
  background, then bordered cards. No shadows.
- **Below 992px** the rail and sidebar become a 270px drawer opened from the header's panel button.
  Below 768px the tenant badge hides, padding tightens and wide tables scroll inside their panel.

## 4. Components (`css/1gov-components.css`)

| Component | Recipe |
|---|---|
| Buttons | 30px, radius-lg, 13.125px/500. Primary solid; outline is the default secondary (Reset, Sync, Filters); ghost; destructive is a soft red. Legacy Forma `Cancel/Undo` submits stay outline. |
| Inputs, selects, textareas | 30px, 1px `--og-input`, radius-lg, transparent fill, 3px ring on focus. bootstrap-select and select2 match. |
| Checkbox, radio, switch | `accent-color` primary; switch is a 2rem pill. |
| Cards (`.card`, AdminLTE `.box`, `.panel`) | card surface, 1px border, radius-xl, no shadow. Transparent `.box` wrappers become plain section headings. |
| Tables (Bootstrap, DataTables, YUI DataTable) | 2.5rem header on the page background, 13.125px cells, 1px row rules, muted hover, no zebra striping, no vertical rules, no YUI sprites. |
| Badges | pill, 1px border, 11.25px/500; status colours as soft fills. |
| Alerts | bordered, soft-tinted by status. |
| Dropdowns | popover surface, 1px border, radius-lg, 30px items with accent hover. |
| Dialogs and SweetAlert | 15px radius, 1px foreground/10 ring, 10% black backdrop with a 4px blur. |
| Tabs | ECMS line tabs (muted, active primary with 2px underline); `.nav-pills` is the ECMS segmented control. |
| Pagination | 30px ghost squares; current page outlined. Covers Bootstrap, DataTables and YUI paginators. |
| Breadcrumbs, tooltips, progress, list groups, toasts | muted 13px crumbs; inverted tooltips; 0.5rem pill progress; sonner-like toasts. |
| Empty and loading states | dashed neutral outline with muted text; skeletons on `--og-muted`. |
| Charts | Geist and the ECMS palette through `window.Apex` (`js/1gov-theme.js`); CSS `fill` re-colours bars that pages hard-code; Chart.js takes Geist and the muted text colour. |
| Forma buttons | `.forma-button` is the primary button, `.forma-button-v1` the outline one; row menus inside tables are small outline buttons. |
| Segmented controls | `.nav-pills` (catalogue, profile, teacher-area object switcher) as the ECMS muted track with a raised active item. |
| Coloured headers and banners | `.primary-bg` dialog headers and the forum search banner become plain headers and neutral panels. |
| Guided tours | driver.js popovers use the dialog surface and ECMS buttons. |

## 5. Architecture and isolation

```
templates/standard/
  layout/base.html.twig                          + body class theme-1gov, + include below (both gated)
  layout/partials/onegov_theme_assets.html.twig  loads this folder, only if Util_use1GovBranding()
  layout/partials/onegov_main-header.html.twig   + tenant badge (partial is already 1Gov-only)
  custom/1gov.css                                legacy 1Gov stylesheet (shell mechanics, see 6)
  custom/1gov/
    README.md
    css/1gov-tokens.css       tokens and the bridge to existing LMS variables
    css/1gov-layout.css       base typography, shell (profile menu, tenant badge, active nav)
    css/1gov-components.css   component recipes and the shared-override section
    css/1gov-pages.css        dashboard, My Courses, catalogue, course area, admin lists
    css/1gov-learner.css      Gov Knowledge learner redesign (section 10)
    css/1gov-responsive.css   drawer width, phone/tablet rules
    js/1gov-theme.js          window.OneGovTheme; chart defaults
    fonts/                    Geist and Geist Mono variable woff2 + OFL licence
```

- **Gate.** One condition everywhere: `Util_use1GovBranding()` = `is1Gov()` (CLIENT_NAME or
  APP_INSTANCE is `1gov`) and (`X-Source-System: 1Gov` from the portal gateway, or a dev
  APP_ENV). It is the same gate the existing 1Gov shell and `custom/1gov.css` already use, so the
  new layer never appears without the shell it styles.
- **Scope.** Every selector in `css/` starts at `body.theme-1gov` (the root font size uses
  `html:has(> body.theme-1gov)`). Nothing styles a bare element.
- **Cascade.** The files load after `static/theme.css`, the last shared stylesheet, so equal
  specificity resolves in their favour without `!important`.
- **Variables first.** `1gov-tokens.css` re-points the LMS's own `--color-*`, `--theme-*`, `--bs-*`,
  `--chip-*` and `--onegov-*` variables on `body.theme-1gov`. Shared stylesheets that read those
  variables pick up the 1Gov palette with none of their selectors overridden.
- **Other clients** get byte-identical HTML (verified, section 8): the include renders nothing and
  the body-class condition prints nothing.

### `!important` policy

New rules do not use `!important`, except to beat an `!important` declaration in a stylesheet every
client loads (`static/style_override.css`, `static/theme.css`, `style/base.css`, the modern
template's `color_theme.css`) or an inline style. Each such rule sits in an "Overrides of shared
!important rules" block and quotes the shared rule it beats, so it can be deleted when that rule is
scoped to its own client. Count: 112 declarations (components 104, layout 5, pages 2,
responsive 1, tokens 0), against 1,107 still in the legacy file. Base rules that only replace
element defaults (links, headings) use `:where()` so components keep their own colours and sizes.

The clean fix, outside this change because it touches files every client loads: scope the shell
and course-page `!important` rules in `style_override.css` / `theme.css` to the clients that need
them (for example `:not(.theme-1gov)`), after which most of these overrides can go.

## 6. Legacy `custom/1gov.css` migration

`custom/1gov.css` (3,712 lines, 1,107 `!important`, down from 3,839 / 1,127) still owns the shell
mechanics: fixed header and sidebar positioning, the collapse/drawer behaviour, AdminLTE collapse
fixes, the SCORM iframe height, tour (EnjoyHint/driver) styling, network status and the error page.
Those rules out-rank shared `!important` shell rules that also style other clients' general sidebar,
which is why they were not moved wholesale.

| Area | Status |
|---|---|
| Base typography (Inter, heading sizes, forced 14px) | Moved to `1gov-layout.css`, removed from legacy |
| Hard-coded palette (old green `#006D43`, Tailwind greys, `#212529`, 8px/6px radii, 32px controls) | Re-pointed at tokens in place (139 values) |
| Sidebar geometry, group labels, hover, submenus | Re-pointed at ECMS values in place |
| Header and content surfaces | Re-pointed at `--og-background` in place |
| "Merge content-header into a white card" | Removed; replaced in `1gov-pages.css` |
| Dead filter-bar rule (never won against the shared `#id` rule) | Removed |
| Shell positioning, drawer, collapse, tours, error page, network status | Still in legacy; next migration step |

To move the next block: copy it into `1gov-layout.css` under `body.theme-1gov`; keep `!important`
only where the browser shows a shared `!important` declaration still winning (check the computed
style's source in DevTools, including `@import`ed sheets and `var()` shorthands, which DevTools
lists but `CSSStyleDeclaration` longhands hide); verify; then delete it from `1gov.css`.

## 7. Page coverage

Walked through in the browser (desktop; light and dark where noted):

- **Student:** dashboard (light, dark, phone, tablet), My Courses (light, dark drawer), catalogue,
  community forum and thread list (light, dark), Knowledge Repository, Knowledge AI widget,
  Gamification hub, Video Conference, profile, and in a course: course documents (learning-object
  list), report card, calendar; shell menus (profile, notifications, apps, theme).
- **Teacher (course areas):** learning-object management (My / Course / Shared objects), Stat Area
  usage stats.
- **Admin:** admin dashboard, user management (light, dark), groups, course management,
  certificate management, reports (light, dark), configuration settings.

Every LMS and admin menu route (78) was also fetched and its server HTML surveyed for component
classes with no 1Gov coverage; that found the admin dashboard, plugin widgets, Forma buttons and
`.primary-bg` headers, all now covered. Not opened individually: forum post editor, test taking and
review (would create attempts), assignment submission, enrolment dialogs, and the rest of the admin
configuration screens; they use the components verified above.

## 8. QA record (local, 2026-11-05)

Isolation, by fetching `lms/mycourses`, `adm/usermanagement` and `alms/course` as a signed-in user
under each `.env` configuration (the original `.env` was restored byte-for-byte afterwards):

| Configuration | `theme-1gov` | `custom/1gov/` assets | Client stylesheet |
|---|---|---|---|
| 1gov, APP_ENV=dev | yes | 7 (5 css, 1 js, font preload) | `1gov.css` |
| 1gov, production, no portal header | no | 0 | none (unchanged gate) |
| 1gov, production, `X-Source-System: 1Gov` | yes | 7 | `1gov.css` |
| fbn, dev (with and without the 1Gov header) | no | 0 | `fbn.css` |
| no client, dev (with the 1Gov header) | no | 0 | none |

For the fbn configuration, the full My Courses HTML was rendered with this branch's
`base.html.twig` and with `1gov-prod`'s; after normalising tokens the only differences were the
AI assistant's randomly chosen suggestion prompts.

Also checked: no console errors on the dashboard or user management; every theme asset returns
200; Geist loads; the drawer opens and closes at 390px and 820px; the universal Geist rule adds no
measurable style-recalculation cost (A/B timing on the forum page).

Found during the page pass, not caused by the theme: `appCore/index.php?r=alms/eventrules/show`
(E-learning / Event Rules in the admin menu) returns HTTP 500 locally because
`EventrulesAlmsController` does not exist (sql-error.log, 2026-11-05 15:42).

Not verified: the FBN, PremiumTrust and other client deployments themselves (only their
configuration was simulated locally), real mobile devices, and the pages listed as "not opened
individually" above.

## 9. Known limitations

- **Quick Actions** (ECMS header, left) is not implemented: ECMS fills it with create shortcuts
  specific to ECMS, and the LMS has no role-aware equivalent without new backend logic.
- YUI tree folder icons are dark sprites and stay dark in dark mode.
- Canvas charts (Chart.js in the Stat Area) keep the colours each page passes for its data; only
  their font and text colour follow the theme. ApexCharts bars in the legacy green are re-coloured.
- A few plugin pages (Knowledge Repository hero, Gamification hub) keep their own layouts, which
  already sit close to ECMS; only shared components inside them are restyled.
- Course cover images and the catalogue's card internals are styled by `style_override.css`
  (`!important`) and already follow the tokens, so they were left as they are.

## 10. Learner redesign (Gov Knowledge learner screens, 11 pages)

Markup changes are gated on `use1GovBranding()` (PHP, `lib/lib.utils_ext.php`) / `Util_use1GovBranding()` (Twig),
the same gate as the theme; other clients keep their markup through an `else` branch. Styles live in
`css/1gov-learner.css`; behaviour in `js/1gov-theme.js` (client paging `[data-og-paged]`, Grid/List
`[data-og-view]`, Quick Actions help desk shortcut, course-documents row labels).

| Screen | Where |
|---|---|
| Shell: sidebar groups, Quick Actions | `layout/appLms/menu.html.twig`, `partials/onegov_main-header.html.twig` |
| Overview (dashboard) | dashboard `welcome` and `courses` blocks; figures from `appLms/lib/lib.onegov_learner.php` |
| Leaderboard / achievements | Gamification plugin block `DashboardBlockGamificationLms` (core lists plugin blocks: `DashboardsettingsAdm::blockFile()`) |
| My Courses | `appLms/views/elearning/_tabs_block.php`, `courselist.html.twig` (Recently Viewed: own 1Gov cards `og-recent`, shows all, max 4; All Courses List view: `og-mtable` table, data from `ElearningLmsController::withOneGovListData`) |
| Course Catalogue | `catalog/partials/catalog_header.html.twig` (header shortcuts, filter card with catalogue tabs + count), `catalog.html.twig` (Categories card), `catalog/courselist.html.twig` (panel, Grid/List, pager; List view = `og-ctab` table reusing the enrol partials), `partials/course-card.html.twig` ("Enrolment closed" on 1Gov catalogue cards), `js/1gov-catalog.js`, catalogue section of `css/1gov-pages.css` |
| Curricula | `appLms/views/coursepath/_tabs_block.php` (search + status toolbar wired to the existing `coursepath_search_callback_*`), `coursepath/_onegov_coursepath.php` (learning-path cards, loaded by `coursepath/all`), data from `OneGovLearner::coursepathSteps` (same prerequisite/access rules as the legacy view), Curricula section of `css/1gov-learner.css` |
| My Skills | `appLms/modules/mycompetences/mycompetences.php` (1Gov branch), `mycompetences/_onegov_skills.php` (summary, search/filters/sort, skill cards, details `<dialog>`, skills from current courses), data from `OneGovLearner::skills`, My Skills section of `css/1gov-learner.css`. Dev data: `php bin/dev_seed_my_skills.php --user=IDST [--remove]` (APP_ENV=dev/local only) |
| User profile | `lib/lib.onegov_profile.php` (`OneGovProfile`: identity header, learning summary, section cards, courses/skills/roles/groups lists), used by `UserProfileViewer::getNewProfileView` in `lib/lib.user_profile.php` (learner page `r=lms/profile/show` and admin full profile `r=adm/usermanagement/editprofile`) and by `appCore/views/usermanagement/user_profile.php` (quick-profile dialogs from the dashboard and User Management); User profile section of `css/1gov-pages.css`. Edit pages (ap=mod_profile, mod_profiledetail, mod_password, uploadavatar, mod_policy): `OneGovProfileForms` in the same file, called from the matching `UserProfileViewer` builders; same form ids, field names and save actions |
| Community forum | `public_forum.php` `forum()` table view; search posts to `forumsearch()` |
| Help Desk | `layout/appLms/helpdesk_modal.html.twig` (same ids/fields; "Mark as priority" clears `priorita`) |
| Knowledge AI Assistant | plugin views `show.php`, `_chat_sidebar.php` (search filters the listed chats) |
| My Certificates | `appLms/views/mycertificate/show.php` |
| Course header / tabs | `layout/coursemenu_lat.html.twig` (full header on Course documents, compact on the other tabs), `Layout::courseMenu()` `user_status` |
| Course documents (Student Area) | `js/1gov-theme.js` decorateCourseDocuments (course menu title + count, LO icon tiles, status icons, stats + action buttons, locked rows with their reason and "Unlocks n items" from `window.OG_LO` = `LoLmsController::oneGovLoMap()`), "Course area: Student Area" block in `css/1gov-learner.css` |
| Course documents | rows decorated by `js/1gov-theme.js` (main.js draws them) |
| Introduction | `htmlfront.php` (same TinyMCE form, save / undo) |
| Announcements | `advice.php` (`unreadAdviceIds()` shared by the list and the tab count) |
| Report card | `gradebook.php` `showgrade` (same table and export links) |
