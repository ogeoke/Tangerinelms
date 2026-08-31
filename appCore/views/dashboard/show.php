<div class="row">
  <div class="col-12">
    <div class="box bg-primary-light">
      <div class="box-body d-flex px-0">
        <div class="flex-grow-1 p-30 flex-grow-1 bg-img dask-bg bg-none-md"
          style="background-position: right bottom !important; background-size: auto 100%; background-image: url('<?php echo FormaLms\lib\Get::rel_path('base'); ?>/templates/modern/assets/images/svg-icon/color-svg/custom-1.svg')">
          <div class="row">
            <div class="col-12 col-xl-7">
              <h2>Welcome back, <strong><?php echo \FormaLms\lib\FormaUser::getCurrentUser()->getUserName(); ?>
                  !</strong></h2>
            </div>
            <div class="col-12 col-xl-5"></div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="row">
  <div class="col-12">
    <div class="box no-shadow mb-0 bg-transparent">
      <div class="box-header no-border px-0">
        <h4 class="box-title">Quick Links</h4>
      </div>
    </div>

    <?php
    $_can_view_block = (bool)($permissions['view_user'] && ($permissions['view_user'] || $permissions['add_user'] || $permissions['mod_user']));
    if ($_can_view_block) {
    ?>
      <div class="row">
        <?php if ($permissions['view_user']) { ?>
          <div class="col-6 col-lg-3">
            <a class="box box-link-shadow text-center" id="quicklinks_users_status"
              href="ajax.adm_server.php?r=adm/dashboard/user_status_dialog">
              <div class="box-body py-25">
                <p class=" mt-5"><span class="icon-User fs-50"><span class="path1"></span><span
                      class="path2"></span></span></p>
                <p class=" fw-600"><?php echo Lang::t('_PROFILE', 'profile'); ?></p>
              </div>
            </a>
          </div>
        <?php } ?>
        <?php if ($permissions['add_user']) { ?>
          <div class="col-6 col-lg-3">
            <a class="box box-link-shadow text-center" id="quicklinks_users_create"
              href="ajax.adm_server.php?r=adm/usermanagement/create">
              <div class="box-body py-25">
                <p class=" mt-5"><span class="icon-Add-user fs-50"><span class="path1"></span><span
                      class="path2"></span></span></p>
                <p class=" fw-600"><?php echo Lang::t('_NEW_USER', 'admin_directory'); ?></p>
              </div>
            </a>
          </div>
          <div class="col-6 col-lg-3">
            <a class="box box-link-shadow text-center" id="quicklinks_users_import"
              href="index.php?r=adm/usermanagement/importusers&id=0">
              <div class="box-body py-25">
                <p class=" mt-5"><span class="icon-Import fs-50"><span class="path1"></span><span
                      class="path2"></span></span></p>
                <p class=" fw-600"><?php echo Lang::t('_ORG_CHART_IMPORT_USERS', 'organization_chart'); ?></p>
              </div>
            </a>
          </div>
        <?php } ?>
        <?php if ($permissions['mod_user']) { ?>
          <div class="col-6 col-lg-3">
            <a class="box box-link-shadow text-center" id="quicklinks_users_chgpwd"
              href="ajax.adm_server.php?r=adm/usermanagement/changepwd">
              <div class="box-body py-25">
                <p class=" mt-5">
                  <span class="icon-Key fs-50"><span class="path1"></span><span
                      class="path2"></span></span>
                </p>
                <p class=" fw-600"><?php echo Lang::t('_CHANGEPASSWORD', 'profile'); ?></p>
              </div>
            </a>
          </div>
        <?php } ?>
      </div>

      <?php
      if ($permissions['view_user']) {
        $this->widget('dialog', [
          'id' => 'status_user_dialog',
          'width' => '900px',
          'dynamicContent' => true,
          'ajaxUrl' => 'this.href',
          'dynamicAjaxUrl' => true,
          'constrainToViewport' => false,
          'callback' => 'Dashboard.userStatusCallback',
          'renderEvent' => 'Dashboard.userStatusRenderEvent',
          'confirmOnly' => true,
          'fixedCenter' => false,
          'callEvents' => [
            ['caller' => 'quicklinks_users_status', 'event' => 'click'],
          ],
        ]);
      }

      if ($permissions['mod_user']) {
        $this->widget('dialog', [
          'id' => 'chgpwd_user_dialog',
          'dynamicContent' => true,
          'constrainToViewport' => false, //this dialog may be too big to be constrained
          'ajaxUrl' => 'this.href',
          'dynamicAjaxUrl' => true,
          'fixedCenter' => false,
          'callback' => 'Dashboard.changePasswordCallback',
          'renderEvent' => 'Dashboard.changePasswordRenderEvent',
          'callEvents' => [
            ['caller' => 'quicklinks_users_chgpwd', 'event' => 'click'],
          ],
        ]);
      }

      if ($permissions['add_user']) {
        $this->widget('dialog', [
          'id' => 'create_user_dialog',
          'dynamicContent' => true,
          'ajaxUrl' => 'this.href',
          'dynamicAjaxUrl' => true,
          'fixedCenter' => false,
          'constrainToViewport' => false, //this dialog may be too big to be constrained
          'renderEvent' => 'Dashboard.createUserRenderEvent',
          'callback' => 'Dashboard.createUserCallback',
          'callEvents' => [
            ['caller' => 'quicklinks_users_create', 'event' => 'click'],
          ],
        ]);

        //orgchart tree in the user creation popup, to be activated at runtime
        $this->widget('tree', [
          'id' => 'createuser_orgchart_tree',
          'ajaxUrl' => 'ajax.adm_server.php?r=adm/usermanagement/gettreedata_create',
          'treeClass' => 'DialogOrgFolderTree',
          'treeFile' => FormaLms\lib\Get::rel_path('adm') . '/views/usermanagement/orgchartfoldertree.js',
          'initialSelectedNode' => 0,
          'show' => 'tree',
          'useCheckboxes' => 'true',
          'initialSelectorData' => [0],
          'setSelectedNodeOnServer' => false,
          'hiddenSelection' => 'orgchart_hidden_selection',
          'runtime' => true,
          'languages' => [
            '_ROOT' => FormaLms\lib\Get::sett('title_organigram_chart', Lang::t('_ORG_CHART', 'organization_chart')),
            '_LOADING' => Lang::t('_LOADING', 'standard'),
          ],
        ]);
      } ?>
    <?php } ?>

    <div class="row">
      <!-- Courses -->
      <?php
      $_can_view_block = (bool)($permissions['view_course'] && ($permissions['add_course'] || $permissions['subscribe']));
      if ($_can_view_block) {
      ?>
        <?php if ($permissions['subscribe']) { ?>
          <div class="col-6 col-lg-3">
            <a class="box box-link-shadow text-center" id="quicklinks_courses_subscr"
              href="ajax.adm_server.php?r=alms/subscription/fast_subscribe_dialog">
              <div class="box-body py-25">
                <p class=" mt-5"><span class="icon-Library fs-50"><span class="path1"></span><span
                      class="path2"></span></span></p>
                <p class=" fw-600">Subscribe Course</p>
              </div>
            </a>
          </div>
        <?php } ?>
        <?php if ($permissions['add_course']) { ?>
          <div class="col-6 col-lg-3">
            <a class="box box-link-shadow text-center" id="quicklinks_courses_create"
              href="index.php?r=alms/course/newcourse">
              <div class="box-body py-25">
                <p class=" mt-5"><span class="icon-Edit fs-50"><span class="path1"></span><span
                      class="path2"></span></span></p>
                <p class=" fw-600"><?php echo Lang::t('_NEW_COURSE', 'dashboard'); ?></p>
              </div>
            </a>
          </div>
        <?php } ?>
        <?php
        if ($permissions['subscribe']) {
          $this->widget('dialog', [
            'id' => 'subscr_course_dialog',
            'dynamicContent' => true,
            'ajaxUrl' => 'this.href',
            'dynamicAjaxUrl' => true,
            'fixedCenter' => false,
            'callback' => 'Dashboard.subscribeToCourseCallback',
            'renderEvent' => 'Dashboard.subscribeToCourseRenderEvent',
            'callEvents' => [
              ['caller' => 'quicklinks_courses_subscr', 'event' => 'click'],
            ],
          ]);
        } ?>
      <?php } ?>

      <!-- Contents -->
      <?php
      $_can_view_block = (bool)(($permissions['view_communications'] && ($permissions['add_communications']) || ($permissions['view_games'] && $permissions['add_games'])));
      if ($_can_view_block) {
      ?>
        <?php if ($permissions['add_communications']) { ?>
          <div class="col-6 col-lg-3">
            <a class="box box-link-shadow text-center"
              href="index.php?r=alms/communication/add">
              <div class="box-body py-25">
                <p class=" mt-5"><span class="icon-Chat fs-50"><span class="path1"></span><span
                      class="path2"></span></span></p>
                <p class=" fw-600"><?php echo Lang::t('_COMMUNICATIONS', 'communication'); ?></p>
              </div>
            </a>
          </div>
      <?php }
      } ?>

      <div class="col-6 col-lg-3">
        <a class="box box-link-shadow text-center" id="find_certificate"
          href="ajax.adm_server.php?r=adm/dashboard/certificate">
          <div class="box-body py-25">
            <p class=" mt-5">
              <span class="icon-Cloud-download fs-50"><span class="path1"></span><span
                  class="path2"></span></span>
            </p>
            <p class=" fw-600">Generate Certificate</p>
          </div>
        </a>
      </div>
      <?php
      $this->widget('dialog', [
        'id' => 'certificate_dialog',
        'width' => '700px',
        'dynamicContent' => true,
        'ajaxUrl' => 'this.href',
        'dynamicAjaxUrl' => true,
        'fixedCenter' => false,
        'constrainToViewport' => true,
        'callback' => 'Dashboard.certificateCallback',
        'renderEvent' => 'Dashboard.certificateRenderEvent',
        'callEvents' => [
          ['caller' => 'find_certificate', 'event' => 'click'],
        ],
      ]);
      ?>
    </div>
  </div>
