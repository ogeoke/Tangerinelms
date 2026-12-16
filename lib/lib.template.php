<?php

use Tangerine365\lib\Template\TemplateInfo;

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2022 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * @author        Fabio Pirovano <fabio@docebo.com>
 *
 * @version    $Id: lib.template.php 995 2007-03-09 14:15:07Z fabio $
 */

/**
 * @return string the actual template name
 */
function getTemplate()
{
  $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
  $request = \Tangerine365\lib\Request\RequestManager::getInstance()->getRequest();
  // If saved in session use this one
  if ($session->has('template') && $session->get('template') != false) {
    if (!checkTemplateVersion($session->get('template'))) {
      return 'standard';
    }

    return $session->get('template');
  }

  //search for a template associated to the current host
  $plat_templ = parseTemplateDomain($request->server->get('HTTP_HOST'));

  if ($plat_templ != false) {
    $session->set('template', $plat_templ);
    $session->save();
    if (!checkTemplateVersion($session->get('template'))) {
      return 'standard';
    }

    return $plat_templ;
  }
  // search template according to the org_chart_tree option
  if (!\Tangerine365\lib\Tangerine365User::getCurrentUser()->isAnonymous()) {
    $idstArr = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getArrSt();
    if(is_array($idstArr) && !empty($idstArr)){
      $idstStr = implode(',', $idstArr) ?? "";
      if(!empty($idstStr)){
        $qtxt = 'SELECT associated_template FROM
        %adm_org_chart_tree
        WHERE associated_template IS NOT NULL AND
        idst_oc IN (' . implode(',', $idstArr) . ')
        ORDER BY iLeft DESC
        LIMIT 0,1';

        $re = sql_query($qtxt);
        if (sql_num_rows($re) > 0) {
          list($template_code) = sql_fetch_row($re);
          $template_code = !empty($template_code) ? $template_code : 'standard';
          setTemplate($template_code);
          if (!checkTemplateVersion($session->get('template'))) {
            return 'standard';
          }

          return $session->get('template');
        }
        else{
          return 'standard';
        }
      }else{
         return 'standard';
      }

    }
    else{
      return 'standard';
    }
  }

  // search for the default template
  setTemplate(getDefaultTemplate());

  return $session->get('template');
}

/**
 * Search in the settings if the domain given has a template associated.
 *
 * @param <type> $curr_domain the current domain
 *
 * @return <mixed> fals eif there isn't a template associated, or the template name
 */
function parseTemplateDomain($curr_domain = false)
{
  $queryTxt = 'SELECT domain, template FROM
                %adm_domain_configs';

  $result = sql_query($queryTxt);
  if (sql_num_rows($result) > 0) {
    while ($item = sql_fetch_assoc($result)) {
      if ($item['domain'] == $curr_domain) {
        return $item['template'];
      }
    }
  }

  return false;
}

function getCurrentDomain($idOrg = null, $baseUrl = false)
{
  $domain = Tangerine365\lib\Get::site_url();
  $queryTxt = 'SELECT * FROM
    %adm_domain_configs';
  $domains = [];
  $result = sql_query($queryTxt);
  if (sql_num_rows($result) > 0) {
    while ($item = sql_fetch_assoc($result)) {
      $domains[$item['orgId']] = $item;
    }
  }

  if ($idOrg && isset($domains[$idOrg]) && $domains[$idOrg]['domain']) {
    return 'https://' . $domains[$idOrg]['domain'] . '/';
  } else {
    if(!empty($idOrg))
    {
      $sql = "SELECT idParent FROM core_org_chart_tree WHERE idOrg = $idOrg";
      $query = sql_query($sql);
      $node = sql_fetch_object($query);
      if ($node && $node->idParent) {
        return getCurrentDomain($node->idParent);
      }
    }
  }

  return $domain;
}

/**
 * This function change the template used only in the session.
 *
 * @param string    a valid template name
 */
