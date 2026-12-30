<?php

// the rules of who is at risk, without a database
require __DIR__ . '/../src/Text.php';
require __DIR__ . '/../src/Rules.php';

use Plugin\AtRiskNudges\Rules;

$limits = ['high_days' => 3, 'medium_days' => 7, 'watch_days' => 14, 'overdue_limit_days' => 90];
$failed = 0;
$is = static function ($got, $want, string $what) use (&$failed): void {
    if ($got !== $want) {
        $failed++;
        echo "FAIL $what: got " . var_export($got, true) . "\n";
    }
};
foreach ([[0, -1, 'overdue'], [1, -5, 'overdue'], [0, -91, null], [0, 0, 'high'], [0, 3, 'high'], [0, 4, 'medium'], [0, 7, 'medium'], [0, 8, 'watch'], [0, 14, 'watch'], [0, 15, null], [1, 2, null], [2, -5, null]] as [$s, $d, $want]) {
    $is(Rules::level($s, $d, $limits), $want, "status $s, days $d");
}
$is(Rules::dueDate(['date_expire_validity' => null, 'date_end' => '2027-03-01', 'date_first_access' => '2027-01-01 10:00:00', 'valid_time' => 10]), '2027-01-11', 'earliest date wins');
$is(Rules::dueDate(['date_end' => '0000-00-00']), null, 'no date');
$is(Rules::daysLeft('2027-01-10', '2027-01-07'), -3, 'days left');
$is(Rules::draft('Ada', 'Safety', '2027-01-07', 1)[0], 'Due soon: Safety', 'subject');
echo $failed ? "$failed failed\n" : "all passed\n";
exit($failed ? 1 : 0);
