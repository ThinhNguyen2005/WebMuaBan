(() => {
  const header = document.getElementById('greenHeader');
  if (!header || header.dataset.greenReady) return;
  header.dataset.greenReady = 'true';
  const panel = header.querySelector('[data-green-panel]');
  const backdrop = header.querySelector('[data-green-backdrop]');
  const triggers = [...header.querySelectorAll('[data-green-open]')];
  const categoryLinks = [...header.querySelectorAll('[data-mega-category]')];
  const productGroups = [...header.querySelectorAll('[data-mega-products]')];
  const search = header.querySelector('#greenHeaderSearch');
  const close = header.querySelector('[data-green-close]');
  const accountButton = header.querySelector('[data-green-account-toggle]');
  const accountMenu = header.querySelector('#greenAccountMenu');
  let opener = null;
  const closeAccount = () => { if (accountMenu) { accountMenu.hidden = true; accountButton?.setAttribute('aria-expanded', 'false'); } };
  let closeTimer = 0;
  const hidePanel = (restore = true) => {
    if (!panel || panel.hidden) return;
    window.clearTimeout(closeTimer);
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reducedMotion) {
      panel.hidden = true;
      panel.inert = false;
      backdrop.hidden = true;
      panel.classList.remove('is-closing');
      backdrop.classList.remove('is-closing');
      document.body.classList.remove('green-header-panel-open');
      triggers.forEach(button => button.setAttribute('aria-expanded', 'false'));
      if (restore) opener?.focus();
      return;
    }
    panel.classList.add('is-closing');
    panel.inert = true;
    backdrop.classList.add('is-closing');
    document.body.classList.remove('green-header-panel-open');
    triggers.forEach(button => button.setAttribute('aria-expanded', 'false'));
    closeTimer = window.setTimeout(() => { panel.hidden = true; panel.inert = false; backdrop.hidden = true; panel.classList.remove('is-closing'); backdrop.classList.remove('is-closing'); }, 240);
    if (restore) opener?.focus();
  };
  const showPanel = (kind, button) => {
    closeAccount();
    opener = button;
    window.clearTimeout(closeTimer);
    panel.classList.remove('is-closing'); backdrop.classList.remove('is-closing');
    panel.dataset.panel = kind;
    panel.scrollTop = 0;
    panel.hidden = false;
    panel.inert = false;
    backdrop.hidden = false;
    document.body.classList.add('green-header-panel-open');
    triggers.forEach(trigger => trigger.setAttribute('aria-expanded', String(trigger === button)));
    if (kind === 'search') search?.focus(); else close?.focus();
  };
  const showCategory = id => {
    categoryLinks.forEach(link => {
      if (link.dataset.megaCategory === id) link.setAttribute('aria-current', 'true');
      else link.removeAttribute('aria-current');
    });
    productGroups.forEach(group => { group.hidden = group.dataset.megaProducts !== id; });
  };
  categoryLinks.forEach(link => {
    link.addEventListener('pointerenter', () => showCategory(link.dataset.megaCategory));
    link.addEventListener('focus', () => showCategory(link.dataset.megaCategory));
  });
  triggers.forEach(button => button.addEventListener('click', () => {
    if (panel && !panel.hidden && !panel.classList.contains('is-closing') && panel.dataset.panel === button.dataset.greenOpen) hidePanel(false);
    else showPanel(button.dataset.greenOpen, button);
  }));
  close?.addEventListener('click', () => hidePanel());
  backdrop?.addEventListener('click', () => hidePanel());
  accountButton?.addEventListener('click', () => {
    const opening = accountMenu.hidden;
    accountMenu.hidden = !opening;
    accountButton.setAttribute('aria-expanded', String(opening));
    if (opening) {
      hidePanel(false);
      accountMenu.querySelector('a[href],button:not([disabled])')?.focus();
    }
  });
  document.addEventListener('click', event => {
    if (!header.contains(event.target)) closeAccount();
  });
  document.addEventListener('green:cart-opening', () => { hidePanel(false); closeAccount(); });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && panel && !panel.hidden) { event.preventDefault(); hidePanel(); }
    else if (event.key === 'Escape' && accountMenu && !accountMenu.hidden) { closeAccount(); accountButton?.focus(); }
    if (event.key === 'Tab' && panel && !panel.hidden) {
      const items = [...panel.querySelectorAll('a[href],button:not([disabled]),input:not([disabled])')].filter(item => item.getClientRects().length && getComputedStyle(item).visibility !== 'hidden');
      if (!items.length) return;
      const first = items[0], last = items.at(-1);
      if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
      else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    }
  });
  const suggestions = header.querySelector('[data-green-suggestions]');
  const suggestionLabel = suggestions?.querySelector('span');
  search?.addEventListener('focus', () => { suggestions.hidden = false; });
  let requestId = 0;
  search?.addEventListener('input', async () => {
    const term = search.value.trim();
    suggestions.hidden = false;
    if (suggestionLabel) suggestionLabel.hidden = Boolean(term);
    const results = header.querySelector('[data-green-results]');
    if (!term) { results.replaceChildren(); return; }
    const current = ++requestId;
    results.replaceChildren();
    if (term.length < 2) return;
    try {
      const response = await fetch(`${header.dataset.suggestionsUrl}&keyword=${encodeURIComponent(term)}`, { headers: { Accept: 'application/json' } });
      const data = await response.json();
      if (current !== requestId) return;
      results.replaceChildren();
      (data?.data?.suggestions || []).slice(0, 8).forEach(item => {
        const link = document.createElement('a');
        const title = typeof item === 'string' ? item : (item.title || item.name || item.keyword || '');
        const href = typeof item === 'object' && item.url ? item.url : (item.id ? `${header.dataset.productUrl}?id=${encodeURIComponent(item.id)}` : `${search.form.action}?search=${encodeURIComponent(title)}`);
        link.href = href; link.textContent = title;
        if (title) results.append(link);
      });
    } catch (_) { /* The form remains available as the search fallback. */ }
  });
})();
