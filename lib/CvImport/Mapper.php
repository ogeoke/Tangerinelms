<?php

namespace Tangerine365\lib\CvImport;

/*
 * Tangerine365 - The E-Learning Suite
 * https://www.tangerine365.com
 */

/**
 * Maps the raw CV extraction onto the admin-defined system variables (core_system_variables)
 * used by the profile form. A value that has no matching option is left blank and reported in
 * "unmatched" so the user can see what was found but could not be used.
 *
 * Options are passed in as ['dept' => [['code' => 'HR', 'description' => 'Human Resources'], ...],
 * 'edulevel' => ..., 'discipline' => ..., 'profcert' => ..., 'orggrade' => ...].
 */
final class Mapper
{
    public const YEAR_BUCKETS = ['0 - 1 Year', '1 - 3 Years', '3 - 5 Years', '5 - 10 Years', '10 - 15 Years', '15 - 20 Years', '20 - Above'];

    private const DEPT_SYNONYMS = [
        ['/\b(hr|human resources?|people|talent|recruitment)\b/i', 'Human Resources'],
        ['/\b(it|information technology|software|developer|devops|technology|engineer(?:ing)?|programmer|full[- ]?stack|front[- ]?end|back[- ]?end|cloud|cyber\w*|computer\w*|informatics|data (?:engineer|scientist))\b/i', 'Information Technology'],
        ['/\b(finance|financial|accounts?|accounting|accountant)\b/i', 'Finance'],
        ['/\btreasury\b/i', 'Treasury'],
        ['/\baudit/i', 'Internal audit'],
        ['/\b(risk|compliance)\b/i', 'Risk and compliance'],
        ['/\b(marketing|sales)\b/i', 'Marketing'],
        ['/\b(customer|crm|client)\b/i', 'Customer Relationship Management'],
        ['/\bcommunications?\b/i', 'Communications Department'],
    ];

    private const GRADE_RULES = [
        ['Executive', '/\b(chief|coo|ceo|cto|cfo|cio|president|managing director|executive director|director|vp|vice president|general manager)\b/i'],
        ['Junior', '/\b(junior|jr|trainee|intern)\b/i'],
        ['Senior', '/\b(senior|sr|lead|principal|manager|head|supervisor)\b/i'],
        ['Intermediate', '/\b(officer|analyst|engineer|developer|associate|specialist|consultant|coordinator|accountant|administrator|designer)\b/i'],
        ['Junior', '/\b(assistant|clerk|graduate)\b/i'],
    ];

    private const GRADE_CODES = ['Executive' => 'EX', 'Senior' => 'SR', 'Intermediate' => 'INT', 'Junior' => 'JR'];

    private const CERT_HINT = '/\b(certified|chartered|certificate|certification|diploma|member|membership|fellow|associate)\b/i';

    /** @var \DateTimeImmutable */
    private $now;

    public function __construct(?\DateTimeImmutable $now = null)
    {
        $this->now = $now ?: new \DateTimeImmutable('now');
    }