function setTemplate($new_template)
{
  $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
  if (is_dir(_templates_ . '/' . $new_template)) {
    $session->set('template', $new_template);
    $session->set('template_info', new TemplateInfo($new_template));
  } else {
    $session->set('template', getDefaultTemplate());
    $session->set('template_info', new TemplateInfo(getDefaultTemplate()));
  }
  $session->save();
}

/**
 * Reset the template to the default.
 */
function resetTemplate()
{
  $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
  $session->remove('template');
  $session->remove('template_info');
  $session->save();
  setTemplate(getTemplate());
}

function readTemplateManifest($template_name, $key = false)
{
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

    if ($session->has('template_info') && $session->get('template_info')) {
        $info = $session->get('template_info');

        if ($key && method_exists($info, 'get' . ucfirst($key))) {
            $value = $info->{'get' . ucfirst($key)}();

            if (!empty($value)) {
                logError('loaded from session: ' . $value);
                return $value;
            }
        }
    }

    $template_file = _templates_ . '/' . $template_name . '/manifest.xml';
    if (!file_exists($template_file)) {
        return false;
    }
    if ($xml = simplexml_load_file($template_file)) {
        $man_array = json_decode(json_encode($xml), true);

        return $key && array_key_exists($key, $man_array)
            ? $man_array[$key]
            : $man_array;
    }

    return false;
}


/**
 * Check the template version.
 *
 * @return bool false if template is not compatible, true if it is compatible
 */
function checkTemplateVersion($template_name)
{
    $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

    if ($session->has('template_info') && $session->get('template_info')) {
        $version = $session->get('template_info')->getCheckVersion();

        if (!empty($version)) {
            return $version;
        }
    }

    $template_forma_version = readTemplateManifest($template_name, 'forma_version');

    if (!empty($template_forma_version)) {
        return \Tangerine365\lib\Version\VersionChecker::checkTemplateVersion($template_forma_version);
    }

    return false;
}


function getTemplateVersion($template_name)
{
  return readTemplateManifest($template_name, 'forma_version');
}

/**
 * Retrive a list of template.
 *
 * @return array an array with the existent templates
 */
function getTemplateList($set_keys = false, $addUndefined = false)
{
  $templArray = [];
  $templ = dir(_templates_ . '/');
  while ($elem = $templ->read()) {
    if ((is_dir(_templates_ . '/' . $elem)) && ($elem != '.') && ($elem != '..') && ($elem != '.svn') && $elem[0] != '_' && checkTemplateVersion($elem)) {
      if ($addUndefined) {
        $templArray[0] = Lang::t('_NOT_ASSIGNED');
      }
      if (!$set_keys) {
        $templArray[] = $elem;
      } else {
        $templArray[$elem] = $elem;
      }
    }
  }
  closedir($templ->handle);

  if (is_array($templArray)) {
    if (!$set_keys) {
      sort($templArray);
    } else {
      ksort($templArray);
    }
    reset($templArray);
  }

  return $templArray;
}

/**
 * Search for the default template.
 *
 * @return string the default template saved in database
 */
function getDefaultTemplate($platform = false)
{
  $plat_templ = Tangerine365\lib\Get::sett('defaultTemplate','standard');

  if (is_dir(_templates_ . '/' . $plat_templ)) {
    return $plat_templ;
  } else {
    $array = getTemplateList();

    return count($array) ? array_pop($array) : 'standard';
  }
}

/**
 * @return string the absolute path of templates folder root
 */
function getAbsoluteBasePathTemplate($platform = false)
{
  $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
  if ($platform === false) {
    if (defined('CORE') && $session->has('current_action_platform') && !empty($session->get('current_action_platform'))) {
      $platform = $session->get('current_action_platform');
    } else {
      $platform = Tangerine365\lib\Get::cur_plat();
    }
  }
  if ($platform == 'fw') {
    $platform = 'framework';
  }
  if (!isset($GLOBALS['where_' . $platform])) {
    $platform = 'framework';
  }

  return $GLOBALS['where_' . $platform]
    . (substr($GLOBALS['where_' . $platform], -1) == '/' ? '' : '/') . 'templates/';
}

/**
 * @return string the absolute path of templates folder
 */
