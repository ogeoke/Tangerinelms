<?php

namespace Tangerine365\lib\Domain;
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

use \Tangerine365\lib\Domain\DomainConfigEntity;
use \Tangerine365\lib\Template\TemplateInfo;
use \Tangerine365\lib\Mailer\Tangerine365Mailer;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

class DomainHandler
{

  /** @var DomainHandler */
  private static $instance = null;

  protected $templateInfo = null;

  protected $domainInfo = null;

  protected $mailHandler = null;

  protected $entity;

  protected $request;

  protected $session;

    //the constructor
    public function __construct()
    {

        $this->request = \Tangerine365\lib\Request\RequestManager::getInstance()->getRequest();

        $httpHost = $this->request->server->get('HTTP_HOST');

        $notUseTemplate = $this->request->query->get('notuse_template');

        $this->entity = new DomainConfigEntity($httpHost);
        $this->session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

    if ($notUseTemplate) {
      $this->entity->setTemplate('standard');
    }
    $this->setAttributes($this->entity);

    //salvare tutto in sessione
  }

  /**
   * @return DomainHandler|mixed
   */
  public static function getInstance()
  {
    if (self::$instance === null) {
      self::$instance = new DomainHandler();
    }

    return self::$instance;
  }

  public function setTemplateInfo($templateName)
  {
    $this->templateInfo = new TemplateInfo($templateName);
    $this->session->set('template_info', $this->templateInfo);
    //retrocompatibilità
    $this->session->set('template', $templateName);
    return $this;
  }

  public function getTemplateInfo()
  {
    return $this->templateInfo;
  }

  public function setDomainInfo($title, $domain)
  {
    $this->domainInfo = new DomainInfo($title, $domain);
    $this->session->set('domain_info', $this->domainInfo);
    return $this;
  }

  public function getDomainInfo()
  {
    return $this->domainInfo;
  }

  public function attachDefaultMailer()
  {
    $templateName = $this->templateInfo ? $this->templateInfo->getName() : null;
    $this->mailHandler = new Tangerine365Mailer($this->entity->getMailConfigId(), $templateName);
    //$this->session->set('mailer_info', $this->mailHandler);
    //$this->session->save();
    return $this;
  }

  public function getMailer()
  {
    return $this->mailHandler;
  }

  private function setAttributes($entity)
  {
    $this->setDomainInfo($entity->getTitle(), $entity->getDomain());
    $this->setTemplateInfo($entity->getTemplate());
    $this->session->save();

    return $this;
  }

  public function getConfiguration()
  {
    return $this->entity;
  }


  public static function getMailerField($key)
  {

        $_this = (new self);
        if($_this->session->has('mailer_info')) {
            return $_this->session->get('mailer_info')->getFieldByKey($key);
        } else {
            if(!$_this->mailHandler) {
                $_this->attachDefaultMailer();
            }
            return $_this->mailHandler->getFieldByKey($key);
        }

    }




}
