<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Upload many test questions of one type from a spreadsheet: a CSV file (what Excel saves with "CSV UTF-8") or an Excel .xlsx file, read directly.
 * One template per question type (templates()). No GIFT: every row is checked and then written the way the question screens write a question
 * (a row of %lms_testquest and its answers), so the question can be edited afterwards like any other.
 *
 *   $r = (new QuestionSheetImport())->import($path, 'csv', 'multiple', $idTest, true);
 *   // $r = ['added' => 3, 'failed' => [['row' => 5, 'reason' => '...']], 'examples' => 1]  or  ['error' => '...']
 *
 * It only needs sql_query(), sql_fetch_row(), sql_escape_string() and $GLOBALS['prefix_lms'] / the %lms_ table prefix of the LMS.
 */
class QuestionSheetImport
{
    const MAX_ROWS = 500;

    /** the question types that can be uploaded, with the columns of their template */
    public static function types(): array
    {
        return [
            'single' => [
                'label' => 'Single choice (one correct answer)', 'quest' => 'choice',
                'columns' => ['Category (Optional)', 'Question', 'Correct Answer', 'Wrong Answer 1', 'Wrong Answer 2', 'Wrong Answer 3', 'Wrong Answer 4', 'Wrong Answer 5', 'Shuffle Answers (Y/N)', 'Points', 'Feedback for Correct Answer', 'Feedback for Wrong Answers', 'Difficulty (1-5)'],
                'required' => ['question', 'correct answer'],
                'example' => ['', 'Example: What is the capital of France?', 'Paris', 'London', 'Madrid', 'Rome', '', '', 'Y', '1', 'Well done.', 'Try again.', '3'],
                'help' => 'One correct answer and up to five wrong answers. Points are whole numbers.',
            ],
            'multiple' => [
                'label' => 'Multiple choice (one or more correct answers)', 'quest' => 'choice_multiple',
                'columns' => ['Category (Optional)', 'Question', 'Answer 1', 'Answer 2', 'Answer 3', 'Answer 4', 'Answer 5', 'Answer 6', 'Correct Answers', 'Shuffle Answers (Y/N)', 'Points for Each Correct Answer', 'Penalty for Each Wrong Answer', 'Difficulty (1-5)'],
                'required' => ['question', 'correct answers'],
                'example' => ['', 'Example: Which of these are fruits?', 'Apple', 'Carrot', 'Banana', 'Potato', '', '', '1,3', 'Y', '1', '0', '3'],
                'help' => 'Up to six answers. In "Correct Answers" write the numbers of the right answers, separated by commas (1,3 = Answer 1 and Answer 3). Points are whole numbers.',
            ],
            'association' => [
                'label' => 'Association (match the pairs)', 'quest' => 'associate',
                'columns' => ['Category (Optional)', 'Question', 'Left 1', 'Right 1', 'Left 2', 'Right 2', 'Left 3', 'Right 3', 'Left 4', 'Right 4', 'Left 5', 'Right 5', 'Left 6', 'Right 6', 'Shuffle (Y/N)', 'Points for Each Pair', 'Difficulty (1-5)'],
                'required' => ['question'],
                'example' => ['', 'Example: Match each country with its capital.', 'France', 'Paris', 'Spain', 'Madrid', 'Italy', 'Rome', '', '', '', '', '', '', 'Y', '1', '3'],
                'help' => 'Up to six pairs. Each "Left" item belongs with the "Right" item of the same number. At least two pairs. Points are whole numbers.',
            ],
            'inline' => [
                'label' => 'Inline choice (a gap in the sentence)', 'quest' => 'inline_choice',
                'columns' => ['Category (Optional)', 'Question', 'Correct Answer', 'Wrong Answer 1', 'Wrong Answer 2', 'Wrong Answer 3', 'Wrong Answer 4', 'Wrong Answer 5', 'Shuffle Answers (Y/N)', 'Points', 'Difficulty (1-5)'],
                'required' => ['question', 'correct answer'],
                'example' => ['', 'Example: The sun rises in the [answer].', 'East', 'West', 'North', '', '', '', 'Y', '1', '3'],
                'help' => 'Write [answer] once in the question, where the learner picks from a list. Points are whole numbers.',
            ],
            'text' => [
                'label' => 'Text entry (the learner types the answer)', 'quest' => 'text_entry',
                'columns' => ['Category (Optional)', 'Question', 'Correct Answer', 'Points', 'Feedback', 'Difficulty (1-5)'],
                'required' => ['question', 'correct answer'],
                'example' => ['', 'Example: What is 2 + 2 (in words)? [answer]', 'four', '1', '', '3'],
                'help' => 'One short correct answer. Write [answer] once in the question, where the box to type in should appear; if you leave it out, the box is put at the end of the question. Capital letters do not matter. Points are whole numbers.',
            ],
            'extended' => [
                'label' => 'Extended text (a long written answer, marked by hand)', 'quest' => 'extended_text',
                'columns' => ['Category (Optional)', 'Question', 'Points', 'Difficulty (1-5)'],
                'required' => ['question'],
                'example' => ['', 'Example: Describe how you would welcome a new colleague.', '5', '3'],
                'help' => 'The learner writes a free answer; you give the points afterwards. Points are whole numbers.',
            ],
            'upload' => [
                'label' => 'Upload file (the learner uploads a document)', 'quest' => 'upload',
                'columns' => ['Category (Optional)', 'Question', 'Points', 'Difficulty (1-5)'],
                'required' => ['question'],
                'example' => ['', 'Example: Upload your signed code of conduct.', '5', '3'],
                'help' => 'The learner uploads a file; you give the points afterwards. Points are whole numbers.',
            ],
            'title' => [
                'label' => 'Title (a heading between questions)', 'quest' => 'title',
                'columns' => ['Title'],
                'required' => ['title'],
                'example' => ['Example: Part 1 - Safety rules'],
                'help' => 'Only a heading; it is not a question and has no points.',
            ],
        ];
    }

