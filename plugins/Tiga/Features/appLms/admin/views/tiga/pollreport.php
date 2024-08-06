<h1>Poll Report</h1>
<div class="container-back">
    <a href="index.php?r=alms/tiga/gamification&active_tab=polls">&lt;&lt; Back</a>
</div>
<hr>
<div class="std_block app-card_shadow">
    <h3 class="mt-3 primary-color fw-bold"><?php echo $polldata['question'] ?></h3>
    <hr/>
    <div class="form_elem mt-3">
        <div class="row">
            <div class="col-md-8">
                <?php
                    foreach($polldata['options'] as $indx => $option){
                        echo '<div class="card poll-repoort-card px-4 mb-3">
                        <div class="card-body">
                            <h4 class="card-title fw-bold">' . $indx + 1 . '. '.$option['option_text'].' <span class="float-end">'.$option['vote_percentage'].'%</span></h4>
                            <div class="progress mb-1 primary-lighter-bg">
                                <div class="progress-bar primary-lighter-bg progress-bar-striped" role="progressbar" aria-valuenow="'.$option['vote_percentage'].'" aria-valuemin="0" aria-valuemax="100" style="width: '.$option['vote_percentage'].'%">'.$option['vote_percentage'].'%</div>
                            </div>
                            <p class="float-start fw-bold primary-lighter-color">'.$option['vote_count']. ((int)$option['vote_count'] > 1 ? ' Votes' : ' Vote') .'</p>
                        </div>
                    </div>';
                    }
                ?>
            </div>
        </div>
    </div>
</div>