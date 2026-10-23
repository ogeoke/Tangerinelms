<?php
/** Tiny test kit: every check records ok / SQLERR / WRONG / ERROR for the report table. */
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/Seed.php';
require __DIR__ . '/fixture.php';

spl_autoload_register(static function (string $class): void {
    if (preg_match('/^Plugin\\\\([A-Za-z]+)\\\\(.+)$/', $class, $m)) {
        $file = _base_ . '/plugins/' . $m[1] . '/src/' . str_replace('\\', '/', $m[2]) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

$GLOBALS['results'] = [];

/** @param callable $fn returns true, or a string that says what was wrong */
function check(string $area, string $name, callable $fn): void
{
    $GLOBALS['sql_errors'] = [];
    $status = 'ok';
    $detail = '';
    try {
        $r = $fn();
        if (is_array($r) && isset($r['note'])) {
            $status = 'NOTE';
            $detail = $r['note'];
        } elseif ($r !== true && $r !== null) {
            $status = 'WRONG';
            $detail = is_string($r) ? $r : json_encode($r);
        }
    } catch (Throwable $e) {
        $status = 'ERROR';
        $detail = get_class($e) . ': ' . $e->getMessage() . ' @ ' . str_replace(_base_ . '/', '', $e->getFile()) . ':' . $e->getLine();
    }
    if ($GLOBALS['sql_errors']) {
        $status = 'SQLERR';
        $detail = implode(' ## ', array_slice(array_unique($GLOBALS['sql_errors']), 0, 3)) . ($detail !== '' ? ' ## ' . $detail : '');
    }
    $GLOBALS['results'][] = ['area' => $area, 'name' => $name, 'status' => $status, 'detail' => substr($detail, 0, 900)];
}

function finish(string $file): void
{
    $driver = getDatabaseDriver();
    @mkdir(dirname($file), 0777, true);
    file_put_contents($file, json_encode(['driver' => $driver, 'results' => $GLOBALS['results']], JSON_PRETTY_PRINT));
    $count = [];
    foreach ($GLOBALS['results'] as $r) {
        $count[$r['status']] = ($count[$r['status']] ?? 0) + 1;
        if ($r['status'] !== 'ok') {
            echo sprintf("[%s] %s / %s :: %s\n", $r['status'], $r['area'], $r['name'], $r['detail']);
        }
    }
    echo "$driver: " . json_encode($count) . "\n";
}
