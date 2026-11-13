<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _lms_ . '/class.module/track.link.php';

/** Same tracking as a link (one materials_track row per learner and object), under its own object type. */
class Track_Video extends Track_Link
{
    public function __construct($idTrack)
    {
        $this->objectType = 'video'; // read by Track_Object's constructor
        Track_Object::__construct($idTrack);
    }
}
