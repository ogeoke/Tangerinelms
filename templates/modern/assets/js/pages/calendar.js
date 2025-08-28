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


    /* on drop */
    CalendarApp.prototype.onDrop = function (eventObj, date) {
        var $this = this;
            // retrieve the dropped element's stored Event Object
            var originalEventObject = eventObj.data('eventObject');
            var $categoryClass = eventObj.attr('data-class');
            // we need to copy it, so that multiple events don't have a reference to the same object
            var copiedEventObject = $.extend({}, originalEventObject);
            // assign it the date that was reported
            copiedEventObject.start = date;
            if ($categoryClass)
                copiedEventObject['className'] = [$categoryClass];
            // render the event on the calendar
            $this.$calendar.fullCalendar('renderEvent', copiedEventObject, true);
            // is the "remove after drop" checkbox checked?
            if ($('#drop-remove').is(':checked')) {
                // if so, remove the element from the "Draggable Events" list
                eventObj.remove();
            }
    },
    /* on click on event */
CalendarApp.prototype.onEventClick = function (calEvent, jsEvent, view) {
    var $this = this;
    var start = moment(calEvent.start).format("YYYY-MM-DD");
    var end = calEvent.trueEndDate
    ? moment(calEvent.trueEndDate).format("YYYY-MM-DD")
    : (calEvent.end ? moment(calEvent.end).subtract(1, 'days').format("YYYY-MM-DD") : "N/A");
    var description = calEvent.description || "No description";
    let timerange = "";
    if (calEvent.hours) {
         let startTime = "";
        let endTime = "";
        if (calEvent.hours.includes("-")) {
            // Format: "12:00 - 14:30"
            const times = calEvent.hours.split("-").map(t => t.trim());
            startTime = times[0] ? moment(times[0], "HH:mm").format("hh:mm A") : "";
            endTime = times[1] ? moment(times[1], "HH:mm").format("hh:mm A") : "";
        } else {
            // Format: "10:00:00 12:00:00"
            const times = calEvent.hours.split(" ");
            startTime = times[0] ? moment(times[0], "HH:mm:ss").format("hh:mm A") : "";
            endTime = times[1] ? moment(times[1], "HH:mm:ss").format("hh:mm A") : "";
        }
        // const times = calEvent.hours.split(" ");
        // const startTime = times[0] ? moment(times[0], "HH:mm:ss").format("hh:mm:ss A") : "";
        // const endTime = times[1] ? moment(times[1], "HH:mm:ss").format("hh:mm:ss A") : "";
        timerange = `<p><strong>Time:</strong> ${startTime} - ${endTime}</p>`;
    }

    var content = `
        <p><strong>Title:</strong> ${calEvent.title}</p>
        <p><strong>Start Date:</strong> ${start}</p>
        <p><strong>End Date:</strong> ${end}</p>
        ${timerange}
        <p><strong>Description:</strong> ${description}</p>
    `;

    $this.$modal.find('.modal-body').html(content);
    $this.$modal.modal('show');
},

    // CalendarApp.prototype.onEventClick =  function (calEvent, jsEvent, view) {
    //     var $this = this;
    //         var form = $("<form></form>");
    //         form.append("<label>Change event name</label>");
    //         form.append("<div class='input-group'><input class='form-control' type=text value='" + calEvent.title + "' /><span class='input-group-btn'><button type='submit' class='btn btn-success waves-effect waves-light'><i class='fa fa-check'></i> Save</button></span></div>");
    //         $this.$modal.modal({
    //             backdrop: 'static'
    //         });
    //         $this.$modal.find('.delete-event').show().end().find('.save-event').hide().end().find('.modal-body').empty().prepend(form).end().find('.delete-event').unbind('click').click(function () {
    //             $this.$calendarObj.fullCalendar('removeEvents', function (ev) {
    //                 return (ev._id == calEvent._id);
    //             });
    //             $this.$modal.modal('hide');
    //         });
    //         $this.$modal.find('form').on('submit', function () {
    //             calEvent.title = form.find("input[type=text]").val();
    //             $this.$calendarObj.fullCalendar('updateEvent', calEvent);
    //             $this.$modal.modal('hide');
    //             return false;
    //         });
    // },
    /* on select */
    CalendarApp.prototype.onSelect = function (start, end, allDay) {
        var $this = this;
            $this.$modal.modal({
                backdrop: 'static'
            });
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
                var beginning = form.find("input[name='beginning']").val();
                var ending = form.find("input[name='ending']").val();
                var categoryClass = form.find("select[name='category'] option:checked").val();
                if (title !== null && title.length != 0) {
                    $this.$calendarObj.fullCalendar('renderEvent', {
                        title: title,
                        start:start,
                        end: end,
                        allDay: false,
                        className: categoryClass
                    }, true);
                    $this.$modal.modal('hide');
                }
                else{
                    alert('You have to give a title to your event');
                }
                return false;

            });
            $this.$calendarObj.fullCalendar('unselect');
    },
    CalendarApp.prototype.enableDrag = function() {
        //init events
        $(this.$event).each(function () {
            // create an Event Object (http://arshaw.com/fullcalendar/docs/event_data/Event_Object/)
            // it doesn't need to have a start or end
            var eventObject = {
                title: $.trim($(this).text()) // use the element's text as the event title
            };
            // store the Event Object in the DOM element so we can get to it later
            $(this).data('eventObject', eventObject);
            // make the event draggable using jQuery UI
            $(this).draggable({
                zIndex: 999999,
                revert: true,      // will cause the event to go back to its
                revertDuration: 0  //  original position after the drag
            });
        });
    }

    CalendarApp.prototype.loadCalendarEvents = function(start, end, callback) {
        var $this = this;
        var actions = ['getElearningCalendar', 'getClassroomCalendar', 'getReservationCalendar'];

        Promise.all(actions.map(action =>
            $.ajax({
                url: 'index.php',
                method: 'GET',
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                data: {
                    r: 'lms/dashboard/ajaxAction',
                    block: 'DashboardBlockCalendarLms',
                    blockAction: action,
                    dashboardLayoutId: $this.dashboardLayoutId
                }
            }).catch(err => {
                console.warn(`Failed to fetch ${action}`, err);
                return [];
            })
        )).then(results => {
            const isValidDate = date => date && date !== "0000-00-00";
            const groupedByCourse = {};

            results.flatMap(res => res.response || []).forEach(event => {
                const { id, title } = event;
                if (!id || !title) return;
                const startDate = event.startDate || event.start;
                const endDate   = event.endDate || event.end;
                const key = `${id}::${title}`;
                const eventStart = isValidDate(startDate) ? new Date(startDate).getTime() : null;
                const eventEnd = isValidDate(endDate) ? new Date(endDate).getTime() : null;

                if (!groupedByCourse[key]) {
                    groupedByCourse[key] = { ...event , startDate, endDate};
                } else {
                    const existing = groupedByCourse[key];
                    const existingStart = isValidDate(existing.startDate) ? new Date(existing.startDate).getTime() : null;
                    const existingEnd = isValidDate(existing.endDate) ? new Date(existing.endDate).getTime() : null;

                    if (eventStart !== null && (existingStart === null || eventStart < existingStart)) {
                        existing.startDate = startDate;
                    }
                    if (eventEnd !== null && (existingEnd === null || eventEnd > existingEnd)) {
                        existing.endDate = endDate;
                    }
                }
            });

            const allEvents = Object.values(groupedByCourse)
                .filter(event => isValidDate(event.startDate))
                .map(event => ({
                    title: event.title || 'Untitled',
                    start: event.startDate,
                    end: moment(event.endDate, 'YYYY-MM-DD').add(1, 'days').format('YYYY-MM-DD'),
                    trueEndDate: event.endDate,
                    className: `bg-${event.courseStatusBadge || 'info'}`,
                    description: event.description || '',
                    hours: event.hours
                }));

            callback(allEvents);
        });
    };


    /* Initializing */
    CalendarApp.prototype.init = function() {
        this.enableDrag();
        /*  Initialize the calendar  */
        var date = new Date();
        var d = date.getDate();
        var m = date.getMonth();
        var y = date.getFullYear();
        var form = '';
        var today = new Date($.now());

        var $this = this;
        $this.$calendarObj = $this.$calendar.fullCalendar({
            slotDuration: '00:15:00', /* If we want to split day time each 15minutes */
            minTime: '08:00:00',
            maxTime: '19:00:00',
            defaultView: 'month',
            handleWindowResize: true,

            header: {
                left: 'prev,next today',
                center: 'title',
                right: 'month,agendaWeek,agendaDay'
            },
            editable: true,
            droppable: true, // this allows things to be dropped onto the calendar !!!
            eventLimit: true, // allow "more" link when too many events
            selectable: true,
            displayEventTime: false,
            drop: function(date) { $this.onDrop($(this), date); },
            select: function (start, end, allDay) { $this.onSelect(start, end, allDay); },
            eventClick: function(calEvent, jsEvent, view) { $this.onEventClick(calEvent, jsEvent, view); },
            events: function(start, end, timezone, callback) {
                $this.loadCalendarEvents(start, end, callback);
            }
        });

        //on new event
        this.$saveCategoryBtn.on('click', function(){
            var categoryName = $this.$categoryForm.find("input[name='category-name']").val();
            var categoryColor = $this.$categoryForm.find("select[name='category-color']").val();
            if (categoryName !== null && categoryName.length != 0) {
                $this.$extEvents.append('<div class="m-15 external-event bg-' + categoryColor + '" data-class="bg-' + categoryColor + '" style="position: relative;"><i class="fa fa-hand-o-right"></i>' + categoryName + '</div>')
                $this.enableDrag();
            }

        });
    },

   //init CalendarApp
    $.CalendarApp = new CalendarApp, $.CalendarApp.Constructor = CalendarApp

}(window.jQuery),// End of use strict

//initializing CalendarApp
(function($) {
    "use strict";
    $.CalendarApp.init()

})(window.jQuery);// End of use strict
