<?php
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../Models/admin/CouponModel.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ' . BASE_URL . 'admin/login');
    exit;
}

$currentAdminPage = 'coupons';
$pageTitle = 'Mã giảm giá';

$coupons = getAllCoupons($pdo);

include APP_PATH . '/View/admin/layouts/AdminHeader.php';
?>
<link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/admin-coupons.css'), ENT_QUOTES, 'UTF-8') ?>">

<div class="admin-coupons-page py-4 w-full">
    <!-- Page Header with Stats -->
    <div class="sm:flex sm:items-center sm:justify-between mb-8">
        <div>
            <h1 class="admin-page-heading">Mã giảm giá</h1>
            <p class="mt-2 text-sm text-gray-500 coupon-subtitle">
                Quản lý các mã khuyến mãi cho khách hàng.
            </p>

            <!-- Quick Stats -->
            <div class="flex gap-4 mt-4">
                <?php
                $totalCoupons = count($coupons);
                $activeCoupons = count(array_filter($coupons, fn($c) => $c['status'] == 1));
                $totalUsed = array_sum(array_column($coupons, 'used_count'));
                ?>
                <div class="flex items-center gap-2 px-3 py-1.5 bg-blue-50  rounded-lg">
                    <div class="w-2 h-2 bg-blue-500 rounded-full animate-pulse"></div>
                    <span class="text-sm font-medium text-blue-700 "><?= $totalCoupons ?> mã</span>
                </div>
                <div class="flex items-center gap-2 px-3 py-1.5 bg-green-50  rounded-lg">
                    <div class="w-2 h-2 bg-green-500 rounded-full"></div>
                    <span class="text-sm font-medium text-green-700 "><?= $activeCoupons ?> mã đang bật</span>
                </div>
                <div class="flex items-center gap-2 px-3 py-1.5 bg-purple-50  rounded-lg">
                    <svg class="w-4 h-4 text-purple-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" />
                    </svg>
                    <span class="text-sm font-medium text-purple-700 "><?= $totalUsed ?> lượt
                        dùng</span>
                </div>
            </div>
        </div>
        <div class="mt-4 sm:mt-0">
            <button onclick="openCreateModal()"
                class="coupon-create">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                Tạo mã mới
            </button>
        </div>
    </div>

    <?php if (empty($coupons)): ?>
        <!-- Empty State -->
        <div
            class="bg-white  shadow-sm rounded-2xl border border-gray-200  p-12 text-center">
            <div
                class="mx-auto w-24 h-24 bg-gradient-to-br from-indigo-100 to-purple-100   rounded-full flex items-center justify-center mb-4">
                <svg class="w-12 h-12 text-indigo-600 " fill="none" stroke="currentColor"
                    viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z" />
                </svg>
            </div>
            <h3 class="text-lg font-medium text-gray-900  mb-2">Chưa có mã giảm giá nào</h3>
            <p class="text-gray-500  mb-6">Tạo mã giảm giá đầu tiên để thu hút khách hàng!</p>
            <button onclick="openCreateModal()"
                class="coupon-create">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                Tạo mã đầu tiên
            </button>
        </div>
    <?php else: ?>
        <!-- Table -->
        <div
            class="bg-white  shadow-sm rounded-2xl border border-gray-200  overflow-hidden">
            <div class="coupon-tools" role="search" aria-label="Tìm và lọc mã giảm giá">
                <label for="coupon-search">Tìm mã</label><input id="coupon-search" type="search" placeholder="Nhập mã giảm giá" autocomplete="off">
                <label for="coupon-filter">Trạng thái</label><select id="coupon-filter"><option value="all">Tất cả</option><option value="active">Đang bật</option><option value="expired">Hết hạn</option><option value="used">Hết lượt</option></select>
                <span id="coupon-result-count" aria-live="polite"></span>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200  coupon-table">
                    <thead class="bg-gradient-to-r from-gray-50 to-gray-100  ">
                        <tr>
                            <th
                                class="px-6 py-4 text-left text-xs font-bold text-gray-600  uppercase tracking-wider">
                                Mã Code</th>
                            <th
                                class="px-6 py-4 text-left text-xs font-bold text-gray-600  uppercase tracking-wider">
                                Giảm giá</th>
                            <th
                                class="px-6 py-4 text-left text-xs font-bold text-gray-600  uppercase tracking-wider">
                                Điều kiện</th>
                            <th
                                class="px-6 py-4 text-left text-xs font-bold text-gray-600  uppercase tracking-wider">
                                Lượt dùng</th>
                            <th
                                class="px-6 py-4 text-left text-xs font-bold text-gray-600  uppercase tracking-wider">
                                Thời hạn</th>
                            <th
                                class="px-6 py-4 text-left text-xs font-bold text-gray-600  uppercase tracking-wider">
                                Trạng thái</th>
                            <th
                                class="px-6 py-4 text-right text-xs font-bold text-gray-600  uppercase tracking-wider">
                                Hành động</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white  divide-y divide-gray-200 ">
                        <?php foreach ($coupons as $coupon): ?>
                            <?php
                            $isExpired = $coupon['end_date'] && strtotime($coupon['end_date']) < time();
                            $isLimitReached = $coupon['usage_limit'] > 0 && $coupon['used_count'] >= $coupon['usage_limit'];
                            ?>
                            <tr data-coupon-code="<?= htmlspecialchars(strtolower($coupon['code']), ENT_QUOTES, 'UTF-8') ?>" data-coupon-status="<?= !$coupon['status'] ? 'disabled' : ($isExpired ? 'expired' : ($isLimitReached ? 'used' : 'active')) ?>"
                                class="hover:bg-gray-50  transition-all duration-200 <?= $coupon['status'] ? '' : 'coupon-disabled-row' ?>">
                                <td data-label="Mã code" class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center gap-3">
                                        <div class="p-2 bg-gradient-to-br from-indigo-500 to-purple-600 rounded-lg">
                                            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor"
                                                viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />
                                            </svg>
                                        </div>
                                        <span
                                            class="inline-flex items-center px-3 py-1.5 rounded-lg text-sm font-bold bg-gradient-to-r from-gray-100 to-gray-200 text-gray-800 font-mono border-2 border-dashed border-gray-300    ">
                                            <?= htmlspecialchars($coupon['code']) ?>
                                        </span>
                                    </div>
                                </td>
                                <td data-label="Giảm giá" class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center gap-2">
                                        <?php if ($coupon['discount_type'] === 'percent'): ?>
                                            <div
                                                class="coupon-discount-percent px-3 py-1.5 bg-gradient-to-r from-green-500 to-emerald-600 rounded-lg shadow-md">
                                                <span
                                                    class="text-white font-bold text-sm"><?= number_format($coupon['discount_value']) ?>%</span>
                                            </div>
                                            <?php if (!empty($coupon['max_discount_amount']) && $coupon['max_discount_amount'] > 0): ?>
                                                <div class="mt-1 px-2 py-0.5 bg-gray-100  rounded text-center">
                                                    <span class="text-xs text-gray-600 ">Tối đa:
                                                        <?= number_format($coupon['max_discount_amount'], 0, ',', '.') ?> ₫</span>
                                                </div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <div
                                                class="px-3 py-1.5 bg-gradient-to-r from-blue-500 to-cyan-600 rounded-lg shadow-md">
                                                <span
                                                    class="text-white font-bold text-sm"><?= number_format($coupon['discount_value'], 0, ',', '.') ?>
                                                    ₫</span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td data-label="Điều kiện" class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm text-gray-600 ">
                                        <span class="font-medium">Đơn từ</span>
                                        <span
                                            class="font-bold text-indigo-600 "><?= number_format($coupon['min_order_value'], 0, ',', '.') ?> ₫</span>
                                    </div>
                                </td>
                                <td data-label="Lượt dùng" class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center gap-2">
                                        <div class="flex-1">
                                            <div class="flex items-baseline gap-1">
                                                <span
                                                    class="text-lg font-bold text-gray-900 "><?= $coupon['used_count'] ?></span>
                                                <span class="text-gray-400 coupon-usage-sep">/</span>
                                                <span
                                                    class="text-sm text-gray-500 "><?= $coupon['usage_limit'] > 0 ? $coupon['usage_limit'] : '∞' ?></span>
                                            </div>
                                            <?php if ($coupon['usage_limit'] > 0): ?>
                                                <?php $percentage = min(100, ($coupon['used_count'] / $coupon['usage_limit']) * 100); ?>
                                                <div class="coupon-progress w-20 h-1.5 bg-gray-200  rounded-full mt-1 overflow-hidden" role="progressbar" aria-label="Lượt dùng mã <?= htmlspecialchars($coupon['code'], ENT_QUOTES, 'UTF-8') ?>" aria-valuemin="0" aria-valuemax="<?= (int) $coupon['usage_limit'] ?>" aria-valuenow="<?= (int) $coupon['used_count'] ?>">
                                                    <div class="h-full bg-gradient-to-r from-indigo-500 to-purple-600 rounded-full transition-all duration-300"
                                                        style="width: <?= $percentage ?>%"></div>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="Thời hạn" class="px-6 py-4 whitespace-nowrap">
                                    <?php if ($coupon['end_date']): ?>
                                        <div class="flex flex-col gap-1">
                                            <span class="text-sm font-medium text-gray-900 ">
                                                <?= date('d/m/Y', strtotime($coupon['end_date'])) ?>
                                            </span>
                                            <?php if ($isExpired): ?>
                                                <span
                                                    class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800  ">
                                                    <svg class="w-3 h-3 mr-1" fill="currentColor" viewBox="0 0 20 20">
                                                        <path fill-rule="evenodd"
                                                            d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z"
                                                            clip-rule="evenodd" />
                                                    </svg>
                                                    Hết hạn
                                                </span>
                                            <?php else: ?>
                                                <span class="text-xs text-gray-500 ">
                                                    Còn <?= ceil((strtotime($coupon['end_date']) - time()) / 86400) ?> ngày
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <span
                                            class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-green-100 text-green-800  ">
                                            <svg class="w-3 h-3 mr-1" fill="currentColor" viewBox="0 0 20 20">
                                                <path fill-rule="evenodd"
                                                    d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                                    clip-rule="evenodd" />
                                            </svg>
                                            Vĩnh viễn
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Trạng thái" class="px-6 py-4 whitespace-nowrap">
                                    <button type="button" role="switch" aria-checked="<?= $coupon['status'] ? 'true' : 'false' ?>" aria-label="<?= $coupon['status'] ? 'Tắt' : 'Bật' ?> mã <?= htmlspecialchars($coupon['code'], ENT_QUOTES, 'UTF-8') ?>" title="<?= $coupon['status'] ? 'Tắt mã' : 'Bật mã' ?>"
                                        onclick="toggleStatus(<?= (int) $coupon['id'] ?>)"
                                        class="coupon-switch <?= $coupon['status'] ? 'is-active' : 'is-inactive' ?>">
                                        <span
                                            class="coupon-switch-thumb">
                                            <?php if ($coupon['status']): ?>
                                                <svg class="h-6 w-6 text-green-600" fill="currentColor" viewBox="0 0 20 20">
                                                    <path fill-rule="evenodd"
                                                        d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z"
                                                        clip-rule="evenodd" />
                                                </svg>
                                            <?php else: ?>
                                                <svg class="h-6 w-6 text-gray-400" fill="currentColor" viewBox="0 0 20 20">
                                                    <path fill-rule="evenodd"
                                                        d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                                                        clip-rule="evenodd" />
                                                </svg>
                                            <?php endif; ?>
                                        </span>
                                    </button>
                                    <span class="coupon-state-label"><?= $coupon['status'] ? 'Đang bật' : 'Đang tắt' ?></span>
                                </td>
                                <td data-label="Hành động" class="px-6 py-4 whitespace-nowrap text-right">
                                    <button type="button" aria-label="Sửa mã <?= htmlspecialchars($coupon['code'], ENT_QUOTES, 'UTF-8') ?>" title="Sửa mã giảm giá"
                                        onclick='editCoupon(<?= json_encode(["id" => (int) $coupon["id"], "code" => $coupon["code"], "discount_type" => $coupon["discount_type"], "discount_value" => $coupon["discount_value"], "max_discount_amount" => $coupon["max_discount_amount"], "min_order_value" => $coupon["min_order_value"], "start_date" => $coupon["start_date"], "end_date" => $coupon["end_date"], "usage_limit" => $coupon["usage_limit"], "status" => (int) $coupon["status"]], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'
                                        class="coupon-action coupon-edit" >
                                        <svg class="w-5 h-5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m16.862 4.487 2.651 2.651M4 20l4.5-1 11-11a1.875 1.875 0 0 0-2.65-2.65l-11 11L4 20Z" /></svg><span>Sửa</span>
                                    </button>
                                    <button type="button" aria-label="Xóa mã <?= htmlspecialchars($coupon['code'], ENT_QUOTES, 'UTF-8') ?>" title="Xóa mã giảm giá"
                                        onclick="deleteCoupon(<?= (int) $coupon['id'] ?>)"
                                        class="coupon-action coupon-delete">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg><span>Xóa</span>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <nav class="coupon-pagination" aria-label="Phân trang mã giảm giá"><button type="button" id="coupon-prev">Trước</button><span id="coupon-page-status"></span><button type="button" id="coupon-next">Sau</button></nav>
        </div>
    <?php endif; ?>
