<h1>Manage Quiz Questions</h1>
<div class="container-back">
    <a href="index.php?r=alms/tiga/gamification&active_tab=quiz">&lt;&lt; Back</a>
</div>
<hr>
<div class="std_block app-card_shadow">
    <h3 class="mt-3 primary-color fw-bold"><?php echo $quizdata['title'] ?></h3>
    <p class=""><?php echo $quizdata['description'] ?></p>
    <hr/>
    <div class="row">
        <div class="col-md-12">
        <div class="form-group" class="d-flex; align-items-center;">
                <a href="index.php?r=alms/tiga/add_question&quizid=<?php echo $quizdata['id']; ?>" class="forma-button">Add Question</a>
            </div>
        <table class="table table-hover gquiz-table" id="gquiz-table">
                <thead>
                    <tr>
                        <th scope="col">S/N</th>
                        <th scope="col">Question</th>
                        <th scope="col">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                        $quizquests = isset($quizdata['questions']) ? $quizdata['questions'] : [];
                        foreach($quizdata['questions'] as $indx => $quizquest){
                            echo '<tr>
                                    <td>'. $indx + 1 .'</td>
                                    <td>'.$quizquest['question_text'].'</td>
                                    <td>
                                        <div class="btn-group">
                                            <button type="button" class="forma-button dropdown-toggle" data-toggle="dropdown">
                                            <i data-lucide="settings"></i>
                                            </button>
                                            <ul class="dropdown-menu">
                                                <li>
                                                    <a href="index.php?r=alms/tiga/edit_question&quizid='.$quizdata['id'].'&qid='.$quizquest['question_id'].'" title="Edit Question">Edit Question</a>
                                                </li>
                                                <li>
                                                    <a class="btn-delete-confirm" title="Delete Question" href="index.php?r=alms/tiga/delete_question&quizid='.$quizdata['id'].'&qid='.$quizquest['question_id'].'"  onclick="return confirm(\'Are you sure you want to delete this question?\')">Delete Question</a>
                                                </li>
                                            </ul>
                                        </div>

                                    </td>
                                </tr>';
                        }
                    ?>
                </tbody>
            </table>
        </div>
    </div>
</div>