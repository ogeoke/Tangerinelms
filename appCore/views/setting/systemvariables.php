<?php echo getTitleArea(Lang::t('_CONFIGURATION', 'configuration')); ?>
<div class="std_block">
	<div id="global_conf" class="tabs-wrapper">
		<ul class="nav nav-tabs"><?php
      foreach ($regroup as $id => $desc) {?>
				<li class="<?php echo $id == $active_tab ? ' active' : ''; ?>">
					<a data-toggle="tab" href="#tab_g_<?php echo $id; ?>" class="nav-link">
						<em><?php echo $desc; ?></em>
					</a>
				</li><?php
            }
            reset($regroup); ?>
		</ul>
		<div class="tab-content"><?php
      foreach ($regroup as $id => $desc) {
          // print the tab content
          echo '<div class="tab-pane' . ($id == $active_tab ? ' active' : '') . '" id="tab_g_' . $id . '">'
                    . '<h3>MANAGE ' . strtoupper($desc) . '</h3>';

          $model->printSysVariableTable($id);

          echo '<br /></div>';
      }?>
		</div>
		<div class="nofloat">&nbsp;</div>
	</div>
</div>

<div class="modal fade" id="systemVariableModal" tabindex="-1" role="dialog" aria-labelledby="systemVariableModalTitle" aria-hidden="false" style="background: hsla(0, 0%, 90%, 0.584);">
    <div class="modal-dialog modal-dialog-centered modal-lg p-5" role="document">
        <div class="modal-content">
            <div class="modal-header" style="background: var(--color-primary); color: var(--color-secondary-text);">
            <h3 class="modal-title text-center" id="systemVariableModalTitle">Create New</h3>
            <button type="button" class="close" data-dismiss="modal"  style="color: var(--primary-color);">
                <span aria-hidden="true" style="font-size: 4rem;">&times;</span>
            </button>
            </div>
            <?php echo Form::openForm('sysvariableForm', 'ajax.adm_server.php?r=adm/setting/savesysvariables')
                    . Form::openElementSpace(); ?>
            <div class="modal-body">
                    <!-- <input type="hidden" class="form-control" id="id" name="id" placeholder="id" readonly>
                    <input type="hidden" class="form-control" id="parent_id" name="parent_id" placeholder="parent_id" readonly> -->
                    <p class="pcontainer-feedback hidden" id="alertDiv">
                        <span class="ico-sprite fd_info">
                            <span>Details</span>
                        </span>
                        <span id="msgDiv">successfully completed: bakyhexa</span>
                    </p>
                    <div class="form-group">
                        <label for="description">Short Code</label>
                        <input type="text" class="form-control" id="code" name="code" placeholder="Code">
                        <small style="color:red;" class="hidden">Please enter the short code</small>
                    </div>
                    <div class="form-group">
                        <label for="description">Description</label>
                        <input type="text" class="form-control" id="description" name="description" placeholder="Description">
                        <small style="color:red;" class="hidden">Please enter the description</small>
                    </div>

            </div>
            <div class="modal-footer">
                <button type="button" id="saveButton" class="forma-button">Save changes</button>
                <button type="button" class="forma-button forma-button-v1" data-dismiss="modal">Close</button>
                <div id="loading_div" class="dialog_loading_msg hidden"><span style="float:left;">Processing please wait ...</span></div>
            </div>
            <?php  echo Form::closeElementSpace() . Form::CloseForm(); ?>
        </div>
    </div>
</div>

<script type="text/javascript">
$(function(){
    $('#systemVariableModal').on('show.bs.modal', function (event) {
        var button = $(event.relatedTarget)
        var title = button.data('modal-title')
        var code = button.data('code')
        var description = button.data('desc')
        var action = button.data('href')
        if(action ==''){
            action = button.attr('href')
        }
        var modal = $(this)
        modal.find('.modal-title').text(title)
        modal.find('.modal-content #sysvariableForm').attr('action', action)
        modal.find('.modal-body #code').val(code)
        modal.find('.modal-body #description').val(description)
    });

    $('#systemVariableModal').on('hidden.bs.modal', function (event) {
       window.location.reload();
    });

    $('#saveButton').on('click', function(e) {
        e.preventDefault();
        var alertDiv = $("#alertDiv")
        var msgDiv = $("#msgDiv")
        var loadingDiv = $("#loading_div")
        var form = $('#sysvariableForm');
        var href = form.attr('action');
        var code = $('#code').val();
        var description = $('#description').val();
        var action =href + '&code=' + code + '&description=' + description
        $('#description').next().addClass('hidden')
        alertDiv.addClass('hidden')
        if(code === ""){
            $('#code').next().removeClass('hidden')
            return
        }
        if(description === ""){
            $('#description').next().removeClass('hidden')
            return
        }
        loadingDiv.removeClass('hidden')
        $.ajax({
            'url' : action,
            'type' : 'GET',
            'success' : function(data) {
                try {
                    var response = JSON.parse(data);
                    msgDiv.html(response.message)
                    alertDiv.removeClass('hidden')
                } catch (e) {
                    msgDiv.html(e)
                    alertDiv.removeClass('hidden')
                    console.log(e);
                }
                loadingDiv.addClass('hidden')
            },
            'error' : function(request,error)
            {
                loadingDiv.addClass('hidden')
                msgDiv.html(error)
                alertDiv.removeClass('hidden')
                console.log(error);
            }
        });
    });


})

    function deleteItem(buttonElement) {
        // Prevent the default link behavior
        event.preventDefault();

        Swal.fire({
            title: 'Are you sure you want to delete the this Item?',
            text: 'You won\'t be able to revert this!',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Yes, delete it!'
        }).then((result) => {
            if(result.isConfirmed){
                $.ajax({
                'url' : buttonElement.getAttribute('href'),
                'type' : 'GET',
                'success' : function(data) {
                    try {
                        var response = JSON.parse(data);
                        var icon = (response.success===true) ? 'success' : 'error';
                        Swal.fire({
                            icon: icon,
                            title: response.message,
                            showCancelButton: false,
                            allowOutsideClick: false,
                            timer: 2000,
                            timerProgressBar: true,
                            confirmButtonText: "OK",
                            cancelButtonColor: "#DD6B55",
                            confirmButtonColor: "#980B80",
                            backdrop: "rgba(0,0,0,0.1)",
                            }).then((result) => {window.location.reload()});

                    } catch (e) {
                        Swal.fire({
                            icon: "error",
                            title: e,
                            showCancelButton: false,
                            allowOutsideClick: false,
                            timer: 2000,
                            timerProgressBar: true,
                            confirmButtonText: "OK",
                            confirmButtonColor: "#980B80",
                            backdrop: "rgba(0,0,0,0.1)",
                            });
                        console.log(e);
                    }
                },
                'error' : function(request,error)
                {
                    Swal.fire({
                        icon: "error",
                        title: error,
                        allowOutsideClick: false,
                        timer: 2000,
                        timerProgressBar: true,
                        confirmButtonText: "Ok",
                        cancelButtonColor: "#DD6B55",
                        confirmButtonColor: "#980B80",
                        backdrop: "rgba(0,0,0,0.1)",
                        });
                    console.log(error);
                }
            });
            }
        });

        return false;
    }

</script>
