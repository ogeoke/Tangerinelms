<?php

/*
 * Public certificate verification: verify-certificate.php?cert_number=TNG-XXXX-XXXX-XXXX
 *
 * Runs the normal front controller (index.php) with the route fixed to homepage/verifycert, so the bootstrap, tenant
 * resolution, layout and controller are the same as index.php?r=adm/homepage/verifycert. Every other request
 * parameter is dropped, so this URL can only reach the verification page.
 */

$certNumber = isset($_GET['cert_number']) && is_string($_GET['cert_number']) ? substr(trim($_GET['cert_number']), 0, 64) : '';

$_GET = ['r' => 'adm/homepage/verifycert'];
if ($certNumber !== '') {
    $_GET['cert_number'] = $certNumber;
}
$_POST = [];
$_REQUEST = $_GET;

require __DIR__ . '/index.php';
