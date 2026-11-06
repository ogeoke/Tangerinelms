<?php

namespace Tangerine365\lib\CvImport;

/*
 * Tangerine365 - The E-Learning Suite
 * https://www.tangerine365.com
 */

/**
 * Rule based CV reader. Needs no AI and no network. It produces the "raw" structure that the
 * Mapper turns into profile values (an AI extractor can return the same structure).
 *
 * Raw structure:
 *   current_role : ['title','employer','start' => 'Y-m', 'end' => 'Y-m'|null, 'is_current' => bool] | null
 *   degrees      : [['level' => 'BSC', 'discipline' => 'Public Administration', 'text' => '...']]
 *   cert_lines   : lines from certification / membership / training / education sections
 *   skills       : [string]
 *   learning     : [string]   things the person is currently studying
 *   interests    : [string]
 *   summary      : string
 */
final class RulesExtractor
{
    private const MONTH = 'jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?';
    private const PRESENT = 'present|till\s+date|to\s+date|till\s+now|current(?:ly)?|now|ongoing|date|today';

    private const SECTION_KEYWORDS = [
        'experience' => ['experience', 'employment', 'work history', 'career history'],
        'summary' => ['summary', 'profile', 'objective', 'about me'],
        'education' => ['education', 'qualification', 'academic'],
        'certifications' => ['certification', 'certificate', 'licen', 'membership', 'accreditation'],
        'training' => ['training', 'courses'],
        'skills' => ['skills', 'competenc', 'expertise', 'proficienc', 'strengths', 'technolog', 'tech stack'],
        'interests' => ['interests', 'hobbies'],
        'other' => ['achievement', 'project', 'reference', 'award', 'publication', 'language'],
    ];

    private const TITLE_WORDS = 'manager|officer|head|director|chief|coo|ceo|cto|cfo|cio|engineer|developer|analyst|lead|supervisor|consultant|specialist|administrator|assistant|executive|associate|intern|trainee|president|vp|coordinator|accountant|designer|architect|technician|trainer|owner|partner|programmer|tester|teacher|lecturer|auditor|advisor|adviser|instructor|producer|clerk|secretary|representative';

    private const COMPANY_HINT = '/\b(ltd|limited|plc|inc|llc|bank|company|co\.|group|systems|services|technologies|university|school|ministry|corporation|corp|holdings|partners|solutions|firm)\b/i';

    /**
     * Degree patterns per level. The short US forms (B.S., M.S., B.A., M.A., BS, MS ...) are
     * case-sensitive and must be followed by "in", "of", a comma or the end of the line, so that
     * "MS Office" or "BA" inside other text is not read as a degree.
     */
    private const DEGREES = [
        'PHD' => ['/\b(?:ph\.?\s?d|doctorate|doctor of philosophy|d\.?phil)\b/iu'],
        'MSC' => [
            '/\b(?:m\.?\s?sc|masters?(?:\'s)?|mba|m\.?\s?eng|m\.?\s?tech|m\.?\s?ed|m\.?\s?phil)\b/iu',
            '/\bM\.\s?[SA]\.?(?=\s|,|$)/u',
            '/\b(?:MS|MA)(?=\s+(?:in|of)\b|\s*,|\s*$)/u',
        ],
        'BSC' => [
            '/\b(?:b\.?\s?sc|bachelors?(?:\'s)?|b\.?\s?eng|b\.?\s?tech|b\.?\s?ed|b\.a|llb)\b/iu',
            '/\bB\.\s?[SA]\.?(?=\s|,|$)/u',
            '/\b(?:BS|BA)(?=\s+(?:in|of)\b|\s*,|\s*$)/u',
        ],
        'HND' => ['/\bh\.?n\.?d\b/iu'],
        'OND' => ['/\bo\.?n\.?d\b/iu'],
    ];

    private const SKILL_STOP = [
        'references', 'reference', 'available on request', 'tools & platforms', 'tools', 'platforms', 'key responsibilities & achievements',
        // table headers that European-style CV templates put next to the sections
        'dates', 'title of qualification', 'tittle of qualification', 'occupation or position held', 'main activities and responsibilities',
        'name and address of employer', 'address', 'phone number', 'e-mail', 'email', 'nationality', 'gender',
    ];