    /** the template of a type as CSV text (UTF-8 with a mark so that Excel shows every letter right) */
    public static function template(string $type): string
    {
        $types = self::types();
        if (!isset($types[$type])) {
            return '';
        }
        $out = fopen('php://temp', 'w+');
        fputcsv($out, $types[$type]['columns'], ',', '"', '\\');
        fputcsv($out, $types[$type]['example'], ',', '"', '\\');
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return "\xEF\xBB\xBF" . str_replace("\r\n", "\n", $csv);
    }

    /**
     * @param string $path      the uploaded file
     * @param string $extension 'csv' or 'xlsx'
     * @param string $type      a key of types()
     * @param int    $idTest    the test the questions are added to (0 = the question bank)
     */
    public function import(string $path, string $extension, string $type, int $idTest, bool $autocreateCategories = true): array
    {
        $types = self::types();
        if (!isset($types[$type])) {
            return ['error' => 'Choose the type of the questions in the file.'];
        }
        try {
            $rows = $extension === 'xlsx' ? $this->readXlsx($path) : $this->readCsv($path);
        } catch (\Throwable $e) {
            return ['error' => $e->getMessage()];
        }
        if (count($rows) < 1) {
            return ['error' => 'The file is empty.'];
        }

        $header = $this->headerMap(array_shift($rows));
        foreach ($types[$type]['required'] as $need) {
            if (!isset($header[$need])) {
                return ['error' => 'The file does not match the template of this question type: the column "' . ucfirst($need) . '" is missing. Download the template and use its first row as it is.'];
            }
        }
        if (count($rows) > self::MAX_ROWS) {
            return ['error' => 'A file can hold up to ' . self::MAX_ROWS . ' questions. This one has ' . count($rows) . '. Split it and upload it in parts.'];
        }

        $result = ['added' => 0, 'failed' => [], 'examples' => 0];
        $categories = [];
        foreach ($rows as $i => $cells) {
            $number = $i + 2;   // the row number as the spreadsheet shows it (the header is row 1)
            if ($this->emptyRow($cells)) {
                continue;
            }
            $get = function (string $name) use ($header, $cells): string {
                return isset($header[$name]) ? trim((string)($cells[$header[$name]] ?? '')) : '';
            };
            $main = $type === 'title' ? $get('title') : $get('question');
            if (stripos($main, 'example:') === 0) {
                ++$result['examples'];
                continue;
            }
            try {
                $one = $this->parseRow($type, $get);
                $category = 0;
                if ($type !== 'title' && $get('category') !== '') {
                    $key = mb_strtolower($get('category'), 'UTF-8');
                    if (!isset($categories[$key])) {
                        $categories[$key] = $this->categoryId($get('category'), $autocreateCategories);
                    }
                    $category = $categories[$key];
                }
                $this->write($type, $one, $idTest, $category);
                ++$result['added'];
            } catch (\InvalidArgumentException $e) {
                $result['failed'][] = ['row' => $number, 'reason' => $e->getMessage()];
            } catch (\Throwable $e) {
                error_log('Question sheet import, row ' . $number . ': ' . $e->getMessage());
                $result['failed'][] = ['row' => $number, 'reason' => 'The question could not be saved.'];
            }
        }

        return $result;
    }

