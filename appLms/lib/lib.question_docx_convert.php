<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Reads a Word document (.docx) that holds test questions and turns it into the rows of the CSV templates of QuestionSheetImport, for three question types:
 * single choice, multiple choice and text entry. It follows fixed rules (rules()); there is no guessing and no AI. A question the rules cannot read is not
 * converted: it is listed, with the reason, so that nobody finds a wrong question in a test. Pictures, equations and charts cannot go into a CSV, so a question
 * that holds one is listed and left out.
 *
 *   $result = (new QuestionDocxConverter())->convert($path);
 *   // ['questions' => [...], 'problems' => [['question' => 'Q3: What ...', 'reason' => '...']], 'notes' => ['...'], 'counts' => ['single' => 4, ...]]
 *   $csv = QuestionDocxConverter::csv('single', $result['questions']);
 */
class QuestionDocxConverter
{
    const MAX_BYTES = 5242880;          // the .docx file
    const MAX_XML_BYTES = 20971520;     // its document.xml once unpacked
    const MAX_OPTIONS = 6;

    const NS_W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    const NS_M = 'http://schemas.openxmlformats.org/officeDocument/2006/math';

    /** the rules, as shown on the upload page: [heading, [rule, ...]] */
    public static function rules(): array
    {
        return [
            ['What can be converted', [
                'Single choice, multiple choice and text entry questions only. Every other kind of question (gaps in a sentence, matching pairs, essays, file uploads) is not converted: it is listed with the reason.',
                'Only .docx files (Word 2007 or newer, up to 5 MB). Save an older .doc file as .docx first.',
                'Pictures, equations and charts cannot go into a CSV. A question that contains one is not converted; it is listed so that you can add it in the test yourself.',
                'Text in tables and text boxes is not read. A question written inside a table is not found.',
                'Footnotes, headers and footers are not read. Text deleted with tracked changes is ignored.',
            ]],
            ['How a question is written', [
                'Each question starts with a number: "1." or "1)" or "Q1." or "Question 1:" typed in the text, or Word\'s own automatic numbering (1, 2, 3 ...).',
                'The question text can run over several lines. It ends where the first option or the answer begins.',
                'Options start with a letter: "A." or "A)" or "(A)" typed in the text, or Word\'s automatic lettering. Bullets also count as options. An option may continue on the next line. A question has 2 to 6 options.',
                'A question with no options is a text entry question: it needs an answer line (see below). The answer is one short text; capital letters do not matter.',
            ]],
            ['How the correct answer is shown (it must be written in the document)', [
                'An answer line right after the question: "Answer: B" or "Answer: A, C" or "Correct answer: B" (for options), or "Answer: Paris" (for a text entry question).',
                'A tick (✓ ✔ ☑) or the word "(correct)" at the end of the correct option.',
                'An answer key at the end of the document, under a line that only says "Answer key" (or "Answers"), one line per question: "1. B", "2. A, C", "3. Paris".',
                'The correct option in bold (the option text itself must be bold, not only its letter; if every option is bold, bold is ignored).',
                'If a question is marked in more than one way, this order wins: the answer line, then the tick, then the answer key, then bold.',
                'One correct option makes a single choice question; two or more make a multiple choice question. If no correct answer is written, the question is not converted.',
            ]],
            ['Optional lines', [
                '"Category: Safety" on its own line: it applies to every question after it, until the next Category line.',
                '"Points: 2" (a whole number) and "Difficulty: 4" (1 to 5) under a question. Without them a question is worth 1 point at difficulty 3.',
                '"Feedback: ..." or "Explanation: ..." under a question: it is the feedback for the correct answer. It is kept for single choice and text entry questions only.',
                'Text before the first question (a title, instructions) is ignored.',
            ]],
            ['What you get', [
                'One CSV file for each type found (single choice, multiple choice, text entry), filled in from the templates. Check them in Excel, then upload them on this page, one type at a time.',
                'Nothing is added to the test by the conversion. The upload checks every row again.',
                'A file can hold up to 500 questions per type.',
            ]],
        ];
    }

    /** the types this converter writes, with the column headings of their templates */
    public static function types(): array
    {
        require_once __DIR__ . '/lib.question_sheet_import.php';
        $all = QuestionSheetImport::types();

        return ['single' => $all['single'], 'multiple' => $all['multiple'], 'text' => $all['text']];
    }

