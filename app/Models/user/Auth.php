<?php
require_once(__DIR__ . '/../../../config/config.php');

class Auth {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;

        // Cleanup expired tokens occasionally (10% chance)
        if (rand(1, 10) === 1) {
            $this->cleanupExpiredTokens();
        }
    }


    /**
     * Đăng ký tài khoản mới
     */
    public function register($username, $email, $password, $full_name, $phone = null) {
        try {
            // Kiểm tra email và username đã tồn tại
            if ($this->isEmailExists($email)) {
                return ['success' => false, 'message' => 'Email đã được đăng ký.'];
            }

            if ($this->isUsernameExists($username)) {
                return ['success' => false, 'message' => 'Tên đăng nhập đã được sử dụng.'];
            }

            // Validate dữ liệu
            $validation = $this->validateUserData($username, $email, $password, $full_name);
            if (!$validation['valid']) {
                return ['success' => false, 'message' => $validation['message']];
            }

            // Mã hóa mật khẩu
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            // Tạo tài khoản
            $stmt = $this->pdo->prepare("
                INSERT INTO users (username, email, password, full_name, phone, status, created_at)
                VALUES (?, ?, ?, ?, ?, 'active', NOW())
            ");

            $result = $stmt->execute([$username, $email, $hashed_password, $full_name, $phone]);

            if ($result) {
                $user_id = $this->pdo->lastInsertId();
                $this->logActivity($user_id, 'register', 'User registered successfully');

                return [
                    'success' => true,
                    'message' => 'Đăng ký thành công!',
                    'user_id' => $user_id
                ];
            } else {
                return ['success' => false, 'message' => 'Có lỗi xảy ra khi tạo tài khoản.'];
            }

        } catch (PDOException $e) {
            error_log("Registration error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Có lỗi hệ thống. Vui lòng thử lại sau.'];
        }
    }

    /**
     * Đăng nhập
     */
    public function login($email, $password, $remember_me = false) {
        try {
            $identifier = strtolower(trim((string) $email));
            $ipStr = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');

            if ($ipStr !== '' && $ipStr !== 'unknown') {
                try {
                    $ipRlStmt = $this->pdo->prepare("
                        SELECT COUNT(*)
                        FROM rate_limits
                        WHERE action = 'login_failed'
                          AND ip_address = ?
                          AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)
                    ");
                    $ipRlStmt->execute([$ipStr]);
                    if ((int) $ipRlStmt->fetchColumn() >= 20) {
                        return ['success' => false, 'message' => 'Quá nhiều lần đăng nhập thất bại. Vui lòng thử lại sau.'];
                    }
                } catch (PDOException $rlEx) {
                    error_log("Login IP rate limit check error: " . $rlEx->getMessage());
                    return ['success' => false, 'message' => 'Hệ thống xác thực tạm thời gián đoạn. Vui lòng thử lại sau.'];
                }
            }

            if ($identifier !== '') {
                try {
                    $rlStmt = $this->pdo->prepare("
                        SELECT COUNT(*)
                        FROM rate_limits
                        WHERE action = 'login_failed'
                          AND identifier = ?
                          AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)
                    ");
                    $rlStmt->execute([$identifier]);
                    if ((int) $rlStmt->fetchColumn() >= 5) {
                        return ['success' => false, 'message' => 'Quá nhiều lần đăng nhập thất bại. Vui lòng thử lại sau.'];
                    }
                } catch (PDOException $rlEx) {
                    error_log("Login rate limit check error: " . $rlEx->getMessage());
                    return ['success' => false, 'message' => 'Hệ thống xác thực tạm thời gián đoạn. Vui lòng thử lại sau.'];
                }
            }

            $recordFailedAttempt = function () use ($identifier, $ipStr) {
                if ($identifier === '') {
                    return;
                }
                try {
                    $ins = $this->pdo->prepare("
                        INSERT INTO rate_limits (action, identifier, ip_address, created_at)
                        VALUES ('login_failed', ?, ?, NOW())
                    ");
                    $ins->execute([$identifier, $ipStr]);
                } catch (PDOException $rlInsEx) {
                    error_log("Login rate limit insert error: " . $rlInsEx->getMessage());
                }
            };

            $stmt = $this->pdo->prepare("
                SELECT *
                FROM users WHERE email = ?
            ");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                $recordFailedAttempt();
                $this->logActivity(null, 'login_failed', 'Failed login attempt');
                return ['success' => false, 'message' => 'Email hoặc mật khẩu không đúng.'];
            }

            if ($user['status'] !== 'active') {
                return ['success' => false, 'message' => 'Tài khoản của bạn đã bị vô hiệu hóa.'];
            }

            if (!password_verify($password, $user['password'])) {
                $recordFailedAttempt();
                $this->logActivity($user['id'], 'login_failed', 'Wrong password');
                return ['success' => false, 'message' => 'Email hoặc mật khẩu không đúng.'];
            }

            if ($identifier !== '') {
                try {
                    $clear = $this->pdo->prepare("DELETE FROM rate_limits WHERE action = 'login_failed' AND identifier = ?");
                    $clear->execute([$identifier]);
                } catch (PDOException $rlClrEx) {
                    error_log("Login rate limit clear error: " . $rlClrEx->getMessage());
                }
            }

            // Đăng nhập thành công
            $this->startUserSession($user);
            $this->updateLastLogin($user['id']);

            // Xử lý Remember Me
            if ($remember_me) {
                $this->setRememberMeToken($user['id']);
            }

            $this->logActivity($user['id'], 'login', 'User logged in successfully');

            return [
                'success' => true,
                'message' => 'Đăng nhập thành công!',
                'user' => [
                    'id' => $user['id'],
                    'email' => $user['email'],
                    'full_name' => $user['full_name'],
                    'username' => $user['username']
                ]
            ];

        } catch (PDOException $e) {
            error_log("Login error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Có lỗi hệ thống. Vui lòng thử lại sau.'];
        }
    }

    /**
     * Đăng xuất
     */
    public function logout() {
        $user_id = $_SESSION['user_id'] ?? null;

        if ($user_id) {
            $this->logActivity($user_id, 'logout', 'User logged out');
            $this->clearRememberMeToken($user_id);
        }

        // Xóa tất cả session
        $_SESSION = array();

        // Xóa session cookie
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }

        // Xóa remember me cookie
        if (isset($_COOKIE['remember_token'])) {
            setcookie('remember_token', '', time() - 3600, '/');
        }

        session_destroy();

        return ['success' => true, 'message' => 'Đăng xuất thành công!'];
    }

    /**
     * Kiểm tra xem người dùng đã đăng nhập chưa
     */
    public function isLoggedIn() {
        // Kiểm tra session trước
        if (isset($_SESSION['user_id']) && !empty($_SESSION['user_id'])) {
            error_log("User logged in via session: " . $_SESSION['user_id']);
            return true;
        }

        // Nếu không có session, kiểm tra Remember Me token
        if (isset($_COOKIE['remember_token']) && !empty($_COOKIE['remember_token'])) {
            error_log("Checking remember token: " . substr($_COOKIE['remember_token'], 0, 10) . "...");
            if ($this->checkRememberMeToken($_COOKIE['remember_token'])) {
                error_log("Remember token is valid, user logged in");
                return true;
            } else {
                error_log("Remember token is invalid");
            }
        } else {
            error_log("No remember token found in cookies");
        }

        return false;
    }

    /**
     * Lấy thông tin user hiện tại
     */
    public function getCurrentUser() {
        if (!$this->isLoggedIn()) {
            return null;
        }

        $user_id = $_SESSION['user_id'];
        try {
            $stmt = $this->pdo->prepare("
                SELECT id, username, email, full_name, phone, status, created_at, last_login
                FROM users WHERE id = ? AND status = 'active'
            ");
            $stmt->execute([$user_id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Get current user error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Đổi mật khẩu
     */
    public function changePassword($user_id, $old_password, $new_password) {
        try {
            // Lấy mật khẩu hiện tại
            $stmt = $this->pdo->prepare("SELECT password FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user || !password_verify($old_password, $user['password'])) {
                return ['success' => false, 'message' => 'Mật khẩu cũ không đúng.'];
            }

            // Validate mật khẩu mới
            if (strlen($new_password) < 6) {
                return ['success' => false, 'message' => 'Mật khẩu mới phải có ít nhất 6 ký tự.'];
            }

            // Cập nhật mật khẩu
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $this->pdo->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?");
            $result = $stmt->execute([$hashed_password, $user_id]);

            if ($result) {
                $this->logActivity($user_id, 'change_password', 'Password changed successfully');
                return ['success' => true, 'message' => 'Đổi mật khẩu thành công!'];
            } else {
                return ['success' => false, 'message' => 'Có lỗi xảy ra khi đổi mật khẩu.'];
            }

        } catch (PDOException $e) {
            error_log("Change password error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Có lỗi hệ thống. Vui lòng thử lại sau.'];
        }
    }

    /**
     * Cập nhật thông tin profile
     */
    public function updateProfile($user_id, $full_name, $phone = null, $address = null) {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE users SET full_name = ?, phone = ?, address = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $result = $stmt->execute([$full_name, $phone, $address, $user_id]);

            if ($result) {
                // Cập nhật session
                $_SESSION['user_name'] = $full_name;
                $this->logActivity($user_id, 'update_profile', 'Cập nhật thông tin cá nhân', [
                    'full_name' => $full_name,
                    'phone' => $phone ? 'updated' : null,
                    'address' => $address ? 'updated' : null
                ]);
                return ['success' => true, 'message' => 'Cập nhật thông tin thành công!'];
            } else {
                return ['success' => false, 'message' => 'Có lỗi xảy ra khi cập nhật thông tin.'];
            }

        } catch (PDOException $e) {
            error_log("Update profile error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Có lỗi hệ thống. Vui lòng thử lại sau.'];
        }
    }

    /**
     * Yêu cầu reset mật khẩu
     */
    public function requestPasswordReset($email) {
        try {
            $stmt = $this->pdo->prepare("SELECT id, full_name FROM users WHERE email = ? AND status = 'active'");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                return [
                    'success' => true,
                    'message' => 'Nếu email tồn tại trong hệ thống, hướng dẫn đặt lại mật khẩu đã được gửi. Vui lòng kiểm tra hộp thư của bạn.',
                    'email_sent' => false
                ];
            }

            // Tạo reset token (lưu bản băm SHA-256 trong DB, chỉ gửi token gốc qua email)
            $reset_token = bin2hex(random_bytes(32));
            $token_hash = hash('sha256', $reset_token);
            $expires_at = date('Y-m-d H:i:s', strtotime('+1 hour'));

            // Xóa token cũ của email này (nếu có)
            $stmt = $this->pdo->prepare("DELETE FROM password_resets WHERE email = ?");
            $stmt->execute([$email]);

            // Tạo token mới
            $stmt = $this->pdo->prepare("
                INSERT INTO password_resets (email, token, expires_at, created_at)
                VALUES (?, ?, ?, NOW())
            ");
            $stmt->execute([$email, $token_hash, $expires_at]);

            $this->logActivity($user['id'], 'password_reset_request', 'Password reset requested');

            // Gửi email reset password
            $email_sent = $this->sendPasswordResetEmail($email, $reset_token, $user['full_name']);

            return [
                'success' => true,
                'message' => 'Nếu email tồn tại trong hệ thống, hướng dẫn đặt lại mật khẩu đã được gửi. Vui lòng kiểm tra hộp thư của bạn.',
                'user_name' => $user['full_name'],
                'email_sent' => $email_sent
            ];

        } catch (PDOException $e) {
            error_log("Password reset request error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Có lỗi hệ thống. Vui lòng thử lại sau.'];
        }
    }

    /**
     * Kiểm tra token reset password có hợp lệ không
     */
    public function validateResetToken($token) {
        if (!is_string($token) || $token === '') {
            return ['success' => false, 'message' => 'Token không hợp lệ hoặc đã hết hạn.'];
        }
        try {
            $token_hash = hash('sha256', $token);
            $stmt = $this->pdo->prepare("
                SELECT pr.email, u.id, u.full_name
                FROM password_resets pr
                JOIN users u ON pr.email = u.email
                WHERE pr.token = ? AND pr.expires_at > NOW() AND u.status = 'active'
            ");
            $stmt->execute([$token_hash]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($result) {
                return [
                    'success' => true,
                    'email' => $result['email'],
                    'user_id' => $result['id'],
                    'user_name' => $result['full_name']
                ];
            }

            return ['success' => false, 'message' => 'Token không hợp lệ hoặc đã hết hạn.'];

        } catch (PDOException $e) {
            error_log("Validate reset token error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Có lỗi hệ thống. Vui lòng thử lại sau.'];
        }
    }

    /**
     * Reset mật khẩu với token
     */
    public function resetPassword($token, $new_password) {
        try {
            // Kiểm tra token
            $validation = $this->validateResetToken($token);
            if (!$validation['success']) {
                return $validation;
            }

            // Validate mật khẩu mới
            if (strlen($new_password) < 6) {
                return ['success' => false, 'message' => 'Mật khẩu mới phải có ít nhất 6 ký tự.'];
            }

            // Cập nhật mật khẩu
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $this->pdo->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE email = ?");
            $stmt->execute([$hashed_password, $validation['email']]);

            // Xóa token đã sử dụng
            $token_hash = hash('sha256', $token);
            $stmt = $this->pdo->prepare("DELETE FROM password_resets WHERE token = ?");
            $stmt->execute([$token_hash]);

            // Xóa tất cả remember tokens của user này để bắt buộc đăng nhập lại
            $stmt = $this->pdo->prepare("DELETE FROM remember_tokens WHERE user_id = ?");
            $stmt->execute([$validation['user_id']]);

            $this->logActivity($validation['user_id'], 'password_reset', 'Password reset successfully');

            return ['success' => true, 'message' => 'Đặt lại mật khẩu thành công! Vui lòng đăng nhập với mật khẩu mới.'];

        } catch (PDOException $e) {
            error_log("Password reset error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Có lỗi hệ thống. Vui lòng thử lại sau.'];
        }
    }

    /**
     * Gửi email reset password
     */
    private function sendPasswordResetEmail($email, $token, $user_name) {
        try {
            require_once(__DIR__ . '/../EmailService.php');
            $emailService = new EmailService();
            return (bool) $emailService->sendPasswordResetEmail($email, $user_name, $token);
        } catch (Exception $e) {
            error_log("Send password reset email error: " . $e->getMessage());
            return false;
        }
    }

    public function getUserById($user_id) {
        $stmt = $this->pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        return $stmt->fetch(\PDO::FETCH_ASSOC);
    }

    // =============== PRIVATE METHODS ===============

    private function isEmailExists($email) {
        $stmt = $this->pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        return $stmt->rowCount() > 0;
    }

    private function isUsernameExists($username) {
        $stmt = $this->pdo->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        return $stmt->rowCount() > 0;
    }

    private function validateUserData($username, $email, $password, $full_name) {
        if (strlen($username) < 3) {
            return ['valid' => false, 'message' => 'Tên đăng nhập phải có ít nhất 3 ký tự.'];
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['valid' => false, 'message' => 'Email không hợp lệ.'];
        }

        if (strlen($password) < 8) {
            return ['valid' => false, 'message' => 'Mật khẩu phải có ít nhất 8 ký tự.'];
        }

        if (strlen($full_name) < 2) {
            return ['valid' => false, 'message' => 'Họ tên phải có ít nhất 2 ký tự.'];
        }

        return ['valid' => true];
    }

    private function startUserSession($user) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_name'] = $user['full_name'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['user_role'] = $user['role'] ?? 'user';
        $_SESSION['user_phone'] = $user['phone'] ?? '';
        $_SESSION['user_address'] = $user['address'] ?? '';
        $_SESSION['login_time'] = time();
        $_SESSION['last_regeneration'] = time();
    }

    private function updateLastLogin($user_id) {
        try {
            $stmt = $this->pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
            $stmt->execute([$user_id]);
        } catch (PDOException $e) {
            error_log("Update last login error: " . $e->getMessage());
        }
    }

    private function setRememberMeToken($user_id) {
        $token = bin2hex(random_bytes(32));
        $expires_at = date('Y-m-d H:i:s', strtotime('+30 days'));

        try {
            // Log for debugging
            error_log("Setting remember token for user_id: $user_id");

            // Sử dụng REPLACE INTO để thay thế token cũ nếu có
            $stmt = $this->pdo->prepare("
                REPLACE INTO remember_tokens (user_id, token, expires_at, created_at)
                VALUES (?, ?, ?, NOW())
            ");
            $hashed_token = hash('sha256', $token);
            $stmt->execute([$user_id, $hashed_token, $expires_at]);

            // Set cookie với các tham số bảo mật
            $isSecure = function_exists('isHttpsRequest') ? isHttpsRequest() : false;
            $cookie_result = setcookie('remember_token', $token, [
                'expires' => time() + (30 * 24 * 60 * 60),
                'path' => '/',
                'domain' => '',
                'secure' => $isSecure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);

            error_log("Remember token set - Database: " . ($stmt->rowCount() > 0 ? 'Success' : 'Failed') . ", Cookie: " . ($cookie_result ? 'Success' : 'Failed'));

        } catch (PDOException $e) {
            error_log("Remember me token error: " . $e->getMessage());
        }
    }

    private function checkRememberMeToken($token) {
        try {
            $hashed_token = hash('sha256', $token);
            $stmt = $this->pdo->prepare("
                SELECT rt.user_id, u.id, u.email, u.full_name, u.username, u.role, u.phone, u.address, u.status
                FROM remember_tokens rt
                JOIN users u ON rt.user_id = u.id
                WHERE rt.token = ? AND rt.expires_at > NOW() AND u.status = 'active'
            ");
            $stmt->execute([$hashed_token]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($result) {
                // Khởi tạo session cho user
                $this->startUserSession($result);
                $this->updateLastLogin($result['user_id']);

                // Log activity
                $this->logActivity($result['user_id'], 'auto_login', 'Auto-login via remember token');

                return true;
            } else {
                // Token không hợp lệ hoặc hết hạn, xóa cookie
                if (isset($_COOKIE['remember_token'])) {
                    setcookie('remember_token', '', time() - 3600, '/');
                }
            }

        } catch (PDOException $e) {
            error_log("Check remember token error: " . $e->getMessage());
        }

        return false;
    }

    private function cleanupExpiredTokens() {
        try {
            $stmt = $this->pdo->prepare("DELETE FROM remember_tokens WHERE expires_at < NOW()");
            $stmt->execute();
        } catch (PDOException $e) {
            error_log("Cleanup expired tokens error: " . $e->getMessage());
        }
    }

    private function clearRememberMeToken($user_id) {
        try {
            $stmt = $this->pdo->prepare("DELETE FROM remember_tokens WHERE user_id = ?");
            $stmt->execute([$user_id]);
        } catch (PDOException $e) {
            error_log("Clear remember token error: " . $e->getMessage());
        }
    }

    private function logActivity($user_id, $action, $description = '', array $details = []) {
        // Sử dụng hàm log_user_action từ auth_helper.php
        if (function_exists('log_user_action')) {
            log_user_action($this->pdo, $user_id, $action, $description, $details);
        } else {
            // Fallback nếu hàm chưa được load
            try {
                $stmt = $this->pdo->prepare("
                    INSERT INTO user_logs (user_id, action, description, details, ip_address, user_agent)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $detailsJson = !empty($details) ? json_encode($details, JSON_UNESCAPED_UNICODE) : null;
                $stmt->execute([
                    $user_id,
                    $action,
                    $description,
                    $detailsJson,
                    $_SERVER['REMOTE_ADDR'] ?? null,
                    $_SERVER['HTTP_USER_AGENT'] ?? null
                ]);
            } catch (PDOException $e) {
                error_log("Log activity error: " . $e->getMessage());
            }
        }
    }
}

// =============== HELPER FUNCTIONS ===============

/**
 * Helper functions đã được chuyển sang auth_helper.php
 */

/**
 * Kiểm tra đăng nhập và redirect nếu cần
 */
if (!function_exists('requireLogin')) {
    function requireLogin($redirect_url = null) {
        global $pdo;
        $auth = new Auth($pdo);

        if (!$auth->isLoggedIn()) {
            if ($redirect_url) {
                $_SESSION['login_redirect_url'] = $redirect_url;
            }
            header('Location: ' . BASE_URL . 'admin/login');
            exit();
        }

        return $auth->getCurrentUser();
    }
}

/**
 * Kiểm tra quyền admin
 */
if (!function_exists('requireAdmin')) {
    function requireAdmin() {
        $user = requireLogin();

        if (!$user || $user['role'] !== 'admin') {
            header('Location: ' . BASE_URL . 'public/index.php');
            exit();
        }

        return $user;
    }
}

/**
 * Escape output để tránh XSS
 */
if (!function_exists('e')) {
    function e($string) {
        return htmlspecialchars((string) ($string ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/**
 * Generate CSRF token
 */
if (!function_exists('generateCSRFToken')) {
    function generateCSRFToken() {
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

/**
 * Validate CSRF token
 */
if (!function_exists('validateCSRFToken')) {
    function validateCSRFToken($token) {
        return is_string($token)
            && $token !== ''
            && isset($_SESSION['csrf_token'])
            && is_string($_SESSION['csrf_token'])
            && hash_equals($_SESSION['csrf_token'], $token);
    }
}
