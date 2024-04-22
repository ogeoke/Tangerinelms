<div id="marketplace">
  <div class="marketplace-nav">
    <button class="forma-button forma-button-v1" style="border-radius: 20px;"><a style="color: inherit" href="index.php?r=alms/marketplace/show">Course Inventory</a></button>
    <button class="forma-button" style="border-radius: 20px;"><a style="color: inherit;" href="index.php?r=alms/marketplace/showUserRequest">User Requests</a></button>
  </div>

  <?php echo getTitleArea("User Requests"); ?>

  <div class="marketplace-content">
    <table class="table table-bordered table-hover dt-responsive">
      <thead>
        <tr>
          <th>Course ID</th>
          <th>Users Name</th>
          <th>Course Title</th>
          <th>Date/Time</th>
          <th>No. of Requests</th>
        </tr>
      </thead>

      <tbody>
        <tr class="mt-2">
          <td colspan="5" style="padding: 10px; font-weight: 250; color: var(--color-primary); border-left: 5px solid var(--color-primary);">Completed Requests</td>
        </tr>

        <?php
        if (count($completed) > 0) {
          foreach ($completed as $key => $request) {
            $template = "<tr>";
            $template .= "<td>" . $request['course_id'] . "</td>";
            $template .= "<td>" . $request['users_name'] . "</td>";
            $template .= "<td>" . $request['course_name'] . "</td>";
            $template .= "<td>" . explode('.', $request['timestamp'])[0] . "</td>";
            $template .= "<td>" . $request['num_of_users'] . "</td>";
            $template .= "</tr>";
            echo $template;
          }
        } else {
          $template = "<tr>";
          $template .= "<td colspan='5' style='padding: 10px; text-align: center'>No data available</td>";
          $template .= "</tr>";
          echo $template;
        }
        ?>


        <tr class="mt-2">
          <td colspan="5" style="padding: 10px; font-weight: 250; color: var(--color-primary); border-left: 5px solid var(--color-primary);">Pending Requests</td>
        </tr>

        <?php
        if (count($pending) > 0) {
          foreach ($pending as $key => $request) {
            $template = "<tr>";
            $template .= "<td>" . $request['course_id'] . "</td>";
            $template .= "<td>" . $request['users_name'] . "</td>";
            $template .= "<td>" . $request['course_name'] . "</td>";
            $template .= "<td>" . explode('.', $request['timestamp'])[0] . "</td>";
            $template .= "<td>" . $request['num_of_users'] . "</td>";
            $template .= "</tr>";
            echo $template;
          }
        } else {
          $template = "<tr>";
          $template .= "<td colspan='5' style='padding: 10px; text-align: center'>No data available</td>";
          $template .= "</tr>";
          echo $template;
        }

        ?>

      </tbody>
    </table>
  </div>


</div>