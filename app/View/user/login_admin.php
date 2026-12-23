<?php
// Sử dụng đường dẫn tuyệt đối thay vì tương đối để tránh lỗi khi được gọi từ router
$config_path = __DIR__ . '/../../../config/config.php';
require_once($config_path);
require_once(__DIR__ . '/../../Controllers/auth_helper.php');

// Nếu đã đăng nhập thì chuyển về trang chủ hoặc admin
if (isset($_SESSION['user_id'])) {
    $alreadyAdmin = ($_SESSION['user_role'] ?? '') === 'admin';
    header('Location: ' . BASE_URL . ($alreadyAdmin ? 'admin' : ''));
    exit();
}

$auth = new Auth($pdo);
$error_message = '';
$success_message = '';

// Hiển thị thông báo logout thành công
if (isset($_GET['logout']) && $_GET['logout'] == 'success') {
    $success_message = 'Đăng xuất thành công!';
}

if (isset($_SESSION['logout_message'])) {
    $success_message = $_SESSION['logout_message'];
    unset($_SESSION['logout_message']);
}

// Xử lý đăng nhập quản trị
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    requirePostAndCsrf(false);
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember_me = isset($_POST['remember_me']);
    
    if (!empty($email) && !empty($password)) {
        $result = $auth->login($email, $password, $remember_me);
        
        if ($result['success']) {
            // Xác minh vai trò admin trực tiếp từ DB
            $uid = (int) ($_SESSION['user_id'] ?? 0);
            $roleStmt = $pdo->prepare("SELECT role, status FROM users WHERE id = ? LIMIT 1");
            $roleStmt->execute([$uid]);
            $roleRow = $roleStmt->fetch(PDO::FETCH_ASSOC);

            if (!$roleRow || $roleRow['role'] !== 'admin' || $roleRow['status'] !== 'active') {
                $auth->logout();
                if (session_status() === PHP_SESSION_NONE) {
                    session_start();
                }
                $error_message = 'Tài khoản không có quyền truy cập trang quản trị.';
            } else {
                $redirect_url = BASE_URL . 'admin';
                if (isset($_SESSION['login_redirect_url'])) {
                    $redirect_url = sanitizeLocalRedirect((string) $_SESSION['login_redirect_url'], BASE_URL . 'admin');
                    unset($_SESSION['login_redirect_url']);
                } elseif (isset($_GET['redirect'])) {
                    $redirect_url = sanitizeLocalRedirect((string) $_GET['redirect'], BASE_URL . 'admin');
                }

                header('Location: ' . $redirect_url);
                exit();
            }
        } else {
            $error_message = $result['message'];
        }
    } else {
        $error_message = 'Vui lòng nhập đầy đủ thông tin.';
    }
}
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <?php if (function_exists('csrfMetaTag')) echo csrfMetaTag(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars(assetUrl('assets/images/favicon.svg'), ENT_QUOTES, 'UTF-8') ?>">
    <title>Đăng nhập quản trị · WebMuaBan</title>
    <link rel="stylesheet" href="<?= htmlspecialchars(BASE_URL, ENT_QUOTES, 'UTF-8') ?>public/assets/css/auth-editorial.css?v=<?= (int) @filemtime(__DIR__ . '/../../../public/assets/css/auth-editorial.css') ?>">
</head>
<body class="admin-auth">
    <main class="login-container" aria-labelledby="admin-login-title">
        <section class="login-form-wrapper">
            <a class="auth-close" href="<?= htmlspecialchars(BASE_URL, ENT_QUOTES, 'UTF-8') ?>" aria-label="Về cửa hàng">×</a>
            <a class="brand-logo" href="<?= htmlspecialchars(BASE_URL, ENT_QUOTES, 'UTF-8') ?>">WebMuaBan</a>
            <header class="form-header">
                <p class="admin-kicker">Khu vực quản trị</p>
                <h1 id="admin-login-title">Chào mừng trở lại</h1>
                <p>Đăng nhập để quản lý danh mục và đơn hàng.</p>
            </header>
            <?php if ($success_message): ?><div class="admin-auth-status is-success" role="status"><?= htmlspecialchars($success_message, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
            <?php if ($error_message): ?><div class="admin-auth-status is-error" role="alert"><?= htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
            <form method="post" class="admin-auth-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCSRFToken(), ENT_QUOTES, 'UTF-8') ?>">
                <div class="form-group">
                    <label class="form-label" for="email">Email</label>
                    <input class="form-control" type="email" id="email" name="email" value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>" autocomplete="username" inputmode="email" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="password">Mật khẩu</label>
                    <div class="password-wrapper">
                        <input class="form-control" type="password" id="password" name="password" autocomplete="current-password" required>
                        <button type="button" class="toggle-password" id="admin-toggle-password" aria-label="Hiện mật khẩu" aria-pressed="false" aria-controls="password">
                            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>
                <label class="admin-remember"><input type="checkbox" id="remember_me" name="remember_me"><span>Ghi nhớ đăng nhập</span></label>
                <button type="submit" class="btn-primary-custom">Đăng nhập</button>
            </form>
            <nav class="admin-auth-links" aria-label="Liên kết hỗ trợ">
                <a href="<?= htmlspecialchars(BASE_URL, ENT_QUOTES, 'UTF-8') ?>">Trở về cửa hàng WebMuaBan</a>
            </nav>
        </section>
    </main>
    <script>
    (() => { const input=document.getElementById('password'),button=document.getElementById('admin-toggle-password');button.addEventListener('click',()=>{const show=input.type==='password';input.type=show?'text':'password';button.setAttribute('aria-pressed',String(show));button.setAttribute('aria-label',show?'Ẩn mật khẩu':'Hiện mật khẩu');}); })();
    </script>
</body>
</html>
