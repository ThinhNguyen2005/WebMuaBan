<?php

/**
 * Identity verification & linking boundary for Firebase Google Authentication.
 */
final class FirebaseAuthService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Authenticate or link a verified Firebase identity token payload.
     *
     * @param array<string,mixed> $claims Supported keys: sub, email, email_verified, name, sign_in_provider
     * @return array{success:bool,http_code:int,message:string,user?:array<string,mixed>}
     */
    public function authenticateClaims(array $claims, ?int $activeSessionUserId = null, bool $explicitLink = false): array
    {
        $firebaseUid = trim((string) ($claims['sub'] ?? ''));
        $email = filter_var(trim((string) ($claims['email'] ?? '')), FILTER_VALIDATE_EMAIL);
        $emailVerified = ($claims['email_verified'] ?? false) === true;
        $provider = trim((string) ($claims['sign_in_provider'] ?? ''));
        $fullName = trim((string) ($claims['name'] ?? ''));

        if ($firebaseUid === '' || $email === false) {
            return [
                'success' => false,
                'http_code' => 400,
                'message' => 'Thông tin danh tính từ Google không đầy đủ.',
            ];
        }

        if (!$emailVerified) {
            return [
                'success' => false,
                'http_code' => 403,
                'message' => 'Email tài khoản Google chưa được xác minh.',
            ];
        }

        if ($provider !== '' && $provider !== 'google.com') {
            return [
                'success' => false,
                'http_code' => 403,
                'message' => 'Phương thức đăng nhập Firebase không được phép.',
            ];
        }

        // 1. Primary lookup by immutable Firebase UID
        $stmtUid = $this->pdo->prepare('SELECT * FROM users WHERE firebase_uid = ? LIMIT 1');
        $stmtUid->execute([$firebaseUid]);
        $userByUid = $stmtUid->fetch(PDO::FETCH_ASSOC);

        if ($userByUid) {
            if (($userByUid['role'] ?? 'user') === 'admin') {
                return [
                    'success' => false,
                    'http_code' => 403,
                    'message' => 'Tài khoản quản trị không được phép đăng nhập qua Google.',
                ];
            }
            if (($userByUid['status'] ?? '') !== 'active') {
                return [
                    'success' => false,
                    'http_code' => 403,
                    'message' => 'Tài khoản đã bị khóa.',
                ];
            }
            return [
                'success' => true,
                'http_code' => 200,
                'message' => 'Đăng nhập bằng Google thành công!',
                'user' => $userByUid,
            ];
        }

        // 2. Check existing password/legacy user owning this email
        $stmtEmail = $this->pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $stmtEmail->execute([$email]);
        $existingByEmail = $stmtEmail->fetch(PDO::FETCH_ASSOC);

        if ($existingByEmail) {
            if (($existingByEmail['role'] ?? 'user') === 'admin') {
                return [
                    'success' => false,
                    'http_code' => 403,
                    'message' => 'Tài khoản quản trị không hỗ trợ liên kết Google.',
                ];
            }

            $canExplicitLink = $explicitLink
                && $activeSessionUserId !== null
                && (int) $existingByEmail['id'] === $activeSessionUserId
                && empty($existingByEmail['firebase_uid'])
                && ($existingByEmail['status'] ?? '') === 'active';

            if ($canExplicitLink) {
                $linkStmt = $this->pdo->prepare(
                    "UPDATE users
                     SET firebase_uid = ?, email_verified_at = COALESCE(email_verified_at, NOW()), updated_at = NOW()
                     WHERE id = ? AND firebase_uid IS NULL AND role = 'user' AND status = 'active'"
                );
                $linkStmt->execute([$firebaseUid, (int) $existingByEmail['id']]);
                if ($linkStmt->rowCount() === 1) {
                    $existingByEmail['firebase_uid'] = $firebaseUid;
                    return [
                        'success' => true,
                        'http_code' => 200,
                        'message' => 'Liên kết tài khoản Google thành công!',
                        'user' => $existingByEmail,
                    ];
                }
            }

            return [
                'success' => false,
                'http_code' => 409,
                'message' => 'Email này đã được đăng ký bằng mật khẩu. Vui lòng đăng nhập bằng mật khẩu trước để liên kết tài khoản Google.',
            ];
        }

        // 3. Create new verified Google user
        $localPart = preg_replace('/[^a-zA-Z0-9_]/', '', explode('@', $email)[0]) ?: 'user';
        $username = substr($localPart, 0, 36) . '_' . bin2hex(random_bytes(3));
        $displayName = $fullName !== '' ? substr($fullName, 0, 100) : $username;
        $randomPasswordHash = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);

        $insertStmt = $this->pdo->prepare(
            "INSERT INTO users (username, email, password, full_name, role, status, email_verified_at, firebase_uid, created_at)
             VALUES (?, ?, ?, ?, 'user', 'active', NOW(), ?, NOW())"
        );
        $insertStmt->execute([$username, $email, $randomPasswordHash, $displayName, $firebaseUid]);
        $newId = (int) $this->pdo->lastInsertId();

        $fetchNew = $this->pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $fetchNew->execute([$newId]);
        $newUser = $fetchNew->fetch(PDO::FETCH_ASSOC);

        if (!$newUser) {
            return [
                'success' => false,
                'http_code' => 500,
                'message' => 'Không thể khởi tạo tài khoản Google.',
            ];
        }

        return [
            'success' => true,
            'http_code' => 200,
            'message' => 'Đăng nhập bằng Google thành công!',
            'user' => $newUser,
        ];
    }
}
