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
      echo "<p class='pcontainer-feedback'><span class='ico-sprite fd_info'><span>Details</span></span>" . $result_message . "</p>";
    }
    echo Form::openForm('ldapuser_reg_form', 'index.php?r=ldapuser/register', null, null, 'multipart/form-data');
    echo '
    <div class="auth-page__input-container">
      <label for="username">Username</label>
      <input disabled id="ldap_userid" name="ldapuserdata[userid]" required type="text" placeholder="username *" value="' . $userid . '" ' . (!empty($userid) ? 'readonly' : '') . '>
    </div>
    <div class="auth-page__input-container">
      <label for="email">Email</label>
      <input disabled id="ldap_email" name="ldapuserdata[email]" value="" required type="email" placeholder="Email *">
    </div>
    <div class="auth-page__input-group">
      <div class="auth-page__input-container">
        <label for="firstname">First Name</label>
        <input disabled id="ldap_firstname" name="ldapuserdata[firstname]" value="" required type="text" placeholder="First name *">
      </div>
      <div class="auth-page__input-container">
        <label for="lastname">Last Name</label>
        <input disabled id="ldap_lastname" name="ldapuserdata[lastname]" value="" required type="text" placeholder="Last name *">
      </div>
    </div>
    <div class="auth-page__input-container">
        <input disabled id="ldap_pwd" name="ldapuserdata[password]" required type="hidden" value="ldap">
    </div>
    <div class="auth-page__input-group">
      <input type="submit" class="forma-button" name="ldapreg_button" id="reg_button" value="Confirm & Save Data">
      <button type="button" class="forma-button forma-button-v1" data-toggle="modal" data-target="#ldap-welcome__modal">Request Support</button?
    </div>';
    echo Form::closeForm();
    echo '</div>
  </div>';
    ?>


    <!-- Modal -->
    <div class="modal fade" id="ldap-welcome__modal" tabindex="-1" role="dialog" aria-labelledby="ldap-welcome__modal" aria-hidden="true" style="border-radius: 0">
      <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
        <div class="modal-container">
          <div class="modal-header">
            <h3>Do you require support?</h3>
          </div>
          <div class="auth-page__title">
            <p style="text-align: center; padding: 10px;">Kindly fill the form below for issues concerning your user details.</p>
          </div>

          <div class="modal-form">
            <?php
            echo '
              <div class="auth-page__input-container">
                <label for="username">Username</label>
                <input disabled id="ldap_userid" name="ldapuserdata[userid]" required type="text" value="' . $userid . '" ' . (!empty($userid) ? 'readonly' : '') . '>
              </div>
              <div class="auth-page__input-container">
                <label for="email">Email</label>
                <input disabled id="ldap_email" name="ldapuserdata[email]" value="" type="email">
              </div>
              <div class="auth-page__input-group">
                <div class="auth-page__input-container">
                  <label for="firstname">First Name</label>
                  <input disabled id="ldap_firstname" name="ldapuserdata[firstname]" value="" type="text">
                </div>
                <div class="auth-page__input-container">
                  <label for="lastname">Last Name</label>
                  <input disabled id="ldap_lastname" name="ldapuserdata[lastname]" value="" type="text">
                </div>
              </div>
              <div class="auth-page__input-container">
                <label for="ldap-support__message">Message</label>
                <div>
                <textarea id="ldap-support__message" name="ldap-support__message" value="" required rows="10" place="Enter your message..."></textarea/>
                </div>
              </div>
              <div class="ldap-modal__buttons">
                <input type="submit" class="forma-button" name="ldap-support_button" id="ldap-support_button" value="Send support request.">
                <button type="button" class="forma-button forma-button-v1" data-dismiss="modal">Close</button>
              </div>
            '
            ?>
          </div>

        </div>
        <?php
        ?>
      </div>
    </div>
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
    #ldap-welcome__modal .modal-container {
      border-radius: 25px;
      overflow: hidden;
      width: 100%;
      padding: 0px;
    }

    #ldap-welcome__modal .modal-form {
      padding: 0px 15px;
    }

    #ldap-welcome__modal .modal-header {
      text-align: center;
      background: var(--color-primary);
      color: var(--color-white);
      padding: 20px 10px;
    }

    #ldap-welcome__modal .modal-header h3 {
      color: var(--color-white);
    }

    #ldap-welcome__modal textarea {
      width: 100%;
      resize: vertical;
    }

    #ldap-welcome__modal .ldap-modal__buttons {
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
      #ldap-welcome__modal .modal-form {
        padding: 20px 40px;
      }

      #ldap-welcome__modal .modal-container {
        width: 90%;
      }

      #ldap-welcome__modal .ldap-modal__buttons {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
      }
    }
  </style>