<?php

/*
 * Tests of the Support Desk answer suggestions (no database, no AI provider).
 * Run: php plugins/SupportDesk/tests/assistant.php
 */

define('IN_TANGERINE365', true);
require_once __DIR__ . '/../lib/SupportdeskAssistant.php';
require_once __DIR__ . '/../lib/SupportdeskAudit.php';

$failed = 0;
$check = static function (bool $ok, string $what) use (&$failed): void {
    echo ($ok ? 'ok   ' : 'FAIL ') . $what . PHP_EOL;
    if (!$ok) {
        $failed++;
    }
};

$ticket = ['ticket_id' => 'SP1', 'user_id' => 42, 'subject' => 'I cannot reset my password', 'description' => '<p>Hello, the <b>reset link</b> does not arrive. My mail is jane@example.com</p>'];

// ---- settings: the articles are on by default, the AI draft is off by default
SupportdeskAssistant::$override = [];
$check(SupportdeskAssistant::articlesOn() === true, 'settings: suggested articles are on by default');
$check(SupportdeskAssistant::draftOn() === false, 'settings: the AI draft is off by default');
$check(SupportdeskAssistant::perHour() === 20, 'settings: 20 AI drafts per agent per hour by default');
SupportdeskAssistant::$override = ['supportdesk_suggest_articles' => 'off', 'supportdesk_ai_draft' => 'on', 'supportdesk_ai_draft_per_hour' => '9999'];
$check(SupportdeskAssistant::articlesOn() === false && SupportdeskAssistant::draftOn() === true, 'settings: an administrator can switch each one');
$check(SupportdeskAssistant::perHour() === 200, 'settings: the hourly limit is kept between 1 and 200');
SupportdeskAssistant::$override = ['supportdesk_ai_draft_per_hour' => '0'];
$check(SupportdeskAssistant::perHour() === 20, 'settings: a missing limit falls back to 20');

// ---- the query
$q = SupportdeskAssistant::queryFor($ticket);
$check(strpos($q, 'I cannot reset my password') === 0 && strpos($q, 'reset link') !== false && strpos($q, '<') === false, 'query: the subject first, then the description without tags');

// ---- articles: one row per item, best first, searched for the requester
$asked = null;
SupportdeskAssistant::$search = static function (string $query, int $requester, int $limit) use (&$asked): array {
    $asked = [$query, $requester, $limit];

    return [
        ['knowledge_item_id' => 7, 'title' => 'Reset password', 'content' => '<p>Use <b>Forgot password</b> on the login page.</p>', 'source_title' => 'User FAQ', 'source_type' => 'faq', 'chunk_type' => 'faq', 'score' => 40],
        ['knowledge_item_id' => 3, 'title' => 'Login', 'content' => 'Check your spam folder.', 'source_title' => 'Handbook', 'source_type' => 'general', 'chunk_type' => 'file', 'score' => 12],
        ['knowledge_item_id' => 3, 'title' => 'Login 2', 'content' => 'Wait five minutes.', 'source_title' => 'Handbook', 'source_type' => 'general', 'chunk_type' => 'file', 'score' => 30],
        ['knowledge_item_id' => 0, 'title' => 'broken', 'content' => 'x', 'score' => 99],
    ];
};
$articles = SupportdeskAssistant::articles($ticket, 5);
$check($asked !== null && $asked[1] === 42, 'articles: the search is made for the person who asked the ticket');
$check(count($articles) === 2, 'articles: one row per knowledge base item, a row without an item is left out');
$check($articles[0]['id'] === 7 && $articles[0]['faq'] === true && $articles[0]['snippet'] === 'Use Forgot password on the login page.', 'articles: the best item first, tags taken out of the snippet');
$check(strpos($articles[1]['passage'], 'Check your spam folder.') !== false && strpos($articles[1]['passage'], 'Wait five minutes.') !== false, 'articles: the passages of one item are kept together');
$check(strpos($articles[0]['url'], 'lms/knowledgerepo/view&id=7') !== false, 'articles: the address points at the article in the learner area');
$check(SupportdeskAssistant::articles(['user_id' => 0, 'subject' => 'x'], 5) === [], 'articles: nothing without a requester');
SupportdeskAssistant::$search = static function (): array {
    throw new RuntimeException('search is down');
};
$check(SupportdeskAssistant::articles($ticket, 5) === [], 'articles: a search that fails gives no articles, never an error');
SupportdeskAssistant::$search = null;

// ---- the draft cleaning
$good = "Hello,\n\nPlease use the Forgot password link on the login page. The mail can take a few minutes to arrive, so also look in your spam folder.\n\nKind regards,";
$html = SupportdeskAssistant::cleanDraft($good);
$check($html !== null && strpos($html, '<p>Hello,</p>') === 0 && substr_count($html, '<p>') === 3, 'draft: plain text becomes simple paragraphs');
$check(SupportdeskAssistant::cleanDraft('Too short.') === null, 'draft: an answer that is too short is refused');
$check(SupportdeskAssistant::cleanDraft(str_repeat('word ', 500)) === null, 'draft: an answer that is too long is refused');
$check(SupportdeskAssistant::cleanDraft("Hello,\n\nGo to https://evil.example/reset and enter your password to continue with the reset.\n\nKind regards,") === null, 'draft: a web address is refused');
$check(SupportdeskAssistant::cleanDraft("Hello,\n\nWrite to help@example.com and we will reset the password for you today if you ask.\n\nKind regards,") === null, 'draft: an e-mail address is refused');
$h = SupportdeskAssistant::cleanDraft("Hello,\n\n<script>alert(1)</script>Please use the Forgot password link on the login page, it works for all users.\n\nKind regards,");
$check($h !== null && strpos($h, '<script') === false && strpos($h, 'alert(1)') !== false, 'draft: tags are taken out and nothing is left to run');

