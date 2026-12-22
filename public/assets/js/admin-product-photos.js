(() => {
    const allowedTypes = new Set(['image/jpeg', 'image/png', 'image/gif', 'image/webp']);
    const maxBytes = 5 * 1024 * 1024;

    document.querySelectorAll('[data-photo-preview]').forEach(input => {
        const preview = document.getElementById(input.dataset.photoPreview);
        const error = document.getElementById(input.getAttribute('aria-describedby')?.split(/\s+/).find(id => id.endsWith('-error')));
        if (!preview) return;

        const originalPreview = preview.innerHTML;
        let objectUrl = '';
        const restore = () => {
            if (objectUrl) URL.revokeObjectURL(objectUrl);
            objectUrl = '';
            preview.innerHTML = originalPreview;
        };

        input.addEventListener('change', () => {
            const file = input.files?.[0];
            if (error) error.textContent = '';
            if (!file) {
                restore();
                return;
            }
            if (!allowedTypes.has(file.type) || file.size > maxBytes) {
                if (error) error.textContent = file.size > maxBytes
                    ? 'Ảnh vượt quá 5 MB. Hãy chọn ảnh nhỏ hơn.'
                    : 'Chỉ nhận ảnh JPG, PNG, GIF hoặc WEBP.';
                input.value = '';
                restore();
                return;
            }

            if (objectUrl) URL.revokeObjectURL(objectUrl);
            objectUrl = URL.createObjectURL(file);
            const image = document.createElement('img');
            image.src = objectUrl;
            image.alt = `Ảnh xem trước: ${file.name}`;
            const filename = document.createElement('span');
            filename.textContent = file.name;
            const cancel = document.createElement('button');
            cancel.type = 'button';
            cancel.className = 'catalog-photo-cancel';
            cancel.textContent = 'Bỏ ảnh thay thế';
            cancel.addEventListener('click', () => {
                input.value = '';
                if (error) error.textContent = '';
                restore();
            });
            preview.replaceChildren(image, filename, cancel);
        });
    });

    const extraPreview = document.getElementById('images_desc_preview');
    if (extraPreview) {
        const labelRemoveButtons = () => extraPreview.querySelectorAll('button').forEach(button => {
            if (!button.hasAttribute('aria-label')) button.setAttribute('aria-label', 'Bỏ ảnh mô tả đã chọn');
        });
        const labelPreviewImages = () => extraPreview.querySelectorAll('img').forEach((image, index) => {
            if (!image.alt) image.alt = `Ảnh mô tả đã chọn ${index + 1}`;
        });
        const improveExtraPreview = () => { labelRemoveButtons(); labelPreviewImages(); };
        new MutationObserver(improveExtraPreview).observe(extraPreview, { childList: true, subtree: true });
        improveExtraPreview();
    }
})();
