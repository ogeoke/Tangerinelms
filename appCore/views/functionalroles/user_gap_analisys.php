<?php echo getTitleArea($title_arr); ?>
<script type="text/javascript">
var UserGapAnalisys = {

	gotFormatter: function(elLiner, oRecord, oColumn, oData) {
		elLiner.innerHTML = oRecord.getData("type") == 'flag'
			? (oData > 0 ? '<span class="ico-only subs_actv"><i data-lucide="circle-check" aria-hidden="true"></i><span class="ico-label"><?php echo Lang::t('_COMPETENCE_OBTAINED', 'competences'); ?></span></span>' : '')
			: oData;
	},

	reqFormatter: function(elLiner, oRecord, oColumn, oData) {
		elLiner.innerHTML = oRecord.getData("type") == 'flag'
			? '<span class="ico-only subs_actv"><i data-lucide="circle-check" aria-hidden="true"></i><span class="ico-label"><?php echo Lang::t('_COMPETENCE_OBTAINED', 'competences'); ?></span></span>'
			: oData;
	},

	gapFormatter: function(elLiner, oRecord, oColumn, oData) {
		if (oRecord.getData("type") == 'flag') {
			elLiner.innerHTML = '';
			return;
		}
		elLiner.innerHTML = oData <= 0
			? '<b class="green">'+Math.abs(oData)+'</b>'//? '<span class="ico-only subs_actv"><i data-lucide="circle-check" aria-hidden="true"></i><span class="ico-label"><?php ?></span></span>'
			: '<b class=red>- '+oData+'</b>';
	},

	expireFormatter: function(elLiner, oRecord, oColumn, oData) {
		elLiner.innerHTML = (oRecord.getData("is_expired")
			? '<span class="ico-only fd_notice"><i data-lucide="triangle-alert" aria-hidden="true"></i><span class="ico-label"><?php ?></span></span>&nbsp;<b class="red">'+oData+'</b>'
			: oData);
	},

	requestBuilder: function (oState, oSelf) {
		var sort, dir, startIndex, results;
		oState = oState || {pagination: null, sortedBy: null};
		startIndex = (oState.pagination) ? oState.pagination.recordOffset : 0;
		results = (oState.pagination) ? oState.pagination.rowsPerPage : null;
		sort = (oState.sortedBy) ? oState.sortedBy.key : oSelf.getColumnSet().keys[0].getKey();
		dir = (oState.sortedBy && oState.sortedBy.dir === YAHOO.widget.DataTable.CLASS_DESC) ? "desc" : "asc";
		UserGapAnalisys.sort = sort;
        UserGapAnalisys.dir = dir;
        return "&results=" + results +
				"&startIndex=" + startIndex +
				"&sort=" + sort +
				"&dir=" + dir+
				"&id_fncrole=" + <?php echo (int) $id_fncrole; ?> +
				"&id_user=" + <?php echo (int) $id_user; ?>;
	},
    exportCSV: function(e) {
        YAHOO.util.Event.preventDefault(e);
        window.open("index.php?r=adm/functionalroles/export_user_gap&id_fncrole=" + <?php echo (int) $id_fncrole; ?> +"&id_user=" + <?php echo (int) $id_user; ?>+"&format=csv&sort=" + UserGapAnalisys.sort + "&dir=" + UserGapAnalisys.dir);
    },
    exportXLS: function(e) {
        YAHOO.util.Event.preventDefault(e);
        window.open("index.php?r=adm/functionalroles/export_user_gap&id_fncrole=" + <?php echo (int) $id_fncrole; ?> +"&id_user=" + <?php echo (int) $id_user; ?>+"&format=xls&sort=" + UserGapAnalisys.sort + "&dir=" + UserGapAnalisys.dir);
   },

	oChart: null,
	initChart: function(oTable) {
		var data = [<?php
            $_arr = [];
            foreach ($chart_data as $record) {
                $_arr[] = '{competence: ' . $record['competence'] . ', '
                    . 'score_got: ' . ($record['score_got'] - $record['gap_positive']) . ', '
                    . 'gap_negative: ' . $record['gap_negative'] . ', '
                    . 'gap_positive: ' . $record['gap_positive'] . ', '
                    . 'gap_percent_negative: ' . ($record['gap_percent'] < 0 ? $record['gap_percent'] : 0) . ', '
                    . 'gap_percent_positive: ' . ($record['gap_percent'] >= 0 ? $record['gap_percent'] : 0) . '}';
            }
            if (!empty($_arr)) {
                echo implode(',', $_arr);
            }
        ?>];

		var oDs = new YAHOO.util.DataSource(data);
		oDs.responseType = YAHOO.util.DataSource.TYPE_JSARRAY;
		oDs.responseSchema = { fields: ["competence", "score_got", "gap_negative", "gap_positive", "gap_percent_negative", "gap_percent_positive"] };
		//oTable.getDataSource();
/*
		var seriesDef = [
			{
				xField: "score_got",
				displayName: "<?php echo Lang::t('_SCORE', 'competences'); ?>",
				style: {
					fillColor: 0x0000FF
				}
			},
			{
				xField: "gap_negative",
				displayName: "<?php echo Lang::t('_GAP', 'fncroles'); ?>",
				style: {
					fillColor: 0xFF0000
				}
			},
			{
				xField: "gap_positive",
				displayName: "<?php echo Lang::t('_GAP', 'fncroles'); ?>",
				style: {
					fillColor: 0x00FF00
				}
			}
		];

		//used to format x axis
		var formatLabel = function( value ) {
			return value//YAHOO.util.Number.format(Number(value), {prefix: "$", thousandsSeparator: ","});
		}

		//Numeric Axis
		var scoreAxis = new YAHOO.widget.NumericAxis();
		scoreAxis.stackingEnabled = true;
		scoreAxis.labelFunction = formatLabel;

		this.oChartLinear = new YAHOO.widget.StackedBarChart("gap_chart", oDs, {
			series: seriesDef,
			yField: "competence",
			xAxis: scoreAxis
		});
*/
		var seriesDef = [
			{
				xField: "gap_percent_negative",
				displayName: "<?php echo Lang::t('_GAP', 'competences'); ?>",
				style: {
					fillColor: 0xCC0000,
					borderColor: 0xCC0000
				}
			},
			{
				xField: "gap_percent_positive",
				displayName: "<?php echo Lang::t('_GAP', 'competences'); ?>",
				style: {
					fillColor: 0x243356,
					borderColor: 0x243356
				}
			}
		];

		//used to format x axis
		var formatLabel = function( value ) {
			return value + " %";//YAHOO.util.Number.format(Number(value), {prefix: "$", thousandsSeparator: ","});
		}

		//Numeric Axis
		var scoreAxis = new YAHOO.widget.NumericAxis();
		scoreAxis.stackingEnabled = true;
		scoreAxis.labelFunction = formatLabel;

        this.oChartPercent = new YAHOO.widget.StackedBarChart("gap_chart", oDs, {
			series: seriesDef,
			yField: "competence",
			xAxis: scoreAxis,
			style: {
				xAxis:{
					zeroGridLine: {
						size:2,
						color:0x000000
					}
				}
			}
		});
	},
    initApexChart: function(oTable) {
        const container = document.getElementById("gap_chart");
        container.innerHTML = "";
        // Prepare all fields
        const data = <?php echo json_encode(array_map(function($record) {
            return [
                'competence' => trim($record['competence'], '"'),
                'score_got' => $record['score_got'] - $record['gap_positive'],
                'gap_negative' => $record['gap_negative'],
                'gap_positive' => $record['gap_positive'],
                'gap_percent_negative' => $record['gap_percent'] < 0 ? round(abs($record['gap_percent']), 2) : 0,
                'gap_percent_positive' => $record['gap_percent'] >= 0 ? round($record['gap_percent'], 2) : 0,
            ];
        }, $chart_data), JSON_UNESCAPED_UNICODE); ?>;

        if (!data.length) {
            container.innerHTML = "<p class='text-center text-gray-500'>No chart data available</p>";
            return;
        }

        const categories = data.map(d => d.competence);

        // Prevent negative heights by ensuring no NaN or undefined
        const negative = data.map(d => Math.abs(d.gap_percent_negative || 0));
        const positive = data.map(d => Math.abs(d.gap_percent_positive || 0));

        if (this.oChartPercent && this.oChartPercent.destroy) {
            this.oChartPercent.destroy();
        }

        console.log(categories.length)
        const options = {
            chart: {
                type: 'bar',
                height: Math.max(categories.length * 60, 150),
                stacked: true,
                toolbar: { show: false },
                animations: { enabled: true },
            },
            plotOptions: {
                bar: {
                    horizontal: true,
                    barHeight: categories.length <= 2 ? '35%' : '70%',
                    borderRadius: 3,
                    distributed: false,
                    dataLabels: { position: 'center' }
                }
            },
            colors: ['#CC0000', '#243356'],
            series: [
                {
                    name: 'Gap Negative (%)',
                    data: negative.map(n => -n) // make them negative
                },
                {
                    name: 'Gap Positive (%)',
                    data: positive
                }
            ],
            xaxis: {
                categories,
                title: { text: 'Gap (%)' },
                labels: {
                    formatter: val => val + "%"
                },
                min: -100,
                max: 100
            },
            yaxis: {
                labels: {
                    style: { fontWeight: 600 }
                }
            },
            tooltip: {
                shared: true,
                y: {
                    formatter: val => Math.abs(val) + "%"
                }
            },
            dataLabels: {
                enabled: true,
                formatter: val => val === 0 ? '' : Math.abs(val) + "%",
                style: { fontSize: '11px' }
            },
            grid: {
                borderColor: '#eee',
                xaxis: { lines: { show: true } },
                yaxis: { lines: { show: false } }
            },
            legend: {
                position: 'bottom'
            }
        };

        this.oChartPercent = new ApexCharts(container, options);
        this.oChartPercent.render();
    }

};

