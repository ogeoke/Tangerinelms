<?php

if (!function_exists('isCloudInstance')) {
  function isCloudInstance(): bool
  {
    $instance = \EnvUtil::getEnv('APP_INSTANCE');

    return strtolower($instance) === 'cloud';
  }
}

if (!function_exists('getTenantIdColumnQuery')) {
  function getTenantIdColumnQuery()
  {
    $dbTables = [
      'core_user',
      'core_user_temp',
      'core_mail_configs',
      'core_mail_templates',
      'core_message',
      'core_newsletter',
      'core_setting',
      'core_system_variables',
      'core_task',
      'core_user_file',
      'core_user_log_attempt',
      'dashboard_layouts',
      'learning_advice',
      'learning_assessment_rule',
      'learning_catalogue',
      'learning_category',
      'learning_certificate',
      'learning_classroom',
      'learning_class_location',
      'learning_communication',
      'learning_communication_category',
      'learning_competence',
      'learning_competence_category',
      'learning_course',
      'learning_coursepath',
      'learning_coursereport',
      'learning_courseuser',
      'learning_courseuser_deleted',
      'learning_course_date',
      'learning_course_editions',
      'learning_faq',
      'learning_faq_cat',
      'learning_course_file',
      'learning_forum',
      'learning_glossary',
      'learning_homerepo',
      'learning_htmlfront',
      'learning_htmlpage',
      'learning_link_cat',
      'learning_news_internal',
      'learning_notes',
      'learning_link',
      'learning_poll',
      'learning_repo',
      'learning_report',
      'learning_webpages',
      'learning_test',
    ];
    $output = [];
    foreach ($dbTables as $table) {
      $dbDriver = getDatabaseDriver();
      if ($dbDriver == 'mssql') {
        $sql = "ALTER TABLE [$table] ADD tenant_id INT NULL";
      } else if ($dbDriver == 'mysqli') {
        $sql = "ALTER TABLE $table ADD COLUMN tenant_id INT UNSIGNED NULL";
      }
      $output[] = $sql;
    }

    return $output;
  }
}

if (!function_exists('getPrivacyPolicyText')) {
  function getPrivacyPolicyText()
  {
    $precompileLms = new PrecompileLms();

    return '
    <div class="modal fade" id="privacyPolicyModal" tabindex="-1" role="dialog" aria-labelledby="privacyPolicyModalTitle" aria-hidden="false" style="background: hsla(0, 0%, 90%, 0.584);">
      <div class="modal-dialog modal-dialog-centered modal-lg p-5" role="document">
        <div class="modal-content">
          <div class="modal-header primary-bg text-white">
            <h3 class="modal-title text-center text-white" id="privacyPolicyModalTitle">Privacy Policy</h3>
            <button type="button" class="close" data-dismiss="modal"  style="color: var(--primary-color);">
              <span aria-hidden="true" style="font-size: 4rem;">&times;</span>
            </button>
          </div>

          <div class="modal-body">
            ' . $precompileLms->getPrivacyPolicyText() . '
          </div>
        </div>
      </div>
    </div>
    ';
  }
}

if (!function_exists('nameToDomain')) {
  function nameToDomain($name, $suffix = '', $separator = '')
  {
    return strtolower(str_replace(' ', $separator, $name)) . $suffix;
  }
}

if (!function_exists('generateToken')) {
  function generateToken($length = 6)
  {
    $characters = "ABCDEFGHJKMNOPQRSTUVWXYZ123456789";
    $charactersLength = strlen($characters);

    if ($length > $charactersLength) {
      $length = $charactersLength;
    }

    $shuffledCharacters = str_shuffle($characters);

    $verificationToken = substr($shuffledCharacters, 0, $length);

    return $verificationToken;
  }
}
