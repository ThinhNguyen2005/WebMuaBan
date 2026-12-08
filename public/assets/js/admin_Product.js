// Xử lý tất cả action buttons bằng AJAX với confirm + lý do từ chối
// Sử dụng Event Delegation để hỗ trợ cả nút tĩnh (trong bảng) và nút động (trong modal)
function escapeHtmlAdminProduct(text) {
    if (text === null || text === undefined) return '';
    return String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

document.addEventListener('click', function (e) {
    // Tìm thẻ a.action-btn gần nhất
    const btn = e.target.closest('a.action-btn:not(.delete)');
    if (!btn) return;

    // Delete được xử lý riêng bên dưới (nếu có logic riêng, nhưng ở đây đã exclude bằng :not(.delete))
    if (btn.classList.contains('delete')) return;

    e.preventDefault();

    const url = new URL(btn.href, window.location.origin);
    const action = url.searchParams.get('action');
    // Hỗ trợ cả table row và product card
    const productRow = btn.closest('tr') || btn.closest('.product-card');

    const doRequest = async (extraParams = {}) => {
        const originalHtml = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
        btn.classList.add('disabled');

        try {
            const payload = new URLSearchParams();
            url.searchParams.forEach((value, key) => {
                payload.set(key, value);
            });
            Object.entries(extraParams).forEach(([key, value]) => {
                if (value !== undefined && value !== null) {
                    payload.set(key, value);
                }
            });
            const csrfMeta = document.querySelector('meta[name="csrf-token"]');
            if (csrfMeta && !payload.has('csrf_token')) {
                payload.set('csrf_token', csrfMeta.getAttribute('content') || '');
            }

            const response = await fetch(`${url.origin}${url.pathname}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                },
                body: payload.toString(),
                credentials: 'same-origin'
            });
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }

            const responseText = await response.text();
            let data;
            try {
                data = JSON.parse(responseText);
            } catch (parseError) {
                console.error('Response text:', responseText);
                throw new Error('Server returned invalid JSON format');
            }

            if (!data.success) {
                showToast('error', 'Lỗi', data.message);
                return;
            }

            showToast('success', 'Thành công', data.message);

            // Xử lý UI update sau khi thành công
            if (data.action === 'delete') {
                if (productRow) {
                    productRow.style.transition = 'opacity 0.5s ease';
                    productRow.style.opacity = '0';
                    setTimeout(() => productRow.remove(), 500);
                } else {
                    // Nếu là modal, có thể cần reload hoặc update UI khác
                    if (window.closeProductDetailModal) window.closeProductDetailModal();
                    // Reload trang để cập nhật danh sách vì không xác định được row
                    setTimeout(() => window.location.reload(), 1000);
                }
            } else if (data.action === 'toggle_featured') {
                if (productRow) updateFeaturedStatus(productRow, data.isFeatured);

                if (data.autoUnfeaturedId) {
                    const oldRow = document.querySelector(`tr[data-product-id="${data.autoUnfeaturedId}"]`);
                    if (oldRow) {
                        updateFeaturedStatus(oldRow, false);
                    }
                }
            } else if (data.action === 'approve' || data.action === 'reject') {
                // Nếu đang trong modal
                if (window.closeProductDetailModal && document.getElementById('productDetailModal') && !document.getElementById('productDetailModal').classList.contains('hidden')) {
                    window.closeProductDetailModal();
                    // Reload table hoặc remove row
                    if (productRow) {
                        productRow.remove();
                    } else {
                        // Nếu gọi từ modal mà không tìm thấy row (case hiếm), reload
                        setTimeout(() => window.location.reload(), 500);
                    }
                } else {
                    // Logic cũ cho button trên table
                    if (productRow) {
                        productRow.querySelectorAll('.action-btn').forEach(b => {
                            b.style.display = 'none';
                        });
                        const statusCell = productRow.querySelector('td:nth-child(6)');
                        if (statusCell) {
                            statusCell.innerHTML = data.action === 'approve'
                                ? '<span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300">Đang bán</span>'
                                : '<span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-red-50 text-red-700 dark:bg-red-500/10 dark:text-red-300">Đã từ chối</span>';
                        }
                    }
                }
            }

            if (document.querySelectorAll('table tbody tr').length === 0) {
                const table = document.querySelector('table');
                if (table) {
                    table.insertAdjacentHTML(
                        'afterend',
                        '<p class="mt-3 text-sm text-gray-500 dark:text-gray-400">Không còn sản phẩm nào chờ duyệt</p>'
                    );
                }
            }
        } catch (error) {
            console.error('Error:', error);
            showToast('error', 'Lỗi', error.message || 'Có lỗi xảy ra khi xử lý');
        } finally {
            btn.innerHTML = originalHtml;
            btn.classList.remove('disabled');
        }
    };

    if (action === 'approve') {
        showConfirmDialog(
            'Xác nhận duyệt sản phẩm',
            '<p class="text-xs text-gray-600 dark:text-gray-300">Bạn có chắc muốn duyệt sản phẩm này? Thao tác này sẽ hiển thị sản phẩm cho người dùng.</p>',
            () => doRequest(),
            { isHtml: true }
        );
    } else if (action === 'reject') {
        let productTitle = 'sản phẩm này';
        if (productRow) {
            const titleCell = productRow.querySelector('td:nth-child(2) .text-sm');
            if (titleCell) productTitle = titleCell.textContent.trim();
        }
        const safeProductTitle = escapeHtmlAdminProduct(productTitle);

        const messageHtml = `
            <p class="mb-2 text-xs text-gray-600 dark:text-gray-300">
                Bạn có chắc muốn từ chối <span class="font-semibold">"${safeProductTitle}"</span>? Thao tác này sẽ gửi thông báo đến người bán.
            </p>
            <label class="block mb-1 text-[11px] font-medium text-gray-500 dark:text-gray-400">Lý do từ chối</label>
            <textarea
                id="reject-reason-input"
                class="w-full px-2 py-1.5 text-xs border rounded-lg border-gray-200 focus:ring-1 focus:ring-red-500 focus:outline-none dark:bg-gray-900 dark:border-gray-700 dark:text-gray-100"
                rows="3"
                placeholder="Nhập lý do từ chối tại đây..."></textarea>
            <div class="flex flex-wrap items-center gap-1 mt-2 text-[11px]">
                <span class="text-gray-400 mr-1">Gợi ý nhanh:</span>
                <button type="button" class="px-2 py-0.5 rounded-full border border-gray-200 text-gray-600 hover:bg-gray-100 dark:border-gray-700 dark:text-gray-200 dark:hover:bg-gray-800" data-reason-chip="Sai giá">Sai giá</button>
                <button type="button" class="px-2 py-0.5 rounded-full border border-gray-200 text-gray-600 hover:bg-gray-100 dark:border-gray-700 dark:text-gray-200 dark:hover:bg-gray-800" data-reason-chip="Hình ảnh mờ">Hình ảnh mờ</button>
                <button type="button" class="px-2 py-0.5 rounded-full border border-gray-200 text-gray-600 hover:bg-gray-100 dark:border-gray-700 dark:text-gray-200 dark:hover:bg-gray-800" data-reason-chip="Nội dung không phù hợp">Nội dung không phù hợp</button>
            </div>
        `;
        showConfirmDialog(
            'Từ chối sản phẩm',
            messageHtml,
            () => {
                const reasonEl = document.getElementById('reject-reason-input');
                const reason = reasonEl ? reasonEl.value.trim() : '';
                doRequest({ reason });
            },
            { confirmLabel: 'Xác nhận từ chối', confirmVariant: 'danger', isHtml: true }
        );
    } else {
        // toggle_featured và các action khác
        doRequest();
    }
});

// Xử lý confirm cho action delete
document.addEventListener('DOMContentLoaded', function () {
    // Hỗ trợ cả table và card layout
    document.querySelectorAll('a.delete').forEach(btn => {
        btn.addEventListener('click', function (e) {
            e.preventDefault();

            const url = this.href;

            showConfirmDialog(
                'Xác nhận xóa',
                'Bạn chắc chắn muốn xóa sản phẩm này?',
                async () => {
                    const originalHtml = this.innerHTML;
                    this.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
                    this.classList.add('disabled');

                    try {
                        const delUrl = new URL(url, window.location.origin);
                        const delPayload = new URLSearchParams();
                        delUrl.searchParams.forEach((value, key) => {
                            delPayload.set(key, value);
                        });
                        const csrfMeta = document.querySelector('meta[name="csrf-token"]');
                        if (csrfMeta && !delPayload.has('csrf_token')) {
                            delPayload.set('csrf_token', csrfMeta.getAttribute('content') || '');
                        }

                        const response = await fetch(`${delUrl.origin}${delUrl.pathname}`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                            },
                            body: delPayload.toString(),
                            credentials: 'same-origin'
                        });
                        if (!response.ok) {
                            throw new Error(`HTTP error! status: ${response.status}`);
                        }

                        const responseText = await response.text();
                        let data;
                        try {
                            data = JSON.parse(responseText);
                        } catch (parseError) {
                            console.error('Response text:', responseText);
                            throw new Error('Server returned invalid JSON format');
                        }

                        if (data.success) {
                            showToast('success', 'Thành công', data.message);
                            const productRow = this.closest('tr') || this.closest('.product-card');
                            productRow.style.transition = 'opacity 0.5s ease';
                            productRow.style.opacity = '0';
                            setTimeout(() => productRow.remove(), 500);
                        } else {
                            showToast('error', 'Lỗi', data.message);
                        }
                    } catch (error) {
                        console.error('Error:', error);
                        showToast('error', 'Lỗi', error.message || 'Có lỗi xảy ra');
                    } finally {
                        this.innerHTML = originalHtml;
                        this.classList.remove('disabled');
                    }
                }
            );
        });
    });
});

// Function to update featured status UI
function updateFeaturedStatus(productRow, isFeatured) {
    const toggleBtn = productRow.querySelector('a[href*="toggle_featured"]');
    const badge = productRow.querySelector('.featured-badge');

    // Di chuyển dòng sang bảng thích hợp
    const featuredTbody = document.querySelector('#featured-table tbody');
    const regularTbody = document.querySelector('#regular-table tbody');
    if (isFeatured && featuredTbody) {
        featuredTbody.appendChild(productRow);
    } else if (!isFeatured && regularTbody) {
        regularTbody.appendChild(productRow);
    }

    if (isFeatured) {
        // Product is now featured
        toggleBtn.innerHTML = '<i class="fas fa-star-half-alt"></i> Bỏ nổi bật';
        toggleBtn.className = 'btn btn-warning action-btn';
        productRow.classList.add('featured-row');

        // Add badge if not exists
        if (!badge) {
            const titleCell = productRow.querySelector('td:nth-child(2)');
            if (titleCell) {
                titleCell.innerHTML += ' <span class="featured-badge">✨ Nổi bật</span>';
            }
        }
    } else {
        // Product is no longer featured
        toggleBtn.innerHTML = '<i class="fas fa-star"></i> Đặt nổi bật';
        toggleBtn.className = 'btn btn-info action-btn';
        productRow.classList.remove('featured-row');

        // Remove badge if exists
        if (badge) {
            badge.remove();
        }
    }
}

// Confirm modal riêng cho khu vực admin (Tailwind), không phụ thuộc Bootstrap CSS
function showConfirmDialog(title, message, confirmCallback, options = {}) {
    const confirmLabel = options.confirmLabel || 'Xác nhận';
    const variant = options.confirmVariant || 'primary';
    const confirmClass =
        variant === 'danger'
            ? 'px-3 py-1.5 rounded-lg bg-red-600 text-white hover:bg-red-700'
            : 'px-3 py-1.5 rounded-lg bg-indigo-600 text-white hover:bg-indigo-700';

    const existing = document.getElementById('admin-confirm-overlay');
    if (existing) existing.remove();

    const overlay = document.createElement('dialog');
    overlay.id = 'admin-confirm-overlay';
    overlay.setAttribute('closedby', 'any');
    overlay.className = 'm-auto w-full max-w-lg px-6 py-5 bg-white rounded-2xl shadow-2xl border border-gray-200 dark:bg-gray-900 dark:border-gray-700 backdrop:bg-black/40 backdrop:backdrop-blur-sm';

    const safeTitle = escapeHtmlAdminProduct(title);
    const safeConfirmLabel = escapeHtmlAdminProduct(confirmLabel);
    overlay.innerHTML = `
        <div class="flex items-start justify-between mb-3">
          <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">
            ${safeTitle}
          </h3>
        </div>
        <div class="text-xs text-gray-600 dark:text-gray-300 mb-4 space-y-2" id="admin-confirm-message"></div>
        <div class="flex justify-end gap-2 text-xs pt-2 border-t border-gray-100 dark:border-gray-800">
          <button type="button"
            class="px-3 py-1.5 rounded-lg border border-gray-200 text-gray-600 hover:bg-gray-100 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800"
            data-role="cancel">
            Hủy
          </button>
          <button type="button"
            class="${confirmClass}"
            data-role="confirm">
            ${safeConfirmLabel}
          </button>
        </div>
    `;
    const msgContainer = overlay.querySelector('#admin-confirm-message');
    if (msgContainer) {
        if (options.isHtml) {
            msgContainer.innerHTML = String(message ?? '');
        } else {
            msgContainer.textContent = String(message ?? '');
        }
    }

    document.body.appendChild(overlay);
    if (typeof overlay.showModal === 'function') {
        overlay.showModal();
    }

    const cancelBtn = overlay.querySelector('[data-role="cancel"]');
    const confirmBtn = overlay.querySelector('[data-role="confirm"]');

    // Gắn sự kiện cho chips gợi ý lý do (nếu có)
    const reasonInput = overlay.querySelector('#reject-reason-input');
    if (reasonInput) {
        overlay.querySelectorAll('[data-reason-chip]').forEach(btn => {
            btn.addEventListener('click', () => {
                const val = btn.getAttribute('data-reason-chip') || '';
                if (!val) return;
                if (!reasonInput.value) {
                    reasonInput.value = val;
                } else if (!reasonInput.value.includes(val)) {
                    reasonInput.value = reasonInput.value.trim() + (reasonInput.value.trim().endsWith('.') ? ' ' : '; ') + val;
                }
                reasonInput.focus();
            });
        });
    }

    const close = () => {
        if (overlay.open && typeof overlay.close === 'function') {
            overlay.close();
        }
        overlay.remove();
    };

    cancelBtn.addEventListener('click', close);
    overlay.addEventListener('cancel', close);
    if (!('closedBy' in HTMLDialogElement.prototype)) {
        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) close();
        });
    }

    confirmBtn.addEventListener('click', () => {
        close();
        if (typeof confirmCallback === 'function') {
            confirmCallback();
        }
    });
}


