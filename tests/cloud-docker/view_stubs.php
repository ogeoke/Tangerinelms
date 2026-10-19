<?php
// The LMS's page header (lib.template.php) for the apps that draw a plugin screen; the real one is loaded only by the tests that boot the whole LMS.
if (!function_exists('getContentHeader')) { function getContentHeader($title, $breadcrumbs = [], $subtitle = null) { return '<h3 class="page-title">' . $title . '</h3>'; } }
