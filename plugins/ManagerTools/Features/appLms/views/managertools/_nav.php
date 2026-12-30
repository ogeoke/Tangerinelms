<?php
/** The two pages of "My team": the team skills and the role match. $mgtTab is the open one ('team' or 'role'). */
use Plugin\TalentMarketplace\Support\Text;

$mgtTab = $mgtTab ?? 'team';
?>
<nav class="mgt-tabs" aria-label="<?php echo Text::h(Text::t('My team')); ?>">
    <a href="index.php?r=lms/managertools/show" class="<?php echo $mgtTab === 'team' ? 'is-active' : ''; ?>"><?php echo Text::h(Text::t('Team skills')); ?></a>
    <a href="index.php?r=lms/managertools/rolematch" class="<?php echo $mgtTab === 'role' ? 'is-active' : ''; ?>"><?php echo Text::h(Text::t('Role match')); ?></a>
    <?php if (\PluginManager::is_plugin_active('AtRiskNudges')) { ?>
        <a href="index.php?r=lms/atrisknudges/show" class="<?php echo $mgtTab === 'reminders' ? 'is-active' : ''; ?>"><?php echo Text::h(Text::t('Team reminders')); ?></a>
    <?php } ?>
</nav>
