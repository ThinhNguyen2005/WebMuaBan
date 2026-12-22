(() => {
    const page = document.querySelector('.catalog-stock');
    if (!page) return;

    const stockRows = [...page.querySelectorAll('[data-product-row]')];
    const notice = document.getElementById('stock-unsaved');
    const feedback = document.getElementById('stock-feedback');
    const noResults = document.getElementById('stock-no-results');
    const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const showFeedback = (message, isError = false) => {
        if (!feedback) return;
        feedback.textContent = message;
        feedback.classList.toggle('is-error', isError);
        feedback.setAttribute('role', isError ? 'alert' : 'status');
    };

    const updateUnsaved = () => {
        const dirty = stockRows.some(row => {
            const input = row.querySelector('.stock-quantity');
            return input.value !== input.dataset.original;
        });
        notice.hidden = !dirty;
        window.onbeforeunload = dirty ? () => 'Bạn có thay đổi tồn kho chưa lưu.' : null;
        return dirty;
    };

    document.getElementById('stock-search-form')?.addEventListener('submit', event => event.preventDefault());
    document.getElementById('stock-search')?.addEventListener('input', event => {
        const query = event.target.value.trim().toLocaleLowerCase('vi');
        let visibleRows = 0;
        stockRows.forEach(row => {
            row.hidden = !row.dataset.title.includes(query);
            if (!row.hidden) visibleRows++;
        });
        if (noResults) noResults.hidden = stockRows.length === 0 || query === '' || visibleRows > 0;
    });

    page.querySelectorAll('.stock-quantity').forEach(input => input.addEventListener('input', updateUnsaved));
    page.querySelectorAll('.stock-save').forEach(button => button.addEventListener('click', async () => {
        const input = button.closest('tr').querySelector('.stock-quantity');
        const submittedValue = input.value;
        const data = new FormData();
        data.append('product_id', button.dataset.productId);
        data.append('stock_quantity', submittedValue);
        data.append('csrf_token', csrfToken());
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(page.dataset.stockUrl, { method: 'POST', body: data, credentials: 'same-origin' });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'Không thể lưu tồn kho.');
            input.dataset.original = submittedValue;
            const hasPendingChanges = updateUnsaved();
            showFeedback(hasPendingChanges ? 'Đã lưu số lượng đã gửi. Còn thay đổi khác chưa lưu.' : 'Đã lưu tồn kho.');
            if (hasPendingChanges && input.value !== submittedValue) input.focus();
            if (!hasPendingChanges) window.setTimeout(() => {
                if (updateUnsaved()) showFeedback('Đã lưu số lượng đã gửi. Còn thay đổi khác chưa lưu.');
                else window.location.reload();
            }, 450);
        } catch (error) {
            showFeedback(error.message || 'Không thể lưu tồn kho.', true);
            input.focus();
        } finally {
            button.disabled = false;
            button.removeAttribute('aria-busy');
        }
    }));

    document.getElementById('catalog-edit')?.addEventListener('submit', async event => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        data.set('csrf_token', csrfToken());
        const submit = event.currentTarget.querySelector('[type="submit"]');
        if (submit) {
            submit.disabled = true;
            submit.setAttribute('aria-busy', 'true');
        }

        try {
            const response = await fetch(page.dataset.updateUrl, { method: 'POST', body: data, credentials: 'same-origin' });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'Không thể lưu sản phẩm.');
            window.location.href = page.dataset.returnUrl;
        } catch (error) {
            showFeedback(error.message || 'Không thể lưu sản phẩm.', true);
            feedback?.focus();
        } finally {
            if (submit) {
                submit.disabled = false;
                submit.removeAttribute('aria-busy');
            }
        }
    });
})();
