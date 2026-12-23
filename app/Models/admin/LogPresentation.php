<?php
function adminLogPermission(string $permission, array $session): bool
{
    if (($session['user_role'] ?? '') !== 'admin') return false;
    if ($permission === 'view') {
        $raw = getenv('ADMIN_LOG_VIEW_IDS');
        return $raw === false || trim($raw) === '' || in_array((int)($session['user_id'] ?? 0), array_map('intval', explode(',', $raw)), true);
    }
    if ($permission === 'export') {
        $raw = getenv('ADMIN_LOG_EXPORT_IDS');
        return $raw !== false && trim($raw) !== '' && in_array((int)($session['user_id'] ?? 0), array_map('intval', explode(',', $raw)), true);
    }
    return false;
}

function adminLogActionLabel(string $action): string
{
    static $labels = ['login'=>'Đăng nhập','logout'=>'Đăng xuất','user_logged_out'=>'Đăng xuất','login_failed'=>'Đăng nhập thất bại','register'=>'Đăng ký','create_product'=>'Đăng sản phẩm','create_order'=>'Tạo đơn hàng','payment_success'=>'Thanh toán thành công','payment_failed'=>'Thanh toán thất bại','update_profile'=>'Cập nhật hồ sơ','change_password'=>'Đổi mật khẩu','add_to_cart'=>'Thêm vào giỏ','remove_from_cart'=>'Xóa khỏi giỏ','view_product'=>'Xem sản phẩm','view_products'=>'Xem danh sách sản phẩm','search'=>'Tìm kiếm','review_product'=>'Đánh giá sản phẩm','order_cod_paid'=>'Xác nhận đã thu tiền COD','order_fulfillment_status'=>'Cập nhật trạng thái giao hàng','product_update'=>'Cập nhật sản phẩm','product_stock_update'=>'Cập nhật tồn kho','product_approve'=>'Duyệt sản phẩm','product_reject'=>'Từ chối sản phẩm','product_hide'=>'Ẩn sản phẩm','product_delete'=>'Xóa sản phẩm','admin_logs_export'=>'Xuất nhật ký quản trị','update status'=>'Cập nhật trạng thái','update_status'=>'Cập nhật trạng thái','product bulk hide'=>'Ẩn sản phẩm hàng loạt','product_bulk_hide'=>'Ẩn sản phẩm hàng loạt','product bulk unfeature'=>'Bỏ nổi bật hàng loạt','product_bulk_unfeature'=>'Bỏ nổi bật hàng loạt','product bulk feature'=>'Gắn nổi bật hàng loạt','product_bulk_feature'=>'Gắn nổi bật hàng loạt','coupon_create'=>'Tạo mã giảm giá','coupon create'=>'Tạo mã giảm giá','coupon_update'=>'Cập nhật mã giảm giá','coupon update'=>'Cập nhật mã giảm giá','coupon_toggle_status'=>'Đổi trạng thái mã giảm giá','coupon toggle status'=>'Đổi trạng thái mã giảm giá','coupon_delete'=>'Xóa mã giảm giá','coupon delete'=>'Xóa mã giảm giá','sell_product_create'=>'Tạo sản phẩm','sell product create'=>'Tạo sản phẩm','product_toggle_featured'=>'Đổi trạng thái nổi bật sản phẩm','product toggle featured'=>'Đổi trạng thái nổi bật sản phẩm','order_cancel'=>'Hủy đơn hàng','order cancel'=>'Hủy đơn hàng'];
    $normalized = strtolower(trim($action));
    return $labels[$normalized] ?? mb_convert_case(str_replace(['_', '-'], ' ', $action), MB_CASE_TITLE, 'UTF-8');
}
function adminLogDetailsText(?string $json): string
{
    $data = json_decode((string)$json, true); if (!is_array($data)) return '';
    $labels = ['order_id'=>'Mã đơn hàng','old_payment_status'=>'Trạng thái thanh toán cũ','new_payment_status'=>'Trạng thái thanh toán mới','old_status'=>'Trạng thái cũ','new_status'=>'Trạng thái mới','old_stock'=>'Tồn kho cũ','new_stock'=>'Tồn kho mới','old_quantity'=>'Số lượng cũ','new_quantity'=>'Số lượng mới','old_shipping_status'=>'Trạng thái giao hàng cũ','new_shipping_status'=>'Trạng thái giao hàng mới','shipping_status'=>'Trạng thái giao hàng','old_inventory_state'=>'Trạng thái tồn kho cũ','new_inventory_state'=>'Trạng thái tồn kho mới','inventory_state'=>'Trạng thái tồn kho','old_featured'=>'Nổi bật trước','new_featured'=>'Nổi bật sau','old_value'=>'Giá trị cũ','new_value'=>'Giá trị mới','field'=>'Trường','bulk'=>'Thao tác hàng loạt','product_title'=>'Sản phẩm','product_id'=>'Mã sản phẩm','changed_fields'=>'Trường đã sửa','reason'=>'Lý do','featured'=>'Nổi bật','approved_by'=>'Người duyệt','coupon_id'=>'Mã giảm giá','coupon_code'=>'Mã giảm giá','discount_type'=>'Loại giảm giá','discount_value'=>'Giá trị giảm','max_discount_amount'=>'Mức giảm tối đa','min_order_value'=>'Đơn hàng tối thiểu','usage_limit'=>'Giới hạn lượt dùng','price'=>'Giá','category_id'=>'Mã danh mục'];
    $out=[];
    foreach ($data as $key=>$value) {
        if (preg_match('/session|password|token|secret|authorization|cookie/i', (string)$key)) continue;
        if (preg_match('/email|phone|address/i', (string)$key)) { $out[] = ($labels[$key] ?? adminLogActionLabel((string)$key)) . ': [đã ẩn]'; continue; }
        if (is_array($value)) {
            if ($key === 'changed_fields') {
                $fieldLabels = ['price'=>'Giá','image'=>'Hình ảnh','stock'=>'Tồn kho','title'=>'Tên sản phẩm','description'=>'Mô tả','category_id'=>'Danh mục','status'=>'Trạng thái'];
                $value = implode(', ', array_map(static fn($field) => $fieldLabels[(string)$field] ?? (string)$field, $value));
            } else {
                $value = implode(', ', array_map('strval', $value));
            }
        }
        if ($value === null || $value === '') continue;
        if (is_bool($value)) $value = $value ? 'Có' : 'Không';
        if (preg_match('/status|payment_status|inventory_state/i', (string)$key) || (in_array($key, ['old_value','new_value'], true) && strtolower((string)($data['field'] ?? '')) === 'status')) $value = adminLogStatusLabel((string)$value);
        if ($key === 'field' && strtolower((string)$value) === 'status') $value = 'Trạng thái';
        if (in_array($key, ['old_featured','new_featured','featured','bulk'], true) && in_array((string)$value, ['0','1','true','false'], true)) $value = in_array((string)$value, ['1','true'], true) ? 'Có' : 'Không';
        $out[] = ($labels[$key] ?? adminLogActionLabel((string)$key)) . ': ' . mb_strimwidth((string)$value, 0, 180, '…');
    }
    return implode("\n", $out);
}
function adminLogStatusLabel(string $status): string
{
    static $labels = ['1'=>'Có','0'=>'Không','true'=>'Có','false'=>'Không','active'=>'Đang hoạt động','pending'=>'Đang chờ','confirmed'=>'Đã xác nhận','inactive'=>'Ngừng hoạt động','sold'=>'Đã bán','reject'=>'Bị từ chối','rejected'=>'Bị từ chối','approved'=>'Đã duyệt','paid'=>'Đã thanh toán','unpaid'=>'Chưa thanh toán','success'=>'Thành công','failed'=>'Thất bại','processing'=>'Đang xử lý','shipping'=>'Đang giao','shipped'=>'Đang giao','delivered'=>'Đã giao','cancelled'=>'Đã hủy','canceled'=>'Đã hủy','completed'=>'Hoàn tất','refunded'=>'Đã hoàn tiền','cod_paid'=>'Đã thu tiền COD','reserved'=>'Đã giữ hàng','committed'=>'Đã trừ kho'];
    return $labels[strtolower($status)] ?? $status;
}
function maskAdminLogIp(?string $ip): string
{
    if (!$ip || !filter_var($ip, FILTER_VALIDATE_IP)) return 'Không ghi nhận';
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) return preg_replace('/\.\d+$/', '.0', $ip) . ' (ẩn bớt)';
    $parts = explode(':', $ip); $parts[count($parts)-1] = '0'; return implode(':', $parts) . ' (ẩn bớt)';
}
