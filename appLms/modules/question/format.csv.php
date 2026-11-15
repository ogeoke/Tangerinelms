<?php

class qformat_csv
{
    private $csvFile;

    public function __construct($csvFile = null)
    {
        $this->csvFile = $csvFile;
    }


    public function readQuestions()
    {
        $output = [];

        try {
            $handle = fopen($this->csvFile, "r");

            if ($handle === false) {
                throw new \Exception("Unable to open the file: " . $this->csvFile);
            }

            fgetcsv($handle); // Skip the header row

            while (($data = fgetcsv($handle, 10000, ",")) !== false) {
                $data = array_pad($data, 8, '');   // a row with fewer cells than the template has
                if (trim((string) $data[1]) === '') {
                    continue;   // an empty row, or a row without a question
                }
                list($category, $question, $correct, $wrong1, $wrong2, $wrong3, $wrong4, $shuffleAnswer) = $data;
                $output = array_merge($output, $this->formatQuestion($category, $question, $correct, [$wrong1, $wrong2, $wrong3, $wrong4], $shuffleAnswer));
            }

            fclose($handle);
        } catch (\Throwable $e) {
            error_log("Error reading CSV file: " . $e->getMessage());

            return [
                'error' => true,
                'message' => 'There was an issue processing the CSV file. Please check the file and try again.',
            ];
        }

        return $output;
    }


    /** a text of a cell as GIFT holds it: the characters GIFT reads as its own (\ ~ = # { } :) written with a backslash, a line break as \n */
    private function gift($text)
    {
        $text = trim((string) $text);
        $text = str_replace(['\\', '~', '=', '#', '{', '}', ':'], ['\\\\', '\\~', '\\=', '\\#', '\\{', '\\}', '\\:'], $text);

        return preg_replace('/\r\n|\r|\n/', '\\n', $text);
    }

    private function formatQuestion($category, $question, $correct, $wrongAnswers, $shuffleAnswer)
    {
        $gift = [];

        if (trim((string) $category) !== '') {
            $gift[] = "\$CATEGORY:" . trim($category) . "\n";
        }

        $title = $this->gift($question);
        $gift[] = "::" . $title . "::" . $title . "{\n";

        $answers = [["answer" => $correct, "correct" => true]];
        foreach ($wrongAnswers as $wrong) {
            if (trim((string) $wrong) !== '') {
                $answers[] = ["answer" => $wrong, "correct" => false];
            }
        }
        if (strtolower(trim((string) $shuffleAnswer)) === 'y') {
            shuffle($answers);
        }
        foreach ($answers as $ans) {
            $gift[] = "\t" . ($ans["correct"] ? "=" : "~") . $this->gift($ans["answer"]) . "\n";
        }

        $gift[] = "}\n";
        $gift[] = "\n";

        return $gift;
    }

    public function convert()
    {
        $handle = fopen($this->csvFile, "r");
        $output = "";

        if ($handle !== false) {
            fgetcsv($handle);

            while (($data = fgetcsv($handle, 10000, ",")) !== false) {
                $data = array_pad($data, 8, '');
                if (trim((string) $data[1]) === '') {
                    continue;
                }
                list($category, $question, $correct, $wrong1, $wrong2, $wrong3, $wrong4, $shuffleAnswer) = $data;
                $output .= $this->formatGIFT($category, $question, $correct, [$wrong1, $wrong2, $wrong3, $wrong4], $shuffleAnswer);
            }
            fclose($handle);
        }

        return $output;
    }

    private function formatGIFT($category, $question, $correct, $wrongAnswers, $shuffleAnswer)
    {
        return implode('', $this->formatQuestion($category, $question, $correct, $wrongAnswers, $shuffleAnswer));
    }

    public function downloadGIFT()
    {
        $giftContent = $this->convert();
        $filename = "questions_export.gift";

        header('Content-Type: text/plain');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($giftContent));

        echo $giftContent;
        exit;
    }


    public function writeQuestions($questions)
    {
        require_once _lms_ . '/lib/lib.quest_bank.php';
        $qb_man = new QuestBankMan();
        $output = fopen("php://temp", "r+");

        fputcsv($output, [
            "Category (Optional)",
            "Question",
            "Correct Answer",
            "Wrong Answer 1",
            "Wrong Answer 2",
            "Wrong Answer 3",
            "Wrong Answer 4",
            "Shuffle Answers"
        ]);

        foreach ($questions as $id_quest => $type_quest) {
            if ($type_quest == 'choice') {
                $oQuest = $qb_man->instanceQuestType($id_quest, $type_quest);
                if ($oQuest) {
                    $question = $oQuest->exportToRaw($id_quest);
                } else {
                    continue;
                }
            }

            $category = $question->id_category ?? "";
            $questionText = $question->quest_text ?? "";
            $shuffleAnswer = "Y";
            $correctAnswer = "";
            $wrongAnswers = [];

            foreach ($question->answers as $answer) {
                if (($answer->score_correct == 1) || ($answer->score_correct == 0 && $answer->is_correct == 1)) {
                    $correctAnswer = $answer->text;
                } else {
                    $wrongAnswers[] = $answer->text;
                }
            }

            while (count($wrongAnswers) < 4) {
                $wrongAnswers[] = "";
            }

            fputcsv($output, array_merge([$category, $questionText, $correctAnswer], array_slice($wrongAnswers, 0, 4), [$shuffleAnswer]));
        }

        rewind($output);
        $csvString = stream_get_contents($output);
        fclose($output);

        return $csvString;
    }
}
