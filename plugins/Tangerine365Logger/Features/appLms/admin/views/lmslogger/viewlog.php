<?php
    if($view){
        echo '<div class="title_block">
        <h1><a href="index.php?r=alms/lmslogger/show">LMS Audit Logger</a></h1>
        <ul class="navigation"> <li> › <a href="">Log Details</a></li></ul>
        </div>';
    }
    else{
        echo '<div class="page-header">
        <h1>Log Detail</h1>
        </div>';
    }
?>

<div class="std_block">
    <table class="table table-hover table-bordered table-view" id="lmslogger-logview-table">
        <tbody>
            <?php
                if(!empty($logDetails)){
                    echo '
                        <tr>
                            <td>Log Date</td>
                            <td>'.(!empty($logDetails['created_at']) ? \Format::date($logDetails['created_at'], 'datetime', true) : '').'</td>
                        </tr>
                        <tr>
                            <td>Log Type</td>
                            <td>'.$logDetails['logtype'].'</td>
                        </tr>
                        <tr>
                            <td>User ID</td>
                            <td>'.$logDetails['userid'].'</td>
                        </tr>
                        <tr>
                            <td>IP</td>
                            <td>'.$logDetails['ip'].'</td>
                        </tr>
                        <tr>
                            <td>OS Platform</td>
                            <td>'.$logDetails['osplatform'].'</td>
                        </tr>
                        <tr>
                            <td>Browser</td>
                            <td>'.$logDetails['browser'].'</td>
                        </tr>
                        <tr>
                            <td>Action</td>
                            <td>'.$logDetails['action'].'</td>
                        </tr>
                        <tr>
                            <td>Detail</td>
                            <td>'.stripslashes($logDetails['detail']).'</td>
                        </tr>
                        <tr>
                            <td>URL</td>
                            <td>'.$logDetails['url'].'</td>
                        </tr>
                        <tr>
                            <td>Originating File</td>
                            <td>'.$logDetails['originatingfile'].'</td>
                        </tr>
                        <tr>
                            <td>Debug Info</td>
                            <td>'.stripslashes($logDetails['debuginfo']).'</td>
                        </tr>';
                }
            ?>
        </tbody>
    </table>
    <?php
    if($view){
        echo '<a style="color:white;" class="forma-button btn-download" title="Download Log As Pdf" href="index.php?r=alms/lmslogger/downloadlog&id='.$logDetails['id'].'&logtype='.$logDetails['logtype'].'">Download Log As Pdf &nbsp;&nbsp;<i class="fa fa-download"></i></a>
        <a class="forma-button forma-button-v1" title="Download Log As Text" href="index.php?r=alms/lmslogger/exportlogtext&id='.$logDetails['id'].'&logtype='.$logDetails['logtype'].'">Download Log As Text &nbsp;&nbsp;<i class="fa fa-download"></i></a>';
    }
    ?>
</div>
