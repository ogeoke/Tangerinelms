<?php
// Usage: php tests/CvImport/layouts.php   — checks the rules engine on synthetic CV layouts (no real data).
require_once __DIR__ . '/../../lib/CvImport/SkillDictionary.php';
require_once __DIR__ . '/../../lib/CvImport/RulesExtractor.php';
require_once __DIR__ . '/../../lib/CvImport/Mapper.php';

use Tangerine365\lib\CvImport\{RulesExtractor, Mapper};

$now = new DateTimeImmutable('2026-10-07');
$o = function (array $p) { $r = []; foreach ($p as $c => $d) { $r[] = ['code' => $c, 'description' => $d]; } return $r; };
$options = [
  'dept' => $o(['HR' => 'Human Resources', 'IT' => 'Information Technology', 'FIN' => 'Finance', 'BANK_OPS' => 'Banking']),
  'edulevel' => $o(['BSC' => "Bachelor's Degree", 'MSC' => "Master's Degree", 'PHD' => 'Doctorate Degree', 'HND' => 'Higher National Diploma']),
  'discipline' => $o(['ECO' => 'Economics', 'FIN' => 'Finance']),
  'profcert' => $o(['CFA' => 'Chartered Financial Analyst', 'CPA' => 'Certified Public Accountant']),
  'orggrade' => $o(['JR' => 'Junior', 'INT' => 'Intermediate', 'SR' => 'Senior', 'EX' => 'Executive']),
];

$cases = [
 'title first, dates on same line, "Present"' => [
"WORK EXPERIENCE
Senior Finance Analyst, Acme Bank Plc | Jan 2020 - Present
Prepared monthly reports.
Finance Officer, Old Co Ltd | 2015 - 2019
EDUCATION
M.Sc. Economics, University of Lagos, 2014
Certified Public Accountant (CPA), 2018
SKILLS
Excel, Financial modelling, Power BI
INTERESTS
Reading, Chess",
  ['department' => 'FIN', 'education_level' => 'MSC', 'discipline' => 'ECO', 'organization_grade' => 'SR', 'years_in_org' => '5 - 10 Years', 'professional_cert' => ['CPA'], 'hobby' => 'Reading, Chess']],
 'dates first line, employer then title, month/year slash' => [
"EXPERIENCE
03/2023 - Current
Beta Systems Limited
Junior Software Developer
Built features.
06/2021 - 02/2023
Gamma Ltd
Intern
EDUCATION
Bachelor of Science in Finance (Hons), 2020",
  ['department' => 'IT', 'education_level' => 'BSC', 'discipline' => 'FIN', 'organization_grade' => 'JR', 'years_in_org' => '3 - 5 Years']],
 'older role only (no current job)' => [
"Professional Experience
Operations Manager - Delta Foods Plc
June 2016 – March 2019
HND Accounting 2012",
  ['organization_grade' => 'SR', 'years_in_org' => '', 'education_level' => 'HND']],
 'European-style template: Title Case headings, employer after duties, page footers, bracketed skills' => [
"Work experience
Dates Occupation or position held
2023 - 2024 Operations Analyst
Supported the team with reporting and daily operations.
Sample Holdings Corporation, Head office: 1 Example Street, Lagos
Page 1/3 - Curriculum vitae of
Jane Doe
2019 - 2022 Sales Associate
Handled clients.
Other Trading Services, Lagos
Technical Skills
Microsoft Office Packages
Meeting platforms (zoom, teams)
Project tools (Notion.)
07/2018
BSc Economics
Some University, Lagos
Reference Available on request",
  ['organization_grade' => 'INT', 'education_level' => 'BSC', 'discipline' => 'ECO', 'years_in_org' => '']],
 'banking CV: employer and date on one line, category skills that wrap across lines' => [
"PROFESSIONAL EXPERIENCE
Relationship Manager - Retail & SME Banking
Example Commercial Bank, Lagos | January 2024 - Present
- Manage customer relationships.
Banking Operations Officer
Sample Microfinance Bank, Lagos | July 2021 - December 2023
EDUCATION
Bachelor of Science in Banking and Finance
University of Lagos | 2017
TECHNICAL SKILLS
Microsoft Excel: PivotTables, SUMIFS, budget tracking and
financial analysis.
Business tools: Word and Outlook; core banking systems, accounting software and
CRM applications.",
  ['department' => 'BANK_OPS', 'organization_grade' => 'SR', 'education_level' => 'BSC', 'discipline' => 'FIN', 'years_in_org' => '1 - 3 Years']],
];

// Layout reported by the developer who tested the upload: US degree style ("B.S."), skills split into
// labelled groups ("Languages:" on its own line), certifications that are not in the LMS list, and a
// job title that must not end up as the department.
$cases['developer feedback: B.S. degree, labelled skill groups, other certifications, engineer title'] = [
"SENIOR SOFTWARE ENGINEER
TECHNICAL SKILLS
Languages:
Python, TypeScript, SQL
Frameworks & Tools:
React, Node.js
SOFT SKILLS
Leadership, Mentoring
EDUCATION
B.S. in Computer Science
Example University
2014 – 2018 | GPA: 3.85/4.0
CERTIFICATIONS
AWS Certified Solutions Architect
Issued 2023
Certified Public Accountant (CPA)
WORK EXPERIENCE
Senior Full Stack Engineer | Example Cloud Tech (2021 – Present)
• Built services using Go and Kafka, and used MS Office for reports.
KEY PROJECTS
Tool [Rust, Docker]",
  ['education_level' => 'BSC', 'department' => 'IT', 'discipline' => 'ITD', 'organization_grade' => 'SR',
   'professional_cert' => ['CPA'], 'other_certifications' => 'AWS Certified Solutions Architect',
   '_skills' => ['Python', 'TypeScript', 'SQL', 'React', 'Node.js', 'Leadership', 'Mentoring', 'Kafka', 'Docker'],
   '_not_skills' => ['Languages', 'Frameworks & Tools', 'Issued 2023']]];

// short degree forms must not be read from ordinary text ("MS Office", "BA" inside a sentence)
$cases['MS Office and BA are not degrees'] = [
"WORK EXPERIENCE
Office Administrator | Example Ltd (2020 – Present)
Used MS Office daily and worked with the BA team.",
  ['education_level' => '']];

$options['discipline'] = $o(['ECO' => 'Economics', 'FIN' => 'Finance', 'ITD' => 'Information Technology']);

$fail = 0;
foreach ($cases as $name => [$text, $expect]) {
    $mapped = (new Mapper($now))->map((new RulesExtractor($now))->extract($text), $options);
    foreach ($expect as $field => $want) {
        if ($field === '_skills') {
            foreach ($want as $skill) {
                if (!in_array($skill, $mapped['skills'], true)) { $fail++; echo "FAIL [$name] skill missing: $skill\n"; }
            }
            continue;
        }
        if ($field === '_not_skills') {
            foreach ($want as $skill) {
                if (in_array($skill, $mapped['skills'], true)) { $fail++; echo "FAIL [$name] should not be a skill: $skill\n"; }
            }
            continue;
        }
        $got = $mapped['fields'][$field];
        if ($got !== $want) { $fail++; echo "FAIL [$name] $field: expected ", json_encode($want), ' got ', json_encode($got), "\n"; }
    }
    if (isset($mapped['unmatched']['department'])) { $fail++; echo "FAIL [$name] the job title must never be reported as an unmatched department\n"; }
}
echo $fail ? "$fail failure(s)\n" : "all layout checks passed\n";
exit($fail ? 1 : 0);
