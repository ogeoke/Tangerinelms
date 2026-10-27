<?php
    $title = $model->getAdminFullname($id_user);
    echo getContentHeader($title, [
        ['label' => Lang::t('_ADMIN_MANAGER', 'menu'), 'url' => 'index.php?r=adm/adminmanager/show'],
        ['label' => Lang::t('_COURSES', 'adminmanager')]
    ]);

    echo '<div class="std_block">'
            . Form::openForm('courses_association_form', 'index.php?r=adm/adminmanager/courses&id_user=' . $id_user)
            . Form::openElementSpace()
            . '<div class="am-choices">'
            . '<label class="am-choice" for="all_courses"><input id="all_courses" name="all_courses" type="radio" value="1" ' . ($all_courses == 1 ? 'checked="checked"' : '') . ' />'
            . ' <span>' . Lang::t('_ALL_COURSES', 'adminmanager') . '</span></label>'
            . '<label class="am-choice" for="cat_courses"><input id="cat_courses" name="all_courses" type="radio" value="-1" ' . ($all_courses == -1 ? 'checked="checked"' : '') . ' />'
            . ' <span>' . Lang::t('_ALL_COURSES_IN_CATALOGUE', 'adminmanager') . '</span></label>'
            . '<label class="am-choice" for="sel_courses"><input id="sel_courses" name="all_courses" type="radio" value="0" ' . ($all_courses == 0 ? 'checked="checked"' : '') . ' />'
            . ' <span>' . Lang::t('_SELECT', 'adminmanager') . '</span></label>'
            . '</div>'
            . Form::closeElementSpace()
            . Form::openElementSpace()
            . '<div id="course_selector" style="display:' . ($all_courses ? 'none' : 'block') . ';">';

    echo $course_selector->loadSelector(true, true);

    echo '</div>'
            . Form::closeElementSpace()
            . Form::openButtonSpace()
            . Form::getButton('save', 'save', Lang::t('_SAVE', 'adminmanager'))
            . Form::getButton('undo', 'undo', Lang::t('_UNDO', 'adminmanager'), 'forma-button forma-button-v1')
            . Form::closeButtonSpace()
            . Form::closeForm()
    . '</div>';

?>
<script type="text/javascript">
	function selectorEvent(e) {
		var div = YAHOO.util.Dom.get('course_selector');
		var all = YAHOO.util.Dom.get('all_courses');
		var cat = YAHOO.util.Dom.get('cat_courses');
		var sel = YAHOO.util.Dom.get('sel_courses');

		if(all.checked)
			div.style.display = 'none';
		if(cat.checked)
			div.style.display = 'none';
		if(sel.checked)
			div.style.display = 'block';
	}
	YAHOO.util.Event.addListener(['all_courses', 'sel_courses', 'cat_courses'], 'click', selectorEvent);
</script>