function getAbsolutePathTemplate($platform = false)
{
  return getAbsoluteBasePathTemplate($platform) . getTemplate() . '/';
}

/**
 * @return string the relative url of templates folder root
 */
function getRelativeBasePathTemplate($platform = false)
{
  $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
  if ($platform === false) {
    if (defined('CORE') && $session->has('current_action_platform') && !empty($session->get('current_action_platform'))) {
      $platform = $session->get('current_action_platform');
    } else {
      $platform = Tangerine365\lib\Get::cur_plat();
    }
  }
  if ($platform == 'fw') {
    $platform = 'framework';
  }
  if (!isset($GLOBALS['where_' . $platform . '_relative'])) {
    $platform = 'framework';
  }

  return $GLOBALS['where_' . $platform . '_relative']
    . (substr($GLOBALS['where_' . $platform . '_relative'], -1) == '/' ? '' : '/') . 'templates/';
}

/**
 * @return string the relative url of templates folder
 */
function getPathTemplate($platform = false)
{
  return Tangerine365\lib\Get::tmpl_path($platform);
  //return getRelativeBasePathTemplate($platform).getTemplate().'/';
}

/**
 * @return string the relative address of the images directory
 */
function getPathImage($platform = false)
{
  return getPathTemplate($platform) . 'images/';
}

/**
 * @return string this function is added in 31/05/2017 and it returns the relative address of the restyling images directory
 */
function getPathRestylingImage($platform = false)
{
  return getPathTemplate($platform) . 'static/';
}

/**
 * @param string $text The title of the area
 * @param string $image the name of the gif in tampltes/xxx/images/area_title/
 * @param string $alt_image The alt for the image [deprecated, not used]
 * @param bool $ignore_glob ignore global value of the title
 *
 * @return string the code for a graceful title area
 */
function getTitleArea($text, $image = '', $alt_image = '', $ignore_glob = false)
{
  if (!is_array($text)) {
    $text = [$text];
  }

  $last_key = array_key_last($text);
  $title = $text[$last_key] ?? '';

  // a lone title has no trail; with a chain, the page itself is the last crumb (as getContentHeader shows it)
  $breadcrumbs = [];
  foreach ($text as $link => $label) {
    $breadcrumbs[] = [
      'label' => $label,
      'url' => is_int($link) ? null : $link
    ];
  }
  if (count($breadcrumbs) === 1) {
    $breadcrumbs = [];
  }

  return getContentHeader($title, $breadcrumbs);
}

/**
 * @param string $message the error message
 * @param bool $with_image add the standard error image or not
 *
 * @return string the code for a graceful error user interface
 */
function getErrorUi($message, $with_image = true)
{
  return UIFeedback::error($message);

  return '<p class="error_container">'
    . '<strong>' . $message . '</strong>'
    . '</p>';
}

/**
 * @param string $name the name of the result
 *
 * @return string the code for a graceful result confirmer
 **/
function getResultUi($name)
{
  return UIFeedback::info($name);

  return "\n" . '<p class="result_container">' . "\n\t"
    . '<strong>' . $name . '</strong>' . "\n"
    . '</p>' . "\n";
}

/**
 * @param string $message the information message
 *
 * @return string the code for a graceful information user interface
 */
function getInfoUi($message, $return = false)
{
  return UIFeedback::info($message, $return);

  return '<p class="information_container">'
    . '<strong>' . $message . '</strong>'
    . '</p>';
}

/**
 * @param string $link the link related with the back operation
 * @param string $name the name of the link
 * @param string $type the type of back ('link','button','submit')
 *                     if is selected button as type the link will be ignored
 *
 * @return string the code for a graceful back purpose
 **/