</div>

<div class="row mb-5">
  <div class="col-xl-5 col-lg-6 col-12">
    <div class="box h-p100">
      <div class="box-header">
        <h4 class="box-title border-0 fw-bold">Users Overview</h4>
      </div>
      <div class="box-body">
        <div class="row">
          <div class="col-6">
            <a href="index.php?r=adm/usermanagement/show" class="text-decoration-none">
              <div class="box p-15 pull-up bg-primary-light">
                <div class="text-center">
                  <h1 class="countnm fs-50 m-0 text-primary"
                    id="total_users_count"><?php echo $user_stats['all'] - 1; ?></h1>
                  <div class="text-uppercase text-primary"><?php echo Lang::t('_TOTAL_USER', 'dashboard'); ?></div>
                </div>
              </div>
            </a>
            <a href="index.php?r=adm/usermanagement/show&view=new" class="text-decoration-none">
              <div class="box p-15 pull-up bg-success-light">
                <div class="text-center">
                  <h1 class="countnm fs-50 m-0 text-success"><?php echo $user_stats['register_7d'] ?></h1>
                  <div class="text-uppercase text-success">Newly Registered Users</div>
                </div>
              </div>
            </a>
            <a href="index.php?r=adm/usermanagement/show&view=online" class="text-decoration-none">
              <div class="box p-15 pull-up bg-info-light">
                <div class="text-center">
                  <h1 class="countnm fs-50 m-0 text-info"
                    id="total_online_count"><?php echo $user_stats['now_online'] ?></h1>
                  <div class="text-uppercase text-info"><?php echo Lang::t('_ONLINE_USER', 'dashboard') ?></div>
              </div>
            </a>
            </div>
          </div>

          <div class="col-6">
            <a href="index.php?r=adm/usermanagement/show&view=suspended" class="text-decoration-none">
              <div class="box p-15 pull-up bg-danger-light">
                <div class="text-center">
                  <h1 class="countnm fs-50 m-0 text-danger"
                    id="total_suspended_count"><?php echo $user_stats['suspended']; ?></h1>
                  <div class="text-uppercase text-danger"><?php echo Lang::t('_SUSPENDED', 'dashboard'); ?></div>
                </div>
              </div>
            </a>
            <a href="index.php?r=adm/usermanagement/show&view=inactive" class="text-decoration-none">
              <div class="box p-15 pull-up bg-warning-light">
                <div class="text-center">
                  <h1 class="countnm fs-50 m-0 text-warning"
                    id="total_inactive_count"><?php echo $user_stats['inactive_30d'] ?></h1>
                  <div class="text-uppercase text-warning">Inactive Users (30days+)</div>
                </div>
              </div>
            </a>
            <a href="index.php?r=adm/usermanagement/show_waiting&view=waiting" class="text-decoration-none">
              <div class="box p-15 pull-up bg-secondary-light">
                <div class="text-center">
                  <h1 class="countnm fs-50 m-0 text-secondary"
                    id="total_waiting_count"><?php echo $user_stats['waiting']; ?></h1>
                  <div class="text-uppercase text-secondary"><?php echo Lang::t('_WAITING_USERS', 'dashboard'); ?></div>
                </div>
              </div>
            </a>
          </div>
        </div>

      </div>
    </div>
  </div>
  <div class="col-xl-7 col-lg-6 col-12">
    <div class="box h-p100">
      <div class="box-header">
        <h4 class="box-title border-0 fw-bold">Users Activity Chart</h4>
      </div>
      <div class="box-body">
        <canvas id="useraccess_chart" height="200"></canvas>
      </div>
    </div>
  </div>
