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
 * Video learning object: an uploaded video file (stored with the File objects, in pathlesson) or a YouTube, Vimeo or
 * direct video link. The author picks how it completes (completion_mode): watched to the end, watched to a percentage
 * (completion_percent), or opened. Until it is completed, seeking past what was watched is blocked.
 */
class Learning_Video extends Learning_Object
{
    public const EXTENSIONS = ['mp4', 'webm', 'ogv', 'm4v'];
    public const COMPLETION_MODES = ['end', 'percent', 'open'];

    public $back_url;

    public function __construct($id_resource = null, $environment = false)
    {
        parent::__construct($id_resource, $environment);
        $this->obj_type = 'video';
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
        $row = sql_fetch_assoc(sql_query('SELECT idVideo, author, title, description, source_type, path, completion_mode, completion_percent FROM %lms_video WHERE idVideo = ' . $id));

        return $row ?: null;
    }

    public static function filesPath(): string
    {
        return '/' . _folder_lms_ . '/' . Tangerine365\lib\Get::sett('pathlesson');
    }

    /**
     * What the player needs for a stored source: ['file'|'youtube'|'vimeo', src] or null when the link is not a video.
     */
    public static function embed(string $sourceType, string $path): ?array
    {
        if ($sourceType === 'file') {
            $url = fsMethod()
                ? Tangerine365\lib\Get::cfg('fsfilepath') . self::filesPath() . $path
                : Tangerine365\lib\Get::abs_path('base') . 'files' . self::filesPath() . rawurlencode($path);

            return ['file', $url];
        }
        if (!preg_match('~^https?://~i', $path)) {
            return null;
        }
        if (preg_match('~(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~i', $path, $m)) {
            return ['youtube', $m[1]];
        }
        if (preg_match('~vimeo\.com/(?:video/)?(\d+)(?:/([0-9a-f]+))?~i', $path, $m)) {
            parse_str((string) parse_url($path, PHP_URL_QUERY), $query);
            $hash = $m[2] ?? ($query['h'] ?? '');

            return ['vimeo', 'https://player.vimeo.com/video/' . $m[1] . (preg_match('~^[0-9a-f]+$~i', (string) $hash) ? '?h=' . $hash : '')];
        }
        $ext = strtolower(pathinfo((string) parse_url($path, PHP_URL_PATH), PATHINFO_EXTENSION));

        return in_array($ext, self::EXTENSIONS, true) ? ['file', $path] : null;
    }

    public function create($back_url)
    {
        $this->back_url = $back_url;
        \Tangerine365\lib\Tangerine365::removeErrors();
        require_once _lms_ . '/modules/video/video.php';
        videoForm($back_url, 0);
    }

    public function edit($id, $back_url)
    {
        $this->id = $id;
        $this->back_url = $back_url;
        \Tangerine365\lib\Tangerine365::removeErrors();
        require_once _lms_ . '/modules/video/video.php';
        videoForm($back_url, (int) $id);
    }

