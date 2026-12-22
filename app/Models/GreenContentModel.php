<?php

final class GreenContentModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo) { $this->pdo = $pdo; }

    public function articles(?string $slug = null): array
    {
        try {
            if ($slug !== null) {
                $stmt = $this->pdo->prepare("SELECT id,title,slug,excerpt,body,image_path,published_at FROM editorial_articles WHERE status='published' AND published_at<=NOW() AND slug=? LIMIT 1");
                $stmt->execute([$slug]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                return $row ? [$row] : [];
            }
            return $this->pdo->query("SELECT id,title,slug,excerpt,image_path,published_at FROM editorial_articles WHERE status='published' AND published_at<=NOW() ORDER BY published_at DESC, id DESC LIMIT 24")->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Editorial articles unavailable: ' . $e->getMessage());
            return [];
        }
    }

    public function promotions(): array
    {
        try {
            $stmt = $this->pdo->prepare("SELECT code,discount_type,discount_value,max_discount_amount,min_order_value,start_date,end_date,usage_limit,used_count FROM coupons WHERE status=1 AND (start_date IS NULL OR start_date<=NOW()) AND (end_date IS NULL OR end_date>=NOW()) AND (usage_limit=0 OR used_count<usage_limit) ORDER BY end_date ASC, id DESC");
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('Promotions unavailable: ' . $e->getMessage());
            return [];
        }
    }
}
