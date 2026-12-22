<?php

require_once __DIR__ . '/../Models/GreenContentModel.php';
require_once __DIR__ . '/../Models/product/CategoryModel.php';
require_once __DIR__ . '/../Models/order/OrderModel.php';

final class GreenContentController
{
    private PDO $pdo;
    public function __construct(PDO $pdo) { $this->pdo = $pdo; }

    private function shell(): array
    {
        $categories = [];
        try { $categories = (new CategoryModel())->getAllActive(); } catch (Throwable $e) { error_log('Green content categories unavailable: ' . $e->getMessage()); }
        $cart_count = 0;
        if (isset($_SESSION['user_id'])) {
            try { $cart_count = (new OrderModel())->getCartItemCount($_SESSION['user_id']); } catch (Throwable $e) { error_log('Green content cart count unavailable: ' . $e->getMessage()); }
        }
        return [$categories, $cart_count, 0];
    }

    public function articles(): void
    {
        $model = new GreenContentModel($this->pdo);
        $slug = trim((string)($_GET['slug'] ?? ''));
        $articles = $model->articles($slug !== '' ? $slug : null);
        $article = $slug !== '' ? ($articles[0] ?? null) : null;
        $missingArticle = $slug !== '' && !$article;
        if ($missingArticle) { http_response_code(404); }
        [$categories, $cart_count, $unread_notifications] = $this->shell();
        require APP_PATH . '/View/green/articles.php';
    }

    public function promotions(): void
    {
        $promotions = (new GreenContentModel($this->pdo))->promotions();
        [$categories, $cart_count, $unread_notifications] = $this->shell();
        require APP_PATH . '/View/green/promotions.php';
    }
}
