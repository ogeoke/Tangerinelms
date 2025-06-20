<div class="quick_search_form navbar<?php echo isset($css_class) && $css_class != '' ? ' ' . $css_class : ''; ?> forma-quick-search-form">
    <?php if ($common_options) { ?>
        <div class="common_options">
            <?php echo $common_options; ?>
        </div>
    <?php } ?>

    <nav class="navbar mb-0 d-flex align-items-center justify-content-center <?php echo isset($fullwidth) && $fullwidth != false ? ' fullwidth ' : ''; ?>">
        <div class="collapse navbar-collapse show" id="filter-container">
            <div class="simple_search_box" id="<?php echo $id; ?>_simple_filter_options" style="display: block;">
                <?php $str_search = Lang::t('_SEARCH', 'standard'); ?>

                <div class="navbar-form form-group">
                    <?php if ($auxiliary_filter) { ?>
                    <?php echo $auxiliary_filter; ?>
                    <div class="input-group <?php echo isset($fullwidth) && $fullwidth != false ? ' fullwidth ' : ''; ?>">
                        <a href='#' id='<?php echo $id; ?>_filter_set1'><?php echo Lang::t('_FILTER_APPLY', 'standard');?></a><br><br>
                        <a href='#' id='<?php echo $id; ?>_filter_reset'><?php echo Lang::t('_FILTER_RESET', 'standard');?></a>
                    </div>
                    <?php } ?>
                    <div class="input-group <?php echo isset($fullwidth) && $fullwidth != false ? ' fullwidth ' : ''; ?>">
                        <?php echo Form::getInputTextfield('form-control', $id . '_filter_text', 'filter_text', $filter_text, '', 255, 'equired data-toggle="popover" data-content="' . Lang::t('_INSERT', 'standard') . ' ' . strtolower(Lang::t('_COURSE_NAME', 'standard')) . '" placeholder=' . $str_search); ?>
                        <label for="<?php echo $id.'_filter_text' ?>" class="screenreader"><?php echo Lang::t('SEARCH', 'standard') ?></label>
                        <div class="input-group-btn">
                            <button type="submit" class="btn btn-default" id="<?php echo $id . '_filter_set2'; ?>"
                                    name="filter_set" title="<?php echo Lang::t('_SEARCH', 'standard'); ?>">
                                <span class="screenreader"><?php echo Lang::t('_SEARCH', 'standard'); ?></span>
                                <span class="glyphicon glyphicon-search"></span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>


    </nav>

</div>

<?php if ($js_callback_set || $js_callback_reset) { ?>
    <script type="text/javascript">
        $(document).ready(function () {
            <?php if ($js_callback_set) { ?>
            $("#<?php echo $id; ?>_filter_text").on('keydown', function(e) {
                switch (e.which) {
                    case 13: {
                        e.preventDefault();
                        if (typeof saveCurrentFilter === 'function') saveCurrentFilter();
                        <?php echo $js_callback_set; ?>();
                    }
                    break;
                }
            });

            $("#<?php echo $id; ?>_filter_set1, #<?php echo $id; ?>_filter_set2").click(function(e) {
                e.preventDefault();
                if (typeof saveCurrentFilter === 'function') saveCurrentFilter();
                <?php echo $js_callback_set; ?>();
            });
            <?php } ?>

            <?php if ($js_callback_reset) { ?>
            $("#<?php echo $id; ?>_filter_reset").click(function(e) {
                e.preventDefault();
                <?php echo $js_callback_reset; ?>();
            });
            <?php } ?>

            // Filter toggle label switcher
            const filterContainer = document.getElementById('filter-container');
            const openLabel = document.querySelector('.filter-open');
            const closeLabel = document.querySelector('.filter-closed');

            if (filterContainer && openLabel && closeLabel) {
                filterContainer.addEventListener('show.bs.collapse', function () {
                    openLabel.classList.add('d-none');
                    closeLabel.classList.remove('d-none');
                });

                filterContainer.addEventListener('hide.bs.collapse', function () {
                    openLabel.classList.remove('d-none');
                    closeLabel.classList.add('d-none');
                });
            }
        });
    </script>
<?php } ?>



