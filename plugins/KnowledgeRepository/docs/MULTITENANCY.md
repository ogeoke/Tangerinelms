# Knowledge Repository: tenant isolation and Global Knowledge (1.2.0)

## Behaviour

| Item | Base Super Admin | Tenant A | Tenant B |
|---|---|---|---|
| Tenant A knowledge | full access | visible, editable | hidden |
| Tenant B knowledge | full access | hidden | visible, editable |
| Published global knowledge | editable | read-only | read-only |
| Draft / archived / expired global knowledge | editable | hidden | hidden |

- **Cloud mode** (`isCloudInstance()`, env `APP_INSTANCE` = cloud, humanmanager or 1gov) applies the rules. In
  Enterprise/Standalone mode nothing is filtered and the Global Knowledge controls are not shown: the module behaves
  exactly as in 1.1.0.
- **Tenant** = the authenticated user's `core_user.tenant_id` (`FormaUser::getTenantId()`). It never comes from the
  request, the session tenant or the `tenant_data` cookie. REST requests use the token's user
  (`API::getAuthenticatedUserId()`). The Knowledge Assistant retrieves for the user asking the question.
- **Base Super Admin** = god admin with no tenant (the convention `updateTenantIdAfterInsert()` and
  `AuditTenantScope` already use). Tenant admins are god admins with a tenant and are treated as tenants.
- Other main-site users (platform admins, main-site learners) work with the platform's own knowledge
  (`tenant_id` NULL) plus published global knowledge. They cannot create or change global knowledge.

## Data model

| Table | New columns | Meaning |
|---|---|---|
| knowledge_items | `tenant_id` INT NULL, `is_global` SMALLINT 0 | owner. Global = `is_global = 1` (always `tenant_id` NULL); NULL alone = platform-private |
| knowledge_categories | `tenant_id`, `is_global` | same rules. Global knowledge must use a global category (or none) |
| knowledge_tags | `tenant_id` | tag pool per tenant. The platform pool (NULL) also serves global knowledge |
| knowledge_views | `tenant_id` | the reader's tenant, so global-knowledge usage can be analysed per tenant |

Content blocks, FAQ entries, attachments, item-tag links and relations have no tenant of their own. They are reached
only through their item, so they cannot disagree with it.

Slugs stay unique across the installation. A clash with another tenant's slug is resolved silently with a numeric
suffix, never reported.

## Where it is enforced

All reads and writes go through `src/KnowledgeService.php`, which takes its conditions from
`src/KnowledgeTenantScope.php`. The admin backend, LMS pages, REST API (`api/lib/api.knowledge.php`) and the
Knowledge Assistant all use it, so no path skips the checks.

- **Reads:** `publicCondition()` (learner-facing, also used by the assistant's retrieval) and `adminScope()` (admin
  backend). Applied to items, search, related items, categories, tags, attachments, statistics and analytics.
- **Writes:** `getWritableItem()` / `getWritableContent()` / `getWritableCategory()` guard every mutation, including
  content blocks, FAQ entries, reordering, tags, relations, attachments, status changes and deletes.
- **Global flag:** only the base Super Admin may set or clear it, enforced in `saveItem()` / `saveCategory()`.
  Knowledge owned by a tenant cannot be made global: no tenant's private content is ever published to everyone.
  To share it, create it as platform knowledge.
- **Related items:** a tenant item may link to its own or global knowledge. Global knowledge may only link to global
  knowledge. Links that became invalid are kept but not shown.
- **Assistant:** the index (`knowledge_chat_chunks`) holds every tenant's published knowledge and is maintained in
  `KnowledgeTenantScope::system()`. Retrieval and suggestions filter in SQL, as the asking user, before anything
  reaches the model. Rebuilding the index and its diagnostics are restricted to the base Super Admin in Cloud mode.
- **Files:** served only by the download routes, after the item check. `files/appLms/knowledgerepo/.htaccess`
  (`deny from all`) is written on install/update and on upload.

## Upgrade

1. Deploy the code. Until step 2 has run, Cloud tenants see no knowledge: the rules fail closed.
2. Administration > Plugins: update **Knowledge Repository** to 1.2.0. This runs `db/<driver>/update.sql`, which
   adds the columns and indexes and is safe to run repeatedly. It then runs `Plugin::update()`, which assigns ownership.
