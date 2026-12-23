document.querySelectorAll('img[data-image-fallback]').forEach((image) => {
    const fallback = image.nextElementSibling;
    const showFallback = () => {
        image.hidden = true;
        if (fallback) fallback.hidden = false;
    };
    const showImage = () => {
        image.hidden = false;
        if (fallback) fallback.hidden = true;
    };
    image.addEventListener('error', showFallback);
    image.addEventListener('load', showImage);
    if (image.complete && image.naturalWidth === 0) showFallback();
});
