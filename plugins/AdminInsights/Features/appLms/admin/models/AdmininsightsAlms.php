<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

/** The plugin keeps no data of its own; the framework expects a model class for the route, and the Administrator Profile lists its permission (view). */
class AdmininsightsAlms
{
    public function getPerm()
    {
        return ['view' => 'standard/view.png'];
    }
}