    public function del($id, $back_url = null)
    {
        \Tangerine365\lib\Tangerine365::removeErrors();
        require_once _base_ . '/lib/lib.upload.php';

        $row = self::row((int) $id);
        if ($row && $row['source_type'] === 'file' && $row['path'] !== '') {
            $size = Tangerine365\lib\Get::file_size(_files_ . self::filesPath() . $row['path']);
            sl_open_fileoperations();
            sl_unlink(self::filesPath() . $row['path']);
            sl_close_fileoperations();
            if ($this->session->get('idCourse') && defined('LMS')) {
                $GLOBALS['course_descriptor']->subFileToUsedSpace(false, $size);
            }
        }
        if (!sql_query('DELETE FROM %lms_video WHERE idVideo = ' . (int) $id)) {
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
        $path = $row['path'];
        if ($row['source_type'] === 'file') {
            $path = ((int) $this->session->get('idCourse')) . '_' . random_int(0, 100) . '_' . time() . '_' . implode('_', array_slice(explode('_', $row['path']), 3));
            sl_open_fileoperations();
            $copied = sl_copy(self::filesPath() . $row['path'], self::filesPath() . $path);
            sl_close_fileoperations();
            if (!$copied) {
                return false;
            }
        }

        $ok = sql_query('INSERT INTO %lms_video (author, title, description, source_type, path, completion_mode, completion_percent) VALUES ('
            . (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt() . ", '"
            . sanitizeData($row['title']) . "', '" . sanitizeData((string) $row['description']) . "', '"
            . sanitizeData($row['source_type']) . "', '" . sanitizeData($path) . "', '"
            . sanitizeData($row['completion_mode']) . "', " . (int) $row['completion_percent'] . ')');
        if (!$ok) {
            if ($row['source_type'] === 'file') {
                sl_unlink(self::filesPath() . $path);
            }

            return false;
        }
        list($idVideo) = sql_fetch_row(sql_query('SELECT LAST_INSERT_ID()'));

        return $idVideo;
    }

    public function play($id, $id_param, $back_url)
    {
        $this->id = $id;
        $this->back_url = $back_url;
        $row = self::row((int) $id);
        $embed = $row ? self::embed($row['source_type'], $row['path']) : null;
        $back = str_replace('&', '&amp;', (string) $back_url);
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8', false);

        require_once _lms_ . '/lib/lib.param.php';
        $idReference = getLOParam($id_param, 'idReference');
        $idUser = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
        $mode = in_array($row['completion_mode'] ?? '', self::COMPLETION_MODES, true) ? $row['completion_mode'] : 'end';
        $percent = max(1, min(100, (int) ($row['completion_percent'] ?? 90)));
        $completed = false;
        if ($idReference !== false && $embed) {
            require_once _lms_ . '/class.module/track.video.php';
            list($exist, $idTrack) = Track_Video::getIdTrack($idReference, $idUser, $this->id, true);
            $ti = new Track_Video($exist ? $idTrack : false);
            $status = $mode === 'open' ? 'completed' : 'attempted'; // "opens it": opening is the completion
            if ($exist) {
                $completed = in_array($ti->status, ['completed', 'passed'], true);
                $ti->setDate(date('Y-m-d H:i:s'));
                if (!$completed) {
                    $ti->status = $status;
                }
                $ti->update();
            } else {
                $ti->createTrack($idReference, $idTrack, $idUser, date('Y-m-d H:i:s'), $status, 'video');
            }
            $completed = $completed || $status === 'completed';
        }

        if (!$embed) {
            $player = '<div class="og-empty" role="status"><span class="og-empty__icon"><i data-lucide="video-off" aria-hidden="true"></i></span>'
                . '<p class="og-empty__title">This video is unavailable</p>'
                . '<p class="og-empty__text">Please contact your course administrator or Help Desk.</p></div>';
        } else {
            [$kind, $src] = $embed;
            if ($kind === 'youtube') {
                $media = '<div id="og-video-player" data-youtube="' . $e($src) . '"></div>';
            } elseif ($kind === 'vimeo') {
                $media = '<iframe id="og-video-player" data-vimeo="1" src="' . $e($src) . '" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen title="' . $e(strip_tags((string) $row['title'])) . '"></iframe>';
            } else {
                $media = '<video id="og-video-player" src="' . $e($src) . '" controls controlsList="nodownload" preload="metadata" playsinline></video>';
            }
            $completeUrl = $idReference !== false ? 'index.php?modname=organization&op=mark_item_as_completed&id_item=' . (int) $idReference : '';
            $player = '<div class="og-video" id="og-video" data-complete-url="' . $e($completeUrl) . '" data-completed="' . ($completed ? '1' : '0') . '"'
                . ' data-mode="' . $mode . '" data-percent="' . $percent . '">'
                . '<div class="og-video__frame">' . $media . '</div>'
                . (trim(strip_tags((string) $row['description'])) !== '' ? '<div class="og-video__desc textof">' . $row['description'] . '</div>' : '') // rich text, purified on save
                . '<p class="og-video__status" id="og-video-status" role="status" aria-live="polite">'
                . ($completed ? '<i data-lucide="circle-check" aria-hidden="true"></i> Completed'
                    : ($mode === 'percent' ? 'Watch at least ' . $percent . '% of the video to complete it.' : 'Watch the video to the end to complete it.'))
                . '</p></div>';
        }

        if (use1GovBranding()) {
            require_once _lms_ . '/lib/lib.lo_ui.php';
            $out = ogLoOpen('Video', 'video', (string) ($row['title'] ?? ''), $back) . $player . ogLoClose();
        } else {
            $out = '<div class="std_block">' . getBackUi($back, Lang::t('_BACK'))
                . '<h2 class="title">' . $e(strip_tags(html_entity_decode((string) ($row['title'] ?? ''), ENT_QUOTES, 'UTF-8'))) . '</h2>'
                . $player . '</div>';
        }
        $out .= '<style>.og-video__frame{position:relative;aspect-ratio:16/9;background:#000;border-radius:8px;overflow:hidden}'
            . '.og-video__frame>*{position:absolute;inset:0;width:100%;height:100%;border:0}'
            . '.og-video__desc{margin-top:1rem}.og-video__status{margin-top:1rem;display:flex;gap:.4rem;align-items:center}</style>';
        $GLOBALS['page']->add($out, 'content');
        if ($embed) {
            Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/video/video.js?v=' . filemtime(_lms_ . '/modules/video/video.js'), true, true);
        }
    }

    public function markAsComplete($idResource, $idParams, $back_url)
    {
        require_once _lms_ . '/lib/lib.param.php';
        $idReference = getLOParam($idParams, 'idReference');
        if ($idReference !== false) {
            require_once _lms_ . '/class.module/track.video.php';
            $idUser = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
            list($exist, $idTrack) = Track_Video::getIdTrack($idReference, $idUser, $idResource, true);
            $ti = new Track_Video($exist ? (int) $idTrack : false);
            if ($exist) {
                $ti->setDate(date('Y-m-d H:i:s'));
                $ti->status = 'completed';
                $ti->update();
            } else {
                $ti->createTrack($idReference, $idTrack, $idUser, date('Y-m-d H:i:s'), 'completed', 'video');
            }
        }
        Util::jump_to($back_url);
    }
}
