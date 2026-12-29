<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once __DIR__ . '/learning.object.php';

/**
 * PDF learning object: an uploaded PDF (stored with the File objects, in pathlesson) shown with PDF.js 4 (addons/pdfjs,
 * ES modules imported by modules/pdf/pdf.js).
 * The author picks how it completes (completion_mode): opened, every page viewed, or completion_percent of the pages
 * viewed. Viewed pages are kept per learner in learning_pdf_track, so they add up across visits; the viewer reports
 * them to modname=pdf&op=progress, which decides the completion.
 */
class Learning_Pdf extends Learning_Object
{
    public const COMPLETION_MODES = ['all', 'percent', 'open'];

    public $back_url;

    public function __construct($id_resource = null, $environment = false)
    {
        parent::__construct($id_resource, $environment);
        $this->obj_type = 'pdf';
        if ($id_resource) {
            $row = self::row((int) $id_resource);
            if ($row) {
                $this->idAuthor = $row['author'];
                $this->title = $row['title'];
                $this->isPhysicalObject = true;
            }
        }
    }

    public static function row(int $id): ?array
    {
        $row = sql_fetch_assoc(sql_query('SELECT idPdf, author, title, description, path, completion_mode, completion_percent, allow_download'
            . ' FROM %lms_pdf WHERE idPdf = ' . $id));

        return $row ?: null;
    }

    public static function filesPath(): string
    {
        return '/' . _folder_lms_ . '/' . Tangerine365\lib\Get::sett('pathlesson');
    }

    public static function fileUrl(string $path): string
    {
        return fsMethod()
            ? Tangerine365\lib\Get::cfg('fsfilepath') . self::filesPath() . $path
            : Tangerine365\lib\Get::abs_path('base') . 'files' . self::filesPath() . rawurlencode($path);
    }

    /** The file name as uploaded, without the "course_random_time_" prefix it is stored under. */
    public static function displayName(string $path): string
    {
        return implode('_', array_slice(explode('_', $path), 3));
    }

    /**
     * The saved viewed pages plus this visit's ('0'/'1' per page). A different page count means the file changed:
     * only this visit's pages count then.
     */
    public static function mergePages(string $saved, string $visit): string
    {
        if (strlen($saved) !== strlen($visit)) {
            return $visit;
        }
        $out = '';
        for ($i = 0, $n = strlen($visit); $i < $n; ++$i) {
            $out .= ($saved[$i] === '1' || $visit[$i] === '1') ? '1' : '0';
        }

        return $out;
    }

    /**
     * Whether the viewed pages ('0'/'1' per page) meet the PDF's completion rule.
     */
    public static function meetsRule(array $row, string $pages): bool
    {
        $count = strlen($pages);
        $viewed = substr_count($pages, '1');
        switch ($row['completion_mode']) {
            case 'open':
                return true;
            case 'percent':
                return $count > 0 && $viewed * 100 >= $count * max(1, min(100, (int) $row['completion_percent']));
            default:
                return $count > 0 && $viewed === $count;
        }
    }

    /**
     * Sets the learner's status on this object, never taking a completed object back to attempted.
     */
    public static function setStatus(int $idReference, int $idUser, int $idResource, string $status): void
    {
        require_once _lms_ . '/class.module/track.pdf.php';
        list($exist, $idTrack) = Track_Pdf::getIdTrack($idReference, $idUser, $idResource, true);
        $ti = new Track_Pdf($exist ? (int) $idTrack : false);
        if (!$exist) {
            $ti->createTrack($idReference, $idTrack, $idUser, date('Y-m-d H:i:s'), $status, 'pdf');

            return;
        }
        $ti->setDate(date('Y-m-d H:i:s'));
        if (!in_array($ti->status, ['completed', 'passed'], true)) {
            $ti->status = $status;
        }
        $ti->update();
    }

