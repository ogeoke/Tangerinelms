<?php

namespace Plugin\TalentMarketplace\Service;

use Plugin\TalentMarketplace\Repository\ApplicationRepository;
use Plugin\TalentMarketplace\Repository\ProfileRepository;

/**
 * The applicants of a vacancy as rows for a spreadsheet (CSV): name, user id, status, dates, the match at the time of applying and the statement. Never the
 * e-mail address, the phone, the CV or career interests. A cell that starts with = + - or @ is made harmless so a spreadsheet does not run it as a formula.
 */
class ApplicantExport
{
    public const HEADER = ['Vacancy', 'Employee', 'User id', 'Status', 'Applied on', 'Last change', 'Confirmed match %', 'Possible match %', 'Statement'];

    private $applications;
    private $profiles;

    public function __construct(?ApplicationRepository $applications = null, ?ProfileRepository $profiles = null)
    {
        $this->applications = $applications ?: new ApplicationRepository();
        $this->profiles = $profiles ?: new ProfileRepository();
    }

    /** @return array[] the header row and one row for each application */
    public function rows(array $vacancy): array
    {
        $rows = [self::HEADER];
        foreach ($this->applications->ofOpportunity($vacancy['id']) as $a) {
            $person = $this->profiles->person($a['id_user']);
            $snap = $a['snapshot'] ?? null;
            $events = $this->applications->events($a['id']);
            $last = $events ? end($events) : null;
            $rows[] = [
                $vacancy['title'],
                $person ? $person['name'] : '',
                $person ? $person['userid'] : '',
                Notifier::label($a['status']),
                substr((string)$a['applied_at'], 0, 10),
                $last ? substr((string)$last['created_at'], 0, 10) : '',
                $snap && $snap['confirmed'] !== null ? (int)$snap['confirmed'] : '',
                $snap && $snap['potential'] !== null ? (int)$snap['potential'] : '',
                (string)($a['motivation'] ?? ''),
            ];
        }

        return $rows;
    }

    /** the CSV text, with a byte order mark so a spreadsheet reads the accents */
    public static function csv(array $rows): string
    {
        $safe = static function ($v): string {
            $v = str_replace(["\r", "\n"], ' ', (string)$v);

            return $v !== '' && strpos('=+-@', $v[0]) !== false ? "'" . $v : $v;
        };
        $out = fopen('php://memory', 'w+');
        foreach ($rows as $row) {
            fputcsv($out, array_map($safe, $row));
        }
        rewind($out);
        $text = (string)stream_get_contents($out);
        fclose($out);

        return "\xEF\xBB\xBF" . $text;
    }
}
