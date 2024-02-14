<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden');

class ProctoringController extends LmsController
{
    public const mod_name = 'proctoring';

    protected $model;

    protected $json;

    public function init()
    {
        parent::init();

        $this->json = new Services_JSON();
        $this->model = new ProctoringModel();
    }

    public function saverecording(){
        $response = [
            'success' => false,
            'message' => 'An error occured while saving proctoring video',
        ];

        $videoData = FormaLms\lib\Get::req('proctoringvideo', DOTY_MIXED, '');
        $idTrack = FormaLms\lib\Get::req('idTrack', DOTY_INT, '');

        // Remove the "data:image/png;base64," prefix from the base64 string
        $videoData = str_replace('data:video/mp4;base64,', '', $videoData);

        // Check if the video blob data exists in the request
        if($videoData && $idTrack) {
            //get previously stored procturing video if it exist
            $proctoringVideoPath = $this->getProctoringVideoPath($idTrack);

            // Decode the base64-encoded video blob data
            $videoBlob = base64_decode($videoData);

            // Path to the folder where you want to save the video files
            $uploadDirectory = _files_lms_ . '/proctoring/';
            // var_dump($uploadDirectory);
            if (!file_exists($uploadDirectory)) {
                mkdir($uploadDirectory, 0777, true);
            }

            // Generate a unique filename for the video file
            $dateTime = date('Ymd_His');
            $fileName = 'proctoring_video_' . $dateTime . '_' . uniqid() . '.mp4';


            // Save the video blob data to a file in the specified upload directory
            $filePath = $uploadDirectory . $fileName;
            $dbFilePath =  _folder_files_ . '/' . _folder_files_lms_ . '/proctoring/' . $fileName;
            try {
                if(file_put_contents($filePath, $videoBlob) && $this->model->updateTestIdTrack($idTrack, $dbFilePath)) {
                    if(!empty($proctoringVideoPath) && file_exists(_base_."/".$proctoringVideoPath)){
                        unlink(_base_."/".$proctoringVideoPath);
                    }
                    // Video file saved successfully
                    $response = [
                        'success' => true,
                        'message' => 'Proctoring Video file saved successfully',
                        'filepath' => $filePath
                    ];
                } else {
                    // Error occurred while saving the video file
                    $response = [
                        'success' => false,
                        'message' => 'Failed to save proctoring video file'
                    ];
                }
            } catch (\Exception $ex) {
                $response = [
                    'success' => false,
                    'message' => $ex->getMessage()
                ];
            }

        } else {
            // Video blob data is missing
            $response = [
                'success' => false,
                'message' => 'No proctoring video data received'
            ];
        }
        echo $this->json->encode($response);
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

}
