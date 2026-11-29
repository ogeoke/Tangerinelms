

<!-- Nav tabs -->
<div class="col-lg-12 page-title">
    <?php echo getContentHeader("BULK IMPORT TEMPLATE DOWNLOAD", [['label' => 'E-learning Configuration'], ['label' => "BULK IMPORT TEMPLATE DOWNLOAD"]]); ?>
</div>
<br/>


<br/><br/>
<div class="col-lg-12">
    <div class="table-responsive">
        <table class="table bulkimporttable" style="width:100%;">
        <thead>
            <tr>
            <th scope="col" style="width: 5%">#</th>
            <th scope="col" style="width: 25%">Template Name</th>
            <th scope="col" style="width: 50%">Description</th>
            <th scope="col" style="width: 20%">Action</th>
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
</div>
