<?php
/**
 * Helper functions - Các hàm tiện ích dùng chung
 */

// Include other helper files
require_once(__DIR__ . '/Controllers/auth_helper.php');

/**
 * Get current user ID from session
 */
if (!function_exists('get_current_user_id')) {
    function get_current_user_id() {
        if (session_status() == PHP_SESSION_NONE) {
            session_start();
        }
        return $_SESSION["user_id"] ?? null;
    }
}

if (!function_exists('formatPrice')) {
    /**
     * Định dạng giá tiền
     */
    function formatPrice($price) {
        return number_format((float) $price, 0, ',', '.') . ' VNĐ';
    }
}

if (!function_exists('getConditionText')) {
    /**
     * Chuyển mã trạng thái sản phẩm thành text
     */
    function getConditionText($condition) {
        $conditions = [
            'new' => 'Mới',
            'like_new' => 'Như mới',
            'good' => 'Tốt',
            'fair' => 'Khá tốt',
            'poor' => 'Cũ'
        ];
        return $conditions[$condition] ?? 'Không xác định';
    }
}

if (!function_exists('getStatusText')) {
    /**
     * Chuyển mã trạng thái đơn hàng thành text
     */
    function getStatusText($status) {
        $statuses = [
            'pending' => 'Chờ xử lý',
            'confirmed' => 'Đã xác nhận',
            'shipping' => 'Đang giao hàng',
            'delivered' => 'Đã giao hàng',
            'cancelled' => 'Đã hủy',
            'expired' => 'Hết hạn giữ chỗ',
            'reconciliation_required' => 'Cần đối soát hoàn tiền',
            'success' => 'Thành công',
            'failed' => 'Thất bại',
            'paid' => 'Đã thanh toán',
            'unpaid' => 'Chưa thanh toán',
            'refunded' => 'Đã hoàn tiền'
        ];
        return $statuses[$status] ?? 'Không xác định';
    }
}

if (!function_exists('getStatusBadge')) {
    /**
     * Chuyển mã trạng thái đơn hàng thành class CSS của badge
     * Updated: Mapping to status-* classes with high contrast colors
     */
    function getStatusBadge($status) {
        $badges = [
            'pending' => 'status-pending',
            'confirmed' => 'status-confirmed',
            'shipping' => 'status-delivered',
            'delivered' => 'status-delivered',
            'cancelled' => 'status-cancelled',
            'expired' => 'status-cancelled',
            'reconciliation_required' => 'status-failed',
            'success' => 'status-delivered',
            'paid' => 'status-paid',
            'unpaid' => 'status-unpaid',
            'pending_payment' => 'status-pending-payment',
            'failed' => 'status-failed',
            'payment-failed' => 'status-payment-failed'
        ];
        return $badges[$status] ?? 'status-pending';
    }
}

/**
 * VNPAY helper functions
 */
