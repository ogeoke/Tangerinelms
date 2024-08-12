<div id="page-title" class="d-flex justify-content-between align-items-center">
    <h1><?php echo isset($action) && $action == 'edit' ? 'Edit' : 'Create';?> Banner </h1>
    <a href="index.php?r=adm/appsetting/show&active_tab=appbanners">&lt;&lt; Back</a>
</div>
<hr>
<div class="std_block app-card_shadow">
    <?php echo Form::openForm('appbanners_form', 'index.php?r=adm/appsetting/savebanner&active_tab=appbanners',false,false,"multipart/form-data") ?>
        <div class="form_elem mt-3">
            <?php echo isset($action) && $action == 'edit' ? '<input type="hidden" name="bannerid" id="bannerid" value="'.$banner['id'].'"/>' : ''; ?>
            <div class="form-group row">
                <label for="title" class="col-sm-2 col-form-label">Title</label>
                <div class="col-sm-8 col-md-6 col-lg-5">
                <input type="text" name="title" class="form-control" id="title" placeholder="Banner Title" value="<?php echo isset($banner['title']) ? $banner['title'] : ''; ?>" required>
                </div>
            </div>
            <div class="form-group row">
                <label for="image_path" class="col-sm-2 col-form-label">Banner Image</label>
                <div class="col-sm-8 col-md-6 col-lg-5">
                    <input type="file" class="form-control" id="image_path" name="image_path" accept=".jpg, .jpeg, .png" <?php echo isset($action) && $action == 'edit' ? '' : 'required'; ?>>
                    <small class="text-danger">Max file size: 2MB. Accepted dimensions: 360x180 pixels.</small>
                </div>
            </div>
            <div class="form-group row">
                <label for="link" class="col-sm-2 col-form-label">Link <small>(optional)</small></label>
                <div class="col-sm-8 col-md-6 col-lg-5">
                    <input type="text" class="form-control" id="link" name="link" value="<?php echo isset($banner['link']) ? $banner['link'] : ''; ?>">
                </div>
            </div>
            <div class="form-group row" style="margin-top: 10px;">
                <label for="status" class="col-sm-2 col-form-label">Status</label>
                <div class="col-sm-8 col-md-6 col-lg-5">
                <select id="status" name="status" class="form-control form-select">
                <option value="active" <?php echo isset($banner['status']) && $banner['status'] == 'active' ? ' selected': ''; ?>>Active</option>
                <option value="inactive" <?php echo isset($banner['status']) && $banner['status'] == 'inactive' ? ' selected': ''; ?>>Inactive</option>
                </select>
                </div>
            </div>
            <div class="form-group row">
                <div class="col-sm-12 col-md-9 col-lg-12">

                </div>
            </div>
            <div class="form-group row">
            <div class="col-sm-12 col-md-9 col-lg-12">
            <input type="submit" class="forma-button" id="btnSubmit" name="submit" value="<?php echo (isset($action) && $action == 'edit' ? 'Update' : 'Save'); ?> Banner"> Or <a href="index.php?r=adm/appsetting/show&active_tab=appbanners">Cancel</a>
            </div>
        </div>
        </div>
    <?php echo Form::closeForm();?>
</div>

