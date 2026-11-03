<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

$base = dirname($_SERVER['PHP_SELF'] ?? '/');
if ($base === '\\' || $base === '.') $base = '/';
$base = rtrim(str_replace('\\', '/', $base), '/');

header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
header('Location: ' . ($base === '' ? '' : $base) . '/appCore/', true, 302);
exit;
