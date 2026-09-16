<?php

$krEscape = $krEscape ?? static fn($value): string => htmlspecialchars(
    (string) $value,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);

$krDate = $krDate ?? static function ($value): string {
    $time = empty($value) ? false : strtotime((string) $value);

    return $time === false ? '' : date('M j, Y', $time);
};
