<?php

/*
 * Proctoring
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\Proctoring;

use Forma;
use FormaLms\lib\Get;
use stdClass;
use \Form;

class Proctoring
{
    private $recordCamera = false;
    private $recordScreen = false;
    private $recordingMode = "";

    public function name()
    {
        return Plugin::getName();
    }

    public function __construct()
    {
        $this->recordCamera = (Get::sett('Proctoring_record_camera') === 'on') ? true : false;
        $this->recordScreen = (Get::sett('Proctoring_record_screen') === 'on') ? true : false;
        $this->recordingMode = ($this->recordCamera && $this->recordScreen) ? 'both' : (($this->recordCamera) ? 'camera' : (($this->recordScreen) ? 'screen' : ''));

    }

    public function getSettingGui($idTest){
        require_once _base_ . '/lib/lib.form.php';
        if(empty($idTest)){
            return '';
        }
        $enable_proctoring=  $this->isProctoringEnabledForTest($idTest);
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

    public function getProcturingRuleGui($idTest){
        if(!$this->settingsEnabled() || empty($idTest)){
            return '';
        }

        if(!$this->isProctoringEnabledForTest($idTest)){
            return '';
        }
        $ruleText = '<h3>Exam Proctoring Rules</h3>
                    <div class="rule-text">
                        <p>Before starting the exam, you must agree to the following proctoring rules:</p>
                        <ul class ="test_info_list">
                            <li>You must not use any unauthorized materials or aids during the exam.</li>
                            <li>You must not communicate with anyone else during the exam.</li>
                            <li>You must keep your webcam on and positioned so that your face and hands are visible throughout the exam.</li>
                            <li>You must not leave the exam environment until you have completed and submitted your exam.</li>
                            <li>You understand that any violation of these rules may result in penalties, including disqualification from the exam.</li>
                        </ul>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" value="1" id="accept-checkbox" required="required">
                        <label class="form-check-label" for="accept-checkbox">
                        I agree to abide by the proctoring rules
                        </label>
                    </div>

                    <br><br>';

        return $ruleText;
    }

    public function settingsEnabled(){
        return $this->recordCamera || $this->recordScreen;
    }

    public function startProctoring($idTest){
        if(empty($this->recordingMode) || !$this->isProctoringEnabledForTest($idTest)){
            return "";
        }

        $pluginPath = Get::abs_path(_plugins_);
        $loaderContent = file_get_contents(_plugins_.'/Proctoring/proctoring_loader.html');
        $jsScript = $loaderContent . '<script defer>loadScripts("'.$pluginPath.'");';
        $jsScript.= file_get_contents(_plugins_.'/Proctoring/proctoring.js');
        $jsScript.= '
        document.getElementById("container").classList.add("hidden");
        var proctoringPopup;
        var streamingInProgress = false;

        // wait a bit for the popup has the time to set our video src
        if (!streamingInProgress) {
            const popupWidth = 1024;
            const popupHeight = 569;
            const leftPos = (window.screen.width - popupWidth) / 2;
            const topPos = (window.screen.height - popupHeight) / 2;
            const features = `width=${popupWidth},height=${popupHeight},left=${leftPos},top=${topPos},directories=no,titlebar=no,toolbar=no,location=no,status=no,menubar=no,resizable=no`;
            proctoringPopup = window.open("", "ProctoringWindow", features);
            if(proctoringPopup){
                proctoringPopup.document.title="PROCTORING VIDEO PREVIEW";
                if (proctoringPopup.proctoringStream !== undefined) {
                    proctoringPopup.updateCameraPreview();
                    streamingInProgress =true;
                    document.getElementById("container").classList.remove("hidden");
                } else {
                    //Fetch content from another file
                    fetch("'.$pluginPath.'Plugins/Proctoring/proctoring-viewer.html")
                    .then(response => response.text())
                    .then(html => {
                        // update the popup window document with the fetched HTML content
                        proctoringPopup.document.write(html);
                        proctoringPopup.loadScripts("'.$pluginPath.'");
                        proctoringPopup.requestPermissionAndStartRecording("'.$this->recordingMode.'");
                        streamingInProgress =true;
                    })
                    .catch(error => showError(error,"Error fetching file"));
                }
            }else{
                showError("Please allow popup in your browser to continue","Error: Popup blocked");
            }
        }
        </script>';
        return $jsScript;

    }

    public function isProctoringEnabledForTest($idTest){
        if(empty($idTest)){
            return false;
        }
        [$enable_proctoring]= sql_fetch_row(sql_query("
            SELECT enable_proctoring
            FROM %lms_test
            WHERE idTest = '" . $idTest . "'"));

        return (bool)$enable_proctoring;
    }
}
