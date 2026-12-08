<?php
require_once '../../../config/config.php';
require_once '../../Controllers/auth_helper.php';
require_once '../../helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("Method Not Allowed");
}

if (!isLoggedIn() || empty($_SESSION['user_id'])) {
    http_response_code(401);
    exit("Bạn cần đăng nhập để cập nhật hồ sơ");
}

requirePostAndCsrf(false);

$user_id = (int) $_SESSION['user_id'];

// 1. Handle Text Data
$username = trim((string) ($_POST['user_name'] ?? ''));
$full_name = trim((string) ($_POST['user_full_name'] ?? ''));
$email = trim((string) ($_POST['user_email'] ?? ''));
$phone = trim((string) ($_POST['user_phone'] ?? ''));
$address = trim((string) ($_POST['user_address'] ?? ''));

if ($username === '' || $full_name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    exit("Thông tin hồ sơ không hợp lệ");
}

// 2. Handle Avatar Upload securely
$avatarPath = null;
if (isset($_FILES['avatar']) && ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    try {
        $stored = saveUploadedImage($_FILES['avatar'], 'public/assets/uploads/avatars', [
            'prefix' => 'avatar_' . $user_id . '_',
        ]);
        $avatarPath = BASE_URL . $stored['relative_path'];
    } catch (Throwable $e) {
        error_log('ProfileUserController avatar upload error: ' . $e->getMessage());
        http_response_code(400);
        exit('Ảnh đại diện không hợp lệ hoặc vượt quá dung lượng cho phép');
    }
}

// 3. Prepare SQL (strictly scoped to authenticated session user)
$sql = "UPDATE users SET 
    username = ?, 
    full_name = ?, 
    email = ?, 
    phone = ?, 
    address = ?";

$params = [$username, $full_name, $email, $phone, $address];

if ($avatarPath) {
    $sql .= ", avatar = ?";
    $params[] = $avatarPath;
}

$sql .= " WHERE id = ?";
$params[] = $user_id;

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $_SESSION['user_name'] = $username;
    $_SESSION['user_full_name'] = $full_name;
    $_SESSION['user_email'] = $email;
    $_SESSION['user_phone'] = $phone;
    $_SESSION['user_address'] = $address;

    if ($avatarPath) {
        $_SESSION['user_avatar'] = $avatarPath;
    }

    echo "success";
} catch (PDOException $e) {
    error_log("Profile update error for user {$user_id}: " . $e->getMessage());
    http_response_code(500);
    echo "Lỗi cập nhật hồ sơ, vui lòng thử lại sau.";
}
?>