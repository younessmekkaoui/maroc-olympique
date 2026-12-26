/**
 * @file
 * Draws the "athletes and medals per Games" chart with Chart.js.
 *
 * The data is computed in PHP (MedalsChartBlock) and passed through
 * drupalSettings.marocOlympique.medalsChart.
 */
((Drupal, drupalSettings, once) => {
  Drupal.behaviors.moMedalsChart = {
    attach(context) {
      const data = drupalSettings.marocOlympique?.medalsChart;
      if (!data || typeof window.Chart === 'undefined') {
        return;
      }
      once('mo-medals-chart', '.mo-medals-chart canvas', context).forEach(
        (canvas) => {
          const rtl = document.documentElement.dir === 'rtl';
          // eslint-disable-next-line no-new
          new window.Chart(canvas, {
            data: {
              labels: data.labels,
              datasets: [
                {
                  type: 'bar',
                  label: data.athletesLabel,
                  data: data.athletes,
                  backgroundColor: 'rgba(0, 98, 51, 0.75)',
                  yAxisID: 'athletes',
                },
                {
                  type: 'line',
                  label: data.medalsLabel,
                  data: data.medals,
                  borderColor: '#c1272d',
                  backgroundColor: '#c1272d',
                  tension: 0.2,
                  yAxisID: 'medals',
                },
              ],
            },
            options: {
              responsive: true,
              maintainAspectRatio: false,
              locale: document.documentElement.lang || 'fr',
              plugins: { legend: { rtl, position: 'bottom' } },
              scales: {
                x: { reverse: rtl },
                athletes: {
                  position: rtl ? 'right' : 'left',
                  beginAtZero: true,
                  title: { display: true, text: data.athletesLabel },
                },
                medals: {
                  position: rtl ? 'left' : 'right',
                  beginAtZero: true,
                  ticks: { precision: 0 },
                  grid: { drawOnChartArea: false },
                  title: { display: true, text: data.medalsLabel },
                },
              },
            },
          });
        },
      );
    },
  };
})(Drupal, drupalSettings, once);