3. Review the result: the summary is in the PHP error log ("Knowledge Repository tenant ownership migration"). For
   the full report:
   ```
   php plugins/KnowledgeRepository/tools/tenant_ownership.php          # report only
   php plugins/KnowledgeRepository/tools/tenant_ownership.php --assign=ITEM_ID:TENANT_ID
   ```

### Pre-existing knowledge

The ownership migration is `KnowledgeTenantMigration`. It is safe to run again: it only touches rows that still have
no owner.

- **Items:** an item goes to the tenant of the user who created it. If the creator has no tenant, or the author is
  unknown, it stays with the platform: private, visible to no tenant. If its last editor belongs to a different
  tenant, it is **ambiguous**: it stays with the platform and is listed in the report. An administrator then assigns
  it with `--assign`. Nothing becomes global knowledge.
- **Categories:**
  - used only by one tenant's items: becomes that tenant's.
  - used by several owners: becomes global, with its parents. Before 1.2.0 every tenant could already see it.
  - unused: stays with the platform.
- **Tags:** used only by one tenant's items: becomes that tenant's. Shared tags stay in the platform pool and are
  copied into the tenant's own pool the next time one of its items is saved.
- **Views:** recorded views get the reader's tenant.
- **Cross-owner related links:** kept, not shown, and counted in the report.

## Tests

`tests/tenant_isolation.php` runs through the LMS's own MySQL/MSSQL drivers on a throwaway database
(`kr_tenant_test`, created and dropped). It covers:

- the 1.1.0 → 1.2.0 upgrade, including repeated runs and the ownership migration;
- cross-tenant read, edit and delete, by id and by slug;
- forged global flags;
- draft, archived and expired global knowledge;
- attachments, related items, tags, categories, search and statistics;
- per-tenant view analytics;
- assistant retrieval;
- REST token scoping;
- Enterprise mode.

```
docker exec -e KR_TEST_DB_TYPE=mysqli -e KR_TEST_DB_HOST=tangerine-mysql -e KR_TEST_DB_USER=root -e KR_TEST_DB_PASS=... \
    -w /var/www/html tangerine-web php plugins/KnowledgeRepository/tests/tenant_isolation.php
docker exec -e KR_TEST_DB_TYPE=mssql -e KR_TEST_DB_HOST=tangerine-mssql -e KR_TEST_DB_USER=sa -e KR_TEST_DB_PASS=... \
    -w /var/www/html tangerine-web php plugins/KnowledgeRepository/tests/tenant_isolation.php
```

Manual check on a Cloud instance after the update. Use a tenant A admin, a tenant B admin and the base Super Admin:

- the listing filter and Global badge;
- `edit&id=<other tenant's item>` redirects with "not found";
- `edit&id=<global item>` opens the read-only preview;
- the AJAX `setstatus` / `delete` / `delattachment` routes with another tenant's ids return `success: false`;
- `downloadattachment&id=<other tenant's file>` is refused;
- `/api/knowledge/getResource?knowledgeId=<other tenant's item>` returns 404.

## Knowledge Assistant analytics (KnowledgeAssistant 1.5.0)

A tenant admin sees only the activity of their tenant's users. The base Super Admin sees everything. Enterprise mode is
unchanged.

- **Conversations, messages, feedback and events** have no tenant column. They are scoped through the user who made
  them (`core_user.tenant_id`, `KnowledgeTenantScope::usersSql()`). This covers the conversation list, opening,
  archiving, restoring and deleting a conversation, and every dashboard figure.
- **Knowledge gaps** (`knowledge_chat_unanswered`) have a `tenant_id`: the asking user's tenant, or `0` for the main
  site and for every question outside Cloud mode. Questions are unique per `(tenant_id, normalized_question)`.
  Gaps recorded before 1.5.0 cannot be attributed, so they get `0` and only the base Super Admin and main-site admins
  see them.
- Best-match and resolved knowledge titles on a gap are shown only when the viewer may see that knowledge.
- **Index health** on a tenant's dashboard covers that tenant's published knowledge and published global knowledge.

Upgrade: Administration > Plugins, update **Knowledge AI Assistant** to 1.5.0. `db/<driver>/update.sql` is safe to run
repeatedly. Tests: `plugins/KnowledgeAssistant/tests/tenant_isolation.php`, which takes the same environment variables
as the test above.
