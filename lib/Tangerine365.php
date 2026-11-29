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
namespace Tangerine365\lib;

use Tangerine365\db\DbConn;
use Tangerine365\Exceptions\PathNotFoundException;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

if (!class_exists('Model')) {
    require_once _lib_ . '/mvc/lib.model.php';
}

require_once _lib_ . '/lib.pluginmanager.php';

class Tangerine365
{
    private static ?Tangerine365 $instance = null;

    private \Tangerine365ACL $acl;

    private \Tangerine365ACLManager $aclManager;

    public static function getInstance(): Tangerine365
    {
        if (self::$instance === null) {
            $c = __CLASS__;
            self::$instance = new $c();
        }

        return self::$instance;
    }

    public function __construct()
    {
        $this->acl = new \Tangerine365ACL();
        $this->aclManager = $this->acl->getACLManager();
    }

    /**
     * @return\Tangerine365ACL
     */
    public function acl():\Tangerine365ACL
    {
        return $this->acl;
    }

    /**
     * @return\Tangerine365ACLManager
     */
    public function aclManager():\Tangerine365ACLManager
    {
        return $this->aclManager;
    }

    public static function getAcl()
    {
        return self::getInstance()->acl();
    }

    /**
     * Return an object that describe the current aclmanager.
     *
     * @return\Tangerine365ACLManager
     */
    public static function getAclManager()
    {
        return self::getInstance()->aclManager();
    }

    public static function setCourse($id_course)
    {
        require_once _lms_ . '/lib/lib.course.php';
        $GLOBALS['course_descriptor'] = new \Tangerine365Course($id_course);
    }

    /**
     * Return an object that describe the current user logged in.
     *
     * @return bool|\Tangerine365Course
     */
    public static function course()
    {
        return $GLOBALS['course_descriptor'] ?? false;
    }

    /**
     * Return the current database connector handler.
     *
     * @return DbConn
     */
    public static function db()
    {
        return \Tangerine365\db\DbConn::getInstance();
    }

    /**
     * Return an object that describe the system languages.
     *
     * @return \Tangerine365LangManager
     */
    public static function langManager()
    {
        return \Tangerine365LangManager::getInstance();
    }


    public static function usePlugins()
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();

        // the ?notuse_plugin switch only counts on the way to the login page; after that only a godadmin's session flag does
        return (empty($GLOBALS['notuse_plugin']) || $session->get('logged_in')) && empty($session->get('notuse_plugin'));
    }

    public static function useCustomScripts()
    {
        $session = Session\SessionManager::getInstance()->getSession();

        return Get::cfg('enable_customscripts', false) && (empty($GLOBALS['notuse_customscript']) || $session->get('logged_in'))
            && empty($session->get('notuse_customscript'));
    }

    /**
     * @param $path
     * @param $file
     * @param $pattern
     *
     * @return string
     * @throws PathNotFoundException
     *
     */
    public static function include($path, $file, $pattern = '/[a-zA-Z0-9._]+\.php/')
    {
        //clean file from injection in protocol xxxxxx.php
        preg_match($pattern, $file, $matches);

        if (count($matches)) {
            $path = $path . $matches[0];
        } else {
            throw new PathNotFoundException();
        }

        return static::inc($path);
    }

    /**
     * @param $file
     *
     * @return string
     * @deprecated It will become private
     *
     */
    public static function inc($file)
    {
        $file = str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $file);
        $_file = $file;

        if (substr($file, 0, strlen(_base_)) === _base_) {
            $_file = substr($file, strlen(_base_ . '/'));
        }


        $result = strpos($_file, 'templates/');
        if (strpos($_file, 'templates/') !== false) {
            $fileArray = explode('/', $_file);
            array_shift($fileArray);
            array_shift($fileArray);
            $_file = implode('/', $fileArray);
        }

        if (self::usePlugins()) {
            $plugins = \PluginManager::get_all_plugins();
            foreach ($plugins as $plugin) {
                if(isset($plugin['name'])) {
                    $plugin_folder = _plugins_ . '/' . $plugin['name'];
                    $plugin_file = "$plugin_folder/Features/$_file";
                    if (file_exists($plugin_file)) {
                        return $plugin_file;
                    }
                }
            }
        }

        if (self::useCustomScripts()) {
            $customscript_file = _base_ . "/customscripts/$_file";
            if (file_exists($customscript_file)) {
                return $customscript_file;
            }
        }

        return $file;
    }

    public static function addError(string $error): string
    {

        Session\SessionManager::getInstance()->getSession()->getFlashBag()->add('error', $error);

        return $error;
    }

    public static function removeErrors(): void
    {
        Session\SessionManager::getInstance()->getSession()->getFlashBag()->set('error', []);
    }

    public static function errorsExists(): bool
    {
        return Session\SessionManager::getInstance()->getSession()->getFlashBag()->has('error');
    }

    public static function getErrors(): array
    {
        $errors = Session\SessionManager::getInstance()->getSession()->getFlashBag()->get('error');
        return $errors;
    }

    public static function getFormattedErrors_old(): string
    {
        $errors = self::getErrors();
        $errorString = '';
        foreach ($errors as $error) {
            if (empty($errorString)) {
                $errorString .= sprintf('%s', $error);
            } else {
                $errorString .= sprintf('\n%s', $error);
            }
        }

        return $errorString;
    }

    public static function getFormattedErrors(): string
    {
        $errors = self::getErrors();
        return !empty($errors) ? implode('<br>', $errors) : '';
    }

}
