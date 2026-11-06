<?php

class Notification {
    const SUCCESS = 'success';
    const ERROR = 'error';
    const WARNING = 'warning';
    const INFO = 'info';

    public static function add($type, $message, $title = '', $options = []) {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        if (!$session->has("notifications")) {
            $session->set('notifications', []);
            $session->save();
        }

        $defaultOptions = [
            'position' => 'top-right',
            'loaderBg' => '#ff6849',
            'hideAfter' => 8000,
            'stack' => 6
        ];

        $notifications = $session->get('notifications',[]);

        $notifications[] = [
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'options' => array_merge($defaultOptions, $options)
        ];
        $session->set('notifications', $notifications);
        $session->save();
    }

    public static function get() {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        if ($session->has("notifications")) {
            $notifications = $session->get('notifications',[]);
            $session->remove('notifications');
            $session->save();
            return $notifications;
        }

        return [];
    }

    public static function success($message, $title = 'Success', $options = []) {
        self::add(self::SUCCESS, $message, $title, $options);
    }

    public static function error($message, $title = 'Error', $options = []) {
        self::add(self::ERROR, $message, $title, $options);
    }

    public static function warning($message, $title = 'Warning', $options = []) {
        self::add(self::WARNING, $message, $title, $options);
    }

    public static function info($message, $title = 'Info', $options = []) {
        self::add(self::INFO, $message, $title, $options);
    }
}