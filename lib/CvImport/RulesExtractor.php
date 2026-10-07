<?php

namespace FormaLms\lib\CvImport;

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
        'skills' => ['skills', 'competenc', 'expertise'],
        'interests' => ['interests', 'hobbies'],
        'other' => ['achievement', 'project', 'reference', 'award', 'publication', 'language'],
    ];

    private const TITLE_WORDS = 'manager|officer|head|director|chief|coo|ceo|cto|cfo|cio|engineer|developer|analyst|lead|supervisor|consultant|specialist|administrator|assistant|executive|associate|intern|trainee|president|vp|coordinator|accountant|designer|architect|technician|trainer|owner|partner|programmer|tester|teacher|lecturer|auditor|advisor|adviser|instructor|producer|clerk|secretary|representative';

    private const COMPANY_HINT = '/\b(ltd|limited|plc|inc|llc|bank|company|co\.|group|systems|services|technologies|university|school|ministry|corporation|corp|holdings|partners|solutions|firm)\b/i';

    private const DEGREES = [
        'PHD' => '/\b(?:ph\.?\s?d|doctorate|doctor of philosophy|d\.?phil)\b/iu',
        'MSC' => '/\b(?:m\.?\s?sc|masters?(?:\'s)?|mba|m\.?\s?eng|m\.?\s?tech|m\.?\s?ed)\b/iu',
        'BSC' => '/\b(?:b\.?\s?sc|bachelors?(?:\'s)?|b\.?\s?eng|b\.?\s?tech|b\.?\s?ed|b\.a|llb)\b/iu',
        'HND' => '/\bh\.?n\.?d\b/iu',
        'OND' => '/\bo\.?n\.?d\b/iu',
    ];

    private const SKILL_STOP = ['references', 'available on request', 'tools & platforms', 'tools', 'platforms', 'key responsibilities & achievements'];

    /** @var \DateTimeImmutable */
    private $now;

    public function __construct(?\DateTimeImmutable $now = null)
    {
        $this->now = $now ?: new \DateTimeImmutable('now');
    }

    public function extract(string $text): array
    {
        $lines = array_map('rtrim', explode("\n", $text));
        $sections = $this->splitSections($lines);

        $experience = $sections['experience'] ?? [];
        $roleLines = !empty($experience) ? $experience : $lines;

        $education = array_merge($sections['education'] ?? [], $sections['certifications'] ?? [], $sections['training'] ?? []);

        return [
            'current_role' => $this->currentRole($roleLines),
            'degrees' => $this->degrees(!empty($sections['education']) ? $sections['education'] : $lines),
            'cert_lines' => array_values(array_filter(array_map('trim', $education))),
            'skills' => $this->skills($sections['skills'] ?? []),
            'learning' => $this->learning(array_merge($sections['education'] ?? [], $sections['training'] ?? [], $sections['certifications'] ?? [])),
            'interests' => $this->interests($sections['interests'] ?? []),
            'summary' => $this->summary($sections['summary'] ?? []),
        ];
    }

    // ---- sections ---------------------------------------------------------------------------

    private function sectionOf(string $line): ?string
    {
        $t = trim($line);
        if ($t === '' || strlen($t) > 60 || preg_match('/\d/', $t)) {
            return null;
        }
        $words = preg_split('/\s+/', $t);
        $letters = preg_replace('/[^A-Za-z]/', '', $t);
        $isUpper = $letters !== '' && $letters === strtoupper($letters);
        if (!$isUpper || count($words) > 6) {
            return null;
        }
        $lower = strtolower($t);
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

        return [
            'title' => $title,
            'employer' => $employer,
            'start' => $start,
            'end' => $end,
            'is_current' => $end === null,
        ];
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

        return [$title, $employer !== '' ? $employer : $fallbackEmployer];
    }

    // ---- education --------------------------------------------------------------------------

    private function degrees(array $lines): array
    {
        $found = [];
        foreach ($lines as $line) {
            foreach (self::DEGREES as $level => $re) {
                if (!preg_match($re, $line, $m, PREG_OFFSET_CAPTURE)) {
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

    private function skills(array $lines): array
    {
        $out = [];
        foreach ($lines as $line) {
            $line = trim($line);
            $parts = preg_split('/\s*[|;,\x{2022}\x{00B7}]\s*|\t+/u', $line) ?: [];
            foreach ($parts as $part) {
                $part = trim(preg_replace('/^[\s\-\x{2022}*\d.)]+/u', '', $part) ?? '', " :.");
                $lower = strtolower($part);
                if (strlen($part) < 2 || strlen($part) > 45 || str_word_count($part) > 5 || in_array($lower, self::SKILL_STOP, true)) {
                    continue;
                }
                $out[$lower] = $part;
            }
        }

        return array_slice(array_values($out), 0, 60);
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