    public function create($back_url)
    {
        $this->back_url = $back_url;
        \Tangerine365\lib\Tangerine365::removeErrors();
        require_once _lms_ . '/modules/pdf/pdf.php';
        pdfForm($back_url, 0);
    }

    public function edit($id, $back_url)
    {
        $this->id = $id;
        $this->back_url = $back_url;
        \Tangerine365\lib\Tangerine365::removeErrors();
        require_once _lms_ . '/modules/pdf/pdf.php';
        pdfForm($back_url, (int) $id);
    }

    public function del($id, $back_url = null)
    {
        \Tangerine365\lib\Tangerine365::removeErrors();
        require_once _base_ . '/lib/lib.upload.php';

        $row = self::row((int) $id);
        if ($row && $row['path'] !== '') {
            $size = Tangerine365\lib\Get::file_size(_files_ . self::filesPath() . $row['path']);
            sl_open_fileoperations();
            sl_unlink(self::filesPath() . $row['path']);
            sl_close_fileoperations();
            if ($this->session->get('idCourse') && defined('LMS')) {
                $GLOBALS['course_descriptor']->subFileToUsedSpace(false, $size);
            }
        }
        sql_query('DELETE FROM %lms_pdf_track WHERE id_resource = ' . (int) $id);
        if (!sql_query('DELETE FROM %lms_pdf WHERE idPdf = ' . (int) $id)) {
            \Tangerine365\lib\Tangerine365::addError(Lang::t('_OPERATION_FAILURE', 'standard'));

            return false;
        }

        return $id;
    }

    public function copy($id, $back_url = null)
    {
        require_once _base_ . '/lib/lib.upload.php';

        $row = self::row((int) $id);
        if (!$row) {
            return false;
        }
        $path = ((int) $this->session->get('idCourse')) . '_' . random_int(0, 100) . '_' . time() . '_' . self::displayName($row['path']);
        sl_open_fileoperations();
        $copied = sl_copy(self::filesPath() . $row['path'], self::filesPath() . $path);
        sl_close_fileoperations();
        if (!$copied) {
            return false;
        }

        $ok = sql_query('INSERT INTO %lms_pdf (author, title, description, path, completion_mode, completion_percent, allow_download) VALUES ('
            . (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . ", '"
            . sanitizeData($row['title']) . "', '" . sanitizeData((string) $row['description']) . "', '" . sanitizeData($path) . "', '"
            . sanitizeData($row['completion_mode']) . "', " . (int) $row['completion_percent'] . ', ' . (int) $row['allow_download'] . ')');
        if (!$ok) {
            sl_unlink(self::filesPath() . $path);

            return false;
        }
        list($idPdf) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));

