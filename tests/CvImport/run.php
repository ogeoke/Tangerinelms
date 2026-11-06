<?php
// Usage: php tests/CvImport/run.php path/to/cv.docx   (prints what the engine extracts + maps)
if (getenv('CV_VENDOR')) { require_once getenv('CV_VENDOR'); } // optional: autoload file that provides smalot/pdfparser
require_once __DIR__ . '/../../lib/CvImport/CvImportException.php';
require_once __DIR__ . '/../../lib/CvImport/TextExtractor.php';
require_once __DIR__ . '/../../lib/CvImport/SkillDictionary.php';
require_once __DIR__ . '/../../lib/CvImport/RulesExtractor.php';
require_once __DIR__ . '/../../lib/CvImport/Mapper.php';

use Tangerine365\lib\CvImport\{TextExtractor, RulesExtractor, Mapper};

$path = $argv[1] ?? '';
$text = TextExtractor::fromFile($path, pathinfo($path, PATHINFO_EXTENSION));
if (in_array('--text', $argv, true)) { echo $text, "\n"; exit; }

$o = function (array $pairs) { $r = []; foreach ($pairs as $c => $d) { $r[] = ['code' => $c, 'description' => $d]; } return $r; };
// the default options seeded by Migrations/Version20240228000001.php
$options = [
  'dept' => $o(['BANK_OPS'=>'Banking','CRM'=>'Customer Relationship Management','ACCT'=>'Accounting Department','FIN'=>'Finance','HR'=>'Human Resources','IT'=>'Information Technology','TREASURY'=>'Treasury','COMMS'=>'Communications Department','INTERNAL_AUDIT'=>'Internal audit','RISK_COMPLIANCE'=>'Risk and compliance']),
  'edulevel' => $o(['BSC'=>"Bachelor's Degree",'MSC'=>"Master's Degree",'PHD'=>'Doctorate Degree','OND'=>'Ordinary National Diploma','HND'=>'Higher National Diploma']),
  'discipline' => $o(['FIN'=>'Finance','ECO'=>'Economics','MKT'=>'Marketing']),
  'profcert' => $o(['CFA'=>'Chartered Financial Analyst','CPA'=>'Certified Public Accountant','FRM'=>'Financial Risk Manager']),
  'orggrade' => $o(['JR'=>'Junior','INT'=>'Intermediate','SR'=>'Senior','EX'=>'Executive']),
];
$raw = (new RulesExtractor())->extract($text);
$mapped = (new Mapper())->map($raw, $options);
echo json_encode(['raw_role'=>$raw['current_role'],'degrees'=>$raw['degrees'],'mapped'=>$mapped], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE), "\n";
