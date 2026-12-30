<div class="homepage__ldap-welcome">
  <div class="homepage__ldap-welcome__imgContainer">
    <img width="90%" src="../templates/standard/images/dataPrivacy-hero.png" alt="data-policy hero" />
  </div>

  <div class="homepage__ldap-welcome__content">
    <div class="auth-page__title | mb-5 mt-2">
      <h1>Welcome Aboard!</h1>
      <p>Let&apos;s embark on this exciting learning experience together! <br> Kindly confirm your details below..</p>
    </div>

    <?php
    if (!empty($result_message)) {
      echo "<p class='pcontainer-feedback'><span class='ico-only fd_info'><i data-lucide='info' aria-hidden='true'></i><span class='ico-label'>Details</span></span>" . $result_message . "</p>";
    }
    echo Form::openForm('ldapuser_reg_form', 'index.php?r=ldapuser/register', null, null, 'multipart/form-data');
    echo '
    <div class="auth-page__input-container">
      <label for="username">Username</label>
      <input id="ldap_userid" name="ldapuserdata[userid]" required type="text" placeholder="username *" value="' . $userid . '" ' . (!empty($userid) ? 'readonly' : '') . '>
    </div>
    <div class="auth-page__input-container">
      <label for="email">Email</label>
      <input class="" id="ldap_email" name="ldapuserdata[email]" value="'.($userinfo['email'] ?? '').'" required="" type="email" placeholder="Email *" '.(isset($userinfo['email']) ? 'readonly' : '').'>
    </div>
    <div class="d-flex justify-content-between align-items-center gap-2">
      <div class="auth-page__input-container">
        <label for="firstname">First Name</label>
        <input class="" id="ldap_firstname" name="ldapuserdata[firstname]" value="'.($userinfo['firstname'] ?? '').'" required="" type="text" placeholder="First name *" '.(isset($userinfo['firstname']) ? 'readonly' : '').'>
      </div>
      <div class="auth-page__input-container">
        <label for="lastname">Last Name</label>
        <input class="" id="ldap_lastname" name="ldapuserdata[lastname]" value="'.($userinfo['lastname'] ?? '').'" required="" type="text" placeholder="Last name *" '.(isset($userinfo['lastname']) ? 'readonly' : '').'>
      </div>
    </div>
    <div class="d-flex align-items-center justify-content-between gap-2">
      <input type="submit" class="forma-button" name="ldapreg_button" id="reg_button" value="Confirm & Save Data">
      ' . (is1Gov()
        ? '<a class="forma-button forma-button-v1" href="https://support.1gov.ng" target="_blank" rel="noopener noreferrer">Request Support</a>'
        : '<button type="button" class="forma-button forma-button-v1" id="supportmodal-btn">Request Support</button>') . '
    </div>';
    echo Form::closeForm();
    echo '</div>
  </div>';
    ?>



    <?php if (!is1Gov()) { // 1Gov: the support form is closed (refuseSupportFormOn1Gov) ?>
    <!-- Modal -->
    <div class="modal fade" id="support_modal" tabindex="-1" role="dialog" aria-labelledby="support_modal" aria-hidden="true" style="border-radius: 0">
      <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
        <div class="modal-container">
          <div class="modal-header">
            <h3>Do you require support?</h3>
          </div>
          <div class="auth-page__title">
            <p style="text-align: center; padding: 10px;">Kindly fill the form below for issues concerning your user details.</p>
            <div id="div_err_msg" style="text-align: center; padding: 10px;"></div>
          </div>
          <?php echo Form::openForm('supportmodal_form', 'ajax.server.php?r=ldapuser/sendsupport', null, null, 'multipart/form-data');?>
          <div class="modal-form">
            <?php
            echo '
              <div class="auth-page__input-container">
                <label for="support_userid">Username</label>
                <input id="support_userid" name="support_userid" required type="text" value="' . $userid . '">
              </div>
              <div class="auth-page__input-container">
                <label for="support_email">Email</label>
                <input id="support_email" name="support_email" value="'.($userinfo['email'] ?? '').'" type="email">
              </div>
              <div class="auth-page__input-group">
                <div class="auth-page__input-container">
                  <label for="support_firstname">First Name</label>
                  <input id="support_firstname" name="support_firstname" value="'.($userinfo['firstname'] ?? '').'" type="text">
                </div>
                <div class="auth-page__input-container">
                  <label for="support_lastname">Last Name</label>
                  <input id="support_lastname" name="support_lastname" value="'.($userinfo['lastname'] ?? '').'" type="text">
                </div>
              </div>
              <div class="auth-page__input-container">
                <label for="support_message">Message</label>
                <div>
                <textarea id="support_message" name="support_message" value="" required rows="10" place="Enter your message..."></textarea/>
                </div>
              </div>
              <div class="ldap-modal__buttons">
                <button type="submit" class="forma-button" name="send_support" id="send_support" >Send support request</button>
                <button type="button" class="forma-button forma-button-v1" data-dismiss="modal">Close</button>
              </div>
            '
            ?>
          </div>
			  <?php echo Form::closeForm();?>

        </div>
        <?php
        ?>
      </div>
    </div>
    <?php } ?>

  </div>


  <style>
    .homepage__ldap-welcome {
      margin-top: 100px;
      display: flex;
      justify-content: center;
      align-items: center;
      padding: 20px;
    }

    .homepage__ldap-welcome .forma-button {
      width: 100%;
      justify-content: center;
    }

    .homepage__ldap-welcome__imgContainer {
      display: none;
    }

    .homepage__ldap-welcome-content {
      display: flex;
      flex-direction: column;
      gap: 10px;
    }

    /* Modal */
    #support_modal .modal-container {
      border-radius: 25px;
      overflow: hidden;
      width: 100%;
      padding: 0px;
    }

    #support_modal .modal-form {
      padding: 0px 15px;
    }

    #support_modal .modal-header {
      text-align: center;
      background: var(--color-primary);
      color: var(--color-white);
      padding: 20px 10px;
    }

    #support_modal .modal-header h3 {
      color: var(--color-white);
    }

    #support_modal textarea {
      width: 100%;
      resize: vertical;
    }

    #support_modal .ldap-modal__buttons {
      display: grid;
      grid-template-columns: 1fr;
      gap: 10px;
      margin-bottom: 10px;
    }

    @media (min-width: 768px) {
      .homepage__ldap-welcome {
        margin-top: 0px;
        justify-content: space-between;
        gap: 20px;
      }

      .homepage__ldap-welcome__imgContainer {
        width: 45%;
        display: flex;
        justify-content: center;
        align-items: center;
        object-fit: contain;
      }

      .homepage__ldap-welcome-content {
        width: 50%;
      }

      /* Modal */
      #support_modal .modal-form {
        padding: 20px 40px;
      }

      #support_modal .modal-container {
        width: 90%;
      }

      #support_modal .ldap-modal__buttons {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
      }
    }
  </style>