    public function map(array $raw, array $options): array
    {
        $fields = [
            'department' => '',
            'education_level' => '',
            'discipline' => '',
            'professional_cert' => [],
            'other_certifications' => '',
            'learning_interest' => '',
            'hobby' => '',
            'organization_grade' => '',
            'years_in_org' => '',
        ];
        $unmatched = [];

        $role = $raw['current_role'] ?? null;
        $title = $role['title'] ?? '';

        // department = the area of work, never the job title itself. It is inferred from words in the
        // title ("Software Engineer" -> IT), then from the degree ("Computer Science" -> IT). The duties
        // text is not used: it mentions many departments. Left blank when no option fits.
        $degree = $this->highestDegree($raw['degrees'] ?? []);
        $dept = $title !== '' ? $this->matchDepartment($title, $options['dept'] ?? []) : null;
        if ($dept === null && $degree !== null && $degree['discipline'] !== '') {
            $dept = $this->matchDepartment($degree['discipline'], $options['dept'] ?? []);
        }
        if ($dept !== null) {
            $fields['department'] = $dept;
        }

        // organization grade from the seniority words in the title
        if ($title !== '') {
            $grade = $this->matchGrade($title, $options['orggrade'] ?? []);
            if ($grade !== null) {
                $fields['organization_grade'] = $grade;
            }
        }

        // years at the current organisation (only when that role is still running)
        if (!empty($role['start']) && !empty($role['is_current'])) {
            $fields['years_in_org'] = $this->yearsBucket($role['start']);
        }

        // highest degree
        if ($degree !== null) {
            $code = $this->optionCodeByCodeOrText($options['edulevel'] ?? [], $degree['level'], $degree['text']);
            if ($code !== null) {
                $fields['education_level'] = $code;
            }
            if ($degree['discipline'] !== '') {
                $disc = $this->matchOption($degree['discipline'], $options['discipline'] ?? [])
                    ?? $this->matchBySynonym($degree['discipline'], $options['discipline'] ?? []);
                if ($disc !== null) {
                    $fields['discipline'] = $disc;
                } else {
                    $unmatched['discipline'] = $degree['discipline'];
                }
            }
        }

        // professional certifications
        $certLines = $raw['cert_lines'] ?? [];
        $fields['professional_cert'] = $this->matchCerts($certLines, $options['profcert'] ?? []);
        // certifications that are not in the admin's list are kept as free text ("other certifications")
        // instead of being dropped; degree lines are not certifications
        $degreeTexts = array_column($raw['degrees'] ?? [], 'text');
        $leftover = [];
        foreach ($certLines as $line) {
            $line = trim(preg_split('/\t+/', $line)[0]);
            if ($line !== '' && preg_match(self::CERT_HINT, $line) && strlen($line) <= 90
                && !in_array($line, $degreeTexts, true) && !$this->lineMatchesCert($line, $options['profcert'] ?? [])) {
                $leftover[] = $line;
            }
        }
        foreach ($raw['ai_certs'] ?? [] as $name) {
            if (!$this->lineMatchesCert($name, $options['profcert'] ?? [])) {
                $leftover[] = $name;
            }
        }
        $unique = [];
        foreach ($leftover as $name) {
            $unique[strtolower($name)] = $name;
        }
        $fields['other_certifications'] = implode('; ', array_slice(array_values($unique), 0, 8));

        $fields['learning_interest'] = implode(', ', $raw['learning'] ?? []);
        $fields['hobby'] = implode(', ', $raw['interests'] ?? []);

        return [
            'fields' => $fields,
            'unmatched' => $unmatched,
            'skills' => array_values($raw['skills'] ?? []),
            'current_role' => $role,
            'summary' => $raw['summary'] ?? '',
        ];
    }

    // ---- matching ---------------------------------------------------------------------------

    private function norm(string $s): string
    {
        $s = strtolower($s);
        $s = preg_replace('/[^a-z0-9]+/', ' ', $s) ?? $s;

        return trim($s);
    }

    private function tokens(string $s): array
    {
        $stop = ['department', 'dept', 'and', 'of', 'the', 'in', 'for'];

        return array_values(array_diff(array_filter(explode(' ', $this->norm($s))), $stop));
    }

    /** Returns the option code for the text, or null when nothing matches well enough. */
    public function matchOption(string $text, array $options): ?string
    {
        $n = $this->norm($text);
        if ($n === '' || empty($options)) {
            return null;
        }
        foreach ($options as $o) {
            if ($n === $this->norm($o['description']) || $n === $this->norm($o['code'])) {
                return $o['code'];
            }
        }
        foreach ($options as $o) {
            $d = $this->norm($o['description']);
            if ($d !== '' && (strpos(' ' . $n . ' ', ' ' . $d . ' ') !== false)) {
                return $o['code'];
            }
        }
        $t = $this->tokens($text);
        $best = null;
        $bestScore = 0.0;
        foreach ($options as $o) {
            $d = $this->tokens($o['description']);
            if (empty($t) || empty($d)) {
                continue;
            }
            $score = count(array_intersect($t, $d)) / count(array_unique(array_merge($t, $d)));
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $o['code'];
            }
        }