        return $idPdf;
    }

    public function play($id, $id_param, $back_url)
    {
        $this->id = $id;
        $this->back_url = $back_url;
        $row = self::row((int) $id);
        $back = str_replace('&', '&amp;', (string) $back_url);
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8', false);
        $title = strip_tags(html_entity_decode((string) ($row['title'] ?? ''), ENT_QUOTES, 'UTF-8'));

        require_once _lms_ . '/lib/lib.param.php';
        $idReference = getLOParam($id_param, 'idReference');
        $idUser = (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $exists = $row && $row['path'] !== '' && (fsMethod() || is_file(_files_ . self::filesPath() . $row['path']));

        if (!$exists) {
            $viewer = '<div class="og-empty" role="status"><span class="og-empty__icon"><i data-lucide="file-x" aria-hidden="true"></i></span>'
                . '<p class="og-empty__title">This PDF is unavailable</p>'
                . '<p class="og-empty__text">Please contact your course administrator or Help Desk.</p></div>';
        } else {
            $mode = in_array($row['completion_mode'], self::COMPLETION_MODES, true) ? $row['completion_mode'] : 'all';
            $percent = max(1, min(100, (int) $row['completion_percent']));
            $completed = false;
            $pages = '';
            $lastPage = 1;
            if ($idReference !== false) {
                self::setStatus((int) $idReference, $idUser, (int) $id, $mode === 'open' ? 'completed' : 'attempted');
                require_once _lms_ . '/class.module/track.object.php';
                $completed = in_array(Track_Object::getStatusFromId((int) $idReference, $idUser), ['completed', 'passed'], true);
                $saved = sql_fetch_assoc(sql_query('SELECT pages, last_page FROM %lms_pdf_track'
                    . ' WHERE id_reference = ' . (int) $idReference . ' AND id_user = ' . $idUser . ' AND id_resource = ' . (int) $id));
                if ($saved) {
                    $pages = (string) $saved['pages'];
                    $lastPage = max(1, (int) $saved['last_page']);
                }
            }

            $rule = $mode === 'open' ? '' : ($mode === 'percent' ? 'View at least ' . $percent . '% of the pages to complete it.' : 'View every page to complete it.');
            // PDF.js ships as ES modules (kept as .js: some servers send .mjs as octet-stream, which browsers refuse to run as a module); pdf.js imports them by these absolute, file-versioned URLs
            $pdfjs = static fn (string $file) => Tangerine365\lib\Get::abs_path('base') . 'addons/pdfjs/' . $file . '?v=' . filemtime(_base_ . '/addons/pdfjs/' . $file);
            $viewer = '<div class="og-pdf" id="og-pdf"'
                . ' data-src="' . $e(self::fileUrl($row['path'])) . '"'
                . ' data-lib="' . $e($pdfjs('pdf.min.js')) . '" data-worker="' . $e($pdfjs('pdf.worker.min.js')) . '"'
                . ' data-progress-url="' . ($idReference !== false ? 'index.php?modname=pdf&amp;op=progress' : '') . '"'
                . ' data-reference="' . (int) $idReference . '" data-signature="' . $e(Util::getSignature()) . '"'
                . ' data-mode="' . $mode . '" data-completed="' . ($completed ? '1' : '0') . '"'
                . ' data-pages="' . $e($pages) . '" data-last-page="' . $lastPage . '">'
                . '<div class="og-pdf__bar" role="toolbar" aria-label="PDF controls">'
                . '<button type="button" class="btn btn-default btn-sm" data-pdf="prev" aria-label="Previous page"><i data-lucide="chevron-left" aria-hidden="true"></i></button>'
                . '<span class="og-pdf__page"><label for="og-pdf-page" class="sr-only">Page</label><input type="number" id="og-pdf-page" min="1" value="1"> / <span data-pdf="count">…</span></span>'
                . '<button type="button" class="btn btn-default btn-sm" data-pdf="next" aria-label="Next page"><i data-lucide="chevron-right" aria-hidden="true"></i></button>'
                . '<span class="og-pdf__spacer"></span>'
                . '<button type="button" class="btn btn-default btn-sm" data-pdf="zoom-out" aria-label="Zoom out"><i data-lucide="zoom-out" aria-hidden="true"></i></button>'
                . '<span class="og-pdf__zoom" data-pdf="zoom">100%</span>'
                . '<button type="button" class="btn btn-default btn-sm" data-pdf="zoom-in" aria-label="Zoom in"><i data-lucide="zoom-in" aria-hidden="true"></i></button>'
                . ((int) $row['allow_download'] ? '<a class="btn btn-default btn-sm" href="' . $e(self::fileUrl($row['path'])) . '" download="' . $e(self::displayName($row['path'])) . '"><i data-lucide="download" aria-hidden="true"></i> Download</a>' : '')
                . '</div>'
                . '<div class="og-pdf__pages" data-pdf="pages" tabindex="0" aria-label="' . $e($title) . '">'
                . '<div class="og-pdf__sheet og-pdf__skeleton" role="status"><span class="sr-only">Loading the PDF…</span>'
                . '<span class="og-pdf__skeleton-bone og-pdf__skeleton-heading"></span>'
                . str_repeat('<div class="og-pdf__skeleton-para"><span class="og-pdf__skeleton-bone"></span><span class="og-pdf__skeleton-bone"></span><span class="og-pdf__skeleton-bone"></span><span class="og-pdf__skeleton-bone og-pdf__skeleton-bone--short"></span></div>', 3)
                . '</div></div>'
                . (trim(strip_tags((string) $row['description'])) !== '' ? '<div class="og-pdf__desc textof">' . $row['description'] . '</div>' : '') // rich text, purified on save
                . '<p class="og-pdf__status" data-pdf="status" data-rule="' . $e($rule) . '" role="status" aria-live="polite">'
                . ($completed ? '<i data-lucide="circle-check" aria-hidden="true"></i> Completed' : $e($rule))
                . '</p></div>';
        }

        if (useNewUi()) {
            require_once _lms_ . '/lib/lib.lo_ui.php';
            $out = ogLoOpen('PDF', 'file-text', (string) ($row['title'] ?? ''), $back) . $viewer . ogLoClose();
        } else {
            $out = '<div class="std_block">' . getBackUi($back, Lang::t('_BACK')) . '<h2 class="title">' . $e($title) . '</h2>' . $viewer . '</div>';
        }
        $out .= '<style>'
            . '.og-pdf__bar{position:sticky;top:0;z-index:2;display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;padding:.5rem;background:var(--og-card,#fff);border:1px solid var(--og-border,#e5e5e5);border-radius:8px 8px 0 0}'
            . '.og-pdf__bar .btn{display:inline-flex;align-items:center;gap:.25rem}.og-pdf__spacer{flex:1}'
            . '.og-pdf__page input{width:4rem;text-align:center}.og-pdf__zoom{min-width:3.5rem;text-align:center}'
            . '.og-pdf__pages{position:relative;height:75vh;overflow:auto;padding:1rem;background:var(--og-muted,#f2f2f2);border:1px solid var(--og-border,#e5e5e5);border-top:0;border-radius:0 0 8px 8px}'
            . '.og-pdf__sheet{position:relative;margin:0 auto 1rem;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.15)}.og-pdf__sheet canvas{display:block;width:100%;height:100%}'
            . '.og-pdf__desc{margin-top:1rem}.og-pdf__status{margin-top:1rem;display:flex;gap:.4rem;align-items:center}'
            // The loading placeholder is one page the width of the viewer (fitWidth in pdf.js) at the A4 ratio. pdf.js clears it once the document opens.
            . '.og-pdf__skeleton{width:100%;aspect-ratio:1/1.414;margin:0;padding:9% 10%;overflow:hidden}'
            . '.og-pdf__skeleton-bone{display:block;height:.6rem;margin:.55rem 0;border-radius:999px;background:linear-gradient(90deg,#eaecf0 0%,#f2f4f7 50%,#eaecf0 100%);background-size:200% 100%;animation:og-pdf-shimmer 1.2s ease-in-out infinite}'
            . '.og-pdf__skeleton-heading{width:45%;height:1rem;margin:0 0 1.4rem}.og-pdf__skeleton-para{margin-bottom:1.6rem}.og-pdf__skeleton-bone--short{width:62%}'
            . '@keyframes og-pdf-shimmer{from{background-position:100% 0}to{background-position:-100% 0}}@media (prefers-reduced-motion:reduce){.og-pdf__skeleton-bone{animation:none}}'
            . '</style>';
        $GLOBALS['page']->add($out, 'content');
        if ($exists) {
            Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/pdf/pdf.js?v=' . filemtime(_lms_ . '/modules/pdf/pdf.js'), true, true);
        }
    }

    public function markAsComplete($idResource, $idParams, $back_url)
    {
        require_once _lms_ . '/lib/lib.param.php';
        $idReference = getLOParam($idParams, 'idReference');
        if ($idReference !== false) {
            self::setStatus((int) $idReference, (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), (int) $idResource, 'completed');
        }
        Util::jump_to($back_url);
    }
}