<script>
$(document).ready(function() {
  $('#supportmodal-btn').click(function() {
		$('#supportmodal_form').attr('href', '#');
		$('#support_modal').modal({show: 'true', backdrop: 'static'});
	});
	$('#support_modal').on('hide.bs.modal', function () {
		$('#div_err_msg').removeClass("alert alert-danger");
		$('#div_err_msg').removeClass("alert alert-success");
		$('#div_err_msg').html("");
	})

    $("#supportmodal_form").submit(function() { return false; });

    $("#send_support").on("click", function(){
      //$('#support_modal').modal('hide');
      var useridval   = $("#support_userid").val();
      var emailval    = $("#support_email").val();
      var firstnameval= $("#support_firstname").val();
      var lastnameval = $("#support_lastname").val();
      var msgval      = $("#support_message").val();
      var msglen      = msgval.length;
      var mailvalid   = validateEmail(emailval);
      var errorMsg    = '';

      mailvalid ? $("#support_email").removeClass("error") : $("#support_email").addClass("error");
      msglen >= 4 ? $("#support_message").removeClass("error") : $("#support_message").addClass("error");

      if(useridval == ''){
        errorMsg = "Please Enter your userid";
      }
      else if(emailval == ''){
        errorMsg = "Please Enter your email";
      }
      else if(firstnameval == ''){
        errorMsg = "Please Enter your firstname";
      }
      else if(lastnameval == ''){
        errorMsg = "Please Enter your lastname";
      }
      else if(!mailvalid){
        errorMsg = "Please Enter a valid email";
      }
      else if(msglen < 4){
        errorMsg = "Please Enter a valid support message";
      }

      if(errorMsg != ''){
        $('#div_err_msg').addClass("alert alert-danger");
        $('#div_err_msg').html(errorMsg);
      }
      else{
        $('#div_err_msg').removeClass("alert alert-danger");
        $('#div_err_msg').removeClass("alert alert-success");
        $('#div_err_msg').html("");
      }
    if(mailvalid == true && msglen >= 4 && useridval !='') {
      $('#send_support').prop('disabled', true);
      $("#send_support").html('Sending please wait <i data-lucide="loader-circle"></i>');
      var formData = new FormData();
      formData.append('userid', $("#support_userid").val());
      formData.append('email', $("#support_email").val());
      formData.append('firstname', $("#support_firstname").val());
      formData.append('lastname', $("#support_lastname").val());
      formData.append('msg', $("#support_message").val());
      formData.append('authentic_request', $("#authentic_request_supportmodal_form").val());

      $.ajax({
        type: 'POST',
        url: 'ajax.server.php?r=ldapuser/sendsupport',
        data: formData,
        cache: false,
        contentType: false,
        processData: false ,
        success: function(data) {
          var resp = JSON.parse(data);
          if(resp.success){
            $('#div_err_msg').addClass("alert alert-success");
            $('#div_err_msg').html(resp.message);
          }
          else{
            $('#div_err_msg').addClass("alert alert-danger");
            $('#div_err_msg').html(resp.message);
          }
          clearSupportForm();
        },
        error: function(error) {
          $('#div_err_msg').addClass("alert alert-danger");
          $('#div_err_msg').html('Send fail please try again');
          clearSupportForm();
        }
      });


    }

  });
});

function clearSupportForm(){
	$("#support_userid").val('');
	$("#support_email").val('');
	$("#support_firstname").val('');
	$("#support_lastname").val('');
	$("#support_message").val('');
  $('#send_support').prop('disabled', false);
  $("#send_support").html('Send support request');
}

function validateEmail(email) {
    var reg = /^(([^<>()[\]\\.,;:\s@\"]+(\.[^<>()[\]\\.,;:\s@\"]+)*)|(\".+\"))@((\[[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\])|(([a-zA-Z\-0-9]+\.)+[a-zA-Z]{2,}))$/;
    return reg.test(email);
}
</script>
