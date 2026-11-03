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

//require_once(_base_.'/lib/lib.utils.php');
require_once $GLOBALS['where_scs'] . '/lib/lib.utils.php';

require_once _base_ . '/lib/lib.json.php';
require_once $GLOBALS['where_scs'] . '/lib/lib.emoticons.php';

require_once $GLOBALS['where_scs'] . '/modules/video_conference/lib/resource.main.php';
require_once $GLOBALS['where_scs'] . '/modules/video_conference/lib/resource.chat.php';
require_once $GLOBALS['where_scs'] . '/modules/video_conference/lib/resource.user.php';
require_once $GLOBALS['where_scs'] . '/modules/video_conference/lib/resource.room.php';
