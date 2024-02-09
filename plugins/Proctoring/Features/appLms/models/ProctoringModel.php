<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

class ProctoringModel extends Model
{
        protected $db;
    public function __construct()
    {
        $this->db = \FormaLms\db\DbConn::getInstance();
        parent::__construct();
    }

    public function updateTestIdTrack($idTrack,$videoPath){
        if(empty($idTrack) || empty($videoPath)){
            return false;
        }
        $query = "UPDATE learning_testtrack SET proctoring_video_path='$videoPath' WHERE idTrack=$idTrack";
        return sql_query($query);
    }
}
