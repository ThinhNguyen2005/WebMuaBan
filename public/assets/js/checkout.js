document.addEventListener("DOMContentLoaded", function () {
  const checkoutForm = document.getElementById("checkout-form");
  const submitBtn = document.querySelector(".btn-checkout-action");
  const paymentNote = document.querySelector("[data-payment-note]");

  function syncPaymentButtonLabel() {
    if (!submitBtn) return;
    submitBtn.innerHTML = '<i class="fas fa-check-circle me-2" aria-hidden="true"></i>Đặt hàng COD';
    if (paymentNote) paymentNote.textContent = 'Thanh toán khi nhận hàng';
  }
  const formatMoney = value => `${new Intl.NumberFormat('vi-VN').format(Number(value) || 0)} ₫`;
  function updateCouponTotals(cartTotal, finalTotal) {
    const discount = Math.max(0, Number(cartTotal) - Number(finalTotal));
    const cartEl = document.querySelector('[data-cart-total]');
    const discountEl = document.querySelector('[data-discount-total]');
    const finalEl = document.querySelector('[data-final-total]');
    if (cartEl) cartEl.textContent = formatMoney(cartTotal);
    if (discountEl) discountEl.textContent = `− ${formatMoney(discount)}`;
    if (finalEl) finalEl.textContent = formatMoney(finalTotal);
  }
  function showAppliedCoupon(code) {
    const area = document.querySelector('[data-coupon-area]');
    if (!area) return;
    const panel = document.createElement('div');
    panel.className = 'alert alert-success d-flex justify-content-between align-items-center p-2 mb-0';
    panel.dataset.couponPanel = '';
    panel.innerHTML = '<div><i class="fas fa-check-circle me-1" aria-hidden="true"></i><strong data-applied-coupon></strong><small class="d-block text-muted">Đã áp dụng</small></div><button class="btn btn-sm btn-outline-danger border-0" type="button" id="remove-coupon-btn" aria-label="Gỡ mã giảm giá"><i class="fas fa-times" aria-hidden="true"></i></button>';
    area.replaceChildren(panel);
    panel.querySelector('[data-applied-coupon]').textContent = code;
    panel.querySelector('[data-applied-coupon]').dataset.appliedCoupon = code;
    panel.querySelector('#remove-coupon-btn')?.addEventListener('click', removeCoupon);
  }
  function showNoCoupon() {
    const area = document.querySelector('[data-coupon-area]');
    if (!area) return;
    const node = document.createElement('button');
    node.type = 'button';
    node.className = 'w-100 text-start p-2 border rounded text-secondary small bg-white';
    node.dataset.couponEmpty = '';
    node.dataset.bsToggle = 'modal';
    node.dataset.bsTarget = '#voucherModal';
    node.textContent = 'Chưa có mã giảm giá nào được áp dụng';
    area.replaceChildren(node);
  }

  // Validation before submit
  if (checkoutForm) {
    checkoutForm.addEventListener("submit", async function (e) {
      const fullnameEl = document.getElementById('txt_billing_fullname');
      const addressEl = document.getElementById('specific_address');
      const fullname = fullnameEl ? fullnameEl.value : '';
      const address = addressEl ? addressEl.value : '';
      const phone = document.getElementById('txt_billing_mobile')?.value?.trim() || '';
      const key = checkoutForm.elements.checkout_key?.value || '';
      const phoneDigits = phone.replace(/[\s().-]/g, '').replace(/^\+/, '');
      const normalizedPhone = phoneDigits.startsWith('0084')
        ? `0${phoneDigits.slice(4)}`
        : phoneDigits.startsWith('84') ? `0${phoneDigits.slice(2)}` : phoneDigits;
      if (!fullname.trim() || fullname.trim().length > 160 || !/^0\d{9,10}$/.test(normalizedPhone)
        || phone.length > 25 || !address.trim() || !/^[a-f0-9]{64}$/i.test(key)) {
        e.preventDefault();
        const target = !fullname.trim() || fullname.trim().length > 160 ? fullnameEl
          : (!/^0\d{9,10}$/.test(normalizedPhone) || phone.length > 25) ? document.getElementById('txt_billing_mobile')
          : addressEl;
        showToast("Kiểm tra họ tên (tối đa 160 ký tự), số điện thoại Việt Nam và địa chỉ giao hàng.", "error");
        target?.focus();
        return;
      }

      e.preventDefault();
      if (checkoutForm.dataset.submitting === 'true') {
        return;
      }
      checkoutForm.dataset.submitting = 'true';
      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.setAttribute('aria-busy', 'true');
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2" aria-hidden="true"></i>Đang tạo đơn…';
      }
      try {
        const formData = new FormData(checkoutForm);
        formData.delete('redirect');
        const response = await fetch(checkoutForm.action, {
          method: 'POST',
          body: formData,
          headers: { 'Accept': 'application/json' },
          credentials: 'same-origin'
        });
        const result = await response.json();
        if (!response.ok || result.code !== '00' || !result.data) {
          throw new Error(result.message || 'Không thể tạo đơn hàng. Vui lòng kiểm tra thông tin và thử lại.');
        }
        window.location.assign(result.data);
      } catch (error) {
        delete checkoutForm.dataset.submitting;
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.removeAttribute('aria-busy');
          syncPaymentButtonLabel();
        }
        showToast(error instanceof TypeError
          ? 'Kết nối bị gián đoạn. Thông tin vẫn được giữ; hãy thử đặt hàng lại.'
          : (error.message || 'Không thể tạo đơn hàng. Thông tin vẫn được giữ; hãy thử lại.'), 'error');
      }
    });
  }
  window.addEventListener('pageshow', () => {
    if (checkoutForm) delete checkoutForm.dataset.submitting;
    if (submitBtn) { submitBtn.disabled = false; submitBtn.removeAttribute('aria-busy'); syncPaymentButtonLabel(); }
  });

  // Show toast notification
  function showToast(message, type = "success") {
    // Check if container exists, if not create it
    let toastContainer = document.querySelector(".toast-container");
    if (!toastContainer) {
      toastContainer = document.createElement('div');
      toastContainer.className = 'toast-container';
      toastContainer.setAttribute('role', 'status');
      toastContainer.setAttribute('aria-live', 'polite');
      toastContainer.setAttribute('aria-atomic', 'false');
      document.body.appendChild(toastContainer);
    }

    const toastId = "toast-" + Date.now();
    const toast = document.createElement("div");
    toast.className = `toast ${type === "error" ? "toast-error" : ""}`;
    toast.id = toastId;
    toast.style.display = "flex";

    const escapedMsg = String(message ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
    toast.innerHTML = `
        <div class="toast-icon">
            <i class="fas ${type === "error" ? "fa-exclamation-circle" : "fa-check-circle"}" aria-hidden="true"></i>
        </div>
        <div class="toast-content">
            <div class="toast-header" style="background: none; border: none; padding: 0; display: flex; justify-content: space-between; align-items: center;">
                <div class="toast-title" style="font-weight: 700;">${type === "error" ? "Lỗi" : "Thành công"}</div>
                <button class="toast-close" type="button" aria-label="Đóng thông báo" style="background: none; border: none; cursor: pointer; color: #aaa;">
                    <i class="fas fa-times" aria-hidden="true"></i>
                </button>
            </div>
            <div class="toast-message">${escapedMsg}</div>
        </div>
    `;

    toastContainer.appendChild(toast);

    // Close button event
    toast.querySelector('.toast-close').addEventListener('click', () => toast.remove());

    // Auto remove after 3 seconds
    setTimeout(() => {
      const t = document.getElementById(toastId);
      if (t) {
        t.style.animation = "slideOut 0.3s ease";
        setTimeout(() => {
          t.remove();
        }, 300);
      }
    }, 3000);
  }

  // Reusable function to apply coupon
  async function applyCouponCode(code, btnElement) {
    if (!code) {
      showToast("Vui lòng chọn hoặc nhập mã giảm giá", "error");
      return;
    }

    if (btnElement) {
      btnElement.disabled = true;
      btnElement.dataset.originalText = btnElement.innerHTML;
      btnElement.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
    }

    try {
      const baseUrl = window.baseUrl || (window.APP_CONFIG ? window.APP_CONFIG.baseUrl : '/');
      const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
      const response = await fetch(`${baseUrl}api/cart`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
          ...(csrfToken ? { 'X-CSRF-Token': csrfToken } : {})
        },
        body: `action=apply_coupon&code=${encodeURIComponent(code)}&shipping_phone=${encodeURIComponent(document.getElementById('txt_billing_mobile')?.value || '')}`
      });
      const data = await response.json();

      if (data.success) {
        updateCouponTotals(data.cart_total, data.final_total);
        showAppliedCoupon(data.coupon?.code || code);
        showToast(data.message, "success");
        document.querySelector('#voucherModal .btn-close')?.click();
      } else {
        showToast(data.message, "error");
        if (btnElement) {
          btnElement.disabled = false;
          btnElement.innerHTML = btnElement.dataset.originalText;
        }
      }
    } catch (error) {
      showToast("Lỗi kết nối máy chủ", "error");
      if (btnElement) {
        btnElement.disabled = false;
        btnElement.innerHTML = btnElement.dataset.originalText;
      }
    }
  }

  // Handle manual apply in modal
  const manualApplyBtn = document.getElementById('manual-apply-btn');
  const manualInput = document.getElementById('manual-coupon-code');
  if (manualApplyBtn && manualInput) {
    manualApplyBtn.addEventListener('click', function () {
      applyCouponCode(manualInput.value.trim(), manualApplyBtn);
    });

    // Allow enter key
    manualInput.addEventListener('keypress', function (e) {
      if (e.key === 'Enter') {
        applyCouponCode(manualInput.value.trim(), manualApplyBtn);
      }
    });
  }

  // Handle confirm selection in modal
  const confirmVoucherBtn = document.getElementById('confirm-voucher-btn');
  if (confirmVoucherBtn) {
    confirmVoucherBtn.addEventListener('click', function () {
      const selectedRadio = document.querySelector('input[name="selected_voucher"]:checked');
      if (selectedRadio) {
        applyCouponCode(selectedRadio.value, confirmVoucherBtn);
      } else {
        showToast("Vui lòng chọn một mã giảm giá", "error");
      }
    });
  }

  const phoneInput = document.getElementById('txt_billing_mobile');
  if (phoneInput) {
    phoneInput.addEventListener('change', () => {
      const activeCode = document.querySelector('[data-applied-coupon]')?.dataset.appliedCoupon || '';
      if (activeCode) applyCouponCode(activeCode, null);
    });
  }
  // Handle remove coupon
  const removeCouponBtn = document.getElementById('remove-coupon-btn');
  if (removeCouponBtn) {
    removeCouponBtn.setAttribute('aria-label', 'Gỡ mã giảm giá');
    removeCouponBtn.addEventListener('click', removeCoupon);
  }
  async function removeCoupon() {
      const removeButton = document.getElementById('remove-coupon-btn');
      if (!removeButton) return;
      const originalText = removeButton.innerHTML;
      removeButton.disabled = true;
      removeButton.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span>';

      try {
        const baseUrl = window.baseUrl || (window.APP_CONFIG ? window.APP_CONFIG.baseUrl : '/');
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const response = await fetch(`${baseUrl}api/cart`, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            ...(csrfToken ? { 'X-CSRF-Token': csrfToken } : {})
          },
          body: 'action=remove_coupon'
        });

        const data = await response.json();

        if (data.success) {
          const cartTotal = Number((document.querySelector('[data-cart-total]')?.textContent || '').replace(/[^\d]/g, ''));
          updateCouponTotals(cartTotal, cartTotal);
          showNoCoupon();
          showToast(data.message, "success");
        } else {
          showToast(data.message || 'Lỗi khi gỡ mã', "error");
          removeButton.disabled = false;
          removeButton.innerHTML = originalText;
        }
      } catch (error) {
        showToast("Lỗi kết nối máy chủ", "error");
        removeButton.disabled = false;
        removeButton.innerHTML = originalText;
      }
  }

  // Global access
  window.showCheckoutToast = showToast;
});
