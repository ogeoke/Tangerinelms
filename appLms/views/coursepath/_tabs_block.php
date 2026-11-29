<?php if (use1GovBranding()) {
    // 1Gov: page header with breadcrumb (sidebar group Courses)
    echo getContentHeader('Curricula', [['label' => 'Courses'], ['label' => 'Curricula']], 'The learning paths you are enrolled on.');
} ?>
    <div class="row">
        <div class="col-md-12">
                 <?php
                $w = $this->widget('lms_tab', [
                    'active' => 'coursepath',
                    'close' => false,
                ]);

                $_model = new CoursepathLms();
                $statusFilters = $_model->getFilterStatusLearningPath(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdst());
                $html = '<ul class="nav nav-pills">';
                // $html .= '<li class="selected js-label-menu-filter" data-value="' . $key . '">';

                foreach ($statusFilters as $key => $value) {
                    $html .= '<li class="js-label-menu-filter" data-value="' . $key . '">';
                    $html .= '<a class="icon--filter-' . $key . '" href="#" >' . $value . '</a>';
                    $html .= '</li>';
                }

                $html .= '</ul>';

                $inline_filters = $html;


                if (use1GovBranding()) {
                    // 1Gov: search + the status filter the backend already supports (filter_status), wired to the
                    // same callbacks and element ids as the tablefilter widget below
                    ?>
                    <div class="og-panel og-cpath-filters" role="search">
                        <label class="og-cpath-filters__search">
                            <span class="screenreader">Search curricula</span>
                            <i data-lucide="search" aria-hidden="true"></i>
                            <input type="search" class="form-control" id="coursepath_search_filter_text" name="filter_text" placeholder="Search curricula by name" autocomplete="off">
                        </label>
                        <div class="og-segmented og-cpath-filters__status" role="group" aria-label="Status">
                            <?php foreach ($statusFilters as $key => $value) { ?>
                                <button type="button" class="js-label-menu-filter<?php echo $key === 'all' ? ' selected' : ''; ?>" data-value="<?php echo $key; ?>" aria-pressed="<?php echo $key === 'all' ? 'true' : 'false'; ?>"><?php echo $key === 0 ? 'Not started' : $value; ?></button>
                            <?php } ?>
                        </div>
                        <button type="button" class="btn btn-primary" id="coursepath_search_filter_set2">Apply filter</button>
                        <button type="button" class="btn btn-default" id="coursepath_search_filter_reset">Reset</button>
                    </div>
                    <script>
                        $(function () {
                            $('#coursepath_search_filter_text').on('keydown', function (e) {
                                if (e.which === 13) { e.preventDefault(); coursepath_search_callback_set(); }
                            });
                            $('#coursepath_search_filter_set2').on('click', function () { coursepath_search_callback_set(); });
                            $('#coursepath_search_filter_reset').on('click', function () {
                                $('.og-cpath-filters .js-label-menu-filter').removeClass('selected').attr('aria-pressed', 'false')
                                    .filter('[data-value="all"]').addClass('selected').attr('aria-pressed', 'true');
                                coursepath_search_callback_reset();
                            });
                            $('.og-cpath-filters .js-label-menu-filter').on('click', function () {
                                $(this).attr('aria-pressed', 'true').siblings().attr('aria-pressed', 'false');
                            });
                        });
                    </script>
                    <?php
                } else {
                $this->widget('tablefilter', [
                    'id' => 'coursepath_search',
                    'filter_text' => '',
                    'js_callback_set' => 'coursepath_search_callback_set',
                    'js_callback_reset' => 'coursepath_search_callback_reset',
                    'inline_filters' => $inline_filters,
                    'css_class' => 'nav',
                    'fullwidth' => true
                ]);
                }

                ?>
         </div>

    <div class="nofloat" ></div>


 <!-- DIV CONTENT COURSE-LIST  -->
<div  class="col-md-12" id="div_course">
    <br><p align="center"><img src='<?php echo Layout::path(); ?>images/standard/loadbar.gif'></p>
</div>


<script type="text/javascript">

    var this_user = '<?php echo \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(); ?>';
    $(function(){
        v = getCookie(this_user+'.my_coursepath.year');
        if (v != '') {$("#coursepath_search_filter_year").selectpicker('val', v);}
        coursepath_search_callback_set()
    })

    $('.js-label-menu-filter').on('click', function () {
        $(this).addClass('selected').siblings().removeClass('selected');
        saveCurrentFilter();
        coursepath_search_callback_set();
    });

    function saveCurrentFilter(){
        var this_user = '<?php echo \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(); ?>'
        var cyear = $("#coursepath_search_filter_year").selectpicker().val();
        setCookie(this_user+'.my_coursepath.year',cyear,60,"/")

    }

    function clearCurrentFilter(){
        var this_user = '<?php echo \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt(); ?>'
        setCookie(this_user+'.my_coursepath.year',"",-3650,"/")
    }


    function coursepath_search_callback_set() {
        var ft = $("#coursepath_search_filter_text").val();
        var cyear = $("#coursepath_search_filter_year").selectpicker().val();
        var status = $('.js-label-menu-filter.selected').attr('data-value');


        $("#div_course").html("<br><p align='center'><img src='<?php echo Layout::path(); ?>images/standard/loadbar.gif'></p>");
        var posting = $.get( 'ajax.server.php',
                    {r: 'coursepath/all',
                     rnd:'<?php echo time(); ?>',
                     filter_status: status,
                     filter_text:ft,
                     filter_year:cyear
                    }
        );

        posting.done(function(responseText){
            $("#div_course").html(responseText);
            if (window.renderLucideIcons) { window.renderLucideIcons(document.getElementById('div_course')); }
            if (window.OneGovTheme && window.OneGovTheme.initLists) { window.OneGovTheme.initLists(document.getElementById('div_course')); }
        });
    }

    function coursepath_search_callback_reset() {
        clearCurrentFilter();
        $("#coursepath_search_filter_year").selectpicker('val', '0');
        $("#coursepath_search_filter_text").val("")
        coursepath_search_callback_set()
    }


    function expandCourses(id_path, type){

        $("#courses_"+id_path).css("display", "block");

        a = '<a class="no_decoration" href="javascript:;" onclick="collapseCourses(\'' + id_path + '\',\'' + type + '\');"><span class="expand_path_info"><STRONG><?php echo Lang::t('_COLLAPSE', 'coursepath'); ?></STRONG></span> <?php echo Tangerine365\lib\Get::img('course/close.png', Lang::t('_COLLAPSE', 'coursepath')); ?></a>';

        $("#courses_link_" + type + "_" + id_path).html(a)

    }


    function collapseCourses(id_path, type){
        $("#courses_"+id_path).css("display", "none");

        a = '<a class="no_decoration" href="javascript:;" onclick="expandCourses(\'' + id_path + '\',\'' + type + '\');"><span class="expand_path_info"><strong><?php echo Lang::t('_EXPAND', 'coursepath'); ?></strong></span> <?php echo Tangerine365\lib\Get::img('course/expand.png', Lang::t('_EXPAND', 'coursepath')); ?></a>';

        $("#courses_link_" + type + "_" + id_path).html(a)

    }

</script>