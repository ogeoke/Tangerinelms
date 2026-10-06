<?php
declare(strict_types=1);

use Tangerine365\lib\Encryption\SSLEncryption;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/api/lib/lib.api.php';
require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.course.php');
require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.subscribe.php');
require_once _base_. '/appCore/models/HomepageAdm.php';



class Webpages_API extends API
{
    public function __construct()
    {
        //do not request auth code or won't log user at beginning
        parent::__construct();
        $this->needAuthentication = false;
    }
    public function index(): array
    {
        try{
            $query = 'SELECT * FROM %lms_webpages WHERE publish = 1';
            $res = sql_query($query);

            $external_pages = [];
            while (list($id_page, $title, $description) = sql_fetch_row($res)) {
                $external_pages[] = ["id" => $id_page, "title" => $title, "description" => stripslashes($description)];
            }

            return ["success" => "true", "message" => "External pages retrieved successfully", "data" => $external_pages];

        } catch (\Exception $e){
            http_response_code(500);
            return ["success" => false, "message" => $e->getMessage()];
        }
        
    }
}