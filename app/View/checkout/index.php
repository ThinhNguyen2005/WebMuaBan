<?php

require_once(__DIR__ . '/../../../config/config.php');
require_once(__DIR__ . '/../../Controllers/auth_helper.php');
include_once __DIR__ . '/../../Components/header/Header.php';
require_once __DIR__ . '/../../Models/admin/CouponModel.php';

if (!isset($_SESSION['checkout_key']) || !preg_match('/^[a-f0-9]{64}$/', (string) $_SESSION['checkout_key'])) {
    $_SESSION['checkout_key'] = bin2hex(random_bytes(32));
}

$sessionUser = !empty($_SESSION['user_id']) ? ['user_id' => (int) $_SESSION['user_id']] : null;
$user_id = (int) ($sessionUser['user_id'] ?? 0);

// Lấy thông tin giỏ hàng
// Lấy thông tin giỏ hàng
$cartController = new CartController($pdo);
$selected_products_str = $_POST['selected_products'] ?? '';
$selected_product_ids = [];

if (!empty($selected_products_str)) {
    // Chỉ reset mã giảm giá nếu danh sách sản phẩm thay đổi (Tránh reset khi reload trang)
    if (isset($_SESSION['checkout_selected_ids']) && $_SESSION['checkout_selected_ids'] !== $selected_products_str) {
        if (isset($_SESSION['applied_coupon'])) {
            unset($_SESSION['applied_coupon']);
        }
    }

    // Lưu danh sách ID đã chọn vào Session để Controller có thể truy cập khi validate AJAX
    $_SESSION['checkout_selected_ids'] = $selected_products_str;
    
    $selected_product_ids = array_map('intval', explode(',', $selected_products_str));
    $cartItems = $sessionUser ? $cartController->getSelectedCartItems($selected_product_ids) : $cartController->getSelectedGuestCartItems($selected_product_ids);
} else {
    // Nếu không có POST (VD: reload trang), kiểm tra xem trong session có lưu không
    if (isset($_SESSION['checkout_selected_ids']) && !empty($_SESSION['checkout_selected_ids'])) {
        $selected_products_str = $_SESSION['checkout_selected_ids'];
        $selected_product_ids = array_map('intval', explode(',', $selected_products_str));
        $cartItems = $sessionUser ? $cartController->getSelectedCartItems($selected_product_ids) : $cartController->getSelectedGuestCartItems($selected_product_ids);
    } else {
        // Fallback: Lấy hết
        $cartItems = $sessionUser ? $cartController->getCartItems() : $cartController->getGuestCartItems();
    }
}

// Tính tổng tiền dựa trên items đã lọc
$cartTotal = array_reduce($cartItems, function($sum, $item) {
    return $sum + ((int) $item['quantity'] * (float) ($item['current_price'] ?? $item['added_price'] ?? 0));
}, 0);

// Fetch and sort coupons for modal
$activeCoupons = getAllActiveCoupons($pdo);
foreach ($activeCoupons as &$cp) {
    $potentialDiscount = 0;
    $isValid = true;

    if ($cartTotal < $cp['min_order_value']) {
        $isValid = false;
    } else {
        if ($cp['discount_type'] == 'percent') {
            $potentialDiscount = ($cartTotal * $cp['discount_value']) / 100;
        } else {
            $potentialDiscount = $cp['discount_value'];
        }

        if ($cp['max_discount_amount'] > 0) {
            $potentialDiscount = min($potentialDiscount, $cp['max_discount_amount']);
        }
    }

    $cp['potential_discount'] = $potentialDiscount;
    $cp['is_valid'] = $isValid;
}
unset($cp);

// Sort: Valid first, then by potential discount DESC
usort($activeCoupons, function ($a, $b) {
    if ($a['is_valid'] != $b['is_valid']) {
        return $b['is_valid'] <=> $a['is_valid'];
    }
    return $b['potential_discount'] <=> $a['potential_discount'];
});

