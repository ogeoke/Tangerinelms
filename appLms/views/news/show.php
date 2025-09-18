<div class="content-header">
    <input type="hidden" id="tenants_authentic_request" value="<?php echo \Util::getSignature(); ?>" />
</div>
<div class="row">
    <div class="col-xl-8 col-12">
        <div class="box">
            <div class="box-header">
                <div class="row align-items-center g-2">
                    <div class="col">
                        <h3 class="box-title border-0 primary-color fw-bold"><?php echo $news['title']; ?></h3>
                        </h6>
                    </div>
                    <div class="col-auto">
                        <a href="index.php?r=lms/dashboard/show" class="forma-button">
                            <i class="fas fa-arrow-circle-left"></i> Back
                        </a>
                    </div>
                </div>
            </div>
            <div class="box-body">
                <?php echo $news['long_desc']; ?>
            </div>

        </div>

    </div>
    <div class="col-lg-4 col-12">
        <div class="box no-shadow">
            <div class="box-body">
                <div class="box no-shadow mb-0">
                    <div class="box-header no-border">
                        <h4 class="box-title">All News</h4>
                        <div class="box-controls pull-right d-md-flex d-none">
                            <a href="index.php?r=lms/news/all">View All</a>
                        </div>
                    </div>
                </div>
                <div>
                        <?php
                            foreach ($allnews as $newsData) {
                                $newsTitle = Util::cut($newsData['title']);
                                $importantIcon = ($newsData['important'] == 1) ? '<i class="fa fa-exclamation-circle" style="color: red; margin-left: 5px" title="Important" alt="Important"></i>' : '';
                                echo <<<HTML
                                <div class="box mb-10">
                                    <div class="box-body py-2">
                                        <div class="d-flex align-items-center justify-content-between">
                                            <div class="d-flex align-items-center">
                                                <div class="d-flex flex-column fw-500">
                                                    <a href="{$newsData['url']}" class="text-dark hover-primary mb-1 fs-16">{$newsTitle} {$importantIcon}</a>
                                                    <small class="text-fade">{$newsData['date']}</small>
                                                </div>
                                            </div>
                                            <a href="{$newsData['url']}">
                                                <span class="icon-Arrow-right fs-24"><span class="path1"></span><span class="path2"></span></span>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                                HTML;
                            }
                        ?>
                </div>
            </div>
        </div>
    </div>
</div>
