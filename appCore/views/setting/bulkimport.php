

<!-- Nav tabs -->
<div class="col-lg-12 page-title">
    <?php echo getTitleArea("BULK IMPORT TEMPLATE DOWNLOAD"); ?>
</div>
<br/>


<br/><br/>
<div class="col-lg-12">
    <table class="table bulkimporttable" style="table-layout:fixed;">
    <thead>
        <tr>
        <th scope="col" style="width: 5%">#</th>
        <th scope="col" style="width: 10%">Template Name</th>
        <th scope="col" style="width: 20%">Description</th>
        <th scope="col" style="width: 15%">Action</th>
        </tr>
    </thead>
    <tbody>
        <?php
            if(!empty($import_templates)){
                $i =1;
                foreach($import_templates as $template){
                    echo '<tr>
                            <td>'.$i++.'</td>
                            <td>'.htmlspecialchars($template['name'], ENT_QUOTES, 'UTF-8').'</td>
                            <td>'.htmlspecialchars($template['description'], ENT_QUOTES, 'UTF-8').'</td>
                            <td><a href="'.htmlspecialchars($template['download_url'], ENT_QUOTES, 'UTF-8').'" class="forma-button" download>Download Template</a></td>
                        </tr>';
                }
            }
        ?>
    </tbody>
    </table>
</div>
