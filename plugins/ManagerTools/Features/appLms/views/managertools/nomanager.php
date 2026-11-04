<?php
use Plugin\TalentMarketplace\Support\Text;

echo getContentHeader(Text::t('My team'), [['label' => Text::t('My team'), 'url' => '#']]);
?>
<div class="mgt">
    <div class="mgt-card mgt-empty-state">
        <h3><?php echo Text::h(Text::t('No team assigned to you yet')); ?></h3>
        <p><?php echo Text::h(Text::t('This page is for managers. When an administrator assigns people to you, you will see here the skills of your team against what their roles need, a page for each person, and who could take on a role.')); ?></p>
    </div>
</div>