function getBackUi($link, $name, $type = 'link')
{
  switch ($type) {
    case 'button':
      '<div class="container-back_button">'
        . '<input class="button" type="button" value="' . $name . '" /></div>';

      break;
    case 'submit':
      '<div class="container-back_button">'
        . '<input class="button" type="submit" value="' . $name . '" /></div>';

      break;
    default:
      if (function_exists('useNewUi') && useNewUi()) {
        // new UI: an outline button with an arrow, styled by 1gov-pages.css; the "<<" / ">>" in the old labels is dropped
        $label = trim(preg_replace('/^(?:&lt;|&gt;|[<>«»]|\s)+/u', '', (string) $name));

        return '<div class="container-back"><a class="og-back" href="' . $link . '"><i data-lucide="arrow-left" aria-hidden="true"></i>'
          . ($label !== '' ? $label : $name) . '</a></div>' . "\n";
      }

      return '<div class="container-back">' . "\n\t" . '<a href="' . $link . '" '
        . (Tangerine365\lib\Get::sett('use_accesskey') == 'on' ? 'accesskey="b">' . $name . ' (b)' : '>' . $name) . '</a>' . "\n"
        . '</div>' . "\n";
  }
}

/**
 * @param string $are_you_sure the text to display in the title
 * @param string $central_text the text in the central part
 * @param string $command_is_link if the undo and confirm command is link or button,
 * @param string $confirm_ref if $command_is_link is true, this is the confirm link, else the button name and id
 *                                if the name contains "[" "]" they change it in this way "[" => "_", "]" => ""
 * @param string $undo_ref if $command_is_link is true, this is the undo link, else the button name and id
 *                                if the name contains "[" "]" they change it in this way "[" => "_", "]" => ""
 * @param string $confirm_text the text of the confirm action (optional)
 * @param string $undo_text the text of the undo action (optional
 *
 * @return string the html code for the requested interface
 */
/**
 * Attributes that make a link/button ask in a dialog (confirmAction in base.js) instead of opening a confirmation page.
 * Without $post_fields the element's href is followed with $get_query appended; with them they are POSTed
 * (together with the CSRF signature) to $post_url, or to the href when no url is given.
 */
function getConfirmDialogAttrs($message, $post_fields = null, $post_url = null, $title = false, $get_query = 'confirm=1')
{
  $attrs = ' data-confirm-dialog="1"'
    . ' data-confirm-title="' . htmlspecialchars($title === false ? Lang::t('_DEL', 'standard') : $title, ENT_QUOTES, 'UTF-8', false) . '"'
    . ' data-confirm-message="' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8', false) . '"';
  if ($post_fields === null) {
    return $attrs . ' data-confirm-query="' . htmlspecialchars($get_query, ENT_QUOTES, 'UTF-8') . '"';
  }
  $post_fields['authentic_request'] = Util::getSignature();
  $attrs .= ' data-confirm-fields="' . htmlspecialchars(json_encode($post_fields), ENT_QUOTES, 'UTF-8') . '"';
  if ($post_url !== null) {
    $attrs .= ' data-confirm-url="' . htmlspecialchars($post_url, ENT_QUOTES, 'UTF-8', false) . '"';
  }

  return $attrs;
}

function getDeleteUi(
  $are_you_sure,
  $central_text,
  $command_is_link,
  $confirm_ref,
  $undo_ref,
  $confirm_text = false,
  $undo_text = false
) {
  require_once _base_ . '/lib/lib.form.php';

  $txt = '<h2>' . $are_you_sure . '</h2>'
    . '<div class="clearfix"></div>'
    . '<p class="spacer">'
    . $central_text
    . '</p>'
    . '<p style="float:right;">';
  if ($command_is_link) {
    $txt .= '<a href="' . $confirm_ref . '">'
      . '<img src="' . getPathImage() . 'standard/publish.png" alt="' . ($confirm_text == false ? Lang::t('_CONFIRM') : $confirm_text) . '" />'
      . '&nbsp;' . ($confirm_text == false ? Lang::t('_CONFIRM') : $confirm_text) . '</a>&nbsp;&nbsp;'
      . '<a href="' . $undo_ref . '">'
      . '<img src="' . getPathImage() . 'standard/cancel.png" alt="' . ($undo_text == false ? Lang::t('_UNDO') : $undo_text) . '" />'
      . '&nbsp;' . ($undo_text == false ? Lang::t('_UNDO') : $undo_text) . ' </a>';
  } else {
    $confirm_ref_id = str_replace(']', '', str_replace('[', '_', $confirm_ref));
    $undo_ref_id = str_replace(']', '', str_replace('[', '_', $undo_ref));
    $txt .= Form::getButton($confirm_ref_id, $confirm_ref, Lang::t('_CONFIRM'), 'forma-button')
      . '&nbsp;'
      . Form::getButton($undo_ref_id, $undo_ref, Lang::t('_UNDO'), 'forma-button forma-button-v1');
  }
  $txt .= '</p>';

  return $txt;
}

