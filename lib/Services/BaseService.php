<?php

namespace Tangerine365\lib\Services;



require_once _lms_.'/lib/lib.course.php';


class BaseService 
{
    protected $session;

    protected $request;


    public function __construct() {

        $this->session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

        $this->request = \Tangerine365\lib\Request\RequestManager::getInstance()->getRequest();
    }

}