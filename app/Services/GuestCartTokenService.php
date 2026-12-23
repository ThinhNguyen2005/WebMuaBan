<?php
declare(strict_types=1);

/**
 * Single source of truth for anonymous guest cart cookie tokens.
 * Raw 64-hex tokens live exclusively in an HttpOnly cookie; the database
 * stores only the SHA-256 hex digest in carts.guest_token (CHAR(64) UNIQUE).
 */
final class GuestCartTokenService
{
    public const COOKIE_NAME = 'guest_cart_token';
    public const TTL_SECONDS = 2592000; // 30 days

    /**
     * Read and validate the raw 64-hex cookie token without mutating cookies or DB.
     */
    public static function readRawCookieToken(): ?string
    {
        $raw = $_COOKIE[self::COOKIE_NAME] ?? null;
        if (!is_string($raw) || !preg_match('/^[a-f0-9]{64}$/', $raw)) {
            return null;
        }
        return $raw;
    }

    /**
     * Hash a validated raw 64-hex guest token using SHA-256.
     */
    public static function hashToken(string $rawToken): string
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
            throw new InvalidArgumentException('Invalid guest cart token format.');
        }
        return hash('sha256', $rawToken);
    }

    /**
     * Return the SHA-256 token hash if a valid cookie is present, or null.
     * MUST NOT set a cookie or touch the database on passive reads.
     */
    public static function readHashedToken(): ?string
    {
        $raw = self::readRawCookieToken();
        return $raw === null ? null : hash('sha256', $raw);
    }

    /**
     * Reuse a valid guest cookie (refreshing sliding TTL) or issue a new one.
     * Synchronizes $_COOKIE for same-request consistency and returns the SHA-256 hash.
     */
    public static function getOrIssueHashedToken(): string
    {
        $raw = self::readRawCookieToken();
        if ($raw === null) {
            $raw = bin2hex(random_bytes(32));
        }

        self::setTokenCookie($raw);
        $_COOKIE[self::COOKIE_NAME] = $raw;

        return hash('sha256', $raw);
    }

    private static function setTokenCookie(string $rawToken): void
    {
        if (headers_sent()) {
            return;
        }

        $secure = function_exists('isHttpsRequest') ? isHttpsRequest() : false;
        setcookie(self::COOKIE_NAME, $rawToken, [
            'expires' => time() + self::TTL_SECONDS,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
