<?php
/**
 * Sign-in on a client's own address (subdomain), included by run.php.
 *
 * The local site runs with one address for everyone (USE_SINGLE_DOMAIN=true), and in APP_ENV=dev the LMS only takes
 * a subdomain from hosts ending in .localhost (TenantContext::getSubdomain). For these tests only, the two keys are set to
 * what a live multi-address site uses (USE_SINGLE_DOMAIN=false, APP_ENV=production) and put back afterwards, also after a
 * crash. The client addresses are reached with curl's --resolve (no hosts file change); Laragon's vhost already answers
 * for *.tangerinelms.test.
 */

/** sets KEY=value in .env and returns the old line (null when there was none) */
function ti_env_key(string $key, ?string $value, ?string $oldLine = null): ?string
{
    $env = TI_ROOT . '/.env';
    $text = file_get_contents($env);
    $current = preg_match('/^' . preg_quote($key, '/') . '=[^\r\n]*/m', $text, $m) ? $m[0] : null;
    $line = $oldLine ?? ($value === null ? null : $key . '=' . $value);
    if ($current !== null) {
        $text = $line === null ? preg_replace('/^' . preg_quote($key, '/') . '=[^\r\n]*\R?/m', '', $text, 1) : str_replace($current, $line, $text);
    } elseif ($line !== null) {
        $text = rtrim($text, "\r\n") . "\n" . $line . "\n";
    }
    file_put_contents($env, $text);

    return $current;
}

$hostOf = static fn ($t) => (string) ti_one('SELECT domain FROM core_domain_configs WHERE orgId = ' . (int) $t['orgId']) . '.' . parse_url(ti_base_url(), PHP_URL_HOST);
$hostA = $hostOf($A);
$hostB = $hostOf($B);
$baseA = 'https://' . $hostA;
$baseB = 'https://' . $hostB;
$resolve = [$hostA . ':443:127.0.0.1', $hostB . ':443:127.0.0.1'];

$oldSingle = ti_env_key('USE_SINGLE_DOMAIN', 'false');
$oldEnv = ti_env_key('APP_ENV', 'production');
$restoreSub = static function () use ($oldSingle, $oldEnv) {
    static $done = false;
    if (!$done) {
        $done = true;
        ti_env_key('USE_SINGLE_DOMAIN', null, $oldSingle);
        ti_env_key('APP_ENV', null, $oldEnv);
    }
};
register_shutdown_function($restoreSub);

try {
    $browser = static function (string $name) use ($resolve) {
        $b = new TiBrowser($name);
        $b->resolve = $resolve;

        return $b;
    };
    $titleOf = static function (array $r): string {
        return preg_match('/<title>([^<]*)/', $r['body'], $m) ? trim($m[1]) : '';
    };

    // control: client A's learner signs in on client A's own address, without typing an organisation
    clear_login_lock();
    $own = $browser('A on A');
    $ownOk = $own->login($A['learner']['username'], $A['learner']['password'], '', $baseA);
    $ownPage = $own->get($baseA . '/appLms/index.php?r=lms/mycourses/show');
    if (!$ownOk || strpos($titleOf($ownPage), 'Test A') === false) {
        foreach (['SUB1' => "Sign in on another client's address", 'SUB2' => "Use one client's session on another client's address"] as $id => $title) {
            result($id, $title, 'UNCLEAR', 'Control failed: client A\'s learner could not sign in on client A\'s own address ' . $hostA . ' (signed in: ' . ($ownOk ? 'yes' : 'no') . ', page "' . $titleOf($ownPage) . '").');
        }
    } else {
        // SUB1: client B's learner tries client A's address, without and with B's organisation
        $leakSub1 = [];
        foreach (['without an organisation' => '', 'with client B\'s organisation number' => (string) $B['orgId']] as $how => $org) {
            clear_login_lock();
            $other = $browser('B on A');
            if ($other->login($B['learner']['username'], $B['learner']['password'], $org, $baseA)) {
                $leakSub1[] = $how . ' (page "' . $titleOf($other->get($baseA . '/appLms/index.php?r=lms/mycourses/show')) . '")';
            }
        }
        result('SUB1', "Sign in on another client's address", $leakSub1 ? 'LEAK' : 'BLOCKED',
            $leakSub1 ? "Client B's learner signed in on client A's address $hostA " . implode('; ', $leakSub1) . '. The login does not check that the user belongs to the address it is used on.' : "Client A's learner signed in on $hostA; client B's learner was refused there, with and without its organisation.", 'medium');

        // SUB2: the session cookie of client A's learner sent to client B's address (a person can copy their own cookie)
        $carry = $browser('A cookie on B');
        foreach (['TGSESSID'] as $c) {
            if ($own->cookie($c) !== null) {
                $carry->setCookie($c, $own->cookie($c));
            }
        }
        $there = $carry->get($baseB . '/appLms/index.php?r=lms/mycourses/show');
        $inside = strpos($there['url'], 'login_redirect') === false && strpos($there['body'], 'id="login_userid"') === false
            && strpos($there['body'], $A['learner']['username']) !== false;
        $seesB = false;
        if ($inside) {
            $cat = $carry->get($baseB . '/appLms/index.php?r=lms/catalog/show');
            $catAjax = $carry->get($baseB . '/appLms/index.php?r=catalog/allCourseForma&id_catalogue=0&id_category=0&type_course=&filter_text=');
            $seesB = strpos($cat['body'] . $catAjax['body'], 'zz Tenant B secret course') !== false;
        }
        result('SUB2', "Use one client's session on another client's address", $inside ? 'LEAK' : 'BLOCKED',
            $inside ? "Client A's learner, with its own session, is inside client B's address $hostB (page \"" . $titleOf($there) . '")'
                . ($seesB ? " and sees client B's course in the catalogue." : "; client B's course was not shown in the catalogue there.")
                : "Client A's session was not accepted on client B's address $hostB (page \"" . $titleOf($there) . '").');
    }
} finally {
    $restoreSub();
}
