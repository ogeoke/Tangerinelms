<?php

/*
 * TIGA - Training Incentive Gamification Application
 * Copyright (c) [2024] [Zercom Systems]
 * License: https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * TIGA Event Handler class.
 */
final class TigaEventHandler
{
    public const PRIORITY_CORE = 0;
    public const PRIORITY_DEFAULT = 100;

    /**
     * Event dispatcher.
     *
     * @var EventDispatcher
     */
    private $dispatcher;

    /**
     * Initialize event dispatcher.
     */
    public function __construct()
    {
        $this->dispatcher = new EventDispatcher();
    }

    /**
     * Trigger an event.
     *
     * @param string $eventName
     * @param array  $arguments
     *
     * @return array
     */
    public function trigger($eventName, $arguments = [])
    {
        $event = new \Symfony\Component\EventDispatcher\GenericEvent(null, $arguments);
        $this->dispatcher->dispatch($event, $eventName);

        return $event->getArguments(); // Return the arguments passed to the event
    }



    /**
     * Add a new listener for the event.
     *
     * @param string   $eventName
     * @param callable $listener
     * @param int      $priority
     *
     * @return void
     */
    public function listen($eventName, $listener, $priority = self::PRIORITY_DEFAULT)
    {
        $this->dispatcher->addListener($eventName, $listener, $priority);
    }
}
