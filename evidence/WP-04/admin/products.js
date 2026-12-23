(function () {
  'use strict';
  const W = window.W;
  if (!W) return;
  const PAGE_SIZE = 6;
  const activePage = { key: 'products' };

  function products() { return W.products || []; }
  function safe(v) { return W.esc(String(v == null ? '' : v)); }
  function badge(p) {
    if (!p.active) return '<span class="badge bad">Đang ẩn</span>';
    if (Number(p.stock) <= 0) return '<span class="badge warn">Hết hàng</span>';
    return '<span class="badge good">Đang bán</span>';
  }
  function photo(p, cls) {
    const src = safe(p.image || '');
    return src ? `<img class="${cls}" src="${src}" alt="${safe(p.name)}" loading="lazy" onerror="this.hidden=true">` : '';
  }
  function tableRows(rows) {
    return rows.map(p => `<tr>
      <td><div class="products-item"><div class="products-thumb-wrap">${photo(p,'products-thumb')}<span class="products-thumb-fallback"  aria-hidden="true">Ảnh</span></div><div><strong>${safe(p.name)}</strong><small>${safe(p.category || 'Chưa phân loại')}</small></div></div></td>
      <td>${W.money(Number(p.price) || 0)}</td><td><strong>${Number(p.stock) || 0}</strong></td><td>${badge(p)}</td>
      <td><div class="actions"><button class="btn" type="button" data-edit="${p.id}" aria-label="Sửa ${safe(p.name)}">Sửa</button><button class="btn" type="button" data-stock="${p.id}" aria-label="Điều chỉnh tồn ${safe(p.name)}">Điều chỉnh tồn</button></div></td></tr>`).join('');
  }
  function view(root, params) {
    const inStock = activePage.key === 'stock';
    const data = products();
    const stateKey = inStock ? '__stockViewState' : '__productViewState';
    const state = root[stateKey] || (root[stateKey] = { q:'', sort:'name', page:1, filter:'all', low:!!params.low, notice:'' });
    if (params.low) state.low = true;
    if (params.add && !inStock) { state.notice = ''; openProduct(root, null); }
    const disabled = W.readonly ? 'disabled aria-disabled="true" title="Bản xem trước đang ở chế độ chỉ đọc"' : '';
    let shown = data.filter(p => {
      const text = `${p.name} ${p.category || ''}`.toLocaleLowerCase('vi');
      if (!text.includes(state.q.toLocaleLowerCase('vi'))) return false;
      if (state.filter === 'active' && !p.active) return false;
      if (state.filter === 'hidden' && p.active) return false;
      if (state.filter === 'soldout' && (!p.active || Number(p.stock) > 0)) return false;
      if (state.low && !(Number(p.stock) >= 0 && Number(p.stock) < 5)) return false;
      return true;
    });
    shown.sort((a,b) => {
      if (state.sort === 'stock') return Number(a.stock)-Number(b.stock) || String(a.name).localeCompare(String(b.name),'vi');
      if (state.sort === 'price') return Number(a.price)-Number(b.price) || String(a.name).localeCompare(String(b.name),'vi');
      return String(a.name).localeCompare(String(b.name),'vi');
    });
    const pages = Math.max(1, Math.ceil(shown.length / PAGE_SIZE)); state.page = Math.min(state.page, pages);
    const current = shown.slice((state.page-1)*PAGE_SIZE, state.page*PAGE_SIZE);
    root.innerHTML = `<section class="products-page" aria-labelledby="products-title">
      <header class="products-heading"><div><p class="products-kicker">Danh mục & tồn kho</p><h1 id="products-title">${inStock?'Kho hàng':'Sản phẩm'}</h1><p class="muted">${inStock?'Theo dõi số lượng và ghi rõ lý do khi điều chỉnh.':'Quản lý thông tin hiển thị và trạng thái bán của sản phẩm.'}</p></div><button class="btn primary" type="button" data-add ${disabled}>${inStock?'Điều chỉnh tồn':'＋ Thêm sản phẩm'}</button></header>
      ${W.readonly?'<p class="products-readonly" role="status">Chế độ chỉ xem · thao tác lưu đang bị khóa.</p>':''}<div class="products-metrics"><div class="products-metric"><span>Tổng sản phẩm</span><b>${data.length}</b></div><div class="products-metric"><span>Đang bán</span><b>${data.filter(p=>p.active&&Number(p.stock)>0).length}</b></div><div class="products-metric"><span>Đang ẩn</span><b>${data.filter(p=>!p.active).length}</b></div><div class="products-metric"><span>Hết hàng</span><b>${data.filter(p=>Number(p.stock)<=0).length}</b></div></div>
      <div class="panel products-panel"><div class="toolbar products-tools"><label class="products-search">Tìm sản phẩm<input type="search" data-search value="${safe(state.q)}" placeholder="Tên hoặc danh mục" aria-label="Tìm theo tên hoặc danh mục"></label><label class="products-control">Trạng thái<select data-filter><option value="all">Tất cả trạng thái</option><option value="active">Đang bán</option><option value="hidden">Đang ẩn</option><option value="soldout">Hết hàng</option></select></label><label class="products-control">Sắp xếp<select data-sort><option value="name">Tên A–Z</option><option value="price">Giá thấp trước</option><option value="stock">Tồn thấp trước</option></select></label>${state.low?'<button class="btn" type="button" data-clear-low>Bỏ lọc tồn thấp</button>':''}</div>
      <div class="table-wrap products-table-wrap"><table class="table products-table"><thead><tr><th scope="col">Sản phẩm</th><th scope="col">Giá</th><th scope="col">Tồn kho</th><th scope="col">Trạng thái</th><th scope="col"><span class="sr-only">Thao tác</span></th></tr></thead><tbody>${tableRows(current)}</tbody></table>
      ${!shown.length?`<div class="products-empty"><strong>${state.q||state.filter!=='all'||state.low?'Không tìm thấy sản phẩm phù hợp':'Chưa có sản phẩm'}</strong><p class="muted">${state.q||state.filter!=='all'||state.low?'Thử đổi từ khóa hoặc bộ lọc.':'Thêm sản phẩm đầu tiên để bắt đầu quản lý.'}</p><button class="btn" type="button" data-reset>Tải lại danh sách</button></div>`:''}</div>
      <footer class="products-foot"><span class="muted">${shown.length?`${(state.page-1)*PAGE_SIZE+1}–${Math.min(state.page*PAGE_SIZE,shown.length)} / ${shown.length} sản phẩm`:'0 sản phẩm'}</span><nav class="pagination" aria-label="Phân trang"><button class="btn" data-products-page="prev" ${state.page<=1?'disabled':''}>Trước</button><span aria-live="polite">${state.page} / ${pages}</span><button class="btn" data-products-page="next" ${state.page>=pages?'disabled':''}>Sau</button></nav></footer></div>
      ${state.notice?`<p class="products-live" role="status" aria-live="polite">${safe(state.notice)}</p>`:''}</section>`;
    root.querySelector('[data-search]').addEventListener('input', e=>{state.q=e.target.value;state.page=1;view(root,{});const el=root.querySelector('[data-search]');el.focus();el.setSelectionRange(el.value.length,el.value.length)});
    root.querySelector('[data-filter]').value=state.filter;root.querySelector('[data-sort]').value=state.sort;
    root.querySelector('[data-filter]').onchange=e=>{state.filter=e.target.value;state.page=1;view(root,{})};
    root.querySelector('[data-sort]').onchange=e=>{state.sort=e.target.value;view(root,{})};
    root.querySelector('[data-add]').onclick=()=>inStock?openStock(root,null):openProduct(root,null);
    root.querySelectorAll('[data-edit]').forEach(b=>{b.disabled=!!W.readonly;b.setAttribute('aria-disabled',String(!!W.readonly));b.onclick=()=>openProduct(root,Number(b.dataset.edit))});
    root.querySelectorAll('[data-stock]').forEach(b=>{b.disabled=!!W.readonly;b.setAttribute('aria-disabled',String(!!W.readonly));b.onclick=()=>openStock(root,Number(b.dataset.stock))});
    root.querySelector('[data-products-page="prev"]').onclick=()=>{state.page--;view(root,{})};root.querySelector('[data-products-page="next"]').onclick=()=>{state.page++;view(root,{})};
    root.querySelector('[data-clear-low]')?.addEventListener('click',()=>{state.low=false;view(root,{})});
    root.querySelector('[data-reset]')?.addEventListener('click',()=>{state.q='';state.filter='all';state.low=false;state.page=1;view(root,{})});
  }

  function openProduct(root,id) {
    if (W.readonly) { W.allow(); return; }
    const original = id == null ? null : products().find(p=>Number(p.id)===id);
    const draft = original ? {...original} : {name:'',price:'',stock:0,active:true,image:'',category:'',description:''};
    let replacement = null, dirty = false, activeUrl = '';
    const requestClose = () => {
      if (!dirty) return true;
      W.confirm('Bạn có thay đổi chưa lưu. Đóng và bỏ thay đổi?', () => W.close());
      return false;
    };
    const dialog = W.modal(original?'Chỉnh sửa sản phẩm':'Thêm sản phẩm', `<form class="products-form" novalidate>
      <div class="products-form-grid"><div class="products-fields">
      <label class="field">Tên sản phẩm<input name="name" maxlength="120" required value="${safe(draft.name)}"></label>
      <div class="grid2"><label class="field">Giá (₫)<input name="price" inputmode="numeric" type="number" min="1" step="1" required value="${safe(draft.price)}"></label><label class="field">Danh mục<input name="category" maxlength="80" value="${safe(draft.category)}"></label></div>
      <label class="field">Mô tả<textarea name="description" rows="4" maxlength="500">${safe(draft.description)}</textarea></label>
      <label class="products-check"><input type="checkbox" name="active" ${draft.active?'checked':''}> Hiển thị sản phẩm trên cửa hàng</label><p class="muted products-help">Ẩn sản phẩm không xóa dữ liệu hay thay đổi tồn kho. Hết hàng được xác định riêng khi tồn bằng 0.</p></div>
      <div class="products-image-box"><span class="products-label">Ảnh sản phẩm</span><div class="products-preview">${draft.image?`<img src="${safe(draft.image)}" alt="Ảnh hiện tại của ${safe(draft.name)}" data-preview-img>`:'<span class="muted" data-preview-empty>Chưa có ảnh</span>'}</div><input type="file" accept="image/jpeg,image/png,image/webp" data-image aria-label="Chọn ảnh JPG, PNG hoặc WebP"><button class="btn products-clear-image" type="button" data-clear-image hidden>Bỏ ảnh vừa chọn</button><small class="muted">JPG, PNG hoặc WebP · ảnh cũ được giữ đến khi lưu thành công.</small><div class="products-card-preview" aria-live="polite"><span class="products-label">Xem trước thẻ</span><img data-card-image ${draft.image?`src="${safe(draft.image)}"`:''} alt="Ảnh xem trước sản phẩm" ${draft.image?'':'hidden'}><span class="muted" data-card-empty ${draft.image?'hidden':''}>Ảnh chưa chọn</span><strong data-card-name>${safe(draft.name||'Tên sản phẩm')}</strong><b data-card-price>${W.money(Number(draft.price)||0)}</b><span class="badge ${draft.active?(Number(draft.stock)>0?'good':'warn'):'bad'}" data-card-state>${draft.active?(Number(draft.stock)>0?'Đang bán':'Hết hàng'):'Đang ẩn'}</span></div></div></div><div class="products-form-error" role="alert" aria-live="polite"></div><div class="actions"><button class="btn" type="button" data-cancel>Hủy</button><button class="btn primary" type="submit">Lưu thay đổi</button></div></form>`, requestClose);
    const form=dialog.querySelector('form'), err=form.querySelector('[role=alert]');
    const updatePreview=()=>{const name=form.elements.name.value.trim();form.querySelector('[data-card-name]').textContent=name||'Tên sản phẩm';form.querySelector('[data-card-price]').textContent=W.money(Number(form.elements.price.value)||0);const status=form.querySelector('[data-card-state]');status.className=`badge ${form.elements.active.checked?(Number(draft.stock)>0?'good':'warn'):'bad'}`;status.textContent=form.elements.active.checked?(Number(draft.stock)>0?'Đang bán':'Hết hàng'):'Đang ẩn'};
    form.addEventListener('input',e=>{if(e.target.type!=='file')dirty=true;updatePreview()});form.addEventListener('change',()=>{dirty=true;updatePreview()});
    form.querySelector('[data-cancel]').onclick=()=>{if(requestClose())W.close()};
    const restoreImage=()=>{if(activeUrl)URL.revokeObjectURL(activeUrl);activeUrl='';replacement=null;form.querySelector('[data-image]').value='';form.querySelector('[data-clear-image]').hidden=true;form.querySelector('.products-preview').innerHTML=draft.image?`<img src="${safe(draft.image)}" alt="Ảnh hiện tại của ${safe(draft.name)}" data-preview-img>`:'<span class="muted" data-preview-empty>Chưa có ảnh</span>';const cardImg=form.querySelector('[data-card-image]');if(draft.image){cardImg.src=draft.image;cardImg.hidden=false;form.querySelector('[data-card-empty]').hidden=true}else{cardImg.removeAttribute('src');cardImg.hidden=true;form.querySelector('[data-card-empty]').hidden=false}};
    form.querySelector('[data-clear-image]').onclick=restoreImage;
    form.querySelector('[data-image]').onchange=e=>{const file=e.target.files&&e.target.files[0];if(!file)return;if(!['image/jpeg','image/png','image/webp'].includes(file.type)){err.textContent='Chọn ảnh JPG, PNG hoặc WebP.';e.target.value='';return}if(file.size>5*1024*1024){err.textContent='Ảnh cần nhỏ hơn 5 MB.';e.target.value='';return}if(activeUrl)URL.revokeObjectURL(activeUrl);replacement=file;dirty=true;activeUrl=URL.createObjectURL(file);const img=form.querySelector('[data-preview-img]');if(img){img.src=activeUrl;img.alt='Ảnh mới được chọn'}else{form.querySelector('.products-preview').innerHTML=`<img src="${activeUrl}" alt="Ảnh mới được chọn" data-preview-img>`}const cardImg=form.querySelector('[data-card-image]');cardImg.src=activeUrl;cardImg.hidden=false;form.querySelector('[data-card-empty]').hidden=true;form.querySelector('[data-clear-image]').hidden=false;const shown=form.querySelector('[data-preview-img]');shown.onerror=()=>{if(shown.src===activeUrl){restoreImage();err.textContent='Ảnh không đọc được. Ảnh cũ vẫn được giữ.'}}};
    form.onsubmit=e=>{e.preventDefault();err.textContent='';const fd=new FormData(form),name=String(fd.get('name')||'').trim(),price=Number(fd.get('price'));if(!name){err.textContent='Nhập tên sản phẩm.';form.elements.name.focus();return}if(!Number.isFinite(price)||price<1){err.textContent='Giá phải lớn hơn 0.';form.elements.price.focus();return}if(!W.allow()) {err.textContent='Chưa lưu được. Dữ liệu và ảnh cũ vẫn được giữ; thử lại.';return}
      const next={...draft,name,price,category:String(fd.get('category')||'').trim(),description:String(fd.get('description')||'').trim(),active:form.elements.active.checked};if(replacement)next.image=URL.createObjectURL(replacement);if(original)Object.assign(original,next);else{next.id=Math.max(0,...products().map(p=>Number(p.id)||0))+1;products().push(next)}W.log(original?'Sửa sản phẩm':'Thêm sản phẩm',`${original?'Cập nhật':'Thêm'} sản phẩm: ${next.name}`);dirty=false;W.close();W.toast(original?'Đã lưu sản phẩm.':'Đã thêm sản phẩm.');view(root,{})};
  }

  function openStock(root,id) {
    if (W.readonly) { W.allow(); return; }
    const product=products().find(p=>Number(p.id)===id) || products().filter(p=>Number(p.stock)<=5).sort((a,b)=>a.name.localeCompare(b.name,'vi'))[0] || products()[0];
    if(!product){W.toast('Chưa có sản phẩm để điều chỉnh tồn.');return}
    const before=Number(product.stock)||0;
    let dirty=false;
    const requestClose=()=>{if(!dirty)return true;W.confirm('Bạn có thay đổi chưa lưu. Đóng và bỏ thay đổi?',()=>W.close());return false};
    const dialog=W.modal('Điều chỉnh tồn kho',`<form class="products-form products-stock-form" novalidate><div class="products-stock-target">${photo(product,'products-thumb')}<div><strong>${safe(product.name)}</strong><span class="muted">Tồn hiện tại: ${before}</span></div></div><label class="field">Số lượng thay đổi<input name="delta" type="number" step="1" inputmode="numeric" required placeholder="Ví dụ: 5 hoặc -2"></label><label class="field">Lý do điều chỉnh<select name="reason" required><option value="">Chọn lý do</option><option>Nhập hàng</option><option>Kiểm kê</option><option>Hàng hỏng</option><option>Điều chỉnh khác</option></select></label><label class="field">Ghi chú<textarea name="note" rows="3" maxlength="240" placeholder="Mô tả ngắn để tra lịch sử"></textarea></label><p class="muted products-help">Điều chỉnh tồn không tự bật lại sản phẩm đang ẩn.</p><div class="products-form-error" role="alert" aria-live="polite"></div><div class="actions"><button class="btn" type="button" data-cancel>Hủy</button><button class="btn primary" type="submit">Xác nhận điều chỉnh</button></div></form>`,requestClose);
    const form=dialog.querySelector('form'),err=form.querySelector('[role=alert]');
    form.addEventListener('input',()=>dirty=true);form.addEventListener('change',()=>dirty=true);
    form.querySelector('[data-cancel]').onclick=()=>{if(requestClose())W.close()};
    form.onsubmit=e=>{e.preventDefault();const delta=Number(form.elements.delta.value),reason=form.elements.reason.value;if(!Number.isInteger(delta)||delta===0){err.textContent='Nhập số nguyên khác 0.';form.elements.delta.focus();return}if(before+delta<0){err.textContent='Tồn sau điều chỉnh không thể âm.';form.elements.delta.focus();return}if(!reason){err.textContent='Chọn lý do điều chỉnh.';form.elements.reason.focus();return}const note=form.elements.note.value.trim();W.confirm(`Xác nhận đổi tồn ${before} → ${before+delta} cho ${product.name}? Lý do: ${reason}.`,()=>{if(!W.allow()){err.textContent='Chưa lưu được. Tồn kho hiện tại vẫn giữ nguyên; thử lại.';return}product.stock=before+delta;W.log('Điều chỉnh tồn kho',`Điều chỉnh ${product.name}: ${before} → ${product.stock}; lý do: ${reason}${note?`; ghi chú: ${note}`:''}`);dirty=false;W.close();W.toast(`Đã cập nhật tồn: ${before} → ${product.stock}.`);view(root,{})})};
  }
  W.pages=W.pages||{};W.pages.products=(root,params={})=>{activePage.key='products';view(root,params)};W.pages.stock=(root,params={})=>{activePage.key='stock';view(root,params)};
})();








