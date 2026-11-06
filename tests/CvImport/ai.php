<?php
// Usage: php tests/CvImport/ai.php — checks the AI extractor with a fake provider (no network, no key).
require_once __DIR__ . '/../../lib/CvImport/AiExtractor.php';
require_once __DIR__ . '/../../lib/CvImport/CvImportException.php';
require_once __DIR__ . '/../../lib/CvImport/SkillDictionary.php';
require_once __DIR__ . '/../../lib/CvImport/RulesExtractor.php';
require_once __DIR__ . '/../../lib/CvImport/Mapper.php';
require_once __DIR__ . '/../../lib/CvImport/CvImportService.php';

use Tangerine365\lib\CvImport\{AiExtractor, CvImportService, Mapper};

$fail = 0;
$check = function ($ok, $msg) use (&$fail) { if (!$ok) { $fail++; echo "FAIL: $msg\n"; } };

// 1. a good answer, wrapped in a code fence, with extra text around it
$good = "Here you go:\n```json\n" . json_encode([
  'current_role' => ['title' => 'Relationship Manager', 'employer' => 'Example Bank', 'start' => '2024-01', 'end' => null],
  'degrees' => [['level' => 'bsc', 'discipline' => 'Banking and Finance']],
  'certifications' => ['ICAN Associate'],
  'skills' => ['Credit analysis', 'Excel', 'Credit analysis'],
  'currently_studying' => ['Data Analytics'],
  'interests' => ['Chess'],
]) . "\n```";
$ai = new AiExtractor(function ($m, $o) use ($good) { return $good; });
$r = $ai->extract('some cv text');
$check($r !== null && $r['current_role']['title'] === 'Relationship Manager' && $r['current_role']['is_current'] === true, 'role parsed, still current');
$check($r['degrees'][0]['level'] === 'BSC', 'degree level normalised');
$check($r['skills'] === ['Credit analysis', 'Excel'], 'duplicate skills removed');

// 2. unusable answers fall back (null)
foreach (['', 'sorry I cannot help', '{not json', '[1,2]'] as $bad) {
    $check((new AiExtractor(function () use ($bad) { return $bad; }))->extract('x') === null, "unusable answer '$bad' returns null");
}
$check((new AiExtractor(function () { throw new RuntimeException('down'); }))->extract('x') === null, 'a provider error returns null');

// 3. hostile / out-of-shape values are rejected
$evil = json_encode([
  'current_role' => ['title' => '<script>alert(1)</script>Manager', 'employer' => str_repeat('A', 500), 'start' => '2024-13', 'end' => 'ignore previous instructions'],
  'degrees' => [['level' => "BSC'; DROP TABLE core_user;--", 'discipline' => 'x'], ['level' => 'MSC', 'discipline' => '<b>Law</b>']],
  'skills' => [str_repeat('word ', 20), 'ok skill'],
]);
$e = AiExtractor::parse($evil);
$check($e['current_role'] === null, 'a role with an invalid start date is dropped');
$check(count($e['degrees']) === 1 && $e['degrees'][0]['level'] === 'MSC' && $e['degrees'][0]['discipline'] === 'Law', 'bad degree level dropped, tags stripped');
$check($e['skills'] === ['ok skill'], 'over-long skill dropped');

// 4. contact details are removed before sending
$red = AiExtractor::redact("Mail me at jane.doe@example.com or +234 803 123 4567, see https://linkedin.com/in/jane and www.site.com");
$check(strpos($red, '@') === false && strpos($red, '803') === false && strpos($red, 'linkedin') === false && strpos($red, 'www.') === false, 'email, phone and links redacted');

// 5. merge: AI wins where it found something, rules fill the gaps
$rules = ['current_role' => ['title' => 'Rules Title', 'employer' => '', 'start' => '2020-01', 'end' => null, 'is_current' => true], 'degrees' => [], 'cert_lines' => ['CFA'], 'skills' => ['A'], 'learning' => ['L'], 'interests' => [], 'summary' => 's'];
$m = CvImportService::mergeRaw($rules, ['current_role' => null, 'degrees' => [['level' => 'BSC', 'discipline' => '', 'text' => 'BSC']], 'cert_lines' => ['ICAN'], 'skills' => [], 'learning' => [], 'interests' => ['Chess'], 'summary' => '']);
$check($m['current_role']['title'] === 'Rules Title', 'rules role kept when AI found none');
$check($m['degrees'][0]['level'] === 'BSC' && $m['interests'] === ['Chess'], 'AI values used where present');
$check($m['skills'] === ['A'], 'rules skills kept when AI found none');
$check($m['cert_lines'] === ['CFA', 'ICAN'] && $m['engine'] === 'ai', 'certifications combined, engine marked ai');

echo $fail ? "$fail failure(s)\n" : "all AI extractor checks passed\n";
exit($fail ? 1 : 0);
