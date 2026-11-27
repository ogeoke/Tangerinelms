<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

/**
 * Created by PhpStorm.
 * User: giuseppenucifora
 * Date: 11/12/2016
 * Time: 15:22.
 */
class ScormLms extends Model
{
    protected $idSource;

    protected $idUser;

    protected $passed;

    protected $notPassed;

    protected $notChecked;

    protected $average;

    protected $varianza;

    protected $maxScore;

    protected $minScore;

    protected $scoreRaw;

    protected $idTrack;

    /**
     * Did a learner pass a SCORM item, by the status the package saved now? "passed" says so and "failed" says no. A package that finishes with
     * "completed" and a score is judged by that score when there is a pass mark (the one of the grade book, or the one written in the package).
     * Anything else ("incomplete", "browsed", "not attempted") is not a pass: a learner who pressed Restart in the package, or has not finished, is
     * not counted as passed, whatever happened before. Without a pass mark only "passed" counts.
     *
     * @param string|null $lessonStatus cmi.core.lesson_status as saved in the tracking
     * @param mixed       $score        cmi.core.score.raw
     * @param mixed       $threshold    the score needed, 0 or empty when there is none
     */
    public static function isPassed($lessonStatus, $score, $threshold): bool
    {
        $lessonStatus = strtolower(trim((string) $lessonStatus));
        if ($lessonStatus === 'passed') {
            return true;
        }

        return $lessonStatus === 'completed' && is_numeric($score) && (float) $threshold > 0 && (float) $score >= (float) $threshold;
    }

    public function __construct($id_source, $idUser = false, $requiredScore = null)
    {
        $this->idSource = $id_source;
        $this->idUser = $idUser;
        $this->passed = 0;
        $this->notPassed = 0;
        $this->average = 0;
        $this->varianza = 0;
        $this->maxScore = 0;
        $this->minScore = 0;

        // the pass mark: the one of the grade book row when it has one, else the one written in the package
        $threshold = (float) $requiredScore;
        if ($threshold <= 0) {
            [$mastery] = sql_fetch_row(sql_query('SELECT adlcp_masteryscore FROM ' . $GLOBALS['prefix_lms'] . "_scorm_items WHERE idscorm_item = '" . (int) $this->idSource . "'"));
            $threshold = is_numeric($mastery) ? (float) $mastery : 0.0;
        }

        $query_report = '
						SELECT *
						FROM ' . $GLOBALS['prefix_lms'] . "_scorm_tracking
						WHERE idscorm_item = '" . (int) $this->idSource . "'";

        if ($idUser) {
            $query_report .= " AND idUser = '" . (int) $this->idUser . "'";
        }

        $passed = 0;
        $total = 0;
        $media = 0;
        $varianza = 0;
        $votomassimo = 0;
        $votominimo = 9999;
        $result = sql_query($query_report);
        while ($report = sql_fetch_assoc($result)) {
            if ($report['score_raw'] != null) {
                if ($report['score_raw'] > $votomassimo) {
                    $votomassimo = $report['score_raw'];
                }
                if ($report['score_raw'] < $votominimo) {
                    $votominimo = $report['score_raw'];
                }

                $media = $media + $report['score_raw'];
                $total = $total + 1;

                if (self::isPassed($report['lesson_status'], $report['score_raw'], $threshold)) {
                    ++$passed;
                }
            }

            $this->idTrack = (isset($report['idscorm_tracking']) ? $report['idscorm_tracking'] : 0);
        }

        $media = ($total == 0 ? '0' : $media / $total);
        $result = sql_query($query_report);
        $var = 0;
        while ($report = sql_fetch_assoc($result)) {
            if ($report['score_raw'] != null) {
                $var = $var + pow($media - $report['score_raw'], 2);
                if ($this->idUser) {
                    $this->scoreRaw = $report['score_raw'];
                }
            } else {
                $this->scoreRaw = '-';
            }
        }
        $varianza = ($total == 0 ? '0' : floor($var / $total));

        if ($votominimo == 9999) {
            $votominimo = '';
        }

        $this->passed = $passed;
        $this->notPassed = $total - $passed;
        $this->notChecked = '-';
        $this->average = $media;
        $this->varianza = $varianza;
        $this->maxScore = $votomassimo;
        $this->minScore = $votominimo;
        parent::__construct();
    }

    /**
     * @return mixed
     */
    public function getIdSource()
    {
        return $this->idSource;
    }

    /**
     * @return mixed
     */
    public function getIdUser()
    {
        return $this->idUser;
    }

    /**
     * @return mixed
     */
    public function getPassed()
    {
        return $this->passed;
    }

    /**
     * @return mixed
     */
    public function getNotPassed()
    {
        return $this->notPassed;
    }

    /**
     * @return mixed
     */
    public function getNotChecked()
    {
        return $this->notChecked;
    }

    /**
     * @return float|int|string
     */
    public function getAverage()
    {
        return $this->average;
    }

    /**
     * @return mixed
     */
    public function getVarianza()
    {
        return $this->varianza;
    }

    /**
     * @return mixed
     */
    public function getMaxScore()
    {
        return $this->maxScore;
    }

    /**
     * @return mixed
     */
    public function getMinScore()
    {
        return $this->minScore;
    }

    /**
     * @return string
     */
    public function getScoreRaw()
    {
        return $this->scoreRaw;
    }

    /**
     * @return int
     */
    public function getIdTrack()
    {
        return $this->idTrack;
    }

    public function getHistory()
    {
        $query_report = 'SELECT * FROM ' . $GLOBALS['prefix_lms'] . "_scorm_tracking_history
						                    WHERE idscorm_tracking = '" . $this->idTrack . "'";

        //echo $query_report;
        $query = sql_query($query_report);
        $num = sql_num_rows($query);

        return $num;
    }
}
