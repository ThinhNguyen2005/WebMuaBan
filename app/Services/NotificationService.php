<?php

/**
 * Domain service handling personal & broadcast notifications (via notification_reads)
 * and atomic InnoDB notification queue dispatching.
 */
final class NotificationService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function createNotification(array $data): bool
    {
        $title = trim((string) ($data['title'] ?? ''));
        $message = trim((string) ($data['message'] ?? ''));
        if ($message === '') {
            return false;
        }
        $userId = isset($data['user_id']) && (int) $data['user_id'] > 0 ? (int) $data['user_id'] : null;
        $type = trim((string) ($data['type'] ?? 'admin'));

        try {
            $stmt = $this->pdo->prepare(
                "INSERT INTO notifications (user_id, title, message, type, is_read)
                 VALUES (:user_id, :title, :message, :type, 0)"
            );
            return (bool) $stmt->execute([
                ':user_id' => $userId,
                ':title' => $title !== '' ? $title : 'Thông báo',
                ':message' => $message,
                ':type' => $type !== '' ? $type : 'admin',
            ]);
        } catch (PDOException $e) {
            error_log('NotificationService::createNotification error: ' . $e->getMessage());
            return false;
        }
    }

    public function getUserNotifications(int $userId, string $status = 'all', int $limit = 100): array
    {
        if ($userId <= 0) {
            return [];
        }
        $limit = max(1, min(200, $limit));

        $whereRead = '';
        if ($status === 'unread') {
            $whereRead = ' AND (CASE WHEN n.user_id IS NULL THEN COALESCE(nr.is_read, 0) ELSE n.is_read END) = 0';
        } elseif ($status === 'read') {
            $whereRead = ' AND (CASE WHEN n.user_id IS NULL THEN COALESCE(nr.is_read, 0) ELSE n.is_read END) = 1';
        }

        $sql = "SELECT n.id, n.user_id, n.title, n.message, n.type, n.created_at,
                       (CASE WHEN n.user_id IS NULL THEN COALESCE(nr.is_read, 0) ELSE n.is_read END) AS is_read
                FROM notifications n
                LEFT JOIN notification_reads nr
                    ON nr.notification_id = n.id AND nr.user_id = :nr_uid
                WHERE (n.user_id = :n_uid OR n.user_id IS NULL)
                  AND COALESCE(nr.is_deleted, 0) = 0
                  {$whereRead}
                ORDER BY n.created_at DESC
                LIMIT :lim";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':nr_uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':n_uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countUnread(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }
        $sql = "SELECT COUNT(*)
                FROM notifications n
                LEFT JOIN notification_reads nr
                    ON nr.notification_id = n.id AND nr.user_id = :nr_uid
                WHERE (n.user_id = :n_uid OR n.user_id IS NULL)
                  AND COALESCE(nr.is_deleted, 0) = 0
                  AND (CASE WHEN n.user_id IS NULL THEN COALESCE(nr.is_read, 0) ELSE n.is_read END) = 0";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':nr_uid' => $userId, ':n_uid' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    public function markRead(int $notificationId, int $userId, bool $isRead = true): bool
    {
        if ($notificationId <= 0 || $userId <= 0) {
            return false;
        }
        $stmt = $this->pdo->prepare('SELECT id, user_id FROM notifications WHERE id = ? LIMIT 1');
        $stmt->execute([$notificationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return false;
        }

        $readVal = $isRead ? 1 : 0;
        if ($row['user_id'] === null) {
            $upsert = $this->pdo->prepare(
                "INSERT INTO notification_reads (notification_id, user_id, is_read, is_deleted, read_at)
                 VALUES (?, ?, ?, 0, NOW())
                 ON DUPLICATE KEY UPDATE is_read = VALUES(is_read), read_at = NOW()"
            );
            return $upsert->execute([$notificationId, $userId, $readVal]);
        }

        if ((int) $row['user_id'] !== $userId) {
            return false;
        }

        $upd = $this->pdo->prepare('UPDATE notifications SET is_read = ? WHERE id = ? AND user_id = ?');
        return $upd->execute([$readVal, $notificationId, $userId]);
    }

    public function markAllRead(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }
        $upd = $this->pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0');
        $upd->execute([$userId]);
        $affected = $upd->rowCount();

        $broadcastUpsert = $this->pdo->prepare(
            "INSERT INTO notification_reads (notification_id, user_id, is_read, is_deleted, read_at)
             SELECT n.id, :uid1, 1, 0, NOW()
             FROM notifications n
             LEFT JOIN notification_reads nr ON nr.notification_id = n.id AND nr.user_id = :uid2
             WHERE n.user_id IS NULL
               AND COALESCE(nr.is_deleted, 0) = 0
               AND COALESCE(nr.is_read, 0) = 0
             ON DUPLICATE KEY UPDATE is_read = 1, read_at = NOW()"
        );
        $broadcastUpsert->execute([':uid1' => $userId, ':uid2' => $userId]);
        $affected += $broadcastUpsert->rowCount();

        return $affected;
    }

    public function deleteForUser(int $notificationId, int $userId): bool
    {
        if ($notificationId <= 0 || $userId <= 0) {
            return false;
        }
        $stmt = $this->pdo->prepare('SELECT id, user_id FROM notifications WHERE id = ? LIMIT 1');
        $stmt->execute([$notificationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return false;
        }

        if ($row['user_id'] === null) {
            $upsert = $this->pdo->prepare(
                "INSERT INTO notification_reads (notification_id, user_id, is_read, is_deleted, read_at)
                 VALUES (?, ?, 1, 1, NOW())
                 ON DUPLICATE KEY UPDATE is_deleted = 1, is_read = 1, read_at = NOW()"
            );
            return $upsert->execute([$notificationId, $userId]);
        }

        if ((int) $row['user_id'] !== $userId) {
            return false;
        }

        $del = $this->pdo->prepare('DELETE FROM notifications WHERE id = ? AND user_id = ?');
        return $del->execute([$notificationId, $userId]);
    }

    public function deleteAllReadForUser(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }
        $del = $this->pdo->prepare('DELETE FROM notifications WHERE user_id = ? AND is_read = 1');
        $del->execute([$userId]);
        $count = $del->rowCount();

        $markBroadcastDeleted = $this->pdo->prepare(
            "UPDATE notification_reads
             SET is_deleted = 1
             WHERE user_id = ? AND is_read = 1 AND is_deleted = 0"
        );
        $markBroadcastDeleted->execute([$userId]);
        $count += $markBroadcastDeleted->rowCount();

        return $count;
    }

    public function dispatchPendingQueue(int $limit = 50): int
    {
        $limit = max(1, min(200, $limit));
        $this->pdo->beginTransaction();
        try {
            $sql = "SELECT q.*, t.title, t.message_template, t.type
                    FROM notification_queue q
                    JOIN notification_templates t ON q.template_code = t.code
                    WHERE q.status = 'pending' AND q.scheduled_at <= NOW() AND t.is_active = 1
                    ORDER BY q.scheduled_at ASC, q.id ASC
                    LIMIT ?
                    FOR UPDATE";
            $stmt = $this->pdo->prepare($sql);
            $stmt->bindValue(1, $limit, PDO::PARAM_INT);
            $stmt->execute();
            $pending = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $sentStmt = $this->pdo->prepare("UPDATE notification_queue SET status = 'sent', sent_at = NOW() WHERE id = ?");
            $failStmt = $this->pdo->prepare("UPDATE notification_queue SET status = 'failed' WHERE id = ?");

            $count = 0;
            foreach ($pending as $item) {
                $data = json_decode((string) $item['data'], true);
                $message = (string) $item['message_template'];
                if (is_array($data)) {
                    foreach ($data as $key => $value) {
                        $message = str_replace('{' . $key . '}', (string) $value, $message);
                    }
                }

                $ok = $this->createNotification([
                    'user_id' => $item['user_id'],
                    'title' => $item['title'],
                    'message' => $message,
                    'type' => $item['type'],
                ]);

                if ($ok) {
                    $sentStmt->execute([(int) $item['id']]);
                    $count++;
                } else {
                    $failStmt->execute([(int) $item['id']]);
                }
            }

            $this->pdo->commit();
            return $count;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('NotificationService::dispatchPendingQueue error: ' . $e->getMessage());
            throw $e;
        }
    }
}
