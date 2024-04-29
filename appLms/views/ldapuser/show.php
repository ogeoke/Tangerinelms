<div class="std_block">
  <?php
  echo '<div class="homepage__dataPrivacy">
      <div class="homepage__dataPrivacy-content">
          <div class="homepage__dataPrivacy-content__imgContainer">
              <img width="65%" src="../templates/standard/images/dataPrivacy-hero.png" alt="data-policy hero" />
          </div>
              <div class="auth-page__container">
                  <div class="auth-page__title | mb-5 mt-2">
                      <h1>User Data Form</h1>
                      <div>Fill the form below to proceed.</div>
                  </div>';
                  if(!empty($result_message)){
                    echo "<p class='pcontainer-feedback'><span class='ico-sprite fd_info'><span>Details</span></span>".$result_message."</p>";
                  }
                  echo Form::openForm('ldapuser_reg_form', 'index.php?r=ldapuser/register', null, null, 'multipart/form-data');
                  echo '<div class="auth-page__input-container">
                      <label for="username">Username</label>
                      <input class="" id="ldap_userid" name="ldapuserdata[userid]" required="" type="text" placeholder="username *" value="'.$userid.'" '.(!empty($userid) ? 'readonly':'').'>
                  </div>
                  <div class="auth-page__input-container">
                      <label for="email">Email</label>
                      <input class="" id="ldap_email" name="ldapuserdata[email]" value="'.($userinfo['email'] ?? '').'" required="" type="email" placeholder="Email *" '.(!isset($userinfo['email']) ? 'readonly' : '').'>
                  </div>
                  <div class="auth-page__input-group">
                      <div class="auth-page__input-container">
                          <label for="firstname">First Name</label>
                          <input class="" id="ldap_firstname" name="ldapuserdata[firstname]" value="'.($userinfo['firstname'] ?? '').'" required="" type="text" placeholder="First name *" '.(!isset($userinfo['firstname']) ? 'readonly' : '').'>
                      </div>
                      <div class="auth-page__input-container">
                          <label for="lastname">Last Name</label>
                          <input class="" id="ldap_lastname" name="ldapuserdata[lastname]" value="'.($userinfo['lastname'] ?? '').'" required="" type="text" placeholder="Last name *" '.(!isset($userinfo['lastname']) ? 'readonly' : '').'>
                      </div>
                  </div>
                  <div class="auth-page__input-container">
                      <input class="" id="ldap_pwd" name="ldapuserdata[password]" required="" type="hidden" value="ldap">
                  </div>
                  <input type="submit" class="auth-page__btn" name="ldapreg_button" id="reg_button" value="'.(!empty($userinfo) ? 'Confirm Data' : 'Save Data').'">';
                  echo Form::closeForm();
              echo '</div>
      </div>
  </div>';
  ?>
</div>