</div>
<div class="row mt-5 py-10">
  <div class="col-xl-5 col-lg-6 col-12">
    <div class="box h-p100">
      <div class="box-header">
        <h4 class="box-title border-0 fw-bold">Course Overview</h4>
      </div>
      <div class="box-body">
        <a href="index.php?r=alms/course/show&view=all" class="text-reset">
          <div class="mb-25 pb-25 bb-1">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <h5 class="mb-0"><?php echo Lang::t('_TOTAL_COURSE', 'dashboard') ?></h5>
              </div>
              <div class="d-flex align-items-center justify-content-between">
                <h5 class="mb-0 fw-bold"><?php echo $course_stats['total']; ?></h5>
              </div>
            </div>
          </div>
        </a>
        <a href="index.php?r=alms/course/show&view=active" class="text-reset">
          <div class="mb-25 pb-25 bb-1">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <h5 class="mb-0"><?php echo Lang::t('_ACTIVE_COURSE', 'dashboard') ?></h5>
              </div>
              <div class="d-flex align-items-center justify-content-between">
                <h5 class="mb-0 fw-bold"><?php echo $course_stats['active'] ?></h5>
              </div>
            </div>
          </div>
        </a>
        <a href="index.php?r=alms/course/show&view=subscribed" class="text-reset">
          <div class="mb-25 pb-25 bb-1">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <h5 class="mb-0"><?php echo Lang::t('_TOTAL_SUBSCRIPTION', 'dashboard') ?></h5>
              </div>
              <div class="d-flex align-items-center justify-content-between">
                <h5 class="mb-0 fw-bold"><?php echo $course_stats['user_subscription'] ?></h5>
              </div>
            </div>
          </div>
        </a>
        <a href="index.php?r=alms/course/show&view=awaiting_subs" class="text-reset">
          <div class="mb-25 pb-25 bb-1">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <h5 class="mb-0"><?php echo Lang::t('_WAITING_SUBSCRIPTION', 'dashboard'); ?></h5>
              </div>
              <div class="d-flex align-items-center justify-content-between">
                <h5 class="mb-0 fw-bold"><?php echo $course_stats['user_waiting']; ?></h5>
              </div>
            </div>
          </div>
        </a>
        <?php
        $month_1 = (int)date('m');
        $month_2 = (($month_1 + 12 - 2) % 12) + 1;
        $month_3 = (($month_1 + 12 - 3) % 12) + 1;
        ?>
        <a href="index.php?r=alms/course/show&view=monthly_subs" class="text-reset">
          <div class="mb-10">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <h5
                  class="mb-0"><?php echo Lang::t('_SUBSCRIPTION', 'course') . '&nbsp;(' . Lang::t('_MONTH_' . ((int)$month_1 < 10 ? '0' : '') . (int)$month_1) . ')' ?></h5>
              </div>
              <div class="d-flex align-items-center justify-content-between">
                <h5 class="mb-0 fw-bold"><?php echo $course_months_stats['month_subs_1'] ?></h5>
              </div>
            </div>
          </div>
        </a>

      </div>
    </div>
  </div>
  <div class="col-xl-7 col-lg-6 col-12">
    <div class="box h-p100">
      <div class="box-header">
        <h4 class="box-title border-0 fw-bold">Course Activity Chart</h4>
      </div>
      <div class="box-body">
        <canvas id="course_activity_chart" height="200"></canvas>
      </div>
    </div>
  </div>
