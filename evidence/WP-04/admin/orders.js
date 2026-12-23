/* WP-04 admin prototype. Demo-only local state; shell provides W helpers. */
(() => {
  const W = window.W;
  if (!W) return;

  const statusText = { pending: 'Chờ xác nhận', confirmed: 'Đã xác nhận', shipping: 'Đang giao', delivered: 'Đã giao', cancelled: 'Đã hủy' };
  const statusClass = { pending: 'warn', confirmed: 'good', shipping: 'good', delivered: 'good', cancelled: 'bad' };
  let orders = W.orders || [];
  let coupons = [
    { code: 'MOC10', kind: 'percent', value: 10, min: 200000, uses: 18, limit: 80, active: true, expiry: '2027-01-31' },
    { code: 'NHALANH50', kind: 'fixed', value: 50000, min: 350000, uses: 42, limit: 60, active: true, expiry: '2026-12-31' },
    { code: 'CHAOHE', kind: 'percent', value: 8, min: 0, uses: 60, limit: 60, active: false, expiry: '2026-08-31' }
  ];
  const readOnly = () => Boolean(W.readonly);
  const h = value => W.esc(String(value ?? ''));
  const cash = value => W.money(Number(value) || 0);
  const itemName = id => W.products?.find(product => Number(product.id) === Number(id))?.name || `Sản phẩm #${id}`;
  const row = order => `<span class="badge ${statusClass[order.status] || ''}">${h(statusText[order.status] || order.status)}</span>`;
  const payment = order => `<span class="badge ${order.paid ? 'good' : 'warn'}">COD · ${order.paid ? 'Đã thu' : 'Chưa thu'}</span>`;
  const ready = () => { if (W.orders) orders = W.orders; };
  const panel = (title, body) => `<section class="panel wpa-panel"><div class="toolbar"><div><h2>${title}</h2>${body}</div></div></section>`;
  function frame(root, active, content) {
    ready(); const title={orders:'Đơn hàng',revenue:'Doanh thu',coupons:'Mã giảm giá'}[active]||'Đơn hàng'; const intro={orders:'Theo dõi trạng thái giao hàng và thu tiền riêng.',revenue:'Đối soát số tiền COD đã thu trong khoảng ngày.',coupons:'Quản lý ưu đãi và giới hạn sử dụng theo số điện thoại.'}[active]||'';
    root.innerHTML = `<section class="wpa-admin"><div class="page-head"><div><h1>${title}</h1><p>${intro}</p></div></div>${content}<div class="wpa-live" aria-live="polite" aria-atomic="true"></div></section>`;
  }
  const actionsFor = order => {
    const disabled = readOnly() ? 'disabled aria-disabled="true" title="Phiên chỉ đọc"' : '';
    if (order.status === 'pending') return `<button class="btn primary" ${disabled} data-action="confirm" data-id="${h(order.id)}">Xác nhận đơn</button><button class="btn danger" ${disabled} data-action="cancel" data-id="${h(order.id)}">Hủy đơn</button>`;
    if (order.status === 'confirmed') return `<button class="btn primary" ${disabled} data-action="ship" data-id="${h(order.id)}">Bàn giao vận chuyển</button><button class="btn danger" ${disabled} data-action="cancel" data-id="${h(order.id)}">Hủy đơn</button>`;
    if (order.status === 'shipping') return `<button class="btn primary" ${disabled} data-action="deliver" data-id="${h(order.id)}">Đánh dấu đã giao</button>`;
    if (order.status === 'delivered' && !order.paid) return `<button class="btn primary" ${disabled} data-action="collect" data-id="${h(order.id)}">Xác nhận đã thu COD</button>`;
    return '<span class="muted">Không có thao tác</span>';
  };
  function bindOrderActions(root) {
    root.querySelectorAll('[data-action]').forEach(button => button.addEventListener('click', () => {
      const order = orders.find(item => item.id === button.dataset.id); if (!order) return;
      const action = button.dataset.action;
      if (action === 'cancel') { cancelOrder(root, order); return; }
      const next = { confirm: 'confirmed', ship: 'shipping', deliver: 'delivered' }[action];
      if (action === 'collect' && (order.status !== 'delivered' || order.paid)) return;
      const labels = { confirm: 'xác nhận đơn', ship: 'bàn giao đơn cho vận chuyển', deliver: 'đánh dấu đã giao', collect: 'xác nhận đã thu COD' };
      W.confirm(`Bạn muốn ${labels[action]} ${order.id}?`, () => {
        if (!W.allow()) return;
        if (action === 'collect') order.paid = true; else order.status = next;
        const actionLabel = {confirm:'Xác nhận đơn demo',ship:'Bàn giao đơn demo cho vận chuyển',deliver:'Đánh dấu đơn demo đã giao',collect:'Ghi nhận thu COD demo'}[action];
        W.log('Đơn hàng', `${actionLabel}: ${order.id}`); W.toast(action === 'collect' ? 'Đã ghi nhận thu COD trong bản demo.' : 'Đã cập nhật trạng thái đơn trong bản demo.'); renderOrders(root);
      });
    }));
    root.querySelectorAll('[data-detail]').forEach(button => button.addEventListener('click', () => showDetail(root, orders.find(item => item.id === button.dataset.detail))));
  }
  function cancelOrder(root, order) {
    if (!['pending','confirmed'].includes(order.status) || order.paid) { W.toast('Chỉ hủy được đơn chưa thanh toán ở trạng thái chờ xác nhận hoặc đã xác nhận.'); return; }
    const content = W.modal(`Hủy đơn ${order.id}`, `<p>Hủy đơn chưa thanh toán và mô phỏng hoàn tồn một lần.</p><label class="field">Lý do hủy <select name="reason" required><option value="">Chọn lý do</option><option>Khách yêu cầu hủy</option><option>Không liên hệ được khách</option><option>Hết hàng</option><option>Lý do khác</option></select></label><p class="wpa-small muted">Đây là thao tác mô phỏng. Không gọi API hay thay đổi tồn kho thật.</p><div class="wpa-modal-actions"><button class="btn" type="button" data-close>Đóng</button><button class="btn danger" type="button" data-save>Hủy đơn</button></div>`);
    content.querySelector('[data-close]').onclick = () => W.close(); content.querySelector('[data-save]').onclick = () => {
      const reason = content.querySelector('[name=reason]').value; if (!reason) { content.querySelector('[name=reason]').focus(); W.toast('Chọn lý do hủy để tiếp tục.'); return; }
      if (!W.allow()) return; if (order.status === 'cancelled') return;
      order.status = 'cancelled'; order.cancelReason = reason; if (!order.stockReleased) { order.items.forEach(item => { const product=W.products?.find(p=>Number(p.id)===Number(item.id)); if(product) product.stock=Number(product.stock||0)+Number(item.qty||0); }); order.stockReleased = true; order.stockReleaseCount = (order.stockReleaseCount || 0) + 1; }
      W.log('Đơn hàng', `Hủy đơn demo ${order.id}: ${reason}; hoàn tồn mô phỏng một lần`); W.close(); W.toast('Đã hủy đơn và ghi nhận hoàn tồn một lần trong demo.'); renderOrders(root);
    };
  }
  function showDetail(root, order) {
    if (!order) return;
    const items = order.items.map(item => `<li>${h(itemName(item.id))} · ${item.qty} × ${cash(item.price)}</li>`).join('');
    const content = W.modal(`Chi tiết đơn ${order.id}`, `<dl class="wpa-detail"><div><dt>Người nhận</dt><dd>${h(order.name)}</dd></div><div><dt>Số điện thoại</dt><dd>${h(order.phone)}</dd></div><div><dt>Địa chỉ</dt><dd>${h(order.address)}</dd></div><div><dt>Ngày đặt</dt><dd>${h(order.date)}</dd></div><div><dt>Đơn hàng</dt><dd>${row(order)}</dd></div><div><dt>Thanh toán</dt><dd>${payment(order)}</dd></div></dl><h3>Sản phẩm</h3><ul>${items}</ul><p><strong>Tổng cộng ${cash(order.total)}</strong></p>${order.cancelReason ? `<p class="wpa-note">Lý do hủy: ${h(order.cancelReason)} · Hoàn tồn ${order.stockReleased ? 'đã ghi nhận một lần' : 'chưa ghi nhận'}</p>` : ''}<div class="wpa-modal-actions"><button class="btn" type="button" data-close>Đóng</button></div>`);
    content.querySelector('[data-close]').onclick = () => W.close();
  }
  function renderOrders(root, params = {}) {
    ready(); const query = params.q || '', status = params.status || 'all', pay = params.pay || 'all', sort = params.sort || 'new'; let page = Number(params.page) || 1; const size = 5;
    const term = query.trim().toLocaleLowerCase('vi'); let filtered = orders.filter(order => (!term || order.id.toLowerCase().includes(term) || order.phone.includes(term)) && (status === 'all' || order.status === status) && (pay === 'all' || String(order.paid) === pay));
    filtered.sort((a,b) => sort === 'old' ? a.date.localeCompare(b.date) || a.id.localeCompare(b.id) : b.date.localeCompare(a.date) || b.id.localeCompare(a.id));
    const pages = Math.max(1, Math.ceil(filtered.length / size)); page = Math.min(page, pages); const shown = filtered.slice((page - 1) * size, page * size);
    const rows = shown.map(order => `<tr><td><button class="wpa-link" data-detail="${h(order.id)}">${h(order.id)}</button><small>${h(order.date)}</small></td><td>${h(order.name)}<small>${h(order.phone)}</small></td><td>${order.items.length} mặt hàng<small>${cash(order.total)}</small></td><td>${row(order)}</td><td>${payment(order)}</td><td><div class="wpa-row-actions">${actionsFor(order)}</div></td></tr>`).join('');
    const controls = `<div class="wpa-filters"><label class="field">Mã đơn hoặc số điện thoại<input type="search" name="q" value="${h(query)}" placeholder="Ví dụ MB1008 hoặc 0901…"></label><label class="field">Trạng thái đơn<select name="status"><option value="all">Tất cả</option>${Object.entries(statusText).map(([key,label]) => `<option value="${key}" ${status===key?'selected':''}>${label}</option>`).join('')}</select></label><label class="field">Thanh toán<select name="pay"><option value="all">Tất cả</option><option value="false" ${pay==='false'?'selected':''}>Chưa thu</option><option value="true" ${pay==='true'?'selected':''}>Đã thu</option></select></label><label class="field">Sắp xếp<select name="sort"><option value="new" ${sort==='new'?'selected':''}>Mới nhất</option><option value="old" ${sort==='old'?'selected':''}>Cũ nhất</option></select></label></div>`;
    frame(root, 'orders', `<div class="wpa-kpis"><article><span>Đơn chờ xác nhận</span><strong>${orders.filter(o=>o.status==='pending').length}</strong></article><article><span>Chờ thu COD</span><strong>${orders.filter(o=>o.status==='delivered'&&!o.paid).length}</strong></article><article><span>Đã thu trong mẫu</span><strong>${cash(orders.filter(o=>o.paid).reduce((sum,o)=>sum+o.total,0))}</strong></article></div>${panel('Danh sách đơn', '<p class="muted">Tra bằng mã đơn hoặc số điện thoại; trạng thái đơn và thu tiền được theo dõi riêng.</p>')}<section class="panel wpa-table-panel">${controls}<div class="table-wrap"><table><thead><tr><th>Mã đơn</th><th>Người nhận</th><th>Giá trị</th><th>Trạng thái đơn</th><th>Thanh toán</th><th>Thao tác</th></tr></thead><tbody>${rows || '<tr><td colspan="6"><div class="wpa-empty">Không tìm thấy đơn phù hợp.<br><button class="btn" type="button" data-clear-filters>Xóa bộ lọc</button></div></td></tr>'}</tbody></table></div><div class="pagination"><span class="muted">${filtered.length ? `Đơn ${(page-1)*size+1}–${Math.min(page*size,filtered.length)} trên ${filtered.length}` : '0 đơn'}</span><div><button class="btn" data-page="${page-1}" ${page<=1?'disabled':''}>Trước</button><span aria-live="polite">Trang ${page}/${pages}</span><button class="btn" data-page="${page+1}" ${page>=pages?'disabled':''}>Tiếp</button></div></div></section>`);
    const form = root.querySelector('.wpa-filters'); let debounce; form.querySelector('[name=q]').addEventListener('input', e => { clearTimeout(debounce); debounce = setTimeout(() => renderOrders(root, {...params,q:e.target.value,page:1}), 180); }); form.querySelectorAll('select').forEach(input => input.addEventListener('change', () => renderOrders(root, {...params,q:form.querySelector('[name=q]').value,status:form.querySelector('[name=status]').value,pay:form.querySelector('[name=pay]').value,sort:form.querySelector('[name=sort]').value,page:1})));
    root.querySelectorAll('.wpa-admin [data-page]').forEach(button => button.addEventListener('click', () => renderOrders(root, {...params,q:form.querySelector('[name=q]').value,status:form.querySelector('[name=status]').value,pay:form.querySelector('[name=pay]').value,sort:form.querySelector('[name=sort]').value,page:Number(button.dataset.page)})));
    root.querySelector('[data-clear-filters]')?.addEventListener('click', () => renderOrders(root));
    bindOrderActions(root);
    if (params.id) { const selected=orders.find(order=>order.id===params.id); if(selected) showDetail(root,selected); }
  }
  function renderRevenue(root, params = {}) {
    ready(); const range = Number(params.range) || 30; const now = new Date(); const start = new Date(now); start.setHours(0,0,0,0); start.setDate(start.getDate()-range+1); const dateKey=date=>`${date.getFullYear()}-${String(date.getMonth()+1).padStart(2,'0')}-${String(date.getDate()).padStart(2,'0')}`; const from=dateKey(start),to=dateKey(now);
    const inRange = orders.filter(o => o.date >= from && o.date <= to); const paid = inRange.filter(o => o.paid && o.status !== 'cancelled'); const revenue = paid.reduce((sum,o)=>sum+o.total,0);
    frame(root, 'revenue', `${panel('Đối soát doanh thu COD', '<p class="muted">Chỉ đơn đã xác nhận thu được tính vào doanh thu đã thu.</p>')}<section class="panel wpa-table-panel"><div class="wpa-range" role="group" aria-label="Khoảng thời gian">${[[7,'7 ngày'],[30,'30 ngày'],[90,'90 ngày']].map(([key,label])=>`<button class="btn ${range===key?'primary':''}" data-range="${key}" aria-pressed="${range===key}">${label}</button>`).join('')}</div><div class="wpa-kpis"><article><span>COD đã thu</span><strong>${cash(revenue)}</strong></article><article><span>Đơn đã thu</span><strong>${paid.length}</strong></article><article><span>Chờ đối soát COD</span><strong>${cash(inRange.filter(o=>o.status==='delivered'&&!o.paid).reduce((sum,o)=>sum+o.total,0))}</strong></article></div><div class="wpa-reconcile"><h3>Danh sách đối soát</h3><p class="muted">Đơn đã giao nhưng chưa thu tiền không được cộng vào doanh thu.</p><div class="table-wrap"><table><thead><tr><th>Đơn</th><th>Ngày</th><th>Trạng thái đơn</th><th>Thanh toán</th><th>Tổng</th></tr></thead><tbody>${inRange.length ? inRange.map(o=>`<tr><td>${h(o.id)}</td><td>${h(o.date)}</td><td>${row(o)}</td><td>${payment(o)}</td><td>${cash(o.total)}</td></tr>`).join('') : '<tr><td colspan="5"><div class="wpa-empty">Chưa có đơn trong khoảng này.</div></td></tr>'}</tbody></table></div></div></section>`);
    root.querySelectorAll('[data-range]').forEach(button=>button.onclick=()=>renderRevenue(root,{range:button.dataset.range}));
  }
  function renderCoupons(root) {
    const disabled = readOnly() ? 'disabled aria-disabled="true" title="Phiên chỉ đọc"' : '';
    const rows = coupons.map(coupon => `<tr><td><strong>${h(coupon.code)}</strong><small>${coupon.kind==='percent'?`${coupon.value}%`:`${cash(coupon.value)} giảm`}</small></td><td>${cash(coupon.min)}</td><td>${coupon.uses}/${coupon.limit}<small>theo số điện thoại</small></td><td>${h(coupon.expiry)}</td><td><span class="badge ${coupon.active?'good':'warn'}">${coupon.active?'Đang bật':'Đã tắt'}</span></td><td><div class="wpa-row-actions"><button class="btn" ${disabled} data-edit="${h(coupon.code)}">Sửa</button><button class="btn" ${disabled} data-toggle="${h(coupon.code)}">${coupon.active?'Tắt':'Bật'}</button></div></td></tr>`).join('');
    frame(root, 'coupons', `${panel('Mã đang áp dụng', '<p class="muted">Giới hạn theo số điện thoại.</p>')}<section class="panel wpa-table-panel"><div class="wpa-coupon-head"><label class="field">Tìm mã<input type="search" name="coupon-q" placeholder="Nhập mã giảm giá"></label><button class="btn primary" ${disabled} data-add>Thêm mã</button></div><div class="table-wrap"><table><thead><tr><th>Mã & mức giảm</th><th>Đơn tối thiểu</th><th>Đã dùng / giới hạn</th><th>Hạn dùng</th><th>Trạng thái</th><th>Thao tác</th></tr></thead><tbody>${rows || '<tr><td colspan="6"><div class="wpa-empty">Chưa có mã giảm giá. Thêm mã mới để bắt đầu.</div></td></tr>'}<tr data-coupon-empty hidden><td colspan="6"><div class="wpa-empty">Không có mã nào khớp. Xóa nội dung tìm kiếm để xem lại danh sách.</div></td></tr></tbody></table></div><p class="wpa-small muted">Thao tác chỉ lưu trong dữ liệu demo của tab hiện tại.</p></section>`);
    const q = root.querySelector('[name=coupon-q]'); q.oninput = () => { const term=q.value.trim().toLowerCase(); const rows=[...root.querySelectorAll('tbody tr:not([data-coupon-empty])')]; let visible=0; rows.forEach(tr=>{tr.hidden=!tr.textContent.toLowerCase().includes(term);if(!tr.hidden)visible++;}); root.querySelector('[data-coupon-empty]').hidden=visible>0; };
    root.querySelector('[data-add]').onclick=()=>editCoupon(root,null);
    root.querySelectorAll('[data-edit]').forEach(button=>button.onclick=()=>editCoupon(root,coupons.find(c=>c.code===button.dataset.edit)));
    root.querySelectorAll('[data-toggle]').forEach(button=>button.onclick=()=>{const c=coupons.find(item=>item.code===button.dataset.toggle);if(!c)return;W.confirm(`${c.active?'Tắt':'Bật'} mã ${c.code}?`,()=>{if(!W.allow())return;c.active=!c.active;W.log('Mã giảm giá',`${c.active?'Bật':'Tắt'} mã demo ${c.code}`);W.toast(`Đã ${c.active?'bật':'tắt'} mã trong demo.`);renderCoupons(root);});});
  }
  function editCoupon(root, existing) {
    const draft = existing ? {...existing} : {code:'',kind:'percent',value:10,min:0,uses:0,limit:100,active:true,expiry:'2027-01-31'}; let dirty=false;
    const html = `<form class="wpa-coupon-form" novalidate><label class="field">Mã giảm giá<input name="code" value="${h(draft.code)}" maxlength="24" required autocomplete="off"></label><div class="grid2"><label class="field">Kiểu giảm<select name="kind"><option value="percent" ${draft.kind==='percent'?'selected':''}>Phần trăm</option><option value="fixed" ${draft.kind==='fixed'?'selected':''}>Số tiền</option></select></label><label class="field">Giá trị<input name="value" type="number" min="1" value="${draft.value}" required></label></div><div class="grid2"><label class="field">Đơn tối thiểu<input name="min" type="number" min="0" value="${draft.min}"></label><label class="field">Giới hạn theo phone<input name="limit" type="number" min="1" value="${draft.limit}"></label></div><label class="field">Hạn dùng<input name="expiry" type="date" value="${h(draft.expiry)}" required></label><p class="wpa-error" role="alert"></p><div class="wpa-modal-actions"><button class="btn" type="button" data-close>Đóng</button><button class="btn primary" type="submit">Lưu mã</button></div></form>`;
    const content = W.modal(existing ? `Sửa mã ${existing.code}` : 'Thêm mã giảm giá', html, () => { if (!dirty) return true; W.confirm('Có thay đổi chưa lưu. Đóng mà không lưu?',()=>W.close()); return false; });
    const form=content.querySelector('form'), error=form.querySelector('.wpa-error'); form.addEventListener('input',()=>dirty=true); form.querySelector('[data-close]').onclick=()=>{if(dirty)W.confirm('Có thay đổi chưa lưu. Đóng mà không lưu?',()=>W.close());else W.close();};
    form.onsubmit=e=>{e.preventDefault();const values=Object.fromEntries(new FormData(form));const code=values.code.trim().toUpperCase(), value=Number(values.value), min=Number(values.min), limit=Number(values.limit);let message='';
      if(!/^[A-Z0-9][A-Z0-9_-]{2,23}$/.test(code))message='Mã gồm 3–24 ký tự: chữ, số, gạch ngang hoặc gạch dưới.';
      else if(coupons.some(c=>c.code===code&&c!==existing))message='Mã này đã tồn tại.';
      else if(!Number.isFinite(value)||value<=0||(values.kind==='percent'&&value>100))message=values.kind==='percent'?'Phần trăm phải từ 1 đến 100.':'Số tiền giảm phải lớn hơn 0.';
      else if(!Number.isFinite(min)||min<0||!Number.isFinite(limit)||limit<1||!values.expiry)message='Kiểm tra đơn tối thiểu, giới hạn sử dụng và hạn dùng.';
      if(message){error.textContent=message;form.querySelector('[name=code]').setAttribute('aria-invalid',String(!/^[A-Z0-9][A-Z0-9_-]{2,23}$/.test(code)));return;}
      if(!W.allow())return;const record={code,kind:values.kind,value,min,limit,uses:existing?.uses||0,active:existing?.active??true,expiry:values.expiry};if(existing)Object.assign(existing,record);else coupons.unshift(record);W.log('Mã giảm giá',`${existing?'Sửa':'Thêm'} mã demo ${code}`);dirty=false;W.close();W.toast('Đã lưu mã trong dữ liệu demo.');renderCoupons(root);
    };
  }
  W.pages = W.pages || {};
  W.pages.orders = (root, params={}) => renderOrders(root, params);
  W.pages.revenue = (root, params={}) => renderRevenue(root, params);
  W.pages.coupons = (root, params={}) => renderCoupons(root, params);
})();