/**
 * @param string $are_you_sure the text to display in the title
 * @param string $central_text the text in the central part
 * @param string $command_is_link if the undo and confirm command is link or button,
 * @param string $confirm_ref if $command_is_link is true, this is the confirm link, else the button name and id
 *                                if the name contains "[" "]" they change it in this way "[" => "_", "]" => ""
 * @param string $undo_ref if $command_is_link is true, this is the undo link, else the button name and id
 *                                if the name contains "[" "]" they change it in this way "[" => "_", "]" => ""
 * @param string $confirm_text the text of the confirm action (optional)
 * @param string $undo_text the text of the undo action (optional
 *
 * @return string the html code for the requested interface
 */
function getModifyUi(
  $are_you_sure,
  $central_text,
  $command_is_link,
  $confirm_ref,
  $undo_ref,
  $confirm_text = false,
  $undo_text = false
) {
  require_once _base_ . '/lib/lib.form.php';

  $txt = '<h2>' . $are_you_sure . '</h2>'
    . '<p class="spacer">'
    . $central_text
    . '</p>'
    . '<p>';
  if ($command_is_link) {
    $txt .= '<a class="ico-action subs_confirm" href="' . $confirm_ref . '"><i data-lucide="check" aria-hidden="true"></i>'
      . '<span>' . ($confirm_text == false ? Lang::t('_CONFIRM') : $confirm_text) . '</span></a>&nbsp;&nbsp;'
      . '<a class="ico-action subs_cancel" href="' . $undo_ref . '"><i data-lucide="rotate-ccw" aria-hidden="true"></i>'
      . '<span>' . ($undo_text == false ? Lang::t('_UNDO') : $undo_text) . '</span></a>';
  } else {
    $confirm_ref_id = str_replace(']', '', str_replace('[', '_', $confirm_ref));
    $undo_ref_id = str_replace(']', '', str_replace('[', '_', $undo_ref));
    $txt .= Form::getButton($confirm_ref_id, $confirm_ref, Lang::t('_CONFIRM'), 'forma-button')
      . '&nbsp;'
      . Form::getButton($undo_ref_id, $undo_ref, Lang::t('_UNDO'), 'forma-button forma-button-v1');
  }
  $txt .= '</p>';

  return $txt;
}

/**
 * @param string $entry the text that you want to add to the legenda
 *
 * @return string the text added
 */
function addLegendaEntry($entry)
{
  if (!isset($GLOBALS['_legenda'])) {
    $GLOBALS['_legenda'] = [];
  }

  return $GLOBALS['_legenda'][] = $entry;
}

/**
 * Destroy the entry in the legenda.
 */
function emptyLegenda()
{
  if (!isset($GLOBALS['_legenda'])) {
    $GLOBALS['_legenda'] = [];
  }
}

/**
 * @return string the legenda, if it has at least one entry
 */
function getLegenda()
{
  $text = '';
  if (!isset($GLOBALS['_legenda'])) {
    $GLOBALS['_legenda'] = [];
  }
  if (is_array($GLOBALS['_legenda']) && count($GLOBALS['_legenda'])) {
    $text = '<div id="legend" class="layout_legenda">
				<div class="title">Legenda</div>' . "\n";
    foreach ($GLOBALS['_legenda'] as $key => $value) {
      $text .= '<div class="legenda_line">' . "\n"
        . "\t" . $value . "\n"
        . '</div>' . "\n";
    }
    $text .= '</div>';
  }

  return $text;
}

