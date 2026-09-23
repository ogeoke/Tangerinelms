<h1> Manage Footer Banner </h1>
<hr>
<div class="std_block app-card_shadow">
    <div class="form-group mb-3">
        <a href="index.php?r=adm/setting/manage_banner" class="forma-button">Create Banner</a>
    </div>

    <table class="table table-hover table table-striped display banner-table" id="banner-table">
        <thead>
            <tr>
                <th class="w-25">Banner Image</th>
                <th>Title</th>
                <th>Link</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php
                foreach($banners as $banner){
                    echo '<tr>
                            <td><a data-fslightbox="banner" href="'.$banner['banner_url'].'" target="_blank"><img src="'.$banner['banner_url'].'" alt="'.$banner['title'].'" class="w-50"></a></td>
                            <td>'.$banner['title'].'</td>
                            <td>'.(!empty($banner['link']) ? '<a href="'.$banner['link'].'" target="_blank">'.$banner['link'].'</a>' : '') . '</td>
                            <td><label class="label label-'.($banner['status']=='active' ? 'success' : 'danger').'">'.ucfirst($banner['status']).'</label></td>
                            <td>
                                <a class="forma-button__action forma-edit btn-edit" title="Edit" href="index.php?r=adm/setting/manage_banner&bannerid='.$banner['id'].'"><i data-lucide="pencil"></i> Edit</a>

                                <a class="forma-button__action forma-delete btn-delete-confirm" title="Delete" href="index.php?r=adm/setting/delete_banner&bannerid='.$banner['id'].'" onclick="return confirm(\'Are you sure you want to delete this banner?\');"><i data-lucide="trash-2"></i> Delete</a>
                            </td>
                        </tr>';
                }
            ?>
        </tbody>
    </table>
</div>
<script>
    refreshFsLightbox();
    $('.banner-table').dataTable({
        "sort": false,
        "aLengthMenu": [[10, 20, 25, 50, 100 , -1], [10, 20, 25, 50, 100, "All"]],
        "iDisplayLength" : 10,
    });
</script>

