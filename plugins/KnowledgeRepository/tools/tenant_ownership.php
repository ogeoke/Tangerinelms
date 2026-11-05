<?php

// Report and complete the tenant ownership of knowledge created before Knowledge Repository 1.2.0.
//
//   php plugins/KnowledgeRepository/tools/tenant_ownership.php                 report only (changes nothing)
//   php plugins/KnowledgeRepository/tools/tenant_ownership.php --apply         assign what the data proves (as the plugin update does)
//   php plugins/KnowledgeRepository/tools/tenant_ownership.php --assign=12:34  give item 12 to tenant 34 (an administrator's decision
//                                                                               for an ambiguous item; repeatable)
// See docs/MULTITENANCY.md.

if (php_sapi_name() !== 'cli') {
    http_response_code(404);
    exit;
}

define('CORE', true);
define('IN_TANGERINE365', true);
define('_deeppath_', '../../../');

require_once dirname(__DIR__, 3) . '/base.php';
require_once _base_ . '/lib/lib.bootstrap.php';
Boot::init(BOOT_HOOKS);
require_once dirname(__DIR__) . '/Plugin.php';

use Plugin\KnowledgeRepository\KnowledgeTenantMigration;

$options = getopt('', ['apply', 'assign:']);
foreach ((array)($options['assign'] ?? []) as $pair) {
    [$itemId, $tenantId] = array_map('intval', explode(':', (string)$pair) + [1 => 0]);
    echo KnowledgeTenantMigration::assignItem($itemId, $tenantId)
        ? "Item {$itemId} now belongs to tenant {$tenantId}.\n"
        : "Item {$itemId} was not changed (unknown item or tenant, or global knowledge).\n";
}

$report = KnowledgeTenantMigration::run(isset($options['apply']));
if ($report['skipped']) {
    exit($report['skipped'] . "\n");
}

$verb = $report['applied'] ? 'assigned' : 'to assign';
printf("Items %s to their creator's tenant: %d\n", $verb, count($report['items_assigned']));
printf("Items left with the platform (no tenant creator): %d\n", count($report['items_platform']));
printf("Categories %s to a tenant: %d, made global (shared by several owners): %d\n", $verb, count($report['categories_assigned']), count($report['categories_global']));
printf("Tags %s to a tenant: %d, recorded views %s: %d\n", $verb, count($report['tags_assigned']), $verb, $report['views_assigned']);
printf("Related-item links between different owners (kept, not shown): %d\n", $report['cross_owner_links']);
if ($report['items_ambiguous']) {
    echo "\nAmbiguous items, left with the platform until assigned with --assign=ITEM:TENANT:\n";
    foreach ($report['items_ambiguous'] as $item) {
        printf("  #%d %s (created in tenant %d, last edited in tenant %d)\n", $item['id'], $item['title'], $item['creator_tenant'], $item['editor_tenant']);
    }
}
