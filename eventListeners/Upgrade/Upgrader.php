<?php
namespace Tangerine365\eventListeners\Upgrade;


abstract class Upgrader {

    public function __construct(array $params) {

    }

    abstract public function run();
}