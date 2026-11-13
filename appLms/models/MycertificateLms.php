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

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate.php');
require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate_date.php');

class MycertificateLms extends Model
{
    protected $certificate;

    public $id_user;

    protected $aggrCertsArr;

    public function __construct($id_user)
    {
        $this->id_user = (int) $id_user;
        $this->certificate = new Certificate();
        parent::__construct();
    }

    /** the buttons that put a certificate on LinkedIn (the profile form and a post) and copy the link where anyone can check it */
    protected function shareButtons(int $idCourse, int $idCertificate, string $certificateName, string $issued): string
    {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate_share.php');
        try {
            $code = CertificateShare::code((int)$this->id_user, $idCourse, $idCertificate);
        } catch (\Throwable $e) {
            return '';
        }
        $e = static function ($v): string {
            return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        };
        $verify = CertificateShare::verifyUrl($code);

        return '<div class="cert-actions cert-share">'
            . '<a class="cert-btn cert-btn--share" target="_blank" rel="noopener" href="' . $e(CertificateShare::addToProfileUrl($certificateName, $code, $issued)) . '" title="' . $e(Lang::t('_CERT_LINKEDIN_PROFILE_HINT', 'certificate')) . '"><svg viewBox="0 0 24 24" width="17" height="17" fill="currentColor" aria-hidden="true"><path d="M20.45 20.45h-3.56v-5.57c0-1.33-.03-3.04-1.85-3.04-1.86 0-2.14 1.45-2.14 2.94v5.67H9.34V9h3.41v1.56h.05c.48-.9 1.64-1.85 3.37-1.85 3.6 0 4.27 2.37 4.27 5.46v6.28zM5.34 7.43a2.06 2.06 0 1 1 0-4.12 2.06 2.06 0 0 1 0 4.12zM7.12 20.45H3.56V9h3.56v11.45zM22.22 0H1.77C.79 0 0 .77 0 1.73v20.54C0 23.23.79 24 1.77 24h20.45c.98 0 1.78-.77 1.78-1.73V1.73C24 .77 23.2 0 22.22 0z"/></svg> ' . $e(Lang::t('_CERT_ADD_TO_LINKEDIN', 'certificate')) . '</a>'
            . '<a class="cert-btn cert-btn--share" target="_blank" rel="noopener" href="' . $e(CertificateShare::shareUrl($code)) . '" title="' . $e(Lang::t('_CERT_LINKEDIN_POST_HINT', 'certificate')) . '"><i data-lucide="share-2"></i> ' . $e(Lang::t('_CERT_SHARE_POST', 'certificate')) . '</a>'
            . '<button type="button" class="cert-btn cert-btn--share" data-copy="' . $e($verify) . '" onclick="navigator.clipboard.writeText(this.dataset.copy); this.title=\'OK\';" title="' . $e(Lang::t('_CERT_COPY_LINK_HINT', 'certificate')) . '"><i data-lucide="link"></i> ' . $e(Lang::t('_CERT_COPY_LINK', 'certificate')) . '</button>'
            . '</div>';
    }
    public function loadMyCertificates($pagination = false, $count = false)
    {
        $startIndex = Tangerine365\lib\Get::req('startIndex', DOTY_INT, 0);
        $results = Tangerine365\lib\Get::req('results', DOTY_INT, Tangerine365\lib\Get::sett('visuItem', 25));
        $sort = Tangerine365\lib\Get::req('sort', DOTY_MIXED, 'on_date');
        $dir = Tangerine365\lib\Get::req('dir', DOTY_MIXED, 'desc');

        $filter = ['id_user' => $this->id_user];
        // the paged feed sorts the whole (filtered) list and then takes the page: getAssignment() used to cut the page
        // first, so a sort only reordered the rows already on screen. One user's certificates are a short list.
        $page = $pagination ? ['start' => (int) $pagination['startIndex'], 'length' => (int) $pagination['rowsPerPage']] : null;
        if ($pagination && !$count) {
            $pagination['startIndex'] = 0;
            $pagination['rowsPerPage'] = PHP_INT_MAX;
        }
        $myCertificates = $this->certificate->getAssignment($filter, $pagination, $count);

        if ($count) {
            return $myCertificates;
        }

        $data = [];
        foreach ($myCertificates as $cert) {
            if ($this->certificate->certificateAvailableForUser($cert['id_certificate'], $cert['id_course'], $this->id_user)) {

                $download = '';
                if(isset($cert['on_date']) && !empty($cert['on_date'])){
                    $download = '<div class="cert-actions">
                                      <button type="button" class="cert-btn" onclick="download_certificate(' . $this->id_user . ',' . $cert['id_course'] . ',' . $cert['id_certificate'] . ',\'pdf\');">
                                        <i data-lucide="file-text"></i> PDF
                                      </button>
                                      <button type="button" class="cert-btn" onclick="download_certificate(' . $this->id_user . ',' . $cert['id_course'] . ',' . $cert['id_certificate'] . ',\'png\');">
                                        <i data-lucide="image"></i> PNG
                                      </button>
                                    </div>' . $this->shareButtons((int)$cert['id_course'], (int)$cert['id_certificate'], (string)$cert['cert_name'], (string)$cert['on_date']);
                }
                else{
                    $download = '<a class="forma-button" id="pdf_download" href="?r=mycertificate/'
                        . 'generateCert&id_certificate=' . $cert['id_certificate'] . '&id_course=' . $cert['id_course'] . '" '
                        . ' title="' . Lang::t('_GENERATE', 'certificate') . '"><i data-lucide="file-text"></i>'
                        . Lang::t('_GENERATE', 'certificate') . '</a>';
                }
                // an empty completion date is shown as nothing, never as 1970; the time is in 24 hours
                $date_complete = CertificateDate::format($cert['date_complete']);
                $data[] = [
                    // not issued yet: 1Gov shows no date ("Not issued yet") instead of today's date; other instances unchanged
                    'on_date' => (!empty($cert['on_date'])) ? substr($cert['on_date'], 0, 10) : (use1GovBranding() ? '' : date('Y-m-d')),
                    'code' => $cert['code'],
                    'course_name' => $cert['course_name'],
                    'cert_name' => $cert['cert_name'],
                    'date_complete' => $date_complete,
                    'download' => $download,
                ];
            }
        }

        if ($order = isset($_REQUEST['order']) ? $_REQUEST['order'] : null) {
            $sort_index = $order[0]['column'];

            // the sortable columns of the table (mycertificate/show.php), by DataTables column index; the old lookup
            // compared the index with the names (in_array), so every sort fell back to the date
            $fields = [
                'on_date',
                'code',
                'course_name',
                'cert_name',
                'date_complete',
            ];

            $sort = $fields[(int) $sort_index] ?? $fields[0];
            $dir = (($order[0]['dir'] ?? '') === 'asc') ? 'asc' : 'desc';
        }


        usort($data, function ($a, $b) use ($sort, $dir) {
            return $dir == 'desc' ? strcmp($b[$sort], $a[$sort]) : strcmp($a[$sort], $b[$sort]);
        });

        if ($page) {
            // the requested page (DataTables start/length) of the sorted list
            return array_map('array_values', array_slice($data, max(0, $page['start']), $page['length'] > 0 ? $page['length'] : null));
        }

        $data_to_display = [];
        for ($i = $startIndex; $i < ($startIndex + $results) && $i < count($data); ++$i) {
            $data_to_display[] = array_values($data[$i]);
        }

        return $data_to_display;
    }

