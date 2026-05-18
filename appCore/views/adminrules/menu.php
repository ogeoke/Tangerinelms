<?php
    $title =  $model->getGroupName($idst);
    echo getContentHeader($title, [
        ['label' => Lang::t('_ADMIN_RULES', 'adminrules'), 'url' => 'index.php?r=adm/adminrules/show'],
        ['label' => ucfirst(Lang::t('_EDIT', 'standard'))]
    ]);
?>

<div class="std_block">
	<?php
        echo $save_res
                . Form::openForm('admin_menu_form', 'index.php?r=adm/adminrules/menu&idst=' . $idst)
                . Form::getHidden('active_tab', 'active_tab', $active_tab);
    ?>

	<div id="" class="">
		<ul class="nav nav-pills">
            <?php
            foreach ($menu as $id => $menu_item) { ?>
                
                <li class="<?php echo $id == $active_tab ? 'active' : ''; ?>">
                    
                    <a
                        href="#tab_g_<?php echo $id; ?>"
                        data-toggle="pill"
                        class="nav-link <?php echo $id == $active_tab ? 'active' : ''; ?>"
                    >
                        <em><?php echo Lang::t($menu_item->name, 'menu'); ?></em>
                    </a>

                </li>

            <?php } ?>
        </ul>
		<div class="tab-content">
			<?php
                foreach ($menu as $id => $menu_item) {
                    // print the tab content
                    echo '<div class="tab-pane' . ($id == $active_tab ? ' active' : '') . '" id="tab_g_' . $id . '">'
                        . Form::openElementSpace();

                    $model->printPageWithElement($menu_item->idMenu, $idst);

                    echo Form::closeElementSpace()
                            . '</div>';
                }
            ?>
		</div>
		<div class="nofloat">&nbsp;</div>
	</div>

	<?php
        echo Form::openButtonSpace()
                . Form::getButton('save', 'save', Lang::t('_SAVE', 'adminrules'))
                . Form::getButton('undo', 'undo', Lang::t('_UNDO', 'adminrules'), 'forma-button forma-button-v1')
                . Form::closeButtonSpace()
                . Form::closeForm();
    ?>

</div>

<script type="text/javascript">
YAHOO.util.Event.onDOMReady(function(){
	var tab_view = new YAHOO.widget.TabView('global_conf', {});
	//tab_view.tabsChange.subscribe('activeTabChange', function(data){alert('vediamo se vieni chiamato');/*YAHOO.util.Dom.get('active_tab').value = new_value;*/});
});
</script>