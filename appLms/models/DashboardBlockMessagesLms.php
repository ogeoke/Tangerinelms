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
 * Class DashboardBlockMessagesLms.
 */
class DashboardBlockMessagesLms extends DashboardBlockLms
{
  public function parseConfig($jsonConfig)
  {
    $this->parseBaseConfig($jsonConfig);
  }

  public function getAvailableTypesForBlock()
  {
    return self::ALLOWED_TYPES;
  }

  public function getForm()
  {
    $form = parent::getForm();

    array_push(
      $form,
      DashboardBlockForm::getFormItem($this, 'alternative_text', DashboardBlockForm::FORM_TYPE_TEXT, false),
      DashboardBlockForm::getFormItem($this, 'show_button', DashboardBlockForm::FORM_TYPE_CHECKBOX, false, [1 => Lang::t('_SHOW_BUTTON', 'dashboardsetting')]),
      DashboardBlockForm::getFormItem($this, 'max_last_records', DashboardBlockForm::FORM_TYPE_NUMBER, false)
    );

    return $form;
  }

  public function getViewData()
  {
    $data = $this->getCommonViewData();

    $ma = new Man_MiddleArea();
    $data['perm'] = $ma->currentCanAccessObj('mo_message');

    $data['messages'] = $this->getMessages();

    return $data;
  }

  /**
   * @return string
   */
  public function getViewPath()
  {
    return $this->viewPath;
  }

  /**
   * @return string
   */
  public function getViewFile()
  {
    return $this->viewFile;
  }

  public function getLink()
  {
    return 'index.php?r=message/show';
  }

  public function getRegisteredActions()
  {
    return [];
  }

  private function getMessages()
  {
    $limit = isset($this->data['max_last_records']) ? (int) $this->data['max_last_records'] : 0;

    return $this->getMessagesForBlock($limit);
  }

  private function getMessagesForBlock($limit = 0)
  {
    $id_user = \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
    $params = [
      'id_user' => $id_user,
      'limit' => $limit,
    ];
    $query = getQuery("DashboardBlockMessagesLms", "getMessagesForBlock", $params);
    $res = sql_query($query);

    $results = [];
    while ($row = sql_fetch_assoc($res)) {
      $results[] = $row;
    }

    return $results;
  }
}
