<?php
static $userSelectorStyleDone = false;
if (!$userSelectorStyleDone) {
    $userSelectorStyleDone = true; ?>
<style>
/* The older user selector (tabs of users, groups, org chart, roles) wears the same look as the new one. Inline on purpose: style_override.css is cached under an unchanged ?v= URL. */
div[id$="_tabview"] { --mus-line: color-mix(in srgb, var(--color-primary) 14%, #ffffff); --mus-soft: color-mix(in srgb, var(--color-primary) 8%, #ffffff); --mus-muted: var(--bs-secondary-color, #5f6b66); color: #1f2a24; }
div[id$="_tabview"] > .nav-pills { display: flex; gap: 6px; margin: 0 0 14px; padding: 0; list-style: none; border-bottom: 1px solid var(--mus-line); }
div[id$="_tabview"] > .nav-pills > li { margin: 0; float: none; }
div[id$="_tabview"] > .nav-pills > li > a { display: block; padding: 12px 16px; margin-bottom: -1px; border: 0; border-bottom: 3px solid transparent; border-radius: 0; background: transparent; color: var(--mus-muted); font-size: 16px; text-decoration: none; }
div[id$="_tabview"] > .nav-pills > li > a em { font-style: normal; }
div[id$="_tabview"] > .nav-pills > li.active > a, div[id$="_tabview"] > .nav-pills > li > a.active { border-bottom-color: var(--color-primary) !important; background: transparent !important; color: var(--color-primary) !important; font-weight: 600; }
div[id$="_tabview"] > .nav-pills > li > a:hover { background: var(--mus-soft); }
div[id$="_tabview"] .quick_search_form input[type=text] { height: 42px; border: 1px solid var(--mus-line); border-radius: 8px 0 0 8px; background: #fff; font-size: 15px; }
div[id$="_tabview"] .quick_search_form .reset_b { height: 42px; }
div[id$="_tabview"] .advanced_search_box, div[id$="_tabview"] .overlay_menu { border: 1px solid var(--mus-line); border-radius: 10px; background: var(--mus-soft); }
div[id$="_tabview"] table { width: 100%; border-collapse: collapse; }
div[id$="_tabview"] .yui-dt-hd th, div[id$="_tabview"] .yui-dt-hd th a, div[id$="_tabview"] thead th { background: var(--mus-soft) !important; color: #1f2a24 !important; font-weight: 600; }
div[id$="_tabview"] .yui-dt-hd th *, div[id$="_tabview"] .yui-dt-hd th.yui-dt-asc *, div[id$="_tabview"] .yui-dt-hd th.yui-dt-desc * { color: #1f2a24 !important; }
div[id$="_tabview"] .yui-dt-hd th.yui-dt-asc, div[id$="_tabview"] .yui-dt-hd th.yui-dt-desc, div[id$="_tabview"] .yui-dt-hd th.yui-dt-sortable { background: var(--mus-soft) !important; }
div[id$="_tabview"] .yui-dt-data td.yui-dt-asc, div[id$="_tabview"] .yui-dt-data td.yui-dt-desc { background: #fff !important; }
div[id$="_tabview"] .yui-dt-hd th { padding: 6px 10px; border: 0; border-bottom: 1px solid var(--mus-line); }
div[id$="_tabview"] .yui-dt-data td { border: 0; border-bottom: 1px solid var(--mus-line); background: #fff !important; font-weight: 400; }
div[id$="_tabview"] .yui-dt-data td .yui-dt-liner { padding: 9px 10px; font-weight: 400; }
div[id$="_tabview"] .yui-dt-data tr:hover td { background: color-mix(in srgb, var(--color-primary) 4%, #ffffff) !important; }
div[id$="_tabview"] .yui-dt-data tr.yui-dt-selected td, div[id$="_tabview"] .yui-dt-data tr.yui-dt-highlighted td { background: var(--mus-soft) !important; }
div[id$="_tabview"] input[type=checkbox] { width: 18px; height: 18px; accent-color: var(--color-primary); }
</style>
<?php } ?>
<?php if ($use_form_input && !$separate_input) {
    echo '<input type="hidden" id="userselector_input_' . $id . '" name="userselector_input[' . $id . ']" value="" />';
} ?>
<div id="<?php echo $id; ?>_tabview">
	<ul class="nav nav-pills">
		<?php
        if ($show_user_selector) { ?>
			<li<?php if ($selected_tab == 'user') {
            echo ' class="active"';
        } ?>>
			<a href="#<?php echo $id . '_user_tab'; ?>" data-toggle="pill" class="nav-link"><em><?php echo Lang::t('_USERS', 'admin_user_management'); ?></em></a>
		</li>
		<?php
        }
        if ($show_group_selector) { ?>
			<li<?php if ($selected_tab == 'group') {
            echo ' class="active"';
        } ?>>
			<a href="#<?php echo $id . '_group_tab'; ?>" data-toggle="pill" class="nav-link"><em><?php echo Lang::t('_GROUPS', 'admin_user_management'); ?></em></a>
		</li>
		<?php
        }
        if ($show_orgchart_selector) { ?>
			<li<?php if ($selected_tab == 'orgchart') {
            echo ' class="active"';
        } ?>>
			<a href="#<?php echo $id . '_orgchart_tab'; ?>" data-toggle="pill" class="nav-link"><em><?php echo Lang::t('_ORGCHART', 'admin_user_management'); ?></em></a>
		</li>
		<?php
        }
        if ($show_fncrole_selector) { ?>
			<li<?php if ($selected_tab == 'fncrole') {
            echo ' class="active"';
        } ?>>
			<a href="#<?php echo $id . '_fncrole_tab'; ?>" data-toggle="pill" class="nav-link"><em><?php echo Lang::t('_FUNCTIONAL_ROLE', 'fncroles'); ?></em></a>
		</li>
		<?php
        } ?>
	</ul>
<div class="tab-content">
		<?php
        if ($show_user_selector) {
            $active_class = ($selected_tab == 'user') ? ' active' : '';
            echo '<div id="' . $id . '_user_tab" class="tab-pane' . $active_class . '">';
            $this->render('_user_selector', [
                'id' => $id,
                'id_org' => $this->id_org,
                'org_type' => $this->org_type,
                'use_form_input' => $use_form_input,
                'separate_input' => $separate_input,
                'initial_selection' => $initial_selection['user'],
                'num_users_selected' => count($initial_selection['user']),
                'num_var_fields' => $user_config->num_var_fields,
                'filter_text' => $user_config->filter_text,
                'dynamic_filter' => $user_config->dynamic_filter,
                'use_suspended' => $user_config->use_suspended,
                'show_suspended' => $user_config->show_suspended,
                'fieldlist' => $user_config->fieldlist,
                'fieldlist_js' => $user_config->fieldlist_js,
                'selected' => $user_config->selected,
                'learning_filter' => $this->learning_filter,
            ]);
            echo '</div>';
        }
        if ($show_group_selector) {
            $active_class = ($selected_tab == 'group') ? ' active' : '';
            echo '<div id="' . $id . '_group_tab" class="tab-pane' . $active_class . '">';
            $this->render('_group_selector', [
                'id' => $id,
                'filter_text' => '', //TO DO: read from session ...
                'use_form_input' => $use_form_input,
                'separate_input' => $separate_input,
                'initial_selection' => $initial_selection['group'],
                'num_groups_selected' => count($initial_selection['group']),
                'learning_filter' => $this->learning_filter,
            ]);
            echo '</div>';
        }
        if ($show_orgchart_selector) {
            $active_class = ($selected_tab == 'orgchart') ? ' active' : '';
            echo '<div id="' . $id . '_orgchart_tab" class="tab-pane' . $active_class . '">';
            $this->render('_orgchart_selector', [
                'id' => $id,
                'use_form_input' => $use_form_input,
                'separate_input' => $separate_input,
                'selected_node' => 0,
                'initial_selection' => $initial_selection['orgchart'],
                'root_node_id' => $orgchart_config->root_node_id,
                'can_select_root' => $orgchart_config->can_select_root,
                'learning_filter' => $this->learning_filter,
            ]);
            echo '</div>';
        }
        if ($show_fncrole_selector) {
            $active_class = ($selected_tab == 'fncrole') ? ' active' : '';
            echo '<div id="' . $id . '_fncrole_tab" class="tab-pane' . $active_class . '">';
            $this->render('_fncrole_selector', [
                'id' => $id,
                'filter_text' => '', //TO DO: read from session ...
                'use_form_input' => $use_form_input,
                'separate_input' => $separate_input,
                'initial_selection' => $initial_selection['fncrole'],
                'num_fncroles_selected' => count($initial_selection['fncrole']),
                'learning_filter' => $this->learning_filter,
            ]);
            echo '</div>';
        }
        ?>
	</div>
</div>