    // ---------------------------------------------------------------- reading the file

    private function readCsv(string $path): array
    {
        $text = (string)file_get_contents($path);
        if ($text === '') {
            return [];
        }
        if (substr($text, 0, 3) === "\xEF\xBB\xBF") {
            $text = substr($text, 3);
        }
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');   // Excel's plain "CSV" on Windows
        }
        // Excel in some countries writes ; between the cells
        $firstLine = strtok($text, "\n");
        $delimiter = substr_count((string)$firstLine, ';') > substr_count((string)$firstLine, ',') ? ';' : ',';
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, $text);
        rewind($stream);
        $rows = [];
        while (($data = fgetcsv($stream, 0, $delimiter, '"', '\\')) !== false) {
            $rows[] = $data;
        }
        fclose($stream);

        return $rows;
    }

    /** the first sheet of an .xlsx file, as rows of text (read with ZipArchive; no extra library) */
    private function readXlsx(string $path): array
    {
        if (!class_exists('ZipArchive')) {
            throw new \RuntimeException('Excel files cannot be read on this server. Save the sheet as CSV and upload that.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('This is not a valid Excel file.');
        }
        try {
            $strings = [];
            $shared = $zip->getFromName('xl/sharedStrings.xml');
            if ($shared !== false) {
                $xml = simplexml_load_string($shared, 'SimpleXMLElement', LIBXML_NONET);
                if ($xml !== false) {
                    foreach ($xml->si as $si) {
                        $t = '';
                        if (isset($si->t)) {
                            $t = (string)$si->t;
                        } else {
                            foreach ($si->r as $run) {
                                $t .= (string)$run->t;
                            }
                        }
                        $strings[] = $t;
                    }
                }
            }
            $sheetName = $this->firstSheetPath($zip);
            $sheet = $zip->getFromName($sheetName);
            if ($sheet === false) {
                throw new \RuntimeException('This Excel file has no sheet to read.');
            }
            $xml = simplexml_load_string($sheet, 'SimpleXMLElement', LIBXML_NONET);
            if ($xml === false) {
                throw new \RuntimeException('This Excel file could not be read.');
            }
            $rows = [];
            foreach ($xml->sheetData->row as $row) {
                $line = [];
                foreach ($row->c as $c) {
                    $column = $this->columnIndex((string)$c['r']);
                    $kind = (string)$c['t'];
                    if ($kind === 's') {
                        $value = $strings[(int)$c->v] ?? '';
                    } elseif ($kind === 'inlineStr') {
                        $value = isset($c->is->t) ? (string)$c->is->t : '';
                        if ($value === '' && isset($c->is->r)) {
                            foreach ($c->is->r as $run) {
                                $value .= (string)$run->t;
                            }
                        }
                    } else {
                        $value = (string)$c->v;
                    }
                    $line[$column] = $value;
                }
                if ($line) {
                    $filled = array_fill(0, max(array_keys($line)) + 1, '');
                    foreach ($line as $k => $v) {
                        $filled[$k] = $v;
                    }
                    $line = $filled;
                }
                $rows[(int)$row['r'] - 1] = $line;
            }
            if (!$rows) {
                return [];
            }
            $last = max(array_keys($rows));
            $out = [];
            for ($n = 0; $n <= $last; ++$n) {
                $out[] = $rows[$n] ?? [];
            }

            return $out;
        } finally {
            $zip->close();
        }
    }

    private function firstSheetPath(\ZipArchive $zip): string
    {
        $book = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($book !== false && $rels !== false) {
            $b = simplexml_load_string($book, 'SimpleXMLElement', LIBXML_NONET);
            $r = simplexml_load_string($rels, 'SimpleXMLElement', LIBXML_NONET);
            if ($b !== false && $r !== false && isset($b->sheets->sheet[0])) {
                $attrs = $b->sheets->sheet[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                $id = (string)($attrs['id'] ?? '');
                foreach ($r->Relationship as $rel) {
                    if ((string)$rel['Id'] === $id) {
                        $target = ltrim((string)$rel['Target'], '/');

                        return strpos($target, 'xl/') === 0 ? $target : 'xl/' . $target;
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private function columnIndex(string $ref): int
    {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($ref));
        $n = 0;
        for ($i = 0, $l = strlen($letters); $i < $l; ++$i) {
            $n = $n * 26 + (ord($letters[$i]) - 64);
        }

        return max(0, $n - 1);
    }

    /** "Wrong Answer 1", "Shuffle Answers (Y/N)" ... -> a plain lower-case key, mapped to the column number */
    private function headerMap(array $cells): array
    {
        $map = [];
        foreach ($cells as $index => $name) {
            $key = mb_strtolower(trim((string)$name), 'UTF-8');
            $key = preg_replace('/\s*\([^)]*\)/', '', $key);
            $key = trim(preg_replace('/\s+/', ' ', $key));
            if ($key !== '' && !isset($map[$key])) {
                $map[$key] = $index;
            }
        }

        return $map;
    }

    private function emptyRow(array $cells): bool
    {
        foreach ($cells as $c) {
            if (trim((string)$c) !== '') {
                return false;
            }
        }

        return true;
    }

    // ---------------------------------------------------------------- checking a row

    /** @throws \InvalidArgumentException with the reason, in words the administrator understands */
    private function parseRow(string $type, callable $get): array
    {
        if ($type === 'title') {
            if ($get('title') === '') {
                throw new \InvalidArgumentException('The title is empty.');
            }

            return ['text' => $get('title')];
        }
        if ($get('question') === '') {
            throw new \InvalidArgumentException('The question is empty.');
        }
        $one = ['text' => $get('question'), 'difficult' => $this->difficulty($get('difficulty'))];
        $yes = function (string $v): bool {
            return in_array(strtolower($v), ['y', 'yes', '1', 'true'], true);
        };

        switch ($type) {
            case 'single':
            case 'inline':
                if ($get('correct answer') === '') {
                    throw new \InvalidArgumentException('The correct answer is empty.');
                }
                $wrong = [];
                for ($i = 1; $i <= 5; ++$i) {
                    if ($get('wrong answer ' . $i) !== '') {
                        $wrong[] = $get('wrong answer ' . $i);
                    }
                }
                if (!$wrong) {
                    throw new \InvalidArgumentException('Give at least one wrong answer.');
                }
                if ($type === 'inline' && substr_count($get('question'), '[answer]') !== 1) {
                    throw new \InvalidArgumentException('The question must contain [answer] exactly once, where the learner chooses.');
                }
                $one['points'] = $this->number($get('points'), 1.0, 'Points');
                $one['shuffle'] = $yes($get('shuffle answers'));
                $one['correct'] = $get('correct answer');
                $one['wrong'] = $wrong;
                $one['fb_correct'] = $get('feedback for correct answer');
                $one['fb_wrong'] = $get('feedback for wrong answers');
                break;

            case 'multiple':
                $answers = [];
                for ($i = 1; $i <= 6; ++$i) {
                    $answers[$i] = $get('answer ' . $i);
                }
                if (count(array_filter($answers, 'strlen')) < 2) {
                    throw new \InvalidArgumentException('Give at least two answers.');
                }
                $correct = [];
                foreach (preg_split('/[\s,;]+/', $get('correct answers'), -1, PREG_SPLIT_NO_EMPTY) as $n) {
                    if (!ctype_digit($n) || (int)$n < 1 || (int)$n > 6 || $answers[(int)$n] === '') {
                        throw new \InvalidArgumentException('"Correct Answers" must list the numbers of filled answers, for example 1,3 (found "' . $n . '").');
                    }
                    $correct[(int)$n] = true;
                }
                if (!$correct) {
                    throw new \InvalidArgumentException('Say which answers are correct, for example 1,3.');
                }
                $one['answers'] = array_filter($answers, 'strlen');
                $one['correct'] = $correct;
                $one['shuffle'] = $yes($get('shuffle answers'));
                $one['points'] = $this->number($get('points for each correct answer'), 1.0, 'Points for Each Correct Answer');
                $one['penalty'] = $this->number($get('penalty for each wrong answer'), 0.0, 'Penalty for Each Wrong Answer');
                break;

            case 'association':
                $pairs = [];
                for ($i = 1; $i <= 6; ++$i) {
                    $l = $get('left ' . $i);
                    $r = $get('right ' . $i);
                    if ($l === '' && $r === '') {
                        continue;
                    }
                    if ($l === '' || $r === '') {
                        throw new \InvalidArgumentException('Pair ' . $i . ' needs both a Left and a Right item.');
                    }
                    $pairs[] = [$l, $r];
                }
                if (count($pairs) < 2) {
                    throw new \InvalidArgumentException('Give at least two pairs.');
                }
                $one['pairs'] = $pairs;
                $one['shuffle'] = $yes($get('shuffle'));
                $one['points'] = $this->number($get('points for each pair'), 1.0, 'Points for Each Pair');
                break;

            case 'text':
                if ($get('correct answer') === '') {
                    throw new \InvalidArgumentException('The correct answer is empty.');
                }
                // the test shows the box to type in only where [answer] stands in the question: once, and put at the end when the file has none
                $places = substr_count($get('question'), '[answer]');
                if ($places > 1) {
                    throw new \InvalidArgumentException('The question must contain [answer] only once, where the learner types.');
                }
                if ($places === 0) {
                    $one['text'] = rtrim($one['text']) . ' [answer]';
                }
                $one['correct'] = $get('correct answer');
                $one['points'] = $this->number($get('points'), 1.0, 'Points');
                $one['fb_correct'] = $get('feedback');
                break;

            case 'extended':
            case 'upload':
                $one['points'] = $this->number($get('points'), 1.0, 'Points');
                break;
        }

        return $one;
    }

    private function number(string $value, float $default, string $column): float
    {
        if ($value === '') {
            return $default;
        }
        $value = str_replace(',', '.', $value);
        // the LMS keeps a score as a whole number (the column has no decimals), so a half point would be lost silently
        if (!is_numeric($value) || (float)$value < 0 || (float)$value != floor((float)$value)) {
            throw new \InvalidArgumentException('"' . $column . '" must be a whole number, 0 or more (found "' . $value . '").');
        }

        return (float)$value;
    }

    private function difficulty(string $value): int
    {
        if ($value === '') {
            return 3;
        }
        if (!ctype_digit($value) || (int)$value < 1 || (int)$value > 5) {
            throw new \InvalidArgumentException('"Difficulty" must be a number from 1 to 5 (found "' . $value . '").');
        }

        return (int)$value;
    }

    // ---------------------------------------------------------------- writing

    private function write(string $type, array $one, int $idTest, int $category): void
    {
        $quest = self::types()[$type]['quest'];
        $id = $this->insertQuestion($quest, $one, $idTest, $category, in_array($type, ['single', 'multiple', 'association', 'inline'], true) ? (int)$one['shuffle'] : null);

        try {
            switch ($type) {
                case 'single':
                case 'inline':
                    $this->answer($id, 1, $one['correct'], $one['fb_correct'] ?? '', $one['points'], 0);
                    foreach ($one['wrong'] as $w) {
                        $this->answer($id, 0, $w, $one['fb_wrong'] ?? '', 0, 0);
                    }
                    break;
                case 'multiple':
                    foreach ($one['answers'] as $n => $text) {
                        $isCorrect = isset($one['correct'][$n]);
                        $this->answer($id, $isCorrect ? 1 : 0, $text, '', $isCorrect ? $one['points'] : 0, $isCorrect ? 0 : $one['penalty']);
                    }
                    break;
                case 'association':
                    $rightIds = [];
                    foreach ($one['pairs'] as [$l, $r]) {
                        $this->run('INSERT INTO %lms_testquestanswer_associate (idQuest, answer) VALUES (' . $id . ", '" . sql_escape_string($this->html($r)) . "')");
                        $rightIds[] = $this->lastId();
                    }
                    foreach ($one['pairs'] as $index => [$l, $r]) {
                        $this->run('INSERT INTO %lms_testquestanswer (idQuest, is_correct, answer, comment, score_correct, score_incorrect) VALUES ('
                            . $id . ', ' . $rightIds[$index] . ", '" . sql_escape_string($this->html($l)) . "', '', " . $one['points'] . ', 0)');
                    }
                    break;
                case 'text':
                    $this->run('INSERT INTO %lms_testquestanswer (idQuest, is_correct, answer, comment, score_correct, score_incorrect) VALUES ('
                        . $id . ", 1, '" . sql_escape_string(mb_strtolower($one['correct'], 'UTF-8')) . "', '" . sql_escape_string($one['fb_correct'] ?? '') . "', " . $one['points'] . ', 0)');
                    break;
                case 'extended':
                case 'upload':
                    $this->run('INSERT INTO %lms_testquestanswer (idQuest, score_correct, is_correct) VALUES (' . $id . ', ' . $one['points'] . ', 1)');
                    break;
            }
        } catch (\Throwable $e) {
            // never leave a question without its answers
            sql_query('DELETE FROM %lms_testquestanswer_associate WHERE idQuest = ' . $id);
            sql_query('DELETE FROM %lms_testquestanswer WHERE idQuest = ' . $id);
            sql_query('DELETE FROM %lms_testquest WHERE idQuest = ' . $id);
            throw $e;
        }
    }

    private function insertQuestion(string $quest, array $one, int $idTest, int $category, ?int $shuffle): int
    {
        [$maxSequence, $maxPage] = $this->position($idTest);
        $page = $this->pageForNext($idTest, $maxSequence, $maxPage);
        $text = "'" . sql_escape_string($this->html($one['text'])) . "'";
        if ($quest === 'title') {
            $this->run('INSERT INTO %lms_testquest (idTest, type_quest, title_quest, sequence, page, difficult) VALUES ('
                . $idTest . ", 'title', " . $text . ', ' . ($maxSequence + 1) . ', ' . $page . ', 3)');
        } else {
            $this->run('INSERT INTO %lms_testquest (idTest, idCategory, type_quest, title_quest, difficult, time_assigned, sequence, page'
                . ($shuffle === null ? '' : ', shuffle') . ') VALUES ('
                . $idTest . ', ' . $category . ", '" . $quest . "', " . $text . ', ' . (int)$one['difficult'] . ', 0, ' . ($maxSequence + 1) . ', ' . $page
                . ($shuffle === null ? '' : ', ' . $shuffle) . ')');
        }
        $id = $this->lastId();
        if ($id <= 0) {
            throw new \RuntimeException('no question id');
        }

        return $id;
    }

    private function answer(int $id, int $isCorrect, string $text, string $comment, float $scoreCorrect, float $scoreIncorrect): void
    {
        $this->run('INSERT INTO %lms_testquestanswer (idQuest, is_correct, answer, comment, score_correct, score_incorrect) VALUES ('
            . $id . ', ' . $isCorrect . ", '" . sql_escape_string($this->html($text)) . "', '" . sql_escape_string($this->html($comment)) . "', " . $scoreCorrect . ', ' . $scoreIncorrect . ')');
    }

    /** as the question screens do: the next number, on the page of the last question (a new page after a page break) */
    private function position(int $idTest): array
    {
        $re = sql_query('SELECT MAX(sequence), MAX(page) FROM %lms_testquest WHERE idTest = ' . $idTest);
        $row = $re ? sql_fetch_row($re) : [0, 0];

        return [(int)($row[0] ?? 0), (int)($row[1] ?? 0)];
    }

    private function pageForNext(int $idTest, int $maxSequence, int $maxPage): int
    {
        if ($maxPage <= 0) {
            return 1;
        }
        $re = sql_query("SELECT type_quest FROM %lms_testquest WHERE sequence = " . $maxSequence . ' AND idTest = ' . $idTest);
        $row = $re ? sql_fetch_row($re) : null;

        return ($row && $row[0] === 'break_page') ? $maxPage + 1 : $maxPage;
    }

    private function categoryId(string $name, bool $create): int
    {
        $author = $this->currentUser();
        $re = sql_query("SELECT idCategory FROM %lms_quest_category WHERE name = '" . sql_escape_string($name) . "' AND ( author = 0 OR author = " . $author . ' )');
        $row = $re ? sql_fetch_row($re) : null;
        if ($row) {
            return (int)$row[0];
        }
        if (!$create) {
            return 0;
        }
        $this->run("INSERT INTO %lms_quest_category (name, author) VALUES ('" . sql_escape_string($name) . "', 0)");

        return $this->lastId();
    }

    /** the text as the LMS's editor stores it: HTML-safe, quotation marks as they are, line breaks kept */
    private function html(string $text): string
    {
        return nl2br(htmlspecialchars(trim($text), ENT_NOQUOTES, 'UTF-8'), false);
    }

    private function currentUser(): int
    {
        if (class_exists('\Tangerine365\lib\Tangerine365User', false)) {
            try {
                return (int)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
            } catch (\Throwable $e) {
                return 0;
            }
        }

        return 0;
    }

    private function run(string $sql): void
    {
        if (!sql_query($sql)) {
            throw new \RuntimeException('query failed');
        }
    }

    private function lastId(): int
    {
        $re = sql_query('SELECT LAST_INSERT_ID()');
        $row = $re ? sql_fetch_row($re) : null;

        return (int)($row[0] ?? 0);
    }
}
