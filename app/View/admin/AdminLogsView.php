<?php
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../Models/admin/AdminLogModel.php';
require_once __DIR__ . '/../../Models/admin/LogPresentation.php';
require_once __DIR__ . '/../../Models/admin/LogCsv.php';
require_once __DIR__ . '/../../Controllers/auth_helper.php';

if (!adminLogPermission('view', $_SESSION)) {
    http_response_code(403);
    header('Location: ' . BASE_URL . 'admin/login');
    exit;
}

$currentAdminPage = 'admin_logs';
$pageTitle = 'Lịch sử quản trị';

$requestFilters = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$adminId = isset($requestFilters['admin_id']) ? (int)$requestFilters['admin_id'] : null;
$action = $requestFilters['action'] ?? '';
$productId = isset($requestFilters['product_id']) ? (int)$requestFilters['product_id'] : null;
$fromDate = $requestFilters['from_date'] ?? '';
$toDate = $requestFilters['to_date'] ?? '';
$adminSearch = trim((string)($requestFilters['admin_search'] ?? ''));
$page = max(1, (int)($requestFilters['page_no'] ?? 1));
 $invalidDateFilter = false;
foreach (['fromDate', 'toDate'] as $dateKey) {
    $value = $$dateKey;
    if ($value !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || !checkdate((int)substr($value, 5, 2), (int)substr($value, 8, 2), (int)substr($value, 0, 4)))) { $invalidDateFilter = true; $$dateKey = ''; }
}

$filters = [
    'admin_id' => $adminId,
    'action' => $action,
    'product_id' => $productId,
    'from_date' => $fromDate,
    'to_date' => $toDate,
    'admin_search' => mb_substr($adminSearch, 0, 100),
    'page' => $page,
];

$canExportLogs = adminLogPermission('export', $_SESSION);
$actionTypes = getAdminActionTypes($pdo);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['export_csv'])) {
    if (!$canExportLogs || !validateCSRFToken($_POST['csrf_token'] ?? null)) { http_response_code(403); exit('Không có quyền xuất nhật ký hoặc mã bảo vệ không hợp lệ.'); }
    $exportFilters = $filters; $exportFilters['limit'] = 50;
    $exportRows = getAdminActionLogs($pdo, $exportFilters);
    $audit = $pdo->prepare("INSERT INTO admin_action_logs (admin_id, action, details, ip_address, user_agent) VALUES (?, 'admin_logs_export', ?, ?, ?)");
    $audit->execute([(int)($_SESSION['user_id'] ?? 0), json_encode(['rows'=>count($exportRows)], JSON_UNESCAPED_UNICODE), $_SERVER['REMOTE_ADDR'] ?? null, substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255)]);
    $csv = [['Thời gian','Quản trị viên','ID quản trị','Hành động','Sản phẩm','Chi tiết']];
    foreach ($exportRows as $row) $csv[] = [$row['created_at'] ?? '', $row['admin_username'] ?? '', $row['admin_id'] ?? '', adminLogActionLabel((string)($row['action'] ?? '')), $row['product_title'] ?? $row['product_id'] ?? '', adminLogDetailsText($row['details'] ?? null)];
    streamAdminLogCsv($csv, 'admin-logs');
}

$logLoadError = false; $logs = []; $totalLogs = 0;
try { $logs = getAdminActionLogs($pdo, $filters); $totalLogs = countAdminActionLogs($pdo, $filters); } catch (Throwable $e) { $logLoadError = true; error_log('Admin logs unavailable: ' . $e->getMessage()); }
$totalPages = max(1, (int)ceil($totalLogs / 50));

