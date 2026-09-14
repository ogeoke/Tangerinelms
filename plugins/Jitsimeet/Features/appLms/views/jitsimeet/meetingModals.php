<div class="modal fade" tabindex="-1" role="dialog" id="modal_jitsimeeting">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <span class="modal-title">Meeting Details</span>
                <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">×</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="container container_jitsimeeting">
                    <div class="row ">
                        <div class="col-md-4">
                            <label>Title</label>
                        </div>
                        <div class="col-md-8">
                            <p id="meeting_title"></p>
                        </div>
                    </div>
                    <div class="row ">
                        <div class="col-md-4">
                            <label>Description</label>
                        </div>
                        <div class="col-md-8">
                            <p id="meeting_description"></p>
                        </div>
                    </div>
                    <div class="row " id="course_row">
                        <div class="col-md-4">
                            <label>Course</label>
                        </div>
                        <div class="col-md-8">
                            <p id="meeting_course"></p>
                        </div>
                    </div>
                    <div class="row ">
                        <div class="col-md-4">
                            <label>Time Zone</label>
                        </div>
                        <div class="col-md-8">
                            <p id="meeting_timezone"></p>
                        </div>
                    </div>
                    <div class="row ">
                        <div class="col-md-4">
                            <label>Meeting Date</label>
                        </div>
                        <div class="col-md-8">
                            <p id="meeting_date"></p>
                        </div>
                    </div>
                    <div class="row my-3">
                        <div class="col-md-4">
                            <label>Meeting Time</label>
                        </div>
                        <div class="col-md-8">
                            <p id="meeting_time"></p>
                        </div>
                    </div>
                    <div class="row ">
                        <div class="col-md-4">
                            <label>Created By</label>
                        </div>
                        <div class="col-md-8">
                            <p id="meeting_created_by"></p>
                        </div>
                    </div>
                    <div class="row ">
                        <div class="col-md-4">
                            <label>Status</label>
                        </div>
                        <div class="col-md-8">
                            <p id="meeting_status"><label class="label label-danger">Expired</label></p>
                        </div>
                    </div>
                    <div class="row " id="meeting_link">
                        <div class="col-md-4">
                            <label>Meeting Link</label>
                        </div>
                        <div class="col-md-8">
                            <button class="forma-button forma-button-v1 copybtn" data-clipboard-text="" id="copybtn" >Copy Meeting Link <i data-lucide="copy"></i></button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <div class="row">
                    <div class="col-md-12">
                        <a href="#" id="joinbtn" style="color:white;" class="forma-button">
                            Join/Start Meeting
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" tabindex="-1" role="dialog" id="modal_jitsiparticipant">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <span class="modal-title">Meeting Participant List</span>
                <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">×</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="table-responsive">
                <table class="table table-striped" id="participantsTable">
                    <thead>
                        <tr>
                            <th>Meeting ID</th>
                            <th>User ID</th>
                            <th>Fullname</th>
                            <th>Participant ID</th>
                            <th>Joined At</th>
                            <th>Left At</th>
                        </tr>
                    </thead>
                    <tbody id="participantsTableBody">

                    </tbody>
                </table>
                </div>
            </div>
            <div class="modal-footer">
                <div class="row">
                    <div class="col-md-12">
                        <a href="#" id="exportbtn" style="color:white;" class="forma-button">
                            Export List (csv)
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
