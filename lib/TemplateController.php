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

use Tangerine365\appCore\Template\TwigManager;

abstract class TemplateController
{
    public static function getInstance()
    {
        static $instance;

        if (!isset($instance)) {
            $instance = new static();
        }

        return $instance;
    }

    public static function init()
    {
        ob_start();
    }

    public static function flush()
    {
        ob_end_flush();
    }

    private $layout;
    protected $templateFolder;

    protected function __construct()
    {
    }

    public function setLayout($layout)
    {
        $this->layout = $layout;
    }

    public function show()
    {
        cout(ob_get_contents(), 'debug');
        ob_clean();
        Layout::render($this->layout);
    }

    protected function render($view, $zone, $data = [])
    {
        $GLOBALS['page']->addZone($zone);
        $template = getTemplate();
        cout(TwigManager::getInstance()->render("$view.html.twig", $data, _templates_ . '/' . $template . '/layout/' . $this->templateFolder), $zone);
    }
}
