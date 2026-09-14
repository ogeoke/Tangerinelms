//[calendar Javascript]

//Project:	EduAdmin - Responsive Admin Template
//Primary use:   Used only for the event calendar

!function($) {
    "use strict";

    var CalendarApp = function() {
        this.$body = $("body"),
        this.$calendar = $('#calendar'),
        this.dashboardLayoutId = this.$calendar.data('dashboard-layout-id') || null,
        this.$event = $('#external-events div.external-event'),
        this.$categoryForm = $('#add-new-events form'),
        this.$extEvents = $('#external-events'),
        this.$modal = $('#my-event'),
        this.$saveCategoryBtn = $('.save-category'),
        this.$calendarObj = null
    };

    var getCategoryInfo = function(event) {
        var action = event.calendarAction || '';
        var cat = (event.category || '').toLowerCase();
        var title = (event.title || '').toLowerCase();

        // Assessments: getClassroomCalendar, category 'f', or test/exam/assessment/assignment/quiz
        if (action === 'getClassroomCalendar' || cat === 'f' || title.includes('assessment') || title.includes('test') || title.includes('assignment') || title.includes('quiz') || title.includes('exam') || title.includes('classroom')) {
            return {
                type: 'assessment',
                badgeClass: 'course-cal-event--assessment',
                icon: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>'
            };
        }
        // Live Sessions: getReservationCalendar, category 'b' or 'c', or live/webinar/session/meeting/q&a
        if (action === 'getReservationCalendar' || cat === 'b' || cat === 'c' || title.includes('live') || title.includes('webinar') || title.includes('session') || title.includes('meeting') || title.includes('q&a') || title.includes('reservation')) {
            return {
                type: 'live',
                badgeClass: 'course-cal-event--live',
                icon: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m3 11 18-5v12L3 14v-3z"></path><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"></path></svg>'
            };
        }
        // Announcements: category 'd', or action 'getCourseCalendar', or announcement/notice
        if (cat === 'd' || action === 'getCourseCalendar' || title.includes('announcement') || title.includes('notice')) {
            return {
                type: 'announcement',
                badgeClass: 'course-cal-event--announcement',
                icon: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>'
            };
        }
        // Default: Lessons
        return {
            type: 'lesson',
            badgeClass: 'course-cal-event--lesson',
            icon: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polygon points="10 8 16 12 10 16" fill="#ffffff"></polygon></svg>'
        };
    };

    var formatEventTime = function(hoursStr) {
        if (!hoursStr || typeof hoursStr !== 'string') return '';
        var parts = hoursStr.split('-').map(function(s) { return s.trim(); });
        if (parts.length === 2) {
            var startPart = parts[0].split(':');
            var endPart = parts[1].split(':');
            var sh = parseInt(startPart[0], 10);
            var sm = parseInt(startPart[1] || 0, 10);
            var eh = parseInt(endPart[0], 10);
            var em = parseInt(endPart[1] || 0, 10);

            if (isNaN(sh) && isNaN(eh)) return '';
            // All day event 00:00 - 00:00
            if (sh === 0 && sm === 0 && eh === 0 && em === 0) return '';
            // Midnight deadline 00:00 - 23:59
            if (sh === 0 && sm === 0 && eh === 23 && em === 59) return '11:59 PM';

            function toAmPm(h, m) {
                var ampm = h >= 12 ? 'PM' : 'AM';
                var h12 = h % 12;
                if (h12 === 0) h12 = 12;
                var smStr = m < 10 ? '0' + m : m;
                return h12 + ':' + smStr + ' ' + ampm;
            }

            if (!isNaN(sh) && !isNaN(eh) && (sh !== eh || sm !== em)) {
                return toAmPm(sh, sm) + ' - ' + toAmPm(eh, em);
            } else if (!isNaN(eh) && (eh > 0 || em > 0)) {
                return toAmPm(eh, em);
            } else if (!isNaN(sh) && (sh > 0 || sm > 0)) {
                return toAmPm(sh, sm);
            }
        }
        return hoursStr;
    };

    /* on drop */
    CalendarApp.prototype.onDrop = function (eventObj, date) {
        var $this = this;
        var originalEventObject = eventObj.data('eventObject');
        var $categoryClass = eventObj.attr('data-class');
        var copiedEventObject = $.extend({}, originalEventObject);
        copiedEventObject.start = date;
        if ($categoryClass)
            copiedEventObject['className'] = [$categoryClass];
        $this.$calendar.fullCalendar('renderEvent', copiedEventObject, true);
        if ($('#drop-remove').is(':checked')) {
            eventObj.remove();
        }
    };

    /* on click on event */
    CalendarApp.prototype.onEventClick = function (calEvent, jsEvent, view) {
        var $this = this;
        var start = moment(calEvent.start).format("YYYY-MM-DD");
        var end = calEvent.trueEndDate
            ? moment(calEvent.trueEndDate).format("YYYY-MM-DD")
            : (calEvent.end ? moment(calEvent.end).subtract(1, 'days').format("YYYY-MM-DD") : start);
        var description = calEvent.description || "No description available.";
        let timerange = "";
        var formattedModalTime = formatEventTime(calEvent.hours);
        if (formattedModalTime) {
            timerange = `<div class="cal-modal-meta-item"><strong>Time:</strong> <span>${formattedModalTime}</span></div>`;
        }

        var content = `
            <div class="cal-modal-details">
                <h4 class="cal-modal-event-title">${calEvent.title}</h4>
                <div class="cal-modal-meta">
                    <div class="cal-modal-meta-item"><strong>Start Date:</strong> <span>${start}</span></div>
                    <div class="cal-modal-meta-item"><strong>End Date:</strong> <span>${end}</span></div>
                    ${timerange}
                </div>
                <div class="cal-modal-desc">
                    <strong>Description:</strong>
                    <div class="cal-modal-desc-body">${description}</div>
                </div>
            </div>
        `;

        $this.$modal.find('.modal-body').html(content);
        $this.$modal.modal('show');
    };

    /* on select */
    CalendarApp.prototype.onSelect = function (start, end, allDay) {
        var $this = this;
        $this.$modal.modal({ backdrop: 'static' });
        var form = $("<form></form>");
        form.append("<div class='row'></div>");
        form.find(".row")
            .append("<div class='col-md-6'><div class='form-group'><label class='form-label'>Event Name</label><input class='form-control' placeholder='Insert Event Name' type='text' name='title'/></div></div>")
            .append("<div class='col-md-6'><div class='form-group'><label class='form-label'>Category</label><select class='form-control' name='category'></select></div></div>")
            .find("select[name='category']")
            .append("<option value='bg-danger'>Danger</option>")
            .append("<option value='bg-success'>Success</option>")
            .append("<option value='bg-purple'>Purple</option>")
            .append("<option value='bg-primary'>Primary</option>")
            .append("<option value='bg-pink'>Pink</option>")
            .append("<option value='bg-info'>Info</option>")
            .append("<option value='bg-warning'>Warning</option></div></div>");
        $this.$modal.find('.delete-event').hide().end().find('.save-event').show().end().find('.modal-body').empty().prepend(form).end().find('.save-event').unbind('click').click(function () {
            form.submit();
        });
        $this.$modal.find('form').on('submit', function () {
            var title = form.find("input[name='title']").val();
            var categoryClass = form.find("select[name='category'] option:checked").val();
            if (title !== null && title.length != 0) {
                $this.$calendarObj.fullCalendar('renderEvent', {
                    title: title,
                    start: start,
                    end: end,
                    allDay: false,
                    className: categoryClass
                }, true);
                $this.$modal.modal('hide');
            } else {
                alert('You have to give a title to your event');
            }
            return false;
        });
        $this.$calendarObj.fullCalendar('unselect');
    };

    CalendarApp.prototype.enableDrag = function() {
        $(this.$event).each(function () {
            var eventObject = {
                title: $.trim($(this).text())
            };
            $(this).data('eventObject', eventObject);
            $(this).draggable({
                zIndex: 999999,
                revert: true,
                revertDuration: 0
            });
        });
    };

    CalendarApp.prototype.loadCalendarEvents = function (start, end, callback) {
        var $this = this;
        var $loader = $('#calendar-loading-overlay');
        if ($loader.length === 0 && $this.$calendar.length) {
            $loader = $('<div id="calendar-loading-overlay" class="course-calendar-loading-overlay"><div class="course-calendar-spinner"></div><span class="course-calendar-loading-text">Loading...</span></div>');
            $this.$calendar.parent().addClass('position-relative').append($loader);
        }
        $loader.removeClass('is-hidden');
        var actions = ['getElearningCalendar', 'getClassroomCalendar', 'getReservationCalendar', 'getCourseCalendar'];

        Promise.all(actions.map(action =>
            $.ajax({
                url: 'index.php',
                method: 'GET',
                dataType: 'json',
                headers: {'X-Requested-With': 'XMLHttpRequest'},
                data: {
                    r: 'lms/dashboard/ajaxAction',
                    block: 'DashboardBlockCalendarLms',
                    blockAction: action,
                    dashboardLayoutId: $this.dashboardLayoutId
                }
            }).then(res => {
                const list = res.response || [];
                return list.map(item => ({ ...item, calendarAction: action }));
            }).catch(() => [])
        )).then(results => {
            const isValidDate = d =>
                typeof d === 'string' &&
                d !== '' &&
                d !== '0000-00-00' &&
                !isNaN(Date.parse(d));

            const allEvents = [];
            const seen = new Set();

            results.flat().forEach(event => {
                const {id, title} = event;
                if (!id || !title) return;

                const startDate = event.startDate || event.start;
                const endDate = event.endDate || event.end || startDate;

                if (!isValidDate(startDate)) return;

                const catInfo = getCategoryInfo(event);
                const startM = moment(startDate, 'YYYY-MM-DD');
                let endM = isValidDate(endDate) ? moment(endDate, 'YYYY-MM-DD') : startM.clone();

                if (!endM.isValid() || endM.isBefore(startM)) {
                    endM = startM.clone();
                }

                const viewStart = start ? moment(start) : null;
                const viewEnd = end ? moment(end) : null;
                const loopStart = (viewStart && viewStart.isAfter(startM)) ? viewStart.clone() : startM.clone();
                const loopEnd = (viewEnd && viewEnd.isBefore(endM)) ? viewEnd.clone() : endM.clone();

                const currM = loopStart.clone();
                let dayCount = 0;
                while (!currM.isAfter(loopEnd) && dayCount < 65) {
                    const dayStr = currM.format('YYYY-MM-DD');
                    const key = `${id}::${title}::${dayStr}`;
                    if (!seen.has(key)) {
                        seen.add(key);
                        allEvents.push({
                            id: id,
                            title: event.title || 'Untitled',
                            start: dayStr,
                            allDay: true,
                            className: `course-cal-event ${catInfo.badgeClass}`,
                            categoryType: catInfo.type,
                            catInfo: catInfo,
                            description: event.description || '',
                            hours: event.hours,
                            trueStartDate: startDate,
                            trueEndDate: endDate,
                            originalEvent: event
                        });
                    }
                    currM.add(1, 'days');
                    dayCount++;
                }
            });

            callback(allEvents);
            $loader.addClass('is-hidden');
        }).catch(() => {
            callback([]);
            $loader.addClass('is-hidden');
        });
    };

    /* Initializing */
    CalendarApp.prototype.init = function() {
        this.enableDrag();
        var $this = this;

        $this.$calendarObj = $this.$calendar.fullCalendar({
            slotDuration: '00:15:00',
            minTime: '08:00:00',
            maxTime: '19:00:00',
            defaultView: 'month',
            handleWindowResize: true,
            header: false, // hide legacy header toolbar
            editable: false,
            droppable: false,
            eventLimit: 3,
            eventLimitText: function(n) { return '+' + n + ' more'; },
            selectable: false,
            displayEventTime: false,
            viewRender: function(view, element) {
                $('.course-calendar-nav-title').text(view.title);
            },
            eventRender: function(event, element, view) {
                var catInfo = event.catInfo || getCategoryInfo(event);
                var rawTitle = $('<div>').text(event.title || '').html();
                var formattedTime = formatEventTime(event.hours);
                var timeHtml = formattedTime ? `<div class="course-cal-event__time">${formattedTime}</div>` : '';
                
                element.addClass('course-cal-event ' + catInfo.badgeClass);
                element.empty().append(`
                    <div class="course-cal-event__icon">${catInfo.icon}</div>
                    <div class="course-cal-event__body">
                        <div class="course-cal-event__title">${rawTitle}</div>
                        ${timeHtml}
                    </div>
                `);
            },
            drop: function(date) { $this.onDrop($(this), date); },
            select: function (start, end, allDay) { $this.onSelect(start, end, allDay); },
            eventClick: function(calEvent, jsEvent, view) { $this.onEventClick(calEvent, jsEvent, view); },
            events: function(start, end, timezone, callback) {
                $this.loadCalendarEvents(start, end, callback);
            },
            loading: function(isLoading) {
                var $loader = $('#calendar-loading-overlay');
                if ($loader.length) {
                    $loader.toggleClass('is-hidden', !isLoading);
                }
            }
        });

        // Bind custom nav buttons
        $(document).off('click', '.cal-nav-prev').on('click', '.cal-nav-prev', function(e) {
            e.preventDefault();
            $this.$calendar.fullCalendar('prev');
        });
        $(document).off('click', '.cal-nav-next').on('click', '.cal-nav-next', function(e) {
            e.preventDefault();
            $this.$calendar.fullCalendar('next');
        });
        $(document).off('click', '.cal-btn-today').on('click', '.cal-btn-today', function(e) {
            e.preventDefault();
            $this.$calendar.fullCalendar('today');
        });

        // on new event
        this.$saveCategoryBtn.on('click', function(){
            var categoryName = $this.$categoryForm.find("input[name='category-name']").val();
            var categoryColor = $this.$categoryForm.find("select[name='category-color']").val();
            if (categoryName !== null && categoryName.length != 0) {
                $this.$extEvents.append('<div class="m-15 external-event bg-' + categoryColor + '" data-class="bg-' + categoryColor + '" style="position: relative;"><i class="fa fa-hand-o-right"></i>' + categoryName + '</div>');
                $this.enableDrag();
            }
        });
    };

    //init CalendarApp
    $.CalendarApp = new CalendarApp, $.CalendarApp.Constructor = CalendarApp;

}(window.jQuery),

(function($) {
    "use strict";
    $.CalendarApp.init();
})(window.jQuery);
