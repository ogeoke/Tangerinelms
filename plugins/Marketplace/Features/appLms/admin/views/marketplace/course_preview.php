<div id="marketplace">

  <div class="marketplace-nav">
    <a href="index.php?r=alms/marketplace/showCourseList&path=<?php echo $parentPath . "&parentName=$topParentName" . "&parentPath=$topParentPath" ?>" class="forma-button forma-button-v1" data-hover-effect="none">&#x21fd; <?php echo $parentName ?></a>
  </div>

  <div class="marketplace-course__preview marketplace-content">
    <div class="marketplace-course__preview-outline">
      <h2 class="heading"><?php echo $course->CourseTitle ?></h2>
      <div class="description"><?php echo $course->Outline->Introduction ?></div>
    </div>
    <div class="marketplace-course__preview-details">
      <div>
        <h2 class="heading">Details</h2>

        <div class="marketplace-course__preview-details__box">
          <p class="marketplace-course__preview-details__title">Hours of Training</p>
          <div class="marketplace-course__preview-details__values"><?php echo $course->HoursOfTraining ?></div>
        </div>

        <div class="marketplace-course__preview-details__box">
          <p class="marketplace-course__preview-details__title">Base price</p>
          <div class="marketplace-course__preview-details__values">$<?php echo ($course->AvailablePurchaseOptions[0]->SellPrice ? $course->AvailablePurchaseOptions[0]->SellPrice : 0) ?></div>
        </div>

        <?php
        foreach ($course->CourseTags as $tag) {
          $template = '<div class="marketplace-course__preview-details__box">';
          $template .= '<p class="marketplace-course__preview-details__title">' . "$tag->TagType" . '</p>';
          $template .= '<div class="marketplace-course__preview-details__values">';
          foreach ($tag->Tags as $key => $item) {
            $template .= $item->Tag . ($key != count($tag->Tags) - 1 ? ', ' : '');
          }
          $template .= '</div>';
          $template .= '</div>';
          echo $template;
        }
        ?>
      </div>
      <button class="forma-button" data-bs-toggle="modal" data-bs-target="#marketplace__invoice-modal">I Want This Course</button>
    </div>
  </div>

</div>


  <!-- Modal for invoice here --> <!-- course request form -->
  <div class="modal fade" id="marketplace__invoice-modal" tabindex="-1" role="dialog" aria-labelledby="marketplace__invoice-modal__<?php echo $course->CourseTitle ?>" aria-hidden="true" style="border-radius: 0" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
      <div class="modal-content" style="border-radius: 25px; overflow: hidden;">
        <p class="modal-header">Course Request Form</p>
        <p style="font-size: 18px; font-weight: 500; text-align: center; margin: 10px 0; color: var(--color-grey-03)"><?php echo $course->CourseTitle ?></p>

        <form id="courseRequestForm">
          <div class="modal-body" style="overflow-x: auto;">
            <table class="table table-bordered table-hover dt-responsive">
              <thead>
                <tr>
                  <th>Course Title</th>
                  <th>Course ID</th>
                  <th>User's Name</th>
                  <!--<th>Corporate Name</th>-->
                  <th>Hours of Training</th>
                  <th>Duration</th>
                  <th>Price ($)</th>
                  <th>No. of Users</th>
                </tr>
              </thead>

              <tbody>
                <tr>
                  <td id="marketplace_invoice-course_name"><?php echo $course->CourseTitle ?></td>
                  <td id="marketplace_invoice-course_id"><?php echo $course->CourseID ?></td>
                  <td id="marketplace_invoice-users_name"><?php echo $user ?></td>
                  <!--<td>WEMA</td>-->
                  <td id="marketplace_invoice-hours_training"><?php echo $course->HoursOfTraining ?></td>
                  <td id="marketplace_invoice-duration"><?php echo $course->AvailablePurchaseOptions[0]->Description ?></td>
                  <td><?php echo ($course->AvailablePurchaseOptions[0]->SellPrice ? $course->AvailablePurchaseOptions[0]->SellPrice : 0) ?></td>
                  <td style="max-width: 40px"><input id="marketplace_invoice-num_of_users" min="1" style="max-width: 100%;" type="number" value="1"></td>
                </tr>
              </tbody>
            </table>

            <p style="text-align: right; font-weight: 500;">Total: $
              <span id="marketplace_invoice-price_tag" data-base-price="<?php echo $course->AvailablePurchaseOptions[0]->SellPrice ? $course->AvailablePurchaseOptions[0]->SellPrice : 0 ?>"><?php echo $course->AvailablePurchaseOptions[0]->SellPrice ? $course->AvailablePurchaseOptions[0]->SellPrice : 0 ?></span>
            </p>
          </div>

          <div class="modal-footer">
            <p>Are you Interested?</p>
            <button type="submit" id="marketplace__submit" class="forma-button" data-hover-effect="none">Invoice Me</button>
            <button type="button" class="forma-button forma-button-v1" data-bs-dismiss="modal">Close</button>
          </div>
        </form>
      </div>
      <?php
      ?>
    </div>
  </div>


<script>
  // Price multiplier
  const requestCount = document.getElementById('marketplace_invoice-num_of_users')
  const invoicePrice = document.getElementById('marketplace_invoice-price_tag')
  const submitInvoice = document.getElementById('marketplace__submit')
  const courseRequestForm = document.getElementById('courseRequestForm')
  const marketplaceModal = document.getElementById('marketplace__invoice-modal')

  requestCount.addEventListener('input', (e) => {
    invoicePrice.innerHTML = String(Number(requestCount.value) * Number(invoicePrice.dataset.basePrice));
  })

  $(document).ready(function() {
    $('#courseRequestForm').submit(function(e) {
      e.preventDefault()
      marketplaceModal.style.pointerEvents = 'none'
      const courseId = document.getElementById('marketplace_invoice-course_id').innerHTML
      const courseName = document.getElementById('marketplace_invoice-course_name').innerHTML
      const hoursTraining = document.getElementById('marketplace_invoice-hours_training').innerHTML
      const durations = document.getElementById('marketplace_invoice-duration').innerHTML
      const priceTag = invoicePrice.dataset.basePrice
      const numUsers = requestCount.value
      const total = invoicePrice.innerHTML
      const userName = document.getElementById('marketplace_invoice-users_name').innerHTML

      submitInvoice.innerHTML = 'Requesting Invoice...'
      submitInvoice.setAttribute('disabled', true)
      submitInvoice.setAttribute('data-hover-effect', 'none')
      submitInvoice.style.borderColor = 'var(--color-grey-03)'
      submitInvoice.style.color = 'var(--color-grey-03)';

      let formData = {
        'course_id': courseId,
        'course_name': courseName,
        'hours_training': hoursTraining,
        'durations': durations,
        'price_tag': priceTag,
        'num_of_users': numUsers,
        'total': total,
        'users_name': userName,
      }

      $.ajax({
        type: 'POST',
        url: 'ajax.adm_server.php?r=alms/marketplace/handleUserRequest',
        data: formData,
        success: function(data) {
          marketplaceModal.style.pointerEvents = 'all'
          submitInvoice.setAttribute('disabled', false)
          submitInvoice.innerHTML = 'Request Sent &#x2714;'
        },
        error: function(e) {
          // console.error(e)
        }
      })
    })
  })
</script>
