//[Dashboard Javascript]

//Project:	EduAdmin - Responsive Admin Template
//Primary use:   Used only for the main dashboard (index.html)


$(function () {
  'use strict';

  const rootStyles = getComputedStyle(document.documentElement);
  const mainColor = rootStyles.getPropertyValue('--color-primary').trim();
  const secondaryColor = rootStyles.getPropertyValue('--color-secondary').trim() || '#ff9800';
  const darkColor = rootStyles.getPropertyValue('--bs-dark').trim() || '#212529';


	var options = {
          series: [{
          name: 'Hours spent',
          data: [8, 9, 2, 4, 7, 1, 6]
        }],
          chart: {
		  foreColor:"#bac0c7",
          type: 'bar',
          height: 200,
          stacked: true,
          toolbar: {
            show: false
          },
          zoom: {
            enabled: true
          }
        },
        responsive: [{
          breakpoint: 480,
          options: {
            legend: {
              position: 'bottom',
              offsetX: -10,
              offsetY: 0
            }
          }
        }],
		grid: {
			show: true,
			borderColor: '#f7f7f7',
		},
		colors:[mainColor],
        plotOptions: {
          bar: {
            horizontal: false,
            columnWidth: '20%',
		    colors: {
				backgroundBarColors: ['#f0f0f0'],
				backgroundBarOpacity: 1,
			},
          },
        },
        dataLabels: {
          enabled: false
        },

        xaxis: {
          categories: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
        },
        legend: {
          show: false,
        },
        fill: {
          opacity: 1
        }
        };

        var chart = new ApexCharts(document.querySelector("#charts_widget_1_chart"), options);
        chart.render();




		



}); // End of use strict