    /** Headings written in Title Case ("Work experience"): matched only when the whole line is the heading. */
    private const HEADING_PHRASES = [
        'work experience' => 'experience', 'professional experience' => 'experience', 'experience' => 'experience',
        'employment history' => 'experience', 'work history' => 'experience', 'career history' => 'experience',
        'education' => 'education', 'education and qualifications' => 'education', 'education and qualification' => 'education',
        'academic qualifications' => 'education', 'qualifications' => 'education',
        'technical skills' => 'skills', 'skills' => 'skills', 'key skills' => 'skills', 'core skills' => 'skills',
        'core competencies' => 'skills', 'core competences' => 'skills', 'skills and tools' => 'skills',
        'soft skills' => 'skills', 'hard skills' => 'skills', 'professional skills' => 'skills', 'other skills' => 'skills',
        'additional skills' => 'skills', 'transferable skills' => 'skills', 'it skills' => 'skills', 'computer skills' => 'skills',
        'software skills' => 'skills', 'skills and abilities' => 'skills', 'skills summary' => 'skills', 'strengths' => 'skills',
        'key strengths' => 'skills', 'core strengths' => 'skills', 'areas of expertise' => 'skills', 'technical expertise' => 'skills',
        'technical proficiencies' => 'skills', 'tools' => 'skills', 'technologies' => 'skills', 'tech stack' => 'skills',
        'tools and technologies' => 'skills', 'programming languages' => 'skills', 'languages and frameworks' => 'skills',
        'certifications' => 'certifications', 'certificates' => 'certifications', 'professional membership' => 'certifications',
        'professional certifications' => 'certifications', 'training' => 'training', 'trainings' => 'training',
        'training and development' => 'training', 'courses' => 'training',
        'summary' => 'summary', 'professional summary' => 'summary', 'profile' => 'summary', 'objective' => 'summary',
        'career objective' => 'summary', 'interests' => 'interests', 'hobbies' => 'interests', 'hobbies and interests' => 'interests',
        // "Languages" is deliberately not here: "Languages:" is usually a label inside the skills section
        'references' => 'other', 'reference' => 'other', 'projects' => 'other', 'achievements' => 'other',
    ];

    /** @var \DateTimeImmutable */
    private $now;

    public function __construct(?\DateTimeImmutable $now = null)
    {
        $this->now = $now ?: new \DateTimeImmutable('now');
    }

    public function extract(string $text): array
    {
        $lines = $this->dropPageFooters(array_map('rtrim', explode("\n", $text)));
        $sections = $this->splitSections($lines);

        $experience = $sections['experience'] ?? [];
        $roleLines = !empty($experience) ? $experience : $lines;

        $education = array_merge($sections['education'] ?? [], $sections['certifications'] ?? [], $sections['training'] ?? []);

        return [
            'current_role' => $this->currentRole($roleLines),
            'degrees' => $this->degrees(!empty($sections['education']) ? $sections['education'] : $lines),
            'cert_lines' => array_values(array_filter(array_map('trim', $education))),
            'skills' => $this->skills($sections["skills"] ?? [], $text, implode(" ", $sections["summary"] ?? [])),
            'learning' => $this->learning(array_merge($sections['education'] ?? [], $sections['training'] ?? [], $sections['certifications'] ?? [])),
            'interests' => $this->interests($sections['interests'] ?? []),
            'summary' => $this->summary($sections['summary'] ?? []),
        ];
    }

    // ---- sections ---------------------------------------------------------------------------

    /**
     * Removes "Page 2/5 - Curriculum vitae of <name>" footers; the name often wraps onto the next line.
     */
    private function dropPageFooters(array $lines): array
    {
        $out = [];
        $skipNext = false;
        foreach ($lines as $line) {
            if ($skipNext) {
                $skipNext = false;
                continue;
            }
            if (preg_match('/^\s*page\s+\d+\s*(?:\/|of)\s*\d+/i', $line)) {
                $skipNext = (bool) preg_match('/\b(?:of|for)\s*$/i', $line);
                continue;
            }
            $out[] = $line;
        }

        return $out;
    }

    private function sectionOf(string $line): ?string
    {
        $t = trim($line);
        if ($t === '' || strlen($t) > 60 || preg_match('/\d/', $t)) {
            return null;
        }
        $phrase = strtolower(trim($t, " :\t"));
        if (isset(self::HEADING_PHRASES[$phrase])) {
            return self::HEADING_PHRASES[$phrase];
        }
        $words = preg_split('/\s+/', $t);
        $letters = preg_replace('/[^A-Za-z]/', '', $t);
        $isUpper = $letters !== '' && $letters === strtoupper($letters);
        if (!$isUpper || count($words) > 6) {
            return null;
        }
        $lower = strtolower($t);
        // "MAJOR TECHNOLOGY PROJECTS" is a projects section, not a skills one
        if (strpos($lower, 'project') !== false) {
            return 'other';
        }
        foreach (self::SECTION_KEYWORDS as $section => $keywords) {
            foreach ($keywords as $keyword) {
                if (strpos($lower, $keyword) !== false) {
                    return $section;
                }
            }
        }

        // any other short all-caps line with 2+ words still ends the current section
        return count($words) >= 2 ? 'other' : null;
    }

