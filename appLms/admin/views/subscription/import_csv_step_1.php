<?php
$e = static function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
$_subs_url = '&id_course=' . (int) $id_course . ($id_edition ? '&id_edition=' . (int) $id_edition : '') . ($id_date ? '&id_date=' . (int) $id_date : '');
$form_url = 'index.php?r=' . $this->link . '/import_csv&id_course=' . $model->getIdCourse() . '&id_edition=' . $model->getIdEdition() . '&id_date=' . $model->getIdDate();
$template_url = 'index.php?r=' . $this->link . '/import_csv_template' . $_subs_url;
$cancel_url = 'index.php?r=' . $this->link_course . '/show';

$crumbs = [['label' => Lang::t('_COURSE', 'course'), 'url' => 'index.php?r=' . $this->link_course . '/show']];
if ($id_date) {
    $crumbs[] = ['label' => Lang::t('_CLASSROOM', 'course'), 'url' => 'index.php?r=' . $this->link_classroom . '/classroom&id_course=' . (int) $id_course];
} elseif ($id_edition) {
    $crumbs[] = ['label' => Lang::t('_EDITIONS', 'course'), 'url' => 'index.php?r=' . $this->link_edition . '/show&id_course=' . (int) $id_course];
}
$crumbs[] = ['label' => Lang::t('_SUBSCRIBE', 'subscribe'), 'url' => 'index.php?r=' . $this->link . '/show' . $_subs_url];
$crumbs[] = ['label' => $course_name, 'url' => 'index.php?r=' . $this->link . '/show' . $_subs_url];
$crumbs[] = ['label' => Lang::t('_IMPORT', 'course')];

$active_status = in_array($course_details['status_key'], [CST_AVAILABLE, CST_EFFECTIVE], true);

