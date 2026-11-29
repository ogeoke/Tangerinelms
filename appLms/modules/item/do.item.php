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

require_once _base_ . '/lib/lib.download.php';

function env_play($lobj, $options)
{
  list($file) = sql_fetch_row(sql_query('SELECT path'
    . ' FROM %lms_materials_lesson'
    . ' WHERE idLesson = ' . (int) $lobj->id . ''));

  if (!$file) {
    Util::jump_to($lobj->back_url);
  }

  $id_param = $lobj->getIdParam();

  if ($lobj->id_reference != false) {
    require_once _lms_ . '/class.module/track.item.php';
    $ti = new Track_Item($lobj, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()); // need id_resource, id_reference, type and environment
    $ti->setDate(date('Y-m-d H:i:s'));
    $ti->status = 'completed';
    $ti->update();
  }
  Util::download('/appLms/' . Tangerine365\lib\Get::sett('pathlesson'), $file);
}

function play($idResource, $idParams, $back_url)
{
  //if(!checkPerm('view', true, 'organization') && !checkPerm('view', true, 'storage')) die("You can't access");
  //echo ("idResource = ".$idResource."; idParams = ".$idParams."; back_url = ".$back_url);
  list($file, $title) = sql_fetch_row(sql_query('SELECT path, title'
    . ' FROM %lms_materials_lesson'
    . " WHERE idLesson = '" . $idResource . "'"));

  //recognize mime type
  $expFileName = explode('.', $file);
  $totPart = count($expFileName) - 1;

  require_once _lms_ . '/lib/lib.param.php';
  $idReference = getLOParam($idParams, 'idReference');
  // NOTE: Track only if $idReference is present
  if ($idReference !== false) {
    require_once _lms_ . '/class.module/track.item.php';
    list($exist, $idTrack) = Track_Item::getIdTrack($idReference, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $idResource, true);
    if(!isApiRequest() && in_array(strtolower($expFileName[$totPart]), ['pdf','jpg','jpeg','png','gif','doc','docx'])){
      if ($exist) {
        $ti = new Track_Item((int) $idTrack, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $ti->setDate(date('Y-m-d H:i:s'));
        if($ti->status !== 'completed'){
          $ti->status = 'in-progress';
        }
        $ti->update();
      } else {
        $ti = new Track_Item(false, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $ti->createTrack($idReference, $idTrack, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), date('Y-m-d H:i:s'), 'in-progress', 'item');
      }
    }else{
      if ($exist) {
        $ti = new Track_Item((int) $idTrack, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $ti->setDate(date('Y-m-d H:i:s'));
        $ti->status = 'completed';
        $ti->update();
      } else {
        $ti = new Track_Item(false, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt());
        $ti->createTrack($idReference, $idTrack, \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), date('Y-m-d H:i:s'), 'completed', 'item');
      }
    }
  }
  $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

  if ($session->get('direct_play') == 1) {
    if ($session->has('idCourse')) {
      TrackUser::closeSessionCourseTrack();

      $session->remove('idCourse');
      $session->remove('idEdition');
    }

    if ($session->has('test_assessment')) {
      $session->remove('test_assessment');
    }
    if ($session->has('cp_assessment_effect')) {
      $session->remove('cp_assessment_effect');
    }

    $session->set('current_main_menu', '1');
    $session->set('sel_module_id', '1');
    $session->set('is_ghost', false);
    $session->save();
  }

  if(!isApiRequest() && in_array(strtolower($expFileName[$totPart]), ['pdf','jpg','jpeg','png','gif','doc','docx'])){
      $downloadUrl = "index.php?modname=item&op=downloaditem&id_item=$idResource";
      $fileUrl = (fsMethod()) ? \Tangerine365\lib\Get::cfg("fsfilepath").'/appLms/' . Tangerine365\lib\Get::sett('pathlesson').$file :Tangerine365\lib\Get::abs_path('base').'files/appLms/' . Tangerine365\lib\Get::sett('pathlesson').$file;
      //$fileUrl = 'https://tangerine365.loca.lt/files/appLms/' . Tangerine365\lib\Get::sett('pathlesson').$file;
      // 1Gov: a file missing from local storage used to show the web server's raw "Not Found" page inside the viewer
      // (checked before pdf-lo.js is loaded: it shows a loading overlay until the viewer frame loads)
      if (use1GovBranding() && !fsMethod() && !is_file(_files_lms_ . '/' . Tangerine365\lib\Get::sett('pathlesson') . $file)) {
          $GLOBALS['page']->add('<h4>' . htmlspecialchars(strtoupper((string) $title), ENT_QUOTES, 'UTF-8') . '</h4>'
              . '<div class="og-empty" role="status"><span class="og-empty__icon"><i data-lucide="file-x" aria-hidden="true"></i></span>'
              . '<p class="og-empty__title">This file is unavailable</p>'
              . '<p class="og-empty__text">The material could not be found on the server. Please contact your course administrator or Help Desk.</p></div>', 'content');

          return;
      }

      Util::get_js(Tangerine365\lib\Get::rel_path('lms') . '/modules/item/pdf-lo.js', true, true);

      $ext = strtolower($expFileName[$totPart]);
      if(in_array($ext, ['doc', 'docx'])){
          // Using Google Docs Viewer for Word documents.
          $viewerUrl = 'https://docs.google.com/gview?url=' . urlencode($fileUrl) . '&embedded=true';
      } else {
          $viewerUrl = $fileUrl;
      }

      $pageContent = '
      <h4>' . strtoupper($title) . '<a href="'.$downloadUrl.'" class="lo-download-btn ms-3" title="Click here to download material"><i data-lucide="download"></i></a></h4>
      <div id="iframe-container">
        <iframe id="lo-container" src="'.$viewerUrl.'" class="mb-5" width="1280" height="900" frameborder="0"></iframe>
        <div id="error-message" class="alert alert-danger" style="display: none;">
            <strong>Error:</strong> The document failed to load. Please ensure the file is publicly accessible or try downloading it.
            <br><a href="'.$downloadUrl.'" class="forma-button mt-2">Download File <i data-lucide="download"></i></a>
        </div>
    </div>
      <div class="lo-container-footer mt-3 d-flex justify-content-between align-items-center">
        <span>
          <label>
            <input type="checkbox" id="agreeCheckbox" class="me-3">
            I confirm I have completed the required material. I understand that falsely claiming completion may result in penalties or other consequences as outlined by organizational policies.
          </label></span>
        <div id="controls">
            <a class="forma-button disabled" href="index.php?modname=organization&op=mark_item_as_completed&id_item='.$idReference.'" id="mark-completed">Mark as Completed</a>
        </div>
      </div>';

      $GLOBALS['page']->add($pageContent,'content');

    return;
  }


  //send file
  if(fsMethod()){
    $fspath = \Tangerine365\lib\Get::cfg("fsfilepath").'/appLms/' . Tangerine365\lib\Get::sett('pathlesson').$file;
    downloadFiles($fspath, $file);
  }else{
    sendFile('/appLms/' . Tangerine365\lib\Get::sett('pathlesson'), $file, $expFileName[$totPart]);
  }
}