    private function splitSections(array $lines): array
    {
        $sections = [];
        $current = null;
        foreach ($lines as $line) {
            $section = $this->sectionOf($line);
            if ($section !== null) {
                $current = $section;
                if (!isset($sections[$current])) {
                    $sections[$current] = [];
                }
                continue;
            }
            if ($current !== null && trim($line) !== '') {
                $sections[$current][] = $line;
            }
        }

        return $sections;
    }

    // ---- current role -----------------------------------------------------------------------

    /** @return array|null [startYm, endYm|null, matchedText] */
    private function dateRange(string $line): ?array
    {
        $re = '/(?<![A-Za-z])(?:(' . self::MONTH . ')\.?,?\s+)?((?:19|20)\d{2})\s*(?:-|\x{2013}|\x{2014}|to)\s*(?:(?:(' . self::MONTH . ')\.?,?\s+)?((?:19|20)\d{2})|(' . self::PRESENT . '))(?![A-Za-z])/iu';
        if (!preg_match($re, $line, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $start = sprintf('%04d-%02d', (int) $m[2][0], $this->monthNumber($m[1][0] ?? '', 1));
        $end = null;
        if (!empty($m[5][0])) {
            $end = null; // present
        } else {
            $end = sprintf('%04d-%02d', (int) $m[4][0], $this->monthNumber($m[3][0] ?? '', 12));
        }

        return [$start, $end, $m[0][0]];
    }

    private function monthNumber(string $name, int $default): int
    {
        if ($name === '') {
            return $default;
        }
        $map = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];

        return $map[strtolower(substr($name, 0, 3))] ?? $default;
    }

    private function currentRole(array $lines): ?array
    {
        $lines = array_values(array_filter($lines, function ($l) {
            return trim($l) !== '';
        }));

        $best = null;
        foreach ($lines as $i => $line) {
            if (strlen($line) > 140) {
                continue;
            }
            $range = $this->dateRange($line);
            if ($range === null) {
                continue;
            }
            $endKey = $range[1] ?? $this->now->format('Y-m');
            $rank = $endKey . '|' . $range[0];
            if ($best === null || strcmp($rank, $best['rank']) > 0) {
                $best = ['rank' => $rank, 'index' => $i, 'range' => $range];
            }
        }
        if ($best === null) {
            return null;
        }

        [$start, $end, $matched] = $best['range'];
        $i = $best['index'];
        $header = trim(str_replace($matched, ' ', $lines[$i]), " \t-–—|,()");

        $title = '';
        $employer = '';
        // "Job title" on one line, "Employer | dates" on the next: the title is the line above
        if ($header !== '' && $i > 0 && $this->dateRange($lines[$i - 1]) === null) {
            [$above] = $this->titleAndEmployer([$lines[$i - 1]]);
            if ($above !== '') {
                $title = $above;
                [, $employer] = $this->titleAndEmployer([$header]);
            }
        }
        if ($title === '') {
            $candidates = [];
            if ($header !== '') {
                $candidates[] = $header;
            }
            for ($j = $i + 1; $j <= $i + 3 && $j < count($lines); $j++) {
                if ($this->dateRange($lines[$j]) !== null) {
                    break;
                }
                $candidates[] = $lines[$j];
            }
            [$title, $employer] = $this->titleAndEmployer($candidates);
        }
        if ($title === '') {
            $before = [];
            for ($j = max(0, $i - 2); $j < $i; $j++) {
                $before[] = $lines[$j];
            }
            [$title, $employer2] = $this->titleAndEmployer($before);
            if ($employer === '') {
                $employer = $employer2;
            }
        }

        if ($employer === '') {
            $employer = $this->employerAfterDuties($lines, $i);
        }

        return [
            'title' => $title,
            'employer' => $employer,
            'start' => $start,
            'end' => $end,
            'is_current' => $end === null,
        ];
    }

    /**
     * Some templates print the employer after the duties. Looks forward, up to the next dated entry,
     * for a short non-sentence line that starts with something like "Acme Corporation, Lagos".
     */
    private function employerAfterDuties(array $lines, int $from): string
    {
        $limit = min(count($lines), $from + 40);
        for ($j = $from + 1; $j < $limit; $j++) {
            if ($this->dateRange($lines[$j]) !== null) {
                break;
            }
            $line = trim($lines[$j]);
            if ($line === '' || substr($line, -1) === '.' || strlen($line) > 160) {
                continue;
            }
            $first = trim(preg_split('/[,:\t]/', $line)[0]);
            if ($first !== '' && str_word_count($first) <= 6 && preg_match(self::COMPANY_HINT, $first)) {
                return $first;
            }
        }

        return '';
    }

    private function titleAndEmployer(array $candidates): array
    {
        $title = '';
        $employer = '';
        $fallbackEmployer = '';
        foreach ($candidates as $line) {
            $segments = preg_split('/\t+|\s\|\s|\s[\x{2013}\x{2014}]\s|\s@\s|\sat\s/u', $line) ?: [];
            foreach ($segments as $segment) {
                $segment = trim($segment, " \t-–—|,/");
                if ($segment === '' || str_word_count($segment) > 10 || strlen($segment) > 90 || substr($segment, -1) === '.') {
                    continue;
                }
                if ($title === '' && preg_match('/\b(' . self::TITLE_WORDS . ')\b/i', $segment)) {
                    $title = $segment;
                    continue;
                }
                if ($employer === '' && preg_match(self::COMPANY_HINT, $segment)) {
                    $employer = $segment;
                } elseif ($fallbackEmployer === '' && !preg_match('/\b(' . self::TITLE_WORDS . ')\b/i', $segment)) {
                    $fallbackEmployer = $segment;
                }
            }
        }

        // "Acme Corporation, Head office: 1 Street" -> "Acme Corporation"
        $name = trim(preg_split('/[,:]/', $employer)[0]);
        if ($name !== '' && preg_match(self::COMPANY_HINT, $name)) {
            $employer = $name;
        }

        return [$title, $employer !== '' ? $employer : $fallbackEmployer];
    }

    // ---- education --------------------------------------------------------------------------

    private function degrees(array $lines): array
    {
        $found = [];
        foreach ($lines as $line) {
            foreach (self::DEGREES as $level => $patterns) {
                $m = null;
                foreach ($patterns as $re) {
                    if (preg_match($re, $line, $m, PREG_OFFSET_CAPTURE)) {
                        break;
                    }
                    $m = null;
                }
                if ($m === null) {
                    continue;
                }
                $after = substr($line, $m[0][1] + strlen($m[0][0]));
                $found[] = [
                    'level' => $level,
                    'discipline' => $this->disciplineAfter($after),
                    'text' => trim($line),
                ];
                break;
            }
        }

        return $found;
    }

    private function disciplineAfter(string $after): string
    {
        $after = preg_replace('/^[\s.,:\-\x{2013}]*(?:of\s+(?:science|arts|engineering|technology|education|laws)\s*)?(?:\(hons?\.?\)\s*)?(?:in|degree in|:|-)?\s*/iu', '', $after) ?? '';
        $after = preg_split('/[(,;\t]|\s-\s|\d/u', $after)[0] ?? '';
        $after = trim($after, " .-");
        if ($after === '' || str_word_count($after) > 6) {
            return '';
        }

        return $after;
    }

    private function learning(array $lines): array
    {
        $out = [];
        foreach ($lines as $line) {
            if (!preg_match('/\((?:in view|in progress|ongoing|currently|studying)\)|\bin view\b|\bin progress\b/i', $line)) {
                continue;
            }
            $name = preg_replace('/\((?:[^)]*)\)/', '', $line) ?? $line;
            $name = preg_split('/\t+|\s-\s|\s[\x{2013}\x{2014}]\s/u', $name)[0] ?? '';
            $name = trim(preg_replace('/\b(in view|in progress)\b/i', '', $name) ?? '', " .-");
            if ($name !== '' && str_word_count($name) <= 8) {
                $out[strtolower($name)] = $name;
            }
        }

        return array_values($out);
    }

    // ---- skills, interests, summary ---------------------------------------------------------

    private function skills(array $lines, string $fullText = "", string $summaryText = ""): array
    {
        $out = [];
        foreach ($this->joinWrappedLines($lines) as $line) {
            if ($this->endsSkillsList($line)) {
                break;
            }
            // "Languages:" on its own is a label for the list on the next line, not a skill
            if (substr($line, -1) === ':') {
                continue;
            }
            $extra = [];
            // "Compliance: KYC reviews, due diligence" -> the category and each item
            if (preg_match('/^([^:]{2,40}):\s*(.+)$/u', $line, $c) && str_word_count($c[1]) <= 4) {
                $extra[] = $c[1];
                $line = $c[2];
            }
            // "Meeting platforms (zoom, teams)" -> the group name plus each item inside the brackets
            if (preg_match('/^(.*?)\s*\(([^)]*)\)\s*\.?$/u', $line, $m)) {
                $inner = trim($m[2], " .");
                $isList = strpos($inner, ',') !== false;
                // one lower/mixed-case word is a tool name ("(Notion)"); an all-caps one is an acronym ("(UAT)") and stays
                $isTool = !$isList && preg_match('/^[A-Za-z][\w+#.\-]*$/', $inner) && $inner !== strtoupper($inner);
                if ($isList || $isTool) {
                    $line = $m[1];
                    $extra = preg_split('/\s*,\s*/', $inner) ?: [];
                }
            }
            $parts = array_merge(preg_split('/\s*[|;,\x{2022}\x{00B7}]\s*|\t+/u', $line) ?: [], $extra);
            foreach ($parts as $part) {
                $part = trim(preg_replace('/^[\s\-\x{2022}*\d.)]+/u', '', $part) ?? '', " :.");
                $part = preg_replace('/^and\s+/i', '', $part) ?? $part;
                $lower = strtolower($part);
                if (strlen($part) < 2 || strlen($part) > 45 || str_word_count($part) > 5 || in_array($lower, self::SKILL_STOP, true)) {
                    continue;
                }
                $out[$lower] = $part;
            }
        }

        // known skills named anywhere in the CV (e.g. only inside the job descriptions)
        $dictionary = SkillDictionary::find($fullText, SkillDictionary::TECH);
        $dictionary = array_merge($dictionary, SkillDictionary::find(implode("\n", $lines) . "\n" . $summaryText, SkillDictionary::SOFT));
        foreach ($dictionary as $term) {
            $lower = strtolower($term);
            $already = false;
            foreach (array_keys($out) as $existing) {
                if (strpos($existing, $lower) !== false) {
                    $already = true;
                    break;
                }
            }
            if (!$already) {
                $out[$lower] = $term;
            }
        }

        return array_slice(array_values($out), 0, 60);
    }

    /**
     * PDFs wrap long lines. A line that starts in lower case after a long line, or follows a line
     * ending in a comma, continues the previous one; short lines stay separate skills.
     */
    private function joinWrappedLines(array $lines): array
    {
        $out = [];
        foreach ($lines as $line) {
            $t = trim($line);
            if ($t === '') {
                continue;
            }
            if (!empty($out)) {
                $prev = $out[count($out) - 1];
                if (substr($prev, -1) === ',' || preg_match('/\s(?:and|or|&)$/i', $prev) || (preg_match('/^[a-z]/', $t) && strlen($prev) >= 40)) {
                    $out[count($out) - 1] = $prev . ' ' . $t;
                    continue;
                }
            }
            $out[] = $t;
        }

        return $out;
    }

    /**
     * In templates without a heading after the skills, the next table (education) leaks into the
     * skills section. A dated line or a degree line means the skills list is over.
     */
    private function endsSkillsList(string $line): bool
    {
        if (preg_match('/\b(?:19|20)\d{2}\b|\b\d{1,2}\/\d{4}\b/', $line)) {
            return true;
        }
        return $this->isDegreeLine($line);
    }

    /** True when the line names a degree (any level). */
    public function isDegreeLine(string $line): bool
    {
        foreach (self::DEGREES as $patterns) {
            foreach ($patterns as $re) {
                if (preg_match($re, $line)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function interests(array $lines): array
    {
        $out = [];
        foreach ($lines as $line) {
            foreach (preg_split('/\s*[|;,\x{2022}]\s*|\t+/u', trim($line)) ?: [] as $part) {
                $part = trim($part, " .-");
                if ($part !== '' && str_word_count($part) <= 5) {
                    $out[strtolower($part)] = $part;
                }
            }
        }

        return array_slice(array_values($out), 0, 10);
    }

    private function summary(array $lines): string
    {
        return mb_substr(trim(implode(' ', array_map('trim', $lines))), 0, 600);
    }
}
