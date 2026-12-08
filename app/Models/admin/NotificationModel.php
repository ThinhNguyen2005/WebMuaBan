<?php
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../Services/NotificationService.php';

/**
 * Class wrapper for DI Container & OOP callers alongside procedural backward-compatibility wrappers.
 */
class NotificationModel
{
    private PDO $pdo;
    private NotificationService $service;

    public function __construct(?PDO $pdo = null)
    {
        if ($pdo instanceof PDO) {
            $this->pdo = $pdo;
        } else {
            global $pdo;
            $this->pdo = $pdo instanceof PDO ? $pdo : Database::getInstance()->getConnection();
        }
        $this->service = new NotificationService($this->pdo);
    }

    public function create(array $data): bool
    {
        return $this->service->createNotification($data);
    }

    public function getForUser(int $userId, string $status = 'all', int $limit = 100): array
    {
        return $this->service->getUserNotifications($userId, $status, $limit);
    }

    public function countUnread(int $userId): int
    {
        return $this->service->countUnread($userId);
    }

    public function markRead(int $notificationId, int $userId, bool $isRead = true): bool
    {
        return $this->service->markRead($notificationId, $userId, $isRead);
    }

    public function markAllRead(int $userId): int
    {
        return $this->service->markAllRead($userId);
    }

    public function deleteForUser(int $notificationId, int $userId): bool
    {
        return $this->service->deleteForUser($notificationId, $userId);
    }

    public function deleteAllRead(int $userId): int
    {
        return $this->service->deleteAllReadForUser($userId);
    }
}

function createNotification($pdo, $data)
{
    return (new NotificationService($pdo))->createNotification((array) $data);
}

function getSentNotifications($pdo)
{
    try {
        $sql = "SELECT n.*, u.username
                FROM notifications n
                LEFT JOIN users u ON n.user_id = u.id
                WHERE n.type = 'admin'
                ORDER BY n.created_at DESC";
        $stmt = $pdo->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}

function deleteNotification($pdo, $id)
{
    try {
        $stmt = $pdo->prepare("DELETE FROM notifications WHERE id = :id");
        return $stmt->execute([':id' => (int) $id]);
    } catch (PDOException $e) {
        return false;
    }
}

function getAllUsers($pdo)
{
    try {
        $stmt = $pdo->query("SELECT id, username, email FROM users WHERE role != 'admin' ORDER BY username ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}

function markNotificationAsRead($pdo, $notificationId, $userId)
{
    return (new NotificationService($pdo))->markRead((int) $notificationId, (int) $userId, true);
}

function markNotificationAsUnread($pdo, $notificationId, $userId)
{
    return (new NotificationService($pdo))->markRead((int) $notificationId, (int) $userId, false);
}

function markAllAsRead($pdo, $userId)
{
    return (new NotificationService($pdo))->markAllRead((int) $userId);
}

function deleteNotificationForUser($pdo, $notificationId, $userId)
{
    return (new NotificationService($pdo))->deleteForUser((int) $notificationId, (int) $userId);
}

function deleteAllReadNotifications($pdo, $userId)
{
    return (new NotificationService($pdo))->deleteAllReadForUser((int) $userId);
}

function getNotificationsByStatus($pdo, $userId, $status = 'all')
{
    try {
        return (new NotificationService($pdo))->getUserNotifications((int) $userId, (string) $status);
    } catch (PDOException $e) {
        return [];
    }
}