        return $bestScore >= 0.6 ? $best : null;
    }

    /**
     * Fields of study that mean much the same thing. If the CV says one and the admin's list has
     * another from the same group, that option is used ("Computer Science" -> "Information Technology").
     */
    private const DISCIPLINE_GROUPS = [
        ['computer science', 'computing', 'software engineering', 'information technology', 'information systems', 'informatics', 'computer engineering'],
        ['accounting', 'accountancy', 'finance', 'banking and finance', 'banking', 'financial management'],
        ['business administration', 'management', 'business management', 'public administration'],
        ['mass communication', 'communication', 'media studies', 'journalism', 'public relations'],
        ['electrical engineering', 'electronic engineering', 'electrical and electronic engineering'],
        ['economics', 'statistics', 'mathematics'],
        ['law', 'legal studies', 'jurisprudence'],
    ];

    private function matchBySynonym(string $text, array $options): ?string
    {
        $n = $this->norm($text);
        foreach (self::DISCIPLINE_GROUPS as $group) {
            if (!in_array($n, $group, true)) {
                continue;
            }
            foreach ($group as $alternative) {
                $code = $this->matchOption($alternative, $options);
                if ($code !== null) {
                    return $code;
                }
            }
        }

        return null;
    }

    /** The existing option that already covers this field of study (exact, close or equivalent), or null. */
    public function findExistingDiscipline(string $text, array $options): ?string
    {
        return $this->matchOption($text, $options) ?? $this->matchBySynonym($text, $options);
    }

    /**
     * The existing options closest to a field of study from the CV, best first, so the learner can pick
     * one instead of adding a new entry. An option is suggested when it is in the same group of
     * equivalent fields, shares a meaningful word ("Computer Science" / "Computer Engineering"), or is
     * spelled very similarly ("Accountancy" / "Accounting").
     *
     * @return array [['code' => string, 'description' => string]]
     */
    public function suggestDisciplines(string $text, array $options, int $limit = 3): array
    {
        $n = $this->norm($text);
        if ($n === '') {
            return [];
        }
        $tokens = $this->tokens($text);
        $groupTerms = [];
        foreach (self::DISCIPLINE_GROUPS as $group) {
            if (in_array($n, $group, true)) {
                $groupTerms = array_merge($groupTerms, $group);
            }
        }

        $scored = [];
        foreach ($options as $o) {
            $d = $this->norm($o['description']);
            if ($d === '') {
                continue;
            }
            $score = 0.0;
            if (in_array($d, $groupTerms, true)) {
                $score += 3;
            }
            $shared = count(array_intersect($tokens, $this->tokens($o['description'])));
            $score += 1.5 * $shared;
            similar_text($n, $d, $percent);
            if ($percent >= 60) {
                $score += $percent / 50;
            }
            if ($score >= 1.5) {
                $scored[] = ['score' => $score, 'code' => $o['code'], 'description' => $o['description']];
            }
        }
        usort($scored, function ($a, $b) {
            return $b['score'] <=> $a['score'];
        });

        return array_map(function ($s) {
            return ['code' => $s['code'], 'description' => $s['description']];
        }, array_slice($scored, 0, $limit));
    }

    private const DISCIPLINE_REJECT =['n/a', 'n a', 'na', 'none', 'general', 'other', 'others', 'degree', 'studies', 'various', 'nil', 'unknown'];

    /**
     * Cleans a field of study taken from a CV so it is safe to add to the admin's list: no markup,
     * no years or brackets, at most 6 words and 60 characters, Title Case. Null when it does not look
     * like a field of study (empty, a sentence, a number, "N/A"...).
     */
    public static function normalizeDiscipline(string $raw): ?string
    {
        $t = trim(strip_tags($raw));
        $t = preg_replace('/\([^)]*\)/u', ' ', $t) ?? $t;
        $t = preg_replace('/\b(?:degree|honou?rs|hons|programme|program)\b\.?/iu', ' ', $t) ?? $t;
        $t = preg_replace('/[^\p{L}\p{N}\s&\'\-]/u', ' ', $t) ?? $t;
        $t = trim(preg_replace('/\s+/u', ' ', $t) ?? '');
        if ($t === '' || preg_match('/\d/', $t) || mb_strlen($t) < 2 || mb_strlen($t) > 60) {
            return null;
        }
        $words = explode(' ', $t);
        if (count($words) > 6 || in_array(mb_strtolower($t), self::DISCIPLINE_REJECT, true)) {
            return null;
        }
        $small = ['and', 'of', 'in', 'for', 'the', 'to', '&'];
        foreach ($words as $i => $w) {
            $lower = mb_strtolower($w);
            if (mb_strlen($w) <= 4 && $w === mb_strtoupper($w) && preg_match('/\p{L}/u', $w)) {
                continue; // acronym such as IT or HR
            }
            $words[$i] = ($i > 0 && in_array($lower, $small, true)) ? $lower : mb_convert_case($lower, MB_CASE_TITLE, 'UTF-8');
        }

        return implode(' ', $words);
    }

    /**
     * A short code for a new option: upper case letters, digits and underscores, at most 40 characters,
     * made unique against the codes already used in the list.
     *
     * @param string[] $takenCodes
     */
    public static function codeFor(string $description, array $takenCodes): string
    {
        $code = strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/', '_', $description) ?? '', '_'));
        $code = $code === '' ? 'DISC' : substr($code, 0, 40);
        $taken = array_map('strtoupper', $takenCodes);
        $candidate = $code;
        for ($n = 2; in_array($candidate, $taken, true); $n++) {
            $candidate = substr($code, 0, 36) . '_' . $n;
        }

        return $candidate;
    }

    private function matchDepartment(string $title, array $options): ?string
    {
        foreach (self::DEPT_SYNONYMS as [$re, $target]) {
            if (preg_match($re, $title)) {
                $code = $this->matchOption($target, $options);
                if ($code !== null) {
                    return $code;
                }
            }
        }

        return $this->matchOption($title, $options);
    }

    private function matchGrade(string $title, array $options): ?string
    {
        foreach (self::GRADE_RULES as [$tier, $re]) {
            if (preg_match($re, $title)) {
                foreach ($options as $o) {
                    if (strcasecmp($o['code'], self::GRADE_CODES[$tier]) === 0) {
                        return $o['code'];
                    }
                }

                return $this->matchOption($tier, $options);
            }
        }

        return null;
    }

    private function highestDegree(array $degrees): ?array
    {
        $rank = ['PHD' => 5, 'MSC' => 4, 'BSC' => 3, 'HND' => 2, 'OND' => 1];
        $best = null;
        foreach ($degrees as $d) {
            if ($best === null || $rank[$d['level']] > $rank[$best['level']]) {
                $best = $d;
            }
        }

        return $best;
    }

    private function optionCodeByCodeOrText(array $options, string $level, string $text): ?string
    {
        foreach ($options as $o) {
            if (strcasecmp($o['code'], $level) === 0) {
                return $o['code'];
            }
        }
        $words = ['PHD' => 'Doctorate', 'MSC' => 'Master', 'BSC' => 'Bachelor', 'HND' => 'Higher National Diploma', 'OND' => 'Ordinary National Diploma'];
        foreach ($options as $o) {
            if (stripos($o['description'], $words[$level]) !== false) {
                return $o['code'];
            }
        }

        return null;
    }

    private function matchCerts(array $lines, array $options): array
    {
        $found = [];
        $blob = implode("\n", $lines);
        foreach ($options as $o) {
            $code = $o['code'];
            $hasAcronym = strlen($code) >= 2 && $code === strtoupper($code) && preg_match('/(?<![A-Za-z])' . preg_quote($code, '/') . '(?![A-Za-z])/', $blob);
            $hasName = $o['description'] !== '' && stripos($blob, $o['description']) !== false;
            if ($hasAcronym || $hasName) {
                $found[$code] = $code;
            }
        }

        return array_values($found);
    }

    private function lineMatchesCert(string $line, array $options): bool
    {
        return !empty($this->matchCerts([$line], $options));
    }

    public function yearsBucket(string $startYm): string
    {
        $start = \DateTimeImmutable::createFromFormat('!Y-m', $startYm);
        if (!$start) {
            return '';
        }
        $years = $start->diff($this->now)->y + $start->diff($this->now)->m / 12;
        $limits = [1, 3, 5, 10, 15, 20];
        foreach ($limits as $i => $limit) {
            if ($years < $limit) {
                return self::YEAR_BUCKETS[$i];
            }
        }

        return self::YEAR_BUCKETS[6];
    }
}