    public function countMyCertificates()
    {
        $filter = ['id_user' => $this->id_user];

        return $this->certificate->countAssignment($filter);
    }

    /**
     * In this funct. we need to select all the aggr. certs that has been released or not.
     * The cert. has been released -> there's an entry in the aggr. certs. assignment with the user and id cert.
     *
     * From the user, get all assoc. -> from all assoc, get ids of cert. distinct
     * from the id cert., get all courses and see if they are completed
     *
     *
     * Return an array of all certs available
     */
    public function getMyMetaCertificates()
    {
        $q = "SELECT
                c.id_certificate,
                aca.idAssociation,
                c.code,
                c.name,
                CASE WHEN aca.on_date IS NOT NULL THEN DATE_FORMAT(aca.on_date, '%Y/%m/%d') ELSE '' END AS 'on_date',
                aca.cert_file,
                '' as 'course_name',
                cp.path_name
            FROM %lms_certificate AS c
            INNER JOIN %lms_aggregated_cert_assign aca ON c.id_certificate = aca.idCertificate
            INNER JOIN %lms_aggregated_cert_coursepath acc ON aca.idAssociation = acc.idAssociation AND acc.idUser = acc.idUser
            INNER JOIN %lms_coursepath cp ON acc.idCoursePath = cp.id_path
            WHERE aca.idUser = " . (int) $this->id_user;

        $rs = sql_query($q);
        $currentIdCert = 0;
        $index = 0;
        $arrAggregatedCerts = [];
        foreach ($rs as $row) {
            if ($currentIdCert !== $row['id_certificate']) {
                $arrAggregatedCerts[$index] = $row;
                ++$index;
            } else {
                $arrAggregatedCerts[$index - 1]['path_name'] = $arrAggregatedCerts[$index - 1]['path_name'] . ' | ' . $row['path_name'];
            }
            $currentIdCert = $row['id_certificate'];
        }
        $userId = $this->id_user;
        $q = getQuery("MycertificateLms", "getMyMetaCertificates", ['userId' => $userId]);
        $rs = sql_query($q);
        $currentIdCert = 0;
        foreach ($rs as $row) {
            if (!$row['completed'] && empty($row['cert_file'])) {
                continue;
            }
            if ($currentIdCert != $row['id_certificate']) {
                $arrAggregatedCerts[$index] = $row;
                ++$index;
            } else {
                $arrAggregatedCerts[$index - 1]['course_name'] = $arrAggregatedCerts[$index - 1]['course_name'] . ' | ' . $row['course_name'];
            }
            $currentIdCert = $row['id_certificate'];
        }

        return $arrAggregatedCerts;
    }

    public function countAggrCertsToRelease()
    {
        $r = sql_fetch_row(
            sql_query('SELECT count(*) as tot from %lms_aggregated_cert_assign where idUser =' . $this->id_user . ' AND cert_file = \'\'')
        );

        return $r[0];
    }

    public function countMyMetaCertificates()
    {
        $r = sql_fetch_row(sql_query('SELECT count(*) as tot from %lms_aggregated_cert_assign where idUser =' . $this->id_user));

        return $r[0];
    }

    public function countMyMetaCertsReleased()
    {
        $r = sql_fetch_row(
            sql_query('SELECT count(*) as tot from %lms_aggregated_cert_assign where idUser =' . $this->id_user . ' AND cert_file <> \'\'')
        );

        return $r[0];
    }
}
