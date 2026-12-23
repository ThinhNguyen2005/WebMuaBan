document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.admin-order-transition').forEach(button => {
    button.addEventListener('click', async () => {
      const isCancel = button.dataset.nextStatus === 'cancelled';
      if (!isCancel && button.dataset.nextStatus === 'mark_cod_paid' && !await window.AdminUI.confirm('Xác nhận đã nhận đủ tiền mặt cho đơn hàng này?', { title: 'Xác nhận thu tiền', confirmLabel: 'Đã thu tiền' })) return;
      let dialog = null;
      let form = null;
      if (isCancel) {
        dialog = document.createElement('dialog');
        dialog.className = 'admin-confirm-dialog admin-cancel-dialog';
        dialog.setAttribute('aria-labelledby', 'admin-cancel-title');
        dialog.innerHTML = '<form class="admin-confirm-dialog__panel"><h2 id="admin-cancel-title">Hủy đơn COD</h2><p>Nhập lý do hủy đơn. Chỉ đơn COD đang giữ tồn kho mới được hủy.</p><label for="cancel-reason">Lý do hủy <span aria-hidden="true">*</span></label><textarea id="cancel-reason" name="reason" required maxlength="500" rows="4" aria-describedby="cancel-error"></textarea><p id="cancel-error" class="admin-cancel-error" role="alert" hidden></p><div><button type="button" data-cancel-dismiss>Quay lại</button><button type="submit" class="is-danger">Hủy đơn</button></div></form>';
        document.body.append(dialog); form = dialog.querySelector('form');
        form.elements.reason.addEventListener('input', () => form.elements.reason.setCustomValidity(''));
        const close = () => { dialog.close(); dialog.remove(); };
        dialog.querySelector('[data-cancel-dismiss]').addEventListener('click', close);
        dialog.addEventListener('close', () => { button.disabled = false; dialog.remove(); }, { once: true });
        if (!dialog.showModal) { dialog.remove(); return; }
        dialog.showModal();
      }
      button.disabled = true;
      const body = new FormData();
      body.append('order_id', button.dataset.orderId);
      body.append('status', button.dataset.nextStatus);
      body.append('csrf_token', document.querySelector('meta[name="csrf-token"]')?.content || '');
      const saveButton = form?.querySelector('[type="submit"]');
      if (isCancel) form.addEventListener('submit', async event => {
        event.preventDefault();
        const reason = form.elements.reason.value.trim();
        if (!reason) { form.elements.reason.setCustomValidity('Nhập lý do hủy đơn.'); form.elements.reason.reportValidity(); return; }
        body.set('reason', reason);
        await saveOrder();
      });
      async function saveOrder() {
        if (saveButton) { saveButton.disabled = true; saveButton.setAttribute('aria-busy', 'true'); }
        try {
          const response = await fetch(window.adminOrderStatusUrl, { method: 'POST', body, credentials: 'same-origin' });
          const result = await response.json();
          if (!response.ok || !result.success) throw new Error(result.message || 'Không thể cập nhật đơn.');
          if (dialog?.open) dialog.close();
          window.location.reload();
        } catch (error) {
          const message = error instanceof TypeError ? 'Không thể kết nối máy chủ. Lý do hủy vẫn còn, hãy thử lưu lại.' : (error.message || 'Không thể cập nhật đơn.');
          if (dialog) { const errorBox = dialog.querySelector('.admin-cancel-error'); errorBox.textContent = message; errorBox.hidden = false; form.elements.reason.focus(); }
          else { window.AdminUI.toast(message, { type: 'error', title: 'Lỗi cập nhật đơn' }); button.disabled = false; }
        } finally {
          if (saveButton) { saveButton.disabled = false; saveButton.removeAttribute('aria-busy'); }
        }
      }
      if (!isCancel) await saveOrder();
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
