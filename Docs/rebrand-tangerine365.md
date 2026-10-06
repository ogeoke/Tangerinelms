# Forma LMS → Tangerine365 rename

Branch `rebrand/tangerine365`. Stages 1 and 2 are done; stage 3 was left out on purpose (see below).

## Done

| Stage | Commit | Scope |
|---|---|---|
| 1. Visible text | `36bf1ee0f` | Language packs, installer texts, page meta, logger title, plugin title. Migration `Version20261006000001` updates the same texts already in the database (translations, `owned_by`, `page_title`, mail templates). |
| 2. Code names | `9ba64b6fd` | Namespace `FormaLms\` → `Tangerine365\`, 70 `Forma*` classes → `Tangerine365*` (files renamed), `IN_FORMA` / `FORMAIMPORT_*` constants, `FormaAuth` plugin → `Tangerine365Auth`. Migration `Version20261006000002` renames class and plugin names stored in the database. |

Kept on purpose:

- License and copyright headers: required by the GPL.
- `Formalms\Migrations` namespace: Doctrine records executed migrations by class name; renaming it would re-run every migration.
- API `X-Authorization` accepts both `Tangerine365` and `FormaLMS`, and login accepts `plugin=FormaAuth`, so existing apps and login forms keep working.
- Lowercase connector keys (`forma-users`, `connector.formausers.php`): stored data keys, not class names.
- Composer autoloader was edited by hand, not regenerated: a local `composer dump-autoload` raised the platform check to PHP 8.0 and dropped entries.

## Deploy

1. Test on staging first: the branch was checked statically (lint, class references, autoload) but not run.
2. Run the migrations.
3. Reset opcache and clear all sessions: sessions hold serialized `FormaUser` objects, so everyone signs in again once.

## Stage 3, not done: front-end names

About 2,000 CSS and JavaScript names still say Forma: `forma-button`, `forma-dropdown`, `sm-forma`, `formaModal`, the jQuery plugins `FormaTable` and `FormaFileUploader`, and `window.frontend.modules.FormaTable`. Users never see them.

Why it was left:

- They are defined in compiled bundles (`templates/standard/static/main.js`, `main.min.css`, `main.highcontrast.min.css`). The front-end source those bundles are built from is not in this repo.
- Renaming them means hand-editing minified files. The next rebuild from source would silently undo it and break styling.
- One missed name breaks a button or table somewhere, for no visible gain.

To do it properly:

1. Find the front-end source repo the bundles are built from.
2. Rename the classes and JS names there, rebuild, and commit the new bundles.
3. In the same change, update every twig/PHP/JS file and plugin that uses those names here (`grep -rE "forma-|FormaTable|FormaFileUploader|sm-forma|formaModal"`).
