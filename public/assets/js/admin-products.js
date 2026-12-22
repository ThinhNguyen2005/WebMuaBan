function escapeHtmlAdminProduct(value) {
    return String(value ?? '').replace(/[&<>"']/g, character => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[character]);
}

function showConfirmDialog(title, message, confirmCallback, options = {}) {
    document.getElementById('admin-confirm-overlay')?.remove();
    const opener = document.activeElement;
    const dialog = document.createElement('dialog');
    dialog.id = 'admin-confirm-overlay';
    dialog.className = 'catalog-confirm-dialog';
    dialog.setAttribute('aria-labelledby', 'admin-confirm-title');
    dialog.innerHTML = `<section class="catalog-confirm-dialog__panel"><h2 id="admin-confirm-title">${escapeHtmlAdminProduct(title)}</h2><p data-confirm-message></p><div><button type="button" data-role="cancel">Hủy</button><button type="button" class="catalog-confirm-dialog__accept ${options.confirmVariant === 'danger' ? 'is-danger' : ''}" data-role="confirm">${escapeHtmlAdminProduct(options.confirmLabel || 'Xác nhận')}</button></div></section>`;
    const messageElement = dialog.querySelector('[data-confirm-message]');
    messageElement.textContent = message;
    document.body.appendChild(dialog);
    if (typeof dialog.showModal !== 'function') {
        dialog.remove();
        if (window.confirm([title, message].join('\n\n'))) confirmCallback();
        opener?.focus?.();
        return;
    }
    dialog.showModal();

    const close = () => { if (dialog.open) dialog.close(); dialog.remove(); opener?.focus?.(); };
    dialog.querySelector('[data-role="cancel"]').addEventListener('click', close);
    dialog.addEventListener('cancel', event => { event.preventDefault(); close(); }, { once: true });
    dialog.querySelector('[data-role="confirm"]').addEventListener('click', () => { close(); confirmCallback(); });
}

document.addEventListener('DOMContentLoaded', function() {
    const bulkButtons = document.querySelectorAll('.bulk-action-btn');
    const checkboxes = document.querySelectorAll('.product-checkbox');
    const selectAll = document.querySelectorAll('#select-all-products, #select-all-products-mobile');

    function getSelectedIds() {
        const ids = [];
        document.querySelectorAll('.product-checkbox:checked').forEach(cb => {
            ids.push(cb.value);
        });
        return ids;
    }

    function updateBulkButtonsState() {
        const selectedCount = getSelectedIds().length;
        const hasSelected = selectedCount > 0;
        const bulkBar = document.querySelector('.catalog-bulk');
        const countLabel = document.querySelector('.catalog-selected-count');
        if (bulkBar) bulkBar.classList.toggle('is-visible', hasSelected);
        if (countLabel) countLabel.textContent = `${selectedCount} sản phẩm đã chọn`;
        bulkButtons.forEach(btn => {
            btn.disabled = !hasSelected;
        });
    }

    selectAll.forEach(master => master.addEventListener('change', function() {
        checkboxes.forEach(cb => { cb.checked = this.checked; });
        selectAll.forEach(other => { other.checked = this.checked; });
        updateBulkButtonsState();
    }));

    checkboxes.forEach(cb => cb.addEventListener('change', () => {
        const allSelected = checkboxes.length > 0 && [...checkboxes].every(item => item.checked);
        selectAll.forEach(master => { master.checked = allSelected; });
        updateBulkButtonsState();
    }));

    document.addEventListener('click', async event => {
        const link = event.target.closest('a.delete');
        if (!link) return;
        event.preventDefault();
        showConfirmDialog('Xác nhận xóa', 'Bạn chắc chắn muốn xóa sản phẩm này?', async () => {
            link.classList.add('disabled');
            link.setAttribute('aria-busy', 'true');
            try {
                const url = new URL(link.href, window.location.origin);
                const payload = new URLSearchParams(url.searchParams);
                const csrfMeta = document.querySelector('meta[name="csrf-token"]');
                if (csrfMeta) payload.set('csrf_token', csrfMeta.content || '');
                const response = await fetch(`${url.origin}${url.pathname}`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                    body: payload.toString(),
                    credentials: 'same-origin'
                });
                const data = await response.json();
                if (!response.ok || !data.success) throw new Error(data.message || 'Không thể xóa sản phẩm.');
                showToast('success', 'Thành công', data.message);
                window.setTimeout(() => window.location.reload(), 450);
            } catch (error) {
                showToast('error', 'Lỗi', error.message || 'Có lỗi xảy ra khi xóa');
            } finally {
                link.classList.remove('disabled');
                link.removeAttribute('aria-busy');
            }
        }, { confirmVariant: 'danger', confirmLabel: 'Xóa' });
    });

    bulkButtons.forEach(btn => {
        btn.addEventListener('click', function() {
            const action = this.getAttribute('data-bulk-action');
            const ids = getSelectedIds();
            if (!ids.length) {
                showToast('error', 'Lỗi', 'Vui lòng chọn ít nhất một sản phẩm');
                return;
            }

            let title = 'Xác nhận thao tác';
            let message = `Bạn chắc chắn muốn thực hiện thao tác này với ${ids.length} sản phẩm?`;
            if (action === 'delete') {
                title = 'Xác nhận xóa';
                message = `Bạn chắc chắn muốn xóa ${ids.length} sản phẩm? Thao tác này không thể hoàn tác.`;
            } else if (action === 'hide') {
                title = 'Ẩn sản phẩm';
                message = `Ẩn ${ids.length} sản phẩm khỏi danh sách hiển thị?`;
            } else if (action === 'feature') {
                title = 'Gắn nổi bật';
                message = `Đặt ${ids.length} sản phẩm thành nổi bật?`;
            } else if (action === 'unfeature') {
                title = 'Bỏ nổi bật';
                message = `Bỏ nổi bật ${ids.length} sản phẩm đã chọn?`;
            }

            const doBulk = async () => {
                const trigger = btn;
                const originalHtml = trigger.innerHTML;
                trigger.disabled = true;
                trigger.setAttribute('aria-busy', 'true');
                trigger.innerHTML = '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i> Đang xử lý';

                try {
                    const formData = new URLSearchParams();
                    formData.append('action', 'bulk');
                    formData.append('bulk_action', action);
                    ids.forEach(id => formData.append('ids[]', id));
                    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
                    if (csrfMeta) formData.append('csrf_token', csrfMeta.content || '');

                    const baseUrl = window.baseUrl || window.BASE_URL || '/';
                    const response = await fetch(`${baseUrl}api/admin/products/moderate?action=bulk`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                        },
                        body: formData.toString(),
                        credentials: 'same-origin'
                    });

                    if (!response.ok) {
                        throw new Error(`HTTP error! status: ${response.status}`);
                    }

                    const text = await response.text();
                    let data;
                    try {
                        data = JSON.parse(text);
                    } catch (e) {
                        console.error('Bulk response text:', text);
                        throw new Error('Server trả về dữ liệu không hợp lệ');
                    }

                    if (!data.success) {
                        showToast('error', 'Lỗi', data.message || 'Không thể thực hiện thao tác');
                        return;
                    }

                    showToast('success', 'Thành công', data.message);
                    // Refresh filtered rows, tabs, and counts from the persisted state.
                    window.setTimeout(() => window.location.reload(), 450);
                } catch (error) {
                    console.error('Bulk error:', error);
                    showToast('error', 'Lỗi', error.message || 'Đã xảy ra lỗi khi thực hiện thao tác');
                } finally {
                    trigger.innerHTML = originalHtml;
                    trigger.disabled = false;
                    trigger.removeAttribute('aria-busy');
                    trigger.focus();
                }
            };

            showConfirmDialog(title, message, doBulk);
        });
    });

    document.querySelectorAll('.status-select, .condition-select').forEach(select => {
        select.addEventListener('change', async function () {
            const productId = this.dataset.productId;
            const field = this.dataset.field;
            const oldValue = this.dataset.current;
            const newValue = this.value;
            if (oldValue === newValue) return;

            this.disabled = true;
            try {
                const formData = new URLSearchParams({ action: 'update_field', id: productId, field, value: newValue });
                const csrfMeta = document.querySelector('meta[name="csrf-token"]');
                if (csrfMeta) formData.set('csrf_token', csrfMeta.content || '');
                const baseUrl = window.baseUrl || window.BASE_URL || '/';
                const response = await fetch(`${baseUrl}api/admin/products/moderate`, {
                    method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                    body: formData.toString(), credentials: 'same-origin'
                });
                const data = await response.json();
                if (!response.ok || !data.success) throw new Error(data.message || 'Không thể cập nhật');
                this.dataset.current = newValue;
                this.className = this.className.replace(/\bstatus-(active|sold|inactive)\b/g, '').trim();
                if (field === 'status') this.classList.add(`status-${newValue}`);
                showToast('success', 'Thành công', `Đã cập nhật ${field === 'status' ? 'trạng thái' : 'tình trạng'} thành công`);
                const filter = new URLSearchParams(window.location.search).get('status');
                if (filter && field === 'status' && newValue !== filter) {
                    this.closest('tr')?.remove();
                    if (!document.querySelector('.catalog-list tbody tr')) window.location.reload();
                }
            } catch (error) {
                this.value = oldValue;
                showToast('error', 'Lỗi', error.message || 'Không thể cập nhật');
            } finally {
                this.disabled = false;
                this.focus();
            }
        });
    });

    updateBulkButtonsState();
});