</div>

<div class="row py-10">
  <div class="col-12 col-lg-7">
    <div class="box h-p100">
      <div class="box-header">
        <h4 class="box-title fw-bold border-0">Reports</h4>
      </div>
      <div class="box-body">

        <!-- Reports -->
        <?php if (count($reports) > 0) { ?>
          <div>
            <h3><?php echo Lang::t('_REPORT', 'report'); ?></h3>
            <?php

            echo Form::openForm('show_report_created_form', 'index.php?modname=report&amp;op=show_results&amp;of_platform=lms');
            echo '<br/>';
            echo Form::getInputDropdown('dropdown', 'report_created_sel', 'idrep', $reports, false, '') . '<br />';
            echo Form::getButton('show_report_created', 'show_report_created', Lang::t('_VIEW', 'standard'), 'forma-button forma-button-v1', 'style="margin-right: 10px;"', false);
            echo Form::getButton('export_report_created', 'export_report_created', Lang::t('_EXPORT', 'standard'), 'forma-button forma-button', '', false);
            echo Form::closeform();

            $this->widget('dialog', [
              'id' => 'export_report_dialog',
              'dynamicContent' => true,
              'ajaxUrl' => 'function() { return "ajax.adm_server.php?r=adm/dashboard/exportformat&id_report="+YAHOO.util.Dom.get("report_created_sel").value; }',
              'dynamicAjaxUrl' => true,
              'fixedCenter' => false,
              'directSubmit' => true,
              'hideAfterSubmit' => true,
              'callback' => 'Dashboard.exportCallback',
              'callEvents' => [
                ['caller' => 'export_report_created', 'event' => 'click'],
              ],
            ]);

            ?>
          </div>
        <?php } ?>
      </div>
    </div>
  </div>
  <div class="col-12 col-lg-5">
    <div class="box h-p100">
      <div class="box-header">
        <h4 class="box-title fw-bold border-0">Other Details</h4>
      </div>

      <div class="box-body">
        <!-- Server Details & Logs -->
        <?php if (isSpecialUser()) { ?>
          <div>
            <ul class="link_list quicklinks-container__server-details-link-list">
              <li>
                <?php
                echo Lang::t('_VERSION', 'dashboard') . ': <b>' . $installed_version . '</b>';

                // check for differences beetween files and database version
                if ($upgrade_trigger) {
                  echo '<br/>'
                    . 'Different from core file version:' . '<br /><span class="red"><b>' . $current_version . '</b></span>'
                    . '<br/>'
                    . '<a href="../upgrade" class="red"><b>' . 'You need database upgrade' . '</b></a>';
                }

                ?>
              </li>
            </ul>
            <?php
            $this->widget('dialog', [
              'id' => 'tech_info_dialog',
              'dynamicContent' => true,
              'ajaxUrl' => 'this.href',
              'width' => '700px',
              'dynamicAjaxUrl' => true,
              'fixedCenter' => false,
              'constrainToViewport' => false,
              'callback' => 'Dashboard.diagnosticCallback',
              'renderEvent' => 'Dashboard.diagnosticRenderEvent',
              'confirmOnly' => true,
              'callEvents' => [
                ['caller' => 'quicklinks_diagnostic', 'event' => 'click'],
              ],
            ]);
            ?>
          </div>
        <?php }
        $pg = new PluginManager('licmgr');
        if ($pg::is_plugin_active("LicenseManager")) {
          $pg->run('renderLicenseDetails');
        }
        ?>
      </div>
    </div>

  </div>
