<?php

use Plugin\AtRiskNudges\Text;

/** The two tabs of the Admin Insights screen. $arnTab is the open one ('insights' or 'atrisk'). */
\Util::get_css(\Tangerine365\lib\Get::rel_path('base') . '/plugins/AtRiskNudges/assets/atrisknudges.css?v=' . (int)filemtime(_plugins_ . '/AtRiskNudges/assets/atrisknudges.css'), true, true);
?>
<nav class="arn-tabs arn-tabs--page">
    <a class="<?php echo $arnTab === 'insights' ? 'is-active' : ''; ?>" href="index.php?r=alms/admininsights/show"><?php echo Text::h(Text::t('Ask your reports')); ?></a>
    <a class="<?php echo $arnTab === 'atrisk' ? 'is-active' : ''; ?>" href="index.php?r=alms/atrisknudges/show"><?php echo Text::h(Text::t('At-risk learners')); ?></a>
</nav>
