<div class="content-header">
    <input type="hidden" id="tenants_authentic_request" value="<?php echo \Util::getSignature(); ?>" />
</div>

<div class="box no-shadow">
    <div class="box-body">
        <div class="row align-items-center g-2 mb-20">
            <div class="col">
                <h3 class="box-title border-0 primary-color fw-bold">All News</h3>
            </div>
            <div class="col-auto">
                <a href="index.php?r=lms/dashboard/show" class="forma-button forma-button-v1">
                    <i class="fas fa-arrow-circle-left"></i> Back
                </a>
            </div>
        </div>
    <div>
</div>
    <?php
        if (!empty($allNews)){
            foreach ($allNews as $newsData) {
                $newsTitle = Util::cut($newsData['title']);
                $importantIcon = ($newsData['important'] == 1) ? '<i class="fa fa-exclamation-circle" style="color: red; margin-left: 5px" title="Important" alt="Important"></i>' : '';
                echo <<<HTML
                <div class="box">
                    <div class="box-body">
                        <h4><a href="{$newsData['url']}">{$newsData['title']}{$importantIcon}</a></h4>
                        <p>{$newsData['date']}</p>
                        <p>{$newsData['shortDescriptions']}</p>

                        <div class="flexbox align-items-center mt-3">
                            <a class="forma-button forma-button-v1" href="{$newsData['url']}">Read more</a>
                        </div>
                    </div>
                </div>
                HTML;
            }
        }else{
            echo <<<HTML
                <div class="box">
                    <div class="box-body">
                        <h3>No News Available</h1>
                    </div>
                </div>
                HTML;
        }

    ?>

