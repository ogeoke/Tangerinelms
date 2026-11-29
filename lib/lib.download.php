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

/**
 * @category 	File managment
 *
 * @author 		Fabio Pirovano <fabio@docebo.com>
 *
 * @version 	$Id: lib.download.php 1000 2007-03-23 16:03:43Z fabio $
 */

/**
 * able the user to download a specified file as an attachment.
 *
 * @param string $path     where the files is on the server filesystem without the filename
 * @param string $filename the name of the file
 * @param string $ext      the extension of the file (.txt, .jpg ...)
 * @param string $sendname the name given to the downlodable file, if not passed it will be constructed in this way:
 *                         assumed that $filename is [number]_[number]_[time]_[filename]
 *                         the file sended will have the name [filename].$ext
 *
 * @return nothing
 */

function downloadFiles($path, $filename){
    $filename = basename($path);
    $encodedFilename = rawurlencode($filename);

    $fileUrl = dirname($path) . '/' . $encodedFilename;

    $ch = curl_init($fileUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);

    $fileData = curl_exec($ch);

    if ($fileData === false) {
        die('Error downloading file: ' . curl_error($ch));
    }
    Events::trigger('core.logger.activitylog', [
        'action' => "File Download",
        'details' => "File Downloaded: <br>" .
        "$filename has been Downloaded <br>",
        'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
        'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
        'other_info' => ''
    ]);

    $mimeType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);

    curl_close($ch);

    header('Content-Description: File Transfer');
    header('Content-Type: ' . $mimeType);
    header('Content-Disposition: attachment; filename="' . basename($filename) . '"');
    header('Expires: 0');
    header('Cache-Control: must-revalidate');
    header('Pragma: public');
    header('Content-Length: ' . strlen($fileData));

    echo $fileData;
    exit;


}
function sendFile($path, $filename, $ext = null, $sendname = null)
{
    sendFileFromFS($path, $filename, $ext, $sendname);  //TODO: EVT_OBJECT (§)
    //\appCore\Events\DispatcherManager::addListener(
    //    \appCore\Events\Core\FileSystem\DownloadEvent::EVENT_NAME,
    //    'sendFileFromFS'
    //);

    //TODO: EVT_OBJECT (§)
    //$event = new \appCore\Events\Core\FileSystem\DownloadEvent($path, $filename, $ext, $sendname);
    //TODO: EVT_LAUNCH (&)
    //\appCore\Events\DispatcherManager::dispatch(\appCore\Events\Core\FileSystem\DownloadEvent::EVENT_NAME, $event);
}

/**
 * @param \appCore\Events\Core\FileSystem\DownloadEvent $event
 *
 * @return bool
 */
//function sendFileFromFS(\appCore\Events\Core\FileSystem\DownloadEvent $event){ //TODO: EVT_OBJECT (§)
function sendFileFromFS($path, $filename, $ext, $sendname)
{
    if (Tangerine365\lib\Get::cfg('uploadType') == 'fs' || Tangerine365\lib\Get::cfg('uploadType') == 'ftp' || Tangerine365\lib\Get::cfg('uploadType', null) == null) {
        //$path = $event->getPath(); //TODO: EVT_OBJECT (§)
        //$filename = $event->getFilename(); //TODO: EVT_OBJECT (§)
        //$ext = $event->getExt(); //TODO: EVT_OBJECT (§)
        //$sendname = $event->getSendname(); //TODO: EVT_OBJECT (§)

        //empty and close buffer
        if (!(_files_ == substr($path, 0, strlen(_files_)))) {
            $path = _files_ . $path;
        }
        if ($sendname === null) {
            $sendname = implode('_', array_slice(explode('_', $filename), 3));
            if ($sendname == '') {
                $sendname = $filename;
            }
        }

        if ($ext === null || $ext === false) {
            $ext = array_pop(explode('.', $filename));
        }
        if (substr($sendname, -strlen($ext)) != $ext) {
            $sendname .= '.' . $ext;
        }

        \Tangerine365\db\DbConn::getInstance()->close();

        ob_end_clean();
        ob_start();
        session_write_close();
        header('Content-type: application/download; charset=utf-8');
        //ini_set("output_buffering", 0);
        //Download file
        //send file length info
        header('Content-Length:' . filesize($path . $filename));
        //content type forcing dowlad

        //cache control
        header('Cache-control: private');
        //sending creation time
        header('Expires: ' . gmdate('D, d M Y H:i:s') . ' GMT');
        //content type
        if (Tangerine365\lib\Get::scheme() === 'https') {
            header('Pragma: private');
        }
        header('Content-Disposition: attachment; filename="' . $sendname . '"');
        //sending file
        $file = fopen($path . $filename, 'rb');
        $i = 0;
        if (!$file) {
            return false;
        }
        while (!feof($file)) {
            $buffer = fread($file, 4096);
            echo $buffer;
            if ($i % 100 == 0) {
                $i = 0;
                @ob_end_flush();
            }
            ++$i;
        }
        fclose($file);

        //and now exit
        exit();
    }
}

function sendStrAsFile($string, $filename, $charset = false)
{
    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $contentType = 'application/octet-stream';

    switch ($extension) {
        case 'csv':
            $bom = "\xEF\xBB\xBF";
            $string = preg_replace("/\r\n|\r|\n/", "\r\n", $string);

            if (strncmp($string, $bom, 3) !== 0) {
                $string = $bom . $string;
            }

            $contentType = 'text/csv';
            break;
        case 'xls':
            $meta = '<meta http-equiv="content-type" content="application/xhtml+xml; charset=UTF-8" />';
            $string = $meta . $string;
            $contentType = 'application/vnd.ms-excel';
            break;
        case 'xlsx':
            $contentType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
            break;
        case 'pdf':
            $contentType = 'application/pdf';
            break;
        default:
            break;
    }

    //empty and close buffer
    Events::trigger('core.logger.activitylog', [
        'action' => "File Export",
        'details' => "File Exported: <br>" .
        "$filename has been exported <br>",
        'page_url' => isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '',
        'debuginfo' => debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 3),
        'other_info' => ''
    ]);
    \Tangerine365\db\DbConn::getInstance()->close();

    ob_end_clean();
    session_write_close();
    //ini_set("output_buffering", 0);
    //Download file
    //send file length info
    header('Content-Length:' . strlen($string));
    //content type forcing dowlad
    header('Content-type: ' . $contentType . ($charset ? "; charset=$charset" : '; charset=utf-8'));
    //cache control
    header('Cache-control: private');
    //sending creation time
    header('Expires: ' . gmdate('D, d M Y H:i:s') . ' GMT');
    //content type
    if (Tangerine365\lib\Get::scheme() === 'https') {
        header('Pragma: private');
    }
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    echo $string;

    //and now exit
    exit();
}
