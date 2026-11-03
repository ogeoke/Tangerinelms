<?php echo getTitleArea(Lang::t('_CHOOSE_NEW_PASSWORD', 'register')); ?>
<div class="std_block">
  <?php echo getBackUi('index.php', Lang::t('_BACK', 'standard')); ?>
  <ul class="reg_instruction">
    <?php if ($pass_max_time_valid) { ?>
      <li><?php echo Lang::t('_NEWPWDVALID', 'register', ['[valid_for_day]' => $pass_max_time_valid]); ?></li>
    <?php } ?>
    <?php if ($pass_min_char) { ?>
      <li><?php echo Lang::t('_REG_PASS_MIN_CHAR', 'register', ['[min_char]' => $pass_min_char]); ?></li>
    <?php } ?>
    <?php if ($pass_alfanumeric) { ?>
      <li><?php echo Lang::t('_REG_PASS_MUST_BE_ALPNUM', 'register', $pass_alfanumeric); ?></li>
    <?php } ?>
  </ul>
  <?php
  echo Form::openForm('new_password', Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _newpwd_)
    . ($msg ? "<p class='reg_err_data'>" . $msg . '</p>' : '')
    . Form::openElementSpace()
    . Form::getPassword(Lang::t('_PASSWORD', 'register'), 'new_password', 'new_password', 255)
    . Form::getPassword(Lang::t('_RETYPE_PASSWORD', 'register'), 'retype_new_password', 'retype_new_password', 255)
    . Form::getHidden('code', 'code', $code)
    . Form::closeElementSpace()
    . Form::openButtonSpace()
    . Form::getButton('send', 'send', Lang::t('_SAVE', 'register'))
    . Form::closeButtonSpace()
    . Form::closeForm();
  ?>
</div>


<script>
$(document).ready(function() {
  var passMinChar = <?php echo isset($pass_min_char) ? (int)$pass_min_char : 0; ?>;
  var passAlfanumeric = <?php echo isset($pass_alfanumeric) && $pass_alfanumeric === 'on' ? 'true' : 'false'; ?>;
  var resetCode = <?php echo json_encode($code); ?>;
  
  var $newPwd = $('input[name="new_password"]');
  var $retypePwd = $('input[name="retype_new_password"]');
  var $form = $('form[name="new_password"]');
  
  // Create message containers
  var $newPwdMsg = $('<div class="password-feedback-msg" id="new-password-feedback"></div>');
  var $retypePwdMsg = $('<div class="password-feedback-msg" id="retype-password-feedback"></div>');
  
  // Wrap and add eye icon
  [$newPwd, $retypePwd].forEach(function($input) {
    $input.wrap('<div class="password-wrapper"></div>');
    var $wrapper = $input.parent();
    $input.after('<i data-lucide="eye" class="password-toggle-icon"></i>');
    lucide.createIcons({root: $wrapper[0]});

    $wrapper.on('click', '.password-toggle-icon', function() {
      var $toggle = $(this);
      var isPassword = $input.attr('type') === 'password';
      $input.attr('type', isPassword ? 'text' : 'password');
      $toggle.attr('data-lucide', isPassword ? 'eye-off' : 'eye');
      lucide.createIcons({root: $wrapper[0]});
    });
  });
  
  // Append message containers to form wrappers
  $newPwd.closest('.password-wrapper').after($newPwdMsg);
  $retypePwd.closest('.password-wrapper').after($retypePwdMsg);
  
  var validationState = {
    validLength: false,
    validAlphaNum: false,
    isDifferentFromOld: false,
    matchesRetype: false
  };
  
  var checkTimeout = null;
  
  function validateNewPassword() {
    var val = $newPwd.val();
    
    if (val.length === 0) {
      $newPwdMsg.empty();
      validationState.validLength = false;
      validationState.validAlphaNum = false;
      validationState.isDifferentFromOld = false;
      return;
    }
    
    // Length check
    if (passMinChar > 0 && val.length < passMinChar) {
      $newPwdMsg.html('<span class="text-danger"><i data-lucide="circle-x"></i> Password must be at least ' + passMinChar + ' characters long.</span>');
      validationState.validLength = false;
    } else {
      validationState.validLength = true;
    }
    
    // Alphanumeric check
    if (validationState.validLength && passAlfanumeric) {
      var hasLetter = /[a-zA-Z]/.test(val);
      var hasDigit = /[0-9]/.test(val);
      if (!hasLetter || !hasDigit) {
        $newPwdMsg.html('<span class="text-danger"><i data-lucide="circle-x"></i> Password must contain both letters and numbers.</span>');
        validationState.validAlphaNum = false;
      } else {
        validationState.validAlphaNum = true;
      }
    } else {
      validationState.validAlphaNum = !passAlfanumeric;
    }
    if (validationState.validLength && validationState.validAlphaNum) {
      $newPwdMsg.html('<span class="text-success"><i data-lucide="circle-check"></i> Password meets strength requirements.</span>');
    }
  }
  
  function validateRetypePassword() {
    var val1 = $newPwd.val();
    var val2 = $retypePwd.val();
    
    if (val2.length === 0) {
      $retypePwdMsg.empty();
      validationState.matchesRetype = false;
      return;
    }
    
    if (val1 !== val2) {
      $retypePwdMsg.html('<span class="text-danger"><i data-lucide="circle-x"></i> Retyped password does not match.</span>');
      validationState.matchesRetype = false;
    } else {
      $retypePwdMsg.html('<span class="text-success"><i data-lucide="circle-check"></i> Passwords match.</span>');
      validationState.matchesRetype = true;
    }
  }
  
  $newPwd.on('input', function() {
    validateNewPassword();
    if ($retypePwd.val().length > 0) {
      validateRetypePassword();
    }
  });
  
  $retypePwd.on('input', function() {
    validateRetypePassword();
  });
  
  $form.on('submit', function(e) {
    var val1 = $newPwd.val();
    var val2 = $retypePwd.val();
    
    if (val1.length === 0 || val2.length === 0) {
      e.preventDefault();
      Swal.fire({
        icon: 'error',
        title: 'Validation Error',
        text: 'Please fill in all password fields.'
      });
      return false;
    }
    
    if (passMinChar > 0 && val1.length < passMinChar) {
      e.preventDefault();
      Swal.fire({
        icon: 'error',
        title: 'Validation Error',
        text: 'Password must be at least ' + passMinChar + ' characters long.'
      });
      return false;
    }
    
    if (passAlfanumeric) {
      var hasLetter = /[a-zA-Z]/.test(val1);
      var hasDigit = /[0-9]/.test(val1);
      if (!hasLetter || !hasDigit) {
        e.preventDefault();
        Swal.fire({
          icon: 'error',
          title: 'Validation Error',
          text: 'Password must contain both letters and numbers.'
        });
        return false;
      }
    }
    
    if (val1 !== val2) {
      e.preventDefault();
      Swal.fire({
        icon: 'error',
        title: 'Validation Error',
        text: 'Retyped password does not match.'
      });
      return false;
    }
  });
});
</script>