include APP_PATH . '/View/admin/layouts/AdminHeader.php';
?>
<h1 class="admin-page-heading">Lịch sử quản trị</h1>
<link rel="stylesheet" href="<?= htmlspecialchars(assetUrl('assets/css/admin-logs.css'), ENT_QUOTES, 'UTF-8') ?>">

  <div class="space-y-4">
    <?php if ($invalidDateFilter): ?><p role="alert" class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">Ngày lọc không hợp lệ. Vui lòng nhập ngày có định dạng hợp lệ.</p><?php endif; ?>
    <?php if ($logLoadError): ?><div role="alert" class="rounded-lg border border-rose-300 bg-rose-50 p-3 text-sm text-rose-900">Không tải được nhật ký lúc này. <a class="underline" href="<?= BASE_URL ?>public/admin/index.php?page=admin_logs">Thử tải lại</a>.</div><?php endif; ?>
    <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm  ">
      <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
        <div>
          <p class="mt-1 text-sm text-gray-600 ">
            Theo dõi hoạt động quản trị và thay đổi trên sản phẩm, đơn hàng.
          </p>
        </div>
        <form method="get" class="flex flex-wrap items-end gap-2 text-xs md:justify-end">
          <input type="hidden" name="page" value="admin_logs">
          <input type="hidden" name="page_no" value="1">
          <div class="flex flex-col"><label for="admin_search">Tìm quản trị viên</label><input type="search" id="admin_search" name="admin_search" value="<?= htmlspecialchars($adminSearch, ENT_QUOTES, 'UTF-8') ?>" maxlength="100" placeholder="Tên hoặc email"></div>
          <div class="flex flex-col">
            <label for="admin_id" class="mb-1 text-[11px] text-gray-500 ">Mã quản trị viên</label>
            <input
              type="number"
              id="admin_id"
              name="admin_id"
              value="<?php echo $adminId ? htmlspecialchars((string)$adminId, ENT_QUOTES, 'UTF-8') : ''; ?>"
              class="px-2 py-1 text-xs border rounded-lg border-gray-200 focus:ring-1 focus:ring-indigo-500 focus:outline-none   "
              placeholder="VD: 1"
            >
          </div>
          <div class="flex flex-col">
            <label for="action" class="mb-1 text-[11px] text-gray-500 ">Mã hành động</label>
            <select id="action" name="action" class="px-2 py-1 text-xs border rounded-lg border-gray-200 focus:ring-1 focus:ring-indigo-500 focus:outline-none">
              <option value="">Tất cả hành động</option>
              <?php foreach ($actionTypes as $actionType): ?><option value="<?= htmlspecialchars($actionType, ENT_QUOTES, 'UTF-8') ?>" <?= $action === $actionType ? 'selected' : '' ?>><?= htmlspecialchars(adminLogActionLabel($actionType), ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="flex flex-col">
            <label for="product_id" class="mb-1 text-[11px] text-gray-500 ">Mã sản phẩm</label>
            <input
              type="number"
              id="product_id"
              name="product_id"
              value="<?php echo $productId ? htmlspecialchars((string)$productId, ENT_QUOTES, 'UTF-8') : ''; ?>"
              class="px-2 py-1 text-xs border rounded-lg border-gray-200 focus:ring-1 focus:ring-indigo-500 focus:outline-none   "
              placeholder="VD: 10"
            >
          </div>
          <div class="flex flex-col">
            <label for="from_date" class="mb-1 text-[11px] text-gray-500 ">Từ ngày</label>
            <input
              type="date"
              id="from_date"
              name="from_date"
              value="<?php echo htmlspecialchars($fromDate, ENT_QUOTES, 'UTF-8'); ?>"
              class="px-2 py-1 text-xs border rounded-lg border-gray-200 focus:ring-1 focus:ring-indigo-500 focus:outline-none   "
            >
          </div>
          <div class="flex flex-col">
            <label for="to_date" class="mb-1 text-[11px] text-gray-500 ">Đến ngày</label>
            <input
              type="date"
              id="to_date"
              name="to_date"
              value="<?php echo htmlspecialchars($toDate, ENT_QUOTES, 'UTF-8'); ?>"
              class="px-2 py-1 text-xs border rounded-lg border-gray-200 focus:ring-1 focus:ring-indigo-500 focus:outline-none   "
            >
          </div>
          <button
            type="submit"
            class="log-filter-button"
          >
            <i class="mr-1 fas fa-filter" aria-hidden="true"></i> Lọc
          </button>
        </form>
        <?php if ($canExportLogs): ?><form method="post" action="<?= BASE_URL ?>public/admin/index.php" class="mt-2"><input type="hidden" name="page" value="admin_logs"><input type="hidden" name="page_no" value="<?= $page ?>"><?php if ($adminId): ?><input type="hidden" name="admin_id" value="<?= (int)$adminId ?>"><?php endif; ?><input type="hidden" name="admin_search" value="<?= htmlspecialchars($adminSearch, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="action" value="<?= htmlspecialchars((string)$action, ENT_QUOTES, 'UTF-8') ?>"><?php if ($productId): ?><input type="hidden" name="product_id" value="<?= (int)$productId ?>"><?php endif; ?><input type="hidden" name="from_date" value="<?= htmlspecialchars($fromDate, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="to_date" value="<?= htmlspecialchars($toDate, ENT_QUOTES, 'UTF-8') ?>"><?= csrfField() ?><button type="submit" name="export_csv" value="1" class="log-export-button">Xuất CSV (tối đa 50 kết quả)</button></form><?php endif; ?>
      </div>
    </div>

    <div class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm  ">
      <?php if (empty($logs)): ?>
        <div class="log-empty">
          <?= $logLoadError ? 'Nhật ký tạm thời chưa thể hiển thị.' : 'Chưa có nhật ký thao tác nào khớp với bộ lọc hiện tại.' ?>
          <?php if (!$logLoadError && ($adminId || $adminSearch !== '' || $action !== '' || $productId || $fromDate !== '' || $toDate !== '')): ?> <a class="font-semibold underline" href="<?= BASE_URL ?>public/admin/index.php?page=admin_logs">Xóa bộ lọc</a><?php endif; ?>
        </div>
      <?php else: ?>
        <div class="overflow-x-auto">
          <table class="log-table min-w-full text-sm text-left text-gray-700 align-middle ">
            <thead class="text-xs font-semibold tracking-wide text-gray-500 uppercase bg-gray-50  ">
              <tr>
                <th class="px-4 py-3">Thời gian</th>
                <th class="px-4 py-3">Quản trị viên</th>
                <th class="px-4 py-3">Hành động</th>
                <th class="px-4 py-3">Mã sản phẩm</th>
                <th class="px-4 py-3">Chi tiết</th>
                <th class="px-4 py-3">IP</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 ">
              <?php foreach ($logs as $log): ?>
                <?php
                  $detailsPreview = '';
                  if (!empty($log['details'])) {
                      $decoded = json_decode($log['details'], true);
                      if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                          $pairs = [];
                          $detailsPreview = htmlspecialchars(adminLogDetailsText($log['details']), ENT_QUOTES, 'UTF-8');
                      } else {
                          $detailsPreview = htmlspecialchars(mb_strimwidth($log['details'], 0, 120, '...'), ENT_QUOTES, 'UTF-8');
                      }
                  }
                ?>
                <tr class="hover:bg-gray-50 ">
                  <td class="px-4 py-3 text-xs text-gray-500 whitespace-nowrap ">
                    <?php echo htmlspecialchars($log['created_at'], ENT_QUOTES, 'UTF-8'); ?>
                  </td>
                  <td class="px-4 py-3">
                    <div class="flex flex-col">
                      <span class="text-xs font-medium text-gray-900 ">
                        <?php echo htmlspecialchars(($log['admin_username'] ?? '') !== '' ? $log['admin_username'] : 'Quản trị viên', ENT_QUOTES, 'UTF-8'); ?>
                      </span>
                      <?php if (empty($log['admin_username'])): ?><span class="text-[11px] text-gray-500 ">Quản trị viên #<?= (int)$log['admin_id'] ?></span><?php else: ?>
                      <span class="text-[11px] text-gray-500 ">
                        ID: <?php echo (int)$log['admin_id']; ?>
                      </span>
                      <?php endif; ?>
                    </div>
                  </td>
                  <td class="px-4 py-3">
                    <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-indigo-50 text-indigo-700  ">
                      <?php echo htmlspecialchars(adminLogActionLabel((string)$log['action']), ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                  </td>
                  <td class="px-4 py-3">
                    <?php if (!empty($log['product_id'])): ?>
                      <a
                        href="<?php echo BASE_URL; ?>public/admin/index.php?page=products&product_id=<?php echo (int)$log['product_id']; ?>"
                        class="text-xs font-medium text-indigo-600 hover:underline "
                      >
                        #<?php echo (int)$log['product_id']; ?>
                      </a>
                    <?php else: ?>
                      <span class="text-xs text-gray-400">-</span>
                    <?php endif; ?>
                  </td>
                  <td class="px-4 py-3 text-xs text-gray-700 ">
                    <?php echo $detailsPreview !== '' ? $detailsPreview : '<span class="text-gray-400">-</span>'; ?>
                  </td>
                  <td class="px-4 py-3 text-[11px] text-gray-500 whitespace-nowrap ">
                    <?php echo htmlspecialchars(maskAdminLogIp($log['ip_address'] ?? null), ENT_QUOTES, 'UTF-8'); ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($totalPages > 1): ?><nav class="log-pagination" aria-label="Phân trang lịch sử"><span>Trang <?= $page ?> / <?= $totalPages ?> · <?= $totalLogs ?> mục</span><?php foreach (array_filter(['Trước' => $page > 1 ? $page - 1 : null, 'Sau' => $page < $totalPages ? $page + 1 : null]) as $label => $nextPage): ?><a href="?page=admin_logs&page_no=<?= $nextPage ?>&admin_search=<?= rawurlencode($adminSearch) ?>&admin_id=<?= (int)($adminId ?? 0) ?>&action=<?= rawurlencode($action) ?>&product_id=<?= (int)($productId ?? 0) ?>&from_date=<?= rawurlencode($fromDate) ?>&to_date=<?= rawurlencode($toDate) ?>"><?= $label ?></a><?php endforeach; ?></nav><?php endif; ?>
<?php include APP_PATH . '/View/admin/layouts/AdminFooter.php'; ?>
