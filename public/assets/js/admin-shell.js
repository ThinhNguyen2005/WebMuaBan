(() => {
  const sidebar = document.querySelector('[data-admin-sidebar]');
  const toggle = document.querySelector('[data-admin-menu-toggle]');
  const scrim = document.querySelector('[data-admin-scrim]');
  const workspace = sidebar?.parentElement?.querySelector('.admin-workspace');
  const closeMenu = (returnFocus = false) => { sidebar?.classList.remove('is-open'); scrim.hidden = true; toggle?.setAttribute('aria-expanded', 'false'); if (sidebar && window.innerWidth <= 800) sidebar.inert = true; if (workspace) workspace.inert = false; if (returnFocus) toggle?.focus(); };
  toggle?.addEventListener('click', () => { const open = !sidebar.classList.contains('is-open'); sidebar.classList.toggle('is-open', open); scrim.hidden = !open; sidebar.inert = !open; if (workspace) workspace.inert = open; toggle.setAttribute('aria-expanded', String(open)); if (open) sidebar.querySelector('a')?.focus(); });
  scrim?.addEventListener('click', closeMenu);
  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    if (accountMenu && !accountMenu.hidden) { accountMenu.hidden = true; accountToggle?.setAttribute('aria-expanded', 'false'); accountToggle?.focus(); return; }
    const disclosure = document.querySelector('.admin-nav-more[open]');
    if (disclosure) { disclosure.open = false; disclosure.querySelector('summary')?.focus(); return; }
    if (sidebar?.classList.contains('is-open')) closeMenu(true);
  });
  const accountToggle = document.querySelector('[data-account-toggle]');
  const accountMenu = document.querySelector('[data-account-menu]');
  const accountItems = () => [...(accountMenu?.querySelectorAll('[role="menuitem"]') || [])].filter(item => !item.disabled);
  const closeAccount = (returnFocus = false) => { if (!accountMenu) return; accountMenu.hidden = true; accountToggle?.setAttribute('aria-expanded', 'false'); if (returnFocus) accountToggle?.focus(); };
  const openAccount = () => { if (!accountMenu) return; accountMenu.hidden = false; accountToggle?.setAttribute('aria-expanded', 'true'); accountItems()[0]?.focus(); };
  accountToggle?.addEventListener('click', () => accountMenu.hidden ? openAccount() : closeAccount());
  accountToggle?.addEventListener('keydown', event => {
    if (event.key === 'ArrowDown') { event.preventDefault(); openAccount(); }
  });
  accountMenu?.addEventListener('keydown', event => {
    const items = accountItems();
    const index = items.indexOf(document.activeElement);
    if (event.key === 'Escape') { event.preventDefault(); closeAccount(true); return; }
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp' || event.key === 'Home' || event.key === 'End') {
      event.preventDefault();
      const next = event.key === 'Home' ? 0 : event.key === 'End' ? items.length - 1 : (index + (event.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length;
      items[next]?.focus();
    }
    if (event.key === 'Tab' && ((event.shiftKey && index === 0) || (!event.shiftKey && index === items.length - 1))) closeAccount();
  });
  document.addEventListener('click', event => { if (accountMenu && !event.target.closest('.admin-account')) closeAccount(); });
  if (window.innerWidth <= 800 && sidebar) sidebar.inert = true;
  window.addEventListener('resize', () => { if (window.innerWidth > 800) { sidebar.inert = false; closeMenu(); } else if (!sidebar.classList.contains('is-open')) sidebar.inert = true; });
})();
