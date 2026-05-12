<?php
    echo getContentHeader('Quiz Report',
    [
      ['label' => 'Gamification Configuration', 'url' => 'index.php?r=alms/tiga/gamification'],
      ['label'=> 'Quiz','url'=> 'index.php?r=alms/tiga/gamification&active_tab=quiz'],
      ['label' => 'Quiz Report'],
    ]);
?>
<div class="box">
    <div class="box-body">
        <h3 class="mt-3 primary-color fw-bold"><?php echo $quizData['title'] ?></h3>
        <p class=""><?php echo $quizData['description'] ?></p>
        <hr/>
        <div class="row">
            <div class="col-md-12">
                <table class="table table-hover table table-striped display gquiz-table" id="gquiz-table">
                    <thead>
                        <tr>
                            <th scope="col">#</th>
                            <th scope="col">Full name</th>
                            <th scope="col">Score</th>
                            <th scope="col">Percentage</th>
                            <th scope="col">Points</th>
                            <th scope="col">Completion Date</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                            foreach($reportData as $indx => $repData){
                                echo '<tr>
                                        <td>'.($indx + 1).'</td>
                                        <td>'.ucfirst($repData['firstname']).' '.ucfirst($repData['lastname']).'</td>
                                        <td>'.$repData['score'].'</td>
                                        <td>' . $repData['score_percentage'] . '%</td>
                                        <td>'.$repData['points'].'</td>
                                        <td>'.$repData['completed_at_formatted'].'</td>
                                        <td>'.$gmodel->translateQuizStatus($repData['status'],true).'</td>
                                    </tr>';
                            }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>