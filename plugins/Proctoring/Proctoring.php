<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Proctoring;

use Tangerine365\lib\Get;
use \Form;

class Proctoring
{
    private $recordCamera = false;
    private $recordScreen = false;
    private $recordingMode = "";
    private $proctoringRules = "";

    public function name()
    {
        return Plugin::getName();
    }

    public function __construct()
    {
        $this->recordCamera = (Get::sett('Proctoring_record_camera') === 'on') ? true : false;
        $this->recordScreen = (Get::sett('Proctoring_record_screen') === 'on') ? true : false;
        $this->recordingMode = ($this->recordCamera && $this->recordScreen) ? 'both' : (($this->recordCamera) ? 'camera' : (($this->recordScreen) ? 'screen' : 'none'));
        $this->proctoringRules = Get::sett('Proctoring_rules', '<ul class ="test_info_list">
        <li>You must not close the recording window.</li>
        <li>You must not use any unauthorized materials or aids during the exam.</li>
        <li>You must not communicate with anyone else during the exam.</li>
        <li>You must keep your webcam on and positioned so that your face and hands are visible throughout the exam.</li>
        <li>You must not leave the exam environment until you have completed and submitted your exam.</li>
        <li>You understand that any violation of these rules may result in penalties, including disqualification from the exam.</li>
    </ul>');
    }

    public function getSettingGui($idTest)
    {
        require_once _base_ . '/lib/lib.form.php';
        if (empty($idTest)) {
            return '';
        }
        $enable_proctoring = $this->isProctoringEnabledForTest($idTest);
        $section_str = Form::getOpenFieldset("4 - Test Proctoring");
        $section_str .= 'Enable proctoring<br />';
        $section_str .= '<input class="valign_middle" type="radio" id="enable_proctoring_no" name="enable_proctoring" value="0"' . (!$enable_proctoring ? '  checked="checked"' : '') . ' /> ';
        $section_str .= '<label for="enable_proctoring_no">NO</label>&nbsp;&nbsp;';
        $section_str .= '<input class="valign_middle" type="radio" id="enable_proctoring_yes" name="enable_proctoring" value="1"' . ($enable_proctoring ? '  checked="checked"' : '') . ' /> ';
        $section_str .= '<label for="enable_proctoring_yes">YES</label>';
        $section_str .= '<br /><br />';
        $section_str .= Form::getCloseFieldset();

        return $section_str;
    }

    public function getProcturingRuleGui($idTest)
    {
        if (!$this->settingsEnabled() || empty($idTest)) {
            return '';
        }

        if (!$this->isProctoringEnabledForTest($idTest)) {
            return '';
        }
        $ruleText = '<h3>Proctoring Rules</h3>
                    <div class="rule-text">
                        <p>Before starting the exam, you must agree to the following proctoring rules:</p>
                       ' . $this->proctoringRules . '
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" value="1" id="accept-checkbox" required="required">
                        <label class="form-check-label" for="accept-checkbox">
                        I agree to abide by the proctoring rules
                        </label>
                    </div>
                    <br>';
        $modalContent = $this->launchDeviceTestModal();

        return $ruleText . $modalContent;
    }

    public function settingsEnabled()
    {
        $faceDetection = (Get::sett('Proctoring_face_detection') === 'on') ? true : false;
        $fullscreenDetection = (Get::sett('Proctoring_fullscreen_detection') === 'on') ? true : false;
        $tabswitchDetection = (Get::sett('Proctoring_tabswitch_detection') === 'on') ? true : false;
        $multipleMonitors = (Get::sett('Proctoring_multiplemonitors_detection') === 'on') ? true : false;
        $recordCamera = (Get::sett('Proctoring_record_camera') === 'on') ? true : false;
        $recordScreen = (Get::sett('Proctoring_record_screen') === 'on') ? true : false;

        return $recordCamera || $recordScreen || $faceDetection || $fullscreenDetection || $tabswitchDetection || $multipleMonitors;
    }


    public function startProctoring($idTest)
    {
        if (empty($this->recordingMode) || !$this->isProctoringEnabledForTest($idTest)) {
            return "";
        }

        $faceDetection = (Get::sett('Proctoring_face_detection') === 'on') ? true : false;
        $fullscreenDetection = (Get::sett('Proctoring_fullscreen_detection') === 'on') ? true : false;
        $tabswitchDetection = (Get::sett('Proctoring_tabswitch_detection') === 'on') ? true : false;
        $multipleMonitors = (Get::sett('Proctoring_multiplemonitors_detection') === 'on') ? true : false;
        $recordCamera = (Get::sett('Proctoring_record_camera') === 'on') ? true : false;
        $recordScreen = (Get::sett('Proctoring_record_screen') === 'on') ? true : false;
        $violationInterval = Get::sett('Proctoring_violation_interval' , 5000);


        $curUser = \Tangerine365\lib\Tangerine365User::getCurrentUser();
        $proctorUserName = $curUser->getFirstName() . ' ' . $curUser->getLastName();

        $pluginPath = Get::abs_path(_plugins_);
        $loaderContent = file_get_contents(_plugins_ . '/Proctoring/proctoring_loader.html');

        \Util::get_js(Get::rel_path('base') . '/plugins/Proctoring/proctoring.js?v='.time(), true, true);
        \Util::get_js(Get::rel_path('base') . '/plugins/Proctoring/faceapi/face-api.js?v='.time(), true, true);

        $jsScript = $loaderContent . '<script defer>loadScripts("' . $pluginPath . '");';
        //$jsScript .= file_get_contents(_plugins_ . '/Proctoring/proctoring.js');
        $jsScript .= '
        var pluginPath = "' . $pluginPath . '";
        var proctorUserName = "' . $proctorUserName . '";
        var faceDetection = ' . json_encode($faceDetection) .';
        var fullscreenDetection = ' . json_encode($fullscreenDetection) .';
        var tabswitchDetection = ' . json_encode($tabswitchDetection) .';
        var multipleMonitors = ' . json_encode($multipleMonitors) .';
        var recordCamera = ' . json_encode($recordCamera) .';
        var recordScreen = ' . json_encode($recordScreen) .';
        var recordingMode = ' . json_encode($this->recordingMode) .';
        var violationInterval = ' . json_encode((int)$violationInterval * 1000) .';
        document.getElementById("content-container").classList.add("hidden");
        // wait a bit for the popup has the time to set our video src
        proctoringSaveConsent();
        if (!streamingInProgress) {
            loadProctoringWindow(pluginPath, null, "' . $this->recordingMode . '");
        }
        </script>';
        return $jsScript;

    }

    /** true when the attempt was failed because of its violations (the limit set in the Proctoring settings, with the action "fail"): the test result then counts as failed */
    public function isFailedByProctoring($idTrack)
    {
        require_once __DIR__ . '/Features/lib/ProctoringReview.php';

        return \ProctoringReview::isFailed((int) $idTrack);
    }

    public function isProctoringEnabledForTest($idTest)
    {
        if (empty($idTest)) {
            return false;
        }
        [$enable_proctoring] = sql_fetch_row(sql_query("
            SELECT enable_proctoring
            FROM %lms_test
            WHERE idTest = '" . $idTest . "'"));

        return (bool) $enable_proctoring;
    }

    public function launchDeviceTestModal()
    {
        $modalContent =
            '<div id="deviceTestModal" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="deviceTestModalLabel" aria-hidden="true">
            <div class="modal-dialog" role="document">
                <div class="modal-content">
                <div class="modal-header primary-bg secondary-text">
                    <h3 class="modal-title text-center secondary-text" id="deviceTestModalLabel">Camera and Sound Test</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <video style="width:100%;" id="video" autoplay controls></video>
                    <audio style="width:100%;" id="audio" autoplay controls></audio>
                    <div>
                    <button type="button" class="forma-button" onclick="testCamera()">Test Camera</button>
                    <button type="button" class="forma-button" onclick="testSound()">Test Sound</button>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="forma-button" data-bs-dismiss="modal">Close</button>
                </div>
                </div>
            </div>
        </div>
        <button type="button" class="forma-button" data-bs-toggle="modal" data-bs-target="#deviceTestModal">
            Test Camera and Sound
        </button><br/><br/>
        <script>
            var videoStream;
            var audioStream;
            $("#deviceTestModal").on("shown.bs.modal", function () {
                testCamera();
            });
            $("#deviceTestModal").on("hidden.bs.modal", function () {
                if (videoStream) {
                    videoStream.getTracks().forEach(track => track.stop());
                  }
                  if (audioStream) {
                    audioStream.getTracks().forEach(track => track.stop());
                  }
            });

            async function testCamera() {
                try {
                    videoStream = await navigator.mediaDevices.getUserMedia({ video: true });
                    document.getElementById("video").srcObject = videoStream;
                    alert("Camera test successful!");
                } catch (err) {
                    console.error("Error accessing camera:", err);
                    alert("Failed to access camera. Please check your settings and try again.");
                }
            }
            async function testSound() {
                try {
                    audioStream = await navigator.mediaDevices.getUserMedia({ audio: true });
                    document.getElementById("audio").srcObject = audioStream;
                    alert("Sound test successful!");
                } catch (err) {
                    console.error("Error accessing microphone:", err);
                    alert("Failed to access microphone. Please check your settings and try again.");
                }
            }
        </script>
        ';

        return $modalContent;
    }

    public function getProctoringSummaryModal(){
        return file_get_contents(_plugins_ . '/Proctoring/Features/appLms/views/proctoring/violation_summary.html');
    }
}