</div>

<!-- Create/Edit Modal -->
<div id="createModal" class="coupon-modal hidden" aria-labelledby="modal-title" role="dialog" aria-describedby="coupon-modal-description" hidden
    aria-modal="true">
    <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
        <div class="coupon-modal-backdrop" aria-hidden="true"
            onclick="closeCreateModal()"></div>
        <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
        <div
            class="coupon-modal-panel">
            <form id="createCouponForm" onsubmit="submitCoupon(event)">
                <input type="hidden" name="id" value="">
                <div class="bg-gradient-to-r from-indigo-600 to-purple-600 px-6 py-4">
                    <h3 class="text-xl leading-6 font-bold text-white flex items-center gap-2" id="modal-title">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        <span id="couponModalTitle">Tạo mã giảm giá mới</span>
                    </h3>
                </div>
                <div class="bg-white  px-6 py-6">
                    <p id="coupon-modal-description" class="sr-only">Nhập các điều kiện và giới hạn của mã giảm giá.</p>
                    <div class="space-y-5">
                        <div>
                            <label for="coupon-code" class="block text-sm font-semibold text-gray-700  mb-2">Mã Code
                                <span class="text-red-500">*</span></label>
                                            <input id="coupon-code" type="text" name="code" required
                                class="block w-full rounded-xl border-2 border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500    px-4 py-3 text-sm font-mono uppercase transition-all"
                                placeholder="VD: SALE50">
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label for="coupon-discount-type" class="block text-sm font-semibold text-gray-700  mb-2">Loại giảm giá</label><select id="coupon-discount-type" name="discount_type"
                                    class="block w-full rounded-xl border-2 border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500    px-4 py-3 text-sm transition-all">
                                    <option value="percent">Phần trăm (%)</option>
                                    <option value="fixed">Số tiền cố định (₫)</option>
                                </select>
                            </div>
                            <div>
                                <label for="coupon-discount-value" class="block text-sm font-semibold text-gray-700  mb-2">Giá trị
                                    giảm <span class="text-red-500">*</span></label>
                                <input id="coupon-discount-value" type="number" name="discount_value" required min="0"
                                    class="block w-full rounded-xl border-2 border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500    px-4 py-3 text-sm transition-all">
                            </div>
                        </div>
                        <div class="coupon-max-field">
                            <label for="coupon-max-discount" class="block text-sm font-semibold text-gray-700  mb-2">Giảm tối đa
                                (₫)</label>
                            <input id="coupon-max-discount" type="number" name="max_discount_amount" min="0"
                                class="block w-full rounded-xl border-2 border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500    px-4 py-3 text-sm transition-all"
                                placeholder="Để trống nếu không giới hạn">
                        </div>
                        <div>
                            <label for="coupon-min-order" class="block text-sm font-semibold text-gray-700  mb-2">Đơn hàng
                                tối thiểu (₫)</label>
                            <input id="coupon-min-order" type="number" name="min_order_value" value="0" min="0"
                                class="block w-full rounded-xl border-2 border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500    px-4 py-3 text-sm transition-all">
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label for="coupon-start-date" class="block text-sm font-semibold text-gray-700  mb-2">Ngày
                                    bắt đầu</label>
                                <input id="coupon-start-date" type="datetime-local" name="start_date"
                                    class="block w-full rounded-xl border-2 border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500    px-4 py-3 text-sm transition-all">
                            </div>
                            <div>
                                <label for="coupon-end-date" class="block text-sm font-semibold text-gray-700  mb-2">Ngày
                                    kết thúc</label>
                                <input id="coupon-end-date" type="datetime-local" name="end_date"
                                    class="block w-full rounded-xl border-2 border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500    px-4 py-3 text-sm transition-all">
                            </div>
                        </div>
                        <div>
                            <label for="coupon-usage-limit" class="block text-sm font-semibold text-gray-700  mb-2">Giới hạn
                                lượt dùng</label>
                            <input id="coupon-usage-limit" type="number" name="usage_limit" value="0" min="0"
                                class="block w-full rounded-xl border-2 border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500    px-4 py-3 text-sm transition-all"
                                placeholder="0 = Không giới hạn">
                        </div>
                        <div class="flex items-center p-4 bg-indigo-50  rounded-xl">
                            <input id="coupon-status" type="checkbox" name="status" checked
                                class="h-5 w-5 text-indigo-600 focus:ring-indigo-500 border-gray-300 rounded">
                            <label for="coupon-status" class="ml-3 block text-sm font-medium text-gray-900 ">Kích hoạt
                                ngay</label>
                        </div>
                    </div>
                </div>
                <div class="bg-gray-50  px-6 py-4 sm:flex sm:flex-row-reverse gap-3">
                    <button type="submit"
                        class="coupon-primary">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                        </svg>
                        <span id="couponSubmitLabel">Tạo mã</span>
                    </button>
                    <button type="button" onclick="closeCreateModal()"
                        class="coupon-cancel">
                        Hủy
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    let couponModalOpener = null;

    function openCreateModal() {
        couponModalOpener = document.activeElement;
        document.getElementById('createCouponForm').reset();
        document.querySelector('#createCouponForm [name="id"]').value = '';
        document.getElementById('couponModalTitle').textContent = 'Tạo mã giảm giá mới';
        document.getElementById('couponSubmitLabel').textContent = 'Tạo mã';
        document.getElementById('createModal').classList.remove('hidden');
        document.getElementById('createModal').hidden = false;
        document.body.style.overflow = 'hidden';
        syncCouponMax();
        document.getElementById('coupon-code').focus();
    }

    function editCoupon(coupon) {
        couponModalOpener = document.activeElement;
        const form = document.getElementById('createCouponForm');
        Object.entries(coupon).forEach(([key, value]) => {
            const field = form.elements.namedItem(key);
            if (!field) return;
            if (key === 'status') field.checked = Number(value) === 1;
            else if (key === 'start_date' || key === 'end_date') field.value = value ? String(value).replace(' ', 'T').slice(0, 16) : '';
            else field.value = value ?? '';
        });
        document.getElementById('couponModalTitle').textContent = 'Chỉnh sửa mã giảm giá';
        document.getElementById('couponSubmitLabel').textContent = 'Lưu thay đổi';
        document.getElementById('createModal').classList.remove('hidden');
        document.getElementById('createModal').hidden = false;
        document.body.style.overflow = 'hidden';
        syncCouponMax();
        document.getElementById('coupon-code').focus();
    }

    function closeCreateModal() {
        const modal = document.getElementById('createModal');
        if (modal.classList.contains('hidden')) return;
        modal.classList.add('hidden');
        modal.hidden = true;
        document.body.style.overflow = '';
        document.getElementById('createCouponForm').reset();
        if (couponModalOpener instanceof HTMLElement && couponModalOpener.isConnected) couponModalOpener.focus();
        couponModalOpener = null;
    }

    function syncCouponMax() {
        const fixed = document.getElementById('coupon-discount-type').value === 'fixed';
        const field = document.querySelector('.coupon-max-field');
        field.classList.toggle('is-disabled', fixed);
        document.getElementById('coupon-max-discount').disabled = fixed;
        if (fixed) document.getElementById('coupon-max-discount').value = '';
    }
    document.getElementById('coupon-discount-type').addEventListener('change', syncCouponMax);

    const couponRows = [...document.querySelectorAll('.coupon-table tbody tr[data-coupon-code]')];
    const couponPageSize = 10;
    let couponPage = 1;
    function renderCouponRows() {
        const query = (document.getElementById('coupon-search')?.value || '').trim().toLowerCase();
        const filter = document.getElementById('coupon-filter')?.value || 'all';
        const matches = couponRows.filter(row => row.dataset.couponCode.includes(query) && (filter === 'all' || row.dataset.couponStatus === filter));
        const pages = Math.max(1, Math.ceil(matches.length / couponPageSize));
        couponPage = Math.min(couponPage, pages);
        couponRows.forEach(row => { row.hidden = true; });
        matches.slice((couponPage - 1) * couponPageSize, couponPage * couponPageSize).forEach(row => { row.hidden = false; });
        document.getElementById('coupon-result-count').textContent = `${matches.length} mã`;
        document.getElementById('coupon-page-status').textContent = `Trang ${couponPage} / ${pages}`;
        document.getElementById('coupon-prev').disabled = couponPage <= 1;
        document.getElementById('coupon-next').disabled = couponPage >= pages;
    }
    document.getElementById('coupon-search')?.addEventListener('input', () => { couponPage = 1; renderCouponRows(); });
    document.getElementById('coupon-filter')?.addEventListener('change', () => { couponPage = 1; renderCouponRows(); });
    document.getElementById('coupon-prev')?.addEventListener('click', () => { couponPage--; renderCouponRows(); });
    document.getElementById('coupon-next')?.addEventListener('click', () => { couponPage++; renderCouponRows(); });
    renderCouponRows();

    document.addEventListener('keydown', (e) => {
        const modal = document.getElementById('createModal');
        if (!modal || modal.classList.contains('hidden')) return;
        if (e.key === 'Escape') {
            e.preventDefault();
            closeCreateModal();
            return;
        }
        if (e.key !== 'Tab') return;
        const focusable = [...modal.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])')]
            .filter((element) => element.offsetWidth > 0 || element.offsetHeight > 0);
        if (!focusable.length) return;
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (e.shiftKey && (document.activeElement === first || !modal.contains(document.activeElement))) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && (document.activeElement === last || !modal.contains(document.activeElement))) {
            e.preventDefault();
            first.focus();
        }
    });

    async function submitCoupon(e) {
        e.preventDefault();
        const btn = e.target.querySelector('button[type="submit"]');
        const originalHTML = btn.innerHTML;
        const editing = Boolean(e.target.elements.namedItem('id').value);
        btn.innerHTML = 'Đang lưu...';
        btn.disabled = true;

        const type = e.target.elements.namedItem('discount_type').value;
        const value = Number(e.target.elements.namedItem('discount_value').value);
        if (type === 'percent' && value > 100) { window.AdminUI?.toast('Phần trăm giảm giá không được vượt quá 100%.', {type:'error'}); btn.disabled = false; btn.innerHTML = originalHTML; return; }
        if (type === 'fixed' && e.target.elements.namedItem('max_discount_amount').value) e.target.elements.namedItem('max_discount_amount').value = '';
        const formData = new FormData(e.target);

        try {
            const response = await fetch('<?= BASE_URL ?>app/Controllers/admin/CouponController.php?action=' + (editing ? 'update' : 'create'), {
                method: 'POST',
                body: formData
            });
            const data = await response.json();

            if (data.success) {
                // Success animation
                btn.innerHTML = '<svg class="w-5 h-5 mr-2 inline" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg> Thành công!';
                setTimeout(() => location.reload(), 500);
            } else {
                window.AdminUI?.toast(data.message || 'Không thể lưu mã giảm giá.', {type:'error'});
                btn.innerHTML = originalHTML;
                btn.disabled = false;
            }
        } catch (error) {
            console.error(error);
            window.AdminUI?.toast('Có lỗi xảy ra khi lưu mã giảm giá.', {type:'error'});
            btn.innerHTML = originalHTML;
            btn.disabled = false;
        }
    }

    async function deleteCoupon(id) {
        if (!(await window.AdminUI.confirm('Bạn có chắc muốn xóa mã này?', {title:'Xóa mã giảm giá', confirmLabel:'Xóa mã', destructive:true}))) return;

        try {
            const formData = new FormData();
            formData.append('id', id);

            const response = await fetch('<?= BASE_URL ?>app/Controllers/admin/CouponController.php?action=delete', {
                method: 'POST',
                body: formData
            });
            const data = await response.json();

            if (data.success) {
                location.reload();
            } else {
                window.AdminUI?.toast(data.message || 'Lỗi khi xóa mã.', {type:'error'});
            }
        } catch (error) {
            window.AdminUI?.toast('Có lỗi xảy ra khi lưu mã giảm giá.', {type:'error'});
        }
    }

    async function toggleStatus(id) {
        try {
            const formData = new FormData();
            formData.append('id', id);

            const response = await fetch('<?= BASE_URL ?>app/Controllers/admin/CouponController.php?action=toggle_status', {
                method: 'POST',
                body: formData
            });
            const data = await response.json();

            if (data.success) {
                location.reload();
            } else {
                window.AdminUI?.toast(data.message || 'Lỗi cập nhật trạng thái.', {type:'error'});
            }
        } catch (error) {
            window.AdminUI?.toast('Có lỗi xảy ra khi lưu mã giảm giá.', {type:'error'});
        }
    }
</script>

<?php include APP_PATH . '/View/admin/layouts/AdminFooter.php'; ?>
