<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

// A chart box. Expects $charts: list of [id, title, type, labels, datasets (label, data, color), options] ; Chart.js 2.x.
// Everything that reaches the page is escaped: titles as HTML, data as JSON with < > & ' " encoded.
$esc = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
?>
<div class="row g-3 mb-4">
    <?php foreach ($charts as $chart): ?>
        <div class="col-12 col-lg-<?php echo (int) ($chart['width'] ?? 6); ?>">
            <div class="card shadow-sm border-0" style="height:100%"><?php /* not .h-100: the theme makes it 100px tall */ ?>
                <div class="card-body">
                    <h5 class="fw-bold mb-3"><?php echo $esc($chart['title']); ?></h5>
                    <?php if (array_sum(array_map('array_sum', array_column($chart['datasets'], 'data'))) <= 0): ?>
                        <p class="text-muted mb-0"><?php echo $esc(Lang::t('_ANALYTICS_NO_DATA', 'report', [], false, 'Nothing to show for these filters.')); ?></p>
                    <?php else: ?>
                        <div style="position:relative;height:<?php echo (int) ($chart['height'] ?? 260); ?>px">
                            <canvas id="<?php echo $esc($chart['id']); ?>" role="img" aria-label="<?php echo $esc($chart['title']); ?>"></canvas>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<script>
(function () {
    if (typeof Chart === 'undefined') { return; }
    var charts = <?php echo json_encode($charts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR); ?>;
    charts.forEach(function (c) {
        var canvas = document.getElementById(c.id);
        if (!canvas) { return; }
        var pie = c.type === 'doughnut' || c.type === 'pie';
        var horizontal = c.type === 'horizontalBar';
        var multi = c.datasets.length > 1;
        var scales = {};
        if (!pie) {
            var whole = function (v) { return Math.floor(v) === v ? v : null; };
            var value = {ticks: {beginAtZero: true, callback: whole, userCallback: whole}};
            if (c.max) { value.ticks.max = c.max; }
            var category = {ticks: {autoSkip: false}};
            scales = horizontal ? {xAxes: [value], yAxes: [category]} : {yAxes: [value], xAxes: [{ticks: {autoSkip: c.type === 'line'}}]};
        }
        new Chart(canvas.getContext('2d'), {
            type: c.type,
            data: {
                labels: c.labels,
                datasets: c.datasets.map(function (d) {
                    return {label: d.label, data: d.data, backgroundColor: d.color, borderColor: c.type === 'line' ? d.color : undefined,
                        fill: false, lineTension: 0.2, borderWidth: c.type === 'line' ? 2 : 0};
                })
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                legend: {display: pie || multi, position: 'bottom'},
                scales: scales
            }
        });
    });
})();
</script>