    public function convert(string $path): array
    {
        $result = ['questions' => [], 'problems' => [], 'notes' => [], 'counts' => ['single' => 0, 'multiple' => 0, 'text' => 0]];
        if (!is_file($path) || filesize($path) > self::MAX_BYTES) {
            throw new \RuntimeException('The file is larger than 5 MB.');
        }
        if (!class_exists('ZipArchive')) {
            throw new \RuntimeException('Word files cannot be read on this server.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('This is not a valid Word (.docx) file.');
        }
        try {
            $stat = $zip->statName('word/document.xml');
            if ($stat === false) {
                throw new \RuntimeException('This is not a valid Word (.docx) file.');
            }
            if ($stat['size'] > self::MAX_XML_BYTES) {
                throw new \RuntimeException('The document is too large to read.');
            }
            $documentXml = $zip->getFromName('word/document.xml');
            $numberingXml = $zip->getFromName('word/numbering.xml');
        } finally {
            $zip->close();
        }

        $document = $this->load((string)$documentXml);
        if ($document === null) {
            throw new \RuntimeException('The text of this Word file could not be read.');
        }
        $formats = $numberingXml !== false ? $this->numberingFormats($numberingXml) : [];

        $paragraphs = $this->paragraphs($document, $formats, $result['notes']);
        $questions = $this->questions($paragraphs);
        $this->resolve($questions, $result);

        return $result;
    }

    /** rows of one type as a CSV (UTF-8 with a mark for Excel), made for the templates of QuestionSheetImport */
    public static function csv(string $type, array $questions): string
    {
        $types = self::types();
        if (!isset($types[$type])) {
            return '';
        }
        $columns = $types[$type]['columns'];
        $out = fopen('php://temp', 'w+');
        fputcsv($out, $columns, ',', '"', '\\');
        foreach ($questions as $q) {
            if ($q['type'] !== $type) {
                continue;
            }
            $row = array_fill_keys($columns, '');
            $row['Category (Optional)'] = $q['category'];
            $row['Question'] = $q['text'];
            if ($q['points'] !== '') {
                $row[$type === 'multiple' ? 'Points for Each Correct Answer' : 'Points'] = $q['points'];
            }
            if ($q['difficulty'] !== '') {
                $row['Difficulty (1-5)'] = $q['difficulty'];
            }
            if ($type === 'single') {
                $wrong = [];
                $correct = '';
                foreach ($q['options'] as $i => $o) {
                    if (isset($q['correct'][$i])) {
                        $correct = $o['text'];
                    } else {
                        $wrong[] = $o['text'];
                    }
                }
                $row['Correct Answer'] = $correct;
                foreach ($wrong as $n => $w) {
                    $row['Wrong Answer ' . ($n + 1)] = $w;
                }
                $row['Feedback for Correct Answer'] = $q['feedback'];
            } elseif ($type === 'multiple') {
                $numbers = [];
                foreach ($q['options'] as $i => $o) {
                    $row['Answer ' . ($i + 1)] = $o['text'];
                    if (isset($q['correct'][$i])) {
                        $numbers[] = $i + 1;
                    }
                }
                $row['Correct Answers'] = implode(',', $numbers);
            } else {
                $row['Correct Answer'] = $q['answer'];
                $row['Feedback'] = $q['feedback'];
            }
            fputcsv($out, array_values($row), ',', '"', '\\');
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return "\xEF\xBB\xBF" . str_replace("\r\n", "\n", $csv);
    }

    // ---------------------------------------------------------------- reading the document

    private function load(string $xml): ?\DOMDocument
    {
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $ok = $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $ok ? $dom : null;
    }

    /** numId => [level => numFmt], from word/numbering.xml */
    private function numberingFormats(string $xml): array
    {
        $dom = $this->load($xml);
        if ($dom === null) {
            return [];
        }
        $xp = new \DOMXPath($dom);
        $xp->registerNamespace('w', self::NS_W);
        $abstract = [];
        foreach ($xp->query('//w:abstractNum') as $a) {
            $id = $a->getAttributeNS(self::NS_W, 'abstractNumId');
            foreach ($xp->query('w:lvl', $a) as $lvl) {
                $fmt = $xp->query('w:numFmt', $lvl)->item(0);
                $abstract[$id][(int)$lvl->getAttributeNS(self::NS_W, 'ilvl')] = $fmt ? $fmt->getAttributeNS(self::NS_W, 'val') : 'decimal';
            }
        }
        $map = [];
        foreach ($xp->query('//w:num') as $n) {
            $ref = $xp->query('w:abstractNumId', $n)->item(0);
            if ($ref) {
                $map[$n->getAttributeNS(self::NS_W, 'numId')] = $abstract[$ref->getAttributeNS(self::NS_W, 'val')] ?? [];
            }
        }

        return $map;
    }

    /**
     * The paragraphs of the body, in order, outside tables and text boxes: [text, kind (text|question|option), number, label, bold, tick, special]
     */
    private function paragraphs(\DOMDocument $dom, array $formats, array &$notes): array
    {
        $xp = new \DOMXPath($dom);
        $xp->registerNamespace('w', self::NS_W);
        $xp->registerNamespace('m', self::NS_M);

        $tables = $xp->query('//w:body//w:tbl[not(ancestor::w:tbl)]')->length;
        if ($tables > 0) {
            $notes[] = $tables . ($tables === 1 ? ' table was' : ' tables were') . ' in the document; the text in tables is not read.';
        }
        $boxes = $xp->query('//w:txbxContent[not(ancestor::w:txbxContent)]')->length;
        if ($boxes > 0) {
            $notes[] = $boxes . ($boxes === 1 ? ' text box was' : ' text boxes were') . ' in the document; the text in text boxes is not read.';
        }

        $out = [];
        $counters = [];
        foreach ($xp->query('//w:body//w:p[not(ancestor::w:tbl) and not(ancestor::w:txbxContent)]') as $p) {
            $text = '';
            $bold = true;
            $anyRun = false;
            foreach ($xp->query('.//w:r[not(ancestor::w:del)]', $p) as $run) {
                $piece = '';
                foreach ($run->childNodes as $c) {
                    if ($c->namespaceURI !== self::NS_W) {
                        continue;
                    }
                    if ($c->localName === 't') {
                        $piece .= $c->textContent;
                    } elseif ($c->localName === 'tab' || $c->localName === 'br') {
                        $piece .= ' ';
                    }
                }
                if (trim($piece) === '') {
                    $text .= $piece;
                    continue;
                }
                $anyRun = true;
                $b = $xp->query('w:rPr/w:b', $run)->item(0);
                $isBold = $b !== null && !in_array(strtolower($b->getAttributeNS(self::NS_W, 'val')), ['0', 'false', 'off'], true);
                if (!$isBold) {
                    $bold = false;
                }
                $text .= $piece;
            }
            $text = trim(preg_replace('/\s+/u', ' ', str_replace("\xC2\xA0", ' ', $text)));
            $special = $xp->query('.//w:drawing | .//w:pict | .//w:object | .//m:oMath | .//m:oMathPara', $p)->length > 0;

            $kind = 'text';
            $number = null;
            $numPr = $xp->query('w:pPr/w:numPr', $p)->item(0);
            if ($numPr !== null && ($text !== '' || $special)) {
                $numIdNode = $xp->query('w:numId', $numPr)->item(0);
                $lvlNode = $xp->query('w:ilvl', $numPr)->item(0);
                $numId = $numIdNode ? $numIdNode->getAttributeNS(self::NS_W, 'val') : '0';
                $lvl = $lvlNode ? (int)$lvlNode->getAttributeNS(self::NS_W, 'val') : 0;
                if ($numId !== '0') {
                    $fmt = $formats[$numId][$lvl] ?? 'decimal';
                    if (in_array($fmt, ['decimal', 'decimalZero'], true)) {
                        $kind = 'question';
                        $counters[$numId][$lvl] = ($counters[$numId][$lvl] ?? 0) + 1;
                        foreach (array_keys($counters[$numId]) as $deeper) {
                            if ($deeper > $lvl) {
                                unset($counters[$numId][$deeper]);
                            }
                        }
                        $number = $counters[$numId][$lvl];
                    } elseif (in_array($fmt, ['upperLetter', 'lowerLetter', 'bullet'], true)) {
                        $kind = 'option';
                    }
                }
            }
            if ($text === '' && !$special) {
                continue;
            }
            $out[] = ['text' => $text, 'kind' => $kind, 'number' => $number, 'label' => null, 'bold' => $anyRun && $bold, 'special' => $special];
        }

        return $out;
    }

    // ---------------------------------------------------------------- the questions

    /** groups the paragraphs into questions with their options, answer line, optional lines; and the answer key */
    private function questions(array $paragraphs): array
    {
        $questions = [];
        $category = '';
        $current = null;
        $key = [];
        $inKey = false;
        $finish = function () use (&$questions, &$current) {
            if ($current !== null) {
                $questions[] = $current;
                $current = null;
            }
        };
        $index = 0;

        foreach ($paragraphs as $para) {
            $text = $para['text'];
            if ($inKey) {
                if (preg_match('/^(?:q(?:uestion)?\s*)?(\d{1,3})\s*[.):\-=](?:\s+(.*))?$/iu', $text, $m)) {
                    $key[(int)$m[1]] = trim($m[2] ?? '');
                } elseif ($para['kind'] === 'question' && $para['number'] !== null) {
                    $key[$para['number']] = $text;
                }
                continue;
            }
            if (preg_match('/^(?:answer\s*key|answers|answer\s*sheet)\s*:?$/iu', $text)) {
                $finish();
                $inKey = true;
                continue;
            }
            if (preg_match('/^category\s*:\s*(.+)$/iu', $text, $m)) {
                $finish();
                $category = trim($m[1]);
                continue;
            }

            // the start of a question
            $number = null;
            $rest = null;
            if ($para['kind'] === 'question') {
                $number = $para['number'];
                $rest = $text;
            } elseif ($para['kind'] === 'text' && preg_match('/^(?:q(?:uestion)?\s*)?(\d{1,3})\s*[.):\-](?:\s+(.*))?$/iu', $text, $m) && !preg_match('/^answer/iu', $text)) {
                $number = (int)$m[1];
                $rest = trim($m[2] ?? '');
            }
            if ($rest !== null) {
                $finish();
                ++$index;
                $current = $this->blank($index, $number, $category);
                $current['lines'][] = $rest;
                $current['special'] = $current['special'] || $para['special'];

                continue;
            }
            if ($current === null) {
                continue;   // before the first question: a title, instructions
            }
            $current['special'] = $current['special'] || $para['special'];

            // an option
            $label = null;
            $optionText = null;
            if ($para['kind'] === 'option') {
                $optionText = $text;
            } elseif ($para['kind'] === 'text' && preg_match('/^\(?([A-Za-z])\s*[.)](?:\s+(.*))?$/u', $text, $m)) {
                $label = strtoupper($m[1]);
                $optionText = trim($m[2] ?? '');
            }
            if ($optionText !== null) {
                $tick = false;
                if (preg_match('/\s*(?:[\x{2713}\x{2714}\x{2611}]|\(\s*correct\s*\))\s*$/iu', $optionText)) {
                    $tick = true;
                    $optionText = trim(preg_replace('/\s*(?:[\x{2713}\x{2714}\x{2611}]|\(\s*correct\s*\))\s*$/iu', '', $optionText));
                } elseif (preg_match('/^[\x{2713}\x{2714}\x{2611}]\s*/u', $optionText)) {
                    $tick = true;
                    $optionText = trim(preg_replace('/^[\x{2713}\x{2714}\x{2611}]\s*/u', '', $optionText));
                }
                $current['options'][] = ['text' => $optionText, 'label' => $label, 'bold' => $para['bold'], 'tick' => $tick];

                continue;
            }
            if (preg_match('/^(?:correct\s+)?answers?\s*[:=]\s*(.+)$/iu', $text, $m)) {
                $current['answer'] = trim($m[1]);

                continue;
            }
            if (preg_match('/^(?:feedback|explanation)\s*:\s*(.+)$/iu', $text, $m)) {
                $current['feedback'] = trim($m[1]);

                continue;
            }
            if (preg_match('/^points?\s*:\s*(.+)$/iu', $text, $m)) {
                $current['points'] = trim($m[1]);

                continue;
            }
            if (preg_match('/^difficulty\s*:\s*(.+)$/iu', $text, $m)) {
                $current['difficulty'] = trim($m[1]);

                continue;
            }
            // other text: more of the question, or more of the last option
            if ($current['options']) {
                $last = count($current['options']) - 1;
                $current['options'][$last]['text'] = trim($current['options'][$last]['text'] . ' ' . $text);
                $current['options'][$last]['bold'] = $current['options'][$last]['bold'] && $para['bold'];
            } elseif ($current['answer'] === null) {
                $current['lines'][] = $text;
            }
        }
        $finish();
        foreach ($questions as &$q) {
            $q['key'] = $key[$q['number']] ?? null;
        }
        unset($q);

        return $questions;
    }

    private function blank(int $index, ?int $number, string $category): array
    {
        return ['index' => $index, 'number' => $number ?? $index, 'category' => $category, 'lines' => [], 'options' => [], 'answer' => null, 'key' => null,
            'feedback' => '', 'points' => '', 'difficulty' => '', 'special' => false];
    }

    /** decides the type of every question and the correct answers; a question that cannot be read becomes a problem */
    private function resolve(array $questions, array &$result): void
    {
        foreach ($questions as $q) {
            $text = trim(implode("\n", $q['lines']));
            $name = 'Q' . $q['number'] . ': ' . mb_strimwidth($text !== '' ? preg_replace('/\s+/u', ' ', $text) : '(no text)', 0, 70, '...', 'UTF-8');
            try {
                $one = $this->resolveOne($q, $text);
                $result['questions'][] = $one;
                ++$result['counts'][$one['type']];
            } catch (\InvalidArgumentException $e) {
                $result['problems'][] = ['question' => $name, 'reason' => $e->getMessage()];
            }
        }
        foreach (['single', 'multiple', 'text'] as $type) {
            if ($result['counts'][$type] > 500) {
                $result['notes'][] = 'There are more than 500 ' . $type . ' questions; the upload takes 500 at a time, so split that CSV in parts.';
            }
        }
    }

    private function resolveOne(array $q, string $text): array
    {
        if ($q['special']) {
            throw new \InvalidArgumentException('It contains a picture, an equation or a chart, which cannot go into a CSV. Add this question in the test yourself.');
        }
        if ($text === '') {
            throw new \InvalidArgumentException('The question has no text.');
        }
        $points = '';
        if ($q['points'] !== '') {
            if (!preg_match('/^\d+(?:[.,]0+)?$/', $q['points'])) {
                throw new \InvalidArgumentException('Points must be a whole number (found "' . $q['points'] . '").');
            }
            $points = (string)(int)$q['points'];
        }
        $difficulty = '';
        if ($q['difficulty'] !== '') {
            if (!preg_match('/^[1-5]$/', $q['difficulty'])) {
                throw new \InvalidArgumentException('Difficulty must be a number from 1 to 5 (found "' . $q['difficulty'] . '").');
            }
            $difficulty = $q['difficulty'];
        }
        $base = ['category' => $q['category'], 'text' => $text, 'points' => $points, 'difficulty' => $difficulty, 'feedback' => $q['feedback'], 'options' => [], 'correct' => [], 'answer' => '', 'type' => 'text'];

        $options = $q['options'];
        if (!$options) {
            $answer = $q['answer'] ?? $q['key'];
            if ($answer === null || trim($answer) === '') {
                throw new \InvalidArgumentException('It has no options and no answer. Only single choice, multiple choice and text entry questions are converted.');
            }
            $base['answer'] = trim($answer);

            return $base;
        }
        if (count($options) < 2) {
            throw new \InvalidArgumentException('It has only one option.');
        }
        if (count($options) > self::MAX_OPTIONS) {
            throw new \InvalidArgumentException('It has more than ' . self::MAX_OPTIONS . ' options.');
        }
        $labels = [];
        foreach ($options as $i => $o) {
            if (trim($o['text']) === '') {
                throw new \InvalidArgumentException('Option ' . chr(65 + $i) . ' is empty.');
            }
            $labels[$i] = $o['label'] ?? chr(65 + $i);
        }
        if (count(array_unique($labels)) !== count($labels)) {
            throw new \InvalidArgumentException('Two options have the same letter.');
        }

        $correct = [];
        if ($q['answer'] !== null) {
            $correct = $this->letters($q['answer'], $labels, 'The answer line');
        } elseif (array_filter(array_column($options, 'tick'))) {
            foreach ($options as $i => $o) {
                if ($o['tick']) {
                    $correct[$i] = true;
                }
            }
        } elseif ($q['key'] !== null) {
            $correct = $this->letters($q['key'], $labels, 'The answer key');
        } else {
            $boldCount = count(array_filter(array_column($options, 'bold')));
            if ($boldCount > 0 && $boldCount < count($options)) {
                foreach ($options as $i => $o) {
                    if ($o['bold']) {
                        $correct[$i] = true;
                    }
                }
            }
        }
        if (!$correct) {
            throw new \InvalidArgumentException('No correct answer is written (use an answer line, a tick, an answer key or bold).');
        }
        if (count($correct) === count($options)) {
            throw new \InvalidArgumentException('Every option is marked correct.');
        }
        $base['options'] = array_map(function ($o) {
            return ['text' => $o['text']];
        }, $options);
        $base['correct'] = $correct;
        $base['type'] = count($correct) === 1 ? 'single' : 'multiple';
        if ($base['type'] === 'multiple') {
            $base['feedback'] = '';
        }

        return $base;
    }

    /** "B", "A, C", "A and C" -> [index => true]; the letters must be those of the options */
    private function letters(string $answer, array $labels, string $where): array
    {
        $found = [];
        $tokens = preg_split('/[\s,;&\/]+|\band\b/iu', trim($answer), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($tokens as $token) {
            $token = strtoupper(trim($token, '().'));
            $index = array_search($token, $labels, true);
            if (!preg_match('/^[A-Z]$/', $token) || $index === false) {
                throw new \InvalidArgumentException($where . ' must name the letters of the options, for example B or A, C (found "' . $answer . '").');
            }
            $found[$index] = true;
        }

        return $found;
    }
}
