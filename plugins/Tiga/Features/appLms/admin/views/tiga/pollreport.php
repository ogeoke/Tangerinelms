<h1>Poll Report</h1>
<?php
    // Calculate total votes
    $totalVotes = 0;
    foreach ($polldata['options'] as $option) {
        $totalVotes += (int)$option['vote_count'];
    }
?>
<div class="container-back">
    <a href="index.php?r=alms/tiga/gamification&active_tab=polls">&lt;&lt; Back</a>
</div>
<div class="box">
    <div class="box-header d-flex align-items-center justify-content-between gap-2">
        <h3 class="mt-3 primary-color fw-bold"><?php echo $polldata['question'] ?></h3>
        <span class="fw-normal primary-color"><i class="fa fa-users"></i>  <?php echo $totalVotes; ?> votes</span>
    </div>
    <div class="form_elem mt-3">
        <div class="row">
            <div class="col-12">
                <?php
                    foreach($polldata['options'] as $indx => $option){
                        echo '<div class="px-4 mb-3">
                        <div class="card-body">
                            <div class="d-flex align-items-center gap-2">
                                <h4 class=" fw-bold">' . $indx + 1 . '. '.$option['option_text'].'</span></h4>
                                <p>'.$option['vote_count']. ((int)$option['vote_count'] > 1 ? ' Votes' : ' Votes') .'</p>
                            </div>
                            <div class="progress poll-pgb mb-1 primary-bg">
                                <div class="progress-bar primary-bg progress-bar-striped" role="progressbar" aria-valuenow="'.$option['vote_percentage'].'" aria-valuemin="0" aria-valuemax="100" style="width: '.$option['vote_percentage'].'%">'.$option['vote_percentage'].'%</div>
                            </div>
                        </div>
                    </div>';
                    }
                ?>
            </div>
        </div>
    </div>
</div>