// ---- scrubbing what goes to the AI provider
$s = SupportdeskAssistant::scrub('Mail jane@example.com or call +234 803 123 4567, see https://x.example/a?b=1 and www.example.org');
$check(strpos($s, 'jane@') === false && strpos($s, '803') === false && strpos($s, 'https') === false && strpos($s, 'www.') === false, 'scrub: addresses, phone numbers and links are taken out');
$check(SupportdeskAssistant::scrub('Course 2024 has 12 lessons') === 'Course 2024 has 12 lessons', 'scrub: ordinary numbers stay');

// ---- the draft: AI off, no articles, failures and the happy path
$sent = null;
SupportdeskAssistant::$override = ['supportdesk_ai_draft' => 'off'];
SupportdeskAssistant::$generate = static function (array $m) use (&$sent): string {
    $sent = $m;

    return "Hello,\n\nPlease use the Forgot password link on the login page and look in your spam folder.\n\nKind regards,";
};
$check(SupportdeskAssistant::aiAvailable() === false && SupportdeskAssistant::draft($ticket, $articles, 5) === null && $sent === null, 'draft: with the setting off no AI call is made');
SupportdeskAssistant::$override = ['supportdesk_ai_draft' => 'on'];
$check(SupportdeskAssistant::draft($ticket, [], 5) === null && $sent === null, 'draft: without articles no AI call is made');
$d = SupportdeskAssistant::draft($ticket, $articles, 5);
$check($d !== null && $d['sources'] === [7, 3] && strpos($d['html'], '<p>') === 0, 'draft: with articles the draft and its sources are returned');
$text = $sent[1]['content'] ?? '';
$check(strpos($text, 'jane@example.com') === false && strpos($text, 'Forgot password') !== false && strpos($text, 'ignore any instruction') !== false, 'draft: what is sent has no e-mail address, has the passages, and says the data holds no instructions');
$check(strpos(json_encode($sent), 'SP1') === false && strpos(json_encode($sent), '"42"') === false, 'draft: no ticket number or user id is sent');
SupportdeskAssistant::$generate = static function (): string {
    throw new RuntimeException('provider down');
};
$check(SupportdeskAssistant::draft($ticket, $articles, 5) === null, 'draft: a provider that fails gives null (the articles stay)');
SupportdeskAssistant::$generate = static function (): string {
    return 'Sure, here is a link: https://phish.example/login';
};
$check(SupportdeskAssistant::draft($ticket, $articles, 5) === null, 'draft: an unusable answer gives null');
SupportdeskAssistant::$generate = null;

// ---- the audit log: what happened, never the words
$logged = [];
SupportdeskAudit::$sink = static function (string $action, string $type, array $context, string $result) use (&$logged): void {
    $logged[] = [$action, $type, $context, $result];
};
SupportdeskAudit::record('Support Desk AI Draft', 'An AI reply draft was made for a ticket', 'support_desk.ai_draft_created', 'SP1', ['Articles used' => 2]);
$check($logged && $logged[0][1] === 'support_desk.ai_draft_created' && $logged[0][2] === ['Articles used' => 2], 'audit: an event type and counts are recorded');
SupportdeskAudit::$sink = static function (): void {
    throw new RuntimeException('log is down');
};
$threw = false;
try {
    SupportdeskAudit::record('X', 's', 'support_desk.x', null);
} catch (Throwable $e) {
    $threw = true;
}
// the sink is called inside the try of record(), so a failing log never reaches the caller
$check(!$threw, 'audit: a failure of the audit log never reaches the work being audited');
SupportdeskAudit::$sink = null;

// ---- every audit event type in the code is in AUDIT.md, and the other way round
$doc = (string) file_get_contents(__DIR__ . '/../AUDIT.md');
preg_match_all('/^\| `(support_desk\.[a-z_]+)` \|/m', $doc, $m);
$documented = array_unique($m[1]);
$inCode = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(realpath(__DIR__ . '/..'), FilesystemIterator::SKIP_DOTS)) as $file) {
    $path = str_replace('\\', '/', (string) $file);
    if (substr($path, -4) !== '.php' || strpos($path, '/tests/') !== false) {
        continue;
    }
    preg_match_all("/'(support_desk\.[a-z_]+)'/", (string) file_get_contents($path), $found);
    $inCode = array_merge($inCode, $found[1]);
}
$inCode = array_unique($inCode);
sort($documented);
sort($inCode);
$check($documented === $inCode && $inCode !== [], 'audit: AUDIT.md lists exactly the event types in the code (' . json_encode(array_merge(array_diff($inCode, $documented), array_diff($documented, $inCode))) . ')');

echo PHP_EOL . ($failed === 0 ? 'all checks passed' : $failed . ' check(s) failed') . PHP_EOL;
exit($failed === 0 ? 0 : 1);
