document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.admin-order-transition').forEach((button) => {
    button.addEventListener('click', async () => {
      if (button.dataset.nextStatus === 'mark_cod_paid' && !window.confirm('Xác nhận đã nhận đủ tiền mặt cho đơn hàng này?')) return;
      button.disabled = true;
      const body = new FormData();
      body.append('order_id', button.dataset.orderId);
      body.append('status', button.dataset.nextStatus);
      body.append('csrf_token', document.querySelector('meta[name="csrf-token"]')?.content || '');
      try {
        const response = await fetch(window.adminOrderStatusUrl, { method: 'POST', body, credentials: 'same-origin' });
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || 'Không thể cập nhật đơn.');
        window.location.reload();
      } catch (error) {
        window.alert(error.message);
        button.disabled = false;
      }
    });
  });

  const canvas = document.getElementById('orRevenueChart');
  if (canvas && window.Chart && window.adminRevenueSeries) {
    const data = window.adminRevenueSeries;
    const hasRevenue = Array.isArray(data.values) && data.values.some(value => Number(value) > 0);
    if (!hasRevenue) {
      canvas.hidden = true;
      const empty = document.getElementById('or-chart-fallback');
      if (empty) {
        empty.textContent = 'Chưa có doanh thu trong khoảng thời gian này.';
        empty.hidden = false;
      }
      return;
    }
    try { new Chart(canvas, {
      type: 'line',
      data: { labels: data.labels.map(day => new Date(`${day}T12:00:00`).toLocaleDateString('vi-VN', { day: '2-digit', month: '2-digit' })), datasets: [{ data: data.values, borderColor: '#24583e', backgroundColor: 'rgba(36,88,62,.10)', fill: true, tension: .28, borderWidth: 2, pointRadius: data.values.length > 30 ? 0 : 3, pointHoverRadius: 5 }] },
      options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { callbacks: { label: context => `${new Intl.NumberFormat('vi-VN').format(Math.round(context.parsed.y))} ₫` } } }, scales: { y: { beginAtZero: true, ticks: { precision: 0, font: { family: 'AdminRoboto, Roboto, sans-serif', size: 12 }, callback: value => `${new Intl.NumberFormat('vi-VN').format(Math.round(value))} ₫` }, grid: { color: '#e8ece7' } }, x: { grid: { display: false }, ticks: { autoSkip: true, maxTicksLimit: 10, font: { family: 'AdminRoboto, Roboto, sans-serif', size: 12 } } } } }
    }); } catch (error) {
      canvas.hidden = true;
      document.getElementById('or-chart-fallback')?.removeAttribute('hidden');
    }
  } else if (canvas) {
    canvas.hidden = true;
    document.getElementById('or-chart-fallback')?.removeAttribute('hidden');
  }
});