function setAccessibilityStatus()
{
  $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
  if (Tangerine365\lib\Get::sett('accessibility', 'off') !== 'off') {
    $session->set('high_accessibility', true);
  } else {
    $session->set('high_accessibility', false);
  }
  $session->save();
}

function getAccessibilityStatus()
{
  if (Tangerine365\lib\Get::sett('accessibility') == 'off') {
    return false;
  }
  $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
  if ($session->has('high_accessibility')) {
    return $session->get('high_accessibility') == 1;
  } else {
    return true;
  }
}

function getTemplateFromIdOrg(int $id_org)
{
  [$template_name] = sql_fetch_row(sql_query("select associated_template from core_org_chart_tree where idOrg=$id_org"));

  return $template_name;
}

/*
 * return the specific name for the current page for adding into the title html tag.
 * Required for accessibility. Eache page have to describe the context
 *
 * @param string $page_ref e referring to the page
 * @return string the page title
 *
 * */
function getPageName()
{
  $pageRef = str_replace('/', '_', 'adm/homepage/show');

  $request = Tangerine365\lib\Get::req('r', DOTY_MIXED, '');
  $modName = Tangerine365\lib\Get::req('modname', DOTY_ALPHANUM, '');
  $tab = Tangerine365\lib\Get::req('mycourses_tab', DOTY_STRING, '');
  if (!empty($request)) {
    $pageRef = str_replace('/', '_', $request);
  } elseif (!empty($modName)) {
    $operation = Tangerine365\lib\Get::req('op', DOTY_ALPHANUM, '');
    $pageRef = sprintf('%s_%s', $modName, $operation);
  }

  if (!empty($tab)) {
    $pageRef = $tab;
  }
  $langKey = strtoupper('_' . $pageRef);
  $pageName = Lang::t($langKey, 'page_title');

  // Lang::t() falls back to the humanized key (e.g. "lms mycourses show") when no translation exists
  if ($pageName === trim(strtolower(str_replace('_', ' ', $langKey)))) {
    $pageName = humanizePageName($pageRef, $request);
  }

  return $pageName;
}

/*
 * Build a readable page name from a route reference when no page_title translation exists
 * (e.g. "lms_mycourses_show" => "My Courses", "adm_usermanagement_edit" => "User Management - Edit").
 */
function humanizePageName(string $pageRef, string $route = '')
{
  $known = [
    'mycourses' => 'My Courses',
    'usermanagement' => 'User Management',
    'coursereport' => 'Course Report',
    'elearning' => 'E-Learning',
    'homepage' => 'Home',
    'myfiles' => 'My Files',
    'mycertificate' => 'My Certificates',
    'mycompetences' => 'My Skills & Competencies',
    'competences' => 'Skills & Competencies',
    'kb' => 'Knowledge Base',
    'lo' => 'Learning Objects',
    'lomanager' => 'Learning Objects',
  ];
  $platforms = ['lms', 'adm', 'alms', 'scs', 'cms'];
  $defaultTasks = ['show', 'index', 'default', 'main', 'view', ''];

  $parts = array_values(array_filter(explode('_', strtolower($pageRef)), 'strlen'));
  if (count($parts) > 1 && in_array($parts[0], $platforms, true)) {
    array_shift($parts);
  }
  if (empty($parts)) {
    return 'Home';
  }

  $label = function ($word) use ($known) {
    return $known[$word] ?? ucwords(str_replace(['-', '.'], ' ', $word));
  };

  $name = $label(array_shift($parts));
  $task = implode(' ', $parts);
  if (!in_array($task, $defaultTasks, true)) {
    $name .= ' - ' . ucwords($task);
  }

  return $name;
}

/**
 * A field name with an "i" beside it. Hover, keyboard focus or a tap shows the explanation.
 * Styled by style/help-tip.css and driven by script/help-tip.js, both loaded in layout/base.html.twig.
 * Put the result inside the field's <label>, before the input, and keep the input inside the label.
 *
 * @param string $label the field name, as shown
 * @param string $text  the explanation, plain text
 *
 * @return string HTML
 */
