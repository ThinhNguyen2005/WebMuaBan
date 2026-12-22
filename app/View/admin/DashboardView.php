<?php
require_once __DIR__ . '/../../../config/config.php';
if (($_SESSION['user_role'] ?? '') !== 'admin') { header('Location: ' . BASE_URL . 'admin/login'); exit; }
$pageTitle = 'Tổng quan';
$currentAdminPage = 'dashboard';
include APP_PATH . '/View/admin/layouts/AdminHeader.php';
?>
<link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/admin-dashboard.css'), ENT_QUOTES, 'UTF-8') ?>">
<section class="dash-intro"><div><h1>Tổng quan cửa hàng</h1><p>Theo dõi doanh thu đã thanh toán theo ngày đặt hàng.</p></div><label class="dash-range">Khoảng thời gian<select id="dash-period"><option value="today">Hôm nay</option><option value="7days" selected>7 ngày qua</option><option value="month">Tháng này</option><option value="year">Năm nay</option></select></label></section>
<section class="dash-overview" aria-label="Tổng quan doanh thu"><div class="dash-revenue"><div class="dash-revenue-head"><div><span>Doanh thu đã thanh toán</span><h2 id="dash-revenue-value">—</h2></div></div><div class="dash-chart-wrap"><canvas id="dash-revenue-chart" aria-label="Biểu đồ doanh thu đã thanh toán" role="img" tabindex="0"></canvas><p id="dash-chart-zero" class="dash-chart-zero" hidden>Chưa có doanh thu trong khoảng này.</p><div id="dash-chart-tooltip" class="dash-chart-tooltip" role="status" hidden></div><output id="dash-chart-live" aria-live="polite"></output><p id="dash-chart-summary" class="dash-chart-summary">Biểu đồ doanh thu đang tải.</p></div><div class="dash-revenue-foot"><span id="dash-revenue-period">7 ngày qua</span><span id="dash-growth">Đang tải…</span></div></div>
<div class="dash-kpis"><article><span>Đơn hàng đã thanh toán</span><strong id="dash-orders">—</strong><small>Trong khoảng đã chọn</small></article><article><span>Giá trị đơn trung bình</span><strong id="dash-aov">—</strong><small>Chỉ tính đơn đã thanh toán</small></article><a href="<?= BASE_URL ?>public/admin/index.php?page=orders&amp;order_status=pending" class="dash-stock-link"><span>Đơn chờ xử lý</span><b id="dash-pending">Đang tải…</b></a><a href="<?= BASE_URL ?>public/admin/index.php?page=stock&amp;low=1" class="dash-stock-link"><span>Tồn kho dưới 5</span><b id="dash-low-stock">Đang tải…</b></a></div></section>
<section class="dash-lower"><article class="dash-panel"><header><div><h2>Sản phẩm bán chạy</h2><p>Đơn đã thanh toán trong khoảng đã chọn</p></div><a href="<?= BASE_URL ?>public/admin/index.php?page=products">Tất cả sản phẩm</a></header><div id="dash-products" class="dash-products"><p class="dash-loading">Đang tải sản phẩm…</p></div></article><article class="dash-panel"><header><div><h2>Đơn hàng gần đây</h2><p>Hoạt động mới nhất trong cửa hàng</p></div><a href="<?= BASE_URL ?>public/admin/index.php?page=orders">Xem tất cả</a></header><div id="dash-orders-list" class="dash-orders-list"><p class="dash-loading">Đang tải đơn hàng…</p></div></article></section>
<script>
(() => {
 const period=document.getElementById('dash-period'), currency=n=>new Intl.NumberFormat('vi-VN',{maximumFractionDigits:0}).format(Number(n)||0)+' ₫';
 const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 const imageUrl=p=>{p=String(p||'').trim();if(!p||/^(javascript|data|vbscript):/i.test(p))return '<?= BASE_URL ?>public/assets/images/placeholder.png';return /^https?:\/\//i.test(p)?p:'<?= BASE_URL ?>public/'+p.replace(/^\/+/, '');};
 let chartSeries={labels:[],values:[]};
 function drawChart(labels=chartSeries.labels,values=chartSeries.values){
  chartSeries={labels,values};
  const canvas=document.getElementById('dash-revenue-chart'),rect=canvas.getBoundingClientRect(),ratio=window.devicePixelRatio||1;
  const width=Math.max(rect.width,240),height=rect.height||210,left=Math.min(104,Math.max(92,width*.27)),right=22,top=12,bottom=38;
  canvas.width=width*ratio;canvas.height=height*ratio;
  const context=canvas.getContext('2d');context.scale(ratio,ratio);context.clearRect(0,0,width,height);
  if(!values.length){document.querySelector('.dash-revenue').classList.add('is-zero');document.getElementById('dash-chart-zero').hidden=false;document.getElementById('dash-chart-tooltip').hidden=true;document.getElementById('dash-chart-summary').textContent='Biểu đồ doanh thu chưa có dữ liệu cho khoảng này.';return;}
  const max=Math.max(...values,1),plotWidth=width-left-right,plotHeight=height-top-bottom;
  const step=values.length>1?plotWidth/(values.length-1):0;
  const points=values.map((value,index)=>[values.length===1?left+plotWidth/2:left+index*step,top+plotHeight-(value/max)*plotHeight]);
  context.font='600 13px Roboto, Arial, sans-serif';context.textAlign='right';context.textBaseline='middle';
  const allZero=Math.max(...values)===0,axisSteps=allZero?[0]:[0,1,2,3];document.querySelector('.dash-revenue').classList.toggle('is-zero',allZero);document.getElementById('dash-chart-zero').hidden=!allZero;
  axisSteps.forEach(index=>{
   const y=top+plotHeight-(plotHeight*index/3),value=max*index/3;
   context.strokeStyle='rgba(255,255,255,.11)';context.beginPath();context.moveTo(left,y);context.lineTo(width-right,y);context.stroke();
   const axisLabel=value>=1000000?new Intl.NumberFormat('vi-VN',{maximumFractionDigits:1}).format(value/1000000)+' triệu ₫':value>=1000?new Intl.NumberFormat('vi-VN',{maximumFractionDigits:0}).format(value/1000)+' nghìn ₫':Math.round(value)+' ₫';
   context.fillStyle='#e0e9e2';context.fillText(axisLabel,left-8,y);
  });
  context.beginPath();points.forEach(([x,y],index)=>index?context.lineTo(x,y):context.moveTo(x,y));context.strokeStyle='#a9d8ae';context.lineWidth=2;context.stroke();
  if(points.length>1){context.lineTo(points.at(-1)[0],top+plotHeight);context.lineTo(points[0][0],top+plotHeight);context.closePath();context.fillStyle='rgba(169,216,174,.14)';context.fill();}
  context.fillStyle='#c4d3c8';points.forEach(([x,y])=>{context.beginPath();context.arc(x,y,3,0,Math.PI*2);context.fill();});
  const tickEvery=Math.max(1,Math.ceil(labels.length/(width<430?3:width<600?4:7)));context.textAlign='center';context.textBaseline='top';
  const tickCandidates=[];labels.forEach((label,index)=>{if(index%tickEvery===0||index===labels.length-1)tickCandidates.push(index);});
  const tickMetrics=index=>{const label=width<430?labels[index].replace(/^Tháng\s+(\d+)/,'T$1'):labels[index],half=context.measureText(label).width/2,x=Math.max(left+half,Math.min(width-right-half,points[index][0]));return {index,label,half,x};};
  const ticks=[];tickCandidates.forEach(index=>{const tick=tickMetrics(index);while(ticks.length&&tick.x-tick.half<ticks[ticks.length-1].x+ticks[ticks.length-1].half+14){if(index===labels.length-1)ticks.pop();else return;}ticks.push(tick);});
  ticks.forEach(tick=>context.fillText(tick.label,tick.x,height-bottom+8));
  const live=document.getElementById('dash-chart-live'),tooltip=document.getElementById('dash-chart-tooltip');let activeIndex=values.length-1;
  const announce=index=>{activeIndex=Math.max(0,Math.min(values.length-1,index));const text=labels[activeIndex]+': '+currency(values[activeIndex]);live.textContent=text;tooltip.textContent=text;tooltip.hidden=false;const tooltipHalf=Math.min(tooltip.offsetWidth/2,width/2-8);tooltip.style.left=Math.max(tooltipHalf,Math.min(width-tooltipHalf,points[activeIndex][0]))+'px';tooltip.style.top=Math.max(tooltip.offsetHeight+4,Math.min(height-4,points[activeIndex][1]-8))+'px';};
  const nearest=event=>{const bounds=canvas.getBoundingClientRect(),x=event.clientX-bounds.left;announce(points.reduce((best,point,i)=>Math.abs(point[0]-x)<Math.abs(points[best][0]-x)?i:best,0));};
  canvas.onpointermove=nearest;canvas.onpointerdown=nearest;canvas.onpointerleave=()=>{if(document.activeElement!==canvas)tooltip.hidden=true;};
  canvas.onfocus=()=>announce(activeIndex);canvas.onblur=()=>{tooltip.hidden=true;live.textContent='';};canvas.onkeydown=event=>{if(event.key==='ArrowLeft'||event.key==='ArrowRight'){event.preventDefault();announce(activeIndex+(event.key==='ArrowRight'?1:-1));}};
  document.getElementById('dash-chart-summary').textContent=Math.max(...values)===0?labels.length+' kỳ, từ '+labels[0]+' đến '+labels.at(-1)+'. Chưa có doanh thu trong khoảng này.':labels.length+' kỳ, từ '+labels[0]+' đến '+labels.at(-1)+'. Doanh thu thấp nhất '+currency(Math.min(...values))+'; cao nhất '+currency(Math.max(...values))+'.';
 }
 const chartResize=new ResizeObserver(()=>drawChart());chartResize.observe(document.querySelector('.dash-chart-wrap'));
 let requestId=0;
 async function load(){const id=++requestId;try{const [res,metricsRes]=await Promise.all([fetch(`<?= BASE_URL ?>app/Controllers/admin/DashboardController.php?action=get_stats&period=${encodeURIComponent(period.value)}&year=${new Date().getFullYear()}&status=all`),fetch('<?= BASE_URL ?>app/Controllers/admin/DashboardController.php?action=metrics')]);const json=await res.json(), metricsJson=await metricsRes.json();if(id!==requestId)return;if(!json.success)throw new Error('Không tải được dữ liệu');const d=json.data;
  document.getElementById('dash-revenue-value').textContent=currency(d.revenue);document.getElementById('dash-orders').textContent=new Intl.NumberFormat('vi-VN').format(d.paid_orders_count||0);document.getElementById('dash-aov').textContent=currency(d.aov);document.getElementById('dash-growth').textContent=Number(d.previous_revenue)>0?`${Number(d.growth_rate)>0?'+':''}${Number(d.growth_rate||0).toFixed(1)}% so với kỳ trước`:'Chưa có dữ liệu kỳ trước';document.getElementById('dash-revenue-period').textContent=period.options[period.selectedIndex].text;
  const map=new Map((d.revenue_by_day||[]).map(x=>[String(x.date).slice(0,10),Number(x.revenue)||0])), labels=[],values=[],start=new Date(String(d.range.start).slice(0,10)+'T12:00:00'),end=new Date(String(d.range.end).slice(0,10)+'T12:00:00');
  if(period.value==='year'){for(let month=0;month<12;month++){labels.push(new Date(start.getFullYear(),month,1).toLocaleDateString('vi-VN',{month:'short'}));values.push([...map].filter(([date])=>Number(date.slice(5,7))===month+1).reduce((sum,[,v])=>sum+v,0));}}else{for(let date=new Date(start);date<=end;date.setDate(date.getDate()+1)){const key=`${date.getFullYear()}-${String(date.getMonth()+1).padStart(2,'0')}-${String(date.getDate()).padStart(2,'0')}`;labels.push(date.toLocaleDateString('vi-VN',{day:'numeric',month:'short'}));values.push(map.get(key)||0);}}
  drawChart(labels,values);
  if(metricsJson.success){document.getElementById('dash-pending').textContent=new Intl.NumberFormat('vi-VN').format(metricsJson.metrics.pending_orders||0)+' đơn cần xử lý';document.getElementById('dash-low-stock').textContent=Number(metricsJson.metrics.low_stock||0)===0?'0 sản phẩm':new Intl.NumberFormat('vi-VN').format(metricsJson.metrics.low_stock)+' sản phẩm';}
  const products=(d.top_products||[]).filter(p=>Number(p.total_sold)>0).slice(0,5);document.getElementById('dash-products').innerHTML=products.length?products.map(p=>`<div class="dash-product"><img src="${esc(imageUrl(p.image))}" alt="" loading="lazy"><span class="dash-product-name">${esc(p.name)}</span><span>${new Intl.NumberFormat('vi-VN').format(p.total_sold)} đã bán</span><b>${currency(p.total_revenue)}</b></div>`).join(''):'<p class="dash-empty">Chưa có sản phẩm bán ra trong khoảng này.</p>';
  const statuses={pending:'Chờ xử lý',confirmed:'Đã xác nhận',processing:'Đang xử lý',shipping:'Đang giao',shipped:'Đang giao',delivered:'Đã giao',completed:'Hoàn thành',cancelled:'Đã hủy',canceled:'Đã hủy',expired:'Hết hạn',failed:'Thất bại',success:'Đã thanh toán'};const orders=d.recent_orders||[];document.getElementById('dash-orders-list').innerHTML=orders.length?orders.slice(0,5).map(o=>`<a class="dash-order" href="<?= BASE_URL ?>public/admin/index.php?page=orders&amp;q=${encodeURIComponent(o.order_number||o.id)}"><span class="dash-order-id" title="${esc(o.order_number||o.id)}" aria-label="Mã đơn ${esc(o.order_number||o.id)}">#${esc(o.id)}</span><span class="dash-order-customer">${esc(o.username||'Khách mua')}</span><b>${currency(o.total_amount)}</b><small>${esc(statuses[o.status]||o.status||'')}</small></a>`).join(''):'<p class="dash-empty">Chưa có đơn hàng gần đây.</p>';
 }catch(e){if(id!==requestId)return;['dash-revenue-value','dash-orders','dash-aov','dash-pending','dash-low-stock'].forEach(key=>document.getElementById(key).textContent='—');drawChart([],[]);document.getElementById('dash-chart-live').textContent='';document.getElementById('dash-products').innerHTML='<p class="dash-empty">Không thể tải dữ liệu. <button type="button" onclick="location.reload()">Thử lại</button></p>';document.getElementById('dash-orders-list').innerHTML='';document.getElementById('dash-growth').textContent='Dữ liệu tạm thời chưa khả dụng';}}
 period.addEventListener('change',load);load();
})();
</script>
<?php include APP_PATH . '/View/admin/layouts/AdminFooter.php'; ?>