// Kiểm tra giỏ hàng có sản phẩm không
if (empty($cartItems)) {
    $_SESSION['error_message'] = 'Giỏ hàng trống. Vui lòng thêm sản phẩm trước khi thanh toán.';
    header('Location: ' . BASE_URL . 'cart');
    exit;
}

// Lấy thông tin user từ database
$user = [];
if ($user_id > 0) {
    $stmt = $pdo->prepare("SELECT full_name, email, phone, address FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
}

// Xử lý mã giảm giá (Tính toán lại dựa trên items ĐÃ CHỌN)
$appliedCoupon = $_SESSION['applied_coupon'] ?? null;
$discountAmount = 0;

if ($appliedCoupon) {
    // Kiểm tra lại điều kiện tối thiểu với tổng tiền hiện tại (của các món đã chọn)
    if ($cartTotal < $appliedCoupon['min_order_value']) {
        // Không đủ điều kiện -> Gỡ mã
        unset($_SESSION['applied_coupon']);
        $appliedCoupon = null;
    } else {
        // Tính toán giảm giá
        if ($appliedCoupon['discount_type'] === 'percent') {
            $discountAmount = ($cartTotal * $appliedCoupon['discount_value']) / 100;
        } else {
            $discountAmount = $appliedCoupon['discount_value'];
        }

        // Áp dụng giới hạn giảm tối đa
        if (isset($appliedCoupon['max_discount_amount']) && $appliedCoupon['max_discount_amount'] > 0) {
            $discountAmount = min($discountAmount, $appliedCoupon['max_discount_amount']);
        }
    }
}

$finalTotal = max(0, $cartTotal - $discountAmount);
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <?php if (function_exists('csrfMetaTag')) echo csrfMetaTag(); ?>
    <link rel="icon" type="image/svg+xml" href="<?php echo htmlspecialchars(assetUrl('assets/images/favicon.svg'), ENT_QUOTES, 'UTF-8'); ?>">
    <title>Thanh toán - WebMuaBan</title>
    <link href="<?php echo htmlspecialchars(assetUrl('assets/css/checkout.css'), ENT_QUOTES, 'UTF-8'); ?>" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-9ndCyUaIbzAi2FUVXJi0CjmCapSmO7SnpJef0486qhLnuZ2cdeRhO02iuK6FUUVM" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" integrity="sha384-iw3OoTErCYJJB9mCa8LNS2hbsQ7M3C0EpIsO/H5+EGAkPGc6rk+V8i04oW/K5xq0" crossorigin="anonymous">
    <!-- Mobile Responsive CSS for Checkout Page -->
    <link rel="stylesheet" href="<?php echo htmlspecialchars(assetUrl('assets/css/mobile-checkout-page.css'), ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(assetUrl('assets/css/checkout-editorial.css'), ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(assetUrl('assets/css/storefront-type.css'), ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(assetUrl('assets/css/legacy-customer-green.css'), ENT_QUOTES, 'UTF-8'); ?>">
</head>

<body class="green-shop">
    <a class="visually-hidden-focusable position-fixed top-0 start-0 m-2 px-3 py-2 bg-dark text-white text-decoration-none rounded" style="z-index:2000;" href="#main-content">Bỏ qua điều hướng</a>
    <nav class="checkout-top" aria-label="Điều hướng thanh toán">
        <a class="checkout-brand" href="<?php echo BASE_URL; ?>">WebMuaBan</a>
        <a href="<?php echo BASE_URL; ?>products"><i class="fas fa-arrow-left me-2" aria-hidden="true"></i>Tiếp tục mua sắm</a>
    </nav>
    <main id="main-content" class="container mt-5 mb-5">
        <h1 class="checkout-page-title">Thông tin giao hàng</h1>
        <form action="<?php echo BASE_URL; ?>payment/create" method="POST" id="checkout-form">
            <?php if (function_exists('csrfField')) echo csrfField(); ?>
            <input type="hidden" name="checkout_key" value="<?php echo htmlspecialchars((string) ($_SESSION['checkout_key'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="redirect" value="true">
            <!-- Hidden field to store full address combined from dropdowns -->
            <input type="hidden" id="txt_inv_addr1" name="shipping_address" value=""><input type="hidden" id="shipping_ward" name="shipping_ward" value=""><input type="hidden" id="shipping_province" name="shipping_province" value="">
            <input type="hidden" id="txt_bill_city" name="txt_bill_city" value="">

            <div class="row g-4">
                <!-- Cột thông tin khách hàng (8/12) -->
                <div class="col-lg-7">
                    <div class="card shadow-sm border-0 rounded-4 overflow-hidden">
                        <div class="card-header bg-white py-3 border-bottom-0">
                            <h2 class="h4 mb-0 fw-bold"><i class="fas fa-user-edit me-2 text-primary" aria-hidden="true"></i>Thông tin thanh
                                toán</h2>
                        </div>
                        <div class="card-body p-4 pt-0">
                            <div class="mb-4">
                                <label for="txt_billing_fullname" class="form-label fw-semibold">Họ và tên người
                                    nhận</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0"><i
                                            class="fas fa-user text-muted" aria-hidden="true"></i></span>
                                    <input type="text" class="form-control bg-light border-start-0"
                                        id="txt_billing_fullname" name="shipping_name"
                                        value="<?php echo htmlspecialchars($user['full_name'] ?? ''); ?>"
                                        placeholder="Nhập đầy đủ họ tên" autocomplete="name" maxlength="160" required>
                                </div>
                            </div>

                            <div class="row mb-4">
                                <div class="col-md-6">
                                    <label for="txt_billing_email" class="form-label fw-semibold">Email</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light border-end-0"><i
                                                class="fas fa-envelope text-muted" aria-hidden="true"></i></span>
                                        <input type="email" class="form-control bg-light border-start-0"
                                            id="txt_billing_email" name="txt_billing_email"
                                            value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>"
                                            placeholder="vidu@email.com">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label for="txt_billing_mobile" class="form-label fw-semibold">Số điện thoại</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light border-end-0"><i
                                                class="fas fa-phone text-muted" aria-hidden="true"></i></span>
                                        <input type="tel" class="form-control bg-light border-start-0"
                                            id="txt_billing_mobile" name="shipping_phone"
                                            value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>"
                                            placeholder="Nhập số điện thoại" autocomplete="tel" maxlength="25" required>
                                    </div>
                                </div>
                            </div>

                            <div class="row mb-4">
                                <div class="col-md-6">
                                    <label for="province" class="form-label fw-semibold">Tỉnh/Thành phố</label>
                                    <select class="form-select bg-light" id="province" name="shipping_province_select">
                                        <option value="">Chọn Tỉnh/Thành</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label for="ward" class="form-label fw-semibold">Phường/Xã/Thị trấn</label>
                                    <select class="form-select bg-light" id="ward" name="shipping_ward_select" disabled>
                                        <option value="">Chọn Phường/Xã</option>
                                    </select>
                                </div>
                                <!-- District removed for API v2 (Direct Province -> Ward) -->
                                <select id="district" class="d-none" disabled>
                                    <option value="">-</option>
                                </select>
                            </div>

                            <div class="mb-4">
                                <label for="specific_address" class="form-label fw-semibold">Địa chỉ cụ thể (Số nhà, tên
                                    đường...)</label>
                                <input type="text" class="form-control bg-light" id="specific_address"
                                    name="specific_address"
                                    value="<?php echo htmlspecialchars($user['address'] ?? ''); ?>"
                                    placeholder="Ví dụ: 123 Đường ABC..." autocomplete="shipping address-line1" required>
                            </div>

                            <div class="mb-4">
                                <label for="order_notes" class="form-label fw-semibold">Ghi chú đơn hàng (tùy
                                    chọn)</label>
                                <textarea class="form-control bg-light" id="order_notes" name="order_notes" rows="2"
                                    placeholder="Lưu ý khi giao hàng..."></textarea>
                            </div>

<?php if ($sessionUser): ?>
                            <div class="form-check custom-checkbox mb-2">
                                <input class="form-check-input" type="checkbox" value="1" id="save_info"
                                    name="save_info">
                                <label class="form-check-label text-muted small" for="save_info">
                                    Lưu thông tin này cho lần thanh toán sau
                                </label>
                            </div>
<?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Cột tóm tắt đơn hàng (4/12) -->
                <div class="col-lg-5">
                    <div class="order-summary-card shadow-sm border-0 rounded-4">
                        <div class="p-4 border-bottom">
                            <h2 class="h4 mb-0 fw-bold">Đơn hàng của bạn</h2>
                        </div>

                        <div class="summary-items p-4" style="max-height: 400px; overflow-y: auto;">
                            <?php $noImageUrl = htmlspecialchars(assetUrl('assets/images/no-image.svg'), ENT_QUOTES, 'UTF-8'); ?>
                            <?php foreach ($cartItems as $item): ?>
                                <div class="d-flex align-items-center mb-3">
                                    <div class="flex-shrink-0 position-relative">
                                        <?php
                                        // Dữ liệu image_path trong DB đã bao gồm 'uploads/products/'
                                        $imagePath = !empty($item['image_path']) ? BASE_URL . 'public/' . $item['image_path'] : assetUrl('assets/images/no-image.svg');
                                        ?>
                                        <img src="<?php echo htmlspecialchars($imagePath, ENT_QUOTES, 'UTF-8'); ?>" class="rounded-3 border"
                                            width="60" height="60" style="object-fit: cover;"
                                            alt="<?php echo htmlspecialchars($item['product_title'], ENT_QUOTES, 'UTF-8'); ?>"
                                            onerror="this.onerror=null; this.src='<?php echo $noImageUrl; ?>';">
                                        <span
                                            class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-secondary border border-light">
                                            <?php echo htmlspecialchars($item['quantity']); ?>
                                        </span>
                                    </div>
                                    <div class="ms-3 flex-grow-1">
                                        <h6 class="mb-0 checkout-item-name">
                                            <?php echo htmlspecialchars($item['product_title']); ?>
                                        </h6>
                                        <?php if ((int) $item['quantity'] > 1): ?><small class="text-muted fw-bold"><?php echo number_format($item['added_price'], 0, ',', '.'); ?> ₫ / chiếc</small><?php endif; ?>
                                    </div>
                                    <div class="text-end">
                                        <span class="fw-semibold"
                                            style="font-size: 0.9rem;"><?php echo number_format($item['subtotal'], 0, ',', '.'); ?> ₫</span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="p-4 bg-light-subtle rounded-bottom-4">
                            <!-- Coupon area -->
                            <!-- Coupon area -->
                            <div class="mb-4">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <h3 class="h6 mb-0"><i class="fas fa-ticket-alt text-primary me-2" aria-hidden="true"></i>Mã ưu đãi</h3>
                                    <button class="btn btn-sm btn-link text-decoration-none" type="button" data-bs-toggle="modal" data-bs-target="#voucherModal">
                                        Chọn hoặc nhập mã
                                    </button>
                                </div>
                                <div data-coupon-area>
                                <?php if ($appliedCoupon): ?>
                                    <div class="alert alert-success d-flex justify-content-between align-items-center p-2 mb-0">
                                        <div>
                                            <i class="fas fa-check-circle me-1" aria-hidden="true"></i>
                                            <strong data-applied-coupon="<?php echo htmlspecialchars($appliedCoupon['code'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($appliedCoupon['code']); ?></strong>
                                            <small class="d-block text-muted">Đã áp dụng</small>
                                        </div>
                                        <button class="btn btn-sm btn-outline-danger border-0" type="button" id="remove-coupon-btn" aria-label="Gỡ mã giảm giá">
                                            <i class="fas fa-times" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <button type="button" class="w-100 text-start p-2 border rounded text-secondary small bg-white" data-coupon-empty data-bs-toggle="modal" data-bs-target="#voucherModal">
                                        Chưa có mã giảm giá nào được áp dụng
                                    </button>
                                <?php endif; ?>
                                </div>
                            </div>

                            <div class="d-flex justify-content-between mb-2">
                                <span class="text-muted">Tạm tính</span>
                                <span class="fw-medium" data-cart-total><?php echo number_format($cartTotal, 0, ',', '.'); ?> ₫</span>
                            </div>
                            <div class="d-flex justify-content-between mb-2">
                                <span class="text-muted">Phí vận chuyển</span>
                                <span class="text-success fw-bold">Miễn phí</span>
                            </div>
                            <div class="d-flex justify-content-between mb-3 border-bottom pb-3">
                                <span class="text-muted">Giảm giá</span>
                                <span class="text-danger fw-medium" data-discount-total>− <?php echo number_format($discountAmount, 0, ',', '.'); ?> ₫</span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <span class="h5 mb-0 fw-bold">Tổng tiền</span>
                                <span class="h4 mb-0 fw-bold text-danger" data-final-total><?php echo number_format($finalTotal, 0, ',', '.'); ?> ₫</span>
                            </div>

                            <h3 class="h5 fw-bold mb-3">Phương thức thanh toán</h3>
                            <div class="payment-methods mb-4">
                                <div class="p-3 border rounded-3 bg-light">
                                    <input name="payment_method" type="hidden" value="cod">
                                    <span class="fw-semibold">Thanh toán khi nhận hàng (COD)</span>
                                    <p class="mb-0 small text-muted">Bạn thanh toán trực tiếp khi nhận đơn hàng.</p>
                                </div>
                            </div>

                            <button
                                class="w-100 btn btn-primary btn-lg fw-bold rounded-3 shadow-lg py-3 btn-checkout-action"
                                type="submit">
                                <i class="fas fa-check-circle me-2" aria-hidden="true"></i>Đặt hàng COD
                            </button>
                            <p class="text-center mt-3 mb-0 small text-muted">
                                <i class="fas fa-truck me-1" aria-hidden="true"></i><span data-payment-note>Thanh toán khi nhận hàng</span>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </main>

    <!-- Toast Container -->
    <div class="toast-container" role="status" aria-live="polite" aria-atomic="false">
        <!-- Toast notifications will appear here -->
    </div>

    <footer class="checkout-footer">© <?php echo date('Y'); ?> WebMuaBan</footer>

    <script>
        window.APP_CONFIG = {
            baseUrl: '<?php echo BASE_URL; ?>'
        };
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" integrity="sha384-geWF76RCwLtnZ8qwWowPQNguL3RmwHVBC9FhGdlKrxdiJJigb/j/68SIy3Te4Bkz" crossorigin="anonymous"></script>

    <!-- Use direct paths or BASE_URL for scripts -->
    <script src="<?php echo htmlspecialchars(assetUrl('assets/js/checkout_address.js'), ENT_QUOTES, 'UTF-8'); ?>"></script>
    <script src="<?php echo htmlspecialchars(assetUrl('assets/js/checkout.js'), ENT_QUOTES, 'UTF-8'); ?>"></script>
    <!-- Voucher Modal -->
    <div class="modal fade" id="voucherModal" tabindex="-1" aria-labelledby="voucherModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content bg-light">
                <div class="modal-header bg-white">
                    <h5 class="modal-title" id="voucherModalLabel">Chọn mã ưu đãi</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body">
                    <!-- Manual Input -->
                    <div class="bg-white p-3 rounded mb-3 shadow-sm">
                        <div class="input-group">
                            <label class="visually-hidden" for="manual-coupon-code">Nhập mã giảm giá</label>
                            <input type="text" class="form-control" id="manual-coupon-code" placeholder="Nhập mã voucher tại đây">
                            <button class="btn btn-primary px-4" type="button" id="manual-apply-btn">ÁP DỤNG</button>
                        </div>
                    </div>

                    <!-- Voucher List -->
                    <h6 class="text-muted fw-normal mb-3">Mã giảm giá có thể chọn</h6>
                    <div class="voucher-list" style="max-height: 400px; overflow-y: auto;">
                        <?php if (empty($activeCoupons)): ?>
                            <div class="text-center py-4 text-muted">
                                <i class="fas fa-ticket-alt fa-3x mb-3 text-secondary opacity-50" aria-hidden="true"></i>
                                <p>Không có mã giảm giá nào khả dụng.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($activeCoupons as $coupon): ?>
                                <?php 
                                    $disabled = !$coupon['is_valid'] ? 'opacity-50 grayscale' : '';
                                    $cursor = !$coupon['is_valid'] ? 'not-allowed' : 'pointer';
                                ?>
                                <label class="voucher-item d-flex bg-white rounded shadow-sm mb-3 position-relative overflow-hidden cursor-pointer" style="cursor: <?php echo $cursor; ?>;">
                                    <!-- Left Side -->
                                    <div class="voucher-left-side d-flex flex-column align-items-center justify-content-center text-white p-3" 
                                         style="width: 120px; background: linear-gradient(135deg, #173f32 0%, #24583e 100%); border-right: 1px dashed #e5e7eb; position: relative; opacity: <?php echo $coupon['is_valid'] ? '1' : '0.7'; ?>;">
                                        <div class="voucher-sawtooth-left"></div>
                                        <i class="fas fa-shipping-fast fa-2x mb-1" aria-hidden="true"></i>
                                        <span class="fw-bold small text-center">WebMuaBan</span>
                                        <span class="small">Ưu đãi</span>
                                    </div>

                                    <!-- Right Side -->
                                    <div class="voucher-right-side flex-grow-1 p-3 d-flex justify-content-between align-items-center <?php echo $disabled; ?>">
                                        <div>
                                            <h6 class="mb-1 fw-bold">
                                                Giảm <?php echo $coupon['discount_type'] == 'percent' ? number_format((float) $coupon['discount_value'], 0, ',', '.') . '%' : number_format((float) $coupon['discount_value'], 0, ',', '.') . ' ₫'; ?>
                                            </h6>
                                            <?php if ($coupon['max_discount_amount'] > 0): ?>
                                                <span class="badge bg-light text-dark border mb-1">Giảm tối đa <?php echo number_format((float) $coupon['max_discount_amount'], 0, ',', '.'); ?> ₫</span>
                                            <?php endif; ?>
                                            <div class="small text-muted">
                                                Đơn tối thiểu <?php echo number_format((float) $coupon['min_order_value'], 0, ',', '.'); ?> ₫
                                            </div>
                                            
                                            <?php if (!$coupon['is_valid']): ?>
                                                <div class="text-danger small mt-1">
                                                    <i class="fas fa-exclamation-circle me-1" aria-hidden="true"></i>Chưa đủ điều kiện
                                                </div>
                                            <?php else: ?>
                                                <div class="text-secondary small mt-1">
                                                    HSD: <?php echo !empty($coupon['end_date']) ? date('d.m.Y', strtotime($coupon['end_date'])) : 'Không xác định'; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                        <div class="form-check">
                                            <input class="form-check-input fs-5 voucher-radio" type="radio" name="selected_voucher" 
                                                value="<?php echo htmlspecialchars($coupon['code']); ?>" 
                                                <?php echo (!$coupon['is_valid']) ? 'disabled' : ''; ?>
                                                <?php echo ($appliedCoupon && $appliedCoupon['code'] === $coupon['code']) ? 'checked' : ''; ?>>
                                        </div>
                                    </div>
                                </label>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="modal-footer bg-white">
                    <button type="button" class="btn btn-light border px-4" data-bs-dismiss="modal">Trở lại</button>
                    <button type="button" class="btn btn-primary px-4" id="confirm-voucher-btn">Đồng ý</button>
                </div>
            </div>
        </div>
    </div>
    
    <style>
        .voucher-sawtooth-left {
            position: absolute;
            left: -5px;
            top: 0;
            bottom: 0;
            width: 10px;
            background-image: radial-gradient(circle, #f8f9fa 5px, transparent 0);
            background-size: 10px 15px;
            background-repeat: repeat-y;
        }
        .grayscale {
            filter: grayscale(100%);
        }
        .voucher-item:hover {
            box-shadow: 0 4px 15px rgba(0,0,0,0.1) !important;
            border: 1px solid #24583e;
        }
    </style>
</body>

</html>
