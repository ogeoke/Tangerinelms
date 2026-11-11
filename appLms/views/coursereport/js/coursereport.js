window.CourseReport = (function ($) {
  "use strict";

  var _loadingSnippet = "Loading...";

  var $detailsTab = $(".js-details");
  var $detailsTableRow;
  var $table;

  var testData;

  var activities;

  /**
   * ajax call used to populate the details table
   * @param   {function}   callback   -   callback used to handle the data given back from the ajax
   * @param   {array}   tests   -   array with the ids of the tests
   * @param   {int}   maxColumns   -   number of columns in the detail table - FOR FUTURE IMPLEMENTATIONS
   * @param   {int}   filter   -   filter code
   */
  var loadUserData = function (
    callback,
    tests,
    filter,
    edition_filter,
    user_filter,
    round_redo,
    pagination,
  ) {
    showLoadingModal('Loading data, please wait...');
    var _data = {
      courseId: "id",
      type_filter: filter || false,
      edition_filter: edition_filter || false,
      user_filter: user_filter || '',
      pagination: pagination ? pagination.page : 0,
      currentPage: pagination ? pagination.current : 0,
    };

    if (round_redo) {
      if (round_redo.charAt(0) == "a") {
        _data["round_report"] = round_redo.substring(1);
      } else {
        _data["redo_final"] = round_redo.substring(1);
      }
    }

    $.ajax({
      type: "post",
      url: "ajax.adm_server.php?r=lms/coursereport/getDetailCourseReport",
      data: _data,
      beforeSend: function () {
        $(".loading").html(_loadingSnippet);
      },
      success: function (data) {
        $(".loading").html("");
        $(".js-user-level-filter").removeAttr("disabled");
        $(".js-user-level-filter").removeClass("is-disabled");
        $(".js-editions-filter").removeAttr("disabled");
        $(".js-editions-filter").removeClass("is-disabled");
        $(".js-user-detail-filter").removeAttr("disabled");
        $(".js-user-detail-filter").removeClass("is-disabled");
        var parsedData = JSON.parse(data);

        if (!$(".js-pagination").hasClass("is-loaded")) {
          $(this).empty();
          buildPagination(parsedData.pagination);
        }

        callback(parsedData);
        hideLoadingModal();
        return parsedData;
      },
      complete: function () {},
      error: function (e) {
        $(".loading").html("errore: " + e.message);
        hideLoadingModal();
        return false;
      },
    });
  };

  /**
   * ajax call used to populate the test select in the details table
   */
  var loadActivitiesData = function () {
    var $elem = $(".activities-container");
    var _activities = [];
    var _name, _id;

    $elem.children("div").each(function (i, elem) {
      _name = $(elem).data("activityid");
      _id = $(elem).data("activityname");
      _activities.push({
        name: $(elem).data("activityname"),
        id: $(elem).data("activityid"),
      });
    });

    return _activities;
  };

  /**
   * function used to update the test column
   * @param testId
   * @param testName
   * @param column
   */
  var fetchTestResults = function (testId, testName, column) {
    var _test = [];
    var _activitiesResults = [];

    _test.push({
      name: testName,
      id: testId,
    });

    loadUserData(function (data) {
      var _students = data.details["students"];
      var _studentId, _testResult;

      $.each(_students, function (i, elem) {
        _studentId = elem.id;
        _testResult = parseResult(elem.activities_results[0]);

        _activitiesResults.push({
          result: _testResult,
          user: _studentId,
        });
      });

      $.each(_activitiesResults, function (i, elem) {
        $('.student[data-student="' + elem.user + '"]')
          .children(".student__test-result--" + column)
          .html(elem.result);
      });
    }, _test);

    return _activitiesResults;
  };

  /**
   * function use to build the pagination
   */
  var buildPagination = function (pagination) {
    var _pages = pagination.countPages;
    var _currentPage = pagination.currentPage;
    var $container = $(".js-pagination");
    var _html = "";

    for (var i = 0; i < _pages; i++) {
      if (i === _currentPage) {
        _html +=
          '<a class="js-pagination-goto is-active" href="javascript:void(0);" data-page="' +
          i +
          '">' +
          (i + 1) +
          "</a>";
      } else {
        _html +=
          '<a class="js-pagination-goto" href="javascript:void(0);" data-page="' +
          i +
          '">' +
          (i + 1) +
          "</a>";
      }
    }

    $container.append(_html);
    $container.addClass("is-loaded");
  };

  /**
   * function used to navigate the pages
   */
  var navigatePage = function (page, current) {
    var _userData;
    var _filter = $(".js-user-level-filter").val();
    var _edition_filter = $(".js-editions-filter").val();
    var _user_filter = $("#searchInput").val();
    var _pagination = {
      page: page,
      currentPage: current,
    };

    clearDetailTable();

    loadUserData(
      function (data) {
        _userData = data;
        fillTable(_userData);
      },
      testData,
      _filter,
      _edition_filter,
      _user_filter,
      "",
      _pagination,
    );
  };

  /**
   * function used to populate the test select
   */
  var fillActivitiesFilter = function () {
    // var activities = testData;
    // var $filter;
    // var _selected;
    // var _option;
    //
    // for (var i = 0; i < 4; i++) {
    // 	$filter = $($('.js-test-filter')[i]);
    // 	$.each(activities, function (j, elem) {
    // 		_selected = (j === i) ? ' selected' : '';
    // 		_option = '<option value="' + elem.id + '"' + _selected + '>' + elem.name + '</option>';
    // 		$filter.append(_option);
    // 	});
    // }
  };

  /**
   * function used to fetch the info filters of users
   * @param callback   {function}   -   callback used to build the <select> that contains the user info
   */
  var loadUserInfoFilter = function (callback) {
    $.ajax({
      type: "post",
      url: "ajax.adm_server.php?r=lms/coursereport/getUserFieldsSelector",
      success: function (data) {
        var parsedData = JSON.parse(data);

        $(".js-user-detail-filter").removeAttr("disabled");
        $(".js-user-detail-filter").removeClass("is-disabled");

        callback(parsedData);

        return parsedData;
      },
      error: function (e) {
        $(".loading").html("errore: " + e.message);
        return false;
      },
    });
  };

  var fillUserInfoFilter = function (data) {
    var $filter = $(".js-user-detail-filter");
    $filter.empty();
    var _option;

    $.each(data, function (i, elem) {
      if (i === "email") {
        _option = '<option value="' + i + '" selected>' + elem + "</option>";
      } else {
        _option = '<option value="' + i + '">' + elem + "</option>";
      }

      $filter.append(_option);
    });
  };

  /**
   * function used to parse the test result
   * @param result
   */
  var parseResult = function (result) {
    var _parsed = [];
    var _showIcon;
    var _active;
    var _link;

    $.each(result, function (i, elem) {
      _showIcon = elem.showIcon;
      _active = elem.active;
      _link = elem.link;

      if (_active) {
        if (_showIcon) {
          _parsed.push(
            '<a href="' + _link + '"><i data-lucide="check"></i></a>',
          );
        } else {
          _parsed.push('<a href="' + _link + '">' + elem.value + "</a>");
        }
      } else {
        if (_showIcon) {
          _parsed.push('<span><i data-lucide="check"></i></span>');
        } else {
          _parsed.push("<span>" + elem.value + "</span>");
        }
      }


    });

    return _parsed.join(" ");
  };

  //FIXME
  /**
   * function used to populate the student row
   * @param   {object}   student   -   object with the student data
   */
  var buildStudentRow = function (student) {
    // console.log("student", student);
    var _student = '<tr class="student" data-student="' + student.id + '">';
    _student += '<td class="student__name">' + student.name + "</td>";
    _student += '<td class="student__info">' + student.email + "</td>";

    for (var i = 0; i < student.activities_results.length; i++) {
      _student +=
        '<td class="student__test-result student__test-result--' +
        i +
        '">' +
        parseResult(student.activities_results[i]) +
        `</td>`;
    }

    _student +=
      '<td class="student__total-result">' + student.total_result + "</td>";

    if (student.proctoring_video) {
      var id = 'vid_' + Math.random().toString(36).substring(2) + student.userid;
      createVideoModal(id);
      _student +=
        `<td id="proctoringRow" class="student__total-result">
        <button type="button" class="forma-button" title="View Proctoring Video" data-bs-toggle="modal" data-bs-target=#${id}><i data-lucide="eye" aria-hidden="true"></i></button>
        </td>`;

      document.getElementById("proctoringTH").removeAttribute("hidden");
      var video = document.getElementById("proctoringVideo" + id);
      video.src = student.proctoring_video;

      var videoCloseButton = document.getElementById("videoCloseButton" + id);
      videoCloseButton.addEventListener("click", () => {
        video.pause();
      });
    }
    _student += "</tr>";
    // the window of the violations is made once (it was added again for each learner and each time the table was filled, so there were many of them,
    // and the click on the camera was handled many times)
    if(student.proctoring_summary_modal && !document.getElementById('proctoringSummaryDiv')){
      var proctoringSummaryDiv = document.createElement("div");
      proctoringSummaryDiv.id = 'proctoringSummaryDiv';
      proctoringSummaryDiv.innerHTML = student.proctoring_summary_modal;
      document.body.appendChild(proctoringSummaryDiv);
      var table = null;

      setTimeout(function () {
        if ($.fn.DataTable.isDataTable("#violations-table")) {
          $("#violations-table").DataTable().destroy();
        }

        table = $("#violations-table").DataTable({
          dom: 'lft<"custom-table-footer"ip>',
          autoWidth: true,
          lengthChange: true,
        });
        table.columns.adjust();
      }, 2000);

      $('body').off('click.gbviolations').on('click.gbviolations', '.btn-proctoring-summary', function(event) {
        showLoadingModal('Loading proctoring violations.... please wait...');
        const modal = $("#proctoringViolationSummaryModal");
        var test_track = this.getAttribute('data-idtrack');
        const tableBody = modal.find("#violationsBody");
        //tableBody.empty();

        table.clear().draw();

        modal.find(".stat-box:contains('TAB SWITCHED') h4").text(0);
        modal.find(".stat-box:contains('NO FACE DETECTED') h4").text(0);
        modal.find(".stat-box:contains('MULTIPLE FACES') h4").text(0);
        //modal.find(".stat-box:contains('EXITED FULL SCREEN') h4").text(0);
        modal.find(".stat-box:contains('MULTIPLE MONITORS') h4").text("No");

        fetch('ajax.server.php?r=lms/proctoring/getViolations', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ idTrack: test_track }),
        })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const violations = data.data?.violations || [];
                    modal.find(".stat-box:contains('TAB SWITCHED') h4").text(data.data.tabSwitched || 0);
                    modal.find(".stat-box:contains('NO FACE DETECTED') h4").text(data.data.noFaceDetected || 0);
                    modal.find(".stat-box:contains('MULTIPLE FACES') h4").text(data.data.multipleFaces || 0);
                    //modal.find(".stat-box:contains('EXITED FULL SCREEN') h4").text(data.data.exitedFullScreen || 0);
                    modal.find(".stat-box:contains('MULTIPLE MONITORS') h4").text(data.data.multipleMonitors === 1 ? "Yes" : "No");

                    if (violations.length > 0) {
                        violations.forEach(violation => {
                            table.row.add([violation.description,violation.occurredAt,]).draw(false);
                        });
                    }
                }
                // Hide loading modal and show the modal
                hideLoadingModal();
                modal.modal('show');
            })
            .catch(error => {
                // Hide loading modal even if there's an error
                hideLoadingModal();
                modal.modal('show');
            });
    });


    }

    return _student;
  };

  function createVideoModal(id) {
    var modalDiv = document.createElement("div");
    modalDiv.className = "modal fade proctoring-video";
    modalDiv.id = id;
    modalDiv.setAttribute("tabindex", "-1");
    modalDiv.setAttribute("role", "dialog");
    modalDiv.setAttribute("aria-labelledby", "myLargeModalLabel");
    modalDiv.setAttribute("aria-hidden", "true");

    var modalDialogDiv = document.createElement("div");
    modalDialogDiv.className = "modal-dialog modal-lg modal-dialog-centered";

    var modalContentDiv = document.createElement("div");
    modalContentDiv.className = "modal-content";
    modalContentDiv.style.padding = "20px";

    var videoElement = document.createElement("video");
    videoElement.id = "proctoringVideo" + id;
    videoElement.setAttribute("controls", "");
    videoElement.setAttribute("width", "100%");

    var modalFooterDiv = document.createElement("div");
    modalFooterDiv.className = "modal-footer";

    var closeButton = document.createElement("button");
    closeButton.id = "videoCloseButton" + id;
    closeButton.setAttribute("type", "button");
    closeButton.className = "btn forma-login-button text-white";
    closeButton.setAttribute("data-dismiss", "modal");
    closeButton.textContent = "Close";

    modalFooterDiv.appendChild(closeButton);
    modalContentDiv.appendChild(videoElement);
    modalContentDiv.appendChild(modalFooterDiv);
    modalDialogDiv.appendChild(modalContentDiv);
    modalDiv.appendChild(modalDialogDiv);

    document.body.appendChild(modalDiv);
  }

  var fillTable = function (data) {
    var _students = data.details["students"];
    var _editions = data.details["editions"];
    var _redoFinal = data.details["redo-final"];
    var _roundReport = data.details["round-report"];
    var _editFinal = data.details["edit-final"];

    $(".redo-final").attr("data-reportid", _redoFinal.idReport);
    $(".round-report").attr("data-reportid", _roundReport.idReport);
    $(".edit-final").attr("data-reportid", _editFinal.idReport);
    $(".edit-final").attr("href", _editFinal.link);

    $.each(_students, function (i, elem) {
      $table.append(buildStudentRow(elem));
    });

    // an empty list of editions is still "true" in JavaScript: the edition filter showed up empty on every course
    if (_editions && Object.keys(_editions).length > 0) {
      if (!$("select.js-editions-filter option").length) {
        $.each(_editions, function (i, elem) {
          $("select.js-editions-filter").append(
            '<option value="' + i + '">' + elem + "</option>",
          );
        });
      }
      $(".js-editions-field").show();
      $("select.js-editions-filter").show();
    }

    // initDataTables();
    if (window.lucide && lucide.createIcons) {
      lucide.createIcons();
    }
  };

  var initDataTables = function () {
    let table = $("#table-details").DataTable();
    table.destroy();
    table = $("#table-details").DataTable({
      paging: false,
      orderCellsTop: true,
      fixedHeader: true,
      language: {
        info: "",
      },
    });
  };

  /**
   * function used to update user info based on the filter
   * @param   {object}   data   -   JSON with the student data
   * @param   {string}   info   -   user filter value
   */
  var updateUsersInfo = function (data, info) {
    var _students = data.details["students"];
    var _student;

    $.each($table.children(".student"), function (i, elem) {
      _student = _students[i];
      $(elem).children(".student__info").html(_student[info]);
    });
  };

  /**
   * function used to update the result column of every student based on the filtered test
   * @param   {int}   testId   -   test id
   * @param   {string}   testName   -   name of the test
   * @param   {int}   column   -   column to update
   */
  var updateUsersTestResults = function (testId, testName, column) {
    var _results = fetchTestResults(testId, testName, column);
  };

  /**
   * function used to filter users by level
   * @param filter
   */
  var filterUsersByLevel = function (filter) {
    var userData;

    clearPagination();
    clearDetailTable();

    loadUserData(
      function (data) {
        userData = data;
        fillTable(userData);
      },
      testData,
      filter,
    );
  };

  /**
   * function used to filter users by edition
   * @param filter
   */
  var filterUsersByEdition = function (filter) {
    var userData;

    clearPagination();
    clearDetailTable();

    loadUserData(
      function (data) {
        userData = data;
        fillTable(userData);
      },
      testData,
      null,
      filter,
    );
  };

  /**
   * function used to filter users by search input
   * @param filter
   */
  var filterUsersBySearch = function (filter) {
    var userData;

    clearPagination();
    clearDetailTable();

    loadUserData(
      function (data) {
        userData = data;
        fillTable(userData);
      },
      testData,
      null,
      null,
      filter,
    );
  };

  /**
   * function used to recount the table in case of rounding or redoing
   * @param filter   {string}   -   filter type with an ID
   */
  var recountTable = function (filter) {
    var userData;

    clearPagination();
    clearDetailTable();

    // the filter ("a" + id: round, "r" + id: recalculate) goes in the sixth place of loadUserData; it used to be sent as the edition filter, so nothing happened
    loadUserData(
      function (data) {
        userData = data;
        fillTable(userData);
      },
      testData,
      false,
      null,
      null,
      filter,
    );
  };

  /**
   * function used to clear the pagination
   */
  var clearPagination = function () {
    $(".js-pagination").removeClass("is-loaded");
    $(".js-pagination").empty();
  };

  //HERE
  /**
   * function used to clear the detail table
   */
  var clearDetailTable = function () {
    $(".js-details-table").empty();
    // the windows of the recordings are made again with the rows, so the old ones go
    $(".modal.proctoring-video").remove();

    $(".js-user-level-filter").attr("disabled", true);
    $(".js-user-level-filter").addClass("is-disabled");

    $(".js-editions-filter").attr("disabled", true);
    $(".js-editions-filter").addClass("is-disabled");

    $(".js-user-detail-filter").attr("disabled", true);
    $(".js-user-detail-filter").addClass("is-disabled");
  };

  var clearHeadersTable = function () {
    $(".js-activity-name").each(function (i, elem) {
      elem.remove();
    });
  };

  var setTestVisibility = function (id, state) {
    var el = $(".js-set-detail-visibility");
    var _data = {
      idReport: id,
      showInDetail: state,
    };

    $.ajax({
      type: "post",
      url: "ajax.adm_server.php?r=lms/coursereport/setVisibleInDetail",
      data: _data,
      beforeSend: function () {
        el.addClass("is-disabled");
      },
      success: function (answer) {
        el.removeClass("is-disabled");
        var _answer = {};
        try {
          _answer = typeof answer === "string" ? JSON.parse(answer) : answer;
        } catch (e) {}
        if (_answer.status && _answer.status !== 200) {
          showGradebookMessage("This could not be saved.", true);
          $('.js-set-detail-visibility[data-value="' + id + '"]').prop("checked", !state);
        }
      },
      error: function (e) {
        el.removeClass("is-disabled");
        showGradebookMessage("This could not be saved.", true);
        $('.js-set-detail-visibility[data-value="' + id + '"]').prop("checked", !state);
      },
    });
  };

  var buildActivitiesRow = function (activities) {
    var html = "";
    var el = $(".js-final-score");

    $.each(activities, function (i, elem) {
      html = '<th class="js-activity-name acivity-name">' + elem + "</th>";
      $(html).insertBefore(el);
    });
  };

  /**
   * a short message at the top of the grade book (it goes away by itself)
   */
  var showGradebookMessage = function (text, isError) {
    $(".gb-message").remove();
    var box = $('<div class="gb-message' + (isError ? " is-error" : "") + '" role="status"></div>').text(text);
    $("body").append(box);
    setTimeout(function () {
      box.fadeOut(300, function () {
        box.remove();
      });
    }, 3500);
  };

  var setInteractions = function () {
    var fixHelper = function (e, ui) {
      ui.children().each(function () {
        $(this).width($(this).width());
      });
      return ui;
    };

    $(".course-sortable")
      .sortable({
        handle: ".handle",
        helper: fixHelper,
        // the new order is kept (it was only changed on the screen before)
        update: function () {
          var _order = $(".course-sortable tr[data-report]")
            .map(function () {
              return $(this).attr("data-report");
            })
            .get();
          $.ajax({
            type: "post",
            url: "ajax.adm_server.php?r=lms/coursereport/saveOrder",
            data: { order: _order },
            success: function (answer) {
              var _answer = {};
              try {
                _answer = typeof answer === "string" ? JSON.parse(answer) : answer;
              } catch (e) {}
              showGradebookMessage(_answer.status === 200 ? "The new order is saved." : "The order could not be saved.", _answer.status !== 200);
            },
            error: function () {
              showGradebookMessage("The order could not be saved.", true);
            },
          });
        },
      })
      .disableSelection();

    $(".js-set-detail-visibility").click(function () {
      var id = $(this).attr("data-value");

      if ($(this).is(":checked")) {
        setTestVisibility(id, 1);
      } else {
        setTestVisibility(id, 0);
      }
    });
  };

  $(document).ready(function () {
    //$('#yui-main-boot').addClass('col-md-12');
    //$('#yui-main-boot').removeClass('col-md-9');

    $table = $(".js-details-table");
    var userData;
    var userInfo;

    $(".js-details").on("click", function () {
      clearDetailTable();
      clearHeadersTable();

      testData = loadActivitiesData();

      loadUserData(function (data) {
        userData = data;
        buildActivitiesRow(data.names);
        fillTable(userData);
      }, testData);

      loadUserInfoFilter(function (data) {
        userInfo = data;
        fillUserInfoFilter(userInfo);
      });

      fillActivitiesFilter();
    });

    $(".js-finals-filter").on("click", function (event) {
      var _selectedFilter;
      var _question = $(this).hasClass("round-report")
        ? "Round the final scores to whole numbers? The saved final scores are changed."
        : "Calculate the final scores again from the scores and the weights of the activities? The saved final scores, also the ones typed by hand, are replaced.";
      event.preventDefault();
      if (!window.confirm(_question)) {
        return;
      }

      if ($(this).hasClass("round-report")) {
        _selectedFilter = "a" + $(this).attr("data-reportid");
      } else {
        _selectedFilter = "r" + $(this).attr("data-reportid");
      }

      recountTable(_selectedFilter);
    });

    $(".js-user-level-filter").on("change", function () {
      filterUsersByLevel($(this).val());
    });

    $(".js-editions-filter").on("change", function () {
      filterUsersByEdition($(this).val());
    });

    $("#searchInput").on("keypress", function (event) {
        if (event.key === 'Enter') {
            $("#searchButton").click();
        }
    });


    $("#searchButton").on("click", function () {
      var _filter = $("#searchInput").val();
      filterUsersBySearch(_filter);
    });

    $("#clearButton").on("click", function () {
      $("#searchInput").val('');
      $("#searchButton").click();
    });

    $(".js-user-detail-filter").on("change", function () {
      var _info = $(this).val();

      updateUsersInfo(userData, _info);
    });

    $(".js-test-filter").on("change", function () {
      var _column = $(this).data("test");
      var _testId = $(this).val();
      var _testName = $(this).text();

      updateUsersTestResults(_testId, _testName, _column);
    });

    $(".button--add").on("click", function () {
      $(this).toggleClass("active");
    });

    $("body").on("click", ".js-pagination-goto", function () {
      var $elem = $(this);
      var _page = $elem.attr("data-page");
      var _current = $elem.siblings(".is-active").attr("data-page");

      $elem.siblings().removeClass("is-active");
      $elem.addClass("is-active");

      navigatePage(_page, _current);
    });

    $("#violations-table").DataTable({
      autoWidth: true,
      lengthChange: true,
    });

    setInteractions();
  });
})(jQuery);
