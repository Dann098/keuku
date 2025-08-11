// Script JS minimal
document.addEventListener('DOMContentLoaded', function () {
  // Inisialisasi Chart 30 hari jika data & Chart.js tersedia
  if (typeof Chart !== 'undefined' && window.__dashboardChart) {
    var ctx = document.getElementById('chart30');
    if (ctx) {
      var d = window.__dashboardChart;
      new Chart(ctx, {
        type: 'line',
        data: {
          labels: d.labels || [],
          datasets: [
            {
              label: 'Pemasukan',
              data: d.income || [],
              tension: 0.3
            },
            {
              label: 'Pengeluaran',
              data: d.expense || [],
              tension: 0.3
            }
          ]
        },
        options: {
          responsive: true,
          interaction: { mode: 'index', intersect: false },
          plugins: { legend: { position: 'bottom' } },
          scales: {
            y: {
              beginAtZero: true
            }
          }
        }
      });
    }
  }
});