</div>

<script type="text/javascript">
  $(document).ready(function() {
    const rootStyles = getComputedStyle(document.documentElement);
    const bodyStyles = getComputedStyle(document.body);
    const chartTheme = {
      mainColor: rootStyles.getPropertyValue('--color-primary').trim(),
      secondaryColor: rootStyles.getPropertyValue('--color-secondary').trim() || '#ff9800',
      neutralColor: bodyStyles.getPropertyValue('--theme-chart-neutral').trim() || '#52627a',
      textColor: bodyStyles.getPropertyValue('--theme-chart-text').trim() || '#212529',
      gridColor: bodyStyles.getPropertyValue('--theme-chart-grid').trim() || 'rgba(50, 51, 56, 0.12)'
    };
    const dashboardCharts = [];

    dashboardCharts.push(new Chart(document.getElementById("useraccess_chart"), {
      type: 'bar',
      data: {
        labels: <?php echo $userdata_accesses_js['x_axis']; ?>,
        datasets: [{
            label: "Accesses",
            backgroundColor: chartTheme.mainColor,
            data: <?php echo $userdata_accesses_js['y_axis']; ?>
          },
          {
            label: "Registrations",
            backgroundColor: chartTheme.secondaryColor,
            data: <?php echo $userdata_registrations_js['y_axis']; ?>
          }
        ]
      },
      options: {
        responsive: true,
        scales: {
          x: {
            stacked: false,
            ticks: {color: chartTheme.textColor},
            grid: {color: chartTheme.gridColor}
          },
          y: {
            beginAtZero: true,
            ticks: {color: chartTheme.textColor},
            grid: {color: chartTheme.gridColor}
          }
        },
        plugins: {
          legend: {
            display: true,
            labels: {color: chartTheme.textColor}
          },
          title: {
            display: true,
            text: 'User Accesses vs Registrations',
            color: chartTheme.textColor
          }
        }
      }
    }));

    dashboardCharts.push(new Chart(document.getElementById("course_activity_chart"), {
      type: 'bar',
      data: {
        labels: <?php echo $coursedata_subscriptions_js['x_axis']; ?>,
        datasets: [{
            label: "Course Accesses",
            backgroundColor: chartTheme.mainColor,
            data: <?php echo $coursedata_subscriptions_js['y_axis']; ?>
          },
          {
            label: "Course In-Progress",
            backgroundColor: chartTheme.secondaryColor,
            data: <?php echo $coursedata_startattendings_js['y_axis']; ?>
          },
          {
            label: "Course Completed",
            backgroundColor: chartTheme.neutralColor,
            data: <?php echo $coursedata_completed_js['y_axis']; ?>
          }
        ]
      },
      options: {
        responsive: true,
        scales: {
          x: {
            stacked: false,
            ticks: {color: chartTheme.textColor},
            grid: {color: chartTheme.gridColor}
          },
          y: {
            beginAtZero: true,
            ticks: {color: chartTheme.textColor},
            grid: {color: chartTheme.gridColor}
          }
        },
        plugins: {
          legend: {
            display: true,
            labels: {color: chartTheme.textColor}
          },
          title: {
            display: true,
            text: 'Course Activity: Accesses, In-Progress, Completed',
            color: chartTheme.textColor
          }
        }
      }
    }));

    document.addEventListener('forma:themechange', function() {
      const updatedBodyStyles = getComputedStyle(document.body);
      const updatedChartTheme = {
        neutralColor: updatedBodyStyles.getPropertyValue('--theme-chart-neutral').trim() || '#52627a',
        textColor: updatedBodyStyles.getPropertyValue('--theme-chart-text').trim() || '#212529',
        gridColor: updatedBodyStyles.getPropertyValue('--theme-chart-grid').trim() || 'rgba(50, 51, 56, 0.12)'
      };

      dashboardCharts.forEach(function(chart) {
        chart.options.color = updatedChartTheme.textColor;
        chart.options.scales.x.ticks.color = updatedChartTheme.textColor;
        chart.options.scales.x.grid.color = updatedChartTheme.gridColor;
        chart.options.scales.y.ticks.color = updatedChartTheme.textColor;
        chart.options.scales.y.grid.color = updatedChartTheme.gridColor;
        chart.options.plugins.legend.labels.color = updatedChartTheme.textColor;
        chart.options.plugins.title.color = updatedChartTheme.textColor;

        if (chart.data.datasets[2]) {
          chart.data.datasets[2].backgroundColor = updatedChartTheme.neutralColor;
        }

        chart.update('none');
      });
    });

  });
</script>
