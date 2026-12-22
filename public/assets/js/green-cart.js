(() => {
  const panel = document.getElementById('greenMiniCart');
  if (!panel) return;

  const content = panel.querySelector('[data-cart-content]');
  const scrim = document.querySelector('.green-cart-scrim');
  let opener = null;
  let busy = false;
  let requestId = 0;

  const money = value => `${new Intl.NumberFormat('vi-VN').format(Number(value) || 0)} ₫`;
  const isFocusable = element => !element.disabled && element.getClientRects().length > 0;
  const focusableElements = () => [...panel.querySelectorAll('button:not(:disabled), a[href]')].filter(isFocusable);

  async function post(action, fields = {}) {
    const body = new URLSearchParams({ action, ...fields });
    const response = await fetch(panel.dataset.cartUrl, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-Token': panel.dataset.csrf
      },
      body
    });
    const data = await response.json();
    if (!response.ok || !data.success) {
      throw new Error(data.message || 'Không thể cập nhật giỏ hàng.');
    }
    return data;
  }

  function close() {
    panel.classList.remove('is-open');
    panel.setAttribute('aria-hidden', 'true');
    panel.inert = true;
    if (scrim) scrim.hidden = true;
    document.body.classList.remove('green-cart-locked');
    opener?.setAttribute('aria-expanded', 'false');
    opener?.focus();
  }

  async function load() {
    const id = ++requestId;
    const status = document.createElement('p');
    status.className = 'green-cart__status';
    status.textContent = 'Đang tải giỏ hàng…';
    content.replaceChildren(status);

    try {
      const data = await post('get');
      if (id === requestId) render(data.items || [], data.total || 0);
    } catch {
      if (id === requestId) {
        const error = document.createElement('p');
        error.className = 'green-cart__status';
        error.textContent = 'Không tải được giỏ hàng. Hãy thử lại.';
        content.replaceChildren(error);
      }
    }
  }

  function render(items, total) {
    const count = items.reduce((sum, item) => sum + Number(item.quantity), 0);
    panel.querySelector('[data-cart-count]').textContent = count;
    panel.querySelector('[data-cart-total]').textContent = money(total);

    document.querySelectorAll('.green-header__cart .cart-count').forEach(badge => {
      badge.textContent = String(count);
    });
    document.querySelectorAll('.green-header__cart').forEach(link => {
      link.setAttribute('aria-label', `Giỏ hàng (${count})`);
    });

    if (!items.length) {
      const message = document.createElement('p');
      message.className = 'green-cart__status';
      message.append('Giỏ hàng đang trống. ');
      const productsLink = document.createElement('a');
      productsLink.href = panel.dataset.productsUrl;
      productsLink.textContent = 'Khám phá sản phẩm';
      message.append(productsLink);
      content.replaceChildren(message);
      return;
    }

    const baseUrl = panel.dataset.productsUrl.replace(/products\/?$/, '');
    content.replaceChildren(...items.map(item => {
      const row = document.createElement('article');
      row.className = 'green-cart__item';
      row.dataset.productId = item.product_id;

      const image = document.createElement('img');
      image.src = item.image_path
        ? baseUrl + (String(item.image_path).startsWith('public/') ? '' : 'public/') + item.image_path
        : '';
      image.alt = '';
      image.classList.toggle('green-cart__image-fallback', !item.image_path);
      image.addEventListener('error', () => {
        image.removeAttribute('src');
        image.classList.add('green-cart__image-fallback');
      }, { once: true });

      const info = document.createElement('div');
      const name = document.createElement('a');
      name.href = `${baseUrl}product?id=${encodeURIComponent(item.product_id)}`;
      name.textContent = item.product_title;

      const controls = document.createElement('div');
      controls.className = 'green-cart__controls';

      const decrease = document.createElement('button');
      decrease.type = 'button';
      decrease.textContent = '−';
      decrease.setAttribute('aria-label', 'Giảm số lượng');
      decrease.disabled = Number(item.quantity) <= 1;

      const quantity = document.createElement('span');
      quantity.textContent = item.quantity;

      const increase = document.createElement('button');
      increase.type = 'button';
      increase.textContent = '+';
      increase.setAttribute('aria-label', 'Tăng số lượng');
      increase.disabled = Number(item.quantity) >= Number(item.stock_quantity);

      const remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'green-cart__remove';
      remove.textContent = 'Xóa';

      const change = async amount => {
        if (busy) return;
        const focusLabel = document.activeElement?.getAttribute('aria-label');
        busy = true;
        try {
          const result = amount === 0
            ? await post('remove', { product_id: item.product_id })
            : await post('update', { product_id: item.product_id, quantity: amount });
          await load();

          const next = focusableElements().find(element =>
            element.closest('[data-product-id]')?.dataset.productId === String(item.product_id) &&
            element.getAttribute('aria-label') === focusLabel
          );
          (next || focusableElements()[0] || panel.querySelector('[data-green-cart-close]')).focus();
          document.dispatchEvent(new CustomEvent('cart:changed', { detail: result }));
        } catch (error) {
          const message = document.createElement('p');
          message.setAttribute('role', 'alert');
          message.textContent = error.message;
          content.prepend(message);
        } finally {
          busy = false;
        }
      };

      decrease.onclick = () => change(Number(item.quantity) - 1);
      increase.onclick = () => change(Number(item.quantity) + 1);
      remove.onclick = () => change(0);
      controls.append(decrease, quantity, increase, remove);
      info.append(name, controls);

      const price = document.createElement('strong');
      price.className = 'green-cart__price';
      price.textContent = money(item.subtotal);
      row.append(image, info, price);
      return row;
    }));
  }

  async function open() {
    opener = document.activeElement;
    opener?.setAttribute('aria-expanded', 'true');
    document.dispatchEvent(new CustomEvent('green:cart-opening'));
    panel.classList.toggle('is-guest', panel.dataset.loggedIn !== '1');
    if (scrim) scrim.hidden = false;
    panel.inert = false;
    panel.setAttribute('aria-hidden', 'false');
    document.body.classList.add('green-cart-locked');
    requestAnimationFrame(() => panel.classList.add('is-open'));
    panel.querySelector('[data-green-cart-close]').focus();
    await load();
  }

  document.addEventListener('click', event => {
    if (event.target.closest('[data-green-cart-close]')) {
      close();
    } else if (event.target.closest('.green-header__cart') && !/\/cart\/?$/.test(location.pathname)) {
      event.preventDefault();
      open();
    }
  });
  document.addEventListener('cart:item-added', open);
  document.addEventListener('keydown', event => {
    if (panel.inert) return;
    if (event.key === 'Escape') {
      close();
      return;
    }
    if (event.key !== 'Tab') return;

    const focusable = focusableElements();
    if (!focusable.length) return;
    if (event.shiftKey && document.activeElement === focusable[0]) {
      event.preventDefault();
      focusable.at(-1).focus();
    } else if (!event.shiftKey && document.activeElement === focusable.at(-1)) {
      event.preventDefault();
      focusable[0].focus();
    }
  });
})();