YAHOO.util.Event.onDOMReady(function(e) {
    UserGapAnalisys.sort = 'competence';
    UserGapAnalisys.dir = 'ASC';
	//UserGapAnalisys.initChart();
    UserGapAnalisys.initApexChart();
});
</script>
<div class="std_block">
<?php echo getBackUi('index.php?r=adm/functionalroles/' . ($from_gap ? 'man_users' : 'gap_analisys') . '&id=' . $id_fncrole, Lang::t('_BACK', 'standard')); ?>
	<div class="align-center">
    <div style="width:90%; margin:auto;">
        <div id="gap_chart" style="width:100%; height:<?php echo '' . (count($chart_data) * 30 + 50); ?>px;"></div>
		</div>
	</div>
	<br />
<?php

$icon_history = '<span class="ico-only subs_elem"><i data-lucide="history" aria-hidden="true"></i><span class="ico-label">' . Lang::t('_HISTORY', 'standard') . '</span></span>';
//$icon_del = '<span class="ico-sprite subs_del"><span>'.Lang::t('_UNASSIGN', 'competences').'</span></span>';

$columns = [];
$columns[] = ['key' => 'competence', 'label' => Lang::t('_COMPETENCE', 'competences'), 'sortable' => true];
$columns[] = ['key' => 'score_got', 'label' => Lang::t('_SCORE', 'competences'), 'sortable' => true, 'formatter' => 'UserGapAnalisys.gotFormatter', 'className' => 'img-cell'];
$columns[] = ['key' => 'score_req', 'label' => Lang::t('_REQUIRED_SCORE', 'competences'), 'sortable' => true, 'formatter' => 'UserGapAnalisys.reqFormatter', 'className' => 'img-cell'];
$columns[] = ['key' => 'gap', 'label' => Lang::t('_GAP', 'fncroles'), 'sortable' => true, 'formatter' => 'UserGapAnalisys.gapFormatter', 'className' => 'img-cell'];
$columns[] = ['key' => 'last_assign_date', 'label' => Lang::t('_DATE_OBTAINED', 'competences'), 'sortable' => true, 'className' => 'img-cell'];
$columns[] = ['key' => 'date_expire', 'label' => Lang::t('_EXPIRATION_DATE', 'competences')/*, 'sortable' => true*/, 'formatter' => 'UserGapAnalisys.expireFormatter', 'className' => 'img-cell'];

