<?php
/*
 * LicenseManager
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\LicenseManager;

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

require_once _base_ . '/lib/lib.form.php';
use Form;

class Licmgr
{
    private const RESTRICTED_TOKENS = [
        'add',
        'mod',
        'del',
        'add_org',
        'mod_org',
        'del_org',
        'associate_user',
        'approve_waiting_user',
        'creategroup',
        'editgroup',
        'deletegroup',
        'associate_group',
        'createuser_org_chart',
        'edituser_org_chart',
        'deluser_org_chart',
        'subscribe',
        'moderate',
        'assign',
        'release'
    ];

    private const NO_LICENSE = 0;
    private const VALID_LICENSE = 1;
    private const EXPIRED_LICENSE = 2;
    private const INVALID_LICENSE = 3;
    private const EXPIRY_WARNING = 4;
    private const GRACE_PERIOD = 5;

    private static function decryptLicenseKey($serialKey, $licenseKey) {
        $encryptedData = urldecode(base64_decode($licenseKey));

        $decryptedData = openssl_decrypt($encryptedData, 'AES-256-CBC', $serialKey, 0, substr(hash('sha256', $serialKey), 0, 16));

        return json_decode($decryptedData, true);
    }

    private static function getLicenseKeys(){
        $serialKey = \Tangerine365\lib\Get::sett('serial_key','');
        $licenseKey = \Tangerine365\lib\Get::sett('license_key','');

        return ['serialKey' => $serialKey, 'licenseKey' => $licenseKey];
    }

    public static function getRegisteredUsers()
    {
        $aclManager = \Tangerine365\lib\Tangerine365::getAclManager();
        $specialUsers = getSpecialUsersArray();

        $excludeUsersArr = array_map(fn($user) => "'" . $aclManager->absoluteId($user) . "'", $specialUsers ?? []);
        $excludeUsers = $excludeUsersArr ? implode(',', $excludeUsersArr) : '';

        $excludeCondition = $excludeUsers ? " AND userid NOT IN ($excludeUsers)" : '';
        $query = "SELECT COUNT(idst) AS total_users FROM core_user WHERE userid != '/Anonymous' $excludeCondition";

        $result = sql_query($query);
        $totalUsers = $result && sql_num_rows($result) > 0 ? sql_fetch_assoc($result)['total_users'] : 0;

        return $totalUsers;
    }

    public static function getLicenseInfo() {
        $serialKey = \Tangerine365\lib\Get::sett('serial_key','');
        $licenseKey = \Tangerine365\lib\Get::sett('license_key','');
        $licenseStatus = self::NO_LICENSE;
        $licenseStatusText = 'Inactive';
        $output = [
            'serialKey' => $serialKey,
            'licenseKey' => $licenseKey,
            'clientName' => '',
            'clientId' => '',
            'licenseDate' => '',
            'duration' => '',
            'max_allowed_users' => '3',
            'expiryDate' => '',
            'licenseStatus' => self::NO_LICENSE,
            'licenseStatusText' => 'Inactive',
            'daysToExpiry' => null,
        ];

        if (empty($serialKey) || empty($licenseKey)) {
            return $output;
        }

        $licenseData = self::decryptLicenseKey($serialKey, $licenseKey);
        if (empty($licenseData)) {
            $output['licenseStatus'] = self::INVALID_LICENSE;
            $output['licenseStatusText'] = 'Invalid';
        } else {
            $expiryDate = new \DateTime($licenseData['expiry_date']);
            $licenseDate = new \DateTime($licenseData['license_date']);
            $currentDate = new \DateTime();

            $interval = $currentDate->diff($expiryDate);
            $daysToExpiry = (int)$interval->format('%r%a');

            if ($daysToExpiry > 30) {
                $licenseStatus = self::VALID_LICENSE; // License is valid and not near expiry
                $licenseStatusText = 'Active';
            } elseif ($daysToExpiry >= 0) {
                $licenseStatus = self::EXPIRY_WARNING; // License will expire soon
                $licenseStatusText = 'Expiry Warning';
            } elseif ($daysToExpiry >= -30) {
                $licenseStatus = self::GRACE_PERIOD; // License expired but within grace period
                $licenseStatusText = 'Grace Period';
            } else {
                $licenseStatus = self::EXPIRED_LICENSE; // License expired and grace period exceeded
                $licenseStatusText = 'Expired';
            }

            $maxAllowedUsers = $licenseData['max_allowed_users'] && $licenseData['max_allowed_users'] > 0 ? $licenseData['max_allowed_users'] : 'Unlimited';


            $output = [
                'serialKey' => $serialKey,
                'licenseKey' => $licenseKey,
                'clientName' => $licenseData['client_name'],
                'clientId' => $licenseData['client_id'],
                'licenseDate' => $licenseDate->format('M. d, Y'),
                'duration' => $licenseData['duration'] . ' days',
                'max_allowed_users' => $maxAllowedUsers,
                'expiryDate' => $expiryDate->format('M. d, Y'),
                'licenseStatus' => $licenseStatus,
                'licenseStatusText' => $licenseStatusText,
                'daysToExpiry' => $daysToExpiry,
            ];
        }

        return $output;
    }

    public static function validateLicenseKey($renderModal = false) {
        $licenseInfo = self::getLicenseInfo();
        $licenseStatus = $licenseInfo['licenseStatus'];
        $daysToExpiry = $licenseInfo['daysToExpiry'];

        if ($renderModal) {
            switch ($licenseStatus) {
                case self::NO_LICENSE:
                    self::renderLicenseModal();
                    break;
                case self::EXPIRED_LICENSE:
                    self::renderLicenseMessageModal(
                        'License Expired',
                        'Your license has expired. Access to certain operation in this module will be restricted. Please update your license to regain full access.'
                    );
                    break;
                case self::INVALID_LICENSE:
                    self::renderLicenseMessageModal(
                        'Invalid License',
                        'Invalid license detected. Access to certain operation in this module will be restricted. Please update your license to regain full access.'
                    );
                    break;
                case self::EXPIRY_WARNING:
                        self::renderLicenseMessageModal(
                            'License Expiry Warning',
                            'Your license will expire in ' . $daysToExpiry . ' days. Please renew to ensure uninterrupted access.'
                        );
                        break;
                case self::GRACE_PERIOD:
                    self::renderLicenseMessageModal(
                        'Grace Period Active',
                        'Your license has expired, but you are within the 30-day grace period. Please update your license to avoid restrictions.'
                    );
                    break;
            }
        }

        return $licenseStatus;
    }

    public static function isLicenseValid($serialKey, $licenseKey)
    {
        $licenseData = self::decryptLicenseKey($serialKey, $licenseKey);

        return !empty($licenseData) && isset($licenseData['expiry_date']);
    }

    public static function renderLicenseModal($show = true, $return = false) {
        $license = self::getLicenseKeys();
        $infoDiv = '';
        if(!self::isActive()){
            $infoDiv = '<div class="alert alert-warning" id="license_infodiv" role="alert">
                          <span id="license_infomsg">Invalid/No license detected, please update your license info below!</span>
                        </div>';
        }
        $html = '
        <div class="modal fade" tabindex="-1" role="dialog" id="license-modal" data-bs-backdrop="static">
            <div class="modal-dialog modal-dialog-centered" role="document">
                ' . Form::openForm('licenseForm', 'index.php?r=alms/licmgr/savelicense', false, false, "multipart/form-data") . '
                <div class="modal-content">
                    <div class="modal-header primary-bg secondary-text">
                        <span class="modal-title">Licensing & Activation</span>
                        <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        ' . $infoDiv . '
                        <div class="alert alert-danger hidden" id="license_alertdiv" role="alert">
                          <span id="license_alertmsg">An error occurred when processing your request!</span>
                        </div>
                        <label for="serial_key">Serial Key:</label>
                        <input type="text" id="serial_key" name="serial_key" value="' . $license['serialKey'] . '" required style="width: 100%; margin-bottom: 10px;">
                        <label for="license_key">License Key:</label>
                        <textarea id="license_key" name="license_key" rows="10" required style="width: 100%; margin-bottom: 10px;">' . $license['licenseKey'] . '</textarea>
                    </div>
                    <div class="modal-footer">
                        <div id="footer-btns">
                            <button type="button" class="forma-button__action forma-delete" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" id="save_license" class="forma-button">Submit</button>
                        </div>
                        <div id="loading_div" class="dialog_loading_msg hidden"><span style="float:left;">Activating License, please wait ...</span></div>
                    </div>
                </div>
                ' . Form::closeForm() . '
            </div>
        </div>

        <script>
            let licenseSaved = ' . (!empty($license['serialKey']) ? 'true' : 'false') . ';

            function addRestrictions() {
                document.addEventListener("contextmenu", preventDefaultEvent);
                document.addEventListener("click", preventDefaultEventExceptSaveLicense);
                document.addEventListener("mousedown", preventDefaultRightClick);
                document.addEventListener("keydown", preventF12);
            }

            function removeRestrictions() {
                document.removeEventListener("contextmenu", preventDefaultEvent);
                document.removeEventListener("click", preventDefaultEventExceptSaveLicense);
                document.removeEventListener("mousedown", preventDefaultRightClick);
                document.removeEventListener("keydown", preventF12);
            }

            function preventDefaultEvent(event) {
                event.preventDefault();
            }

            function preventDefaultEventExceptSaveLicense(event) {
                if (event.target.id !== "save_license") {
                    event.preventDefault();
                }
            }

            function preventDefaultRightClick(event) {
                if (event.button === 2) {
                    event.preventDefault();
                }
            }

            function preventF12(event) {
                if (event.keyCode === 123) {
                    event.preventDefault();
                }
            }

            $(document).ready(function() {';

                if($show){
                    $html .= '$("#license-modal").modal({
                            show: true,
                            backdrop: "static",
                            keyboard: false
                        });
                        addRestrictions();';
                }

                $html .= '$("#license-modal").on("hidden.bs.modal", function (e) {
                    if (!licenseSaved) {
                        alert("Some modules will be disabled without a valid license.");
                    }
                    removeRestrictions();
                });
                addRestrictions();

                document.getElementById("licenseForm").addEventListener("submit", function (e) {
                    e.preventDefault();
                    const serialKey = document.getElementById("serial_key").value;
                    const licenseKey = document.getElementById("license_key").value;
                    var loadingDiv = document.getElementById("loading_div");
                    var alertDiv = $("#license_alertdiv");
                    var alertMsg = document.getElementById("license_alertmsg");

                    var formData = new FormData();
                    formData.append("serial_key", serialKey);
                    formData.append("license_key", licenseKey);

                    loadingDiv.classList.remove("hidden");
                    $("#footer-btns").hide();

                    $.ajax({
                        type: "POST",
                        url: "index.php?r=alms/licmgr/savelicense",
                        data: formData,
                        cache: false,
                        contentType: false,
                        processData: false,
                        success: function(data) {
                            loadingDiv.classList.add("hidden");
                            $("#footer-btns").show();

                            try {
                                var response = JSON.parse(data);
                                if (response.success === true) {
                                    licenseSaved = true;
                                    alertDiv.addClass("hidden");
                                    alert(response.message);
                                    $("#license-modal").modal("hide");
                                    setTimeout(function() {
                                        window.location.reload();
                                    }, 1000);
                                } else {
                                    licenseSaved = false;
                                    alertDiv.removeClass("hidden");
                                    alertMsg.innerHTML = response.message;
                                    alert(response.message);
                                }
                            } catch (e) {
                            }
                        },
                        error: function(error) {
                            loadingDiv.classList.add("hidden");
                            $("#footer-btns").show();
                            alertDiv.removeClass("hidden");
                            alertMsg.innerHTML = "An error occurred when processing your request";
                            alert("An error occurred when processing your request");
                        }
                    });
                });
            });
        </script>';

        if($return){
            return $html;
        }
        cout($html);
    }

    public static function renderLicenseMessageModal($title="Invalid License", $message="") {
        $message = !empty($message) ? $message : 'Your license has expired or invalid. Access to certain operation in this module is restricted. Please update your license to regain full access.';
        self::renderLicenseModal(false);

        $html = '
        <div class="modal fade" tabindex="-1" role="dialog" id="expiration-modal" data-bs-backdrop="static">
            <div class="modal-dialog modal-dialog-centered" role="document">
                <div class="modal-content">
                    <div class="modal-header primary-bg secondary-text">
                        <h5 class="modal-title">' . $title . '</h5>
                        <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <p>' . $message . '</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="forma-button__action forma-delete" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="forma-button" onclick="showLicenseUpdateModal()">Update License</button>
                    </div>
                </div>
            </div>
        </div>

        <script>
            $(document).ready(function() {
                $("#expiration-modal").modal({
                    show: true,
                    backdrop: "static",
                    keyboard: false
                });

                 $("#expiration-modal").on("hidden.bs.modal", function (e) {
                    if (!$("#expiration-modal").data("keep-restrictions")) {
                        removeRestrictions();
                    }
                });

            });


            function showLicenseUpdateModal() {
                $("#expiration-modal").data("keep-restrictions", true);
                $("#expiration-modal").modal("hide");
                $("#license-modal").modal({show: true, backdrop: "static", keyboard: false});
                addRestrictions();
            }
        </script>';

        cout($html);
    }

    public static function checkPerm($token, $return_value = false)
    {
        $licenseStatus = self::validateLicenseKey(false);

        // Allow access for special users regardless of license status
        if (isSpecialUser()) {
            return true;
        }

        // Restrict access if license is NO_LICENSE, INVALID_LICENSE, or EXPIRED_LICENSE (beyond grace period)
        if (in_array($licenseStatus, [self::NO_LICENSE, self::INVALID_LICENSE, self::EXPIRED_LICENSE])
            && in_array($token, self::RESTRICTED_TOKENS)) {

            if ($return_value) {
                return false;
            } else {
                return "Your license is expired, invalid, or missing. Please update your license to access this functionality.";
            }
        }

        return true;
    }

    public static function isActive(){
        $licenseStatus =self::validateLicenseKey(false);

        if (in_array($licenseStatus, [self::NO_LICENSE, self::INVALID_LICENSE, self::GRACE_PERIOD, self::EXPIRED_LICENSE])) {
            return false;
        }

        return true;
    }

    public static function renderLicenseDetails(){
        $licenseInfo = self::getLicenseInfo();
        $statusBadge = $licenseInfo['licenseStatus'] == self::VALID_LICENSE ? 'success' : 'danger';
        $registeredUsers = self::getRegisteredUsers();

        // the dashboard's System Information card markup (dashboard-panel header, system-info rows, status badges)
        $e = static fn ($value) => ($value === null || trim((string) $value) === '') ? '&mdash;' : htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $valid = $licenseInfo['licenseStatus'] == self::VALID_LICENSE;
        $badge = $valid ? 'active' : 'suspended';
        $status = $e($licenseInfo['licenseStatusText']);
        $duration = $e($licenseInfo['duration']);
        $activation = $e($licenseInfo['licenseDate']);
        $expiry = $e($licenseInfo['expiryDate']);
        $maxUsers = $e($licenseInfo['max_allowed_users']);
        $users = number_format((int) $registeredUsers) . ' registered of ' . $maxUsers . ' allowed';
        $overLimit = self::hasExceededMaxAllowedUsers() ? '<span class="status-badge status-badge--suspended">Over limit</span>' : '';

        echo <<<HTML
            <div class="license-details">
              <header class="dashboard-panel__header">
                <div class="dashboard-title-group"><span class="dashboard-icon"><i data-lucide="key-round"></i></span>
                  <div><h2>License Details</h2>
                    <p>Plan, user allowance and validity</p></div>
                </div>
                <a href="#" id="updatelicense" role="button">Update license</a>
              </header>
              <dl class="system-info">
                <div><dt>Status</dt><dd><span class="status-badge status-badge--{$badge}">{$status}</span></dd></div>
                <div><dt>Duration</dt><dd><span>{$duration}</span></dd></div>
                <div><dt>Users</dt><dd><span>{$users}</span>{$overLimit}</dd></div>
                <div><dt>Activated</dt><dd><span>{$activation}</span></dd></div>
                <div><dt>Expires</dt><dd><span>{$expiry}</span></dd></div>
              </dl>
                  <script>
                      document.addEventListener("DOMContentLoaded", function () {
                          document.getElementById("updatelicense").addEventListener("click", function (event) {
                              event.preventDefault();
                              const licenseModal = document.getElementById("license-modal");

                              if (licenseModal) {
                                  $(licenseModal).modal({
                                      show: true,
                                      backdrop: "static",
                                      keyboard: false
                                  });
                              } else {
                                  showLoadingModal("Loading license modal, please wait...");

                                  $.ajax({
                                      url: "index.php?r=alms/licmgr/updatelicense",
                                      method: "GET",
                                      headers: {
                                          "X-Requested-With": "XMLHttpRequest"
                                      },
                                      success: function (html) {
                                          hideLoadingModal();

                                          const modalContainer = document.createElement("div");
                                          modalContainer.innerHTML = html;
                                          document.body.appendChild(modalContainer);

                                          $("#license-modal").modal({
                                              show: true,
                                              backdrop: "static",
                                              keyboard: false
                                          });

                                          const scripts = modalContainer.querySelectorAll("script");
                                          scripts.forEach(script => eval(script.textContent));
                                      },
                                      error: function () {
                                          hideLoadingModal();
                                          alert("Failed to load the license modal. Please try again.");
                                          console.error("Error loading license modal.");
                                      }
                                  });
                              }
                          });
                      });
                  </script>
            </div>
        HTML;
    }

    public static function hasExceededMaxAllowedUsers()
    {
        // Get the total registered users
        $totalUsers = self::getRegisteredUsers();

        // Get the license information
        $licenseInfo = self::getLicenseInfo();

        // Extract the max allowed users from the license info
        $maxAllowedUsers = $licenseInfo['max_allowed_users'];

        // If maxAllowedUsers is 'Unlimited', no limit is enforced
        if ($maxAllowedUsers === 'Unlimited') {
            return false;
        }

        // Compare total users with max allowed users
        return $totalUsers >= (int)$maxAllowedUsers;
    }

}
