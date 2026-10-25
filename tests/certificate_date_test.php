<?php

// php tests/certificate_date_test.php : the dates of the certificate pages never show 1970
define('CERT_DATE_TEST', true);
require __DIR__ . '/../appLms/lib/lib.certificate_date.php';
date_default_timezone_set('Africa/Lagos');

$failed = 0;
$check = static function (string $name, bool $ok) use (&$failed): void {
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n";
    if (!$ok) {
        ++$failed;
    }
};

foreach ([null, false, '', '   ', '0000-00-00', '0000-00-00 00:00:00', '0000/00/00', 'not a date', '1970-01-01', '1970-01-01 00:00:00', '1969-12-31 23:00:00', 0, '0'] as $i => $empty) {
    $check('empty or wrong value #' . $i . ' (' . var_export($empty, true) . ') shows nothing', CertificateDate::format($empty) === '');
}
$check('a real date is kept, in 24 hours', CertificateDate::format('2024-08-07 15:10:08') === '2024-08-07 15:10:08');
$check('a date without a time', CertificateDate::format('2025-11-25') === '2025-11-25 00:00:00');
$check('another format', CertificateDate::format('2026-10-25 13:42:33', 'j M Y') === '25 Oct 2026');
$check('never 1970, whatever it is given', strpos(CertificateDate::format(strtotime('')), '1970') === false);

echo $failed === 0 ? "all certificate date checks passed\n" : "$failed failed\n";
exit($failed === 0 ? 0 : 1);