$rel_actions = '<a class="ico-action subs_csv" title="' . Lang::t('_EXPORT_CSV', 'report') . '" '
    . 'href="javascript: UserGapAnalisys.exportCSV(this);"><i data-lucide="file-text" aria-hidden="true"></i>'
    . '<span>' . Lang::t('_EXPORT_CSV', 'report') . '</span></a>'
    . '<a class="ico-action subs_xls" title="' . Lang::t('_EXPORT_XLS', 'report') . '" '
    . 'href="javascript: UserGapAnalisys.exportXLS(this);"><i data-lucide="file-spreadsheet" aria-hidden="true"></i>'
    . '<span>' . Lang::t('_EXPORT_XLS', 'report') . '</span></a>'
/*$rel_actions = '<a class="ico-wt-sprite subs_csv" title="'.Lang::t('_EXPORT_CSV', 'report').'" '
    .'href="index.php?r=adm/functionalroles/export_gap&id_fncrole='.(int)$id_fncrole.'&format=csv">'
    .'<span>'.Lang::t('_EXPORT_CSV', 'report').'</span></a>'
    .'<a class="ico-action subs_xls" title="'.Lang::t('_EXPORT_XLS', 'report').'" '
    .'href="index.php?r=adm/functionalroles/export_gap&id_fncrole='.(int)$id_fncrole.'&format=xls"><i data-lucide="file-spreadsheet" aria-hidden="true"></i>'
    .'<span>'.Lang::t('_EXPORT_XLS', 'report').'</span></a>'*/;

$this->widget('table', [
    'id' => 'fncroles_usergap_table',
    'ajaxUrl' => 'ajax.adm_server.php?r=adm/functionalroles/getusergaptabledata',
    'rowsPerPage' => Tangerine365\lib\Get::sett('visuItem', 25),
    'startIndex' => 0,
    'results' => Tangerine365\lib\Get::sett('visuItem', 25),
    'sort' => 'competence',
    'dir' => 'asc',
    'generateRequest' => 'UserGapAnalisys.requestBuilder',
    'columns' => $columns,
    'rel_actions' => $rel_actions,
    'fields' => ['last_assign_date', 'date_expire', 'score_req', 'score_got', 'gap', 'competence', 'id_competence', 'is_expired', 'type'],
]);

?>
<?php echo getBackUi('index.php?r=adm/functionalroles/' . ($from_gap ? 'man_users' : 'gap_analisys') . '&id=' . $id_fncrole, Lang::t('_BACK', 'standard')); ?>
</div>