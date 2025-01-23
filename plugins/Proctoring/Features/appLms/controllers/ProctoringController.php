<?php

/**
 * ProctoringController class
 *
 * This class is responsible for handling proctoring functionality in the LMS system.
 * It extends the LmsController class and provides methods for saving proctoring videos,
 * retrieving proctoring video paths, and handling proctoring video paths.
 *
 * @package Proctoring
 * @subpackage Controllers
 * @since 2024
 * @author Zercom Systems
 * @link https://zercomsystems.com/
 * @license https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt GNU General Public License v2.0
 */

defined('IN_FORMA') or exit('Direct access is forbidden');

class ProctoringController extends LmsController
{
    public const mod_name = 'proctoring';

    protected $model;

    protected $json;

    public function __construct()
    {
        // parent::init();

        $this->json = new Services_JSON();
        $this->model = new ProctoringModel();
    }

    public function saverecording(){
        $response = [
            'success' => false,
            'message' => 'An error occurred while saving proctoring video',
        ];

        $videoData = FormaLms\lib\Get::req('proctoringvideo', DOTY_MIXED, '');
        $idTrack = FormaLms\lib\Get::req('idTrack', DOTY_INT, '');

        $videoData = str_replace('data:video/mp4;base64,', '', $videoData);

        if($videoData && $idTrack) {
            $proctoringVideoPath = $this->getProctoringVideoPath($idTrack);
            $videoBlob = base64_decode($videoData);
            $uploadDirectory = _files_lms_ . '/proctoring/';
            if (!file_exists($uploadDirectory)) {
                mkdir($uploadDirectory, 0777, true);
            }
            $filePath = $this->saveVideoToFile($videoBlob, $uploadDirectory);
            if($filePath) {
                $dbFilePath =  _folder_files_ . '/' . _folder_files_lms_ . '/proctoring/' . basename($filePath);
                $update = $this->model->updateTestIdTrack($idTrack, $dbFilePath);
                if($update) {
                    $this->handleProctoringVideoPath($proctoringVideoPath);
                    $response = [
                        'success' => true,
                        'message' => 'Proctoring Video file saved successfully',
                        'filepath' => $filePath
                    ];
                } else {
                    $response = [
                        'success' => false,
                        'message' => 'Failed to save proctoring video file'
                    ];
                }
            }
        } else {
            $response = [
                'success' => false,
                'message' => 'No proctoring video data received'
            ];
        }
        echo $this->json->encode($response);
    }

    private function saveVideoToFile($videoBlob, $uploadDirectory){
        $dateTime = date('Ymd_His');
        $fileName = 'proctoring_video_' . $dateTime . '_' . uniqid() . '.mp4';
        $filePath = $uploadDirectory . $fileName;
        $fp = fopen($filePath, 'wb');
        if($fp) {
            fwrite($fp, $videoBlob);
            fclose($fp);
            return $filePath;
        }
        return false;
    }

    private function handleProctoringVideoPath($proctoringVideoPath){
        if(!empty($proctoringVideoPath) && file_exists(_base_."/".$proctoringVideoPath)){
            unlink(_base_."/".$proctoringVideoPath);
        }
    }

    public function getProctoringVideoPath($idTrack){
        if(empty($idTrack)){
            return '';
        }
        [$proctoringVideoPath]= sql_fetch_row(sql_query("
            SELECT proctoring_video_path
            FROM learning_testtrack
            WHERE idTrack = '" . $idTrack . "'"));

        return $proctoringVideoPath;
    }

    public function reportviolation(){
        $response = [
            'success' => false,
            'message' => 'An error occurred while reporting proctoring violation',
        ];

        $postData = file_get_contents('php://input');

        $data = json_decode($postData, true);

        if ($data) {
            $violation = $data['violation'];
            $idTrack = $data['idTrack'];
            $timestamp = $data['timestamp'];
            $clearPrevious = $data['clear_previous'];

            $res = $this->model->reportViolation($violation, $idTrack, $timestamp, $clearPrevious);
            if ($res) {
                $response = [
                    'success' => true,
                    'message' => 'Proctoring violation recorded successfully',
                ];
            }
        } else {
            $response = [
                'success'=> false,
                'message'=> 'Invalid data received',
            ];
        }

        echo $this->json->encode($response);
    }

    public function getViolations() {
        $response = [
            'success' => false,
            'message' => 'An error occurred while retrieving proctoring violation',
        ];

        $postData = file_get_contents('php://input');

        $data = json_decode($postData, true);

        if ($data) {
            $idTrack = $data['idTrack'];

            $res = $this->model->getViolations($idTrack);
            if($res){
                $response = [
                    'success' => true,
                    'message' => 'Proctoring violation retrieved successfully',
                    'data' => $res
                ];
            }
        } else {
            $response = [
                'success'=> false,
                'message'=> 'An error occurred while retrieving the violations',
            ];
        }

        echo $this->json->encode($response);
    }

}