if (!function_exists('log_vnpay_debug_data')) {
    function log_vnpay_debug_data($context, $data) {
        $log_data = [
            'timestamp' => date('Y-m-d H:i:s'),
            'context' => $context,
            'data' => $data
        ];
        error_log("VNPAY DEBUG [$context]: " . json_encode($log_data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }
}

if (!function_exists('get_vnpay_config_for_logging')) {
    function get_vnpay_config_for_logging() {
        global $vnp_TmnCode, $vnp_Url, $vnp_Returnurl;
        return [
            'vnp_TmnCode' => $vnp_TmnCode ?? 'NOT_SET',
            'vnp_Url' => $vnp_Url ?? 'NOT_SET', 
            'vnp_Returnurl' => $vnp_Returnurl ?? 'NOT_SET'
        ];
    }
}

/**
 * Update order status by order number
 */
if (!function_exists('updateOrderStatusByNumber')) {
    function updateOrderStatusByNumber($pdo, $order_number, $order_status, $payment_status, $transaction_no = null) {
        try {
            $sql = "UPDATE orders SET status = ?, payment_status = ?, updated_at = NOW()";
            $params = [$order_status, $payment_status];
            
            if ($transaction_no) {
                $sql .= ", vnpay_transaction_id = ?";
                $params[] = $transaction_no;
            }
            
            $sql .= " WHERE order_number = ?";
            $params[] = $order_number;
            
            $stmt = $pdo->prepare($sql);
            $result = $stmt->execute($params);
            
            if ($result && $stmt->rowCount() > 0) {
                error_log("Successfully updated order status for order_number: $order_number to $order_status/$payment_status");
                return true;
            } else {
                error_log("No rows affected when updating order status for order_number: $order_number");
                return false;
            }
        } catch (Exception $e) {
            error_log("Error updating order status: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('saveUploadedImage')) {
    /**
     * Validate and re-encode an uploaded image safely into a contained directory.
     *
     * @return array{filename:string,relative_path:string,full_path:string,mime:string}
     */
    function saveUploadedImage(array $file, string $targetRelativeDir, array $options = []): array {
        $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($err !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Tệp tải lên không hợp lệ hoặc bị lỗi.');
        }

        $tmpPath = $file['tmp_name'] ?? '';
        if (!is_string($tmpPath) || $tmpPath === '' || !is_uploaded_file($tmpPath)) {
            throw new InvalidArgumentException('Nguồn tệp tải lên không hợp lệ.');
        }

        $maxBytes = (int) ($options['max_bytes'] ?? (defined('MAX_UPLOAD_SIZE') ? MAX_UPLOAD_SIZE : 5242880));
        $size = (int) ($file['size'] ?? filesize($tmpPath));
        if ($size <= 0 || $size > $maxBytes) {
            throw new InvalidArgumentException('Dung lượng ảnh vượt quá giới hạn cho phép.');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmpPath);
        $mimeToExt = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/gif'  => 'gif',
            'image/webp' => 'webp',
        ];
        if (!is_string($mime) || !isset($mimeToExt[$mime])) {
            throw new InvalidArgumentException('Chỉ chấp nhận định dạng ảnh JPG, PNG, GIF hoặc WEBP hợp lệ.');
        }

        $imageInfo = @getimagesize($tmpPath);
        if ($imageInfo === false || empty($imageInfo[0]) || empty($imageInfo[1]) || $imageInfo[0] > 10000 || $imageInfo[1] > 10000) {
            throw new InvalidArgumentException('Nội dung ảnh không hợp lệ hoặc kích thước vượt ngưỡng.');
        }

        $srcImg = null;
        switch ($mime) {
            case 'image/jpeg':
                $srcImg = @imagecreatefromjpeg($tmpPath);
                break;
            case 'image/png':
                $srcImg = @imagecreatefrompng($tmpPath);
                break;
            case 'image/gif':
                $srcImg = @imagecreatefromgif($tmpPath);
                break;
            case 'image/webp':
                $srcImg = @imagecreatefromwebp($tmpPath);
                break;
        }
        if (!$srcImg) {
            throw new InvalidArgumentException('Không thể giải mã dữ liệu ảnh hợp lệ.');
        }

        $cleanRelDir = trim(str_replace('\\', '/', $targetRelativeDir), '/');
        $basePath = defined('BASE_PATH') ? BASE_PATH : realpath(__DIR__ . '/..');
        $uploadDir = rtrim(str_replace('\\', '/', $basePath), '/') . '/' . $cleanRelDir . '/';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
            imagedestroy($srcImg);
            throw new RuntimeException('Không thể khởi tạo thư mục lưu trữ ảnh.');
        }

        $prefix = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($options['prefix'] ?? 'img_'));
        $ext = $mimeToExt[$mime];
        $filename = $prefix . bin2hex(random_bytes(16)) . '.' . $ext;
        $destPath = $uploadDir . $filename;

        $saved = false;
        switch ($mime) {
            case 'image/jpeg':
                $saved = imagejpeg($srcImg, $destPath, 90);
                break;
            case 'image/png':
                imagealphablending($srcImg, false);
                imagesavealpha($srcImg, true);
                $saved = imagepng($srcImg, $destPath, 6);
                break;
            case 'image/gif':
                $saved = imagegif($srcImg, $destPath);
                break;
            case 'image/webp':
                imagealphablending($srcImg, false);
                imagesavealpha($srcImg, true);
                $saved = imagewebp($srcImg, $destPath, 90);
                break;
        }
        imagedestroy($srcImg);

        if (!$saved || !file_exists($destPath)) {
            throw new RuntimeException('Không thể lưu ảnh đã xử lý.');
        }
        @chmod($destPath, 0644);

        return [
            'filename' => $filename,
            'relative_path' => $cleanRelDir . '/' . $filename,
            'full_path' => $destPath,
            'mime' => $mime,
        ];
    }
}

if (!function_exists('resolveContainedPath')) {
    /**
     * Resolve a user-supplied relative path safely inside $allowedRoot.
     */
    function resolveContainedPath(string $userPath, string $allowedRoot): ?string {
        $clean = ltrim(str_replace('\\', '/', trim($userPath)), '/');
        if ($clean === '' || strpos($clean, "\0") !== false) {
            return null;
        }
        $basePrefix = defined('BASE_URL') ? ltrim(BASE_URL, '/') : '';
        if ($basePrefix !== '' && strpos($clean, $basePrefix) === 0) {
            $clean = substr($clean, strlen($basePrefix));
        }
        $realRoot = realpath($allowedRoot);
        $basePath = defined('BASE_PATH') ? BASE_PATH : realpath(__DIR__ . '/..');
        $candidate = rtrim((string) $basePath, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
        $realTarget = realpath($candidate);
        if ($realRoot === false || $realTarget === false || !is_file($realTarget)) {
            return null;
        }
        $rootCmp = rtrim(strtolower($realRoot), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (strpos(strtolower($realTarget), $rootCmp) !== 0) {
            return null;
        }
        return $realTarget;
    }
}

if (!function_exists('assetUrl')) {
    /**
     * Build cache-busted asset URL using filemtime() for files under public/.
     */
    function assetUrl(string $relativePath): string {
        $clean = ltrim(str_replace('\\', '/', $relativePath), '/');
        if (strpos($clean, 'public/') === 0) {
            $clean = substr($clean, strlen('public/'));
        }
        $baseUrl = defined('BASE_URL') ? BASE_URL : '/';
        $basePath = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__);
        $fullPath = rtrim($basePath, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
        $version = is_file($fullPath) ? (string) filemtime($fullPath) : '1';
        return $baseUrl . $clean . '?v=' . $version;
    }
}

if (!function_exists('slugifyVietnamese')) {
    /**
     * Transliterate Vietnamese diacritics cleanly into a URL-safe slug.
     */
    function slugifyVietnamese(string $text): string {
        $map = [
            'á' => 'a', 'à' => 'a', 'ả' => 'a', 'ã' => 'a', 'ạ' => 'a',
            'ă' => 'a', 'ắ' => 'a', 'ằ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a', 'ặ' => 'a',
            'â' => 'a', 'ấ' => 'a', 'ầ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ậ' => 'a',
            'Á' => 'a', 'À' => 'a', 'Ả' => 'a', 'Ã' => 'a', 'Ạ' => 'a',
            'Ă' => 'a', 'Ắ' => 'a', 'Ằ' => 'a', 'Ẳ' => 'a', 'Ẵ' => 'a', 'Ặ' => 'a',
            'Â' => 'a', 'Ấ' => 'a', 'Ầ' => 'a', 'Ẩ' => 'a', 'Ẫ' => 'a', 'Ậ' => 'a',
            'đ' => 'd', 'Đ' => 'd',
            'é' => 'e', 'è' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ẹ' => 'e',
            'ê' => 'e', 'ế' => 'e', 'ề' => 'e', 'ể' => 'e', 'ễ' => 'e', 'ệ' => 'e',
            'É' => 'e', 'È' => 'e', 'Ẻ' => 'e', 'Ẽ' => 'e', 'Ẹ' => 'e',
            'Ê' => 'e', 'Ế' => 'e', 'Ề' => 'e', 'Ể' => 'e', 'Ễ' => 'e', 'Ệ' => 'e',
            'í' => 'i', 'ì' => 'i', 'ỉ' => 'i', 'ĩ' => 'i', 'ị' => 'i',
            'Í' => 'i', 'Ì' => 'i', 'Ỉ' => 'i', 'Ĩ' => 'i', 'Ị' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ọ' => 'o',
            'ô' => 'o', 'ố' => 'o', 'ồ' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ộ' => 'o',
            'ơ' => 'o', 'ớ' => 'o', 'ờ' => 'o', 'ở' => 'o', 'ỡ' => 'o', 'ợ' => 'o',
            'Ó' => 'o', 'Ò' => 'o', 'Ỏ' => 'o', 'Õ' => 'o', 'Ọ' => 'o',
            'Ô' => 'o', 'Ố' => 'o', 'Ồ' => 'o', 'Ổ' => 'o', 'Ỗ' => 'o', 'Ộ' => 'o',
            'Ơ' => 'o', 'Ớ' => 'o', 'Ờ' => 'o', 'Ở' => 'o', 'Ỡ' => 'o', 'Ợ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ụ' => 'u',
            'ư' => 'u', 'ứ' => 'u', 'ừ' => 'u', 'ử' => 'u', 'ữ' => 'u', 'ự' => 'u',
            'Ú' => 'u', 'Ù' => 'u', 'Ủ' => 'u', 'Ũ' => 'u', 'Ụ' => 'u',
            'Ư' => 'u', 'Ứ' => 'u', 'Ừ' => 'u', 'Ử' => 'u', 'Ữ' => 'u', 'Ự' => 'u',
            'ý' => 'y', 'ỳ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y', 'ỵ' => 'y',
            'Ý' => 'y', 'Ỳ' => 'y', 'Ỷ' => 'y', 'Ỹ' => 'y', 'Ỵ' => 'y',
        ];
        $ascii = strtr($text, $map);
        $ascii = strtolower($ascii);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $ascii), '-');
        return $slug !== '' ? $slug : 'san-pham';
    }
}

if (!function_exists('deleteOrArchiveProduct')) {
    /**
     * Soft-delete a product when referenced by order_items to preserve order history,
     * or hard-delete unordered products cleanly.
     *
     * @return array{deleted:bool,mode:string}
     */
    function deleteOrArchiveProduct(PDO $pdo, int $productId, ?int $ownerUserId = null): array {
        if ($productId <= 0) {
            return ['deleted' => false, 'mode' => 'none'];
        }

        $ownerClause = $ownerUserId !== null ? ' AND user_id = ?' : '';
        $ownerParams = $ownerUserId !== null ? [$productId, $ownerUserId] : [$productId];

        $ownTx = !$pdo->inTransaction();
        if ($ownTx) {
            $pdo->beginTransaction();
        }
        try {
            $chk = $pdo->prepare("SELECT id FROM products WHERE id = ?{$ownerClause} FOR UPDATE");
            $chk->execute($ownerParams);
            if (!$chk->fetch(PDO::FETCH_ASSOC)) {
                if ($ownTx && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                return ['deleted' => false, 'mode' => 'none'];
            }

            $ordStmt = $pdo->prepare('SELECT COUNT(*) FROM order_items WHERE product_id = ?');
            $ordStmt->execute([$productId]);
            $hasOrders = (int) $ordStmt->fetchColumn() > 0;

            $pdo->prepare('DELETE FROM cart_items WHERE product_id = ?')->execute([$productId]);

            if ($hasOrders) {
                $upd = $pdo->prepare(
                    "UPDATE products
                     SET status = 'deleted', stock_quantity = 0, featured = 0, updated_at = NOW()
                     WHERE id = ?{$ownerClause}"
                );
                $ok = $upd->execute($ownerParams);
                $mode = 'soft';
            } else {
                $pdo->prepare('DELETE FROM product_images WHERE product_id = ?')->execute([$productId]);
                $del = $pdo->prepare("DELETE FROM products WHERE id = ?{$ownerClause}");
                $ok = $del->execute($ownerParams);
                $mode = 'hard';
            }

            if ($ownTx && $pdo->inTransaction()) {
                $pdo->commit();
            }

            if ($ok && class_exists('Database')) {
                try {
                    Database::getInstance()->clearCache();
                } catch (Throwable $e) {
                }
            }

            return ['deleted' => (bool) $ok, 'mode' => $mode];
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
