<?php defined('IN_FORMA') or exit('Direct access is forbidden.'); ?>

<div class="content-header">
    <input type="hidden" id="tenants_authentic_request" value="<?php echo \Util::getSignature(); ?>" />
</div>

<div class="row">
    <div class="col-xl-8 col-12">
        <div class="box">
            <div class="box-header">
                <div class="row align-items-center g-2">
                    <div class="col">
                        <h3 class="box-title border-0 primary-color fw-bold">
                            <?php echo $communication['title']; ?>
                        </h3>
                    </div>

                    <div class="col-auto">
                        <a href="index.php?r=lms/dashboard/show" class="forma-button">
                            <i data-lucide="circle-arrow-left"></i>
                            Back
                        </a>
                    </div>
                </div>
            </div>

            <div class="box-body">
                <div class="text-fade mb-15">
                    <?php
                    echo Lang::t('_PUBLISHED', 'communication') . ': ' .
                        date('d/m/Y', strtotime($communication['publish_date']));
                    ?>
                </div>

                <?php if (!empty($communication['courseName']) && $communication['courseName'] != '--') { ?>
                    <div class="mb-10">
                        <strong><?php echo Lang::t('_COURSE', 'course'); ?>:</strong>
                        <?php echo $communication['courseName']; ?>
                    </div>
                <?php } ?>

                <?php if (!empty($categoryName)) { ?>
                    <div class="mb-20">
                        <strong><?php echo Lang::t('_CATEGORY', 'communication'); ?>:</strong>
                        <?php echo $categoryName; ?>
                    </div>
                <?php } ?>

                <?php if (!empty($communication['description'])) { ?>
                    <div style="font-size: 15px; line-height: 1.7;">
                        <?php echo $communication['description']; ?>
                    </div>
                <?php } ?>

                <div class="mt-20">
                    <?php if ($communication['type_of'] == 'none') { ?>
                        <?php if ($isUnread) { ?>
                            <a href="index.php?r=communication/play&amp;id_comm=<?php echo $communication['id_comm']; ?>" class="forma-button"><i data-lucide="mail-open"></i>
                                <span>
                                    <?php echo Lang::t('_MARK_AS_READ', 'communication'); ?>
                                </span>
                            </a>

                        <?php } else { ?>
                           <a href="index.php?r=communication/play&amp;unread=1&amp;id_comm=<?php echo $communication['id_comm']; ?>" class="forma-button"> <i data-lucide="mail"></i>
                                <span>
                                    <?php echo Lang::t('_MARK_AS_UNREAD', 'communication'); ?>
                                </span>
                            </a>
                        <?php } ?>

                    <?php } elseif ($communication['type_of'] == 'file') { ?>
                        <a href="index.php?r=communication/play&amp;id_comm=<?php echo $communication['id_comm']; ?>" class="forma-button"> <i data-lucide="download"></i>
                            <span>
                                <?php echo Lang::t('_DOWNLOAD', 'communication'); ?>
                            </span>
                        </a>

                    <?php } elseif ($communication['type_of'] == 'scorm') { ?>
                        <a class="js-scorm_lightbox forma-button" href="index.php?r=communication/play&amp;id_comm=<?php echo $communication['id_comm']; ?>"
                           title="<?php echo $communication['title']; ?>"> <i data-lucide="circle-play"></i>
                            <span>
                                <?php echo Lang::t('_PLAY', 'communication'); ?>
                            </span>
                        </a>
                    <?php } ?>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4 col-12">
        <div class="box no-shadow">
            <div class="box-body">
                <div class="box no-shadow mb-0">
                    <div class="box-header no-border">
                        <h4 class="box-title">
                            Unread Communications
                        </h4>
                        <div class="box-controls pull-right d-md-flex d-none">
                            <a href="index.php?r=lms/communication/show">
                                View All
                            </a>
                        </div>
                    </div>
                </div>
                <div>

                    <?php if (empty($unread_communications)) { ?>
                        <div class="alert alert-info text-center">
                            <?php echo Lang::t('_NO_ENTRIES', 'standard'); ?>
                        </div>
                    <?php } else { ?>
                        <?php foreach ($unread_communications as $comm) { ?>
                            <?php
                                $description = trim(strip_tags($comm['description']));

                                if (mb_strlen($description) > 60) {
                                    $description = mb_substr($description, 0, 60) . '...';
                                }
                            ?>

                            <a href="index.php?r=lms/communication/view&amp;id_comm=<?php echo $comm['id_comm']; ?>" class="box mb-10 text-decoration-none d-block">
                                <div class="box-body py-2">
                                    <div class="d-flex flex-column fw-500">
                                        <span class="text-dark hover-primary fs-16">
                                            <?php echo $comm['title']; ?>
                                        </span>

                                        <small class="text-fade mt-1">
                                            <?php echo date('d/m/Y', strtotime($comm['publish_date'])); ?>
                                        </small>

                                        <?php if ($description !== '') { ?>
                                            <span class="text-fade fs-14 mt-1">
                                                <?php echo $description; ?>
                                            </span>
                                        <?php } ?>
                                    </div>
                                </div>
                            </a>
                        <?php } ?>
                    <?php } ?>
                </div>
            </div>
        </div>
    </div>
</div>