echo getContentHeader('Import Course Subscriptions', $crumbs, 'Upload a CSV file to subscribe multiple users to this course.');
?>
<div class="std_block csi">
  <div class="csi-layout">
    <div class="csi-main">
      <?= Form::openForm('import_course_users', $form_url, 'csi-form', false, 'multipart/form-data'); ?>

        <section class="csi-card csi-card--highlight" aria-labelledby="csi-step1">
          <div class="csi-step-head">
            <span class="csi-step csi-step--active" aria-hidden="true">1</span>
            <div class="csi-step-text">
              <h2 id="csi-step1">Download Sample Template</h2>
              <p>Download the sample CSV template and add the users you want to subscribe to this course. The template includes the required columns and examples.</p>
            </div>
            <a class="csi-btn csi-btn--outline csi-download" href="<?= $e($template_url); ?>" download>
              <i data-lucide="download" aria-hidden="true"></i>
              <span><strong>Download Sample Template</strong><small>CSV (.csv)</small></span>
            </a>
          </div>

          <h3 class="csi-subtitle">Template Columns</h3>
          <div class="csi-table-wrap">
            <table class="csi-table">
              <thead>
                <tr><th scope="col">Column Name</th><th scope="col">Required</th><th scope="col">Description</th><th scope="col">Example</th></tr>
              </thead>
              <tbody>
                <tr>
                  <td data-label="Column Name"><strong>username</strong></td>
                  <td data-label="Required"><span class="csi-req"><i data-lucide="circle-check" aria-hidden="true"></i> Yes</span></td>
                  <td data-label="Description">Username of an existing user, as shown in User Management. Only the first column is read; any other columns are ignored.</td>
                  <td data-label="Example"><code>jdoe</code></td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <section class="csi-card" aria-labelledby="csi-step2">
          <div class="csi-step-head">
            <span class="csi-step" aria-hidden="true">2</span>
            <div class="csi-step-text"><h2 id="csi-step2">Upload Subscription File</h2></div>
          </div>

          <div class="csi-drop" id="csi-drop">
            <input type="file" class="csi-file" id="file_import" name="file_import" accept=".csv,text/csv"
                   aria-describedby="csi-file-hint csi-file-error">
            <span class="csi-drop-icon" aria-hidden="true"><i data-lucide="cloud-upload"></i></span>
            <p class="csi-drop-title">Drag and drop your CSV file here</p>
            <p class="csi-drop-sub">or click to browse</p>
            <p class="csi-drop-hint" id="csi-file-hint">Allowed file type: <strong>.csv only</strong> <span aria-hidden="true">|</span> Maximum file size: <strong>20MB</strong></p>
            <label for="file_import" class="csi-btn csi-btn--outline"><i data-lucide="folder-open" aria-hidden="true"></i> Choose File</label>
          </div>

          <div class="csi-selected" id="csi-selected" hidden>
            <i data-lucide="file-text" aria-hidden="true"></i>
            <span class="csi-selected-name" id="csi-selected-name"></span>
            <span class="csi-selected-size" id="csi-selected-size"></span>
            <button type="button" class="csi-btn csi-btn--ghost" id="csi-remove"><i data-lucide="x" aria-hidden="true"></i> Remove</button>
          </div>
          <p class="csi-error" id="csi-file-error" role="alert"></p>
        </section>

        <section class="csi-card" aria-labelledby="csi-step3">
          <div class="csi-step-head">
            <span class="csi-step" aria-hidden="true">3</span>
            <div class="csi-step-text"><h2 id="csi-step3">Subscription Options</h2></div>
          </div>
          <div class="csi-options">
            <label class="csi-option" for="import_first_row_header">
              <input type="checkbox" id="import_first_row_header" name="import_first_row_header" value="true" checked>
              <span><strong>Consider first row as header</strong><small>Check this if your file includes a header row with column names.</small></span>
            </label>
            <label class="csi-option" for="send_alert">
              <input type="checkbox" id="send_alert" name="send_alert" value="1">
              <span><strong>Send an enrollment notification to subscribed users</strong><small>Send a notification to users when they are successfully subscribed to this course.</small></span>
            </label>
          </div>
        </section>

        <input type="hidden" name="import_separator" value=",">
        <input type="hidden" name="import_charset" value="UTF-8">
        <input type="hidden" name="step" value="1">
        <?php /* The backend advances on isset($_POST['next']); kept as a hidden field so disabling the button on submit cannot drop it. */ ?>
        <input type="hidden" name="next" value="1">

        <div class="csi-actions">
          <button type="submit" class="csi-btn csi-btn--primary" id="csi-submit">
            <i data-lucide="upload" aria-hidden="true"></i> <span id="csi-submit-label">Import Subscriptions</span>
          </button>
          <a class="csi-btn csi-btn--secondary" href="<?= $e($cancel_url); ?>">Cancel</a>
        </div>
      <?= Form::closeForm(); ?>
    </div>

    <aside class="csi-side">
      <section class="csi-card" aria-labelledby="csi-course">
        <h2 class="csi-side-title csi-side-title--info" id="csi-course"><span class="csi-side-icon"><i data-lucide="book-open" aria-hidden="true"></i></span>Course Details</h2>
        <div class="csi-course">
          <?php if ($course_details['image']) { ?>
            <img class="csi-course-img" src="<?= $e($course_details['image']); ?>" alt="">
          <?php } ?>
          <div>
            <p class="csi-course-name"><?= $e($course_details['name']); ?></p>
            <?php if ($course_details['code'] !== '') { ?>
              <p class="csi-muted">Course Code: <?= $e($course_details['code']); ?></p>
            <?php } ?>
          </div>
        </div>
        <dl class="csi-dl">
          <?php if ($course_details['category'] !== '') { ?>
            <dt><i data-lucide="folder" aria-hidden="true"></i> Category</dt><dd><?= $e($course_details['category']); ?></dd>
          <?php } ?>
          <?php if ($course_details['type'] !== '') { ?>
            <dt><i data-lucide="monitor" aria-hidden="true"></i> Type</dt><dd><?= $e($course_details['type']); ?></dd>
          <?php } ?>
          <?php if ($course_details['status'] !== '') { ?>
            <dt><i data-lucide="activity" aria-hidden="true"></i> Status</dt>
            <dd><span class="csi-badge<?= $active_status ? ' csi-badge--ok' : ''; ?>"><?= $e($course_details['status']); ?></span></dd>
          <?php } ?>
        </dl>
      </section>

      <section class="csi-card csi-card--info" aria-labelledby="csi-guide">
        <h2 class="csi-side-title csi-side-title--info" id="csi-guide"><span class="csi-side-icon"><i data-lucide="file-spreadsheet" aria-hidden="true"></i></span>CSV Format Guide</h2>
        <p>The CSV file should contain a list of existing users to be subscribed to this course. Use the sample template to ensure the correct format.</p>
        <ul>
          <li>One username per row, in the first column.</li>
          <li>Comma-separated, UTF-8 encoded.</li>
          <li>If you keep the header row, leave &ldquo;Consider first row as header&rdquo; checked.</li>
        </ul>
      </section>

      <section class="csi-card csi-card--warn" aria-labelledby="csi-notes">
        <h2 class="csi-side-title csi-side-title--warn" id="csi-notes"><span class="csi-side-icon"><i data-lucide="triangle-alert" aria-hidden="true"></i></span>Important Notes</h2>
        <ul>
          <li>Only .csv files are supported.</li>
          <li>Maximum file size: 20MB.</li>
          <li>Users must already exist in the LMS. Usernames that are not found are reported as failed.</li>
          <li>Users already subscribed to this course are not subscribed twice; their existing subscription is kept.</li>
          <li>Users are subscribed with the Student level. Depending on your administrator permissions, subscriptions may wait for approval, and subscription limits still apply.</li>
          <li>Use the sample template for the correct column format.</li>
        </ul>
      </section>
    </aside>
  </div>
</div>