function help_tip_label(string $label, string $text): string
{
    static $count = 0;
    $id = 'help-tip-' . (++$count);
    $e = static function (string $s): string {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    };

    return '<span class="help-tip-title"><span>' . $e($label) . '</span>'
        . '<span role="button" tabindex="0" class="help-tip" aria-describedby="' . $id . '" aria-label="' . $e('What is this field for? ' . $label) . '"><span aria-hidden="true">i</span></span>'
        . '<span role="tooltip" id="' . $id . '" class="help-tip__bubble">' . $e($text) . '</span></span>';
}

/**
 * @param string|array $title the page title, or a getTitleArea() style chain ([url => label, ..., label]) whose last
 *                            entry is the title. A breadcrumb's 'label' may be such a chain too.
 */
function getContentHeader(
    string|array $title,
    array   $breadcrumbs = [],
    ?string $subtitle = null,
    array   $actions = []
): string
{
    $lastLabel = static fn ($text): string => (string) (is_array($text) ? end($text) : $text);
    $title = $lastLabel($title);

    $breadcrumbHtml = '';
    if (!empty($breadcrumbs)) {
        $breadcrumbHtml .= '
            <div class="d-inline-block align-items-center">
                    <nav>
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item">
                                <a href="index.php">' . (function_exists('use1GovBranding') && use1GovBranding() ? 'Overview' : 'Dashboard') . '</a>
                            </li>';

        foreach ($breadcrumbs as $index => $crumb) {
            // names are stored already entity-encoded (sanitizeData), so don't encode the '&' again
            $label = htmlspecialchars($lastLabel($crumb['label']), ENT_QUOTES, 'UTF-8', false);
            $url = $crumb['url'] ?? null;

            $isLast = ($index === array_key_last($breadcrumbs));

            if ($url && !$isLast) {
                $breadcrumbHtml .= "
                <li class=\"breadcrumb-item\">
                    <a href=\"{$url}\">{$label}</a>
                </li>
            ";
            } else {
                $breadcrumbHtml .= "
                <li class=\"breadcrumb-item active\" aria-current=\"page\">
                    {$label}
                </li>
            ";
            }
        }
        $breadcrumbHtml .= '</ol></nav></div>';
    }

    $subtitleHtml = '';

    if (!empty($subtitle)) {
        $subtitle = htmlspecialchars($subtitle);

        $subtitleHtml = "
            <p class=\"text-muted mb-0\">{$subtitle}</p>
        ";
    }

    $actionsHtml = '';

    if (!empty($actions)) {

        $actionsHtml .= '<div class="d-flex align-items-center gap-2">';

        foreach ($actions as $action) {

            $label = htmlspecialchars($action['label']);
            $url = $action['url'] ?? '#';
            $class = $action['class'] ?? 'btn btn-primary';
            $icon = $action['icon'] ?? '';
            $type = $action['type'] ?? 'link';
            $attributes = '';
            foreach (($action['attributes'] ?? []) as $name => $value) {
                $safeName = preg_replace('/[^a-zA-Z0-9_:-]/', '', (string)$name);
                if ($safeName !== '') {
                    $attributes .= ' ' . $safeName . '="' . htmlspecialchars((string)$value, ENT_QUOTES) . '"';
                }
            }

            if ($type === 'button') {
                $actionsHtml .= "
                    <button class=\"{$class}\"{$attributes}>
                        {$icon} {$label}
                    </button>
                ";
            } else {
                $actionsHtml .= "
                    <a href=\"{$url}\" class=\"{$class}\"{$attributes}>
                        {$icon} {$label}
                    </a>
                ";
            }
        }

        $actionsHtml .= '</div>';
    }

    return <<<HTML
    <div class="content-header">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">

            <div class="me-auto">
              {$breadcrumbHtml}
              <h3 class="page-title">{$title}</h3>
              {$subtitleHtml}
            </div>

            {$actionsHtml}

        </div>
    </div>
    HTML;
}
