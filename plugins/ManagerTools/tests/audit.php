<?php

/**
 * Checks that every audit event type used by the plugin's code is listed in AUDIT.md, and that AUDIT.md lists nothing the code does not use.
 *
 *   php plugins/ManagerTools/tests/audit.php
 */

$root = dirname(__DIR__);
$code = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if ($file->getExtension() !== 'php' || strpos($file->getPathname(), DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR) !== false) {
        continue;
    }
    if (preg_match_all("/'(manager_tools\.[a-z_]+)'/", (string)file_get_contents($file->getPathname()), $m)) {
        foreach ($m[1] as $type) {
            $code[$type] = true;
        }
    }
}
$doc = [];
if (preg_match_all('/`(manager_tools\.[a-z_]+)`/', (string)file_get_contents($root . '/AUDIT.md'), $m)) {
    foreach ($m[1] as $type) {
        $doc[$type] = true;
    }
}
$failures = 0;
foreach (array_diff_key($code, $doc) as $type => $_) {
    echo "FAIL: $type is used by the code but is not in AUDIT.md\n";
    ++$failures;
}
foreach (array_diff_key($doc, $code) as $type => $_) {
    echo "FAIL: $type is in AUDIT.md but not used by the code\n";
    ++$failures;
}
echo $failures === 0 ? 'ok: AUDIT.md lists exactly the ' . count($code) . " event types of the code\n\nall checks passed\n" : "\n$failures check(s) FAILED\n";
exit($failures === 0 ? 0 : 1);
