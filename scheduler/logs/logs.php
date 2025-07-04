<?php

Class Logs{
    public static function log($filename, $status, $retries, $error =''){
        $date = date("Y-m-d H:i:s");
        $query = "INSERT INTO logs ('filename', 'status','retries','error', 'create_date') VALUES ('$filename', '$status', '$retries','$error', '$date')";
        $result = sql_query($query);
    }

    public function logLastRunTime(){
        $date = date("Y-m-d H:i:s");
    }

}
