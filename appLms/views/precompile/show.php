<div class="std_block">
  <?php

  echo $result_message;

  echo Form::openForm('precompile_form', 'index.php?r=precompile/set', null, null, 'multipart/form-data');

  if (!$fields_checked && Tangerine365\lib\Get::sett('request_mandatory_fields_compilation', 'on') === 'on') {
    foreach ($fieldlist->getUserMandatoryFields(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt()) as $id_field => $m_field) {
      echo $fieldlist->playFieldForUser(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(), $id_field, false, true);
    }
  }

  echo Form::getBreakRow();

  echo '
  <div class="homepage__dataPrivacy">
    <h4 class="forma-button" data-hover-effect="none" style="margin-bottom: 20px"> DATA PROTECTION POLICY</h4>
    <div class="homepage__dataPrivacy-content">
      <div class="homepage__dataPrivacy-content__policy">
        <span>' . $policy_text . '</span>
        <div style="margin-top: 10px;"><strong>If you have any question, contact your administrator.</strong></div>
        <div class="homepage__dataPrivacy-content__agree" style="font-size: 1.4rem;">
          ' . Form::getHidden('policy_id', 'policy_id', $policy_id) . '
          ' . Form::getCheckbox('Agree', 'accept_policy', 'accept_policy', 1, false) . '
          <button type="submit" id="save" name="save" value="Save Changes" class="forma-button forma-button-v1" >Save Changes</button>
        </div>
      </div>
      <div class="homepage__dataPrivacy-content__imgContainer">
        <img width="65%" src="../templates/standard/images/dataPrivacy-hero.png" alt="data-policy hero"/>
      </div>
    </div>
    ' . Form::getBreakRow() . '
  </div>';

  echo Form::closeForm();

  ?>
</div>